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

use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;

/**
 * Tests for the four tier governance cascade and the exam exclusion.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\policy\policy_resolver
 * @covers     \local_annotator\local\policy\context_guard
 */
final class policy_resolver_test extends \advanced_testcase {

    /** @var \stdClass Course. */
    protected \stdClass $course;
    /** @var \stdClass Page activity. */
    protected \stdClass $page;
    /** @var \stdClass Student. */
    protected \stdClass $student;

    /**
     * Common setup.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        $this->course = $this->getDataGenerator()->create_course();
        $this->page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * The plugin is off after installation.
     */
    public function test_disabled_by_default(): void {
        $policy = policy_resolver::resolve(\context_module::instance($this->page->cmid), (int)$this->student->id);
        $this->assertSame(policy_resolver::MODE_DISABLED, $policy->mode);
        $this->assertFalse($policy->can_highlight());
    }

    /**
     * Site personal mode caps a collaborative course.
     */
    public function test_site_personal_is_a_ceiling(): void {
        set_config('sitemode', policy_resolver::MODE_PERSONAL, 'local_annotator');
        $this->setAdminUser();
        policy_resolver::save(\context_course::instance($this->course->id), (object)['mode' => policy_resolver::MODE_COLLAB]);
        $policy = policy_resolver::resolve(\context_module::instance($this->page->cmid), (int)$this->student->id);
        $this->assertSame(policy_resolver::MODE_PERSONAL, $policy->mode);
        $this->assertTrue($policy->can_highlight());
        $this->assertFalse($policy->can_share());
    }

    /**
     * An activity can narrow the course mode but not widen it.
     */
    public function test_activity_cannot_widen_course(): void {
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        $this->setAdminUser();
        $coursectx = \context_course::instance($this->course->id);
        $cmctx = \context_module::instance($this->page->cmid);

        policy_resolver::save($coursectx, (object)['mode' => policy_resolver::MODE_PERSONAL]);
        policy_resolver::save($cmctx, (object)['mode' => policy_resolver::MODE_COLLAB]);
        $this->assertSame(policy_resolver::MODE_PERSONAL, policy_resolver::effective_settings($cmctx)->mode);

        policy_resolver::save($coursectx, (object)['mode' => policy_resolver::MODE_COLLAB]);
        policy_resolver::save($cmctx, (object)['mode' => policy_resolver::MODE_DISABLED]);
        $this->assertSame(policy_resolver::MODE_DISABLED, policy_resolver::effective_settings($cmctx)->mode);

        policy_resolver::save($cmctx, (object)['mode' => policy_resolver::MODE_INHERIT]);
        $this->assertSame(policy_resolver::MODE_COLLAB, policy_resolver::effective_settings($cmctx)->mode);
    }

    /**
     * Course default applies when a course has no row.
     */
    public function test_course_default(): void {
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        $policy = policy_resolver::resolve(\context_module::instance($this->page->cmid), (int)$this->student->id);
        $this->assertTrue($policy->is_collaborative());
        $this->assertTrue($policy->can_share());
        $this->assertFalse($policy->can_create_prompts());
        $this->assertFalse($policy->can_view_heatmap());
    }

    /**
     * Time window: before the start nothing is shared, after the end it is read only.
     */
    public function test_time_window(): void {
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        $this->setAdminUser();
        $coursectx = \context_course::instance($this->course->id);
        policy_resolver::save($coursectx, (object)['mode' => policy_resolver::MODE_COLLAB, 'timestart' => time() + HOURSECS]);
        $policy = policy_resolver::resolve($coursectx, (int)$this->student->id);
        $this->assertFalse($policy->is_collaborative());
        $this->assertTrue($policy->can_highlight());

        policy_resolver::save($coursectx, (object)['mode' => policy_resolver::MODE_COLLAB, 'timeend' => time() - 1]);
        $policy = policy_resolver::resolve($coursectx, (int)$this->student->id);
        $this->assertTrue($policy->is_collaborative());
        $this->assertFalse($policy->is_writable());
        $this->assertFalse($policy->can_share());
    }

    /**
     * Locking the course freezes activities that inherit and those with their own mode.
     */
    public function test_lock_propagates(): void {
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        $this->setAdminUser();
        $coursectx = \context_course::instance($this->course->id);
        $cmctx = \context_module::instance($this->page->cmid);
        policy_resolver::save($coursectx, (object)['mode' => policy_resolver::MODE_COLLAB]);
        policy_resolver::save($cmctx, (object)['mode' => policy_resolver::MODE_COLLAB]);
        policy_resolver::set_locked($coursectx, true);
        $policy = policy_resolver::resolve($cmctx, (int)$this->student->id);
        $this->assertTrue($policy->locked);
        $this->assertFalse($policy->can_reply());
    }

    /**
     * Revoking a capability through an override wins over the policy.
     */
    public function test_capability_override(): void {
        global $DB;
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        $cmctx = \context_module::instance($this->page->cmid);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/annotator:share', CAP_PROHIBIT, $roleid, $cmctx->id);
        policy_resolver::reset_memo();
        $policy = policy_resolver::resolve($cmctx, (int)$this->student->id);
        $this->assertTrue($policy->can_highlight());
        $this->assertFalse($policy->can_share());
    }

    /**
     * Guests never get the layer.
     */
    public function test_guest_disabled(): void {
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        $policy = policy_resolver::resolve(\context_course::instance($this->course->id), (int)guest_user()->id);
        $this->assertFalse($policy->is_enabled());
    }

    /**
     * Quizzes are excluded even when an admin adds them to the module list.
     */
    public function test_quiz_hard_block(): void {
        set_config('modules', 'page,book,quiz,qbank', 'local_annotator');
        $this->assertFalse(context_guard::module_allowed('quiz'));
        $this->assertFalse(context_guard::module_allowed('qbank'));
        $this->assertTrue(context_guard::module_allowed('page'));
        $this->assertTrue(context_guard::is_forbidden_pagetype('mod-quiz-attempt'));
        $this->assertTrue(context_guard::is_forbidden_pagetype('question-edit'));
        $this->assertTrue(context_guard::is_forbidden_pagetype('mod-assign-grader'));
        $this->assertFalse(context_guard::is_forbidden_pagetype('mod-page-view'));

        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->expectException(\moodle_exception::class);
        context_guard::require_eligible_context(\context_module::instance($quiz->cmid));
    }

    /**
     * Page URL validation used for jump back links.
     */
    public function test_page_url_validation(): void {
        $this->assertTrue(context_guard::is_valid_page_url('/mod/book/view.php?id=3&chapterid=9'));
        $this->assertTrue(context_guard::is_valid_page_url('/mod/forum/discuss.php?d=4'));
        $this->assertTrue(context_guard::is_valid_page_url('/course/view.php?id=2'));
        $this->assertFalse(context_guard::is_valid_page_url('/mod/quiz/view.php?id=3'));
        $this->assertFalse(context_guard::is_valid_page_url('https://evil.example.com/mod/page/view.php'));
        $this->assertFalse(context_guard::is_valid_page_url('/admin/settings.php'));
        $this->assertFalse(context_guard::is_valid_page_url('javascript:alert(1)'));
    }
}
