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

namespace local_annotator\local\collaboration;

use context_module;
use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\policy\effective_policy;
use local_annotator\local\policy\policy_resolver;
use stdClass;

/**
 * Guided reading tours: an ordered path through 3 to 15 highlights of one activity.
 *
 * A tour only references prompts and active shared notes. Private notes and teaching notes
 * are rejected when the tour is saved. Every stop is checked again for the reader, because
 * a note can become private later or belong to a group the reader is not in.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class tour_manager {
    /** @var int Minimum number of stops. */
    public const MIN_STEPS = 3;
    /** @var int Maximum number of stops. */
    public const MAX_STEPS = 15;

    /**
     * Items of an activity the current user may see and use as tour stops.
     *
     * @param context_module $context
     * @return stdClass[]
     */
    public static function candidates(context_module $context): array {
        global $DB, $USER;
        $policy = policy_resolver::resolve($context);
        $items = $DB->get_records_select(
            'local_annotator_items',
            "contextid = :contextid AND status = 0 AND visibility IN ('prompt', 'shared')",
            ['contextid' => $context->id],
            'pagekey ASC, startoffset ASC, id ASC'
        );
        return array_filter($items, static fn($i) => annotation_manager::can_view($policy, $context, $i, (int)$USER->id));
    }

    /**
     * Saves a tour with its steps.
     *
     * @param context_module $context
     * @param stdClass $data name, intro, introformat, active, id (optional), steps: array of [itemid, hint].
     * @return int Tour id.
     * @throws \moodle_exception
     */
    public static function save(context_module $context, stdClass $data): int {
        global $DB, $USER;
        $cmid = (int)$context->instanceid;
        $courseid = (int)$context->get_course_context()->instanceid;
        $steps = array_values(array_filter((array)$data->steps, static fn($s) => !empty($s['itemid'])));
        if (count($steps) < self::MIN_STEPS || count($steps) > self::MAX_STEPS) {
            throw new \moodle_exception(
                'errortoursteps',
                'local_annotator',
                '',
                (object)['min' => self::MIN_STEPS, 'max' => self::MAX_STEPS]
            );
        }
        $allowed = self::candidates($context);
        foreach ($steps as $step) {
            if (!isset($allowed[(int)$step['itemid']])) {
                throw new \moodle_exception('errornopermission', 'local_annotator');
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $now = time();
        $tour = (object)[
            'courseid' => $courseid,
            'cmid' => $cmid,
            'contextid' => $context->id,
            'name' => clean_param(\core_text::substr((string)$data->name, 0, 255), PARAM_TEXT),
            'intro' => (string)($data->intro ?? ''),
            'introformat' => (int)($data->introformat ?? FORMAT_HTML),
            'active' => empty($data->active) ? 0 : 1,
            'userid' => $USER->id,
            'timemodified' => $now,
        ];
        if (!empty($data->id)) {
            $existing = $DB->get_record('local_annotator_tours', ['id' => $data->id, 'cmid' => $cmid], '*', MUST_EXIST);
            $tour->id = $existing->id;
            $tour->timecreated = $existing->timecreated;
            $DB->update_record('local_annotator_tours', $tour);
            $DB->delete_records('local_annotator_toursteps', ['tourid' => $tour->id]);
        } else {
            $tour->timecreated = $now;
            $tour->id = $DB->insert_record('local_annotator_tours', $tour);
        }
        $order = 0;
        foreach ($steps as $step) {
            $DB->insert_record('local_annotator_toursteps', (object)[
                'tourid' => $tour->id,
                'itemid' => (int)$step['itemid'],
                'sortorder' => $order++,
                'hint' => \core_text::substr(anchor_validator::clean_text((string)($step['hint'] ?? '')), 0, 1000),
            ]);
        }
        $transaction->allow_commit();
        return (int)$tour->id;
    }

    /**
     * Active tours of an activity with their stops, for the reading view.
     *
     * Stops pointing to items the user cannot see, or that were hidden or deleted later, are skipped.
     *
     * @param effective_policy $policy Policy of the user in the activity.
     * @param \context $context
     * @param int $userid
     * @return array[]
     */
    public static function active_tours(effective_policy $policy, \context $context, int $userid): array {
        global $DB;
        $cmid = $policy->cmid;
        $tours = $DB->get_records('local_annotator_tours', ['cmid' => $cmid, 'active' => 1], 'id ASC');
        if (!$tours) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($tours), SQL_PARAMS_NAMED);
        $steps = $DB->get_recordset_sql(
            "SELECT s.id AS stepid, s.tourid, s.itemid, s.sortorder, s.hint, i.pagekey, i.pageurl, i.quoteexact,
                    i.userid, i.groupid, i.visibility, i.status
               FROM {local_annotator_toursteps} s
               JOIN {local_annotator_items} i ON i.id = s.itemid AND i.status = 0 AND i.visibility IN ('prompt', 'shared')
              WHERE s.tourid $insql
           ORDER BY s.tourid, s.sortorder",
            $params
        );
        $bytour = [];
        foreach ($steps as $s) {
            if (!annotation_manager::can_view($policy, $context, $s, $userid)) {
                continue;
            }
            $bytour[$s->tourid][] = [
                'itemid' => (int)$s->itemid,
                'pagekey' => $s->pagekey,
                'pageurl' => $s->pageurl,
                'hint' => $s->hint,
                'quote' => anchor_validator::shorten($s->quoteexact, 120),
            ];
        }
        $steps->close();
        $out = [];
        foreach ($tours as $tour) {
            if (empty($bytour[$tour->id])) {
                continue;
            }
            $out[] = [
                'id' => (int)$tour->id,
                'name' => format_string($tour->name, true, ['escape' => false]),
                'steps' => $bytour[$tour->id],
            ];
        }
        return $out;
    }

    /**
     * Deletes a tour.
     *
     * @param int $tourid
     * @param int $cmid Guard: the tour must belong to this activity.
     */
    public static function delete(int $tourid, int $cmid): void {
        global $DB;
        if ($DB->record_exists('local_annotator_tours', ['id' => $tourid, 'cmid' => $cmid])) {
            $DB->delete_records('local_annotator_toursteps', ['tourid' => $tourid]);
            $DB->delete_records('local_annotator_tours', ['id' => $tourid]);
        }
    }
}
