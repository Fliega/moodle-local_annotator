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

use local_annotator\external\add_reply;
use local_annotator\local\collaboration\notifier;
use local_annotator\local\policy\policy_resolver;

/**
 * Tests for messages about replies and prompts: who gets them, and what they hold.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\collaboration\notifier
 * @covers     \local_annotator\task\notify_prompt
 */
final class notifier_test extends \advanced_testcase {
    /** @var \stdClass Course with the shared layer. */
    private \stdClass $course;
    /** @var \context_module Page of the course. */
    private \context_module $context;

    /**
     * A course with the shared layer and messages switched on.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        set_config('notifyreplies', 1, 'local_annotator');
        set_config('notifyprompts', 1, 'local_annotator');
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->context = \context_module::instance($gen->create_module('page', ['course' => $this->course->id])->cmid);
    }

    /**
     * Stores a note.
     *
     * @param \stdClass $author
     * @param string $visibility
     * @return \stdClass
     */
    private function item(\stdClass $author, string $visibility): \stdClass {
        return $this->getDataGenerator()->get_plugin_generator('local_annotator')->create_item([
            'contextid' => $this->context->id, 'userid' => $author->id, 'visibility' => $visibility,
            'quoteexact' => 'Significant at p<0.05', 'notebody' => 'Is n<30 & enough?',
        ]);
    }

    /**
     * Writes a reply and returns the messages it caused.
     *
     * @param \stdClass $sender
     * @param \stdClass $item
     * @return \stdClass[]
     */
    private function reply(\stdClass $sender, \stdClass $item): array {
        $this->setUser($sender);
        policy_resolver::reset_memo();
        $sink = $this->redirectMessages();
        add_reply::execute((int)$item->id, 'No, x<y & "z" 🙂');
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * The author reads the reply as it was typed, without the name of a classmate when names are off.
     */
    public function test_reply(): void {
        $gen = $this->getDataGenerator();
        $ann = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Ann', 'lastname' => "O'Brien"]);
        $zoe = $gen->create_and_enrol($this->course, 'student', ['firstname' => 'Zoë', 'lastname' => 'Łukasik']);
        set_config('showauthors', 0, 'local_annotator');
        $item = $this->item($ann, 'shared');
        $messages = $this->reply($zoe, $item);
        $this->assertSame([(int)$ann->id], array_map('intval', array_column($messages, 'useridto')));
        $this->assertStringContainsString('No, x<y & "z" 🙂', $messages[0]->fullmessage);
        $this->assertStringContainsString('p<0.05', $messages[0]->fullmessage);
        $this->assertStringNotContainsString('Łukasik', $messages[0]->fullmessage . $messages[0]->subject);
        set_config('showauthors', 1, 'local_annotator');
        $this->assertStringContainsString('Zoë Łukasik', $this->reply($zoe, $item)[0]->fullmessage);
        // Nobody hears about the own reply.
        $this->assertSame([], $this->reply($ann, $item));
    }

    /**
     * Somebody who has left the course, or may not open the page any more, gets no texts from it.
     */
    public function test_author_has_no_access_any_more(): void {
        $gen = $this->getDataGenerator();
        $ann = $gen->create_and_enrol($this->course, 'student');
        $teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $item = $this->item($ann, 'shared');
        $this->assertCount(1, $this->reply($teacher, $item));

        set_coursemodule_visible($this->context->instanceid, 0);
        rebuild_course_cache($this->course->id, true);
        $this->assertSame([], $this->reply($teacher, $item));

        set_coursemodule_visible($this->context->instanceid, 1);
        rebuild_course_cache($this->course->id, true);
        $instance = current(array_filter(enrol_get_instances($this->course->id, true), static fn($i) => $i->enrol === 'manual'));
        enrol_get_plugin('manual')->unenrol_user($instance, $ann->id);
        $this->assertSame([], $this->reply($teacher, $item));
    }

    /**
     * A prompt reaches the people who can answer it at the time of sending.
     */
    public function test_prompt(): void {
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_and_enrol($this->course, 'editingteacher', ['firstname' => 'Rahel', 'lastname' => 'Zimmerli']);
        $ann = $gen->create_and_enrol($this->course, 'student');
        $gen->create_and_enrol($this->course, 'student', [], 'manual', 0, 0, ENROL_USER_SUSPENDED);
        $item = $this->item($teacher, 'prompt');
        $task = new \local_annotator\task\notify_prompt();
        $task->set_custom_data(['itemid' => $item->id]);
        $sink = $this->redirectMessages();
        $this->expectOutputRegex('/notified 1 users.*notified 0 users/s');
        $task->execute();
        $messages = $sink->get_messages();
        $this->assertSame([(int)$ann->id], array_map('intval', array_column($messages, 'useridto')));
        $this->assertStringContainsString('Is n<30 & enough?', $messages[0]->fullmessage);
        $this->assertStringContainsString('Rahel Zimmerli', $messages[0]->fullmessage);

        // The shared layer was switched off before the task ran.
        $sink->clear();
        policy_resolver::reset_memo();
        set_config('coursedefault', policy_resolver::MODE_PERSONAL, 'local_annotator');
        $task->execute();
        $this->assertSame([], $sink->get_messages());
    }
}
