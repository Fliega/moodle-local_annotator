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

use local_annotator\local\policy\policy_resolver;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Course level policy form (governance tier 2).
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_policy extends \moodleform {

    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $sitepersonal = $this->_customdata['sitepersonal'] ?? false;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('header', 'modehdr', get_string('coursemodehdr', 'local_annotator'));
        $mform->setExpanded('modehdr');
        $modes = [
            policy_resolver::MODE_DISABLED => get_string('modeoff', 'local_annotator'),
            policy_resolver::MODE_PERSONAL => get_string('modepersonal', 'local_annotator'),
        ];
        if (!$sitepersonal) {
            $modes[policy_resolver::MODE_COLLAB] = get_string('modecollaborative', 'local_annotator');
        }
        $mform->addElement('select', 'mode', get_string('coursemode', 'local_annotator'), $modes);
        $mform->addHelpButton('mode', 'coursemode', 'local_annotator');
        if ($sitepersonal) {
            $mform->addElement('static', 'sitepersonalinfo', '', get_string('sitepersonalinfo', 'local_annotator'));
        }

        $mform->addElement('header', 'collabhdr', get_string('collabhdr', 'local_annotator'));
        $mform->setExpanded('collabhdr');
        $mform->addElement('advcheckbox', 'blindfirst', get_string('blindfirst', 'local_annotator'));
        $mform->addHelpButton('blindfirst', 'blindfirst', 'local_annotator');
        $mform->addElement('advcheckbox', 'premoderation', get_string('premoderation', 'local_annotator'));
        $mform->addHelpButton('premoderation', 'premoderation', 'local_annotator');
        $mform->addElement('advcheckbox', 'crossgroup', get_string('crossgroup', 'local_annotator'));
        $mform->addHelpButton('crossgroup', 'crossgroup', 'local_annotator');
        $mform->addElement('advcheckbox', 'boardopen', get_string('boardopen', 'local_annotator'));
        $mform->addHelpButton('boardopen', 'boardopen', 'local_annotator');
        $mform->addElement('advcheckbox', 'locked', get_string('lockcollab', 'local_annotator'));
        $mform->addHelpButton('locked', 'lockcollab', 'local_annotator');
        $mform->addElement('date_time_selector', 'timestart', get_string('windowstart', 'local_annotator'), ['optional' => true]);
        $mform->addHelpButton('timestart', 'windowstart', 'local_annotator');
        $mform->addElement('date_time_selector', 'timeend', get_string('windowend', 'local_annotator'), ['optional' => true]);
        foreach (['blindfirst', 'premoderation', 'crossgroup', 'boardopen', 'locked', 'timestart', 'timeend'] as $name) {
            $mform->hideIf($name, 'mode', 'neq', policy_resolver::MODE_COLLAB);
        }

        $this->add_action_buttons();
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!empty($data['timestart']) && !empty($data['timeend']) && $data['timeend'] <= $data['timestart']) {
            $errors['timeend'] = get_string('errorwindow', 'local_annotator');
        }
        return $errors;
    }
}
