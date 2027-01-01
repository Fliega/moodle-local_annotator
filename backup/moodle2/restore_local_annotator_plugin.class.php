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
 * Restore support.
 *
 * Annotations reference sub pages by id (book chapter, lesson page, forum discussion,
 * wiki page) in their page key and jump back URL. Those ids change on restore and their
 * mappings only exist once the activity itself is restored, so the remapping runs in
 * after_restore_module() and after_restore_course(), together with the board cards whose annotations come from the
 * activities.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\policy\context_guard;

/**
 * Restores local_annotator data.
 */
class restore_local_annotator_plugin extends restore_local_plugin {
    /** @var array<string, string> Page key prefix per module to backup mapping name. */
    private const PAGEKEY_MAPPINGS = [
        'book:chapter' => 'book_chapter',
        'lesson:page' => 'lesson_page',
        'forum:discussion' => 'forum_discussion',
        'wiki:page' => 'wiki_page',
    ];

    /** @var array<string, string> URL parameter per module that holds the sub page id. */
    private const URL_PARAMS = ['book' => 'chapterid', 'lesson' => 'pageid', 'forum' => 'd', 'wiki' => 'pageid'];

    /**
     * Course level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('local_annotator_coursepolicy', $this->get_pathfor('/coursepolicy')),
            new restore_path_element('local_annotator_boardcol', $this->get_pathfor('/boardcols/boardcol')),
            new restore_path_element('local_annotator_boardcard', $this->get_pathfor('/boardcols/boardcol/boardcards/boardcard')),
        ];
    }

    /**
     * Activity level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [
            new restore_path_element('local_annotator_activitypolicy', $this->get_pathfor('/activitypolicy')),
            new restore_path_element('local_annotator_item', $this->get_pathfor('/items/item')),
            new restore_path_element('local_annotator_reply', $this->get_pathfor('/items/item/replies/reply')),
            new restore_path_element('local_annotator_reaction', $this->get_pathfor('/items/item/reactions/reaction')),
            new restore_path_element('local_annotator_tour', $this->get_pathfor('/tours/tour')),
            new restore_path_element('local_annotator_step', $this->get_pathfor('/tours/tour/steps/step')),
        ];
    }

    /**
     * Course policy. When restoring into an existing course the existing policy wins.
     *
     * @param array $data
     */
    public function process_local_annotator_coursepolicy($data) {
        $this->store_policy((object)$data, $this->task->get_contextid(), 0);
    }

    /**
     * Activity policy.
     *
     * @param array $data
     */
    public function process_local_annotator_activitypolicy($data) {
        $this->store_policy((object)$data, $this->task->get_contextid(), (int)$this->task->get_moduleid());
    }

    /**
     * Board column.
     *
     * @param array $data
     */
    public function process_local_annotator_boardcol($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->courseid = $this->task->get_courseid();
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);
        $newid = $DB->insert_record('local_annotator_boardcols', $data);
        $this->set_mapping('local_annotator_boardcol', $oldid, $newid);
    }

    /**
     * Board card. The item id is stored negated until after_restore_course maps it.
     *
     * @param array $data
     */
    public function process_local_annotator_boardcard($data) {
        global $DB;
        $data = (object)$data;
        $data->columnid = $this->get_new_parentid('local_annotator_boardcol');
        $data->itemid = -abs((int)$data->itemid);
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);
        $DB->insert_record('local_annotator_boardcards', $data);
    }

    /**
     * Annotation.
     *
     * @param array $data
     */
    public function process_local_annotator_item($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            // Without this, the replies and reactions to this note would be stored with the note before it.
            $this->set_mapping('local_annotator_item', $oldid, 0);
            return;
        }
        $data->courseid = $this->task->get_courseid();
        $data->contextid = $this->task->get_contextid();
        $data->cmid = $this->task->get_moduleid();
        $data->groupid = $data->groupid ? (int)$this->get_mappingid('group', $data->groupid, 0) : 0;
        $this->clean_item($data);
        $newid = $DB->insert_record('local_annotator_items', $data);
        $this->set_mapping('local_annotator_item', $oldid, $newid);
    }

    /**
     * Reply.
     *
     * @param array $data
     */
    public function process_local_annotator_reply($data) {
        global $DB;
        $data = (object)$data;
        $data->itemid = $this->get_new_parentid('local_annotator_item');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->itemid && $data->userid) {
            $data->parentid = 0;
            $data->bodyformat = FORMAT_PLAIN;
            $data->status = $this->clean_status($data->status);
            $DB->insert_record('local_annotator_replies', $data);
        }
    }

    /**
     * Reaction.
     *
     * @param array $data
     */
    public function process_local_annotator_reaction($data) {
        global $DB;
        $data = (object)$data;
        $data->itemid = $this->get_new_parentid('local_annotator_item');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if ($data->itemid && $data->userid && in_array($data->reaction, annotation_manager::REACTIONS, true)) {
            $DB->insert_record('local_annotator_reactions', $data);
        }
    }

    /**
     * Tour.
     *
     * @param array $data
     */
    public function process_local_annotator_tour($data) {
        global $DB, $USER;
        $data = (object)$data;
        $oldid = $data->id;
        $data->courseid = $this->task->get_courseid();
        $data->cmid = $this->task->get_moduleid();
        $data->contextid = $this->task->get_contextid();
        $data->userid = $this->get_mappingid('user', $data->userid, $USER->id);
        $newid = $DB->insert_record('local_annotator_tours', $data);
        $this->set_mapping('local_annotator_tour', $oldid, $newid);
    }

    /**
     * Tour step.
     *
     * @param array $data
     */
    public function process_local_annotator_step($data) {
        global $DB;
        $data = (object)$data;
        $data->tourid = $this->get_new_parentid('local_annotator_tour');
        $data->itemid = $this->get_mappingid('local_annotator_item', $data->itemid);
        if ($data->tourid && $data->itemid) {
            $DB->insert_record('local_annotator_toursteps', $data);
        }
    }

    /**
     * Maps board cards and sub page references once all activities are restored.
     */
    public function after_restore_course() {
        global $DB;
        $courseid = $this->task->get_courseid();

        $cards = $DB->get_records_sql('SELECT c.id, c.itemid FROM {local_annotator_boardcards} c
            JOIN {local_annotator_boardcols} b ON b.id = c.columnid
           WHERE b.courseid = ? AND c.itemid < 0', [$courseid]);
        foreach ($cards as $card) {
            $newitem = $this->get_mappingid('local_annotator_item', -$card->itemid);
            if ($newitem && !$DB->record_exists('local_annotator_boardcards', ['itemid' => $newitem])) {
                $DB->set_field('local_annotator_boardcards', 'itemid', $newitem, ['id' => $card->id]);
            } else {
                $DB->delete_records('local_annotator_boardcards', ['id' => $card->id]);
            }
        }
    }

    /**
     * Points the notes of an activity to its new pages. Also runs for a single activity, as from the recycle bin.
     */
    public function after_restore_module() {
        global $DB;
        $params = ['cmid' => $this->task->get_moduleid()];
        $items = $DB->get_records('local_annotator_items', $params, '', 'id, cmid, pagekey, pageurl');
        foreach ($items as $item) {
            $this->remap_page($item, $this->task->get_modulename());
        }
    }

    /**
     * Reduces the values of a restored annotation to what the plugin itself would store.
     *
     * A backup file can be edited by hand, so links and choices are checked like user input.
     * Unknown visibilities become private.
     *
     * @param stdClass $data
     */
    private function clean_item(stdClass $data): void {
        $visibilities = [annotation_manager::VIS_SHARED, annotation_manager::VIS_PROMPT, annotation_manager::VIS_TEACHER];
        if (!in_array($data->visibility, $visibilities, true)) {
            $data->visibility = annotation_manager::VIS_PERSONAL;
        }
        if (!in_array($data->color, annotation_manager::COLORS, true)) {
            $data->color = annotation_manager::COLORS[0];
        }
        if (!in_array($data->tag, annotation_manager::TAGS, true)) {
            $data->tag = '';
        }
        if (!context_guard::is_valid_page_url((string)$data->pageurl)) {
            $data->pageurl = '';
        }
        $data->labels = annotation_manager::clean_labels((string)$data->labels);
        $data->noteformat = FORMAT_PLAIN;
        $data->status = $this->clean_status($data->status);
    }

    /**
     * Status of a restored note or reply. Unknown values wait for approval.
     *
     * @param mixed $status
     * @return int
     */
    private function clean_status($status): int {
        $known = [annotation_manager::STATUS_ACTIVE, annotation_manager::STATUS_PENDING, annotation_manager::STATUS_HIDDEN];
        return in_array((int)$status, $known, true) ? (int)$status : annotation_manager::STATUS_PENDING;
    }

    /**
     * Rewrites the page key and jump back URL of one restored item.
     *
     * @param stdClass $item
     * @param string $modname
     */
    private function remap_page(stdClass $item, string $modname): void {
        global $DB;
        $update = (object)['id' => $item->id];
        if (preg_match('/^(\w+):(\d+)$/', $item->pagekey, $m) && isset(self::PAGEKEY_MAPPINGS[$modname . ':' . $m[1]])) {
            $newsub = (int)$this->get_mappingid(self::PAGEKEY_MAPPINGS[$modname . ':' . $m[1]], (int)$m[2], 0);
            if ($newsub) {
                $update->pagekey = $m[1] . ':' . $newsub;
            }
        }
        if ($item->pageurl !== '') {
            $url = new moodle_url($item->pageurl);
            $url->param('id', $item->cmid);
            if (isset(self::URL_PARAMS[$modname]) && $url->param(self::URL_PARAMS[$modname])) {
                $mapping = self::PAGEKEY_MAPPINGS[$modname . ':' . explode(':', $item->pagekey)[0]] ?? null;
                $newsub = $mapping ? (int)$this->get_mappingid($mapping, (int)$url->param(self::URL_PARAMS[$modname]), 0) : 0;
                if ($newsub) {
                    $url->param(self::URL_PARAMS[$modname], $newsub);
                }
            }
            $update->pageurl = $url->out_as_local_url(false);
        }
        if (isset($update->pagekey) || isset($update->pageurl)) {
            $DB->update_record('local_annotator_items', $update);
        }
    }

    /**
     * Inserts a policy row unless the target context already has one.
     *
     * @param stdClass $data
     * @param int $contextid
     * @param int $cmid
     */
    private function store_policy(stdClass $data, int $contextid, int $cmid): void {
        global $DB;
        if ($DB->record_exists('local_annotator_policy', ['contextid' => $contextid])) {
            return;
        }
        unset($data->id);
        $data->contextid = $contextid;
        $data->courseid = $this->task->get_courseid();
        $data->cmid = $cmid;
        $data->usermodified = $this->get_mappingid('user', $data->usermodified, 0);
        $DB->insert_record('local_annotator_policy', $data);
        cache::make('local_annotator', 'policy')->delete($contextid);
    }
}
