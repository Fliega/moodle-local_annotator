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
 * Legacy callbacks that have no hook equivalent yet: course navigation and the
 * activity settings form (governance tier 3).
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;

/**
 * Adds the Study hub, Workshop and Annotator settings to the course "More" menu.
 *
 * @param navigation_node $navigation
 * @param stdClass $course
 * @param context_course $context
 */
function local_annotator_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context): void {
    if (!isloggedin() || isguestuser() || (int)$course->id === SITEID) {
        return;
    }
    $sitemode = get_config('local_annotator', 'sitemode');
    if (empty($sitemode) || $sitemode === policy_resolver::MODE_DISABLED) {
        return;
    }
    $policy = policy_resolver::resolve($context);
    $pix = new pix_icon('i/marker', '');
    if ($policy->can_highlight() || $policy->can_teachernotes()) {
        $navigation->add(
            get_string('studyhub', 'local_annotator'),
            new moodle_url('/local/annotator/index.php', ['id' => $course->id]),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_annotator_studyhub',
            $pix
        );
    }
    if ($policy->is_collaborative() && ($policy->has('share') || $policy->has('createprompts'))) {
        $navigation->add(
            get_string('workshop', 'local_annotator'),
            new moodle_url('/local/annotator/workshop.php', ['id' => $course->id]),
            navigation_node::TYPE_CUSTOM,
            null,
            'local_annotator_workshop',
            new pix_icon('i/group', '')
        );
    }
    if (has_capability('local/annotator:manage', $context)) {
        $navigation->add(
            get_string('coursesettings', 'local_annotator'),
            new moodle_url('/local/annotator/course_settings.php', ['id' => $course->id]),
            navigation_node::TYPE_SETTING,
            null,
            'local_annotator_settings',
            new pix_icon('i/settings', '')
        );
    }
}

/**
 * Adds the annotator section to activity settings forms of supported modules.
 *
 * @param moodleform_mod $formwrapper
 * @param MoodleQuickForm $mform
 */
function local_annotator_coursemodule_standard_elements($formwrapper, $mform): void {
    $current = $formwrapper->get_current();
    $modname = (string)($current->modulename ?? '');
    $sitemode = get_config('local_annotator', 'sitemode');
    if (
        $modname === '' || empty($sitemode) || $sitemode === policy_resolver::MODE_DISABLED
            || !context_guard::module_allowed($modname)
    ) {
        return;
    }
    $course = $formwrapper->get_course();
    if (!has_capability('local/annotator:manage', context_course::instance($course->id))) {
        return;
    }

    $mform->addElement('header', 'local_annotator_hdr', get_string('activitysettings', 'local_annotator'));

    $modes = [
        policy_resolver::MODE_INHERIT => get_string('modeinherit', 'local_annotator'),
        policy_resolver::MODE_DISABLED => get_string('modeoff', 'local_annotator'),
        policy_resolver::MODE_PERSONAL => get_string('modepersonal', 'local_annotator'),
        policy_resolver::MODE_COLLAB => get_string('modecollaborative', 'local_annotator'),
    ];
    $mform->addElement('select', 'local_annotator_mode', get_string('activitymode', 'local_annotator'), $modes);
    $mform->addHelpButton('local_annotator_mode', 'activitymode', 'local_annotator');

    $mform->addElement('advcheckbox', 'local_annotator_blindfirst', get_string('blindfirst', 'local_annotator'));
    $mform->addHelpButton('local_annotator_blindfirst', 'blindfirst', 'local_annotator');
    $mform->hideIf('local_annotator_blindfirst', 'local_annotator_mode', 'neq', policy_resolver::MODE_COLLAB);

    $mform->addElement('advcheckbox', 'local_annotator_premoderation', get_string('premoderation', 'local_annotator'));
    $mform->addHelpButton('local_annotator_premoderation', 'premoderation', 'local_annotator');
    $mform->hideIf('local_annotator_premoderation', 'local_annotator_mode', 'neq', policy_resolver::MODE_COLLAB);

    $mform->addElement(
        'date_time_selector',
        'local_annotator_timestart',
        get_string('windowstart', 'local_annotator'),
        ['optional' => true]
    );
    $mform->addHelpButton('local_annotator_timestart', 'windowstart', 'local_annotator');
    $mform->hideIf('local_annotator_timestart', 'local_annotator_mode', 'neq', policy_resolver::MODE_COLLAB);
    $mform->addElement(
        'date_time_selector',
        'local_annotator_timeend',
        get_string('windowend', 'local_annotator'),
        ['optional' => true]
    );
    $mform->hideIf('local_annotator_timeend', 'local_annotator_mode', 'neq', policy_resolver::MODE_COLLAB);

    $defaults = ['local_annotator_mode' => policy_resolver::MODE_INHERIT];
    $cm = $formwrapper->get_coursemodule();
    if ($cm) {
        $row = policy_resolver::get_record(context_module::instance($cm->id)->id);
        if ($row) {
            $defaults = [
                'local_annotator_mode' => $row->mode,
                'local_annotator_blindfirst' => $row->blindfirst,
                'local_annotator_premoderation' => $row->premoderation,
                'local_annotator_timestart' => $row->timestart,
                'local_annotator_timeend' => $row->timeend,
            ];
        }
    }
    foreach ($defaults as $name => $value) {
        $mform->setDefault($name, $value);
    }
}

/**
 * Validates the activity window.
 *
 * @param moodleform_mod $formwrapper
 * @param array $data
 * @return array Errors keyed by element name.
 */
function local_annotator_coursemodule_validation($formwrapper, array $data): array {
    $start = (int)($data['local_annotator_timestart'] ?? 0);
    $end = (int)($data['local_annotator_timeend'] ?? 0);
    if ($start && $end && $end <= $start) {
        return ['local_annotator_timeend' => get_string('errorwindow', 'local_annotator')];
    }
    return [];
}

/**
 * Stores the activity policy after the settings form was saved.
 *
 * A row is only written when the teacher changed something from "inherit", so courses
 * with hundreds of activities do not get hundreds of empty policy rows.
 *
 * @param stdClass $data Form data.
 * @param stdClass $course
 * @return stdClass
 */
function local_annotator_coursemodule_edit_post_actions(stdClass $data, stdClass $course): stdClass {
    if (
        !isset($data->local_annotator_mode) || empty($data->coursemodule)
            || !has_capability('local/annotator:manage', context_course::instance($course->id))
    ) {
        return $data;
    }
    $context = context_module::instance($data->coursemodule);
    $existing = policy_resolver::get_record($context->id);
    $changed = $data->local_annotator_mode !== policy_resolver::MODE_INHERIT
        || !empty($data->local_annotator_blindfirst) || !empty($data->local_annotator_premoderation)
        || !empty($data->local_annotator_timestart) || !empty($data->local_annotator_timeend);
    if ($existing || $changed) {
        policy_resolver::save($context, (object)[
            'mode' => $data->local_annotator_mode,
            'blindfirst' => $data->local_annotator_blindfirst ?? 0,
            'premoderation' => $data->local_annotator_premoderation ?? 0,
            'locked' => $existing->locked ?? 0,
            'timestart' => $data->local_annotator_timestart ?? 0,
            'timeend' => $data->local_annotator_timeend ?? 0,
        ]);
    }
    return $data;
}
