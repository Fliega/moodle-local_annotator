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
 * Creates, renames, moves or deletes a synthesis board column.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class board_column extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'action' => new external_value(PARAM_ALPHA, 'create, rename, move or delete'),
            'columnid' => new external_value(PARAM_INT, 'Column id', VALUE_DEFAULT, 0),
            'name' => new external_value(PARAM_RAW, 'Column name, plain text', VALUE_DEFAULT, ''),
            'position' => new external_value(PARAM_INT, 'Target position for move', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Applies the column action.
     *
     * @param int $courseid
     * @param string $action
     * @param int $columnid
     * @param string $name
     * @param int $position
     * @return array
     */
    public static function execute(
        int $courseid,
        string $action,
        int $columnid = 0,
        string $name = '',
        int $position = 0
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('courseid', 'action', 'columnid', 'name', 'position')
        );
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('local/annotator:createprompts', $context);
        $policy = \local_annotator\local\policy\policy_resolver::resolve($context);
        if (!$policy->is_collaborative()) {
            throw new \moodle_exception('errornotavailable', 'local_annotator');
        }
        $id = \local_annotator\local\collaboration\board_manager::column(
            $params['courseid'],
            $params['action'],
            $params['columnid'],
            $params['name'],
            $params['position']
        );
        return ['id' => $id];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['id' => new external_value(PARAM_INT, 'Column id, 0 after delete')]);
    }
}
