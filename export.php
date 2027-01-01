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
 * Export endpoint for study material, workshop summaries and heatmaps.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\collaboration\annotation_manager;
use local_annotator\local\collaboration\board_manager;
use local_annotator\local\collaboration\heatmap_analyzer;
use local_annotator\local\export\study_exporter;
use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\group_scope;
use local_annotator\local\policy\page_access;
use local_annotator\local\policy\policy_resolver;
use local_annotator\local\study_query;

$courseid = required_param('id', PARAM_INT);
$format = required_param('format', PARAM_ALPHA);
$cmid = optional_param('cmid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
require_sesskey();
$context = context_course::instance($course->id);
$policy = policy_resolver::resolve($context);
if (!$policy->can_export()) {
    throw new required_capability_exception($context, 'local/annotator:export', 'nopermissions', '');
}
$PAGE->set_url(new moodle_url('/local/annotator/export.php', ['id' => $courseid, 'format' => $format]));
$PAGE->set_context($context);

$exporter = new study_exporter($course);
\core\session\manager::write_close();

switch ($format) {
    case 'anki':
    case 'markdown':
    case 'pdf':
        $scope = optional_param('scope', 'mine', PARAM_ALPHA);
        if ($scope === 'teaching' && !$policy->can_teachernotes()) {
            $scope = 'mine';
        }
        $filters = [
            'cmid' => $cmid,
            'color' => optional_param('color', '', PARAM_ALPHA),
            'tag' => optional_param('tag', '', PARAM_ALPHA),
            'q' => optional_param('q', '', PARAM_RAW_TRIMMED),
        ];
        $query = new study_query($courseid, (int)$USER->id, $scope, $filters);
        $modinfo = get_fast_modinfo($course);
        $items = array_filter($query->items(), static fn($i) => !$i->cmid
            || (isset($modinfo->cms[$i->cmid]) && $modinfo->cms[$i->cmid]->uservisible));
        $exporter->{$format}(array_values($items));
        break;

    case 'csv':
    case 'json':
        if (!$policy->has('createprompts') && !$policy->has('moderate')) {
            throw new moodle_exception('errornopermission', 'local_annotator');
        }
        $board = board_manager::load($policy, $context, (int)$USER->id, $cmid);
        $items = $board['inbox'];
        foreach ($board['columns'] as $column) {
            foreach ($column['cards'] as $card) {
                $card->columnname = $column['rawname'];
                $items[] = $card;
            }
        }
        $groups = groups_get_all_groups($courseid);
        foreach ($items as $item) {
            $item->groupname = isset($groups[$item->groupid])
                ? format_string($groups[$item->groupid]->name, true, ['context' => $context, 'escape' => false]) : '';
        }
        $exporter->workshop($items, $format);
        break;

    case 'heatmapcsv':
        $itemcontext = context::instance_by_id(required_param('contextid', PARAM_INT));
        if ($itemcontext->get_course_context()->id !== $context->id) {
            throw new moodle_exception('errornopermission', 'local_annotator');
        }
        context_guard::require_eligible_context($itemcontext);
        if ($itemcontext instanceof context_module) {
            require_login($course, false, get_fast_modinfo($course)->get_cm($itemcontext->instanceid));
        }
        $pagekey = required_param('pagekey', PARAM_TEXT);
        $itempolicy = policy_resolver::resolve($itemcontext);
        if (!$itempolicy->can_view_heatmap() || !page_access::can_read($itemcontext, $pagekey, (int)$USER->id)) {
            throw new moodle_exception('errornopermission', 'local_annotator');
        }
        $data = heatmap_analyzer::for_page(
            $itemcontext,
            $pagekey,
            group_scope::own_groups($itempolicy, $itemcontext, (int)$USER->id)
        );
        $ids = array_column($data['blocks'], 'sampleid');
        $samples = $ids ? $DB->get_records_list('local_annotator_items', 'id', $ids, '', 'id, quoteexact') : [];
        $exporter->heatmap($data['blocks'], array_map(static fn($s) => anchor_validator::shorten($s->quoteexact, 200), $samples));
        break;

    default:
        throw new moodle_exception('errorformat', 'local_annotator');
}
