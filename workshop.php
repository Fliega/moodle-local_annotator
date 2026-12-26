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
 * Brainstorming and synthesis workshop of a course.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\collaboration\board_manager;
use local_annotator\local\collaboration\heatmap_analyzer;
use local_annotator\local\collaboration\moderation_manager;
use local_annotator\local\collaboration\notifier;
use local_annotator\local\policy\policy_resolver;

$courseid = required_param('id', PARAM_INT);
$cmid = optional_param('cmid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
$policy = policy_resolver::resolve($context);
if (!$policy->is_collaborative() || (!$policy->has('share') && !$policy->has('createprompts'))) {
    throw new moodle_exception('errornotavailable', 'local_annotator');
}

$url = new moodle_url('/local/annotator/workshop.php', array_filter(['id' => $courseid, 'cmid' => $cmid]));
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->add_body_class('lannot-workshop-page');
$PAGE->set_title(get_string('workshop', 'local_annotator') . ': ' . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add(get_string('workshop', 'local_annotator'), $url);

$canedit = $policy->can_create_prompts();
$canmoderate = $policy->can_moderate();
if ($canedit) {
    board_manager::ensure_default_columns($courseid);
}
$canarrange = board_manager::can_arrange($policy) && !$policy->locked;
$board = board_manager::load($policy, $context, (int)$USER->id, $cmid);

$taglabels = [];
foreach (annotation_manager::TAGS as $tag) {
    $taglabels[$tag] = get_string('tag_' . $tag, 'local_annotator');
}
$reactionlabels = [];
foreach (annotation_manager::enabled_reactions() as $r) {
    $reactionlabels[$r] = get_string('reaction_' . $r, 'local_annotator');
}
$cardctx = static function (stdClass $item) use ($taglabels, $reactionlabels, $canarrange, $policy): array {
    $reactions = [];
    foreach ($item->reactions as $r) {
        if (isset($reactionlabels[$r['type']])) {
            $reactions[] = $r + ['label' => $reactionlabels[$r['type']]];
        }
    }
    return [
        'id' => $item->id,
        'color' => $item->color,
        'exact' => anchor_validator::shorten($item->quoteexact, 220),
        'source' => $item->source,
        'url' => notifier::item_url($item)->out(false),
        'authorname' => $item->authorname,
        'authorinitials' => $item->authorinitials,
        'notehtml' => trim((string)$item->notebody) !== '' ? $item->notehtml : '',
        'isprompt' => $item->visibility === 'prompt',
        'isfeatured' => (bool)$item->featured,
        'taglabel' => $taglabels[$item->tag] ?? '',
        'reactions' => $reactions,
        'replycount' => $item->replycount,
        'canarrange' => $canarrange,
        'canreact' => $policy->can_reply(),
    ];
};

$columns = array_map(static fn($c) => [
    'id' => $c['id'],
    'name' => $c['name'],
    'count' => count($c['cards']),
    'cards' => array_map($cardctx, $c['cards']),
], $board['columns']);

$modinfo = get_fast_modinfo($course);
$activities = [];
$cmids = $DB->get_fieldset_sql("SELECT DISTINCT cmid FROM {local_annotator_items}
    WHERE courseid = ? AND cmid > 0 AND visibility IN ('shared', 'prompt')", [$courseid]);
foreach ($cmids as $id) {
    if (isset($modinfo->cms[$id]) && $modinfo->cms[$id]->uservisible) {
        $activities[] = [
            'id' => (int)$id,
            'name' => $modinfo->cms[$id]->get_formatted_name(['escape' => false]),
            'selected' => (int)$id === $cmid,
        ];
    }
}

$pending = [];
$pendingcount = 0;
if ($canmoderate) {
    $queue = moderation_manager::queue($courseid, (int)$USER->id);
    $userids = array_merge(array_column($queue['items'], 'userid'), array_column($queue['replies'], 'userid'));
    $users = $DB->get_records_list('user', 'id', array_unique($userids));
    foreach ($queue['items'] as $item) {
        $pending[] = [
            'itemid' => $item->id, 'replyid' => 0,
            'quote' => anchor_validator::shorten($item->quoteexact, 90),
            'text' => anchor_validator::shorten($item->notebody, 140),
            'author' => isset($users[$item->userid]) ? fullname($users[$item->userid]) : '',
            'source' => board_manager::source_label($modinfo, $item),
        ];
    }
    foreach ($queue['replies'] as $reply) {
        $pending[] = [
            'itemid' => $reply->itemid, 'replyid' => $reply->id,
            'quote' => anchor_validator::shorten($reply->quoteexact, 90),
            'text' => anchor_validator::shorten($reply->body, 140),
            'author' => isset($users[$reply->userid]) ? fullname($users[$reply->userid]) : '',
            'source' => get_string('reply', 'local_annotator'),
        ];
    }
    $pendingcount = count($pending);
}

$hotspots = [];
if ($policy->has('viewheatmap')) {
    $rank = 0;
    foreach (heatmap_analyzer::course_hotspots($courseid, (int)$USER->id) as $spot) {
        $sample = $DB->get_record('local_annotator_items', ['id' => $spot->sampleid]);
        if (!$sample) {
            continue;
        }
        $hotspots[] = [
            'rank' => ++$rank,
            'quote' => anchor_validator::shorten($sample->quoteexact, 90),
            'url' => notifier::item_url($sample)->out(false),
            'source' => board_manager::source_label($modinfo, $sample),
            'confused' => (int)$spot->confused,
            'users' => (int)$spot->users,
        ];
    }
}

$timeleft = '';
if ($policy->timeend && !$policy->expired) {
    $timeleft = get_string('timeremaining', 'local_annotator', format_time($policy->timeend - time()));
}
$exports = [];
if ($policy->can_export() && ($canedit || $canmoderate)) {
    foreach (['csv' => 'exportsummarycsv', 'json' => 'exportsummaryjson'] as $format => $string) {
        $exports[] = ['label' => get_string($string, 'local_annotator'), 'url' => (new moodle_url(
            '/local/annotator/export.php',
            ['id' => $courseid, 'format' => $format, 'cmid' => $cmid, 'sesskey' => sesskey()]
        ))->out(false)];
    }
}
$statuslabel = $policy->locked ? get_string('statuslocked', 'local_annotator')
    : ($policy->expired ? get_string('statusexpired', 'local_annotator') : get_string('statusactive', 'local_annotator'));

$PAGE->requires->js_call_amd('local_annotator/board', 'init', ['[data-region="lannot-board"]']);

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('workshop', 'local_annotator'));
echo html_writer::tag('p', get_string('workshopintro', 'local_annotator', count($board['inbox'])
    + array_sum(array_map(static fn($c) => count($c['cards']), $board['columns']))), ['class' => 'text-body-secondary']);
echo $OUTPUT->render_from_template('local_annotator/board', [
    'courseid' => $courseid,
    'contextid' => $context->id,
    'canarrange' => $canarrange,
    'canedit' => $canedit,
    'canmoderate' => $canmoderate,
    'locked' => $policy->locked,
    'statuslabel' => $statuslabel,
    'blindfirst' => $policy->blindfirst,
    'timeleft' => $timeleft,
    'filterurl' => (new moodle_url('/local/annotator/workshop.php'))->out(false),
    'activities' => $activities,
    'exports' => $exports,
    'inbox' => ['count' => count($board['inbox']), 'cards' => array_map($cardctx, $board['inbox'])],
    'columns' => $columns,
    'pending' => $pending,
    'pendingcount' => $pendingcount,
    'hotspots' => $hotspots,
    'hasside' => $canmoderate || $policy->has('viewheatmap'),
]);
echo $OUTPUT->footer();
