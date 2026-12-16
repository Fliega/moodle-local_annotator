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
 * Backup support.
 *
 * Course level: the course policy and the synthesis board (columns always, card
 * placements with user data). Activity level: the activity policy, tours, and with user
 * data all annotations, replies and reactions.
 *
 * Tours and board cards reference annotations. Without user data the annotations are not
 * in the backup, so tour steps and card placements are left out too; the tours themselves
 * survive as empty shells the teacher can refill.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Defines the backup structure of local_annotator.
 */
class backup_local_annotator_plugin extends backup_local_plugin {

    /** @var string[] Policy fields stored in the backup. */
    private const POLICY_FIELDS = ['mode', 'blindfirst', 'premoderation', 'crossgroup', 'boardopen', 'locked',
        'timestart', 'timeend', 'usermodified', 'timecreated', 'timemodified'];

    /**
     * Course level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $policy = new backup_nested_element('coursepolicy', ['id'], self::POLICY_FIELDS);
        $columns = new backup_nested_element('boardcols');
        $column = new backup_nested_element('boardcol', ['id'], ['name', 'sortorder', 'usermodified', 'timecreated',
            'timemodified']);
        $cards = new backup_nested_element('boardcards');
        $card = new backup_nested_element('boardcard', ['id'], ['itemid', 'sortorder', 'usermodified', 'timemodified']);

        $wrapper->add_child($policy);
        $wrapper->add_child($columns);
        $columns->add_child($column);
        $column->add_child($cards);
        $cards->add_child($card);

        $policy->set_source_table('local_annotator_policy', ['contextid' => backup::VAR_CONTEXTID]);
        $column->set_source_table('local_annotator_boardcols', ['courseid' => backup::VAR_COURSEID], 'sortorder ASC');
        if ($this->get_setting_value('users')) {
            $card->set_source_table('local_annotator_boardcards', ['columnid' => backup::VAR_PARENTID], 'sortorder ASC');
        }
        $policy->annotate_ids('user', 'usermodified');
        $column->annotate_ids('user', 'usermodified');
        $card->annotate_ids('user', 'usermodified');
        return $plugin;
    }

    /**
     * Activity level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $policy = new backup_nested_element('activitypolicy', ['id'], self::POLICY_FIELDS);

        $items = new backup_nested_element('items');
        $item = new backup_nested_element('item', ['id'], ['pagekey', 'pageurl', 'userid', 'groupid', 'visibility', 'status',
            'color', 'tag', 'labels', 'featured', 'locked', 'blindfirst', 'quoteexact', 'quoteprefix', 'quotesuffix',
            'startoffset', 'endoffset', 'blockkey', 'notebody', 'noteformat', 'timecreated', 'timemodified']);
        $replies = new backup_nested_element('replies');
        $reply = new backup_nested_element('reply', ['id'], ['parentid', 'userid', 'body', 'bodyformat', 'status',
            'timecreated', 'timemodified']);
        $reactions = new backup_nested_element('reactions');
        $reaction = new backup_nested_element('reaction', ['id'], ['userid', 'reaction', 'timecreated']);

        $tours = new backup_nested_element('tours');
        $tour = new backup_nested_element('tour', ['id'], ['name', 'intro', 'introformat', 'active', 'userid',
            'timecreated', 'timemodified']);
        $steps = new backup_nested_element('steps');
        $step = new backup_nested_element('step', ['id'], ['itemid', 'sortorder', 'hint']);

        $wrapper->add_child($policy);
        $wrapper->add_child($items);
        $items->add_child($item);
        $item->add_child($replies);
        $replies->add_child($reply);
        $item->add_child($reactions);
        $reactions->add_child($reaction);
        $wrapper->add_child($tours);
        $tours->add_child($tour);
        $tour->add_child($steps);
        $steps->add_child($step);

        $policy->set_source_table('local_annotator_policy', ['contextid' => backup::VAR_CONTEXTID]);
        $tour->set_source_table('local_annotator_tours', ['cmid' => backup::VAR_MODID], 'id ASC');

        if ($this->get_setting_value('userinfo')) {
            $item->set_source_table('local_annotator_items', ['contextid' => backup::VAR_CONTEXTID], 'id ASC');
            $reply->set_source_table('local_annotator_replies', ['itemid' => backup::VAR_PARENTID], 'id ASC');
            $reaction->set_source_table('local_annotator_reactions', ['itemid' => backup::VAR_PARENTID], 'id ASC');
            $step->set_source_table('local_annotator_toursteps', ['tourid' => backup::VAR_PARENTID], 'sortorder ASC');
        }

        $policy->annotate_ids('user', 'usermodified');
        $item->annotate_ids('user', 'userid');
        $item->annotate_ids('group', 'groupid');
        $reply->annotate_ids('user', 'userid');
        $reaction->annotate_ids('user', 'userid');
        $tour->annotate_ids('user', 'userid');
        return $plugin;
    }
}
