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

use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\collaboration\notifier;
use local_annotator\local\policy\policy_resolver;
use local_annotator\local\study_query;

/**
 * Moodle App support: a "Study notes" tab in the course with the student's notebook.
 *
 * Highlighting inside the app is not offered: the app renders activity content in its own
 * components, so text anchors from the web would not line up. The notebook gives students
 * their highlights and notes on the go, with links that open the passage in the browser.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mobile {
    /**
     * Course tab view.
     *
     * @param array $args courseid and userid from the app.
     * @return array
     */
    public static function mobile_course_view(array $args): array {
        global $USER;
        $courseid = (int)$args['courseid'];
        $context = \context_course::instance($courseid);
        require_login($courseid, false, null, true, true);
        $policy = policy_resolver::resolve($context);

        $items = [];
        if ($policy->can_highlight()) {
            $query = new study_query($courseid, (int)$USER->id);
            $modinfo = get_fast_modinfo($courseid);
            foreach ($query->items(0, 300) as $item) {
                if ($item->cmid && (!isset($modinfo->cms[$item->cmid]) || !$modinfo->cms[$item->cmid]->uservisible)) {
                    continue;
                }
                $items[] = [
                    'quote' => anchor_validator::shorten($item->quoteexact, 300),
                    'note' => format_text($item->notebody, FORMAT_PLAIN, ['context' => $context]),
                    'source' => $item->cmid ? $modinfo->cms[$item->cmid]->get_formatted_name(['escape' => false])
                        : get_string('coursepage', 'local_annotator'),
                    'url' => notifier::item_url($item)->out(false),
                    'color' => $item->color,
                ];
            }
        }
        // App templates are Angular templates: braces in user content must never reach them unescaped,
        // or "{{ ... }}" typed into a note would be evaluated as an expression.
        $safe = static fn(string $text): string => str_replace(['{', '}'], ['&#123;', '&#125;'], $text);
        $html = '<ion-list>';
        foreach ($items as $i) {
            $html .= '<ion-item class="ion-text-wrap"><ion-label>'
                . '<p class="local-annotator-quote local-annotator-' . s($i['color']) . '">“' . $safe(s($i['quote'])) . '”</p>'
                . ($i['note'] !== '' ? '<div>' . $safe($i['note']) . '</div>' : '')
                . '<p><small>' . $safe(s($i['source'])) . '</small> · '
                . '<a href="' . s($i['url']) . '" core-link capture="false">'
                . s(get_string('jumptocontext', 'local_annotator')) . '</a></p>'
                . '</ion-label></ion-item>';
        }
        if (!$items) {
            $html .= '<ion-item><ion-label>{{ \'plugin.local_annotator.mobilenonotes\' | translate }}</ion-label></ion-item>';
        }
        $html .= '</ion-list>';
        return [
            'templates' => [['id' => 'main', 'html' => $html]],
            'javascript' => '',
            'otherdata' => '',
        ];
    }
}
