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

use local_annotator\local\study_query;

/**
 * Tests for the list behind the study hub and the exports of a person.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\study_query
 */
final class study_query_test extends \advanced_testcase {
    /**
     * Counts, colours and pages agree with what is shown when an activity is hidden later.
     */
    public function test_hidden_activity(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $open = $gen->create_module('page', ['course' => $course->id, 'name' => 'Memory']);
        $hidden = $gen->create_module('page', ['course' => $course->id, 'name' => 'Solutions']);
        $plugingen = $gen->get_plugin_generator('local_annotator');
        $item = static fn($cmid, $color, $quote) => $plugingen->create_item([
            'contextid' => \context_module::instance($cmid)->id, 'userid' => $student->id, 'color' => $color,
            'quoteexact' => $quote,
        ]);
        for ($i = 0; $i < 3; $i++) {
            $item($hidden->cmid, 'pink', 'Hidden ' . $i);
        }
        $item($open->cmid, 'blue', 'Seven items');
        $plugingen->create_item(['contextid' => \context_course::instance($course->id)->id, 'userid' => $student->id]);
        set_coursemodule_visible($hidden->cmid, 0);
        rebuild_course_cache($course->id, true);
        $this->setUser($student);

        $query = new study_query($course->id, (int)$student->id);
        $this->assertSame(2, $query->count());
        // The first page of two is full, although the notes of the hidden activity were made first.
        $this->assertCount(2, $query->items(0, 2));
        $this->assertEquals(['blue' => 1, 'yellow' => 1], array_filter($query->color_counts()));
        $this->assertEqualsCanonicalizing([0, (int)$open->cmid], $query->cmids());
        $this->assertSame(0, (new study_query($course->id, (int)$student->id, 'mine', ['q' => 'Hidden']))->count());
    }

    /**
     * The search takes signs and numbers as they were typed.
     *
     * @param string $search
     * @param int $expected
     * @dataProvider searches
     */
    public function test_search(string $search, int $expected): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $student = $gen->create_and_enrol($course, 'student');
        $context = \context_module::instance($gen->create_module('page', ['course' => $course->id])->cmid);
        $texts = [['Significant at p<0.05', ''], ['Half', '100% & more'], ['Żółw 🐢', ''], ['Plain', 'nothing']];
        foreach ($texts as [$quote, $note]) {
            $gen->get_plugin_generator('local_annotator')->create_item([
                'contextid' => $context->id, 'userid' => $student->id, 'quoteexact' => $quote, 'notebody' => $note,
            ]);
        }
        $this->assertSame($expected, (new study_query($course->id, (int)$student->id, 'mine', ['q' => $search]))->count());
    }

    /**
     * Searches and the number of notes they find.
     *
     * @return array
     */
    public static function searches(): array {
        return [
            'zero' => ['0', 2],
            'less than' => ['p<0', 1],
            'percent sign' => ['0%', 1],
            'underscore' => ['_', 0],
            'ampersand' => ['& more', 1],
            'emoji' => ['🐢', 1],
            'nothing typed' => ['', 4],
        ];
    }
}
