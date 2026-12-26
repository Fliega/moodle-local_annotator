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

/**
 * Data for the browser tests.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_annotator_generator extends behat_generator_base {
    /**
     * Names what can be created.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'notes' => [
                'singular' => 'note',
                'datagenerator' => 'item',
                'required' => ['user', 'activity', 'quoteexact'],
                'switchids' => ['user' => 'userid', 'activity' => 'contextid'],
            ],
        ];
    }

    /**
     * Finds the context of an activity.
     *
     * @param string $idnumber
     * @return int
     */
    protected function get_activity_id(string $idnumber): int {
        global $DB;
        return (int)context_module::instance($DB->get_field('course_modules', 'id', ['idnumber' => $idnumber], MUST_EXIST))->id;
    }
}
