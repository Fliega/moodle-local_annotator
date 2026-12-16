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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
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

        $i1 = $plugingen->create_item(['contextid' => $context->id, 'userid' => $u1->id, 'notebody' => 'Note of u1']);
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

        provider::delete_data_for_user(new approved_contextlist($u1, 'local_annotator', [$context->id]));
        $this->assertFalse($DB->record_exists('local_annotator_items', ['id' => $i1->id]));
        $this->assertFalse($DB->record_exists('local_annotator_replies', ['userid' => $u1->id]));
        $this->assertTrue($DB->record_exists('local_annotator_items', ['id' => $i2->id]));

        provider::delete_data_for_users(new approved_userlist($context, 'local_annotator', [$u2->id]));
        $this->assertFalse($DB->record_exists('local_annotator_items', ['id' => $i2->id]));
    }
}
