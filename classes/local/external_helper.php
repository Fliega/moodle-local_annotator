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

namespace local_annotator\local;

use context;
use core_external\external_api;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_annotator\local\policy\context_guard;
use local_annotator\local\policy\effective_policy;
use local_annotator\local\policy\policy_resolver;
use stdClass;

/**
 * Shared pieces of the external functions: context checks and return structures.
 *
 * Every external function starts with prepare(), which validates the context the way
 * Moodle requires (login, course access, activity visibility), applies the context guard
 * (hard exam exclusion) and resolves the policy. There is no shortcut around it.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class external_helper {

    /**
     * Validates a context id and returns the context with the user's policy.
     *
     * @param int $contextid
     * @return array{0: context, 1: effective_policy}
     * @throws \moodle_exception
     */
    public static function prepare(int $contextid): array {
        $context = context::instance_by_id($contextid);
        external_api::validate_context($context);
        context_guard::require_eligible_context($context);
        $policy = policy_resolver::resolve($context);
        if (!$policy->is_enabled()) {
            throw new \moodle_exception('errornotavailable', 'local_annotator');
        }
        return [$context, $policy];
    }

    /**
     * Same as prepare() but starting from an item id. Also checks item visibility.
     *
     * @param int $itemid
     * @return array{0: stdClass, 1: context, 2: effective_policy}
     * @throws \moodle_exception
     */
    public static function prepare_item(int $itemid): array {
        global $DB;
        $contextid = (int)$DB->get_field('local_annotator_items', 'contextid', ['id' => $itemid], MUST_EXIST);
        [$context, $policy] = self::prepare($contextid);
        [$item] = collaboration\annotation_manager::get_visible_item($itemid, $policy);
        return [$item, $context, $policy];
    }

    /**
     * Return structure of one annotation.
     *
     * @return external_single_structure
     */
    public static function item_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Item id'),
            'visibility' => new external_value(PARAM_ALPHA, 'personal, shared, prompt or teacher'),
            'status' => new external_value(PARAM_INT, '0 active, 1 pending, 2 hidden'),
            'color' => new external_value(PARAM_ALPHA, 'Highlight colour'),
            'tag' => new external_value(PARAM_ALPHA, 'Semantic tag'),
            'labels' => new external_value(PARAM_TEXT, 'Personal labels'),
            'featured' => new external_value(PARAM_BOOL, 'Featured insight'),
            'locked' => new external_value(PARAM_BOOL, 'Thread locked'),
            'blindfirst' => new external_value(PARAM_BOOL, 'Prompt uses blind first'),
            'exact' => new external_value(PARAM_RAW, 'Quoted text, plain'),
            'prefix' => new external_value(PARAM_RAW, 'Text before the quote, plain'),
            'suffix' => new external_value(PARAM_RAW, 'Text after the quote, plain'),
            'start' => new external_value(PARAM_INT, 'Start offset'),
            'end' => new external_value(PARAM_INT, 'End offset'),
            'blockkey' => new external_value(PARAM_RAW, 'Block element path'),
            'note' => new external_value(PARAM_RAW, 'Note as plain text, only for the author', VALUE_OPTIONAL),
            'notehtml' => new external_value(PARAM_RAW, 'Formatted note'),
            'authorname' => new external_value(PARAM_TEXT, 'Author or anonymous label'),
            'authorinitials' => new external_value(PARAM_TEXT, 'Initials for the avatar'),
            'isown' => new external_value(PARAM_BOOL, 'Created by the current user'),
            'canedit' => new external_value(PARAM_BOOL, 'Current user may edit'),
            'candelete' => new external_value(PARAM_BOOL, 'Current user may delete'),
            'replycount' => new external_value(PARAM_INT, 'Visible replies'),
            'reactions' => new external_multiple_structure(new external_single_structure([
                'type' => new external_value(PARAM_ALPHA, 'Reaction'),
                'count' => new external_value(PARAM_INT, 'Count'),
                'mine' => new external_value(PARAM_BOOL, 'Set by the current user'),
            ])),
            'timecreated' => new external_value(PARAM_INT, 'Created'),
            'timemodified' => new external_value(PARAM_INT, 'Modified'),
        ]);
    }

    /**
     * Converts a decorated item to the external structure.
     *
     * @param stdClass $item
     * @return array
     */
    public static function export_item(stdClass $item): array {
        $out = [
            'id' => (int)$item->id,
            'visibility' => $item->visibility,
            'status' => (int)$item->status,
            'color' => $item->color,
            'tag' => $item->tag,
            'labels' => $item->labels,
            'featured' => (bool)$item->featured,
            'locked' => (bool)$item->locked,
            'blindfirst' => (bool)$item->blindfirst,
            'exact' => $item->quoteexact,
            'prefix' => $item->quoteprefix,
            'suffix' => $item->quotesuffix,
            'start' => (int)$item->startoffset,
            'end' => (int)$item->endoffset,
            'blockkey' => $item->blockkey,
            'notehtml' => $item->notehtml,
            'authorname' => $item->authorname,
            'authorinitials' => $item->authorinitials,
            'isown' => (bool)$item->isown,
            'canedit' => (bool)$item->canedit,
            'candelete' => (bool)$item->candelete,
            'replycount' => (int)$item->replycount,
            'reactions' => $item->reactions,
            'timecreated' => (int)$item->timecreated,
            'timemodified' => (int)$item->timemodified,
        ];
        if ($item->isown) {
            $out['note'] = (string)$item->notebody;
        }
        return $out;
    }

    /**
     * Decorates and exports one raw record.
     *
     * @param effective_policy $policy
     * @param context $context
     * @param stdClass $record
     * @return array
     */
    public static function export_record(effective_policy $policy, context $context, stdClass $record): array {
        global $USER;
        $decorated = collaboration\annotation_manager::decorate($policy, $context, [$record->id => $record], (int)$USER->id);
        return self::export_item(reset($decorated));
    }

    /**
     * Return structure of the effective policy flags.
     *
     * @return external_single_structure
     */
    public static function policy_structure(): external_single_structure {
        $bool = static fn(string $d) => new external_value(PARAM_BOOL, $d);
        return new external_single_structure([
            'mode' => new external_value(PARAM_ALPHA, 'Effective mode'),
            'collaborative' => $bool('Shared layer active'),
            'readonly' => $bool('Shared layer read only'),
            'locked' => $bool('Locked by a teacher'),
            'expired' => $bool('Time window closed'),
            'notstarted' => $bool('Time window not open yet'),
            'timestart' => new external_value(PARAM_INT, 'Window start'),
            'timeend' => new external_value(PARAM_INT, 'Window end'),
            'blindfirst' => $bool('Blind first'),
            'premoderation' => $bool('Pre moderation'),
            'canhighlight' => $bool('May highlight'),
            'canshare' => $bool('May share'),
            'canreply' => $bool('May reply'),
            'canprompt' => $bool('May post prompts'),
            'canteachernotes' => $bool('May use teaching notes'),
            'canmoderate' => $bool('May moderate'),
            'canheatmap' => $bool('May view the heatmap'),
            'canexport' => $bool('May export'),
            'canmanage' => $bool('May manage policies'),
        ]);
    }
}
