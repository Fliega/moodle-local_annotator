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

namespace local_annotator;

use core\hook\output\before_footer_html_generation;
use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\policy_resolver;

/**
 * Hook callbacks.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {

    /** @var string[] Layouts where the reading layer never appears. "secure" is used by Safe Exam Browser setups. */
    private const SKIPPED_LAYOUTS = ['embedded', 'popup', 'print', 'secure', 'maintenance', 'redirect', 'frametop', 'login'];

    /**
     * Adds the reading layer to eligible pages.
     *
     * The callback runs on every page of the site, so it is ordered from the cheapest
     * check to the most expensive one, and the common "not here" outcome costs no
     * database query at all. Any unexpected error is reported through debugging() and
     * swallowed: an annotation tool must never break the page a student is reading.
     *
     * The data passed to the browser is minimal (ids and a selector). Everything else,
     * including the permissions, is fetched through the external API where it is checked
     * again, so a tampered page config gains nothing.
     *
     * @param before_footer_html_generation $hook
     */
    public static function before_footer_html_generation(before_footer_html_generation $hook): void {
        global $PAGE;
        try {
            if (during_initial_install() || (defined('AJAX_SCRIPT') && AJAX_SCRIPT) || !isloggedin() || isguestuser()) {
                return;
            }
            $sitemode = get_config('local_annotator', 'sitemode');
            if (empty($sitemode) || $sitemode === policy_resolver::MODE_DISABLED) {
                return;
            }
            if (in_array($PAGE->pagelayout, self::SKIPPED_LAYOUTS, true)) {
                return;
            }
            $modname = context_guard::page_module($PAGE);
            if ($modname === null) {
                return;
            }
            // Editing mode on the course page belongs to drag and drop of activities.
            if ($modname === 'course' && $PAGE->user_is_editing()) {
                return;
            }
            $policy = policy_resolver::resolve($PAGE->context);
            if (!$policy->can_highlight() && !$policy->can_teachernotes() && !$policy->is_collaborative()) {
                return;
            }
            $PAGE->requires->js_call_amd('local_annotator/main', 'init', [[
                'contextid' => (int)$PAGE->context->id,
                'courseid' => $policy->courseid,
                'pagekey' => context_guard::page_key($PAGE, $modname),
                'pageurl' => $PAGE->url->out_as_local_url(false),
                'root' => context_guard::root_selector($modname),
                'side' => get_config('local_annotator', 'drawerside') === 'left' ? 'left' : 'right',
            ]]);
        } catch (\Throwable $e) {
            debugging('local_annotator: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
