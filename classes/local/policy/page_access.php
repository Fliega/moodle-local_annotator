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
use context_module;
use stdClass;

/**
 * Decides whether a user may open the sub page an annotation belongs to.
 *
 * An activity can be visible while a part of it is not: a hidden book chapter, the answers
 * of a Q&A forum before the first own post, a discussion of another group, the wiki of
 * another student or a restricted course section. An annotation quotes that content, so it
 * is shown to other people only when they could read the page itself.
 *
 * Page keys without a sub page id ("main", "chapter:0") have no restriction of their own.
 * A sub page that no longer exists is treated as not accessible.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_access {
    /** @var array<string, bool> Request level memo. */
    private static array $memo = [];

    /**
     * Whether the user may read a sub page of an activity or course.
     *
     * Access to the activity itself is not checked here, callers do that already.
     *
     * @param context $context Course or module context.
     * @param string $pagekey Key built by context_guard::page_key().
     * @param int $userid
     * @return bool
     */
    public static function can_read(context $context, string $pagekey, int $userid): bool {
        if (!preg_match('/^(chapter|discussion|page|section):([1-9]\d{0,17})\b/', $pagekey, $matches)) {
            return true;
        }
        $key = $context->id . ':' . $userid . ':' . $matches[0];
        if (!isset(self::$memo[$key])) {
            self::$memo[$key] = self::check($context, $matches[1], (int)$matches[2], $userid);
        }
        return self::$memo[$key];
    }

    /**
     * Clears the request memo.
     */
    public static function reset_memo(): void {
        self::$memo = [];
    }

    /**
     * Dispatches to the rule of the module.
     *
     * @param context $context
     * @param string $type First part of the page key.
     * @param int $id Second part of the page key.
     * @param int $userid
     * @return bool
     */
    private static function check(context $context, string $type, int $id, int $userid): bool {
        $courseid = (int)$context->get_course_context()->instanceid;
        $modinfo = get_fast_modinfo($courseid, $userid);
        if (!$context instanceof context_module) {
            $section = $type === 'section' ? $modinfo->get_section_info($id) : null;
            return $type !== 'section' || ($section && $section->uservisible);
        }
        $cm = $modinfo->get_cm($context->instanceid);
        return match ($cm->modname . ':' . $type) {
            'book:chapter' => self::can_read_chapter($cm, $context, $id, $userid),
            'forum:discussion' => self::can_read_discussion($cm, $context, $id, $userid),
            'wiki:page' => self::can_read_wiki_page($cm, $context, $id, $userid),
            default => true,
        };
    }

    /**
     * Hidden chapters are for people who may see hidden chapters.
     *
     * @param \cm_info $cm
     * @param context $context
     * @param int $chapterid
     * @param int $userid
     * @return bool
     */
    private static function can_read_chapter(\cm_info $cm, context $context, int $chapterid, int $userid): bool {
        global $DB;
        if (has_capability('mod/book:viewhiddenchapters', $context, $userid)) {
            return true;
        }
        return $DB->record_exists('book_chapters', ['id' => $chapterid, 'bookid' => $cm->instance, 'hidden' => 0]);
    }

    /**
     * Discussions follow the rules of the forum: timed and group discussions, and Q&A forums.
     *
     * An annotation does not record which post it quotes, so in a Q&A forum the whole
     * discussion counts as answers.
     *
     * @param \cm_info $cm
     * @param context $context
     * @param int $discussionid
     * @param int $userid
     * @return bool
     */
    private static function can_read_discussion(\cm_info $cm, context $context, int $discussionid, int $userid): bool {
        global $CFG, $DB;
        $discussion = $DB->get_record('forum_discussions', ['id' => $discussionid, 'forum' => $cm->instance]);
        if (!$discussion || !has_capability('mod/forum:viewdiscussion', $context, $userid)) {
            return false;
        }
        $isauthor = (int)$discussion->userid === $userid;
        if (!empty($CFG->forum_enabletimedposts) && !$isauthor) {
            $now = time();
            $open = $discussion->timestart <= $now && (!$discussion->timeend || $discussion->timeend > $now);
            if (!$open && !has_capability('mod/forum:viewhiddentimedposts', $context, $userid)) {
                return false;
            }
        }
        if (
            $discussion->groupid > 0 && (int)groups_get_activity_groupmode($cm) === SEPARATEGROUPS
                && !has_capability('moodle/site:accessallgroups', $context, $userid)
                && !groups_is_member($discussion->groupid, $userid)
        ) {
            return false;
        }
        $forum = $DB->get_record('forum', ['id' => $cm->instance], '*', MUST_EXIST);
        if (
            $forum->type !== 'qanda' || $isauthor
                || has_capability('mod/forum:viewqandawithoutposting', $context, $userid)
        ) {
            return true;
        }
        return self::has_answered($forum, $discussionid, $userid);
    }

    /**
     * Whether the user has an own post in a Q&A discussion that opens the answers of others.
     *
     * @param stdClass $forum
     * @param int $discussionid
     * @param int $userid
     * @return bool
     */
    private static function has_answered(stdClass $forum, int $discussionid, int $userid): bool {
        global $CFG, $DB;
        // The forum shows the answers after the editing time, unless it is set to show them immediately.
        $before = empty($forum->showimmediately) ? time() - (int)$CFG->maxeditingtime : time();
        return $DB->record_exists_select(
            'forum_posts',
            'discussion = :discussion AND userid = :userid AND (mailnow = 1 OR created <= :before)',
            ['discussion' => $discussionid, 'userid' => $userid, 'before' => $before]
        );
    }

    /**
     * Wiki pages follow the owner or group of their sub wiki.
     *
     * @param \cm_info $cm
     * @param context $context
     * @param int $pageid
     * @param int $userid
     * @return bool
     */
    private static function can_read_wiki_page(\cm_info $cm, context $context, int $pageid, int $userid): bool {
        global $DB;
        $subwiki = $DB->get_record_sql(
            "SELECT s.id, s.groupid, s.userid
               FROM {wiki_subwikis} s
               JOIN {wiki_pages} p ON p.subwikiid = s.id
              WHERE p.id = :pageid AND s.wikiid = :wikiid",
            ['pageid' => $pageid, 'wikiid' => $cm->instance]
        );
        if (!$subwiki || !has_capability('mod/wiki:viewpage', $context, $userid)) {
            return false;
        }
        if (has_capability('mod/wiki:managewiki', $context, $userid)) {
            return true;
        }
        return match ((int)groups_get_activity_groupmode($cm)) {
            SEPARATEGROUPS => has_capability('moodle/site:accessallgroups', $context, $userid)
                || groups_is_member($subwiki->groupid, $userid),
            VISIBLEGROUPS => true,
            default => !$subwiki->userid || (int)$subwiki->userid === $userid,
        };
    }
}
