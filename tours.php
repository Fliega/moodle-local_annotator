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
 * Guided reading tours of an activity: list, create, edit, delete.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_annotator\local\collaboration\tour_manager;
use local_annotator\local\policy\policy_resolver;

$cmid = required_param('cmid', PARAM_INT);
$tourid = optional_param('tourid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($cmid);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('local/annotator:createprompts', $context);
$policy = policy_resolver::resolve($context);
if (!$policy->is_collaborative()) {
    throw new moodle_exception('errortourscollab', 'local_annotator');
}

$url = new moodle_url('/local/annotator/tours.php', ['cmid' => $cmid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('guidedtours', 'local_annotator'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('guidedtours', 'local_annotator'), $url);

if ($action === 'delete' && $tourid && confirm_sesskey()) {
    tour_manager::delete($tourid, $cmid);
    redirect($url, get_string('deleted', 'local_annotator'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'edit') {
    $candidates = tour_manager::candidates($context);
    $form = new \local_annotator\form\tour(
        new moodle_url($url, ['action' => 'edit', 'tourid' => $tourid]),
        ['candidates' => $candidates]
    );
    $defaults = ['cmid' => $cmid, 'tourid' => $tourid, 'active' => 1];
    if ($tourid) {
        $tour = $DB->get_record('local_annotator_tours', ['id' => $tourid, 'cmid' => $cmid], '*', MUST_EXIST);
        $defaults['name'] = $tour->name;
        $defaults['active'] = $tour->active;
        $defaults['intro_editor'] = ['text' => $tour->intro, 'format' => $tour->introformat];
        foreach ($DB->get_records('local_annotator_toursteps', ['tourid' => $tourid]) as $step) {
            $defaults['step_' . $step->itemid] = ['include' => 1, 'order' => $step->sortorder + 1, 'hint' => $step->hint];
        }
    }
    $form->set_data($defaults);
    if ($form->is_cancelled()) {
        redirect($url);
    } else if ($data = $form->get_data()) {
        $steps = [];
        foreach ((array)$data as $key => $value) {
            if (str_starts_with($key, 'step_') && !empty($value['include'])) {
                $steps[] = ['itemid' => (int)substr($key, 5), 'order' => (int)($value['order'] ?? 999),
                    'hint' => (string)($value['hint'] ?? '')];
            }
        }
        usort($steps, static fn($a, $b) => $a['order'] <=> $b['order']);
        tour_manager::save($context, (object)[
            'id' => $tourid,
            'name' => $data->name,
            'intro' => $data->intro_editor['text'] ?? '',
            'introformat' => $data->intro_editor['format'] ?? FORMAT_HTML,
            'active' => $data->active,
            'steps' => $steps,
        ]);
        redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->heading($tourid ? get_string('edittour', 'local_annotator') : get_string('newtour', 'local_annotator'));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('guidedtours', 'local_annotator'));
echo html_writer::tag('p', get_string('toursintro', 'local_annotator'), ['class' => 'text-body-secondary']);
$tours = $DB->get_records('local_annotator_tours', ['cmid' => $cmid], 'id ASC');
if ($tours) {
    $table = new html_table();
    $table->head = [get_string('tourname', 'local_annotator'), get_string('toursteps', 'local_annotator'),
        get_string('status'), ''];
    foreach ($tours as $tour) {
        $count = $DB->count_records('local_annotator_toursteps', ['tourid' => $tour->id]);
        $table->data[] = [
            format_string($tour->name),
            $count,
            $tour->active ? get_string('active', 'local_annotator') : get_string('inactive', 'local_annotator'),
            html_writer::link(
                new moodle_url($url, ['action' => 'edit', 'tourid' => $tour->id]),
                get_string('edit'),
                ['class' => 'btn btn-sm btn-outline-secondary me-1']
            ) .
            html_writer::link(
                new moodle_url($url, ['action' => 'delete', 'tourid' => $tour->id, 'sesskey' => sesskey()]),
                get_string('delete'),
                ['class' => 'btn btn-sm btn-outline-danger']
            ),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('notours', 'local_annotator'), 'info');
}
echo html_writer::link(
    new moodle_url($url, ['action' => 'edit']),
    get_string('newtour', 'local_annotator'),
    ['class' => 'btn btn-primary']
);
echo ' ' . html_writer::link($cm->url, get_string('backtoactivity', 'local_annotator'), ['class' => 'btn btn-link']);
echo $OUTPUT->footer();
