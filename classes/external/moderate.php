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
 * Moderation actions on shared notes, prompts and pending replies.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class moderate extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'action' => new external_value(PARAM_ALPHA, 'approve, hide, unhide, feature, unfeature, lock, unlock'),
            'replyid' => new external_value(PARAM_INT, 'Reply id when moderating a reply', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Applies the action.
     *
     * @param int $itemid
     * @param string $action
     * @param int $replyid
     * @return array
     */
    public static function execute(int $itemid, string $action, int $replyid = 0): array {
        global $DB;
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['itemid' => $itemid, 'action' => $action, 'replyid' => $replyid]
        );
        [$item, $context, $policy] = external_helper::prepare_item($params['itemid']);
        require_capability('local/annotator:moderate', $context);
        $manager = \local_annotator\local\collaboration\moderation_manager::class;
        if ($params['replyid']) {
            $reply = $DB->get_record(
                'local_annotator_replies',
                ['id' => $params['replyid'], 'itemid' => $item->id],
                '*',
                MUST_EXIST
            );
            $manager::apply_reply($policy, $context, $reply, $params['action']);
        } else {
            $manager::apply($policy, $context, $item, $params['action']);
        }
        return ['success' => true];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['success' => new external_value(PARAM_BOOL, 'Done')]);
    }
}
