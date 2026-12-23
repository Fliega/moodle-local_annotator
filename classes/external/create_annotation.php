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
 * Creates a highlight, private note, shared note, prompt or teaching note.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class create_annotation extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context id'),
            'pagekey' => new external_value(PARAM_TEXT, 'Sub page key'),
            'pageurl' => new external_value(PARAM_LOCALURL, 'Page URL for jump back links', VALUE_DEFAULT, ''),
            'visibility' => new external_value(PARAM_ALPHA, 'personal, shared, prompt or teacher'),
            'color' => new external_value(PARAM_ALPHA, 'Colour', VALUE_DEFAULT, 'yellow'),
            'tag' => new external_value(PARAM_ALPHA, 'Semantic tag', VALUE_DEFAULT, ''),
            'labels' => new external_value(PARAM_TEXT, 'Personal labels', VALUE_DEFAULT, ''),
            'note' => new external_value(PARAM_RAW, 'Note, plain text', VALUE_DEFAULT, ''),
            'blindfirst' => new external_value(PARAM_BOOL, 'Prompts: hide replies until answered', VALUE_DEFAULT, false),
            'anchor' => new external_single_structure([
                'exact' => new external_value(PARAM_RAW, 'Quoted text'),
                'prefix' => new external_value(PARAM_RAW, 'Text before', VALUE_DEFAULT, ''),
                'suffix' => new external_value(PARAM_RAW, 'Text after', VALUE_DEFAULT, ''),
                'start' => new external_value(PARAM_INT, 'Start offset'),
                'end' => new external_value(PARAM_INT, 'End offset'),
                'blockkey' => new external_value(PARAM_RAW, 'Block path', VALUE_DEFAULT, ''),
            ]),
        ]);
    }

    /**
     * Creates the annotation.
     *
     * @param int $contextid
     * @param string $pagekey
     * @param string $pageurl
     * @param string $visibility
     * @param string $color
     * @param string $tag
     * @param string $labels
     * @param string $note
     * @param bool $blindfirst
     * @param array $anchor
     * @return array
     */
    public static function execute(
        int $contextid,
        string $pagekey,
        string $pageurl,
        string $visibility,
        string $color,
        string $tag,
        string $labels,
        string $note,
        bool $blindfirst,
        array $anchor
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'contextid',
            'pagekey',
            'pageurl',
            'visibility',
            'color',
            'tag',
            'labels',
            'note',
            'blindfirst',
            'anchor'
        ));
        [$context, $policy] = external_helper::prepare($params['contextid']);
        $record = \local_annotator\local\collaboration\annotation_manager::create($policy, $context, $params);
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
