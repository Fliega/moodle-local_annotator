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
 * Returns the replies of a shared note or prompt.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_thread extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Item id'),
        ]);
    }

    /**
     * Loads the thread.
     *
     * @param int $itemid
     * @return array
     */
    public static function execute(int $itemid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['itemid' => $itemid]);
        [$item, $context, $policy] = external_helper::prepare_item($params['itemid']);
        $thread = \local_annotator\local\collaboration\thread_manager::get_thread($policy, $context, $item, (int)$USER->id);
        return [
            'replies' => array_map(static fn($r) => [
                'id' => (int)$r->id,
                'authorname' => $r->authorname,
                'bodyhtml' => $r->bodyhtml,
                'isown' => (bool)$r->isown,
                'pending' => (bool)$r->pending,
                'candelete' => (bool)$r->candelete,
                'timecreated' => (int)$r->timecreated,
            ], $thread['replies']),
            'blindlocked' => $thread['blindlocked'],
            'hiddencount' => $thread['hiddencount'],
            'canreply' => $policy->can_reply() && !$item->locked,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'replies' => new external_multiple_structure(self::reply_structure()),
            'blindlocked' => new external_value(PARAM_BOOL, 'Replies hidden until the user answers'),
            'hiddencount' => new external_value(PARAM_INT, 'Number of hidden replies'),
            'canreply' => new external_value(PARAM_BOOL, 'User may reply now'),
        ]);
    }

    /**
     * Structure of one reply, shared with add_reply.
     *
     * @return external_single_structure
     */
    public static function reply_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Reply id'),
            'authorname' => new external_value(PARAM_TEXT, 'Author'),
            'bodyhtml' => new external_value(PARAM_RAW, 'Formatted reply'),
            'isown' => new external_value(PARAM_BOOL, 'Own reply'),
            'pending' => new external_value(PARAM_BOOL, 'Waiting for approval'),
            'candelete' => new external_value(PARAM_BOOL, 'May delete'),
            'timecreated' => new external_value(PARAM_INT, 'Created'),
        ]);
    }
}
