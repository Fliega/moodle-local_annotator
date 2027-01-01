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

use stdClass;

/**
 * Filtered queries over a user's own annotations, shared by the study hub and the exporters.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_query {
    /**
     * Constructor.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $scope 'mine' (own personal and shared notes) or 'teaching' (staff layer).
     * @param array $filters Keys: cmid, color, tag, q.
     */
    public function __construct(
        /** @var int Course. */
        private readonly int $courseid,
        /** @var int Reader. */
        private readonly int $userid,
        /** @var string Own notes or the staff layer. */
        private readonly string $scope = 'mine',
        /** @var array Active filters. */
        private readonly array $filters = [],
    ) {
    }

    /**
     * Builds the WHERE clause.
     *
     * @return array{0: string, 1: array}
     */
    private function where(): array {
        global $DB;
        $params = ['courseid' => $this->courseid];
        if ($this->scope === 'teaching') {
            $where = ["courseid = :courseid", "visibility = 'teacher'"];
        } else {
            $where = ["courseid = :courseid", "userid = :userid", "visibility IN ('personal', 'shared')"];
            $params['userid'] = $this->userid;
        }
        if (!empty($this->filters['cmid'])) {
            $where[] = 'cmid = :cmid';
            $params['cmid'] = (int)$this->filters['cmid'];
        }
        if (!empty($this->filters['color'])) {
            $where[] = 'color = :color';
            $params['color'] = (string)$this->filters['color'];
        }
        if (!empty($this->filters['tag'])) {
            $where[] = 'tag = :tag';
            $params['tag'] = (string)$this->filters['tag'];
        }
        if ((string)($this->filters['q'] ?? '') !== '') {
            $q = '%' . $DB->sql_like_escape((string)$this->filters['q']) . '%';
            $where[] = '(' . $DB->sql_like('quoteexact', ':q1', false) . ' OR ' . $DB->sql_like('notebody', ':q2', false)
                . ' OR ' . $DB->sql_like('labels', ':q3', false) . ')';
            $params += ['q1' => $q, 'q2' => $q, 'q3' => $q];
        }
        // Notes of activities that are hidden from the person now are not listed, so they must not be counted either.
        $hidden = array_keys(array_filter(
            get_fast_modinfo($this->courseid, $this->userid)->get_cms(),
            static fn($cm) => !$cm->uservisible
        ));
        if ($hidden) {
            [$notin, $hiddenparams] = $DB->get_in_or_equal($hidden, SQL_PARAMS_NAMED, 'hidden', false);
            $where[] = "cmid $notin";
            $params += $hiddenparams;
        }
        return [implode(' AND ', $where), $params];
    }

    /**
     * Number of matching items.
     *
     * @return int
     */
    public function count(): int {
        global $DB;
        [$where, $params] = $this->where();
        return $DB->count_records_select('local_annotator_items', $where, $params);
    }

    /**
     * Matching items in reading order: by activity, then sub page, then position.
     *
     * @param int $from
     * @param int $limit 0 for all.
     * @return stdClass[]
     */
    public function items(int $from = 0, int $limit = 0): array {
        global $DB;
        [$where, $params] = $this->where();
        return $DB->get_records_select(
            'local_annotator_items',
            $where,
            $params,
            'cmid ASC, pagekey ASC, startoffset ASC, id ASC',
            '*',
            $from,
            $limit
        );
    }

    /**
     * Counts per colour for the filter chips (ignores the colour filter itself).
     *
     * @return array<string, int>
     */
    public function color_counts(): array {
        global $DB;
        $clone = new self($this->courseid, $this->userid, $this->scope, array_diff_key($this->filters, ['color' => 1]));
        [$where, $params] = $clone->where();
        return $DB->get_records_sql_menu(
            "SELECT color, COUNT(1) FROM {local_annotator_items} WHERE $where GROUP BY color",
            $params
        );
    }

    /**
     * Activities that have own annotations, for the filter.
     *
     * @return int[]
     */
    public function cmids(): array {
        global $DB;
        $clone = new self($this->courseid, $this->userid, $this->scope, []);
        [$where, $params] = $clone->where();
        return array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT cmid FROM {local_annotator_items} WHERE $where",
            $params
        ));
    }
}
