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

namespace local_annotator\event;

/**
 * Event fired when a reply is posted on a shared note or prompt.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reply_created extends \core\event\base {

    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'local_annotator_replies';
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreply_created', 'local_annotator');
    }

    /**
     * Returns a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' replied to the annotation with id '{$this->other['itemid']}'.";
    }

    /**
     * Maps the object id on restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_annotator_replies', 'restore' => 'local_annotator_reply'];
    }

    /**
     * Maps "other" fields on restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return ['itemid' => ['db' => 'local_annotator_items', 'restore' => 'local_annotator_item']];
    }
}
