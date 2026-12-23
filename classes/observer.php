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

/**
 * Lifecycle observer: removes data that lost its owner, activity or course.
 *
 * Deletion runs in chunks of item ids, so deleting a course with a six figure number of
 * notes stays within placeholder limits on every database engine.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * A course module was deleted.
     *
     * @param \core\event\course_module_deleted $event
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        $cmid = (int)$event->objectid;
        self::delete_where('cmid = ?', [$cmid]);
        $tourids = $DB->get_fieldset_select('local_annotator_tours', 'id', 'cmid = ?', [$cmid]);
        if ($tourids) {
            $DB->delete_records_list('local_annotator_toursteps', 'tourid', $tourids);
            $DB->delete_records_list('local_annotator_tours', 'id', $tourids);
        }
        $DB->delete_records('local_annotator_policy', ['cmid' => $cmid]);
        \cache::make('local_annotator', 'policy')->delete((int)$event->contextid);
    }

    /**
     * A course was deleted.
     *
     * @param \core\event\course_deleted $event
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        $courseid = (int)$event->objectid;
        self::delete_where('courseid = ?', [$courseid]);
        $tourids = $DB->get_fieldset_select('local_annotator_tours', 'id', 'courseid = ?', [$courseid]);
        if ($tourids) {
            $DB->delete_records_list('local_annotator_toursteps', 'tourid', $tourids);
        }
        $DB->delete_records('local_annotator_tours', ['courseid' => $courseid]);
        $colids = $DB->get_fieldset_select('local_annotator_boardcols', 'id', 'courseid = ?', [$courseid]);
        if ($colids) {
            $DB->delete_records_list('local_annotator_boardcards', 'columnid', $colids);
        }
        $DB->delete_records('local_annotator_boardcols', ['courseid' => $courseid]);
        $DB->delete_records('local_annotator_policy', ['courseid' => $courseid]);
        \cache::make('local_annotator', 'policy')->purge();
    }

    /**
     * A user was deleted. Their notes, replies and reactions go with them.
     *
     * @param \core\event\user_deleted $event
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        global $DB;
        $userid = (int)$event->objectid;
        self::delete_where('userid = ?', [$userid]);
        $DB->delete_records('local_annotator_replies', ['userid' => $userid]);
        $DB->delete_records('local_annotator_reactions', ['userid' => $userid]);
    }

    /**
     * A group was deleted. Its notes stay without a group (0).
     *
     * With separate groups such notes are only shown to people who share a group with the
     * author, see group_scope.
     *
     * @param \core\event\group_deleted $event
     */
    public static function group_deleted(\core\event\group_deleted $event): void {
        global $DB;
        $DB->set_field('local_annotator_items', 'groupid', 0, ['groupid' => (int)$event->objectid]);
    }

    /**
     * Deletes items matching a condition in chunks.
     *
     * @param string $where
     * @param array $params
     */
    private static function delete_where(string $where, array $params): void {
        global $DB;
        do {
            $ids = $DB->get_fieldset_sql("SELECT id FROM {local_annotator_items} WHERE $where", $params, 0, 2000);
            if ($ids) {
                annotation_manager::delete_items(array_map('intval', $ids));
            }
        } while (count($ids) === 2000);
    }
}
