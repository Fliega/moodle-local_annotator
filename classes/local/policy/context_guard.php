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

use context;
use context_course;
use context_module;
use moodle_page;

/**
 * Decides whether a page or context may ever carry the annotation layer.
 *
 * The guard works with an allow list, never a block list: only page types that we
 * know render reading content are eligible. Quiz pages, the question bank, grading
 * screens, administration and user pages are not in the list and can never be added,
 * whatever the admin configures. On top of that, mod_quiz and mod_qbank are rejected
 * by name in every code path (page hook and every external function), so a future
 * core page type that happens to look like an allowed one still cannot slip through.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class context_guard {
    /** @var string[] Modules that are rejected unconditionally. */
    public const HARD_BLOCKED_MODULES = ['quiz', 'qbank', 'adaptivequiz', 'offlinequiz', 'studentquiz'];

    /**
     * Page types that render reading content, mapped to the module name the admin enables.
     *
     * 'course' stands for the course page itself (section summaries and labels).
     *
     * @var array<string, string>
     */
    public const PAGETYPES = [
        'mod-page-view' => 'page',
        'mod-book-view' => 'book',
        'mod-lesson-view' => 'lesson',
        'mod-forum-discuss' => 'forum',
        'mod-glossary-view' => 'glossary',
        'mod-wiki-view' => 'wiki',
        'mod-assign-view' => 'assign',
        'mod-folder-view' => 'folder',
        'mod-data-view' => 'data',
        'mod-feedback-view' => 'feedback',
        'mod-choice-view' => 'choice',
        'mod-url-view' => 'url',
    ];

    /** @var string[] Modules enabled on a fresh install. */
    public const DEFAULT_MODULES = ['page', 'book', 'lesson', 'forum', 'glossary', 'wiki', 'course'];

    /** @var string Default reading container, overridable per module in the admin settings. */
    public const DEFAULT_ROOT = '#region-main [role="main"]';

    /**
     * Returns the modules an admin may enable, in display order.
     *
     * @return string[]
     */
    public static function supported_modules(): array {
        $mods = array_values(array_unique(array_values(self::PAGETYPES)));
        $mods[] = 'course';
        return $mods;
    }

    /**
     * Returns the modules enabled by the admin, minus anything hard blocked.
     *
     * @return string[]
     */
    public static function enabled_modules(): array {
        $raw = get_config('local_annotator', 'modules');
        $mods = ($raw === false) ? self::DEFAULT_MODULES : array_filter(explode(',', (string)$raw));
        return array_values(array_diff($mods, self::HARD_BLOCKED_MODULES));
    }

    /**
     * Checks whether a module name is eligible.
     *
     * @param string $modname Module name without the mod_ prefix, or 'course'.
     * @return bool
     */
    public static function module_allowed(string $modname): bool {
        if (in_array($modname, self::HARD_BLOCKED_MODULES, true)) {
            return false;
        }
        return in_array($modname, self::enabled_modules(), true);
    }

    /**
     * Resolves the eligible module name of the current page, or null if the page is off limits.
     *
     * @param moodle_page $page
     * @return string|null
     */
    public static function page_module(moodle_page $page): ?string {
        $pagetype = (string)$page->pagetype;
        if ($pagetype === '' || self::is_forbidden_pagetype($pagetype)) {
            return null;
        }
        if (str_starts_with($pagetype, 'course-view-')) {
            $modname = 'course';
        } else if (isset(self::PAGETYPES[$pagetype])) {
            $modname = self::PAGETYPES[$pagetype];
            // The page type must match the module the page actually belongs to.
            // The page object has no __isset(), so empty($page->cm) would always be true.
            $cm = $page->cm;
            if (!$cm || $cm->modname !== $modname) {
                return null;
            }
        } else {
            return null;
        }
        return self::module_allowed($modname) ? $modname : null;
    }

    /**
     * Page type prefixes that are never eligible, regardless of the allow list.
     *
     * @param string $pagetype
     * @return bool
     */
    public static function is_forbidden_pagetype(string $pagetype): bool {
        $prefixes = ['mod-quiz', 'mod-qbank', 'question-', 'grade-', 'admin-', 'user-', 'login-', 'report-',
            'mod-assign-grader', 'mod-assign-grading', 'enrol-', 'backup-', 'cohort-', 'badges-', 'my-'];
        foreach ($prefixes as $prefix) {
            if (str_starts_with($pagetype, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Validates a context passed to an external function and returns the module name.
     *
     * External calls never trust the page type sent by the browser. Instead the context
     * itself is checked: it must be a course context or a module context of an enabled,
     * visible module that is not hard blocked.
     *
     * @param context $context
     * @return string Module name or 'course'.
     * @throws \moodle_exception When the context is not eligible.
     */
    public static function require_eligible_context(context $context): string {
        if ($context instanceof context_course) {
            if ((int)$context->instanceid === SITEID || !self::module_allowed('course')) {
                throw new \moodle_exception('errornotavailable', 'local_annotator');
            }
            return 'course';
        }
        if ($context instanceof context_module) {
            $cm = get_coursemodule_from_id('', $context->instanceid, 0, false, MUST_EXIST);
            if (!self::module_allowed($cm->modname)) {
                throw new \moodle_exception('errornotavailable', 'local_annotator');
            }
            return $cm->modname;
        }
        throw new \moodle_exception('errornotavailable', 'local_annotator');
    }

    /**
     * Builds the key that tells sub pages of one context apart.
     *
     * A book has one context but many chapters, a forum many discussions. Annotations
     * are stored per key so a chapter never loads the highlights of another chapter.
     *
     * @param moodle_page $page
     * @param string $modname
     * @return string
     */
    public static function page_key(moodle_page $page, string $modname): string {
        $url = $page->url;
        $param = static fn(string $name): int => (int)$url->param($name);
        $key = match ($modname) {
            'book' => 'chapter:' . $param('chapterid'),
            'lesson' => 'page:' . $param('pageid'),
            'forum' => 'discussion:' . $param('d'),
            'wiki' => 'page:' . $param('pageid'),
            'glossary' => 'page:' . $param('page') . ':' . clean_param((string)$url->param('mode'), PARAM_ALPHA),
            'course' => 'section:' . $param('section'),
            default => 'main',
        };
        return \core_text::substr($key, 0, 100);
    }

    /**
     * Returns the CSS selector of the reading container for a module.
     *
     * Admins can override selectors for custom themes ("book=.book_content").
     *
     * @param string $modname
     * @return string
     */
    public static function root_selector(string $modname): string {
        $defaults = [
            'book' => '.book_content',
            'course' => '#region-main .course-content',
        ];
        $overrides = (string)get_config('local_annotator', 'rootselectors');
        foreach (preg_split('/\R/', $overrides) as $line) {
            $parts = explode('=', $line, 2);
            if (count($parts) === 2 && trim($parts[0]) === $modname && trim($parts[1]) !== '') {
                return trim($parts[1]);
            }
        }
        return $defaults[$modname] ?? self::DEFAULT_ROOT;
    }

    /**
     * Checks that a page URL sent by the browser points to an eligible reading page.
     *
     * @param string $url Local URL, e.g. /mod/book/view.php?id=3&chapterid=7.
     * @return bool
     */
    public static function is_valid_page_url(string $url): bool {
        if ($url === '' || clean_param($url, PARAM_LOCALURL) === '') {
            return false;
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        return (bool)preg_match('~/(mod/[a-z0-9_]+/(view|discuss)\.php|course/view\.php|course/section\.php)$~', $path)
            && !preg_match('~/mod/(quiz|qbank)/~', $path);
    }
}
