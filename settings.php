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
 * Admin settings (governance tier 1), organised as a four step guided setup.
 *
 * Every page starts with the step bar of the setup assistant, so the admin always sees
 * the current step, the state of each step and a link to the next one.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;

if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_category(
        'local_annotator',
        get_string('pluginname', 'local_annotator')
    ));

    $ADMIN->add('local_annotator', new admin_externalpage(
        'local_annotator_setup',
        get_string('setupassistant', 'local_annotator'),
        new moodle_url('/local/annotator/setup.php')
    ));

    $pages = [];
    foreach (\local_annotator\output\setup_status::STEPS as $section => $string) {
        $pages[$section] = new admin_settingpage(
            $section,
            get_string('stepnumber', 'local_annotator', (object)[
                'number' => count($pages) + 1,
                'title' => get_string($string, 'local_annotator'),
            ])
        );
    }

    if ($ADMIN->fulltree) {
        $stepbar = static function (string $section): admin_setting_heading {
            global $OUTPUT;
            $status = new \local_annotator\output\setup_status($section);
            return new admin_setting_heading(
                'local_annotator/stepbar_' . $section,
                '',
                $OUTPUT->render_from_template('local_annotator/admin_stepper', $status->export_for_template($OUTPUT))
            );
        };
        $modeoptions = [
            policy_resolver::MODE_DISABLED => get_string('modeoff', 'local_annotator'),
            policy_resolver::MODE_PERSONAL => get_string('modepersonal', 'local_annotator'),
            policy_resolver::MODE_COLLAB => get_string('modecollaborative', 'local_annotator'),
        ];
        $purge = static function (): void {
            cache::make('local_annotator', 'policy')->purge();
            cache::make('local_annotator', 'heatmap')->purge();
        };

        // Step 1: activation.
        $page = $pages['local_annotator_general'];
        $page->add($stepbar('local_annotator_general'));
        $setting = new admin_setting_configselect(
            'local_annotator/sitemode',
            get_string('sitemode', 'local_annotator'),
            get_string('sitemode_desc', 'local_annotator'),
            policy_resolver::MODE_DISABLED,
            [
                policy_resolver::MODE_DISABLED => get_string('sitemodedisabled', 'local_annotator'),
                policy_resolver::MODE_PERSONAL => get_string('sitemodepersonal', 'local_annotator'),
                policy_resolver::SITE_COURSE => get_string('sitemodecourse', 'local_annotator'),
            ]
        );
        $setting->set_updatedcallback($purge);
        $page->add($setting);

        $setting = new admin_setting_configselect(
            'local_annotator/coursedefault',
            get_string('coursedefault', 'local_annotator'),
            get_string('coursedefault_desc', 'local_annotator'),
            policy_resolver::MODE_DISABLED,
            $modeoptions
        );
        $setting->set_updatedcallback($purge);
        $page->add($setting);
        $page->hide_if('local_annotator/coursedefault', 'local_annotator/sitemode', 'eq', policy_resolver::MODE_DISABLED);

        $modchoices = [];
        foreach (context_guard::supported_modules() as $mod) {
            $modchoices[$mod] = $mod === 'course'
                ? get_string('coursepage', 'local_annotator')
                : get_string('modulenameplural', $mod);
        }
        $setting = new admin_setting_configmulticheckbox(
            'local_annotator/modules',
            get_string('modules', 'local_annotator'),
            get_string('modules_desc', 'local_annotator'),
            array_fill_keys(context_guard::DEFAULT_MODULES, 1),
            $modchoices
        );
        $setting->set_updatedcallback($purge);
        $page->add($setting);

        $page->add(new admin_setting_configselect(
            'local_annotator/drawerside',
            get_string('drawerside', 'local_annotator'),
            get_string('drawerside_desc', 'local_annotator'),
            'right',
            [
                'right' => get_string('right', 'editor'),
                'left' => get_string('left', 'editor'),
            ]
        ));

        // Step 2: collaboration and safety.
        $page = $pages['local_annotator_collab'];
        $page->add($stepbar('local_annotator_collab'));
        $page->add(new admin_setting_heading(
            'local_annotator/collabdefaults',
            get_string('collabdefaults', 'local_annotator'),
            get_string('collabdefaults_desc', 'local_annotator')
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/defaultblindfirst',
            get_string('blindfirst', 'local_annotator'),
            get_string('defaultblindfirst_desc', 'local_annotator'),
            0
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/defaultpremoderation',
            get_string('premoderation', 'local_annotator'),
            get_string('defaultpremoderation_desc', 'local_annotator'),
            0
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/showauthors',
            get_string('showauthors', 'local_annotator'),
            get_string('showauthors_desc', 'local_annotator'),
            1
        ));
        $reactions = [];
        foreach (annotation_manager::REACTIONS as $r) {
            $reactions[$r] = get_string('reaction_' . $r, 'local_annotator');
        }
        $page->add(new admin_setting_configmulticheckbox(
            'local_annotator/reactions',
            get_string('reactions', 'local_annotator'),
            get_string('reactions_desc', 'local_annotator'),
            array_fill_keys(annotation_manager::REACTIONS, 1),
            $reactions
        ));

        $page->add(new admin_setting_heading(
            'local_annotator/safety',
            get_string('safety', 'local_annotator'),
            get_string('safety_desc', 'local_annotator')
        ));
        $page->add(new admin_setting_configtext(
            'local_annotator/ratelimit',
            get_string('ratelimit', 'local_annotator'),
            get_string('ratelimit_desc', 'local_annotator'),
            30,
            PARAM_INT
        ));
        $page->add(new admin_setting_configtext(
            'local_annotator/maxquote',
            get_string('maxquote', 'local_annotator'),
            get_string('maxquote_desc', 'local_annotator'),
            2000,
            PARAM_INT
        ));
        $page->add(new admin_setting_configtext(
            'local_annotator/maxnote',
            get_string('maxnote', 'local_annotator'),
            get_string('maxnote_desc', 'local_annotator'),
            5000,
            PARAM_INT
        ));
        $page->add(new admin_setting_configtextarea(
            'local_annotator/wordlist',
            get_string('wordlist', 'local_annotator'),
            get_string('wordlist_desc', 'local_annotator'),
            '',
            PARAM_TEXT
        ));

        $page->add(new admin_setting_heading(
            'local_annotator/notifications',
            get_string('notifications', 'local_annotator'),
            get_string('notifications_desc', 'local_annotator')
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/notifyreplies',
            get_string('notifyreplies', 'local_annotator'),
            get_string('notifyreplies_desc', 'local_annotator'),
            1
        ));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/notifyprompts',
            get_string('notifyprompts', 'local_annotator'),
            get_string('notifyprompts_desc', 'local_annotator'),
            1
        ));

        // Step 3: heatmap, privacy and retention.
        $page = $pages['local_annotator_insights'];
        $page->add($stepbar('local_annotator_insights'));
        $page->add(new admin_setting_configcheckbox(
            'local_annotator/heatmappersonal',
            get_string('heatmappersonal', 'local_annotator'),
            get_string('heatmappersonal_desc', 'local_annotator'),
            1
        ));
        $page->add(new admin_setting_configselect(
            'local_annotator/heatmapthreshold',
            get_string('heatmapthreshold', 'local_annotator'),
            get_string('heatmapthreshold_desc', 'local_annotator'),
            3,
            array_combine(range(1, 10), range(1, 10))
        ));
        $retention = [0 => get_string('retentionforever', 'local_annotator')];
        foreach ([30, 90, 180, 365, 730, 1095, 1825] as $days) {
            $retention[$days] = get_string('numdays', '', $days);
        }
        foreach (['personal', 'shared', 'teacher'] as $kind) {
            $page->add(new admin_setting_configselect(
                'local_annotator/retention' . $kind,
                get_string('retention' . $kind, 'local_annotator'),
                get_string('retention' . $kind . '_desc', 'local_annotator'),
                0,
                $retention
            ));
        }

        // Step 4: advanced.
        $page = $pages['local_annotator_advanced'];
        $page->add($stepbar('local_annotator_advanced'));
        $page->add(new admin_setting_heading(
            'local_annotator/palette',
            get_string('palette', 'local_annotator'),
            get_string('palette_desc', 'local_annotator')
        ));
        foreach (annotation_manager::COLORS as $color) {
            $page->add(new admin_setting_configtext(
                'local_annotator/label_' . $color,
                get_string('colorlabel', 'local_annotator', get_string('color_' . $color, 'local_annotator')),
                '',
                '',
                PARAM_TEXT,
                30
            ));
        }
        $page->add(new admin_setting_configtextarea(
            'local_annotator/rootselectors',
            get_string('rootselectors', 'local_annotator'),
            get_string('rootselectors_desc', 'local_annotator'),
            '',
            PARAM_RAW_TRIMMED
        ));
        $page->add(new admin_setting_heading(
            'local_annotator/capsinfo',
            get_string('capsinfo', 'local_annotator'),
            get_string('capsinfo_desc', 'local_annotator', (new moodle_url('/admin/roles/manage.php'))->out(false))
        ));
    }

    foreach ($pages as $page) {
        $ADMIN->add('local_annotator', $page);
    }
}
