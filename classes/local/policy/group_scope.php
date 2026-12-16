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
 * The group mode of the activity is used when there is one, otherwise the course group
 * mode. Rules:
 *
 *  - No groups, or cross group sharing enabled by the teacher: everyone sees everything.
 *  - Visible groups: everyone reads everything, new notes are tagged with the author's group.
 *  - Separate groups: users see notes of their own groups plus course wide items (group 0,
 *    for example teacher prompts). Users with moodle/site:accessallgroups see all groups.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class group_scope {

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
            return (int)groups_get_activity_groupmode($cm);
        }
        $course = get_course($courseid);
        return (int)$course->groupmode;
    }

    /**
     * Group ids whose shared notes the user may read, or null for no restriction.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param int $userid
     * @return int[]|null
     */
    public static function readable_groups(effective_policy $policy, context $context, int $userid): ?array {
        if ($policy->crossgroup) {
            return null;
        }
        $mode = self::group_mode($context, $policy->courseid);
        if ($mode !== SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context, $userid)) {
            return null;
        }
        return array_merge([0], self::user_groups($policy, $context, $userid));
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
        $groups = groups_get_all_groups($policy->courseid, $userid, $groupingid, 'g.id');
        return array_map('intval', array_keys($groups));
    }
}
