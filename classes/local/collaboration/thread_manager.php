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
use local_annotator\local\policy\effective_policy;
use local_annotator\local\policy\group_scope;
use local_annotator\local\policy\policy_resolver;
use local_annotator\local\safety\content_filter;
use local_annotator\local\safety\rate_limiter;
use stdClass;

/**
 * Replies, reactions and the Think-Pair-Share blind first rule for prompts.
 *
 * Blind first on a prompt means: a student sees the prompt, but the replies of others
 * stay hidden until the student has posted an own reply. That is the "think" step of
 * Think-Pair-Share enforced on the server, the browser never receives hidden replies.
 * Staff with local/annotator:moderate always see everything.
 *
 * With separate groups and without cross group sharing, users read their own replies and
 * those of staff and of members of their groups.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class thread_manager {
    /**
     * Returns the visible replies of an item.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @param int $userid
     * @return array{replies: stdClass[], blindlocked: bool, hiddencount: int}
     */
    public static function get_thread(effective_policy $policy, context $context, stdClass $item, int $userid): array {
        global $DB;
        if (!in_array($item->visibility, [annotation_manager::VIS_SHARED, annotation_manager::VIS_PROMPT], true)) {
            return ['replies' => [], 'blindlocked' => false, 'hiddencount' => 0];
        }
        $moderator = $policy->has('moderate');
        $params = ['itemid' => $item->id];
        $statussql = '';
        if (!$moderator) {
            // Pending replies are visible to their author only, so nobody wonders where their post went.
            $statussql = ' AND (r.status = 0 OR r.userid = :me)';
            $params['me'] = $userid;
        }
        $replies = $DB->get_records_sql(
            "SELECT r.* FROM {local_annotator_replies} r
              WHERE r.itemid = :itemid $statussql
           ORDER BY r.timecreated ASC, r.id ASC",
            $params
        );
        $replies = array_filter(
            $replies,
            static fn($r) => group_scope::can_read_author($policy, $context, (int)$r->userid, $userid)
        );

        $blindlocked = false;
        $hidden = 0;
        if ($item->blindfirst && !$moderator && (int)$item->userid !== $userid) {
            $answered = false;
            foreach ($replies as $reply) {
                if ((int)$reply->userid === $userid) {
                    $answered = true;
                    break;
                }
            }
            if (!$answered) {
                $blindlocked = true;
                $hidden = count($replies);
                $replies = [];
            }
        }

        $userids = array_unique(array_map(static fn($r) => (int)$r->userid, $replies));
        $users = $userids ? $DB->get_records_list(
            'user',
            'id',
            $userids,
            '',
            implode(',', \core_user\fields::get_picture_fields())
        ) : [];
        $showauthors = (bool)get_config('local_annotator', 'showauthors') || $moderator;
        $viewfullnames = has_capability('moodle/site:viewfullnames', $context, $userid);
        $staffids = self::staff_ids($context, array_keys($users));

        $out = [];
        foreach ($replies as $reply) {
            $isown = (int)$reply->userid === $userid;
            $user = $users[$reply->userid] ?? null;
            $named = $isown || $showauthors || in_array((int)$reply->userid, $staffids, true);
            $reply->isown = $isown;
            $reply->pending = (int)$reply->status !== 0;
            $reply->authorname = ($user && $named) ? fullname($user, $viewfullnames)
                : get_string('anonymousclassmate', 'local_annotator');
            $reply->bodyhtml = format_text($reply->body, (int)$reply->bodyformat, ['context' => $context]);
            $reply->candelete = $isown || $moderator;
            $out[] = $reply;
        }
        return ['replies' => $out, 'blindlocked' => $blindlocked, 'hiddencount' => $hidden];
    }

    /**
     * Number of published replies per item, limited to replies the user may read.
     *
     * @param stdClass[] $items Records with id and contextid.
     * @param int $userid
     * @return array<int, int> Keyed by item id, items without replies are missing.
     */
    public static function reply_counts(array $items, int $userid): array {
        global $DB;
        $open = [];
        $limited = [];
        $scopes = [];
        foreach ($items as $item) {
            $contextid = (int)$item->contextid;
            if (!isset($scopes[$contextid])) {
                $context = context::instance_by_id($contextid);
                $scopes[$contextid] = [policy_resolver::resolve($context, $userid), $context];
            }
            if (group_scope::readable_groups($scopes[$contextid][0], $scopes[$contextid][1], $userid) === null) {
                $open[] = (int)$item->id;
            } else {
                $limited[(int)$item->id] = $contextid;
            }
        }
        $counts = [];
        if ($open) {
            [$insql, $params] = $DB->get_in_or_equal($open);
            $counts = $DB->get_records_sql_menu("SELECT itemid, COUNT(1)
                FROM {local_annotator_replies} WHERE itemid $insql AND status = 0 GROUP BY itemid", $params);
        }
        if ($limited) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($limited));
            $rows = $DB->get_recordset_sql("SELECT itemid, userid, COUNT(1) AS cnt
                FROM {local_annotator_replies} WHERE itemid $insql AND status = 0 GROUP BY itemid, userid", $params);
            foreach ($rows as $row) {
                [$policy, $context] = $scopes[$limited[$row->itemid]];
                if (group_scope::can_read_author($policy, $context, (int)$row->userid, $userid)) {
                    $counts[$row->itemid] = ($counts[$row->itemid] ?? 0) + (int)$row->cnt;
                }
            }
            $rows->close();
        }
        return array_map('intval', $counts);
    }

    /**
     * Adds a reply.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @param string $body
     * @return stdClass The stored reply.
     * @throws \moodle_exception
     */
    public static function add_reply(effective_policy $policy, context $context, stdClass $item, string $body): stdClass {
        global $DB, $USER;
        if (!$policy->can_reply()) {
            throw new \moodle_exception($policy->is_collaborative() ? 'errorreadonly' : 'errornopermission', 'local_annotator');
        }
        if (!in_array($item->visibility, [annotation_manager::VIS_SHARED, annotation_manager::VIS_PROMPT], true)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        if ($item->locked) {
            throw new \moodle_exception('errorlocked', 'local_annotator');
        }
        rate_limiter::hit((int)$USER->id, $context);
        $body = annotation_manager::clean_note($body);
        if (trim($body) === '') {
            throw new \moodle_exception('erroremptyreply', 'local_annotator');
        }
        $status = annotation_manager::STATUS_ACTIVE;
        if (!$policy->has('moderate') && ($policy->premoderation || content_filter::is_flagged($body))) {
            $status = annotation_manager::STATUS_PENDING;
        }
        $now = time();
        $reply = (object)[
            'itemid' => $item->id,
            'parentid' => 0,
            'userid' => $USER->id,
            'body' => $body,
            'bodyformat' => FORMAT_PLAIN,
            'status' => $status,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $reply->id = $DB->insert_record('local_annotator_replies', $reply);

        \local_annotator\event\reply_created::create([
            'context' => $context,
            'objectid' => $reply->id,
            'relateduserid' => $item->userid,
            'other' => ['itemid' => (int)$item->id],
        ])->trigger();

        if ($status === annotation_manager::STATUS_ACTIVE) {
            notifier::reply_posted($item, $reply, $context);
        }
        return $reply;
    }

    /**
     * Deletes a reply (author or moderator).
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $reply
     * @throws \moodle_exception
     */
    public static function delete_reply(effective_policy $policy, context $context, stdClass $reply): void {
        global $DB, $USER;
        if (
            (int)$reply->userid !== (int)$USER->id && (!$policy->has('moderate')
                || !group_scope::can_read_author($policy, $context, (int)$reply->userid, (int)$USER->id))
        ) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        $DB->delete_records('local_annotator_replies', ['id' => $reply->id]);
    }

    /**
     * Adds or removes one reaction of the acting user.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @param string $type
     * @return bool True when the reaction is now set.
     * @throws \moodle_exception
     */
    public static function toggle_reaction(effective_policy $policy, context $context, stdClass $item, string $type): bool {
        global $DB, $USER;
        if (!$policy->can_reply() || !in_array($type, annotation_manager::enabled_reactions(), true)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        if (!in_array($item->visibility, [annotation_manager::VIS_SHARED, annotation_manager::VIS_PROMPT], true)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        $params = ['itemid' => $item->id, 'userid' => $USER->id, 'reaction' => $type];
        $existing = $DB->get_record('local_annotator_reactions', $params, 'id');
        if ($existing) {
            $DB->delete_records('local_annotator_reactions', ['id' => $existing->id]);
            return false;
        }
        try {
            $DB->insert_record('local_annotator_reactions', (object)($params + ['timecreated' => time()]));
        } catch (\dml_write_exception $e) {
            // A double click raced us and the unique index kept one row. The result is the same.
            return true;
        }
        return true;
    }

    /**
     * Ids among $userids that hold a staff capability in the context (named even in anonymous mode).
     *
     * @param context $context
     * @param int[] $userids
     * @return int[]
     */
    private static function staff_ids(context $context, array $userids): array {
        $staff = [];
        foreach ($userids as $id) {
            if (has_capability('local/annotator:createprompts', $context, $id)) {
                $staff[] = (int)$id;
            }
        }
        return $staff;
    }
}
