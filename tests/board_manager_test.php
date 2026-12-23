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

namespace local_annotator;

use core_external\external_api;
use local_annotator\local\collaboration\board_manager;
use local_annotator\local\policy\policy_resolver;

/**
 * Synthesis board persistence: a moved card must be in the same place after a reload.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\collaboration\board_manager
 * @covers     \local_annotator\external\board_move_card
 */
final class board_manager_test extends \advanced_testcase {
    /**
     * Moves cards through the AJAX path and reloads the board.
     */
    public function test_move_persists_across_reload(): void {
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $cmcontext = \context_module::instance($page->cmid);
        /** @var \local_annotator_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('local_annotator');
        $a = $plugingen->create_item(['contextid' => $cmcontext->id, 'userid' => $teacher->id, 'visibility' => 'shared']);
        $b = $plugingen->create_item(['contextid' => $cmcontext->id, 'userid' => $teacher->id, 'visibility' => 'shared']);
        $c = $plugingen->create_item(['contextid' => $cmcontext->id, 'userid' => $teacher->id, 'visibility' => 'prompt']);

        $this->setUser($teacher);
        $_POST['sesskey'] = sesskey();
        board_manager::ensure_default_columns($course->id);
        $coursecontext = \context_course::instance($course->id);
        $columns = board_manager::load(policy_resolver::resolve($coursecontext), $coursecontext, (int)$teacher->id)['columns'];
        $target = $columns[1]['id'];

        foreach ([[$a->id, 0], [$b->id, 0], [$c->id, 1]] as [$itemid, $position]) {
            policy_resolver::reset_memo();
            $result = external_api::call_external_function(
                'local_annotator_board_move_card',
                ['courseid' => $course->id, 'itemid' => $itemid, 'columnid' => $target, 'position' => $position]
            );
            $this->assertFalse($result['error'], json_encode($result['exception'] ?? ''));
        }

        policy_resolver::reset_memo();
        $board = board_manager::load(policy_resolver::resolve($coursecontext), $coursecontext, (int)$teacher->id);
        $order = array_map(static fn($card) => (int)$card->id, $board['columns'][1]['cards']);
        $this->assertSame([(int)$b->id, (int)$c->id, (int)$a->id], $order);
        $this->assertCount(0, $board['inbox']);

        // Back to the inbox.
        policy_resolver::reset_memo();
        external_api::call_external_function(
            'local_annotator_board_move_card',
            ['courseid' => $course->id, 'itemid' => $c->id, 'columnid' => 0, 'position' => 0]
        );
        policy_resolver::reset_memo();
        $board = board_manager::load(policy_resolver::resolve($coursecontext), $coursecontext, (int)$teacher->id);
        $this->assertSame([(int)$c->id], array_map(static fn($card) => (int)$card->id, $board['inbox']));
    }
}
