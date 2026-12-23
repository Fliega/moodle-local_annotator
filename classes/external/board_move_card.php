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
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Places a card on the synthesis board.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class board_move_card extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'columnid' => new external_value(PARAM_INT, 'Column id, 0 for the inbox'),
            'position' => new external_value(PARAM_INT, 'Zero based position', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Moves the card.
     *
     * @param int $courseid
     * @param int $itemid
     * @param int $columnid
     * @param int $position
     * @return array
     */
    public static function execute(int $courseid, int $itemid, int $columnid, int $position = 0): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('courseid', 'itemid', 'columnid', 'position'));
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        $policy = \local_annotator\local\policy\policy_resolver::resolve($context);
        if (!\local_annotator\local\collaboration\board_manager::can_arrange($policy) || $policy->locked) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        // The page context is the course: the card's own context is checked for visibility
        // without calling validate_context() a second time in the same request.
        $item = $DB->get_record('local_annotator_items', ['id' => $params['itemid']], '*', MUST_EXIST);
        $itemcontext = \context::instance_by_id($item->contextid);
        if (
            (int)$item->courseid !== $params['courseid']
                || $itemcontext->get_course_context()->id !== $context->id
                || !\local_annotator\local\collaboration\annotation_manager::can_view(
                    \local_annotator\local\policy\policy_resolver::resolve($itemcontext),
                    $itemcontext,
                    $item,
                    (int)$USER->id
                )
        ) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        \local_annotator\local\collaboration\board_manager::move_card(
            $params['courseid'],
            $params['itemid'],
            $params['columnid'],
            $params['position']
        );
        return ['success' => true];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['success' => new external_value(PARAM_BOOL, 'Moved')]);
    }
}
