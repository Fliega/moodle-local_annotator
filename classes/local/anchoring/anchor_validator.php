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

namespace local_annotator\local\anchoring;

/**
 * Validates and normalises the text anchor sent by the browser.
 *
 * The anchor follows the W3C Web Annotation selectors: a TextQuoteSelector (exact text
 * with a short prefix and suffix) and a TextPositionSelector (character offsets inside
 * the reading container). On top of that we keep a "block key", the element path to the
 * nearest block element, which the heatmap uses to shade paragraphs.
 *
 * Nothing from the anchor is ever rendered as HTML. Quotes are stored as plain text and
 * escaped on output, so validation here is about integrity and size, not markup. Control
 * characters are removed because they break CSV exports and some database collations.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class anchor_validator {
    /** @var int Maximum context length stored on each side of the quote. */
    public const CONTEXT_LENGTH = 64;

    /** @var int Hard upper limit for the quote, independent of the admin setting. */
    public const ABSOLUTE_MAX_QUOTE = 10000;

    /**
     * Validates an anchor.
     *
     * @param array $anchor Keys: exact, prefix, suffix, start, end, blockkey.
     * @return array Normalised anchor with the same keys.
     * @throws \invalid_parameter_exception When the anchor is unusable.
     * @throws \moodle_exception When the quote is too long.
     */
    public static function validate(array $anchor): array {
        $max = min(self::ABSOLUTE_MAX_QUOTE, max(20, (int)(get_config('local_annotator', 'maxquote') ?: 2000)));

        $exact = self::clean_text((string)($anchor['exact'] ?? ''));
        if (trim($exact) === '') {
            throw new \invalid_parameter_exception('Empty quote');
        }
        if (\core_text::strlen($exact) > $max) {
            throw new \moodle_exception('errorquotetoolong', 'local_annotator', '', $max);
        }

        $start = (int)($anchor['start'] ?? 0);
        $end = (int)($anchor['end'] ?? 0);
        if ($start < 0 || $end < $start) {
            throw new \invalid_parameter_exception('Invalid offsets');
        }

        $blockkey = (string)($anchor['blockkey'] ?? '');
        if (!preg_match('/^[0-9]{1,4}(\.[0-9]{1,4}){0,40}$/', $blockkey)) {
            $blockkey = '';
        }

        return [
            'exact' => $exact,
            'prefix' => self::trim_context(self::clean_text((string)($anchor['prefix'] ?? ''), false), true),
            'suffix' => self::trim_context(self::clean_text((string)($anchor['suffix'] ?? ''), false), false),
            'start' => $start,
            'end' => $end,
            'blockkey' => $blockkey,
        ];
    }

    /**
     * Removes control characters except tab and line breaks, and invalid UTF-8.
     *
     * The context of a quote is not trimmed: the browser compares it with the characters next
     * to the quote, and those usually start or end with a space.
     *
     * @param string $text
     * @param bool $trim Remove white space around the text.
     * @return string
     */
    public static function clean_text(string $text, bool $trim = true): string {
        $text = clean_param($text, $trim ? PARAM_RAW_TRIMMED : PARAM_RAW);
        $text = \core_text::convert($text, 'utf-8', 'utf-8');
        return (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    }

    /**
     * Shortens plain text at a word. The function shorten_text() of Moodle reads HTML and drops a "<".
     *
     * @param string $text
     * @param int $length Maximum number of characters.
     * @return string
     */
    public static function shorten(string $text, int $length): string {
        if (\core_text::strlen($text) <= $length) {
            return $text;
        }
        $short = \core_text::substr($text, 0, $length - 3);
        return (preg_replace('/\s+\S*$/u', '', $short) ?: $short) . '...';
    }

    /**
     * Shortens prefix or suffix to the stored length, keeping the side next to the quote.
     *
     * @param string $text
     * @param bool $isprefix
     * @return string
     */
    private static function trim_context(string $text, bool $isprefix): string {
        $len = \core_text::strlen($text);
        if ($len <= self::CONTEXT_LENGTH) {
            return $text;
        }
        return $isprefix
            ? \core_text::substr($text, $len - self::CONTEXT_LENGTH)
            : \core_text::substr($text, 0, self::CONTEXT_LENGTH);
    }
}
