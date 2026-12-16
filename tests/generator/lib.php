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
 * Data generator.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_annotator_generator extends component_generator_base {

    /** @var int Counter for unique quotes. */
    protected int $count = 0;

    /**
     * Creates an annotation directly in the database, bypassing policy checks.
     *
     * @param array $record Needs contextid and userid at least.
     * @return stdClass
     */
    public function create_item(array $record): stdClass {
        global $DB;
        $this->count++;
        $context = context::instance_by_id($record['contextid']);
        $now = time();
        $defaults = [
            'courseid' => $context->get_course_context()->instanceid,
            'cmid' => $context->contextlevel == CONTEXT_MODULE ? $context->instanceid : 0,
            'pagekey' => 'main',
            'pageurl' => '',
            'groupid' => 0,
            'visibility' => 'personal',
            'status' => 0,
            'color' => 'yellow',
            'tag' => '',
            'labels' => '',
            'featured' => 0,
            'locked' => 0,
            'blindfirst' => 0,
            'quoteexact' => 'Sample passage ' . $this->count,
            'quoteprefix' => '',
            'quotesuffix' => '',
            'startoffset' => $this->count * 100,
            'endoffset' => $this->count * 100 + 16,
            'blockkey' => '0.' . $this->count,
            'notebody' => '',
            'noteformat' => FORMAT_PLAIN,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $item = (object)array_merge($defaults, $record);
        $item->id = $DB->insert_record('local_annotator_items', $item);
        return $item;
    }

    /**
     * Stores a policy for a context.
     *
     * @param context $context
     * @param array $data
     * @return stdClass
     */
    public function create_policy(context $context, array $data): stdClass {
        return \local_annotator\local\policy\policy_resolver::save($context, (object)$data);
    }
}
