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
 * Adds a reply to a shared note or prompt.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class add_reply extends external_api {

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Item id'),
            'body' => new external_value(PARAM_RAW, 'Reply, plain text'),
        ]);
    }

    /**
     * Stores the reply.
     *
     * @param int $itemid
     * @param string $body
     * @return array
     */
    public static function execute(int $itemid, string $body): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), ['itemid' => $itemid, 'body' => $body]);
        [$item, $context, $policy] = external_helper::prepare_item($params['itemid']);
        $reply = \local_annotator\local\collaboration\thread_manager::add_reply($policy, $context, $item, $params['body']);
        return [
            'id' => (int)$reply->id,
            'authorname' => fullname($USER),
            'bodyhtml' => format_text($reply->body, (int)$reply->bodyformat, ['context' => $context]),
            'isown' => true,
            'pending' => (int)$reply->status !== 0,
            'candelete' => true,
            'timecreated' => (int)$reply->timecreated,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return get_thread::reply_structure();
    }
}
