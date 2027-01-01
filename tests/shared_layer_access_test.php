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
use local_annotator\external\create_annotation;
use local_annotator\external\delete_annotation;
use local_annotator\external\delete_reply;
use local_annotator\external\get_heatmap;
use local_annotator\external\get_page_annotations;
use local_annotator\external\get_thread;
use local_annotator\external\moderate;
use local_annotator\external\update_annotation;
use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\collaboration\board_manager;
use local_annotator\local\collaboration\heatmap_analyzer;
use local_annotator\local\collaboration\moderation_manager;
use local_annotator\local\collaboration\tour_manager;
use local_annotator\local\policy\policy_resolver;

/**
 * Who sees what in the shared layer: moderation, think first, groups and restricted sub pages.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\collaboration\annotation_manager
 * @covers     \local_annotator\local\collaboration\board_manager
 * @covers     \local_annotator\local\collaboration\heatmap_analyzer
 * @covers     \local_annotator\local\collaboration\moderation_manager
 * @covers     \local_annotator\local\collaboration\thread_manager
 * @covers     \local_annotator\local\collaboration\tour_manager
 * @covers     \local_annotator\local\policy\group_scope
 * @covers     \local_annotator\local\policy\page_access
 * @covers     \local_annotator\local\policy\policy_resolver
 * @covers     \local_annotator\local\safety\rate_limiter
 * @covers     \local_annotator\observer
 */
final class shared_layer_access_test extends \advanced_testcase {
    /** @var \stdClass Course with separate groups. */
    protected \stdClass $course;
    /** @var \context_module Page activity. */
    protected \context_module $context;
    /** @var \stdClass Editing teacher, sees all groups. */
    protected \stdClass $teacher;
    /** @var \stdClass Non-editing teacher in group A. */
    protected \stdClass $tutor;
    /** @var \stdClass Student in group A. */
    protected \stdClass $anna;
    /** @var \stdClass Student in group B. */
    protected \stdClass $ben;
    /** @var \stdClass Group A. */
    protected \stdClass $groupa;
    /** @var \stdClass Group B. */
    protected \stdClass $groupb;

    /**
     * Collaborative course with two separate groups.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        set_config('ratelimit', 0, 'local_annotator');
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $page = $gen->create_module('page', ['course' => $this->course->id]);
        $this->context = \context_module::instance($page->cmid);
        $this->teacher = $gen->create_and_enrol($this->course, 'editingteacher');
        $this->tutor = $gen->create_and_enrol($this->course, 'teacher');
        $this->anna = $gen->create_and_enrol($this->course, 'student');
        $this->ben = $gen->create_and_enrol($this->course, 'student');
        $this->groupa = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Alpha']);
        $this->groupb = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Beta']);
        $gen->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->anna->id]);
        $gen->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->tutor->id]);
        $gen->create_group_member(['groupid' => $this->groupb->id, 'userid' => $this->ben->id]);
    }

    /**
     * Switches the acting user.
     *
     * @param \stdClass $user
     */
    protected function act_as(\stdClass $user): void {
        $this->setUser($user);
        policy_resolver::reset_memo();
    }

    /**
     * Stores an annotation directly.
     *
     * @param \stdClass $user
     * @param string $visibility
     * @param array $extra
     * @return \stdClass
     */
    protected function item(\stdClass $user, string $visibility, array $extra = []): \stdClass {
        /** @var \local_annotator_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('local_annotator');
        $item = $generator->create_item($extra + ['contextid' => $this->context->id, 'userid' => $user->id,
            'visibility' => $visibility]);
        policy_resolver::reset_memo();
        return $item;
    }

    /**
     * Stores the course policy.
     *
     * @param array $settings
     */
    protected function set_policy(array $settings): void {
        $this->setAdminUser();
        policy_resolver::save(
            \context_course::instance($this->course->id),
            (object)($settings + ['mode' => policy_resolver::MODE_COLLAB])
        );
    }

    /**
     * Ids the user receives for a page.
     *
     * @param \stdClass $user
     * @param string $pagekey
     * @param \context|null $context
     * @return int[]
     */
    protected function visible_ids(\stdClass $user, string $pagekey = 'main', ?\context $context = null): array {
        $this->act_as($user);
        $page = get_page_annotations::execute(($context ?? $this->context)->id, $pagekey);
        return array_map('intval', array_column($page['items'], 'id'));
    }

    /**
     * Ids of the cards the user sees on the board.
     *
     * @param \stdClass $user
     * @return int[]
     */
    protected function board_ids(\stdClass $user): array {
        $this->act_as($user);
        $context = \context_course::instance($this->course->id);
        $board = board_manager::load(policy_resolver::resolve($context), $context, (int)$user->id);
        return array_map(static fn($card) => (int)$card->id, $board['inbox']);
    }

    /**
     * Asserts that a call is refused.
     *
     * @param callable $call
     * @param string $errorcode
     */
    protected function assert_refused(callable $call, string $errorcode = 'errornopermission'): void {
        try {
            $call();
            $this->fail('Exception expected');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Taking a hidden note back and sharing it again does not publish it.
     */
    public function test_hidden_note_stays_hidden(): void {
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groupa->id, 'userid' => $this->ben->id]);
        $item = $this->item($this->anna, 'shared', ['groupid' => $this->groupa->id]);
        $this->act_as($this->teacher);
        moderate::execute($item->id, 'hide');

        $this->act_as($this->anna);
        update_annotation::execute($item->id, visibility: 'personal');
        $result = update_annotation::execute($item->id, visibility: 'shared');
        $this->assertSame(annotation_manager::STATUS_HIDDEN, $result['status']);
        $result = update_annotation::execute($item->id, note: 'Changed');
        $this->assertSame(annotation_manager::STATUS_HIDDEN, $result['status']);
        $this->assertSame([], $this->visible_ids($this->ben));

        $this->act_as($this->teacher);
        moderate::execute($item->id, 'unhide');
        $this->assertSame([(int)$item->id], $this->visible_ids($this->ben));
    }

    /**
     * The word list is applied when a private note is shared, and also to the quote.
     */
    public function test_word_list_applies_on_share(): void {
        set_config('wordlist', 'darn', 'local_annotator');
        $innote = $this->item($this->anna, 'personal', ['notebody' => 'Well, darn it']);
        $inquote = $this->item($this->anna, 'personal', ['quoteexact' => 'oh darn']);
        $clean = $this->item($this->anna, 'personal', ['notebody' => 'Fine']);
        $this->act_as($this->anna);
        $this->assertSame(1, update_annotation::execute($innote->id, visibility: 'shared')['status']);
        $this->assertSame(1, update_annotation::execute($inquote->id, visibility: 'shared')['status']);
        $this->assertSame(0, update_annotation::execute($clean->id, visibility: 'shared')['status']);
    }

    /**
     * With approval on, a changed text needs a new approval. Other changes do not.
     */
    public function test_changed_text_needs_new_approval(): void {
        $this->set_policy(['premoderation' => 1]);
        $item = $this->item($this->anna, 'shared', ['groupid' => $this->groupa->id, 'notebody' => 'Approved']);
        $this->act_as($this->anna);
        $this->assertSame(0, update_annotation::execute($item->id, color: 'blue', note: 'Approved')['status']);
        $this->assertSame(1, update_annotation::execute($item->id, note: 'Something else')['status']);

        // Moderators do not wait for themselves.
        $own = $this->item($this->teacher, 'shared', ['notebody' => 'Mine']);
        $this->act_as($this->teacher);
        $this->assertSame(0, update_annotation::execute($own->id, note: 'Still mine')['status']);
    }

    /**
     * Sharing an existing private note counts as a post, private notes have a limit of their own.
     */
    public function test_rate_limit(): void {
        $first = $this->item($this->anna, 'personal');
        $second = $this->item($this->anna, 'personal');
        set_config('ratelimit', 1, 'local_annotator');
        $this->act_as($this->anna);
        local\safety\rate_limiter::hit((int)$this->anna->id, $this->context, true);
        local\safety\rate_limiter::hit((int)$this->anna->id, $this->context, true);
        update_annotation::execute($first->id, visibility: 'shared');
        $this->assert_refused(fn() => update_annotation::execute($second->id, visibility: 'shared'), 'errorratelimit');
    }

    /**
     * Authors cannot change prompts and shared notes after losing the capability.
     */
    public function test_editing_needs_the_capability(): void {
        global $DB;
        $prompt = $this->item($this->tutor, 'prompt');
        $shared = $this->item($this->tutor, 'shared', ['groupid' => $this->groupa->id]);
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('local/annotator:createprompts', CAP_PROHIBIT, $roleid, $this->context->id);
        assign_capability('local/annotator:share', CAP_PROHIBIT, $roleid, $this->context->id);
        $this->act_as($this->tutor);
        $this->assert_refused(fn() => update_annotation::execute($prompt->id, note: 'New'));
        $this->assert_refused(fn() => update_annotation::execute($shared->id, note: 'New'));
        $this->assertSame('personal', update_annotation::execute($shared->id, visibility: 'personal')['visibility']);
    }

    /**
     * Think first also holds on the board and for single threads.
     */
    public function test_think_first_everywhere(): void {
        $this->set_policy(['blindfirst' => 1, 'crossgroup' => 1]);
        $item = $this->item($this->anna, 'shared');
        $this->assertSame([], $this->board_ids($this->ben));
        $this->assert_refused(fn() => get_thread::execute($item->id));
        $this->assertSame([(int)$item->id], $this->board_ids($this->teacher));

        $own = $this->item($this->ben, 'shared');
        $this->assertEqualsCanonicalizing([(int)$item->id, (int)$own->id], $this->board_ids($this->ben));
        $this->assertSame([], get_thread::execute($item->id)['replies']);
    }

    /**
     * The approval queue only lists what the moderator is responsible for.
     */
    public function test_queue_respects_groups(): void {
        $prompt = $this->item($this->teacher, 'prompt');
        $itema = $this->item($this->anna, 'shared', ['groupid' => $this->groupa->id, 'status' => 1]);
        $itemb = $this->item($this->ben, 'shared', ['groupid' => $this->groupb->id, 'status' => 1]);
        $this->set_policy(['premoderation' => 1]);
        $this->act_as($this->anna);
        $replya = add_reply::execute($prompt->id, 'From Alpha');
        $this->act_as($this->ben);
        $replyb = add_reply::execute($prompt->id, 'From Beta');

        $this->act_as($this->tutor);
        $queue = moderation_manager::queue((int)$this->course->id, (int)$this->tutor->id);
        $this->assertEquals([$itema->id], array_keys($queue['items']));
        $this->assertEquals([$replya['id']], array_keys($queue['replies']));
        $this->assertSame(1, get_page_annotations::execute($this->context->id, 'main')['pendingcount']);
        $this->assert_refused(fn() => moderate::execute($prompt->id, 'approve', $replyb['id']));
        $this->assert_refused(fn() => delete_reply::execute($replyb['id']));
        moderate::execute($prompt->id, 'approve', $replya['id']);

        $this->act_as($this->teacher);
        $queue = moderation_manager::queue((int)$this->course->id, (int)$this->teacher->id);
        $this->assertEqualsCanonicalizing([$itema->id, $itemb->id], array_keys($queue['items']));
        $this->assertEquals([$replyb['id']], array_keys($queue['replies']));
    }

    /**
     * Replies to a prompt are limited to own, staff and same group replies.
     */
    public function test_replies_respect_groups(): void {
        $prompt = $this->item($this->teacher, 'prompt');
        $this->act_as($this->ben);
        add_reply::execute($prompt->id, 'From Beta');
        $this->act_as($this->teacher);
        add_reply::execute($prompt->id, 'From the teacher');

        $this->act_as($this->anna);
        $this->assertCount(1, get_thread::execute($prompt->id)['replies']);
        add_reply::execute($prompt->id, 'From Alpha');
        $bodies = implode(' ', array_column(get_thread::execute($prompt->id)['replies'], 'bodyhtml'));
        $this->assertStringContainsString('From Alpha', $bodies);
        $this->assertStringContainsString('From the teacher', $bodies);
        $this->assertStringNotContainsString('From Beta', $bodies);
        $this->assertSame(2, get_page_annotations::execute($this->context->id, 'main')['items'][0]['replycount']);
        $this->act_as($this->tutor);
        $this->assertCount(2, get_thread::execute($prompt->id)['replies']);
        $this->act_as($this->teacher);
        $this->assertCount(3, get_thread::execute($prompt->id)['replies']);

        $this->set_policy(['crossgroup' => 1]);
        $this->act_as($this->anna);
        $this->assertCount(3, get_thread::execute($prompt->id)['replies']);
        $this->assertSame(3, get_page_annotations::execute($this->context->id, 'main')['items'][0]['replycount']);
    }

    /**
     * Heatmap figures are limited to the teacher's groups and to enough users.
     */
    public function test_heatmap_respects_groups_and_threshold(): void {
        set_config('heatmapthreshold', 2, 'local_annotator');
        set_config('heatmappersonal', 1, 'local_annotator');
        $extra = ['tag' => 'confused', 'blockkey' => '0.1'];
        $this->item($this->anna, 'personal', $extra);
        $this->item($this->ben, 'personal', $extra);

        // Two users in total, but only one of them in the group of the tutor.
        $this->act_as($this->tutor);
        $data = get_heatmap::execute($this->context->id, 'main', 0);
        $this->assertSame([], $data['blocks']);
        $this->assertSame(['annotators' => 0, 'confused' => 0, 'unanswered' => 0, 'threshold' => 2], $data['totals']);
        $this->assertSame([(int)$this->groupa->id], array_column($data['groups'], 'id'));
        $this->assertSame([], get_heatmap::execute($this->context->id, 'main', (int)$this->groupb->id)['blocks']);
        $this->assertSame([], heatmap_analyzer::course_hotspots((int)$this->course->id, (int)$this->tutor->id));

        $this->act_as($this->teacher);
        $data = get_heatmap::execute($this->context->id, 'main', 0);
        $this->assertCount(1, $data['blocks']);
        $this->assertSame(2, $data['totals']['confused']);
        $this->assertSame(0, get_heatmap::execute($this->context->id, 'main', (int)$this->groupb->id)['totals']['confused']);
        $this->assertCount(1, heatmap_analyzer::course_hotspots((int)$this->course->id, (int)$this->teacher->id));

        // A second member of the group makes the figures of the group available.
        $cara = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groupa->id, 'userid' => $cara->id]);
        $this->item($cara, 'personal', $extra);
        \cache::make('local_annotator', 'heatmap')->purge();
        $this->act_as($this->tutor);
        $data = get_heatmap::execute($this->context->id, 'main', 0);
        $this->assertSame(2, $data['blocks'][0]['users']);
        $this->assertSame(2, $data['totals']['confused']);
        $spots = heatmap_analyzer::course_hotspots((int)$this->course->id, (int)$this->tutor->id);
        $this->assertEquals(2, $spots[0]->users);
    }

    /**
     * Locking a course on site defaults keeps approval and think first.
     */
    public function test_lock_keeps_site_defaults(): void {
        set_config('defaultpremoderation', 1, 'local_annotator');
        set_config('defaultblindfirst', 1, 'local_annotator');
        $this->act_as($this->teacher);
        $coursecontext = \context_course::instance($this->course->id);
        policy_resolver::set_locked($coursecontext, true);
        $this->assertTrue(policy_resolver::resolve($this->context)->locked);
        policy_resolver::set_locked($coursecontext, false);
        $policy = policy_resolver::resolve($this->context);
        $this->assertFalse($policy->locked);
        $this->assertTrue($policy->premoderation);
        $this->assertTrue($policy->blindfirst);
        $this->assertTrue($policy->is_collaborative());
    }

    /**
     * An activity that follows the course can be locked on its own.
     */
    public function test_lock_of_inheriting_activity(): void {
        $this->act_as($this->teacher);
        policy_resolver::set_locked($this->context, true);
        $this->assertFalse(policy_resolver::resolve($this->context, (int)$this->anna->id)->can_share());
        $this->assertTrue(policy_resolver::resolve(
            \context_course::instance($this->course->id),
            (int)$this->anna->id
        )->can_share());
        policy_resolver::set_locked($this->context, false);
        $this->assertTrue(policy_resolver::resolve($this->context, (int)$this->anna->id)->can_share());
    }

    /**
     * Tours leave out stops the reader may not see.
     */
    public function test_tour_steps_respect_visibility(): void {
        $first = $this->item($this->teacher, 'prompt');
        $second = $this->item($this->teacher, 'prompt');
        $third = $this->item($this->ben, 'shared', ['groupid' => $this->groupb->id]);
        $this->act_as($this->tutor);
        $this->assertArrayNotHasKey($third->id, tour_manager::candidates($this->context));
        $this->act_as($this->teacher);
        tour_manager::save($this->context, (object)['name' => 'Tour', 'active' => 1, 'steps' => [
            ['itemid' => $first->id], ['itemid' => $second->id], ['itemid' => $third->id],
        ]]);

        $steps = function (\stdClass $user): array {
            $this->act_as($user);
            $tours = get_page_annotations::execute($this->context->id, 'main')['tours'];
            return array_column($tours[0]['steps'], 'itemid');
        };
        $this->assertSame([(int)$first->id, (int)$second->id], $steps($this->anna));
        $this->assertSame([(int)$first->id, (int)$second->id, (int)$third->id], $steps($this->ben));

        $this->act_as($this->ben);
        update_annotation::execute($third->id, visibility: 'personal');
        $this->assertSame([(int)$first->id, (int)$second->id], $steps($this->teacher));
    }

    /**
     * Items of a hidden book chapter are only shown to people who can open the chapter.
     */
    public function test_hidden_chapter(): void {
        $gen = $this->getDataGenerator();
        $book = $gen->create_module('book', ['course' => $this->course->id]);
        $context = \context_module::instance($book->cmid);
        $bookgen = $gen->get_plugin_generator('mod_book');
        $open = $bookgen->create_chapter(['bookid' => $book->id, 'pagenum' => 1]);
        $hidden = $bookgen->create_chapter(['bookid' => $book->id, 'pagenum' => 2, 'hidden' => 1]);
        $shown = $this->item($this->teacher, 'prompt', ['contextid' => $context->id, 'pagekey' => 'chapter:' . $open->id]);
        $secret = $this->item($this->teacher, 'prompt', ['contextid' => $context->id, 'pagekey' => 'chapter:' . $hidden->id]);

        $this->assertSame([(int)$shown->id], $this->visible_ids($this->anna, 'chapter:' . $open->id, $context));
        $this->assertSame([], $this->visible_ids($this->anna, 'chapter:' . $hidden->id, $context));
        $this->assertSame([(int)$shown->id], $this->board_ids($this->anna));
        $this->assert_refused(fn() => get_thread::execute($secret->id));
        $this->assertSame([(int)$secret->id], $this->visible_ids($this->teacher, 'chapter:' . $hidden->id, $context));
    }

    /**
     * Quotes from a Q&A discussion are shown after the student has answered.
     */
    public function test_question_and_answer_forum(): void {
        global $CFG;
        $this->set_policy(['crossgroup' => 1]);
        $gen = $this->getDataGenerator();
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'type' => 'qanda']);
        $context = \context_module::instance($forum->cmid);
        $forumgen = $gen->get_plugin_generator('mod_forum');
        $discussion = $forumgen->create_discussion(['course' => $this->course->id, 'forum' => $forum->id,
            'userid' => $this->teacher->id]);
        $key = 'discussion:' . $discussion->id;
        $item = $this->item($this->anna, 'shared', ['contextid' => $context->id, 'pagekey' => $key]);

        $this->assertSame([], $this->visible_ids($this->ben, $key, $context));
        $this->assertSame([], $this->board_ids($this->ben));
        $forumgen->create_post(['discussion' => $discussion->id, 'parent' => $discussion->firstpost,
            'userid' => $this->ben->id, 'created' => time() - $CFG->maxeditingtime - MINSECS]);
        $this->assertSame([(int)$item->id], $this->visible_ids($this->ben, $key, $context));
        $this->assertSame([(int)$item->id], $this->board_ids($this->ben));
    }

    /**
     * Notes without a group are not opened to all groups.
     */
    public function test_notes_without_group(): void {
        global $CFG;
        $gen = $this->getDataGenerator();
        $loner = $gen->create_and_enrol($this->course, 'student');
        $beata = $gen->create_and_enrol($this->course, 'student');
        $second = $gen->create_group(['courseid' => $this->course->id, 'name' => 'Gamma']);
        $gen->create_group_member(['groupid' => $second->id, 'userid' => $beata->id]);
        $gen->create_group_member(['groupid' => $second->id, 'userid' => $this->ben->id]);

        $note = $this->item($this->ben, 'shared', ['groupid' => $this->groupb->id]);
        $alone = $this->item($loner, 'shared');
        $staff = $this->item($this->teacher, 'shared');
        require_once($CFG->dirroot . '/group/lib.php');
        groups_delete_group($this->groupb->id);

        $this->assertSame([(int)$staff->id], $this->visible_ids($this->anna));
        $this->assertSame([(int)$staff->id], $this->board_ids($this->anna));
        // Beata still shares another group with the author.
        $this->assertEqualsCanonicalizing([(int)$note->id, (int)$staff->id], $this->visible_ids($beata));
        $this->assertEqualsCanonicalizing([(int)$alone->id, (int)$staff->id], $this->visible_ids($loner));
        $this->assertCount(3, $this->visible_ids($this->teacher));
    }

    /**
     * A group for messages separates nobody: it opens no notes, figures or names of the people in it.
     */
    public function test_message_groups(): void {
        global $DB;
        set_config('heatmapthreshold', 1, 'local_annotator');
        $gen = $this->getDataGenerator();
        // The name puts it in front of the real group, where a new note would be filed.
        $lunch = $gen->create_group(['courseid' => $this->course->id, 'name' => 'A lunch table', 'participation' => 0]);
        foreach ([$this->anna, $this->ben, $this->tutor] as $person) {
            $gen->create_group_member(['groupid' => $lunch->id, 'userid' => $person->id]);
        }
        $this->act_as($this->anna);
        $anchor = ['exact' => 'p<0.05', 'prefix' => '', 'suffix' => '', 'start' => 3, 'end' => 9, 'blockkey' => '0.1'];
        $new = create_annotation::execute(
            $this->context->id,
            'main',
            '',
            'shared',
            'yellow',
            '',
            '',
            'For my lab',
            false,
            $anchor
        );
        $this->assertEquals($this->groupa->id, $DB->get_field('local_annotator_items', 'groupid', ['id' => $new['id']]));
        // Filed under the wrong group by an earlier version.
        $old = $this->item($this->anna, 'shared', ['groupid' => $lunch->id]);
        $other = $this->item($this->ben, 'shared', ['groupid' => $lunch->id]);

        $this->assertSame([(int)$other->id], $this->visible_ids($this->ben));
        $this->act_as($this->ben);
        $this->assert_refused(fn() => get_thread::execute((int)$old->id));
        $this->assertEqualsCanonicalizing([$new['id'], (int)$old->id], $this->visible_ids($this->tutor));
        $this->assertEqualsCanonicalizing([$new['id'], (int)$old->id], $this->board_ids($this->tutor));
        $this->assertCount(3, $this->visible_ids($this->teacher));

        $this->act_as($this->tutor);
        $heatmap = get_heatmap::execute($this->context->id, 'main', (int)$lunch->id);
        $this->assertSame(['Alpha'], array_column($heatmap['groups'], 'name'));
        $this->assertSame(1, $heatmap['totals']['annotators']);
        $this->act_as($this->teacher);
        $this->assertSame(['Alpha', 'Beta'], array_column(get_heatmap::execute($this->context->id, 'main')['groups'], 'name'));
    }

    /**
     * What everybody sees of a note after its author has moved to another group, or has left the course.
     */
    public function test_author_changes_group_or_leaves(): void {
        $this->act_as($this->anna);
        $item = $this->item($this->anna, 'shared', ['groupid' => $this->groupa->id]);
        $carla = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        groups_add_member($this->groupa->id, $carla->id);
        groups_remove_member($this->groupa->id, $this->anna->id);
        groups_add_member($this->groupb->id, $this->anna->id);
        policy_resolver::reset_memo();
        // The note belongs to the group it was written for.
        $this->assertSame([(int)$item->id], $this->visible_ids($carla));
        $this->assertSame([], $this->visible_ids($this->ben));
        // Sharing it anew takes it along.
        $this->act_as($this->anna);
        update_annotation::execute((int)$item->id, visibility: 'personal');
        update_annotation::execute((int)$item->id, visibility: 'shared');
        $this->assertSame([], $this->visible_ids($carla));
        $this->assertSame([(int)$item->id], $this->visible_ids($this->ben));

        $manual = enrol_get_plugin('manual');
        $instance = current(array_filter(enrol_get_instances($this->course->id, true), static fn($i) => $i->enrol === 'manual'));
        $manual->unenrol_user($instance, $this->ben->id);
        $this->act_as($this->ben);
        foreach (
            [
                fn() => get_page_annotations::execute($this->context->id, 'main'),
                fn() => get_thread::execute((int)$item->id),
                fn() => update_annotation::execute((int)$item->id, note: 'Mine now'),
            ] as $call
        ) {
            $this->assert_refused($call, 'requireloginerror');
        }
    }

    /**
     * Each kind of note against each role: who reads it, and who may change or delete it.
     *
     * @param string $visibility
     * @param string[] $readers
     * @dataProvider kinds_of_notes
     */
    public function test_readers_of_each_kind(string $visibility, array $readers): void {
        $author = in_array($visibility, ['prompt', 'teacher'], true) ? $this->teacher : $this->anna;
        $groupid = $visibility === 'shared' ? $this->groupa->id : 0;
        $item = $this->item($author, $visibility, ['groupid' => $groupid, 'notebody' => 'Text of the author']);
        $mate = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        groups_add_member($this->groupa->id, $mate->id);
        $people = ['teacher' => $this->teacher, 'tutor' => $this->tutor, 'anna' => $this->anna, 'mate' => $mate];
        $people['ben'] = $this->ben;
        $found = [];
        foreach ($people as $name => $person) {
            $onpage = $this->visible_ids($person) === [(int)$item->id];
            try {
                get_thread::execute((int)$item->id);
                $direct = true;
            } catch (\moodle_exception $e) {
                $direct = false;
            }
            // The list of a page and a call with the number of a note agree.
            $this->assertSame($onpage, $direct, $name);
            if ($onpage) {
                $found[] = $name;
            }
            if ((int)$person->id !== (int)$author->id) {
                $this->assert_refused(fn() => update_annotation::execute((int)$item->id, note: 'Changed by ' . $name));
            }
        }
        $this->assertSame($readers, $found);
        $this->act_as($mate);
        $this->assert_refused(fn() => delete_annotation::execute((int)$item->id));
    }

    /**
     * Kinds of notes and the people who read them.
     *
     * @return array
     */
    public static function kinds_of_notes(): array {
        return [
            'private' => ['personal', ['anna']],
            'group' => ['shared', ['teacher', 'tutor', 'anna', 'mate']],
            'prompt of the teacher' => ['prompt', ['teacher', 'tutor', 'anna', 'mate', 'ben']],
            'note among teachers' => ['teacher', ['teacher', 'tutor']],
        ];
    }

    /**
     * Notes on a page that is hidden or restricted later stay with their authors and are shown to nobody.
     */
    public function test_page_is_hidden_later(): void {
        global $DB;
        $item = $this->item($this->anna, 'shared', ['groupid' => $this->groupa->id]);
        set_coursemodule_visible($this->context->instanceid, 0);
        rebuild_course_cache($this->course->id, true);
        $this->act_as($this->anna);
        foreach (
            [
                fn() => get_page_annotations::execute($this->context->id, 'main'),
                fn() => update_annotation::execute((int)$item->id, note: 'Late'),
                fn() => delete_annotation::execute((int)$item->id),
            ] as $call
        ) {
            $this->assert_refused($call, 'requireloginerror');
        }
        $this->assertTrue($DB->record_exists('local_annotator_items', ['id' => $item->id]));
        $this->assertSame([(int)$item->id], $this->visible_ids($this->teacher));
    }

    /**
     * The word list sees everything that follows a less-than sign.
     */
    public function test_word_list_after_a_less_than_sign(): void {
        set_config('wordlist', 'idiot', 'local_annotator');
        $this->act_as($this->anna);
        foreach (['p<idiot', 'n<30, you idiot', '<b>IDIOT</b>'] as $text) {
            $item = $this->item($this->anna, 'personal', ['notebody' => $text]);
            $result = update_annotation::execute((int)$item->id, visibility: 'shared');
            $this->assertSame(annotation_manager::STATUS_PENDING, $result['status'], $text);
        }
        $item = $this->item($this->anna, 'personal', ['notebody' => 'p<0.05, idiotic']);
        $this->assertSame(
            annotation_manager::STATUS_ACTIVE,
            update_annotation::execute((int)$item->id, visibility: 'shared')['status']
        );
    }

    /**
     * A tutor gets no figures of a discussion that belongs to another group.
     */
    public function test_heatmap_of_a_discussion_of_others(): void {
        set_config('heatmapthreshold', 1, 'local_annotator');
        $gen = $this->getDataGenerator();
        $forum = $gen->create_module('forum', ['course' => $this->course->id, 'groupmode' => SEPARATEGROUPS]);
        $discussion = $gen->get_plugin_generator('mod_forum')->create_discussion([
            'course' => $this->course->id, 'forum' => $forum->id, 'userid' => $this->ben->id, 'groupid' => $this->groupb->id,
        ]);
        $context = \context_module::instance($forum->cmid);
        $key = 'discussion:' . $discussion->id;
        // The author was in the other group before.
        $this->item($this->anna, 'shared', ['contextid' => $context->id, 'pagekey' => $key, 'groupid' => $this->groupb->id]);
        $this->act_as($this->teacher);
        $this->assertSame(1, get_heatmap::execute($context->id, $key)['totals']['annotators']);
        $this->act_as($this->tutor);
        $this->assert_refused(fn() => get_heatmap::execute($context->id, $key));
    }

    /**
     * The name of a tour stays as it was typed.
     */
    public function test_name_of_a_tour(): void {
        $this->act_as($this->teacher);
        $steps = array_map(fn($i) => ['itemid' => $this->item($this->teacher, 'prompt')->id, 'hint' => 'n<' . $i], [10, 20, 30]);
        \local_annotator\local\collaboration\tour_manager::save(
            $this->context,
            (object)['name' => 'Significant: p<0.05 & more', 'active' => 1, 'steps' => $steps]
        );
        $this->act_as($this->ben);
        $tours = get_page_annotations::execute($this->context->id, 'main')['tours'];
        $this->assertSame(['Significant: p<0.05 & more'], array_column($tours, 'name'));
        $this->assertSame(['n<10', 'n<20', 'n<30'], array_column($tours[0]['steps'], 'hint'));
    }
}
