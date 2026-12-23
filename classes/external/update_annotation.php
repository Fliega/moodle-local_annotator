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
 * Updates an own annotation.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class update_annotation extends external_api {
    /**
     * Parameters. Omitted or null values stay unchanged.
     *
     * Every parameter has a null default instead of VALUE_OPTIONAL. Moodle validates the
     * parameters and then calls execute() with array_values() of the result, so a missing
     * optional key would shift every later value into the wrong argument (a note ending up
     * in "tag"). With defaults the validated array always has all keys in declaration order.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'id' => new external_value(PARAM_INT, 'Item id'),
            'color' => new external_value(PARAM_ALPHA, 'Colour', VALUE_DEFAULT, null, NULL_ALLOWED),
            'tag' => new external_value(PARAM_ALPHA, 'Tag', VALUE_DEFAULT, null, NULL_ALLOWED),
            'labels' => new external_value(PARAM_TEXT, 'Labels', VALUE_DEFAULT, null, NULL_ALLOWED),
            'note' => new external_value(PARAM_RAW, 'Note, plain text', VALUE_DEFAULT, null, NULL_ALLOWED),
            'visibility' => new external_value(PARAM_ALPHA, 'personal or shared', VALUE_DEFAULT, null, NULL_ALLOWED),
        ]);
    }

    /**
     * Updates the annotation.
     *
     * @param int $id
     * @param string|null $color
     * @param string|null $tag
     * @param string|null $labels
     * @param string|null $note
     * @param string|null $visibility
     * @return array
     */
    public static function execute(
        int $id,
        ?string $color = null,
        ?string $tag = null,
        ?string $labels = null,
        ?string $note = null,
        ?string $visibility = null
    ): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            compact('id', 'color', 'tag', 'labels', 'note', 'visibility')
        );
        [$item, $context, $policy] = external_helper::prepare_item($params['id']);
        // Only the values the caller actually sent are changed.
        $changes = array_filter($params, static fn($v) => $v !== null);
        unset($changes['id']);
        $record = \local_annotator\local\collaboration\annotation_manager::update($policy, $context, $item, $changes);
        return external_helper::export_record($policy, $context, $record);
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return external_helper::item_structure();
    }
}
