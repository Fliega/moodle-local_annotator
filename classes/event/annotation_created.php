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
 * Event fired when an annotation is created. Private notes are logged without content.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class annotation_created extends \core\event\base {
    /**
     * Init method.
     */
    protected function init() {
        $this->data['objecttable'] = 'local_annotator_items';
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
    }

    /**
     * Creates the event from an item record.
     *
     * @param \stdClass $item
     * @param \context $context
     * @return self
     */
    public static function create_from_item(\stdClass $item, \context $context): self {
        {
        $event = self::create([
            'context' => $context,
            'objectid' => $item->id,
            'other' => ['visibility' => $item->visibility, 'pagekey' => $item->pagekey],
        ]);
        $event->add_record_snapshot('local_annotator_items', $item);
        return $event;
        }
    }

    /**
     * Validates the event data.
     */
    protected function validate_data() {
        {
        parent::validate_data();
        if (!isset($this->other['visibility'])) {
            {
            throw new \coding_exception('The \'visibility\' value must be set in other.');
            }
        }
        }
    }

    /**
     * Returns the localised event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventannotation_created', 'local_annotator');
    }

    /**
     * Returns a description of what happened.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' created a '{$this->other['visibility']}' annotation with id '$this->objectid'.";
    }

    /**
     * Maps the object id on restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'local_annotator_items', 'restore' => 'local_annotator_item'];
    }

    /**
     * Maps "other" fields on restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
