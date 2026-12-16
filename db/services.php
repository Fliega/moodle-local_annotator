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

/**
 * External functions. All are AJAX only and require a logged in session.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_annotator_get_page_annotations' => [
        'classname' => \local_annotator\external\get_page_annotations::class,
        'description' => 'Returns the effective policy and the annotations the user may see on a page.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_create_annotation' => [
        'classname' => \local_annotator\external\create_annotation::class,
        'description' => 'Creates a highlight, note, prompt or teaching note.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_update_annotation' => [
        'classname' => \local_annotator\external\update_annotation::class,
        'description' => 'Updates colour, tag, labels, note text or visibility of an own annotation.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_delete_annotation' => [
        'classname' => \local_annotator\external\delete_annotation::class,
        'description' => 'Deletes an annotation with its replies and reactions.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_get_thread' => [
        'classname' => \local_annotator\external\get_thread::class,
        'description' => 'Returns the replies of a shared note or prompt, respecting blind first mode.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_add_reply' => [
        'classname' => \local_annotator\external\add_reply::class,
        'description' => 'Adds a reply to a shared note or prompt.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_delete_reply' => [
        'classname' => \local_annotator\external\delete_reply::class,
        'description' => 'Deletes a reply (author or moderator).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_toggle_reaction' => [
        'classname' => \local_annotator\external\toggle_reaction::class,
        'description' => 'Adds or removes an academic reaction.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_moderate' => [
        'classname' => \local_annotator\external\moderate::class,
        'description' => 'Approves, hides, features or locks a shared note.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/annotator:moderate',
    ],
    'local_annotator_get_heatmap' => [
        'classname' => \local_annotator\external\get_heatmap::class,
        'description' => 'Returns anonymous engagement and confusion aggregates for a page.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/annotator:viewheatmap',
    ],
    'local_annotator_board_move_card' => [
        'classname' => \local_annotator\external\board_move_card::class,
        'description' => 'Places a shared note on a synthesis board column.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_annotator_board_column' => [
        'classname' => \local_annotator\external\board_column::class,
        'description' => 'Creates, renames, moves or deletes a synthesis board column.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/annotator:createprompts',
    ],
    'local_annotator_set_lock' => [
        'classname' => \local_annotator\external\set_lock::class,
        'description' => 'Freezes or reopens the collaborative layer of a course or activity.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/annotator:moderate',
    ],
];
