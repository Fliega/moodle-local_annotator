<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_annotator\local\collaboration;

use context;
use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\policy\effective_policy;
use local_annotator\local\policy\group_scope;
use local_annotator\local\policy\page_access;
use local_annotator\local\safety\content_filter;
use local_annotator\local\safety\rate_limiter;
use stdClass;

/**
 * Create, read, update and delete for highlights, notes, prompts and teaching notes.
 *
 * All methods receive the effective policy of the acting user and enforce it here, so
 * external functions, pages and the mobile handler share exactly one set of rules.
 * Reading is done in a fixed number of queries per page (items, users, reply counts,
 * reaction counts, own reactions), independent of how many annotations exist.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class annotation_manager {
    /** @var string Private to the author. */
    public const VIS_PERSONAL = 'personal';
    /** @var string Visible to the class (or the author's group). */
    public const VIS_SHARED = 'shared';
    /** @var string Teacher discussion prompt. */
    public const VIS_PROMPT = 'prompt';
    /** @var string Staff only teaching layer. */
    public const VIS_TEACHER = 'teacher';

    /** @var int Visible. */
    public const STATUS_ACTIVE = 0;
    /** @var int Waiting for approval. */
    public const STATUS_PENDING = 1;
    /** @var int Hidden by a moderator. */
    public const STATUS_HIDDEN = 2;

    /** @var string[] Highlight colours. Labels are configurable in the admin settings. */
    public const COLORS = ['yellow', 'green', 'blue', 'pink', 'purple'];

    /** @var string[] Semantic tags. */
    public const TAGS = ['concept', 'evidence', 'definition', 'question', 'confused', 'idea', 'examfocus'];

    /** @var string[] Academic reactions. */
    public const REACTIONS = ['insightful', 'samequestion', 'greatpoint', 'needsevidence'];

    /** @var int Upper limit of items returned for one page, protects the browser on huge classes. */
    public const PAGE_LIMIT = 3000;

    /** @var array<string, bool> Request level memo: has the user shared a note in the context. */
    private static array $shared = [];

    /**
     * Creates an annotation.
     *
     * @param effective_policy $policy Policy of the acting user in $context.
     * @param context $context
     * @param array $data Keys: pagekey, pageurl, visibility, color, tag, labels, note, anchor, blindfirst.
     * @return stdClass The new record.
     * @throws \moodle_exception
     */
    public static function create(effective_policy $policy, context $context, array $data): stdClass {
        global $DB, $USER;

        $visibility = (string)($data['visibility'] ?? self::VIS_PERSONAL);
        self::require_visibility_allowed($policy, $visibility);
        rate_limiter::hit((int)$USER->id, $context, $visibility === self::VIS_PERSONAL);

        $anchor = anchor_validator::validate((array)($data['anchor'] ?? []));
        $note = self::clean_note((string)($data['note'] ?? ''));
        $pageurl = (string)($data['pageurl'] ?? '');
        if (!\local_annotator\local\policy\context_guard::is_valid_page_url($pageurl)) {
            $pageurl = '';
        }

        $labels = self::clean_labels((string)($data['labels'] ?? ''));
        $status = self::STATUS_ACTIVE;
        if ($visibility === self::VIS_SHARED && self::needs_approval($policy, $note, $anchor['exact'], $labels)) {
            $status = self::STATUS_PENDING;
        }

        $now = time();
        $record = (object)[
            'courseid' => $policy->courseid,
            'contextid' => $context->id,
            'cmid' => $policy->cmid,
            'pagekey' => clean_param(\core_text::substr((string)($data['pagekey'] ?? 'main'), 0, 100), PARAM_TEXT),
            'pageurl' => $pageurl,
            'userid' => $USER->id,
            'groupid' => $visibility === self::VIS_SHARED ? group_scope::posting_group($policy, $context, (int)$USER->id) : 0,
            'visibility' => $visibility,
            'status' => $status,
            'color' => self::clean_choice((string)($data['color'] ?? ''), self::COLORS, 'yellow'),
            'tag' => self::clean_choice((string)($data['tag'] ?? ''), self::TAGS, ''),
            'labels' => $labels,
            'featured' => 0,
            'locked' => 0,
            'blindfirst' => ($visibility === self::VIS_PROMPT && !empty($data['blindfirst'])) ? 1 : 0,
            'quoteexact' => $anchor['exact'],
            'quoteprefix' => $anchor['prefix'],
            'quotesuffix' => $anchor['suffix'],
            'startoffset' => $anchor['start'],
            'endoffset' => $anchor['end'],
            'blockkey' => $anchor['blockkey'],
            'notebody' => $note,
            'noteformat' => FORMAT_PLAIN,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('local_annotator_items', $record);
        self::reset_memo();

        \local_annotator\event\annotation_created::create_from_item($record, $context)->trigger();

        if ($visibility === self::VIS_PROMPT && get_config('local_annotator', 'notifyprompts')) {
            $task = new \local_annotator\task\notify_prompt();
            $task->set_custom_data(['itemid' => $record->id]);
            $task->set_userid($USER->id);
            \core\task\manager::queue_adhoc_task($task, true);
        }
        heatmap_analyzer::purge($context->id, $record->pagekey);
        return $record;
    }

    /**
     * Updates an annotation owned by the acting user.
     *
     * For users who cannot moderate, a note that is shared with new content goes through the
     * same approval and word list checks as a new note, whichever field was changed. A note
     * hidden by a moderator stays hidden until a moderator shows it again.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item Current record.
     * @param array $data Optional keys: color, tag, labels, note, visibility.
     * @return stdClass Updated record.
     * @throws \moodle_exception
     */
    public static function update(effective_policy $policy, context $context, stdClass $item, array $data): stdClass {
        global $DB, $USER;

        if ((int)$item->userid !== (int)$USER->id) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        if ($item->visibility === self::VIS_SHARED && !$policy->is_writable()) {
            throw new \moodle_exception('errorreadonly', 'local_annotator');
        }
        if ($item->locked && !$policy->has('moderate')) {
            throw new \moodle_exception('errorlocked', 'local_annotator');
        }

        $republish = false;
        if (isset($data['visibility']) && $data['visibility'] !== $item->visibility) {
            // Only the private <-> shared switch is offered to users.
            $target = (string)$data['visibility'];
            if (
                !in_array($target, [self::VIS_PERSONAL, self::VIS_SHARED], true)
                    || !in_array($item->visibility, [self::VIS_PERSONAL, self::VIS_SHARED], true)
            ) {
                throw new \moodle_exception('errornopermission', 'local_annotator');
            }
            self::require_visibility_allowed($policy, $target);
            if ($target === self::VIS_SHARED) {
                rate_limiter::hit((int)$USER->id, $context);
            }
            $republish = true;
            $item->visibility = $target;
            $item->groupid = $target === self::VIS_SHARED
                ? group_scope::posting_group($policy, $context, (int)$USER->id) : 0;
            if ((int)$item->status !== self::STATUS_HIDDEN || $policy->has('moderate')) {
                $item->status = self::STATUS_ACTIVE;
            }
        } else if (!self::can_edit($policy, $item)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        if (isset($data['color'])) {
            $item->color = self::clean_choice((string)$data['color'], self::COLORS, $item->color);
        }
        if (isset($data['tag'])) {
            $item->tag = self::clean_choice((string)$data['tag'], self::TAGS, '');
        }
        if (isset($data['labels'])) {
            $labels = self::clean_labels((string)$data['labels']);
            $republish = $republish || $labels !== (string)$item->labels;
            $item->labels = $labels;
        }
        if (isset($data['note'])) {
            $note = self::clean_note((string)$data['note']);
            $republish = $republish || $note !== (string)$item->notebody;
            $item->notebody = $note;
        }
        if (
            $republish && $item->visibility === self::VIS_SHARED && (int)$item->status === self::STATUS_ACTIVE
                && self::needs_approval($policy, (string)$item->notebody, (string)$item->quoteexact, (string)$item->labels)
        ) {
            $item->status = self::STATUS_PENDING;
        }
        $item->timemodified = time();
        $DB->update_record('local_annotator_items', $item);
        self::reset_memo();
        heatmap_analyzer::purge($context->id, $item->pagekey);
        return $item;
    }

    /**
     * Deletes an annotation and everything attached to it.
     *
     * Authors delete their own items. Moderators delete shared notes and prompts of others,
     * but never private notes: those are not theirs to see, let alone remove.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @throws \moodle_exception
     */
    public static function delete(effective_policy $policy, context $context, stdClass $item): void {
        global $USER;
        $isowner = (int)$item->userid === (int)$USER->id;
        $canmoderate = $policy->has('moderate') && in_array($item->visibility, [self::VIS_SHARED, self::VIS_PROMPT], true);
        $canstaff = $item->visibility === self::VIS_TEACHER && $policy->has('teachernotes') && $policy->has('moderate');
        if (!$isowner && !$canmoderate && !$canstaff) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        self::delete_items([(int)$item->id]);
        \local_annotator\event\annotation_deleted::create_from_item($item, $context)->trigger();
        heatmap_analyzer::purge($context->id, $item->pagekey);
    }

    /**
     * Removes items with replies, reactions, tour steps and board cards, without checks.
     *
     * Used by delete(), the lifecycle observer, the retention task and the privacy API.
     * Works in chunks so a course with 100k notes does not hit placeholder limits.
     *
     * @param int[] $itemids
     */
    public static function delete_items(array $itemids): void {
        global $DB;
        foreach (array_chunk($itemids, 500) as $chunk) {
            [$insql, $params] = $DB->get_in_or_equal($chunk);
            $DB->delete_records_select('local_annotator_replies', "itemid $insql", $params);
            $DB->delete_records_select('local_annotator_reactions', "itemid $insql", $params);
            $DB->delete_records_select('local_annotator_toursteps', "itemid $insql", $params);
            $DB->delete_records_select('local_annotator_boardcards', "itemid $insql", $params);
            $DB->delete_records_select('local_annotator_items', "id $insql", $params);
        }
        self::reset_memo();
    }

    /**
     * Loads one item and checks that the acting user may see it.
     *
     * @param int $itemid
     * @param effective_policy|null $policy When null it is resolved from the item context.
     * @return array{0: stdClass, 1: context, 2: effective_policy}
     * @throws \moodle_exception
     */
    public static function get_visible_item(int $itemid, ?effective_policy $policy = null): array {
        global $DB, $USER;
        $item = $DB->get_record('local_annotator_items', ['id' => $itemid], '*', MUST_EXIST);
        $context = \context::instance_by_id($item->contextid);
        $policy = $policy ?? \local_annotator\local\policy\policy_resolver::resolve($context);
        if (!self::can_view($policy, $context, $item, (int)$USER->id)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        return [$item, $context, $policy];
    }

    /**
     * Visibility rules for a single item.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @param int $userid
     * @return bool
     */
    public static function can_view(effective_policy $policy, context $context, stdClass $item, int $userid): bool {
        if (!$policy->is_enabled()) {
            return false;
        }
        if ((int)$item->userid === $userid) {
            return true;
        }
        switch ($item->visibility) {
            case self::VIS_PERSONAL:
                return false;
            case self::VIS_TEACHER:
                return $policy->has('teachernotes');
            case self::VIS_PROMPT:
                return $policy->is_collaborative() && (int)$item->status === self::STATUS_ACTIVE
                    && page_access::can_read($context, (string)$item->pagekey, $userid);
            case self::VIS_SHARED:
                if (!$policy->is_collaborative()) {
                    return false;
                }
                if ((int)$item->status !== self::STATUS_ACTIVE && !$policy->has('moderate')) {
                    return false;
                }
                return !self::is_blind_locked($policy, $context, $userid)
                    && group_scope::can_read_item($policy, $context, $item, $userid)
                    && page_access::can_read($context, (string)$item->pagekey, $userid);
        }
        return false;
    }

    /**
     * Whether "think first" still hides the shared notes of others from the user.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return bool
     */
    public static function is_blind_locked(effective_policy $policy, context $context, int $userid): bool {
        global $DB;
        if (!$policy->is_collaborative() || !$policy->blindfirst || $policy->has('moderate')) {
            return false;
        }
        $key = $context->id . ':' . $userid;
        if (!isset(self::$shared[$key])) {
            self::$shared[$key] = $DB->record_exists(
                'local_annotator_items',
                ['contextid' => $context->id, 'userid' => $userid, 'visibility' => self::VIS_SHARED]
            );
        }
        return !self::$shared[$key];
    }

    /**
     * Clears the request memo.
     */
    public static function reset_memo(): void {
        self::$shared = [];
    }

    /**
     * Returns all items the user may see on one page, ready for the drawer.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param string $pagekey
     * @param int $userid
     * @return array{items: stdClass[], blindlocked: bool}
     */
    public static function get_for_page(effective_policy $policy, context $context, string $pagekey, int $userid): array {
        global $DB;
        if (!$policy->is_enabled()) {
            return ['items' => [], 'blindlocked' => false];
        }

        $params = ['contextid' => $context->id, 'pagekey' => $pagekey, 'me' => $userid];
        $where = ['i.userid = :me'];

        $blindlocked = self::is_blind_locked($policy, $context, $userid);
        if ($policy->is_collaborative() && page_access::can_read($context, $pagekey, $userid)) {
            $where[] = "(i.visibility = 'prompt' AND i.status = 0)";
            if (!$blindlocked) {
                $shared = "i.visibility = 'shared'";
                if (!$policy->has('moderate')) {
                    $shared .= ' AND i.status = 0';
                }
                $groups = group_scope::readable_groups($policy, $context, $userid);
                if ($groups !== null) {
                    [$gsql, $gparams] = $DB->get_in_or_equal($groups, SQL_PARAMS_NAMED, 'grp');
                    $shared .= " AND i.groupid $gsql";
                    $params += $gparams;
                }
                $where[] = "($shared)";
            }
        }
        if ($policy->has('teachernotes')) {
            $where[] = "i.visibility = 'teacher'";
        }

        $sql = "SELECT i.*
                  FROM {local_annotator_items} i
                 WHERE i.contextid = :contextid AND i.pagekey = :pagekey
                   AND (" . implode(' OR ', $where) . ")
              ORDER BY i.featured DESC, i.startoffset ASC, i.id ASC";
        $items = array_filter(
            $DB->get_records_sql($sql, $params, 0, self::PAGE_LIMIT),
            static fn($i) => $i->visibility !== self::VIS_SHARED || (int)$i->userid === $userid
                || group_scope::can_read_item($policy, $context, $i, $userid)
        );
        return ['items' => self::decorate($policy, $context, $items, $userid), 'blindlocked' => $blindlocked];
    }

    /**
     * Adds author, counters and permission flags to raw item records.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass[] $items
     * @param int $userid
     * @return stdClass[] Indexed list.
     */
    public static function decorate(effective_policy $policy, context $context, array $items, int $userid): array {
        global $DB;
        if (!$items) {
            return [];
        }
        $ids = array_keys($items);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);

        $replycounts = thread_manager::reply_counts($items, $userid);
        $reactions = $DB->get_recordset_sql(
            "SELECT itemid, reaction, COUNT(1) AS cnt,
                    SUM(CASE WHEN userid = :me THEN 1 ELSE 0 END) AS mine
               FROM {local_annotator_reactions}
              WHERE itemid $insql
           GROUP BY itemid, reaction",
            $params + ['me' => $userid]
        );
        $reactionmap = [];
        foreach ($reactions as $r) {
            $reactionmap[$r->itemid][$r->reaction] = ['count' => (int)$r->cnt, 'mine' => (bool)$r->mine];
        }
        $reactions->close();

        $userids = array_unique(array_map(static fn($i) => (int)$i->userid, $items));
        $fields = implode(',', \core_user\fields::get_picture_fields());
        $users = $DB->get_records_list('user', 'id', $userids, '', $fields);

        $showauthors = (bool)get_config('local_annotator', 'showauthors') || $policy->has('moderate');
        $enabledreactions = self::enabled_reactions();
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context, $userid);

        $out = [];
        foreach ($items as $item) {
            $isown = (int)$item->userid === $userid;
            $user = $users[$item->userid] ?? null;
            $staffitem = in_array($item->visibility, [self::VIS_PROMPT, self::VIS_TEACHER], true);
            $named = $isown || $staffitem || $showauthors;

            $item->isown = $isown;
            $item->authorname = ($user && $named)
                ? fullname($user, $viewfullnames)
                : get_string('anonymousclassmate', 'local_annotator');
            $item->authorinitials = $named && $user ? self::initials($item->authorname) : '?';
            $item->replycount = (int)($replycounts[$item->id] ?? 0);
            $item->reactions = [];
            foreach ($enabledreactions as $type) {
                $item->reactions[] = [
                    'type' => $type,
                    'count' => $reactionmap[$item->id][$type]['count'] ?? 0,
                    'mine' => $reactionmap[$item->id][$type]['mine'] ?? false,
                ];
            }
            $item->canedit = $isown && self::can_edit($policy, $item)
                && !($item->visibility === self::VIS_SHARED && !$policy->is_writable());
            $item->candelete = $isown
                || ($policy->has('moderate') && in_array($item->visibility, [self::VIS_SHARED, self::VIS_PROMPT], true));
            $item->notehtml = format_text((string)$item->notebody, (int)$item->noteformat, ['context' => $context]);
            $out[] = $item;
        }
        return $out;
    }

    /**
     * Reactions enabled by the admin.
     *
     * @return string[]
     */
    public static function enabled_reactions(): array {
        $raw = get_config('local_annotator', 'reactions');
        if ($raw === false) {
            return self::REACTIONS;
        }
        return array_values(array_intersect(self::REACTIONS, explode(',', (string)$raw)));
    }

    /**
     * Whether the author still holds the capability the item was created with.
     *
     * @param effective_policy $policy
     * @param stdClass $item
     * @return bool
     */
    private static function can_edit(effective_policy $policy, stdClass $item): bool {
        return match ($item->visibility) {
            self::VIS_SHARED => $policy->has('share'),
            self::VIS_PROMPT => $policy->has('createprompts'),
            self::VIS_TEACHER => $policy->has('teachernotes'),
            default => true,
        };
    }

    /**
     * Whether shared text has to wait for a moderator.
     *
     * @param effective_policy $policy
     * @param string $note
     * @param string $quote
     * @param string $labels
     * @return bool
     */
    private static function needs_approval(effective_policy $policy, string $note, string $quote, string $labels): bool {
        if ($policy->has('moderate')) {
            return false;
        }
        return $policy->premoderation || content_filter::is_flagged($note . ' ' . $quote . ' ' . $labels);
    }

    /**
     * Throws when the policy does not allow creating items of the given visibility.
     *
     * @param effective_policy $policy
     * @param string $visibility
     * @throws \moodle_exception
     */
    public static function require_visibility_allowed(effective_policy $policy, string $visibility): void {
        $allowed = match ($visibility) {
            self::VIS_PERSONAL => $policy->can_highlight(),
            self::VIS_SHARED => $policy->can_share(),
            self::VIS_PROMPT => $policy->can_create_prompts(),
            self::VIS_TEACHER => $policy->can_teachernotes(),
            default => false,
        };
        if (!$allowed) {
            $readonly = in_array($visibility, [self::VIS_SHARED, self::VIS_PROMPT], true)
                && $policy->is_collaborative() && !$policy->is_writable();
            throw new \moodle_exception($readonly ? 'errorreadonly' : 'errornopermission', 'local_annotator');
        }
    }

    /**
     * Cleans a note body. Notes are plain text: no markup is ever stored.
     *
     * @param string $note
     * @return string
     * @throws \moodle_exception When the note is longer than the admin limit.
     */
    public static function clean_note(string $note): string {
        $note = anchor_validator::clean_text($note);
        $max = (int)(get_config('local_annotator', 'maxnote') ?: 5000);
        if (\core_text::strlen($note) > $max) {
            throw new \moodle_exception('errornotetoolong', 'local_annotator', '', $max);
        }
        return $note;
    }

    /**
     * Normalises personal labels: "#Midterm, formula" becomes "midterm formula".
     *
     * @param string $labels
     * @return string
     */
    public static function clean_labels(string $labels): string {
        $words = preg_split('/[\s,;#]+/u', \core_text::strtolower($labels), -1, PREG_SPLIT_NO_EMPTY);
        $clean = [];
        foreach ($words as $word) {
            $word = (string)preg_replace('/[^\p{L}\p{M}\p{N}_-]+/u', '', $word);
            if ($word !== '') {
                $clean[$word] = \core_text::substr($word, 0, 30);
            }
        }
        return \core_text::substr(implode(' ', array_slice($clean, 0, 10)), 0, 255);
    }

    /**
     * Returns $value when it is in $allowed, else $default.
     *
     * @param string $value
     * @param string[] $allowed
     * @param string $default
     * @return string
     */
    private static function clean_choice(string $value, array $allowed, string $default): string {
        return in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * Two letter initials for the avatar bubble.
     *
     * @param string $name
     * @return string
     */
    private static function initials(string $name): string {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        $first = $parts ? \core_text::substr($parts[0], 0, 1) : '?';
        $last = count($parts) > 1 ? \core_text::substr(end($parts), 0, 1) : '';
        return \core_text::strtoupper($first . $last);
    }
}
