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

namespace local_annotator\output;

use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;
use moodle_url;
use renderer_base;

/**
 * Setup assistant: the steps of the admin configuration with health checks and advice.
 *
 * Used twice: as the full "Setup assistant" page and as the compact step bar on top of
 * each settings page, so admins always see where they are, what is next and what still
 * needs attention.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_status implements \renderable, \templatable {
    /** @var string[] Settings pages in wizard order. */
    public const STEPS = [
        'local_annotator_general' => 'stepactivation',
        'local_annotator_collab' => 'stepcollaboration',
        'local_annotator_insights' => 'stepinsights',
        'local_annotator_advanced' => 'stepadvanced',
    ];

    /**
     * Constructor.
     *
     * @param string $current Section name of the page being shown, '' on the assistant page.
     */
    public function __construct(
        /** @var string Section name of the page being shown. */
        protected string $current = '',
    ) {
    }

    /**
     * Runs the health checks.
     *
     * @return array[] Each with step, status (ok, warning, error, info), message, advice.
     */
    public function checks(): array {
        global $DB;
        $config = get_config('local_annotator');
        $checks = [];

        $sitemode = (string)($config->sitemode ?? policy_resolver::MODE_DISABLED);
        $checks[] = [
            'step' => 'local_annotator_general',
            'status' => $sitemode === policy_resolver::MODE_DISABLED ? 'error' : 'ok',
            'message' => get_string('check_sitemode_' . $sitemode, 'local_annotator'),
            'advice' => $sitemode === policy_resolver::MODE_DISABLED ? get_string('check_sitemode_advice', 'local_annotator') : '',
        ];

        $mods = context_guard::enabled_modules();
        $checks[] = [
            'step' => 'local_annotator_general',
            'status' => $mods ? (in_array('assign', $mods, true) ? 'warning' : 'ok') : 'error',
            'message' => get_string('check_modules', 'local_annotator', count($mods)),
            'advice' => !$mods ? get_string('check_modules_none', 'local_annotator')
                : (in_array('assign', $mods, true) ? get_string('check_modules_assign', 'local_annotator') : ''),
        ];

        $coursedefault = (string)($config->coursedefault ?? policy_resolver::MODE_DISABLED);
        $courses = $DB->count_records_select('local_annotator_policy', "cmid = 0 AND mode <> 'disabled'");
        $checks[] = [
            'step' => 'local_annotator_general',
            'status' => ($coursedefault === policy_resolver::MODE_DISABLED && $courses === 0) ? 'info' : 'ok',
            'message' => get_string('check_courses', 'local_annotator', (object)[
                'default' => get_string('mode' . ($coursedefault === 'disabled' ? 'off' : $coursedefault), 'local_annotator'),
                'count' => $courses,
            ]),
            'advice' => ($coursedefault === policy_resolver::MODE_DISABLED && $courses === 0)
                ? get_string('check_courses_advice', 'local_annotator') : '',
        ];

        $ratelimit = (int)($config->ratelimit ?? 0);
        $checks[] = [
            'step' => 'local_annotator_collab',
            'status' => $ratelimit > 0 ? 'ok' : 'warning',
            'message' => $ratelimit > 0 ? get_string('check_ratelimit', 'local_annotator', $ratelimit)
                : get_string('check_ratelimit_off', 'local_annotator'),
            'advice' => $ratelimit > 0 ? '' : get_string('check_ratelimit_advice', 'local_annotator'),
        ];

        $threshold = (int)($config->heatmapthreshold ?? 3);
        $checks[] = [
            'step' => 'local_annotator_insights',
            'status' => $threshold >= 3 ? 'ok' : 'warning',
            'message' => get_string('check_threshold', 'local_annotator', $threshold),
            'advice' => $threshold >= 3 ? '' : get_string('check_threshold_advice', 'local_annotator'),
        ];

        $retention = (int)($config->retentionpersonal ?? 0) + (int)($config->retentionshared ?? 0);
        $checks[] = [
            'step' => 'local_annotator_insights',
            'status' => $retention > 0 ? 'ok' : 'info',
            'message' => $retention > 0 ? get_string('check_retention', 'local_annotator')
                : get_string('check_retention_off', 'local_annotator'),
            'advice' => $retention > 0 ? '' : get_string('check_retention_advice', 'local_annotator'),
        ];

        $task = \core\task\manager::get_scheduled_task(\local_annotator\task\retention_cleanup::class);
        $lastcron = (int)get_config('tool_task', 'lastcronstart');
        $cronok = $lastcron > time() - DAYSECS;
        $taskok = $task && !$task->get_disabled();
        $checks[] = [
            'step' => 'local_annotator_insights',
            'status' => ($taskok && $cronok) ? 'ok' : 'warning',
            'message' => get_string($taskok ? 'check_task' : 'check_task_disabled', 'local_annotator'),
            'advice' => $cronok ? '' : get_string('check_cron_advice', 'local_annotator'),
        ];

        $student = $DB->get_record('role', ['shortname' => 'student']);
        $allowed = $student && $DB->record_exists('role_capabilities', [
            'roleid' => $student->id, 'capability' => 'local/annotator:highlight', 'permission' => CAP_ALLOW,
            'contextid' => \context_system::instance()->id,
        ]);
        $checks[] = [
            'step' => 'local_annotator_advanced',
            'status' => $allowed ? 'ok' : 'warning',
            'message' => get_string($allowed ? 'check_caps' : 'check_caps_missing', 'local_annotator'),
            'advice' => $allowed ? '' : get_string('check_caps_advice', 'local_annotator'),
        ];
        return $checks;
    }

    /**
     * Template data.
     *
     * @param renderer_base $output
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $checks = $this->checks();
        $steps = [];
        $index = 0;
        $keys = array_keys(self::STEPS);
        $currentindex = array_search($this->current, $keys, true);
        $okcount = 0;
        foreach ($checks as $check) {
            $okcount += in_array($check['status'], ['ok', 'info'], true) ? 1 : 0;
        }

        foreach (self::STEPS as $section => $string) {
            $mine = array_filter($checks, static fn($c) => $c['step'] === $section);
            $state = 'ok';
            foreach ($mine as $c) {
                if ($c['status'] === 'error') {
                    $state = 'error';
                } else if ($c['status'] === 'warning' && $state !== 'error') {
                    $state = 'warning';
                }
            }
            $steps[] = [
                'number' => ++$index,
                'title' => get_string($string, 'local_annotator'),
                'description' => get_string($string . '_desc', 'local_annotator'),
                'url' => (new moodle_url('/admin/settings.php', ['section' => $section]))->out(false),
                'current' => $section === $this->current,
                'done' => $currentindex !== false && $index - 1 < $currentindex,
                'ok' => $state === 'ok',
                'warning' => $state === 'warning',
                'error' => $state === 'error',
                'checks' => array_values(array_map(static fn($c) => $c + [
                    'isok' => $c['status'] === 'ok',
                    'iswarning' => $c['status'] === 'warning',
                    'iserror' => $c['status'] === 'error',
                    'isinfo' => $c['status'] === 'info',
                ], $mine)),
            ];
        }

        $next = null;
        if ($currentindex !== false && isset($keys[$currentindex + 1])) {
            $next = [
                'title' => get_string(self::STEPS[$keys[$currentindex + 1]], 'local_annotator'),
                'url' => (new moodle_url('/admin/settings.php', ['section' => $keys[$currentindex + 1]]))->out(false),
            ];
        }
        return [
            'steps' => $steps,
            'compact' => $this->current !== '',
            'progress' => (int)round($okcount / max(1, count($checks)) * 100),
            'passed' => $okcount,
            'total' => count($checks),
            'next' => $next,
            'assistanturl' => (new moodle_url('/local/annotator/setup.php'))->out(false),
            'ready' => $okcount === count($checks),
        ];
    }
}
