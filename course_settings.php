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
 * Course level annotator settings with an overview of all activity overrides.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;

$courseid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('local/annotator:manage', $context);

$url = new moodle_url('/local/annotator/course_settings.php', ['id' => $courseid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('coursesettings', 'local_annotator'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('coursesettings', 'local_annotator'), $url);

$sitemode = get_config('local_annotator', 'sitemode') ?: policy_resolver::MODE_DISABLED;

// Danger zone: remove the shared layer of the course (prompts, shared notes, board). Private notes stay.
if ($action === 'resetshared') {
    require_capability('local/annotator:moderate', $context);
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        $ids = $DB->get_fieldset_select(
            'local_annotator_items',
            'id',
            "courseid = ? AND visibility IN ('shared', 'prompt')",
            [$courseid]
        );
        annotation_manager::delete_items(array_map('intval', $ids));
        $colids = $DB->get_fieldset_select('local_annotator_boardcols', 'id', 'courseid = ?', [$courseid]);
        if ($colids) {
            $DB->delete_records_list('local_annotator_boardcards', 'columnid', $colids);
        }
        redirect(
            $url,
            get_string('resetshareddone', 'local_annotator', count($ids)),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('resetsharedconfirm', 'local_annotator'),
        new moodle_url($url, ['action' => 'resetshared', 'confirm' => 1, 'sesskey' => sesskey()]),
        $url
    );
    echo $OUTPUT->footer();
    exit;
}

$row = policy_resolver::get_record($context->id);
$defaults = $row ? (array)$row : (array)policy_resolver::site_defaults();
$defaults['id'] = $courseid;

$form = new \local_annotator\form\course_policy($url, ['sitepersonal' => $sitemode === policy_resolver::MODE_PERSONAL]);
$form->set_data($defaults);
if ($form->is_cancelled()) {
    redirect(new moodle_url('/course/view.php', ['id' => $courseid]));
} else if ($data = $form->get_data()) {
    policy_resolver::save($context, $data);
    redirect($url, get_string('changessaved'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('coursesettings', 'local_annotator'));

if ($sitemode === policy_resolver::MODE_DISABLED) {
    echo $OUTPUT->notification(get_string('sitedisabledinfo', 'local_annotator'), 'warning');
}
echo html_writer::tag('p', get_string('coursesettingsintro', 'local_annotator'), ['class' => 'text-body-secondary']);
$form->display();

// Overview of activities and their effective mode, so teachers see the whole cascade at a glance.
$modinfo = get_fast_modinfo($course);
$table = new html_table();
$table->head = [get_string('activity'), get_string('activitymode', 'local_annotator'),
    get_string('effectivemode', 'local_annotator'), ''];
$table->attributes['class'] = 'generaltable lannot-overview';
foreach ($modinfo->get_cms() as $cm) {
    if (!$cm->uservisible || !context_guard::module_allowed($cm->modname)) {
        continue;
    }
    $cmcontext = context_module::instance($cm->id);
    $own = policy_resolver::get_record($cmcontext->id);
    $effective = policy_resolver::effective_settings($cmcontext)->mode;
    $ownlabel = $own ? $own->mode : policy_resolver::MODE_INHERIT;
    $table->data[] = [
        $OUTPUT->pix_icon('monologo', '', $cm->modname, ['class' => 'activityicon me-1']) . $cm->get_formatted_name(),
        get_string('mode' . ($ownlabel === 'disabled' ? 'off' : $ownlabel), 'local_annotator'),
        html_writer::span(
            get_string('mode' . ($effective === 'disabled' ? 'off' : $effective), 'local_annotator'),
            'lannot-modebadge lannot-modebadge--' . $effective
        ),
        html_writer::link(
            new moodle_url('/course/modedit.php', ['update' => $cm->id], 'id_local_annotator_hdr'),
            get_string('edit'),
            ['class' => 'btn btn-sm btn-outline-secondary']
        ),
    ];
}
echo $OUTPUT->heading(get_string('activityoverview', 'local_annotator'), 3);
echo html_writer::tag('p', get_string('activityoverview_desc', 'local_annotator'), ['class' => 'small text-body-secondary']);
echo $table->data ? html_writer::table($table) : $OUTPUT->notification(get_string('noactivities', 'local_annotator'), 'info');

if (has_capability('local/annotator:moderate', $context)) {
    echo $OUTPUT->heading(get_string('dangerzone', 'local_annotator'), 3);
    echo html_writer::div(
        html_writer::tag('p', get_string('resetshared_desc', 'local_annotator'), ['class' => 'mb-2']) .
        html_writer::link(
            new moodle_url($url, ['action' => 'resetshared']),
            get_string('resetshared', 'local_annotator'),
            ['class' => 'btn btn-outline-danger btn-sm']
        ),
        'card card-body border-danger mb-4'
    );
}
echo $OUTPUT->footer();
