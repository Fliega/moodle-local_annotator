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

/**
 * Word list filter for shared content.
 *
 * Matching notes are not rejected, which would only teach users to misspell words.
 * Instead they go to the moderation queue, where a teacher decides. Private notes are
 * never filtered: what a student writes for themselves is their business.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_filter {
    /**
     * Checks a text against the admin word list.
     *
     * Matching is case insensitive and on word boundaries, so "class" does not match
     * "ass". Unicode letters are handled through the /u modifier.
     *
     * @param string $text Plain or HTML text.
     * @return bool True when the text contains a listed word.
     */
    public static function is_flagged(string $text): bool {
        $list = (string)get_config('local_annotator', 'wordlist');
        if (trim($list) === '') {
            return false;
        }
        // Notes are plain text: without the original, everything after "p<" would be taken for a tag and not be checked.
        $plain = \core_text::strtolower($text . ' ' . html_to_text($text, 0, false));
        foreach (preg_split('/[\s,;]+/u', \core_text::strtolower($list), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (preg_match('/(?<!\pL)' . preg_quote($word, '/') . '(?!\pL)/u', $plain)) {
                return true;
            }
        }
        return false;
    }
}
