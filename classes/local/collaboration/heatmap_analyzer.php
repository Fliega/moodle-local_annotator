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

use cache;
use context;

/**
 * Builds the anonymous engagement and confusion aggregates for the heatmap lens.
 *
 * Aggregates are grouped by block key, the element path of the paragraph (or list item,
 * heading, table cell) that contains the highlight. The browser maps the keys back to
 * elements and shades them.
 *
 * Privacy: the heatmap shows counts, never names or note text. Blocks with fewer distinct
 * users than the admin threshold are left out, so a teacher cannot work out who a single
 * highlight belongs to. Personal highlights are only counted when the admin allows it.
 *
 * Performance: one grouped query per page and group, cached for two minutes. The
 * (contextid, blockkey) index keeps the query fast on large tables.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class heatmap_analyzer {

    /**
     * Returns the aggregates for one page.
     *
     * @param context $context
     * @param string $pagekey
     * @param int $groupid 0 for all groups.
     * @return array{blocks: array, totals: array}
     */
    public static function for_page(context $context, string $pagekey, int $groupid = 0): array {
        global $DB;
        $cache = cache::make('local_annotator', 'heatmap');
        $key = $context->id . '_' . sha1($pagekey) . '_' . $groupid;
        $cached = $cache->get($key);
        if ($cached !== false) {
            return $cached;
        }

        $threshold = max(1, (int)(get_config('local_annotator', 'heatmapthreshold') ?: 3));
        $includepersonal = (bool)get_config('local_annotator', 'heatmappersonal');

        $params = ['contextid' => $context->id, 'pagekey' => $pagekey];
        $vis = $includepersonal ? "i.visibility IN ('personal', 'shared')" : "i.visibility = 'shared'";
        $groupsql = '';
        if ($groupid > 0) {
            $members = groups_get_members($groupid, 'u.id');
            if (!$members) {
                return ['blocks' => [], 'totals' => self::empty_totals()];
            }
            [$insql, $gparams] = $DB->get_in_or_equal(array_keys($members), SQL_PARAMS_NAMED, 'mem');
            $groupsql = " AND i.userid $insql";
            $params += $gparams;
        }

        $sql = "SELECT i.blockkey,
                       COUNT(1) AS highlights,
                       COUNT(DISTINCT i.userid) AS users,
                       SUM(CASE WHEN i.tag IN ('confused', 'question') OR i.color = 'pink' THEN 1 ELSE 0 END) AS confused,
                       SUM(CASE WHEN i.visibility = 'shared' AND i.tag = 'question'
                                 AND NOT EXISTS (SELECT 1 FROM {local_annotator_replies} r WHERE r.itemid = i.id)
                                THEN 1 ELSE 0 END) AS unanswered,
                       MIN(i.id) AS sampleid
                  FROM {local_annotator_items} i
                 WHERE i.contextid = :contextid AND i.pagekey = :pagekey AND i.status = 0
                   AND i.blockkey <> '' AND $vis $groupsql
              GROUP BY i.blockkey";
        $rows = $DB->get_records_sql($sql, $params);

        $blocks = [];
        $max = 0;
        foreach ($rows as $row) {
            if ((int)$row->users < $threshold) {
                continue;
            }
            $max = max($max, (int)$row->highlights);
            $blocks[] = [
                'blockkey' => $row->blockkey,
                'highlights' => (int)$row->highlights,
                'users' => (int)$row->users,
                'confused' => (int)$row->confused,
                'unanswered' => (int)$row->unanswered,
                'sampleid' => (int)$row->sampleid,
            ];
        }
        foreach ($blocks as &$block) {
            $block['intensity'] = $max ? round($block['highlights'] / $max, 3) : 0;
            $block['confusionratio'] = $block['highlights'] ? round($block['confused'] / $block['highlights'], 3) : 0;
        }
        unset($block);
        usort($blocks, static fn($a, $b) => $b['confused'] <=> $a['confused'] ?: $b['highlights'] <=> $a['highlights']);

        $totals = $DB->get_record_sql(
            "SELECT COUNT(DISTINCT i.userid) AS annotators,
                    SUM(CASE WHEN i.tag IN ('confused', 'question') OR i.color = 'pink' THEN 1 ELSE 0 END) AS confused,
                    SUM(CASE WHEN i.visibility = 'shared' AND i.tag = 'question'
                              AND NOT EXISTS (SELECT 1 FROM {local_annotator_replies} r WHERE r.itemid = i.id)
                             THEN 1 ELSE 0 END) AS unanswered
               FROM {local_annotator_items} i
              WHERE i.contextid = :contextid AND i.pagekey = :pagekey AND i.status = 0 AND $vis $groupsql",
            $params
        );
        $result = [
            'blocks' => $blocks,
            'totals' => [
                'annotators' => (int)($totals->annotators ?? 0),
                'confused' => (int)($totals->confused ?? 0),
                'unanswered' => (int)($totals->unanswered ?? 0),
                'threshold' => $threshold,
            ],
        ];
        $cache->set($key, $result);
        return $result;
    }

    /**
     * Course wide hotspots for the workshop dashboard, across all pages and activities.
     *
     * @param int $courseid
     * @param int $limit
     * @return array[] Rows with contextid, pagekey, blockkey, confused, users, sampleid.
     */
    public static function course_hotspots(int $courseid, int $limit = 8): array {
        global $DB;
        $threshold = max(1, (int)(get_config('local_annotator', 'heatmapthreshold') ?: 3));
        $vis = get_config('local_annotator', 'heatmappersonal')
            ? "visibility IN ('personal', 'shared')" : "visibility = 'shared'";
        $sql = "SELECT MIN(id) AS sampleid, contextid, cmid, pagekey, blockkey,
                       COUNT(DISTINCT userid) AS users,
                       SUM(CASE WHEN tag IN ('confused', 'question') OR color = 'pink' THEN 1 ELSE 0 END) AS confused
                  FROM {local_annotator_items}
                 WHERE courseid = :courseid AND status = 0 AND blockkey <> '' AND $vis
              GROUP BY contextid, cmid, pagekey, blockkey
                HAVING COUNT(DISTINCT userid) >= :threshold
                   AND SUM(CASE WHEN tag IN ('confused', 'question') OR color = 'pink' THEN 1 ELSE 0 END) > 0
              ORDER BY confused DESC, users DESC";
        return array_values($DB->get_records_sql($sql, ['courseid' => $courseid, 'threshold' => $threshold], 0, $limit));
    }

    /**
     * Drops cached aggregates of a page after a change. Group variants expire by TTL.
     *
     * @param int $contextid
     * @param string $pagekey
     */
    public static function purge(int $contextid, string $pagekey): void {
        cache::make('local_annotator', 'heatmap')->delete($contextid . '_' . sha1($pagekey) . '_0');
    }

    /**
     * Totals for an empty heatmap.
     *
     * @return array
     */
    private static function empty_totals(): array {
        return ['annotators' => 0, 'confused' => 0, 'unanswered' => 0, 'threshold' => 0];
    }
}
