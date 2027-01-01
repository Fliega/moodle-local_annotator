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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * A copy of a course with its people holds groups, threads, reactions, the board and tours, with the ids of the copy.
     */
    public function test_copy_is_complete(): void {
        global $DB;
        [$course, $page] = $this->create_course_and_module('page');
        $gen = $this->getDataGenerator();
        $context = \context_module::instance($page->cmid);
        $anna = $gen->create_and_enrol($course, 'student');
        $ben = $gen->create_and_enrol($course, 'student');
        $group = $gen->create_group(['courseid' => $course->id, 'name' => 'Alpha']);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $anna->id]);
        $plugingen = $gen->get_plugin_generator('local_annotator');
        $items = [];
        foreach (['First p<0.05', 'Second', 'Third 🙂'] as $text) {
            $items[] = $plugingen->create_item(['contextid' => $context->id, 'userid' => $anna->id, 'visibility' => 'shared',
                'groupid' => $group->id, 'notebody' => $text]);
        }
        // The author of this one is not part of the backup. The reply to it must not end up below another note.
        $lost = $plugingen->create_item(['contextid' => $context->id, 'userid' => 999999, 'visibility' => 'shared']);
        $now = time();
        foreach ([[$items[0], 'Below the first'], [$lost, 'Below the lost one']] as [$item, $body]) {
            $DB->insert_record('local_annotator_replies', ['itemid' => $item->id, 'parentid' => 0, 'userid' => $ben->id,
                'body' => $body, 'bodyformat' => FORMAT_PLAIN, 'status' => 0, 'timecreated' => $now, 'timemodified' => $now]);
            $DB->insert_record('local_annotator_reactions', ['itemid' => $item->id, 'userid' => $ben->id,
                'reaction' => 'insightful', 'timecreated' => $now]);
        }
        $this->setAdminUser();
        local\collaboration\board_manager::ensure_default_columns($course->id);
        $columnid = (int)$DB->get_field('local_annotator_boardcols', 'MAX(id)', ['courseid' => $course->id]);
        local\collaboration\board_manager::move_card($course->id, $items[1]->id, $columnid, 0);
        $tourid = $DB->insert_record('local_annotator_tours', ['courseid' => $course->id, 'cmid' => $page->cmid,
            'contextid' => $context->id, 'name' => 'n<30', 'intro' => '', 'introformat' => 1, 'active' => 1, 'userid' => 2,
            'timecreated' => $now, 'timemodified' => $now]);
        foreach ($items as $i => $item) {
            $DB->insert_record('local_annotator_toursteps', ['tourid' => $tourid, 'itemid' => $item->id, 'sortorder' => $i,
                'hint' => 'Step ' . $i]);
        }

        $newid = $this->backup_and_restore($course);
        $copies = array_values($DB->get_records('local_annotator_items', ['courseid' => $newid], 'id'));
        $this->assertSame(['First p<0.05', 'Second', 'Third 🙂'], array_column($copies, 'notebody'));
        $newgroup = $DB->get_field('groups', 'id', ['courseid' => $newid, 'name' => 'Alpha'], MUST_EXIST);
        $this->assertEquals([$newgroup], array_values(array_unique(array_column($copies, 'groupid'))));
        $ids = array_column($copies, 'id');
        [$insql, $params] = $DB->get_in_or_equal($ids);
        $this->assertEquals(
            [[$ids[0], 'Below the first']],
            array_map(
                static fn($r) => [$r->itemid, $r->body],
                array_values($DB->get_records_select('local_annotator_replies', "itemid $insql", $params))
            )
        );
        $this->assertSame(1, $DB->count_records_select('local_annotator_reactions', "itemid $insql", $params));
        $tour = $DB->get_record('local_annotator_tours', ['courseid' => $newid], '*', MUST_EXIST);
        $this->assertSame('n<30', $tour->name);
        $this->assertEquals(
            $ids,
            $DB->get_fieldset_select('local_annotator_toursteps', 'itemid', 'tourid = ? ORDER BY sortorder', [$tour->id])
        );
        $cards = $DB->get_records_select('local_annotator_boardcards', "itemid $insql", $params);
        $this->assertCount(1, $cards);
        $this->assertEquals($ids[1], reset($cards)->itemid);
        $this->assertEquals($newid, $DB->get_field('local_annotator_boardcols', 'courseid', ['id' => reset($cards)->columnid]));
    }

    /**
     * A book that comes back from the recycle bin has its notes on the right chapters, and the links open them.
     */
    public function test_back_from_the_recycle_bin(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('coursebinenable', 1, 'tool_recyclebin');
        set_config('backup_auto_storage', 0, 'backup');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $book = $gen->create_module('book', ['course' => $course->id]);
        $chapter = $gen->get_plugin_generator('mod_book')->create_chapter(['bookid' => $book->id, 'title' => 'Memory']);
        $gen->get_plugin_generator('local_annotator')->create_item([
            'contextid' => \context_module::instance($book->cmid)->id, 'userid' => $student->id,
            'pagekey' => 'chapter:' . $chapter->id,
            'pageurl' => "/mod/book/view.php?id={$book->cmid}&chapterid={$chapter->id}", 'notebody' => 'Seven items',
        ]);
        $actions = \core_courseformat\formatactions::cm($course->id);
        method_exists($actions, 'delete') ? $actions->delete($book->cmid) : course_delete_module($book->cmid);
        $this->assertSame(0, $DB->count_records('local_annotator_items'));
        $bin = new \tool_recyclebin\course_bin($course->id);
        foreach ($bin->get_items() as $deleted) {
            $bin->restore_item($deleted);
        }
        $new = $DB->get_record('book_chapters', ['title' => 'Memory'], '*', MUST_EXIST);
        $this->assertNotEquals($chapter->id, $new->id);
        $item = $DB->get_record('local_annotator_items', [], '*', MUST_EXIST);
        $this->assertSame('chapter:' . $new->id, $item->pagekey);
        $this->assertSame("/mod/book/view.php?id={$item->cmid}&chapterid={$new->id}", $item->pageurl);
    }
}
