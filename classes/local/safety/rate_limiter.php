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

namespace local_annotator\local\safety;

use cache;

/**
 * Per user sliding window rate limiter for write endpoints.
 *
 * Counts are kept in the application cache with one bucket per user and minute. The
 * check reads the current and the previous bucket and weights the previous one by the
 * share of the minute that is still inside the window. This is the usual sliding window
 * approximation: cheap (two cache reads, one write) and good enough to stop scripted
 * flooding during a live seminar, without punishing fast typists.
 *
 * Private highlights are counted on their own with a higher limit: they bother nobody, but
 * a script must not be able to fill the table either.
 *
 * Staff with local/annotator:moderate are not limited, so a teacher seeding a board
 * with twenty prompts before class is never blocked.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class rate_limiter {
    /** @var int How many private highlights are allowed for each shared post of the limit. */
    public const PRIVATE_FACTOR = 10;

    /**
     * Records one write and throws when the user is over the limit.
     *
     * @param int $userid
     * @param \context $context Used for the moderator exemption.
     * @param bool $private True for a private highlight, which has a limit of its own.
     * @throws \moodle_exception errorratelimit
     */
    public static function hit(int $userid, \context $context, bool $private = false): void {
        $limit = (int)get_config('local_annotator', 'ratelimit');
        if ($limit <= 0 || has_capability('local/annotator:moderate', $context, $userid)) {
            return;
        }
        $prefix = $userid . '_';
        if ($private) {
            $limit *= self::PRIVATE_FACTOR;
            $prefix = 'p' . $prefix;
        }
        $cache = cache::make('local_annotator', 'ratelimit');
        $now = time();
        $minute = intdiv($now, 60);
        $current = (int)$cache->get($prefix . $minute);
        $previous = (int)$cache->get($prefix . ($minute - 1));
        $weight = (60 - ($now % 60)) / 60;
        if ($current + $previous * $weight >= $limit) {
            throw new \moodle_exception('errorratelimit', 'local_annotator');
        }
        $cache->set($prefix . $minute, $current + 1);
    }
}
