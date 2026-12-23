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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/phpunit/classes/restore_date_testcase.php');

/**
 * Restored annotations hold only values the plugin itself would store.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_local_annotator_plugin
 */
final class restore_test extends \restore_date_testcase {
    /**
     * Foreign links and unknown choices in a backup are replaced.
     */
    public function test_values_are_cleaned(): void {
        global $DB;
        [$course, $page] = $this->create_course_and_module('page');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \local_annotator_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_annotator');
        $context = \context_module::instance($page->cmid);
        $base = ['contextid' => $context->id, 'userid' => $student->id];
        $generator->create_item($base + ['notebody' => 'crafted', 'pageurl' => 'https://example.com/mod/page/view.php',
            'visibility' => 'everyone', 'color' => 'x"y', 'noteformat' => FORMAT_HTML, 'status' => 9]);
        $generator->create_item($base + ['notebody' => 'normal', 'pageurl' => '/mod/page/view.php?id=' . $page->cmid,
            'visibility' => 'shared', 'color' => 'blue']);

        $newcourseid = $this->backup_and_restore($course);
        $items = [];
        foreach ($DB->get_records('local_annotator_items', ['courseid' => $newcourseid]) as $item) {
            $items[$item->notebody] = $item;
        }
        $this->assertCount(2, $items);
        $this->assertSame('', $items['crafted']->pageurl);
        $this->assertSame('personal', $items['crafted']->visibility);
        $this->assertSame('yellow', $items['crafted']->color);
        $this->assertEquals(FORMAT_PLAIN, $items['crafted']->noteformat);
        $this->assertEquals(1, $items['crafted']->status);
        $this->assertStringStartsWith('/mod/page/view.php', $items['normal']->pageurl);
        $this->assertSame('shared', $items['normal']->visibility);
        $this->assertSame('blue', $items['normal']->color);
    }
}
