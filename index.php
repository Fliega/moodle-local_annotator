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
 * Course Study Hub: every own highlight and note of a course in one searchable notebook.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\collaboration\notifier;
use local_annotator\local\policy\policy_resolver;
use local_annotator\local\study_query;

$courseid = required_param('id', PARAM_INT);
$scope = optional_param('scope', 'mine', PARAM_ALPHA);
$filters = [
    'cmid' => optional_param('cmid', 0, PARAM_INT),
    'color' => optional_param('color', '', PARAM_ALPHA),
    'tag' => optional_param('tag', '', PARAM_ALPHA),
    'q' => optional_param('q', '', PARAM_RAW_TRIMMED),
];
$page = optional_param('page', 0, PARAM_INT);
$perpage = 40;

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
$policy = policy_resolver::resolve($context);
if (!$policy->can_highlight() && !$policy->can_teachernotes()) {
    throw new moodle_exception('errornotavailable', 'local_annotator');
}
if ($scope === 'teaching' && !$policy->can_teachernotes()) {
    $scope = 'mine';
}
$filters['color'] = in_array($filters['color'], annotation_manager::COLORS, true) ? $filters['color'] : '';
$filters['tag'] = in_array($filters['tag'], annotation_manager::TAGS, true) ? $filters['tag'] : '';

$given = static fn($value) => $value !== null && $value !== '' && $value !== 0;
$urlparams = array_filter(['id' => $courseid, 'scope' => $scope === 'mine' ? null : $scope] + $filters, $given);
$url = new moodle_url('/local/annotator/index.php', $urlparams);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('studyhub', 'local_annotator') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('studyhub', 'local_annotator'), $url);

$query = new study_query($courseid, (int)$USER->id, $scope, $filters);
$total = $query->count();
$items = $query->items($page * $perpage, $perpage);
$modinfo = get_fast_modinfo($course);

// Group items by activity in reading order.
$groups = [];
$taglabels = [];
foreach (annotation_manager::TAGS as $tag) {
    $taglabels[$tag] = get_string('tag_' . $tag, 'local_annotator');
}
foreach ($items as $item) {
    $key = (int)$item->cmid;
    if (!isset($groups[$key])) {
        $cm = $key && isset($modinfo->cms[$key]) ? $modinfo->cms[$key] : null;
        if ($key && (!$cm || !$cm->uservisible)) {
            continue;
        }
        $groups[$key] = [
            'name' => $cm ? $cm->get_formatted_name(['escape' => false]) : get_string('coursepage', 'local_annotator'),
            'icon' => $cm ? $OUTPUT->pix_icon('monologo', '', $cm->modname, ['class' => 'activityicon']) : '',
            'items' => [],
        ];
    }
    $labels = $item->labels !== '' ? array_map(static fn($l) => ['label' => $l], explode(' ', $item->labels)) : [];
    $groups[$key]['items'][] = [
        'id' => $item->id,
        'color' => $item->color,
        'exact' => anchor_validator::shorten($item->quoteexact, 400),
        'notehtml' => trim((string)$item->notebody) !== ''
            ? format_text($item->notebody, (int)$item->noteformat, ['context' => $context]) : '',
        'hastag' => $item->tag !== '',
        'tag' => $item->tag,
        'taglabel' => $taglabels[$item->tag] ?? '',
        'labels' => $labels,
        'url' => notifier::item_url($item)->out(false),
        'date' => userdate($item->timemodified, get_string('strftimedatefullshort', 'core_langconfig')),
        'shared' => $item->visibility === 'shared',
        'pending' => (int)$item->status === annotation_manager::STATUS_PENDING,
    ];
}
foreach ($groups as &$group) {
    $group['count'] = count($group['items']);
}
unset($group);

$activities = [];
foreach ($query->cmids() as $cmid) {
    if ($cmid && isset($modinfo->cms[$cmid]) && $modinfo->cms[$cmid]->uservisible) {
        $activities[] = ['id' => $cmid, 'name' => $modinfo->cms[$cmid]->get_formatted_name(['escape' => false]),
            'selected' => $cmid === $filters['cmid']];
    }
}
$colorcounts = $query->color_counts();
$colors = [];
$config = get_config('local_annotator');
foreach (annotation_manager::COLORS as $color) {
    $custom = trim((string)($config->{'label_' . $color} ?? ''));
    $colors[] = [
        'color' => $color,
        'label' => $custom !== '' ? format_string($custom, true, ['escape' => false])
            : get_string('colormeaning_' . $color, 'local_annotator'),
        'count' => (int)($colorcounts[$color] ?? 0),
        'selected' => $filters['color'] === $color,
    ];
}
$tags = array_map(
    static fn($t) => ['tag' => $t, 'label' => $taglabels[$t], 'selected' => $filters['tag'] === $t],
    annotation_manager::TAGS
);

$exports = [];
if ($policy->can_export()) {
    foreach (['anki' => 'exportanki', 'markdown' => 'exportmarkdown', 'pdf' => 'exportpdf'] as $format => $string) {
        $exports[] = [
            'label' => get_string($string, 'local_annotator'),
            'url' => (new moodle_url(
                '/local/annotator/export.php',
                array_filter(['id' => $courseid, 'format' => $format, 'scope' => $scope, 'sesskey' => sesskey()] + $filters, $given)
            ))
                ->out(false),
        ];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('studyhub', 'local_annotator'));
echo $OUTPUT->render_from_template('local_annotator/studyhub', [
    'courseid' => $courseid,
    'total' => $total,
    'actionurl' => (new moodle_url('/local/annotator/index.php'))->out(false),
    'activities' => $activities,
    'colors' => $colors,
    'tags' => $tags,
    'q' => $filters['q'],
    'showteaching' => $policy->can_teachernotes(),
    'teaching' => $scope === 'teaching',
    'mineurl' => (new moodle_url('/local/annotator/index.php', ['id' => $courseid]))->out(false),
    'teachingurl' => (new moodle_url('/local/annotator/index.php', ['id' => $courseid, 'scope' => 'teaching']))->out(false),
    'groups' => array_values($groups),
    'exports' => $exports,
    'canexport' => !empty($exports),
    'pagingbar' => $OUTPUT->paging_bar($total, $page, $perpage, $url),
]);
echo $OUTPUT->footer();
