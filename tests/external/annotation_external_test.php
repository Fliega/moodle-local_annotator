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
use local_annotator\local\collaboration\tour_manager;
use local_annotator\local\policy\policy_resolver;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the external API: permissions, moderation, blind first, groups and XSS.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\external\create_annotation
 * @covers     \local_annotator\external\get_page_annotations
 * @covers     \local_annotator\external\get_thread
 * @covers     \local_annotator\external\add_reply
 * @covers     \local_annotator\external\delete_annotation
 * @covers     \local_annotator\local\collaboration\annotation_manager
 * @covers     \local_annotator\local\collaboration\thread_manager
 */
final class annotation_external_test extends \externallib_advanced_testcase {
    /** @var \stdClass */
    protected \stdClass $course;
    /** @var \context_module */
    protected \context_module $context;
    /** @var \stdClass */
    protected \stdClass $teacher;
    /** @var \stdClass */
    protected \stdClass $s1;
    /** @var \stdClass */
    protected \stdClass $s2;

    /**
     * Collaborative course with one page, a teacher and two students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        set_config('ratelimit', 0, 'local_annotator');
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $page = $gen->create_module('page', ['course' => $this->course->id]);
        $this->context = \context_module::instance($page->cmid);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->s1 = $gen->create_and_enrol($this->course, 'student');
        $this->s2 = $gen->create_and_enrol($this->course, 'student');
    }

    /**
     * Calls create_annotation as the current user.
     *
     * @param string $visibility
     * @param string $note
     * @param array $extra
     * @return array
     */
    protected function create(string $visibility, string $note = '', array $extra = []): array {
        policy_resolver::reset_memo();
        $result = create_annotation::execute(
            $this->context->id,
            'main',
            '/mod/page/view.php?id=1',
            $visibility,
            $extra['color'] ?? 'yellow',
            $extra['tag'] ?? '',
            '',
            $note,
            $extra['blindfirst'] ?? false,
            ['exact' => 'Working memory', 'prefix' => '', 'suffix' => '', 'start' => 0, 'end' => 14, 'blockkey' => '0']
        );
        return external_api::clean_returnvalue(create_annotation::execute_returns(), $result);
    }

    /**
     * Loads the page as the current user.
     *
     * @return array
     */
    protected function load(): array {
        policy_resolver::reset_memo();
        $result = get_page_annotations::execute($this->context->id, 'main');
        return external_api::clean_returnvalue(get_page_annotations::execute_returns(), $result);
    }

    /**
     * Private notes stay private, shared notes are visible.
     */
    public function test_private_and_shared(): void {
        $this->setUser($this->s1);
        $this->create('personal', 'my secret');
        $this->create('shared', 'for everyone');
        $this->setUser($this->s2);
        $page = $this->load();
        $this->assertCount(1, $page['items']);
        $this->assertSame('shared', $page['items'][0]['visibility']);
        $this->assertArrayNotHasKey('note', $page['items'][0]);
    }

    /**
     * Notes are plain text: markup is escaped on output.
     */
    public function test_note_is_escaped(): void {
        $this->setUser($this->s1);
        $item = $this->create('shared', '<script>alert(1)</script><img src=x onerror=alert(1)>');
        $this->assertStringNotContainsString('<script', $item['notehtml']);
        $this->assertStringNotContainsString('<img', $item['notehtml']);
        $this->assertStringContainsString('&lt;script&gt;', $item['notehtml']);
    }

    /**
     * Students cannot post prompts or teaching notes.
     */
    public function test_student_cannot_prompt(): void {
        $this->setUser($this->s1);
        $this->expectException(\moodle_exception::class);
        $this->create('prompt', 'Why?');
    }

    /**
     * Teaching notes are invisible to students.
     */
    public function test_teaching_notes_hidden(): void {
        $this->setUser($this->teacher);
        $this->create('teacher', 'Explain the diagram on Tuesday');
        $this->setUser($this->s1);
        $this->assertCount(0, $this->load()['items']);
        $this->setUser($this->teacher);
        $this->assertCount(1, $this->load()['items']);
    }

    /**
     * Pre moderation holds shared notes back.
     */
    public function test_premoderation(): void {
        $this->setAdminUser();
        policy_resolver::save(
            \context_course::instance($this->course->id),
            (object)['mode' => policy_resolver::MODE_COLLAB, 'premoderation' => 1]
        );
        $this->setUser($this->s1);
        $item = $this->create('shared', 'Needs approval');
        $this->assertSame(1, $item['status']);
        $this->setUser($this->s2);
        $this->assertCount(0, $this->load()['items']);
        $this->setUser($this->teacher);
        $this->assertCount(1, $this->load()['items']);
    }

    /**
     * Blind first: classmates' notes appear once the student shared one.
     */
    public function test_blind_first_page(): void {
        $this->setAdminUser();
        policy_resolver::save(
            \context_course::instance($this->course->id),
            (object)['mode' => policy_resolver::MODE_COLLAB, 'blindfirst' => 1]
        );
        $this->setUser($this->s1);
        $this->create('shared', 'First idea');
        $this->setUser($this->s2);
        $page = $this->load();
        $this->assertTrue($page['blindlocked']);
        $this->assertCount(0, $page['items']);
        $this->create('shared', 'My own idea');
        $page = $this->load();
        $this->assertFalse($page['blindlocked']);
        $this->assertCount(2, $page['items']);
    }

    /**
     * Blind first on a prompt hides replies until the student answered.
     */
    public function test_blind_first_prompt(): void {
        $this->setUser($this->teacher);
        $prompt = $this->create('prompt', 'What limits working memory?', ['blindfirst' => true]);
        $this->setUser($this->s1);
        policy_resolver::reset_memo();
        add_reply::execute($prompt['id'], 'Attention, I think.');
        $this->setUser($this->s2);
        policy_resolver::reset_memo();
        $thread = external_api::clean_returnvalue(get_thread::execute_returns(), get_thread::execute($prompt['id']));
        $this->assertTrue($thread['blindlocked']);
        $this->assertSame(1, $thread['hiddencount']);
        $this->assertCount(0, $thread['replies']);
        add_reply::execute($prompt['id'], 'Chunking.');
        policy_resolver::reset_memo();
        $thread = external_api::clean_returnvalue(get_thread::execute_returns(), get_thread::execute($prompt['id']));
        $this->assertFalse($thread['blindlocked']);
        $this->assertCount(2, $thread['replies']);
    }

    /**
     * Separate groups isolate shared notes.
     */
    public function test_group_isolation(): void {
        global $DB;
        $gen = $this->getDataGenerator();
        $DB->set_field('course', 'groupmode', SEPARATEGROUPS, ['id' => $this->course->id]);
        $DB->set_field('course', 'groupmodeforce', 1, ['id' => $this->course->id]);
        rebuild_course_cache($this->course->id, true);
        $ga = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Gruppe A']);
        $gb = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Group B']);
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $this->s1->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $this->s2->id]);

        $this->setUser($this->s1);
        $this->create('shared', 'Group A thought');
        $this->setUser($this->s2);
        $this->assertCount(0, $this->load()['items']);
        $this->setUser($this->teacher);
        $this->assertCount(1, $this->load()['items']);
    }

    /**
     * Students cannot delete other students' notes, teachers can moderate shared ones.
     */
    public function test_delete_permissions(): void {
        $this->setUser($this->s1);
        $item = $this->create('shared', 'Mine');
        $this->setUser($this->s2);
        policy_resolver::reset_memo();
        try {
            delete_annotation::execute($item['id']);
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame('errornopermission', $e->errorcode);
        }
        $this->setUser($this->teacher);
        policy_resolver::reset_memo();
        $this->assertTrue(delete_annotation::execute($item['id'])['success']);
    }

    /**
     * Partial updates through Moodle's call path keep every value in its own field.
     *
     * Regression test: optional parameters used to shift positions when keys were missing,
     * so a note ended up in "tag" and "Share" silently changed nothing.
     *
     * @covers \local_annotator\external\update_annotation
     */
    public function test_partial_update_via_call_external_function(): void {
        $this->setUser($this->s1);
        $_POST['sesskey'] = sesskey();
        $item = $this->create('personal', 'first');
        policy_resolver::reset_memo();

        $result = external_api::call_external_function(
            'local_annotator_update_annotation',
            ['id' => $item['id'], 'note' => 'what is this even about?!', 'labels' => '#midterm']
        );
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? ''));
        $this->assertSame('what is this even about?!', $result['data']['note']);
        $this->assertSame('midterm', $result['data']['labels']);
        $this->assertSame('', $result['data']['tag']);
        $this->assertSame('personal', $result['data']['visibility']);

        policy_resolver::reset_memo();
        $result = external_api::call_external_function(
            'local_annotator_update_annotation',
            ['id' => $item['id'], 'visibility' => 'shared']
        );
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? ''));
        $this->assertSame('shared', $result['data']['visibility']);
        $this->assertSame('yellow', $result['data']['color']);
    }

    /**
     * Labels keep letters of every language.
     */
    public function test_labels_in_other_languages(): void {
        $this->setUser($this->s1);
        $item = $this->create('personal', 'first');
        policy_resolver::reset_memo();
        $result = update_annotation::execute($item['id'], null, null, '#Prüfung, ذاكرة 記憶 <b>x</b> n<30 exam-2');
        $result = external_api::clean_returnvalue(update_annotation::execute_returns(), $result);
        $this->assertSame('prüfung ذاكرة 記憶 bxb n30 exam-2', $result['labels']);
    }

    /**
     * A "<" in a passage of a tour, in a hint or in the name of a person does not stop the page for everybody.
     *
     * @covers \local_annotator\local\collaboration\tour_manager
     */
    public function test_less_than_sign_in_texts(): void {
        global $DB;
        $DB->set_field('user', 'firstname', '<b>Ann</b>', ['id' => $this->teacher->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_annotator');
        $steps = [];
        for ($i = 0; $i < 3; $i++) {
            $item = $generator->create_item([
                'contextid' => $this->context->id, 'userid' => $this->teacher->id, 'visibility' => 'prompt',
                'quoteexact' => 'significant (p<0.05) ' . str_repeat('and more ', 20),
            ]);
            $steps[] = ['itemid' => $item->id, 'hint' => 'Only for n<30'];
        }
        $this->setUser($this->teacher);
        tour_manager::save($this->context, (object)['name' => 'Tour', 'active' => 1, 'steps' => $steps]);

        $this->setUser($this->s1);
        $page = $this->load();
        $this->assertCount(3, $page['items']);
        $this->assertStringContainsString('<b>Ann</b>', $page['items'][0]['authorname']);
        $this->assertSame('Only for n<30', $page['tours'][0]['steps'][0]['hint']);
        $this->assertStringStartsWith('significant (p<0.05) and', $page['tours'][0]['steps'][0]['quote']);
    }

    /**
     * Locked sessions reject new shared content but keep private notes working.
     */
    public function test_locked_session(): void {
        $this->setAdminUser();
        policy_resolver::set_locked(\context_course::instance($this->course->id), true);
        $this->setUser($this->s1);
        $this->create('personal', 'Still fine');
        $this->expectException(\moodle_exception::class);
        $this->create('shared', 'Too late');
    }
}
