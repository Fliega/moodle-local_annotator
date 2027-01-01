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

use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\collaboration\board_manager;
use local_annotator\local\policy\policy_resolver;
use local_annotator\task\retention_cleanup;

/**
 * Tests for what remains when people, groups, activities or courses are deleted, and when notes expire.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\observer
 * @covers     \local_annotator\task\retention_cleanup
 * @covers     \local_annotator\local\collaboration\annotation_manager
 */
final class lifecycle_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;
    /** @var \stdClass[] Two students. */
    private array $students = [];
    /** @var int[] Course module ids of two pages. */
    private array $cmids = [];

    /**
     * Two students with a shared note on each of two pages, answered by the other one, on the board and in a tour.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        policy_resolver::reset_memo();
        $gen = $this->getDataGenerator();
        $this->course = $gen->create_course();
        $this->setAdminUser();
        board_manager::ensure_default_columns($this->course->id);
        $column = $DB->get_field('local_annotator_boardcols', 'MIN(id)', ['courseid' => $this->course->id]);
        $this->students = [$gen->create_and_enrol($this->course, 'student'), $gen->create_and_enrol($this->course, 'student')];
        $now = time();
        for ($p = 0; $p < 2; $p++) {
            $cmid = $gen->create_module('page', ['course' => $this->course->id])->cmid;
            $this->cmids[] = $cmid;
            $context = \context_module::instance($cmid);
            $gen->get_plugin_generator('local_annotator')->create_policy($context, ['mode' => 'personal']);
            $tourid = $DB->insert_record('local_annotator_tours', ['courseid' => $this->course->id, 'cmid' => $cmid,
                'contextid' => $context->id, 'name' => 'Tour', 'intro' => '', 'introformat' => 1, 'active' => 1, 'userid' => 2,
                'timecreated' => $now, 'timemodified' => $now]);
            foreach ($this->students as $i => $student) {
                $item = $gen->get_plugin_generator('local_annotator')->create_item([
                    'contextid' => $context->id, 'userid' => $student->id, 'visibility' => 'shared',
                ]);
                $other = $this->students[1 - $i]->id;
                $DB->insert_record('local_annotator_replies', ['itemid' => $item->id, 'parentid' => 0, 'userid' => $other,
                    'body' => 'Yes', 'bodyformat' => FORMAT_PLAIN, 'status' => 0, 'timecreated' => $now, 'timemodified' => $now]);
                $DB->insert_record('local_annotator_reactions', ['itemid' => $item->id, 'userid' => $other,
                    'reaction' => annotation_manager::REACTIONS[0], 'timecreated' => $now]);
                $DB->insert_record('local_annotator_boardcards', ['columnid' => $column, 'itemid' => $item->id, 'sortorder' => $i,
                    'usermodified' => 2, 'timemodified' => $now]);
                $DB->insert_record('local_annotator_toursteps', ['tourid' => $tourid, 'itemid' => $item->id, 'sortorder' => $i,
                    'hint' => '']);
            }
        }
    }

    /**
     * Number of records in all tables of the plugin.
     *
     * @return int[]
     */
    private function records(): array {
        global $DB;
        $counts = [];
        foreach (['items', 'replies', 'reactions', 'toursteps', 'boardcards', 'tours', 'policy', 'boardcols'] as $table) {
            $counts[$table] = $DB->count_records('local_annotator_' . $table);
        }
        return $counts;
    }

    /**
     * An account takes its notes along, with the replies of others to them, and nothing else.
     */
    public function test_user(): void {
        global $DB;
        delete_user($this->students[0]);
        $this->assertSame(['items' => 2, 'replies' => 0, 'reactions' => 0, 'toursteps' => 2, 'boardcards' => 2, 'tours' => 2,
            'policy' => 2, 'boardcols' => 4], $this->records());
        $this->assertFalse($DB->record_exists('local_annotator_items', ['userid' => $this->students[0]->id]));
    }

    /**
     * An activity takes its notes, tours and settings along.
     */
    public function test_activity(): void {
        global $DB;
        set_config('coursebinenable', 0, 'tool_recyclebin');
        $actions = \core_courseformat\formatactions::cm($this->course->id);
        method_exists($actions, 'delete') ? $actions->delete($this->cmids[0]) : course_delete_module($this->cmids[0]);
        $this->assertSame(['items' => 2, 'replies' => 2, 'reactions' => 2, 'toursteps' => 2, 'boardcards' => 2, 'tours' => 1,
            'policy' => 1, 'boardcols' => 4], $this->records());
        $this->assertFalse($DB->record_exists('local_annotator_items', ['cmid' => $this->cmids[0]]));
    }

    /**
     * A course leaves nothing behind.
     */
    public function test_course(): void {
        delete_course($this->course, false);
        $this->assertSame([0], array_unique(array_values($this->records())));
    }

    /**
     * Each kind of note has its own time, and zero keeps it for ever.
     */
    public function test_retention(): void {
        global $DB;
        $DB->delete_records_select('local_annotator_items', '1 = 1');
        $context = \context_module::instance($this->cmids[0]);
        $gen = $this->getDataGenerator()->get_plugin_generator('local_annotator');
        foreach (['personal', 'shared', 'prompt', 'teacher'] as $visibility) {
            foreach ([10, 40] as $days) {
                $gen->create_item(['contextid' => $context->id, 'userid' => $this->students[0]->id, 'visibility' => $visibility,
                    'timecreated' => time() - 400 * DAYSECS, 'timemodified' => time() - $days * DAYSECS]);
            }
        }
        $left = static function () use ($DB): array {
            $found = $DB->get_records('local_annotator_items', null, 'id', 'id, visibility');
            return array_count_values(array_column($found, 'visibility'));
        };
        $this->expectOutputRegex('/removed 0 .*removed 2 .*removed 4 /s');
        (new retention_cleanup())->execute();
        $this->assertCount(4, $left());
        set_config('retentionshared', 30, 'local_annotator');
        (new retention_cleanup())->execute();
        $this->assertSame(['personal' => 2, 'shared' => 1, 'prompt' => 1, 'teacher' => 2], $left());
        set_config('retentionpersonal', 5, 'local_annotator');
        set_config('retentionteacher', 5, 'local_annotator');
        (new retention_cleanup())->execute();
        $this->assertSame(['shared' => 1, 'prompt' => 1], $left());
    }

    /**
     * Hundreds of notes on a page need no more queries than a few, and all of them arrive.
     */
    public function test_many_notes(): void {
        global $DB;
        set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
        set_config('coursedefault', policy_resolver::MODE_COLLAB, 'local_annotator');
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $context = \context_module::instance($page->cmid);
        $gen = $this->getDataGenerator()->get_plugin_generator('local_annotator');
        $this->setUser($this->students[0]);
        $load = function (int $notes) use ($DB, $gen, $context): int {
            for ($i = 0; $i < $notes; $i++) {
                $gen->create_item(['contextid' => $context->id, 'userid' => $this->students[$i % 2]->id, 'visibility' => 'shared']);
            }
            policy_resolver::reset_memo();
            $before = $DB->perf_get_reads();
            $answer = external\get_page_annotations::execute($context->id, 'main');
            $this->assertCount($DB->count_records('local_annotator_items', ['contextid' => $context->id]), $answer['items']);
            return $DB->perf_get_reads() - $before;
        };
        $load(4);
        $few = $load(0);
        $this->assertLessThanOrEqual($few, $load(296));
    }
}
