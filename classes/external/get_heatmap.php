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

namespace local_annotator\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_annotator\local\external_helper;

/**
 * Anonymous heatmap aggregates of a page.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_heatmap extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context id'),
            'pagekey' => new external_value(PARAM_TEXT, 'Sub page key'),
            'groupid' => new external_value(PARAM_INT, 'Group filter, 0 for all groups the user may see', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Returns the aggregates.
     *
     * @param int $contextid
     * @param string $pagekey
     * @param int $groupid
     * @return array
     */
    public static function execute(int $contextid, string $pagekey, int $groupid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('contextid', 'pagekey', 'groupid'));
        [$context, $policy] = external_helper::prepare($params['contextid']);
        if (
            !$policy->can_view_heatmap()
                || !\local_annotator\local\policy\page_access::can_read($context, $params['pagekey'], (int)$USER->id)
        ) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        // Teachers limited to their own groups only see their own groups.
        $groups = [];
        $allowed = \local_annotator\local\policy\group_scope::own_groups($policy, $context, (int)$USER->id);
        foreach (groups_get_all_groups($policy->courseid, 0, 0, 'g.id, g.name', false, true) as $g) {
            if ($allowed === null || in_array((int)$g->id, $allowed, true)) {
                $groups[] = [
                    'id' => (int)$g->id,
                    'name' => format_string($g->name, true, ['context' => $context, 'escape' => false]),
                ];
            }
        }
        $groupid = $params['groupid'];
        if (!in_array($groupid, array_column($groups, 'id'), true)) {
            $groupid = 0;
        }
        // Without a selected group the figures cover everyone the teacher is responsible for.
        $data = \local_annotator\local\collaboration\heatmap_analyzer::for_page(
            $context,
            $params['pagekey'],
            $groupid ? [$groupid] : $allowed
        );
        $data['groups'] = $groups;
        $data['groupid'] = $groupid;
        return $data;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'blocks' => new external_multiple_structure(new external_single_structure([
                'blockkey' => new external_value(PARAM_RAW, 'Block path'),
                'highlights' => new external_value(PARAM_INT, 'Highlights'),
                'users' => new external_value(PARAM_INT, 'Distinct users'),
                'confused' => new external_value(PARAM_INT, 'Confused or question flags'),
                'unanswered' => new external_value(PARAM_INT, 'Unanswered shared questions'),
                'sampleid' => new external_value(PARAM_INT, 'One item id of the block'),
                'intensity' => new external_value(PARAM_FLOAT, '0..1 relative activity'),
                'confusionratio' => new external_value(PARAM_FLOAT, '0..1 share of confused flags'),
            ])),
            'totals' => new external_single_structure([
                'annotators' => new external_value(PARAM_INT, 'Distinct annotators'),
                'confused' => new external_value(PARAM_INT, 'Confused flags'),
                'unanswered' => new external_value(PARAM_INT, 'Unanswered questions'),
                'threshold' => new external_value(PARAM_INT, 'Anonymity threshold'),
            ]),
            'groups' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Group id'),
                'name' => new external_value(PARAM_RAW, 'Group name'),
            ])),
            'groupid' => new external_value(PARAM_INT, 'Group shown'),
        ]);
    }
}
