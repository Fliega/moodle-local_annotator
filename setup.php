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
 * Setup assistant: every configuration step with live health checks and advice.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_annotator_setup');

$status = new \local_annotator\output\setup_status();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('setupassistant', 'local_annotator'));
echo html_writer::tag('p', get_string('setupintro', 'local_annotator'), ['class' => 'lead']);
echo $OUTPUT->render_from_template('local_annotator/admin_stepper', $status->export_for_template($OUTPUT));
echo $OUTPUT->footer();
