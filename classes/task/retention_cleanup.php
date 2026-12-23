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

namespace local_annotator\task;

use local_annotator\local\collaboration\annotation_manager;

/**
 * Applies the admin data retention policy.
 *
 * Separate retention periods exist for private notes and for the shared layer, because
 * institutions often keep seminar discussions for one term but let students keep their
 * study notes for the whole programme. 0 means "keep forever". Items are deleted in
 * batches with a time budget, so a first run on a large backlog spreads over several
 * nights instead of blocking the cron runner.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class retention_cleanup extends \core\task\scheduled_task {
    /** @var int Seconds the task may work per run. */
    private const TIME_BUDGET = 300;

    /**
     * Task name shown in the admin UI.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskretention', 'local_annotator');
    }

    /**
     * Runs the cleanup.
     */
    public function execute() {
        $config = get_config('local_annotator');
        $deadline = time() + self::TIME_BUDGET;
        $total = 0;

        $rules = [
            ["visibility = 'personal'", (int)($config->retentionpersonal ?? 0)],
            ["visibility IN ('shared', 'prompt')", (int)($config->retentionshared ?? 0)],
            ["visibility = 'teacher'", (int)($config->retentionteacher ?? 0)],
        ];
        foreach ($rules as [$where, $days]) {
            if ($days <= 0) {
                continue;
            }
            $total += $this->purge($where, time() - $days * DAYSECS, $deadline);
        }
        mtrace("local_annotator: removed {$total} annotations past their retention period.");
    }

    /**
     * Deletes matching items older than the cutoff until the deadline.
     *
     * @param string $where
     * @param int $cutoff
     * @param int $deadline
     * @return int Deleted items.
     */
    private function purge(string $where, int $cutoff, int $deadline): int {
        global $DB;
        $count = 0;
        while (time() < $deadline) {
            $ids = $DB->get_fieldset_sql(
                "SELECT id FROM {local_annotator_items} WHERE $where AND timemodified < ?",
                [$cutoff],
                0,
                1000
            );
            if (!$ids) {
                break;
            }
            annotation_manager::delete_items(array_map('intval', $ids));
            $count += count($ids);
        }
        return $count;
    }
}
