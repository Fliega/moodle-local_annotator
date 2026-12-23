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
use local_annotator\local\external_helper;

/**
 * Adds or removes an academic reaction.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class toggle_reaction extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'reaction' => new external_value(PARAM_ALPHA, 'Reaction key'),
        ]);
    }

    /**
     * Toggles the reaction and returns the new count.
     *
     * @param int $itemid
     * @param string $reaction
     * @return array
     */
    public static function execute(int $itemid, string $reaction): array {
        global $DB;
        $params = self::validate_parameters(self::execute_parameters(), ['itemid' => $itemid, 'reaction' => $reaction]);
        [$item, $context, $policy] = external_helper::prepare_item($params['itemid']);
        $active = \local_annotator\local\collaboration\thread_manager::toggle_reaction(
            $policy,
            $context,
            $item,
            $params['reaction']
        );
        return [
            'active' => $active,
            'count' => $DB->count_records(
                'local_annotator_reactions',
                ['itemid' => $item->id, 'reaction' => $params['reaction']]
            ),
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'active' => new external_value(PARAM_BOOL, 'Reaction is set'),
            'count' => new external_value(PARAM_INT, 'New total'),
        ]);
    }
}
