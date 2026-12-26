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

/**
 * Creates the course, people and notes for the trial that docs/TEST_PLAN.md describes. For test sites only.
 *
 * php local/annotator/tests/real/seed.php --password='...' [--students=120] [--notes=600]
 *
 * @package    local_annotator
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_annotator\local\collaboration\board_manager;
use local_annotator\local\policy\policy_resolver;

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/group/lib.php');

[$options] = cli_get_params(['password' => '', 'students' => 120, 'notes' => 600]);
if (empty($CFG->debugdeveloper)) {
    cli_error('This script creates people and courses. It only runs on a test site with developer debugging.');
}
if ($options['password'] === '') {
    cli_error('Choose a password for the people of the trial: --password=...');
}
if ($DB->record_exists('course', ['shortname' => 'ANNO'])) {
    cli_error('The course ANNO exists already. Delete it first.');
}

\core\session\manager::set_user(get_admin());
$generator = new testing_data_generator();
$notes = $generator->get_plugin_generator('local_annotator');
$category = $generator->create_category(['name' => 'Reading & writing']);
$course = $generator->create_course([
    'shortname' => 'ANNO', 'fullname' => 'Close reading A & B', 'category' => $category->id, 'numsections' => 4,
    'groupmode' => SEPARATEGROUPS,
]);

// People: a teacher, a tutor of one group, a tutor without a group, and learners in six separate groups.
$people = [
    'an_teacher' => ['Tara', 'Teacher', 'editingteacher'],
    'an_tutor' => ['Tom', 'Tutor', 'teacher'],
    'an_nogroup' => ['Nora', 'Nogroup', 'teacher'],
];
for ($i = 1; $i <= (int)$options['students']; $i++) {
    $people['an_s' . $i] = [['Zoë', 'Łukasz', 'محمد', '王', "D'Arcy"][$i % 5], 'Learner ' . $i, 'student'];
}
$people['an_s1'][0] = '<b>Ann</b>';
$ids = [];
foreach ($people as $username => [$firstname, $lastname, $role]) {
    $user = $generator->create_user(['username' => $username, 'email' => $username . '@example.com']);
    $DB->update_record('user', (object)[
        'id' => $user->id, 'firstname' => $firstname, 'lastname' => $lastname,
        'password' => hash_internal_user_password($options['password']),
    ]);
    $generator->enrol_user($user->id, $course->id, $role);
    $ids[$username] = (int)$user->id;
}
$groups = [];
for ($i = 0; $i < 6; $i++) {
    $groups[$i] = (int)$generator->create_group([
        'courseid' => $course->id, 'name' => $i === 1 ? 'Lab "B" & <i>co</i>' : 'Lab ' . ($i + 1),
    ])->id;
}
for ($i = 1; $i <= (int)$options['students']; $i++) {
    // Every fiftieth learner is in no group.
    if ($i % 50) {
        groups_add_member($groups[$i % 6], $ids['an_s' . $i]);
    }
}
groups_add_member($groups[1], $ids['an_tutor']);
set_config('sitemode', policy_resolver::SITE_COURSE, 'local_annotator');
policy_resolver::save(context_course::instance($course->id), (object)['mode' => policy_resolver::MODE_COLLAB]);

// A page with 400 paragraphs, a short one, one from right to left and a book.
$quote = fn(int $i): string => "the difference of sample $i is significant (p<0.05, n<30)";
$long = '';
for ($i = 1; $i <= 400; $i++) {
    $long .= ($i % 20 === 1 ? '<h3>Part ' . (intdiv($i, 20) + 1) . '</h3>' : '') . "<p>Paragraph $i. We found that "
        . s($quote($i)) . ', while the control group showed no change. <em>Größe, naïve</em> and 細胞 stay as they are.</p>';
}
$arabic = str_repeat('<p>الخلية هي الوحدة الأساسية للحياة، وكل خلية تأتي من خلية أخرى.</p>', 30);
$pages = [
    'long' => $generator->create_module('page', ['course' => $course->id, 'name' => 'Long text', 'content' => $long]),
    'short' => $generator->create_module('page', ['course' => $course->id, 'name' => 'Short text', 'content' => '<p>'
        . s($quote(1)) . '</p><p>Second paragraph of the short text with a few more words.</p>']),
    'arabic' => $generator->create_module('page', [
        'course' => $course->id, 'name' => 'Arabic text', 'content' => '<div dir="rtl" lang="ar">' . $arabic . '</div>',
    ]),
];
$context = context_module::instance($pages['long']->cmid);

// Notes on the long page: one third private, the others shared with the own group.
$tags = ['concept', 'evidence', 'definition', 'question', 'confused', 'idea', 'examfocus'];
$students = (int)$options['students'];
$shared = [];
for ($i = 1; $i <= (int)$options['notes']; $i++) {
    $student = $i % $students + 1;
    $number = ($i * 7) % 400 + 1;
    $item = $notes->create_item([
        'contextid' => $context->id, 'userid' => $ids['an_s' . $student],
        'visibility' => $i % 3 ? 'shared' : 'personal', 'groupid' => $student % 50 ? $groups[$student % 6] : 0,
        'color' => ['yellow', 'green', 'blue', 'pink', 'purple'][$i % 5], 'tag' => $tags[$i % 7],
        'labels' => $i % 4 ? '' : 'exam-2 prüfung', 'quoteexact' => $quote($number),
        'quoteprefix' => "Paragraph $number. We found that ", 'quotesuffix' => ', while the control group showed ',
        'startoffset' => $number * 190, 'endoffset' => $number * 190 + strlen($quote($number)), 'blockkey' => '',
        'pageurl' => '/mod/page/view.php?id=' . $pages['long']->cmid,
        'notebody' => "Why n<30 in sample $number? See \"Chapter 2\" & <b>table 3</b>.",
        'timecreated' => time() - $i * 3 * HOURSECS, 'timemodified' => time() - $i * 3 * HOURSECS,
    ]);
    if ($item->visibility === 'shared') {
        $shared[] = $item;
    }
}
foreach ($shared as $number => $item) {
    for ($i = 0; $i < $number % 4; $i++) {
        $DB->insert_record('local_annotator_replies', (object)[
            'itemid' => $item->id, 'parentid' => 0, 'userid' => $item->userid, 'body' => "Reply $i: p<0.05 & more",
            'bodyformat' => FORMAT_PLAIN, 'status' => 0, 'timecreated' => time(), 'timemodified' => time(),
        ]);
    }
    if ($number % 2) {
        $DB->insert_record('local_annotator_reactions', (object)[
            'itemid' => $item->id, 'userid' => $ids['an_teacher'], 'reaction' => 'insightful', 'timecreated' => time(),
        ]);
    }
}

// Notes of the teacher, a guided tour through them, and the board.
$steps = [];
for ($i = 1; $i <= 5; $i++) {
    $steps[] = $notes->create_item([
        'contextid' => $context->id, 'userid' => $ids['an_teacher'], 'visibility' => $i === 1 ? 'prompt' : 'teacher',
        'quoteexact' => $quote($i * 60), 'quoteprefix' => 'Paragraph ' . ($i * 60) . '. We found that ',
        'quotesuffix' => ', while the control group showed ', 'startoffset' => $i * 11400, 'endoffset' => $i * 11400 + 50,
        'notebody' => "Note $i: is p<0.05 enough here?", 'pageurl' => '/mod/page/view.php?id=' . $pages['long']->cmid,
    ]);
}
\core\session\manager::set_user($DB->get_record('user', ['id' => $ids['an_teacher']]));
$tour = $DB->insert_record('local_annotator_tours', (object)[
    'courseid' => $course->id, 'cmid' => $pages['long']->cmid, 'contextid' => $context->id, 'name' => 'Five results, p<0.05',
    'intro' => '', 'introformat' => FORMAT_HTML, 'active' => 1, 'userid' => $ids['an_teacher'],
    'timecreated' => time(), 'timemodified' => time(),
]);
foreach ($steps as $number => $step) {
    $DB->insert_record('local_annotator_toursteps', (object)[
        'tourid' => $tour, 'itemid' => $step->id, 'sortorder' => $number, 'hint' => 'Look at n<30',
    ]);
}
board_manager::ensure_default_columns((int)$course->id);
cli_writeln("Course {$course->id}: long page {$pages['long']->cmid}, short page {$pages['short']->cmid}, " .
    "Arabic page {$pages['arabic']->cmid}. " . count($shared) . ' shared notes.');
