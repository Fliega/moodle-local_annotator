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

namespace local_annotator\local\collaboration;

use context_course;
use local_annotator\local\policy\effective_policy;
use stdClass;

/**
 * Cross activity synthesis board: thematic columns holding shared notes and prompts.
 *
 * Unplaced shared notes sit in the "Inbox" lane of the board, which is not a stored
 * column. Placing a card stores one row in local_annotator_boardcards; the unique key on
 * itemid guarantees a note is never on the board twice.
 *
 * Ordering uses integer sort positions renumbered inside one transaction per move. Boards
 * hold tens or a few hundred cards, so renumbering a single column is cheap and keeps the
 * data simple to back up and restore.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class board_manager {
    /** @var int Upper bound of cards loaded on the board. */
    public const CARD_LIMIT = 1500;

    /**
     * Creates the default columns the first time a board is opened.
     *
     * @param int $courseid
     */
    public static function ensure_default_columns(int $courseid): void {
        global $DB;
        if ($DB->record_exists('local_annotator_boardcols', ['courseid' => $courseid])) {
            return;
        }
        // Several teachers can open a new board at the same time, the first one creates the columns.
        $lock = \core\lock\lock_config::get_lock_factory('local_annotator')->get_lock('boardcols' . $courseid, 10);
        if (!$lock) {
            return;
        }
        try {
            if (!$DB->record_exists('local_annotator_boardcols', ['courseid' => $courseid])) {
                self::create_default_columns($courseid);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Inserts the default columns.
     *
     * @param int $courseid
     */
    private static function create_default_columns(int $courseid): void {
        global $DB, $USER;
        $names = ['boardcoltakeaways', 'boardcolcounter', 'boardcolquestions', 'boardcolactions'];
        $now = time();
        foreach ($names as $i => $name) {
            $DB->insert_record('local_annotator_boardcols', (object)[
                'courseid' => $courseid,
                'name' => get_string($name, 'local_annotator'),
                'sortorder' => $i,
                'usermodified' => $USER->id,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
    }

    /**
     * Whether the user may move cards on the board.
     *
     * @param effective_policy $policy Course level policy.
     * @return bool
     */
    public static function can_arrange(effective_policy $policy): bool {
        if ($policy->has('createprompts')) {
            return $policy->is_collaborative();
        }
        return $policy->boardopen && $policy->can_share();
    }

    /**
     * Loads columns and cards of a course board, filtered by what the user may see.
     *
     * @param effective_policy $policy Course level policy of the user.
     * @param context_course $context
     * @param int $userid
     * @param int $cmid Optional activity filter.
     * @return array{columns: array, inbox: array}
     */
    public static function load(effective_policy $policy, context_course $context, int $userid, int $cmid = 0): array {
        global $DB;
        $courseid = $policy->courseid;
        $columns = $DB->get_records('local_annotator_boardcols', ['courseid' => $courseid], 'sortorder ASC, id ASC');

        $params = ['courseid' => $courseid];
        $cmsql = '';
        if ($cmid) {
            $cmsql = ' AND i.cmid = :cmid';
            $params['cmid'] = $cmid;
        }
        $items = $DB->get_records_sql(
            "SELECT i.*, c.columnid, c.sortorder AS cardorder
               FROM {local_annotator_items} i
          LEFT JOIN {local_annotator_boardcards} c ON c.itemid = i.id
              WHERE i.courseid = :courseid AND i.status = 0
                AND i.visibility IN ('shared', 'prompt') $cmsql
           ORDER BY c.sortorder ASC, i.timecreated DESC",
            $params,
            0,
            self::CARD_LIMIT
        );

        // Visibility is checked per item context, which also applies group isolation.
        $modinfo = get_fast_modinfo($courseid, $userid);
        $visible = [];
        foreach ($items as $item) {
            $itemcontext = \context::instance_by_id($item->contextid, IGNORE_MISSING);
            if (!$itemcontext) {
                continue;
            }
            if ($item->cmid && (!isset($modinfo->cms[$item->cmid]) || !$modinfo->cms[$item->cmid]->uservisible)) {
                continue;
            }
            $itempolicy = \local_annotator\local\policy\policy_resolver::resolve($itemcontext, $userid);
            if (annotation_manager::can_view($itempolicy, $itemcontext, $item, $userid)) {
                $visible[$item->id] = $item;
            }
        }
        $decorated = annotation_manager::decorate($policy, $context, $visible, $userid);

        $bycolumn = [];
        $inbox = [];
        foreach ($decorated as $item) {
            $item->source = self::source_label($modinfo, $item);
            if (!empty($item->columnid) && isset($columns[$item->columnid])) {
                $bycolumn[$item->columnid][] = $item;
            } else {
                $inbox[] = $item;
            }
        }
        $out = [];
        foreach ($columns as $col) {
            $out[] = [
                'id' => (int)$col->id,
                'name' => format_string($col->name, true, ['context' => $context, 'escape' => false]),
                'rawname' => $col->name,
                'cards' => $bycolumn[$col->id] ?? [],
            ];
        }
        return ['columns' => $out, 'inbox' => $inbox];
    }

    /**
     * Moves a card to a column and position. Column 0 returns it to the inbox.
     *
     * @param int $courseid
     * @param int $itemid
     * @param int $columnid
     * @param int $position Zero based position inside the column.
     * @throws \moodle_exception
     */
    public static function move_card(int $courseid, int $itemid, int $columnid, int $position): void {
        global $DB, $USER;
        $item = $DB->get_record('local_annotator_items', ['id' => $itemid, 'courseid' => $courseid], '*', MUST_EXIST);
        if (!in_array($item->visibility, ['shared', 'prompt'], true) || (int)$item->status !== 0) {
            throw new \moodle_exception('errornopermission', 'local_annotator');
        }
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('local_annotator_boardcards', ['itemid' => $itemid]);
        if ($columnid) {
            $DB->get_record('local_annotator_boardcols', ['id' => $columnid, 'courseid' => $courseid], 'id', MUST_EXIST);
            $ids = array_values($DB->get_fieldset_select(
                'local_annotator_boardcards',
                'itemid',
                'columnid = ? ORDER BY sortorder ASC, id ASC',
                [$columnid]
            ));
            $position = max(0, min($position, count($ids)));
            array_splice($ids, $position, 0, [$itemid]);
            $DB->delete_records('local_annotator_boardcards', ['columnid' => $columnid]);
            $now = time();
            foreach ($ids as $i => $id) {
                $DB->insert_record('local_annotator_boardcards', (object)[
                    'columnid' => $columnid,
                    'itemid' => (int)$id,
                    'sortorder' => $i,
                    'usermodified' => $USER->id,
                    'timemodified' => $now,
                ]);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Creates, renames, moves or deletes a column.
     *
     * @param int $courseid
     * @param string $action create, rename, move or delete.
     * @param int $columnid
     * @param string $name
     * @param int $position
     * @return int Column id (0 after delete).
     * @throws \moodle_exception
     */
    public static function column(int $courseid, string $action, int $columnid, string $name, int $position): int {
        global $DB, $USER;
        $name = clean_param(\core_text::substr(trim($name), 0, 255), PARAM_TEXT);
        $now = time();
        switch ($action) {
            case 'create':
                if ($name === '') {
                    throw new \moodle_exception('errorcolumnname', 'local_annotator');
                }
                $max = (int)$DB->get_field_sql(
                    'SELECT MAX(sortorder) FROM {local_annotator_boardcols} WHERE courseid = ?',
                    [$courseid]
                );
                return (int)$DB->insert_record('local_annotator_boardcols', (object)[
                    'courseid' => $courseid, 'name' => $name, 'sortorder' => $max + 1,
                    'usermodified' => $USER->id, 'timecreated' => $now, 'timemodified' => $now,
                ]);
            case 'rename':
                if ($name === '') {
                    throw new \moodle_exception('errorcolumnname', 'local_annotator');
                }
                $col = $DB->get_record('local_annotator_boardcols', ['id' => $columnid, 'courseid' => $courseid], '*', MUST_EXIST);
                $col->name = $name;
                $col->usermodified = $USER->id;
                $col->timemodified = $now;
                $DB->update_record('local_annotator_boardcols', $col);
                return (int)$col->id;
            case 'move':
                $cols = array_values($DB->get_fieldset_select(
                    'local_annotator_boardcols',
                    'id',
                    'courseid = ? ORDER BY sortorder ASC, id ASC',
                    [$courseid]
                ));
                if (!in_array($columnid, array_map('intval', $cols), true)) {
                    throw new \moodle_exception('errornopermission', 'local_annotator');
                }
                $cols = array_values(array_diff(array_map('intval', $cols), [$columnid]));
                array_splice($cols, max(0, min($position, count($cols))), 0, [$columnid]);
                foreach ($cols as $i => $id) {
                    $DB->set_field('local_annotator_boardcols', 'sortorder', $i, ['id' => $id]);
                }
                return $columnid;
            case 'delete':
                $DB->get_record('local_annotator_boardcols', ['id' => $columnid, 'courseid' => $courseid], 'id', MUST_EXIST);
                $DB->delete_records('local_annotator_boardcards', ['columnid' => $columnid]);
                $DB->delete_records('local_annotator_boardcols', ['id' => $columnid]);
                return 0;
        }
        throw new \moodle_exception('errornopermission', 'local_annotator');
    }

    /**
     * Human readable source of a card, e.g. "Book: Cognitive load, chapter".
     *
     * @param \course_modinfo $modinfo
     * @param stdClass $item
     * @return string
     */
    public static function source_label(\course_modinfo $modinfo, stdClass $item): string {
        if (!$item->cmid || !isset($modinfo->cms[$item->cmid])) {
            return get_string('coursepage', 'local_annotator');
        }
        $cm = $modinfo->cms[$item->cmid];
        return get_string('modulename', $cm->modname) . ': ' . $cm->get_formatted_name(['escape' => false]);
    }
}
