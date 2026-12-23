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
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(context_guard::class)]
/**
 * Tests which pages get the reading layer.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\policy\context_guard
 */
final class context_guard_test extends \advanced_testcase {
    /**
     * Creates the page object of an activity in a new course.
     *
     * @param string $modname
     * @return \moodle_page
     */
    private function activity_page(string $modname): \moodle_page {
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module($modname, ['course' => $course->id]);
        $page = new \moodle_page();
        $page->set_url("/mod/$modname/view.php", ['id' => $instance->cmid]);
        $page->set_cm(get_fast_modinfo($course)->get_cm($instance->cmid), $course);
        return $page;
    }

    /**
     * Reading activities are eligible, a quiz never is.
     */
    public function test_page_module(): void {
        $this->resetAfterTest();
        $this->assertSame('page', context_guard::page_module($this->activity_page('page')));
        $this->assertNull(context_guard::page_module($this->activity_page('quiz')));
        set_config('modules', 'book', 'local_annotator');
        $this->assertNull(context_guard::page_module($this->activity_page('page')));
    }

    /**
     * The page type has to belong to the activity of the page.
     */
    public function test_page_type_of_another_module(): void {
        $this->resetAfterTest();
        $page = $this->activity_page('quiz');
        $page->set_pagetype('mod-page-view');
        $this->assertNull(context_guard::page_module($page));
        $empty = new \moodle_page();
        $empty->set_pagetype('mod-page-view');
        $this->assertNull(context_guard::page_module($empty));
    }
}
