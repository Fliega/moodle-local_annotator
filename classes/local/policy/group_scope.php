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

namespace local_annotator\local\policy;

use context;
use context_module;

/**
 * Applies Moodle group modes to the shared layer.
 *
 * The group mode of the activity is used when the module supports groups. Modules without
 * group support (page, book, glossary, folder, url) and the course page follow the course
 * group mode. Rules:
 *
 *  - No groups, or cross group sharing enabled by the teacher: everyone sees everything.
 *  - Visible groups: everyone reads everything, new notes are tagged with the author's group.
 *  - Separate groups: users see notes of their own groups plus items of staff. Notes that
 *    carry no group (the author had none, the group was deleted, or cross group sharing was
 *    on at that time) follow their author: staff is read by everyone, a student only by
 *    members of the same group. Replies carry no group and follow the same author rule.
 *    Users with moodle/site:accessallgroups see all groups.
 *  - Groups without participation only carry messages. They separate nobody, and a note
 *    that was filed under one by an earlier version follows its author.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class group_scope {
    /** @var array<string, int[]|null> Request level memo of the groups a user is limited to. */
    private static array $memo = [];

    /** @var array<int, int[]> Request level memo of the groups for messages, by course. */
    private static array $messagegroups = [];

    /** @var array<string, array<int, bool>> Request level memo of the members of a user's groups. */
    private static array $mates = [];

    /**
     * Returns the group mode that applies to the context.
     *
     * @param context $context
     * @param int $courseid
     * @return int NOGROUPS, SEPARATEGROUPS or VISIBLEGROUPS.
     */
    public static function group_mode(context $context, int $courseid): int {
        if ($context instanceof context_module) {
            $cm = get_fast_modinfo($courseid)->get_cm($context->instanceid);
            if (plugin_supports('mod', $cm->modname, FEATURE_GROUPS, false)) {
                return (int)groups_get_activity_groupmode($cm);
            }
        }
        $course = get_course($courseid);
        return (int)$course->groupmode;
    }

    /**
     * Group ids whose shared notes the user may read, or null for no restriction.
     *
     * The list contains 0 for notes without a group, and the groups for messages. Those notes also need
     * can_read_item().
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return int[]|null
     */
    public static function readable_groups(effective_policy $policy, context $context, int $userid): ?array {
        $groups = self::own_groups($policy, $context, $userid);
        return $groups === null ? null : array_merge([0], self::message_groups($policy->courseid), $groups);
    }

    /**
     * The user's own groups when the user is limited to them, or null for no restriction.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return int[]|null
     */
    public static function own_groups(effective_policy $policy, context $context, int $userid): ?array {
        if ($policy->crossgroup) {
            return null;
        }
        $key = $context->id . ':' . $userid;
        if (!array_key_exists($key, self::$memo)) {
            $mode = self::group_mode($context, $policy->courseid);
            $open = $mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context, $userid);
            self::$memo[$key] = $open ? null : self::user_groups($policy, $context, $userid);
        }
        return self::$memo[$key];
    }

    /**
     * Groups of a course that separate nobody.
     *
     * @param int $courseid
     * @return int[]
     */
    private static function message_groups(int $courseid): array {
        global $DB;
        self::$messagegroups[$courseid] ??= array_map(
            'intval',
            $DB->get_fieldset_select('groups', 'id', 'courseid = ? AND participation = 0', [$courseid])
        );
        return self::$messagegroups[$courseid];
    }

    /**
     * Whether the user may read content that carries no group of its own, judged by its author.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $authorid
     * @param int $userid The reader.
     * @return bool
     */
    public static function can_read_author(effective_policy $policy, context $context, int $authorid, int $userid): bool {
        if ($authorid === $userid) {
            return true;
        }
        $groups = self::own_groups($policy, $context, $userid);
        if ($groups === null || has_capability('local/annotator:createprompts', $context, $authorid)) {
            return true;
        }
        return isset(self::members($groups)[$authorid]);
    }

    /**
     * Whether the user may read a shared note as far as groups are concerned.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param \stdClass $item
     * @param int $userid
     * @return bool
     */
    public static function can_read_item(effective_policy $policy, context $context, \stdClass $item, int $userid): bool {
        $groups = self::own_groups($policy, $context, $userid);
        if ($groups === null || in_array((int)$item->groupid, $groups, true)) {
            return true;
        }
        $ungrouped = (int)$item->groupid === 0 || in_array((int)$item->groupid, self::message_groups($policy->courseid), true);
        return $ungrouped && self::can_read_author($policy, $context, (int)$item->userid, $userid);
    }

    /**
     * Clears the request memo.
     */
    public static function reset_memo(): void {
        self::$memo = [];
        self::$messagegroups = [];
        self::$mates = [];
    }

    /**
     * Members of the given groups.
     *
     * @param int[] $groupids
     * @return array<int, bool> Keyed by user id.
     */
    private static function members(array $groupids): array {
        global $DB;
        if (!$groupids) {
            return [];
        }
        $key = implode(',', $groupids);
        if (!isset(self::$mates[$key])) {
            [$insql, $params] = $DB->get_in_or_equal($groupids);
            $ids = $DB->get_fieldset_select('groups_members', 'userid', "groupid $insql", $params);
            self::$mates[$key] = array_fill_keys(array_map('intval', $ids), true);
        }
        return self::$mates[$key];
    }

    /**
     * Group id stamped on a new shared note.
     *
     * Users in several groups post into the first group of the activity grouping. This
     * matches how core forums pick a default group and is predictable for teachers.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return int
     */
    public static function posting_group(effective_policy $policy, context $context, int $userid): int {
        if ($policy->crossgroup || self::group_mode($context, $policy->courseid) === NOGROUPS) {
            return 0;
        }
        $groups = self::user_groups($policy, $context, $userid);
        return $groups ? (int)reset($groups) : 0;
    }

    /**
     * Ids of the user's groups, limited to the activity grouping when there is one.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return int[]
     */
    private static function user_groups(effective_policy $policy, context $context, int $userid): array {
        $groupingid = 0;
        if ($context instanceof context_module) {
            $groupingid = (int)get_fast_modinfo($policy->courseid)->get_cm($context->instanceid)->groupingid;
        }
        $groups = groups_get_all_groups($policy->courseid, $userid, $groupingid, 'g.id', false, true);
        return array_map('intval', array_keys($groups));
    }
}
