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

use context;
use core\message\message;
use local_annotator\local\anchoring\anchor_validator;
use local_annotator\local\policy\group_scope;
use local_annotator\local\policy\page_access;
use local_annotator\local\policy\policy_resolver;
use stdClass;

/**
 * Sends Moodle notifications for replies and prompts.
 *
 * Reply notifications go to one person and are sent inline. Prompt notifications can go
 * to hundreds of students, so they are sent from the notify_prompt ad hoc task instead of
 * the web request.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class notifier {
    /**
     * Notifies the author of an item about a new reply.
     *
     * @param stdClass $item
     * @param stdClass $reply
     * @param context $context
     */
    public static function reply_posted(stdClass $item, stdClass $reply, context $context): void {
        if (!get_config('local_annotator', 'notifyreplies') || (int)$item->userid === (int)$reply->userid) {
            return;
        }
        $author = \core_user::get_user($item->userid);
        $sender = \core_user::get_user($reply->userid);
        if (!$author || $author->deleted || $author->suspended || !$sender) {
            return;
        }
        // The author can have left the course since, or the activity is hidden now.
        if (!can_access_course(get_course($item->courseid), $author, '', true) || !self::can_open($item, $context, $author)) {
            return;
        }
        $policy = policy_resolver::resolve($context, (int)$author->id);
        if (!group_scope::can_read_author($policy, $context, (int)$sender->id, (int)$author->id)) {
            return;
        }
        $url = self::item_url($item);
        $a = (object)[
            'name' => get_string('aclassmate', 'local_annotator'),
            'quote' => anchor_validator::shorten($item->quoteexact, 80),
            'reply' => anchor_validator::shorten($reply->body, 200),
            'url' => $url->out(false),
        ];
        if (get_config('local_annotator', 'showauthors') || has_capability('local/annotator:createprompts', $context, $sender)) {
            $a->name = fullname($sender);
        }

        $message = new message();
        $message->component = 'local_annotator';
        $message->name = 'reply';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $author;
        $message->subject = get_string('notifyreplysubject', 'local_annotator', $a);
        $message->fullmessage = get_string('notifyreplybody', 'local_annotator', $a);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = get_string('notifyreplysubject', 'local_annotator', $a);
        $message->notification = 1;
        $message->contexturl = $url;
        $message->contexturlname = get_string('jumptocontext', 'local_annotator');
        $message->courseid = $item->courseid;
        message_send($message);
    }

    /**
     * Notifies course participants about a new prompt. Called from the ad hoc task.
     *
     * @param stdClass $item
     * @return int Number of notifications sent.
     */
    public static function prompt_posted(stdClass $item): int {
        $context = context::instance_by_id($item->contextid, IGNORE_MISSING);
        if (!$context || (int)$item->status !== annotation_manager::STATUS_ACTIVE) {
            return 0;
        }
        // The message is sent by a task: the shared layer can have been switched off in the meantime.
        if (!policy_resolver::resolve($context, (int)$item->userid)->is_collaborative()) {
            return 0;
        }
        $teacher = \core_user::get_user($item->userid);
        $url = self::item_url($item);
        $a = (object)[
            'name' => $teacher ? fullname($teacher) : '',
            'quote' => anchor_validator::shorten($item->quoteexact, 80),
            'prompt' => anchor_validator::shorten($item->notebody, 200),
            'url' => $url->out(false),
        ];
        // Only users who can actually reply, and only active enrolments.
        $users = get_enrolled_users($context, 'local/annotator:reply', 0, 'u.*', null, 0, 0, true);
        $sent = 0;
        foreach ($users as $user) {
            if ((int)$user->id === (int)$item->userid) {
                continue;
            }
            if (!self::can_open($item, $context, $user)) {
                continue;
            }
            $message = new message();
            $message->component = 'local_annotator';
            $message->name = 'prompt';
            $message->userfrom = \core_user::get_noreply_user();
            $message->userto = $user;
            $message->subject = get_string('notifypromptsubject', 'local_annotator', $a);
            $message->fullmessage = get_string('notifypromptbody', 'local_annotator', $a);
            $message->fullmessageformat = FORMAT_PLAIN;
            $message->fullmessagehtml = '';
            $message->smallmessage = get_string('notifypromptsubject', 'local_annotator', $a);
            $message->notification = 1;
            $message->contexturl = $url;
            $message->contexturlname = get_string('jumptocontext', 'local_annotator');
            $message->courseid = $item->courseid;
            message_send($message);
            $sent++;
        }
        return $sent;
    }

    /**
     * Jump back URL of an item: its page with the highlight anchor.
     *
     * @param stdClass $item
     * @return \moodle_url
     */
    public static function item_url(stdClass $item): \moodle_url {
        if ($item->pageurl !== '') {
            $url = new \moodle_url($item->pageurl);
        } else if ($item->cmid) {
            $url = new \moodle_url('/mod/' . self::modname($item) . '/view.php', ['id' => $item->cmid]);
        } else {
            $url = new \moodle_url('/course/view.php', ['id' => $item->courseid]);
        }
        $url->set_anchor('lannot-' . $item->id);
        return $url;
    }

    /**
     * Whether a person can open the activity and the page of a note now.
     *
     * @param stdClass $item
     * @param context $context
     * @param stdClass $user
     * @return bool
     */
    private static function can_open(stdClass $item, context $context, stdClass $user): bool {
        if (
            $context instanceof \context_module
                && !get_fast_modinfo($item->courseid, $user->id)->get_cm($context->instanceid)->uservisible
        ) {
            return false;
        }
        return page_access::can_read($context, (string)$item->pagekey, (int)$user->id);
    }

    /**
     * Module name of the item's course module.
     *
     * @param stdClass $item
     * @return string
     */
    private static function modname(stdClass $item): string {
        $cm = get_fast_modinfo($item->courseid)->get_cm($item->cmid);
        return $cm->modname;
    }
}
