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

namespace local_annotator\form;

use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\collaboration\tour_manager;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Guided reading tour editor.
 *
 * Each candidate passage gets a row: include, order and a short hint. This is plain,
 * fully keyboard accessible and works with any number of candidates, unlike a drag and
 * drop list builder.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class tour extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $candidates = $this->_customdata['candidates'];

        $mform->addElement('hidden', 'cmid');
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'tourid');
        $mform->setType('tourid', PARAM_INT);

        $mform->addElement('text', 'name', get_string('tourname', 'local_annotator'), ['size' => 50]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement(
            'editor',
            'intro_editor',
            get_string('tourintro', 'local_annotator'),
            ['rows' => 3],
            ['maxfiles' => 0, 'noclean' => false]
        );
        $mform->setType('intro_editor', PARAM_RAW);

        $mform->addElement('advcheckbox', 'active', get_string('touractive', 'local_annotator'));
        $mform->addHelpButton('active', 'touractive', 'local_annotator');

        $mform->addElement('header', 'stepshdr', get_string('toursteps', 'local_annotator'));
        $mform->setExpanded('stepshdr');
        $mform->addElement('static', 'stepsinfo', '', get_string(
            'toursteps_desc',
            'local_annotator',
            (object)['min' => tour_manager::MIN_STEPS, 'max' => tour_manager::MAX_STEPS]
        ));

        if (!$candidates) {
            $mform->addElement('static', 'nocandidates', '', get_string('nocandidates', 'local_annotator'));
        }
        foreach ($candidates as $item) {
            $group = [];
            $group[] = $mform->createElement('advcheckbox', 'include', '', get_string('include', 'local_annotator'));
            $group[] = $mform->createElement(
                'text',
                'order',
                get_string('order', 'local_annotator'),
                ['size' => 3, 'aria-label' => get_string('order', 'local_annotator')]
            );
            $group[] = $mform->createElement(
                'text',
                'hint',
                get_string('hint', 'local_annotator'),
                ['size' => 40, 'placeholder' => get_string('hintplaceholder', 'local_annotator'),
                'aria-label' => get_string(
                    'hint',
                    'local_annotator'
                )]
            );
            $label = ($item->visibility === 'prompt' ? '[' . get_string('teacherprompt', 'local_annotator') . '] ' : '')
                . '“' . s(anchor_validator::shorten($item->quoteexact, 120)) . '”';
            $mform->addGroup($group, 'step_' . $item->id, $label, ' ', true);
            $mform->setType('step_' . $item->id . '[order]', PARAM_INT);
            $mform->setType('step_' . $item->id . '[hint]', PARAM_RAW);
        }
        $this->add_action_buttons();
    }

    /**
     * Validation of the number of stops.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $count = 0;
        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'step_') && !empty($value['include'])) {
                $count++;
            }
        }
        if ($count < tour_manager::MIN_STEPS || $count > tour_manager::MAX_STEPS) {
            $errors['name'] = get_string(
                'errortoursteps',
                'local_annotator',
                (object)['min' => tour_manager::MIN_STEPS, 'max' => tour_manager::MAX_STEPS]
            );
        }
        return $errors;
    }
}
