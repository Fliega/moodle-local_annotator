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

namespace local_annotator\local\policy;

use cache;
use context;
use context_course;
use context_module;
use stdClass;

/**
 * Evaluates the four tier governance cascade.
 *
 * Order of evaluation, each tier can only narrow what the tier above allows:
 *
 *   1. Site    admin setting "sitemode": disabled, personal or course controlled.
 *   2. Course  local_annotator_policy row with cmid = 0, or the site default.
 *   3. Module  local_annotator_policy row of the module, "inherit" takes the course row.
 *   4. User    capabilities in the module (or course) context.
 *
 * Modes are ordered disabled < personal < collaborative. An activity can switch the
 * layer off or limit it to personal notes in a collaborative course, but it cannot
 * open brainstorming in a course where the teacher allowed personal notes only. This
 * keeps the course master switch meaningful, which is what teachers expect from a
 * "master" switch.
 *
 * Results are memoised per request and the underlying rows live in a MUC cache, so the
 * resolver costs zero database queries on a warm cache.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy_resolver {
    /** @var string Layer switched off. */
    public const MODE_DISABLED = 'disabled';
    /** @var string Private notes only. */
    public const MODE_PERSONAL = 'personal';
    /** @var string Private notes plus the shared brainstorming layer. */
    public const MODE_COLLAB = 'collaborative';
    /** @var string Activity follows the course. */
    public const MODE_INHERIT = 'inherit';

    /** @var string Site mode: course controlled. */
    public const SITE_COURSE = 'course';

    /** @var string[] Capability short names. */
    public const CAPS = ['highlight', 'share', 'reply', 'createprompts', 'teachernotes', 'viewheatmap', 'moderate',
        'manage', 'export'];

    /** @var array<string, effective_policy> Request level memo. */
    private static array $memo = [];

    /**
     * Resolves the effective policy for a user.
     *
     * @param context $context Course or module context.
     * @param int|null $userid Defaults to the current user.
     * @return effective_policy
     */
    public static function resolve(context $context, ?int $userid = null): effective_policy {
        global $USER;
        $userid = $userid ?? (int)$USER->id;
        $memokey = $context->id . ':' . $userid;
        if (isset(self::$memo[$memokey])) {
            return self::$memo[$memokey];
        }

        $coursecontext = $context->get_course_context(false);
        $courseid = $coursecontext ? (int)$coursecontext->instanceid : 0;
        $cmid = ($context instanceof context_module) ? (int)$context->instanceid : 0;

        $settings = self::effective_settings($context);
        $mode = $settings->mode;

        // Guests and the not logged in never get a layer, whatever the roles say.
        if ($userid <= 0 || isguestuser($userid) || $courseid === 0 || $courseid === SITEID) {
            $mode = self::MODE_DISABLED;
        }

        $caps = [];
        foreach (self::CAPS as $cap) {
            $caps[$cap] = $mode !== self::MODE_DISABLED && has_capability('local/annotator:' . $cap, $context, $userid);
        }

        $now = time();
        $policy = new effective_policy(
            mode: $mode,
            contextid: (int)$context->id,
            courseid: $courseid,
            cmid: $cmid,
            blindfirst: (bool)$settings->blindfirst,
            premoderation: (bool)$settings->premoderation,
            crossgroup: (bool)$settings->crossgroup,
            boardopen: (bool)$settings->boardopen,
            locked: (bool)$settings->locked,
            notstarted: $settings->timestart > 0 && $now < $settings->timestart,
            expired: $settings->timeend > 0 && $now > $settings->timeend,
            timestart: (int)$settings->timestart,
            timeend: (int)$settings->timeend,
            caps: $caps,
        );
        return self::$memo[$memokey] = $policy;
    }

    /**
     * Resolves the user independent part of the cascade (tiers 1 to 3).
     *
     * @param context $context
     * @return stdClass With mode, blindfirst, premoderation, crossgroup, boardopen, locked, timestart, timeend.
     */
    public static function effective_settings(context $context): stdClass {
        $sitemode = (string)(get_config('local_annotator', 'sitemode') ?: self::MODE_DISABLED);
        $coursecontext = $context->get_course_context(false);

        $result = self::site_defaults();
        if ($sitemode === self::MODE_DISABLED || !$coursecontext) {
            $result->mode = self::MODE_DISABLED;
            return $result;
        }
        $ceiling = ($sitemode === self::MODE_PERSONAL) ? self::MODE_PERSONAL : self::MODE_COLLAB;

        // Tier 2: course.
        $course = self::get_record($coursecontext->id);
        if ($course) {
            self::apply($result, $course);
        }
        $result->mode = self::min_mode($result->mode, $ceiling);

        // Tier 3: activity.
        if ($context instanceof context_module) {
            $activity = self::get_record($context->id);
            if ($activity && $activity->mode !== self::MODE_INHERIT) {
                $coursemode = $result->mode;
                self::apply($result, $activity, true);
                $result->mode = self::min_mode($activity->mode, $coursemode);
            } else if ($activity) {
                // An activity that follows the course can still be locked on its own.
                $result->locked = (int)($result->locked || $activity->locked);
            }
        }
        return $result;
    }

    /**
     * Site level defaults used when a course has no policy row yet.
     *
     * @return stdClass
     */
    public static function site_defaults(): stdClass {
        $config = get_config('local_annotator');
        return (object)[
            'mode' => (string)($config->coursedefault ?? self::MODE_DISABLED),
            'blindfirst' => (int)($config->defaultblindfirst ?? 0),
            'premoderation' => (int)($config->defaultpremoderation ?? 0),
            'crossgroup' => 0,
            'boardopen' => 0,
            'locked' => 0,
            'timestart' => 0,
            'timeend' => 0,
        ];
    }

    /**
     * Copies a stored row over the running result.
     *
     * Activity rows keep the course time window when they have none of their own, so a
     * course wide seminar window also closes activities that only change the mode.
     *
     * @param stdClass $result
     * @param stdClass $row
     * @param bool $isactivity
     */
    private static function apply(stdClass $result, stdClass $row, bool $isactivity = false): void {
        $result->mode = (string)$row->mode;
        $result->blindfirst = (int)$row->blindfirst;
        $result->premoderation = (int)$row->premoderation;
        $result->locked = (int)($result->locked || $row->locked);
        if (!$isactivity) {
            $result->crossgroup = (int)$row->crossgroup;
            $result->boardopen = (int)$row->boardopen;
        }
        if (!$isactivity || $row->timestart || $row->timeend) {
            $result->timestart = (int)$row->timestart;
            $result->timeend = (int)$row->timeend;
        }
    }

    /**
     * Returns the more restrictive of two modes.
     *
     * @param string $a
     * @param string $b
     * @return string
     */
    public static function min_mode(string $a, string $b): string {
        $rank = [self::MODE_DISABLED => 0, self::MODE_PERSONAL => 1, self::MODE_COLLAB => 2];
        $ra = $rank[$a] ?? 0;
        $rb = $rank[$b] ?? 0;
        return array_search(min($ra, $rb), $rank, true);
    }

    /**
     * Reads a policy row through the application cache.
     *
     * Missing rows are cached as 0 so the common "no override" case is a cache hit too.
     *
     * @param int $contextid
     * @return stdClass|null
     */
    public static function get_record(int $contextid): ?stdClass {
        global $DB;
        $cache = cache::make('local_annotator', 'policy');
        $row = $cache->get($contextid);
        if ($row === false) {
            $row = $DB->get_record('local_annotator_policy', ['contextid' => $contextid]) ?: 0;
            $cache->set($contextid, $row);
        }
        return $row ?: null;
    }

    /**
     * Inserts or updates a policy row and clears caches.
     *
     * @param context $context Course or module context.
     * @param stdClass $data Fields of local_annotator_policy.
     * @return stdClass The stored row.
     */
    public static function save(context $context, stdClass $data): stdClass {
        global $DB, $USER;
        $coursecontext = $context->get_course_context();
        $existing = $DB->get_record('local_annotator_policy', ['contextid' => $context->id]);
        $now = time();

        $allowed = [self::MODE_INHERIT, self::MODE_DISABLED, self::MODE_PERSONAL, self::MODE_COLLAB];
        $row = (object)[
            'contextid' => $context->id,
            'courseid' => $coursecontext->instanceid,
            'cmid' => ($context instanceof context_module) ? $context->instanceid : 0,
            'mode' => in_array($data->mode ?? '', $allowed, true) ? $data->mode : self::MODE_INHERIT,
            'blindfirst' => empty($data->blindfirst) ? 0 : 1,
            'premoderation' => empty($data->premoderation) ? 0 : 1,
            'crossgroup' => empty($data->crossgroup) ? 0 : 1,
            'boardopen' => empty($data->boardopen) ? 0 : 1,
            'locked' => empty($data->locked) ? 0 : 1,
            'timestart' => (int)($data->timestart ?? 0),
            'timeend' => (int)($data->timeend ?? 0),
            'usermodified' => $USER->id,
            'timemodified' => $now,
        ];
        // A course can never inherit, there is nothing above it but the site default.
        if ($context instanceof context_course && $row->mode === self::MODE_INHERIT) {
            $row->mode = self::site_defaults()->mode;
        }
        if ($existing) {
            $row->id = $existing->id;
            $row->timecreated = $existing->timecreated;
            $DB->update_record('local_annotator_policy', $row);
        } else {
            $row->timecreated = $now;
            $row->id = $DB->insert_record('local_annotator_policy', $row);
        }
        self::purge($context->id);

        \local_annotator\event\policy_updated::create([
            'context' => $context,
            'objectid' => $row->id,
            'other' => ['mode' => $row->mode],
        ])->trigger();
        return $row;
    }

    /**
     * Sets only the locked flag, creating a row when needed.
     *
     * A new course row starts from the site defaults, so locking a course never switches
     * off approval or think first. A new activity row inherits from the course.
     *
     * @param context $context
     * @param bool $locked
     */
    public static function set_locked(context $context, bool $locked): void {
        $row = self::get_record($context->id);
        if (!$row && !$locked) {
            return;
        }
        if ($row) {
            $data = clone $row;
        } else {
            $data = $context instanceof context_course ? self::site_defaults() : (object)['mode' => self::MODE_INHERIT];
        }
        $data->locked = $locked ? 1 : 0;
        self::save($context, $data);
    }

    /**
     * Clears caches after a policy change.
     *
     * Module rows depend on the course row, so a course change resets the request memo
     * completely. The MUC entries are per context and only the changed one is stale.
     *
     * @param int $contextid
     */
    public static function purge(int $contextid): void {
        cache::make('local_annotator', 'policy')->delete($contextid);
        self::reset_memo();
    }

    /**
     * Resets the request memo and the memos that depend on the policy.
     */
    public static function reset_memo(): void {
        self::$memo = [];
        group_scope::reset_memo();
        page_access::reset_memo();
        \local_annotator\local\collaboration\annotation_manager::reset_memo();
    }
}
