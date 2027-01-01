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

namespace local_annotator\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Privacy provider tests.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Export and delete for one user, leaving the other untouched.
     */
    public function test_export_and_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        /** @var \local_annotator_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('local_annotator');
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $u1 = $gen->create_and_enrol($course, 'student');
        $u2 = $gen->create_and_enrol($course, 'student');

        $group = $gen->create_group(['courseid' => $course->id, 'name' => 'Lab 1']);
        $i1 = $plugingen->create_item(['contextid' => $context->id, 'userid' => $u1->id, 'notebody' => 'Note of u1',
            'groupid' => $group->id, 'visibility' => 'shared']);
        $i2 = $plugingen->create_item(['contextid' => $context->id, 'userid' => $u2->id, 'visibility' => 'shared']);
        $DB->insert_record('local_annotator_replies', (object)['itemid' => $i2->id, 'userid' => $u1->id, 'body' => 'Reply',
            'bodyformat' => FORMAT_PLAIN, 'status' => 0, 'timecreated' => time(), 'timemodified' => time()]);

        $contexts = provider::get_contexts_for_userid($u1->id);
        $this->assertContains($context->id, array_map('intval', $contexts->get_contextids()));

        $userlist = new userlist($context, 'local_annotator');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$u1->id, $u2->id], array_map('intval', $userlist->get_userids()));

        $this->setUser($u1);
        provider::export_user_data(new approved_contextlist($u1, 'local_annotator', [$context->id]));
        $writer = writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $notes = $writer->get_data([
            get_string('pluginname', 'local_annotator'),
            get_string('privacy:annotations', 'local_annotator'),
        ])->annotations;
        $this->assertCount(1, $notes);
        $this->assertSame(['Note of u1', 'Lab 1'], [$notes[0]['note'], $notes[0]['group']]);

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_annotator', [$context->id]));
        $this->assertFalse($DB->record_exists('local_annotator_items', ['id' => $i1->id]));
        $this->assertFalse($DB->record_exists('local_annotator_replies', ['userid' => $u1->id]));
        $this->assertTrue($DB->record_exists('local_annotator_items', ['id' => $i2->id]));

        provider::delete_data_for_users(new approved_userlist($context, 'local_annotator', [$u2->id]));
        $this->assertFalse($DB->record_exists('local_annotator_items', ['id' => $i2->id]));
    }

    /**
     * People who only arranged cards on the board are found, and the reference can be removed.
     */
    public function test_board_cards(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        /** @var \local_annotator_generator $plugingen */
        $plugingen = $gen->get_plugin_generator('local_annotator');
        $course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $course->id]);
        $author = $gen->create_and_enrol($course, 'student');
        $arranger = $gen->create_and_enrol($course, 'student');
        $item = $plugingen->create_item(['contextid' => \context_module::instance($page->cmid)->id,
            'userid' => $author->id, 'visibility' => 'shared']);
        $columnid = $DB->insert_record('local_annotator_boardcols', (object)['courseid' => $course->id, 'name' => 'Ideas',
            'sortorder' => 0, 'usermodified' => 0, 'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('local_annotator_boardcards', (object)['columnid' => $columnid, 'itemid' => $item->id,
            'sortorder' => 0, 'usermodified' => $arranger->id, 'timemodified' => time()]);

        $context = \context_course::instance($course->id);
        $this->assertEquals([$context->id], provider::get_contexts_for_userid($arranger->id)->get_contextids());
        $userlist = new userlist($context, 'local_annotator');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$arranger->id], $userlist->get_userids());
        provider::export_user_data(new approved_contextlist($arranger, 'local_annotator', [$context->id]));
        $exported = writer::with_context($context)->get_data([
            get_string('pluginname', 'local_annotator'), get_string('privacy:changes', 'local_annotator'),
        ]);
        $this->assertSame('Ideas', $exported->cards[0]['column']);
        provider::delete_data_for_all_users_in_context($context);
        $this->assertFalse($DB->record_exists('local_annotator_boardcards', ['usermodified' => $arranger->id]));
        $this->assertTrue($DB->record_exists('local_annotator_boardcards', ['itemid' => $item->id]));
    }
}
