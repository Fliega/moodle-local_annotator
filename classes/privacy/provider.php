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

namespace local_annotator\privacy;

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_annotator\local\collaboration\annotation_manager;

/**
 * Privacy API implementation.
 *
 * Personal data: highlights and notes (all visibilities), replies and reactions. Teaching
 * artefacts that belong to the course rather than the person (tours, board columns, card
 * placements, policy rows) are kept on deletion requests but the user reference is
 * removed, so a teacher leaving the institution does not wipe a course design.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes stored personal data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_annotator_items', [
            'userid' => 'privacy:metadata:items:userid',
            'groupid' => 'privacy:metadata:items:groupid',
            'visibility' => 'privacy:metadata:items:visibility',
            'quoteexact' => 'privacy:metadata:items:quoteexact',
            'notebody' => 'privacy:metadata:items:notebody',
            'labels' => 'privacy:metadata:items:labels',
            'color' => 'privacy:metadata:items:color',
            'tag' => 'privacy:metadata:items:tag',
            'timecreated' => 'privacy:metadata:timecreated',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:items');
        $collection->add_database_table('local_annotator_replies', [
            'userid' => 'privacy:metadata:replies:userid',
            'body' => 'privacy:metadata:replies:body',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:replies');
        $collection->add_database_table('local_annotator_reactions', [
            'userid' => 'privacy:metadata:reactions:userid',
            'reaction' => 'privacy:metadata:reactions:reaction',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:reactions');
        $collection->add_database_table('local_annotator_tours', [
            'userid' => 'privacy:metadata:tours:userid',
            'name' => 'privacy:metadata:tours:name',
            'timecreated' => 'privacy:metadata:timecreated',
        ], 'privacy:metadata:tours');
        $collection->add_database_table('local_annotator_policy', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:policy');
        $collection->add_database_table('local_annotator_boardcols', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:boardcols');
        $collection->add_database_table('local_annotator_boardcards', [
            'usermodified' => 'privacy:metadata:usermodified',
            'timemodified' => 'privacy:metadata:timemodified',
        ], 'privacy:metadata:boardcards');
        $collection->add_subsystem_link('core_message', [], 'privacy:metadata:core_message');
        return $collection;
    }

    /**
     * Contexts holding data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $params = ['u1' => $userid, 'u2' => $userid, 'u3' => $userid, 'u4' => $userid, 'u5' => $userid];
        $list->add_from_sql("
            SELECT contextid FROM {local_annotator_items} WHERE userid = :u1
             UNION
            SELECT i.contextid FROM {local_annotator_replies} r
              JOIN {local_annotator_items} i ON i.id = r.itemid WHERE r.userid = :u2
             UNION
            SELECT i.contextid FROM {local_annotator_reactions} x
              JOIN {local_annotator_items} i ON i.id = x.itemid WHERE x.userid = :u3
             UNION
            SELECT contextid FROM {local_annotator_tours} WHERE userid = :u4
             UNION
            SELECT contextid FROM {local_annotator_policy} WHERE usermodified = :u5", $params);
        $list->add_from_sql("
            SELECT ctx.id FROM {context} ctx
              JOIN {local_annotator_boardcols} b ON b.courseid = ctx.instanceid AND ctx.contextlevel = :level
             WHERE b.usermodified = :u", ['level' => CONTEXT_COURSE, 'u' => $userid]);
        $list->add_from_sql("
            SELECT ctx.id FROM {context} ctx
              JOIN {local_annotator_boardcols} b ON b.courseid = ctx.instanceid AND ctx.contextlevel = :level
              JOIN {local_annotator_boardcards} c ON c.columnid = b.id
             WHERE c.usermodified = :u", ['level' => CONTEXT_COURSE, 'u' => $userid]);
        return $list;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        $params = ['ctx' => $context->id];
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_annotator_items} WHERE contextid = :ctx', $params);
        $userlist->add_from_sql('userid', 'SELECT r.userid FROM {local_annotator_replies} r
            JOIN {local_annotator_items} i ON i.id = r.itemid WHERE i.contextid = :ctx', $params);
        $userlist->add_from_sql('userid', 'SELECT x.userid FROM {local_annotator_reactions} x
            JOIN {local_annotator_items} i ON i.id = x.itemid WHERE i.contextid = :ctx', $params);
        $userlist->add_from_sql('userid', 'SELECT userid FROM {local_annotator_tours} WHERE contextid = :ctx', $params);
        $userlist->add_from_sql(
            'usermodified',
            'SELECT usermodified FROM {local_annotator_policy} WHERE contextid = :ctx',
            $params
        );
        if ($context->contextlevel == CONTEXT_COURSE) {
            $userlist->add_from_sql(
                'usermodified',
                'SELECT usermodified FROM {local_annotator_boardcols} WHERE courseid = :c',
                ['c' => $context->instanceid]
            );
            $userlist->add_from_sql(
                'usermodified',
                'SELECT c.usermodified FROM {local_annotator_boardcards} c
                JOIN {local_annotator_boardcols} b ON b.id = c.columnid WHERE b.courseid = :c',
                ['c' => $context->instanceid]
            );
        }
    }

    /**
     * Exports the user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $subcontext = [get_string('pluginname', 'local_annotator')];

            $items = $DB->get_records(
                'local_annotator_items',
                ['contextid' => $context->id, 'userid' => $userid],
                'timecreated ASC'
            );
            if ($items) {
                $data = [];
                foreach ($items as $item) {
                    $data[] = [
                        'visibility' => $item->visibility,
                        'group' => $item->groupid ? (string)groups_get_group_name($item->groupid) : '',
                        'quote' => $item->quoteexact,
                        'note' => $item->notebody,
                        'colour' => $item->color,
                        'tag' => $item->tag,
                        'labels' => $item->labels,
                        'timecreated' => transform::datetime($item->timecreated),
                        'timemodified' => transform::datetime($item->timemodified),
                    ];
                }
                writer::with_context($context)->export_data(array_merge(
                    $subcontext,
                    [get_string('privacy:annotations', 'local_annotator')]
                ), (object)['annotations' => $data]);
            }

            $replies = $DB->get_records_sql('SELECT r.*, i.quoteexact FROM {local_annotator_replies} r
                JOIN {local_annotator_items} i ON i.id = r.itemid
               WHERE i.contextid = :ctx AND r.userid = :u ORDER BY r.timecreated', ['ctx' => $context->id, 'u' => $userid]);
            if ($replies) {
                $data = array_map(static fn($r) => [
                    'inreplyto' => $r->quoteexact,
                    'reply' => $r->body,
                    'timecreated' => transform::datetime($r->timecreated),
                ], array_values($replies));
                writer::with_context($context)->export_data(array_merge(
                    $subcontext,
                    [get_string('privacy:replies', 'local_annotator')]
                ), (object)['replies' => $data]);
            }

            $reactions = $DB->get_records_sql('SELECT x.*, i.quoteexact FROM {local_annotator_reactions} x
                JOIN {local_annotator_items} i ON i.id = x.itemid
               WHERE i.contextid = :ctx AND x.userid = :u', ['ctx' => $context->id, 'u' => $userid]);
            if ($reactions) {
                $data = array_map(static fn($x) => [
                    'reaction' => $x->reaction,
                    'on' => $x->quoteexact,
                    'timecreated' => transform::datetime($x->timecreated),
                ], array_values($reactions));
                writer::with_context($context)->export_data(array_merge(
                    $subcontext,
                    [get_string('privacy:reactions', 'local_annotator')]
                ), (object)['reactions' => $data]);
            }

            $tours = $DB->get_records('local_annotator_tours', ['contextid' => $context->id, 'userid' => $userid]);
            if ($tours) {
                $data = array_map(static fn($t) => [
                    'name' => $t->name,
                    'timecreated' => transform::datetime($t->timecreated),
                ], array_values($tours));
                writer::with_context($context)->export_data(array_merge(
                    $subcontext,
                    [get_string('privacy:tours', 'local_annotator')]
                ), (object)['tours' => $data]);
            }

            self::export_changes($context, $userid, $subcontext);
        }
    }

    /**
     * Exports the settings, board columns and card positions the user changed last.
     *
     * @param context $context
     * @param int $userid
     * @param string[] $subcontext
     */
    private static function export_changes(context $context, int $userid, array $subcontext): void {
        global $DB;
        $data = [];
        foreach ($DB->get_records('local_annotator_policy', ['contextid' => $context->id, 'usermodified' => $userid]) as $row) {
            $data['settings'][] = ['mode' => $row->mode, 'timemodified' => transform::datetime($row->timemodified)];
        }
        if ($context->contextlevel == CONTEXT_COURSE) {
            $params = ['courseid' => $context->instanceid, 'usermodified' => $userid];
            foreach ($DB->get_records('local_annotator_boardcols', $params, 'sortorder, id') as $row) {
                $data['columns'][] = ['name' => $row->name, 'timemodified' => transform::datetime($row->timemodified)];
            }
            $cards = $DB->get_records_sql('SELECT c.id, c.timemodified, b.name FROM {local_annotator_boardcards} c
                JOIN {local_annotator_boardcols} b ON b.id = c.columnid
               WHERE b.courseid = :courseid AND c.usermodified = :usermodified ORDER BY c.timemodified, c.id', $params);
            foreach ($cards as $row) {
                $data['cards'][] = ['column' => $row->name, 'timemodified' => transform::datetime($row->timemodified)];
            }
        }
        if ($data) {
            writer::with_context($context)->export_data(array_merge(
                $subcontext,
                [get_string('privacy:changes', 'local_annotator')]
            ), (object)$data);
        }
    }

    /**
     * Deletes all user data in a context.
     *
     * @param context $context
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        $ids = $DB->get_fieldset_select('local_annotator_items', 'id', 'contextid = ?', [$context->id]);
        annotation_manager::delete_items(array_map('intval', $ids));
        $DB->set_field('local_annotator_tours', 'userid', 0, ['contextid' => $context->id]);
        $DB->set_field('local_annotator_policy', 'usermodified', 0, ['contextid' => $context->id]);
        if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->set_field('local_annotator_boardcols', 'usermodified', 0, ['courseid' => $context->instanceid]);
            $DB->set_field_select(
                'local_annotator_boardcards',
                'usermodified',
                0,
                'columnid IN (SELECT id FROM {local_annotator_boardcols} WHERE courseid = :course)',
                ['course' => $context->instanceid]
            );
        }
    }

    /**
     * Deletes one user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = (int)$contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Deletes data of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        self::delete_users_in_context($userlist->get_context(), array_map('intval', $userlist->get_userids()));
    }

    /**
     * Shared implementation of the per user deletions.
     *
     * Replies and reactions of the users on other people's notes are removed too. Items
     * the users authored go with all replies of others attached to them, because a reply
     * without the note it answers has no meaning.
     *
     * @param context $context
     * @param int[] $userids
     */
    private static function delete_users_in_context(context $context, array $userids): void {
        global $DB;
        if (!$userids) {
            return;
        }
        [$usql, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params = $uparams + ['ctx' => $context->id];

        $ids = $DB->get_fieldset_select('local_annotator_items', 'id', "contextid = :ctx AND userid $usql", $params);
        annotation_manager::delete_items(array_map('intval', $ids));

        $itemsql = 'SELECT id FROM {local_annotator_items} WHERE contextid = :ctx';
        $DB->delete_records_select('local_annotator_replies', "userid $usql AND itemid IN ($itemsql)", $params);
        $DB->delete_records_select('local_annotator_reactions', "userid $usql AND itemid IN ($itemsql)", $params);

        $DB->set_field_select('local_annotator_tours', 'userid', 0, "contextid = :ctx AND userid $usql", $params);
        $DB->set_field_select('local_annotator_policy', 'usermodified', 0, "contextid = :ctx AND usermodified $usql", $params);
        if ($context->contextlevel == CONTEXT_COURSE) {
            $DB->set_field_select(
                'local_annotator_boardcols',
                'usermodified',
                0,
                "courseid = :course AND usermodified $usql",
                $uparams + ['course' => $context->instanceid]
            );
            $DB->set_field_select(
                'local_annotator_boardcards',
                'usermodified',
                0,
                "usermodified $usql AND columnid IN (SELECT id FROM {local_annotator_boardcols} WHERE courseid = :course)",
                $uparams + ['course' => $context->instanceid]
            );
        }
    }
}
