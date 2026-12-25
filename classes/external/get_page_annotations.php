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
 * Returns the effective policy, annotations, tours and palette of one page.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_page_annotations extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course or module context id'),
            'pagekey' => new external_value(PARAM_TEXT, 'Sub page key'),
        ]);
    }

    /**
     * Loads the page.
     *
     * @param int $contextid
     * @param string $pagekey
     * @return array
     */
    public static function execute(int $contextid, string $pagekey): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'pagekey' => $pagekey]);
        [$context, $policy] = external_helper::prepare($params['contextid']);
        $manager = \local_annotator\local\collaboration\annotation_manager::class;

        $result = $manager::get_for_page($policy, $context, $params['pagekey'], (int)$USER->id);
        $items = array_map([external_helper::class, 'export_item'], $result['items']);

        $config = get_config('local_annotator');
        $palette = [];
        foreach ($manager::COLORS as $color) {
            $custom = trim((string)($config->{'label_' . $color} ?? ''));
            $palette[] = [
                'color' => $color,
                'label' => $custom !== '' ? format_string($custom, true, ['escape' => false])
                    : get_string('colormeaning_' . $color, 'local_annotator'),
            ];
        }
        $reactions = array_map(static fn($r) => [
            'type' => $r,
            'label' => get_string('reaction_' . $r, 'local_annotator'),
        ], $manager::enabled_reactions());

        $tours = $policy->cmid && $policy->is_collaborative()
            ? \local_annotator\local\collaboration\tour_manager::active_tours($policy, $context, (int)$USER->id) : [];

        $pending = 0;
        if ($policy->can_moderate()) {
            $pending = \local_annotator\local\collaboration\moderation_manager::pending_count(
                $policy->courseid,
                (int)$USER->id
            );
        }
        $courseid = $policy->courseid;
        return [
            'policy' => $policy->to_array(),
            'items' => $items,
            'blindlocked' => $result['blindlocked'],
            'palette' => $palette,
            'reactions' => $reactions,
            'tours' => $tours,
            'pendingcount' => $pending,
            'studyhuburl' => (new \moodle_url('/local/annotator/index.php', ['id' => $courseid]))->out(false),
            'workshopurl' => $policy->is_collaborative()
                ? (new \moodle_url('/local/annotator/workshop.php', ['id' => $courseid]))->out(false) : '',
            'tourseditorurl' => ($policy->cmid && $policy->can_create_prompts())
                ? (new \moodle_url('/local/annotator/tours.php', ['cmid' => $policy->cmid]))->out(false) : '',
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'policy' => external_helper::policy_structure(),
            'items' => new external_multiple_structure(external_helper::item_structure()),
            'blindlocked' => new external_value(PARAM_BOOL, 'Classmates hidden until the user shares'),
            'palette' => new external_multiple_structure(new external_single_structure([
                'color' => new external_value(PARAM_ALPHA, 'Colour key'),
                'label' => new external_value(PARAM_TEXT, 'Meaning'),
            ])),
            'reactions' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHA, 'Reaction key'),
                'label' => new external_value(PARAM_TEXT, 'Label'),
            ])),
            'tours' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Tour id'),
                'name' => new external_value(PARAM_TEXT, 'Name'),
                'steps' => new external_multiple_structure(new external_single_structure([
                    'itemid' => new external_value(PARAM_INT, 'Item id'),
                    'pagekey' => new external_value(PARAM_TEXT, 'Page key'),
                    'pageurl' => new external_value(PARAM_LOCALURL, 'Page url'),
                    'hint' => new external_value(PARAM_TEXT, 'Teacher hint'),
                    'quote' => new external_value(PARAM_TEXT, 'Short quote'),
                ])),
            ])),
            'pendingcount' => new external_value(PARAM_INT, 'Notes waiting for approval in the course'),
            'studyhuburl' => new external_value(PARAM_URL, 'Study hub'),
            'workshopurl' => new external_value(PARAM_RAW, 'Workshop, empty when not collaborative'),
            'tourseditorurl' => new external_value(PARAM_RAW, 'Tour editor, empty when not allowed'),
        ]);
    }
}
