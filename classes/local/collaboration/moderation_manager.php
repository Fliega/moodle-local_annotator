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
use stdClass;

/**
 * Teacher moderation of the shared layer: approve, hide, feature and lock.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class moderation_manager {
    /** @var string[] Supported actions. */
    public const ACTIONS = ['approve', 'hide', 'unhide', 'feature', 'unfeature', 'lock', 'unlock'];

    /**
     * Applies a moderation action to an item.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $item
     * @param string $action One of self::ACTIONS.
     * @return stdClass Updated item.
     * @throws \moodle_exception
     */
    public static function apply(effective_policy $policy, context $context, stdClass $item, string $action): stdClass {
        global $DB;
        if (!$policy->can_moderate() || !in_array($action, self::ACTIONS, true)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        if (!in_array($item->visibility, [annotation_manager::VIS_SHARED, annotation_manager::VIS_PROMPT], true)) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        switch ($action) {
            case 'approve':
            case 'unhide':
                $item->status = annotation_manager::STATUS_ACTIVE;
                break;
            case 'hide':
                $item->status = annotation_manager::STATUS_HIDDEN;
                $item->featured = 0;
                break;
            case 'feature':
                $item->featured = 1;
                $item->status = annotation_manager::STATUS_ACTIVE;
                break;
            case 'unfeature':
                $item->featured = 0;
                break;
            case 'lock':
                $item->locked = 1;
                break;
            case 'unlock':
                $item->locked = 0;
                break;
        }
        $item->timemodified = time();
        $DB->update_record('local_annotator_items', $item);
        heatmap_analyzer::purge($context->id, $item->pagekey);
        return $item;
    }

    /**
     * Applies an action to a pending reply.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $reply
     * @param string $action approve or hide.
     * @throws \moodle_exception
     */
    public static function apply_reply(effective_policy $policy, context $context, stdClass $reply, string $action): void {
        global $DB, $USER;
        if (
            !$policy->can_moderate() || !in_array($action, ['approve', 'hide'], true)
                || !group_scope::can_read_author($policy, $context, (int)$reply->userid, (int)$USER->id)
        ) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        $reply->status = $action === 'approve' ? annotation_manager::STATUS_ACTIVE : annotation_manager::STATUS_HIDDEN;
        $reply->timemodified = time();
        $DB->update_record('local_annotator_replies', $reply);
    }

    /**
     * Pending notes and replies of a course for the moderation queue of one moderator.
     *
     * Only what the moderator may see and approve is listed: activities that are visible to
     * them, where they hold the capability, and with separate groups only their own groups.
     *
     * @param int $courseid
     * @param int $userid The moderator.
     * @param int $limit Maximum number of notes and of replies, 0 for all.
     * @return array{items: stdClass[], replies: stdClass[]}
     */
    public static function queue(int $courseid, int $userid, int $limit = 50): array {
        global $DB;
        $params = ['courseid' => $courseid, 'status' => annotation_manager::STATUS_PENDING];
        $items = [];
        $records = $DB->get_recordset_select(
            'local_annotator_items',
            "courseid = :courseid AND status = :status AND visibility = 'shared'",
            $params,
            'timecreated ASC, id ASC'
        );
        foreach ($records as $item) {
            if ($limit && count($items) >= $limit) {
                break;
            }
            if (self::moderated_scope($item, $userid)) {
                $items[$item->id] = $item;
            }
        }
        $records->close();

        $replies = [];
        $parents = [];
        $records = $DB->get_recordset_sql(
            "SELECT r.*
               FROM {local_annotator_replies} r
               JOIN {local_annotator_items} i ON i.id = r.itemid
              WHERE i.courseid = :courseid AND r.status = :status
           ORDER BY r.timecreated ASC, r.id ASC",
            $params
        );
        foreach ($records as $reply) {
            if ($limit && count($replies) >= $limit) {
                break;
            }
            $parents[$reply->itemid] ??= $DB->get_record('local_annotator_items', ['id' => $reply->itemid]);
            $parent = $parents[$reply->itemid];
            $scope = $parent ? self::moderated_scope($parent, $userid) : null;
            if ($scope && group_scope::can_read_author($scope[0], $scope[1], (int)$reply->userid, $userid)) {
                $reply->contextid = $parent->contextid;
                $reply->quoteexact = $parent->quoteexact;
                $replies[$reply->id] = $reply;
            }
        }
        $records->close();
        return ['items' => $items, 'replies' => $replies];
    }

    /**
     * Number of pending notes in the queue of one moderator.
     *
     * @param int $courseid
     * @param int $userid The moderator.
     * @return int
     */
    public static function pending_count(int $courseid, int $userid): int {
        global $DB;
        $count = 0;
        $records = $DB->get_recordset_select(
            'local_annotator_items',
            "courseid = :courseid AND status = :status AND visibility = 'shared'",
            ['courseid' => $courseid, 'status' => annotation_manager::STATUS_PENDING]
        );
        foreach ($records as $item) {
            $count += self::moderated_scope($item, $userid) ? 1 : 0;
        }
        $records->close();
        return $count;
    }

    /**
     * Policy and context of an item when the user may see and moderate it, else null.
     *
     * @param stdClass $item
     * @param int $userid
     * @return array{0: effective_policy, 1: context}|null
     */
    private static function moderated_scope(stdClass $item, int $userid): ?array {
        $context = context::instance_by_id($item->contextid, IGNORE_MISSING);
        if (!$context) {
            return null;
        }
        if ($item->cmid) {
            $cms = get_fast_modinfo($item->courseid, $userid)->get_cms();
            if (!isset($cms[$item->cmid]) || !$cms[$item->cmid]->uservisible) {
                return null;
            }
        }
        $policy = policy_resolver::resolve($context, $userid);
        if (!$policy->can_moderate() || !annotation_manager::can_view($policy, $context, $item, $userid)) {
            return null;
        }
        return [$policy, $context];
    }
}
