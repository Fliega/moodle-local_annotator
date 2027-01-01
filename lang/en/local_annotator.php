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
 * English strings for local_annotator.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['aclassmate'] = 'A classmate';
$string['active'] = 'Active';
$string['activitymode'] = 'Annotator in this activity';
$string['activitymode_help'] = 'Controls highlighting and brainstorming in this activity.

* **Inherit from course**: use the course setting (recommended).
* **Off**: no highlights or notes in this activity.
* **Personal notes only**: students highlight and take private notes, nothing is shared.
* **Collaborative brainstorming**: students can also share notes and discuss them.

An activity can narrow the course setting but never widen it. If the course allows personal notes only, choosing "Collaborative" here has no effect.';
$string['activityoverview'] = 'Activities in this course';
$string['activityoverview_desc'] = 'The effective mode is what students actually get, after site, course and activity settings are combined.';
$string['activitysettings'] = 'Annotator & Brainstorming';
$string['allactivities'] = 'All activities';
$string['allcolours'] = 'All colours';
$string['alltags'] = 'All tags';
$string['ankinonote'] = '(no note)';
$string['annotator:createprompts'] = 'Post teacher prompts, curate guided tours and manage the synthesis board';
$string['annotator:export'] = 'Export study notes and workshop summaries';
$string['annotator:highlight'] = 'Highlight text and take private notes';
$string['annotator:manage'] = 'Change annotator settings of courses and activities';
$string['annotator:moderate'] = 'Moderate shared notes, feature insights and lock sessions';
$string['annotator:reply'] = 'Reply to and react on shared notes and prompts';
$string['annotator:share'] = 'Share notes with the class or group';
$string['annotator:teachernotes'] = 'Write and read the staff only teaching layer';
$string['annotator:viewheatmap'] = 'View the anonymous engagement and confusion heatmap';
$string['anonymousclassmate'] = 'Classmate';
$string['approve'] = 'Approve';
$string['backtoactivity'] = 'Back to the activity';
$string['bannerexpired'] = 'The brainstorming window has closed. Shared notes are read only, your private notes still work.';
$string['bannerlocked'] = 'Your teacher locked this session. Shared notes are kept as a read only class record.';
$string['bannernotstarted'] = 'Brainstorming opens on {$a}. Until then your notes stay private.';
$string['bannerpremoderation'] = 'Shared notes are checked by your teacher before classmates see them.';
$string['blindfirst'] = 'Think first (blind first)';
$string['blindfirst_help'] = 'Students do not see their classmates\' shared notes until they have shared one of their own. This stops copying and gives quieter students time to form their own view, the "think" step of Think-Pair-Share.

Teachers always see everything.';
$string['blindfirston'] = 'Think first is on';
$string['blindfirstprompt'] = 'Hide replies until each student has answered (think first)';
$string['blindlocked'] = 'Share your own note on this page first. Your classmates\' notes appear right after.';
$string['blindreplies'] = '{$a} replies are hidden until you post your own answer.';
$string['boardcolactions'] = 'Action items';
$string['boardcolcounter'] = 'Counter-arguments';
$string['boardcolquestions'] = 'Open questions';
$string['boardcoltakeaways'] = 'Key takeaways';
$string['boardopen'] = 'Students can arrange the board';
$string['boardopen_help'] = 'When enabled, students who can share notes may also drag cards on the synthesis board, for example during group work. When disabled, only teachers arrange the board and students see the result.';
$string['cachedef_heatmap'] = 'Heatmap aggregates';
$string['cachedef_policy'] = 'Course and activity policies';
$string['cachedef_ratelimit'] = 'Rate limit counters';
$string['capsinfo'] = 'Roles and permissions';
$string['capsinfo_desc'] = 'Fine grained control per role lives in the standard <a href="{$a}">role definitions</a> and in course and activity permission overrides. Search for "local/annotator" to see all nine capabilities. Capabilities never open a feature the site, course or activity settings switched off.';
$string['cardmoved'] = 'Card moved to {$a}.';
$string['check_caps'] = 'Students may highlight (local/annotator:highlight is allowed for the student role).';
$string['check_caps_advice'] = 'Open Site administration > Users > Define roles > Student and allow local/annotator:highlight, unless you removed it on purpose.';
$string['check_caps_missing'] = 'The student role cannot highlight.';
$string['check_courses'] = 'Default for courses: {$a->default}. Courses with their own setting: {$a->count}.';
$string['check_courses_advice'] = 'Nothing appears to students yet. Either set a course default above, or let teachers switch it on in Course > More > Annotator settings.';
$string['check_cron_advice'] = 'Cron has not run in the last 24 hours. Notifications and retention cleanup depend on it.';
$string['check_modules'] = '{$a} content types are enabled.';
$string['check_modules_assign'] = 'Assignments are enabled: students can annotate the assignment description, never submissions or grading.';
$string['check_modules_none'] = 'No content type is enabled, so the layer cannot appear anywhere.';
$string['check_ratelimit'] = 'Rate limit active: {$a} shared posts per user and minute.';
$string['check_ratelimit_advice'] = 'Without a limit a single account can flood a live session. 30 per minute is a safe default.';
$string['check_ratelimit_off'] = 'Rate limit is switched off.';
$string['check_retention'] = 'A retention period is configured.';
$string['check_retention_advice'] = 'Optional. Many institutions delete shared discussions after one or two terms.';
$string['check_retention_off'] = 'Annotations are kept until the course or user is deleted.';
$string['check_sitemode_advice'] = 'The plugin is installed but switched off. Choose "Personal notes only" or "Course controlled" to start.';
$string['check_sitemode_course'] = 'Site mode: course controlled. Teachers decide per course.';
$string['check_sitemode_disabled'] = 'The plugin is switched off for the whole site.';
$string['check_sitemode_personal'] = 'Site mode: personal notes only. Sharing is off everywhere.';
$string['check_task'] = 'The retention task is enabled.';
$string['check_task_disabled'] = 'The retention task is disabled.';
$string['check_threshold'] = 'Heatmap anonymity threshold: {$a} students.';
$string['check_threshold_advice'] = 'With fewer than 3 students per passage a teacher may guess who highlighted what. Raise the threshold to 3 or more.';
$string['checkspassed'] = '{$a->passed} of {$a->total} checks passed';
$string['collabdefaults'] = 'Defaults for collaborative courses';
$string['collabdefaults_desc'] = 'Used when a teacher switches on collaborative brainstorming. Teachers can change them per course and activity.';
$string['collabhdr'] = 'Brainstorming rules';
$string['color_blue'] = 'Blue';
$string['color_green'] = 'Green';
$string['color_pink'] = 'Pink';
$string['color_purple'] = 'Purple';
$string['color_yellow'] = 'Yellow';
$string['colorlabel'] = 'Meaning of {$a}';
$string['colormeaning_blue'] = 'Definition';
$string['colormeaning_green'] = 'Evidence or example';
$string['colormeaning_pink'] = 'Question or confused';
$string['colormeaning_purple'] = 'Exam focus';
$string['colormeaning_yellow'] = 'Key concept';
$string['colours'] = 'Colours';
$string['columnname'] = 'Column name';
$string['composepersonal'] = 'Private note';
$string['composeprompt'] = 'New teacher prompt';
$string['composeshared'] = 'Share to brainstorming';
$string['composeteacher'] = 'Teaching note (staff only)';
$string['confirmdelete'] = 'Delete this permanently? Replies and reactions are deleted too.';
$string['confirmdeletetitle'] = 'Delete';
$string['confusedflags'] = 'Confused flags';
$string['confusionhotspots'] = 'Confusion hotspots';
$string['cornellcues'] = 'Cues';
$string['cornellnotes'] = 'Notes';
$string['cornellsummary'] = 'Summary';
$string['cornellsummaryhint'] = 'Write three to five sentences in your own words before your next session.';
$string['cornelltitle'] = 'Study notes: {$a}';
$string['coursedefault'] = 'Default for courses';
$string['coursedefault_desc'] = 'What courses get until a teacher changes it. "Off" is the safest start: nothing appears until a teacher opts in.';
$string['coursemode'] = 'Annotator in this course';
$string['coursemode_help'] = 'The course master switch.

* **Off**: nothing appears in this course.
* **Personal notes only**: students highlight and keep private notes.
* **Collaborative brainstorming**: students can also share notes, reply and react, and you can use prompts, the heatmap, guided tours and the synthesis board.

Activities can narrow this setting, never widen it. Quizzes are always excluded.';
$string['coursemodehdr'] = 'Mode';
$string['coursepage'] = 'Course page';
$string['coursesettings'] = 'Annotator settings';
$string['coursesettingsintro'] = 'Decide what students can do with highlights and notes in this course. You can fine tune each activity in its own settings, under "Annotator & Brainstorming".';
$string['crossgroup'] = 'Share across groups';
$string['crossgroup_help'] = 'With separate groups, students normally only see shared notes and replies of their own group and of teachers. Enable this to let all groups see each other, for example for a whole class plenary.';
$string['dangerzone'] = 'Reset';
$string['defaultblindfirst_desc'] = 'New collaborative courses start with "think first" switched on.';
$string['defaultpremoderation_desc'] = 'New collaborative courses hold shared notes for teacher approval.';
$string['deletecolumn'] = 'Delete column';
$string['deletecolumnconfirm'] = 'Delete this column? Its cards go back to the inbox, no notes are deleted.';
$string['deleted'] = 'Deleted.';
$string['drawerclosed'] = 'Margin Studio closed.';
$string['drawerside'] = 'Drawer position';
$string['drawerside_desc'] = 'Side of the screen where the Margin Studio opens. Choose left if your theme uses a right hand block drawer students keep open.';
$string['dropcardhere'] = 'Drop a card here';
$string['editnote'] = 'Edit note';
$string['edittour'] = 'Edit guided tour';
$string['effectivemode'] = 'Students get';
$string['emptyclass'] = 'No shared notes on this page yet. Select a passage and choose "Share to brainstorming" to start the discussion.';
$string['emptymine'] = 'Select any text on this page to highlight it or add a note.';
$string['emptyteaching'] = 'Teaching notes are visible to staff only. Select text and choose "Teaching note".';
$string['engagementdensity'] = 'Engagement';
$string['errorcolumnname'] = 'Please enter a column name.';
$string['errorconnection'] = 'The server cannot be reached, so this did not work. What you typed is still on this page. Try again in a moment.';
$string['erroremptyreply'] = 'The reply is empty.';
$string['errorformat'] = 'Unknown export format.';
$string['errorlocked'] = 'This thread is locked.';
$string['errornopermission'] = 'You are not allowed to do this.';
$string['errornotavailable'] = 'Annotations are not available here.';
$string['errornotetoolong'] = 'The note is too long. The limit is {$a} characters.';
$string['errorquotetoolong'] = 'The selected passage is too long. The limit is {$a} characters.';
$string['errorratelimit'] = 'You are posting very fast. Please wait a moment and try again.';
$string['errorreadonly'] = 'The brainstorming session is read only at the moment.';
$string['errorsession'] = 'You are no longer logged in, so this did not work. What you typed is still on this page. Log in again in another tab, then come back here and try once more.';
$string['errortimeout'] = 'The server did not answer in time. What you typed is still on this page. Try again in a moment.';
$string['errortourscollab'] = 'Guided tours need collaborative brainstorming in this activity.';
$string['errortoursteps'] = 'A tour needs between {$a->min} and {$a->max} stops.';
$string['errorwindow'] = 'The end must be after the start.';
$string['eventannotation_created'] = 'Annotation created';
$string['eventannotation_deleted'] = 'Annotation deleted';
$string['eventpolicy_updated'] = 'Annotator settings updated';
$string['eventreply_created'] = 'Annotation reply posted';
$string['exittour'] = 'Leave tour';
$string['export'] = 'Export';
$string['exportanki'] = 'Flashcards (Anki/Quizlet CSV)';
$string['exportheatmap'] = 'Export heatmap (CSV)';
$string['exportmarkdown'] = 'Cornell notes (Markdown)';
$string['exportpdf'] = 'Cornell notes (PDF)';
$string['exportsummarycsv'] = 'Summary (CSV)';
$string['exportsummaryjson'] = 'Summary (JSON)';
$string['feature'] = 'Feature as insight';
$string['featuredinsight'] = 'Featured insight';
$string['finish'] = 'Finish';
$string['guidedtour'] = 'Guided reading tour';
$string['guidedtours'] = 'Guided reading tours';
$string['heatbadge'] = '{$a->highlights} highlights · {$a->confused} confused · {$a->unanswered} open';
$string['heatcsvblock'] = 'Block';
$string['heatcsvconfused'] = 'Confused or question';
$string['heatcsvhighlights'] = 'Highlights';
$string['heatcsvpassage'] = 'Sample passage';
$string['heatcsvunanswered'] = 'Unanswered questions';
$string['heatcsvusers'] = 'Students';
$string['heatmapanon'] = 'Counts only, no names. Passages with fewer than {$a} students are not shown.';
$string['heatmaplens'] = 'Show heatmap on the page';
$string['heatmapmode'] = 'Heatmap view';
$string['heatmappersonal'] = 'Count private highlights in the heatmap';
$string['heatmappersonal_desc'] = 'Private highlights are counted anonymously, without names or note text. This gives teachers a much better picture of where students struggle. Switch off if your privacy policy only allows shared content to be analysed.';
$string['heatmapthreshold'] = 'Anonymity threshold';
$string['heatmapthreshold_desc'] = 'A passage appears in the heatmap only when at least this many different students marked it. 3 or more is recommended.';
$string['heatopacity'] = 'Intensity';
$string['help_keyboard'] = 'Keyboard: select text with Shift and the arrow keys, then press Alt+Shift+A to open the toolbar. Alt+Shift+M opens and closes this panel.';
$string['help_select'] = 'Select any passage to highlight it in a colour, tag it or attach a note. Click a highlight to find its note here.';
$string['help_share'] = 'Private notes are yours alone. "Share to brainstorming" posts the passage and your thought for the class to discuss.';
$string['highlight'] = 'Highlight';
$string['highlightas'] = 'Highlight as {$a}';
$string['highlightsaved'] = 'Highlight saved.';
$string['hint'] = 'Hint';
$string['hintplaceholder'] = 'What should students notice here?';
$string['hotspotshort'] = '{$a->confused} confused, {$a->users} students';
$string['hotspotstats'] = '{$a->confused} confused flags, {$a->users} students, {$a->unanswered} unanswered';
$string['howitworks'] = 'How it works';
$string['hubempty'] = 'No notes match.';
$string['hubemptyhint'] = 'Highlight text in any page, book or forum of this course and it shows up here, sorted by activity.';
$string['hubintro'] = '{$a->total} highlights and notes. Click "Jump to passage" to open the page right at the highlight.';
$string['inactive'] = 'Inactive';
$string['inbox'] = 'Unsorted ideas';
$string['inboxhint'] = 'New shared notes land here. Drag them into a theme.';
$string['include'] = 'Include';
$string['jumptocontext'] = 'Jump to passage';
$string['labels'] = 'Labels';
$string['labelsplaceholder'] = 'Labels, e.g. #midterm #formula';
$string['lockcollab'] = 'Lock the session';
$string['lockcollab_help'] = 'Freezes all shared notes, replies and reactions as a read only record of the session. Private notes keep working. You can unlock at any time.';
$string['locked'] = 'Locked';
$string['locksession'] = 'Lock session';
$string['lockthread'] = 'Lock thread';
$string['marginstudio'] = 'Margin Studio';
$string['maxnote'] = 'Maximum note length';
$string['maxnote_desc'] = 'Characters per note or reply.';
$string['maxquote'] = 'Maximum highlight length';
$string['maxquote_desc'] = 'Characters per highlighted passage. Long selections are usually accidental "select all".';
$string['messageprovider:prompt'] = 'New teacher prompt in a course reading';
$string['messageprovider:reply'] = 'Reply to your shared note';
$string['mobilenonotes'] = 'No highlights or notes in this course yet.';
$string['mobilestudynotes'] = 'Study notes';
$string['modecollaborative'] = 'Collaborative brainstorming';
$string['modeinherit'] = 'Inherit from course';
$string['modeoff'] = 'Off';
$string['modepersonal'] = 'Personal notes only';
$string['moderate'] = 'Moderate';
$string['moderationqueue'] = 'Waiting for approval';
$string['modules'] = 'Where can students annotate?';
$string['modules_desc'] = 'Content types that get the reading layer. Quizzes, the question bank, grading and administration pages are always excluded and cannot be added.';
$string['movecard'] = 'Move card';
$string['moveto'] = 'Move to';
$string['newcolumn'] = 'New column';
$string['newtour'] = 'New guided tour';
$string['nextpassage'] = 'Next passage';
$string['nextstep'] = 'Next step:';
$string['noactivities'] = 'This course has no activities of the enabled content types yet.';
$string['nocandidates'] = 'There are no prompts or shared notes in this activity yet. Post a few teacher prompts on the passages you want to visit, then come back.';
$string['nohotspots'] = 'No hotspots yet.';
$string['note'] = 'Note';
$string['noteplaceholder'] = 'Your thoughts on this passage…';
$string['notifications'] = 'Notifications';
$string['notifications_desc'] = 'Students can tune delivery (web, email, app) in their notification preferences.';
$string['notifypromptbody'] = '{$a->name} posted a prompt on "{$a->quote}":

{$a->prompt}

Open the passage: {$a->url}';
$string['notifyprompts'] = 'Notify about teacher prompts';
$string['notifyprompts_desc'] = 'Students are notified when a teacher posts a prompt. Sent by cron in the background, so large classes do not slow down the teacher.';
$string['notifypromptsubject'] = 'New prompt: {$a->quote}';
$string['notifyreplies'] = 'Notify about replies';
$string['notifyreplies_desc'] = 'Authors are notified when someone replies to their shared note.';
$string['notifyreplybody'] = '{$a->name} replied to your note on "{$a->quote}":

{$a->reply}

Open the passage: {$a->url}';
$string['notifyreplysubject'] = 'New reply to your note on "{$a->quote}"';
$string['notours'] = 'No guided tours yet.';
$string['opensetupassistant'] = 'Open setup assistant';
$string['openstudio'] = 'Open Margin Studio';
$string['openstudyhub'] = 'Open Study hub';
$string['openworkshop'] = 'Open workshop';
$string['order'] = 'Order';
$string['orphaned'] = 'This passage was changed and could not be found on the page. Your note is safe.';
$string['palette'] = 'Highlight colours';
$string['palette_desc'] = 'Rename what each colour means, for example to match your institution\'s study method. Leave empty for the default meaning.';
$string['pending'] = 'Waiting for approval';
$string['pendingnotice'] = 'Thanks. Your teacher reviews shared notes before the class sees them.';
$string['pluginname'] = 'Annotator & Brainstorming Studio';
$string['post'] = 'Post';
$string['postprompt'] = 'Post a prompt here';
$string['premoderation'] = 'Approve shared notes first';
$string['premoderation_help'] = 'Shared notes and replies stay invisible to classmates until a teacher approves them in the workshop or the Margin Studio. Recommended for younger learners or sensitive topics.';
$string['privacy:annotations'] = 'Annotations';
$string['privacy:changes'] = 'Settings and board changes';
$string['privacy:metadata:boardcards'] = 'Placement of shared notes on the synthesis board.';
$string['privacy:metadata:boardcols'] = 'Columns of the synthesis board.';
$string['privacy:metadata:core_message'] = 'Notifications about replies and prompts are sent through the messaging system.';
$string['privacy:metadata:items'] = 'Highlights and notes, private and shared.';
$string['privacy:metadata:items:color'] = 'Highlight colour.';
$string['privacy:metadata:items:groupid'] = 'The group a shared note belongs to.';
$string['privacy:metadata:items:labels'] = 'Personal labels.';
$string['privacy:metadata:items:notebody'] = 'The note text.';
$string['privacy:metadata:items:quoteexact'] = 'The highlighted passage.';
$string['privacy:metadata:items:tag'] = 'Semantic tag such as question or key concept.';
$string['privacy:metadata:items:userid'] = 'The author.';
$string['privacy:metadata:items:visibility'] = 'Who can see the note.';
$string['privacy:metadata:policy'] = 'Annotator settings of courses and activities.';
$string['privacy:metadata:reactions'] = 'Reactions on shared notes.';
$string['privacy:metadata:reactions:reaction'] = 'The reaction type.';
$string['privacy:metadata:reactions:userid'] = 'The user who reacted.';
$string['privacy:metadata:replies'] = 'Replies on shared notes and prompts.';
$string['privacy:metadata:replies:body'] = 'The reply text.';
$string['privacy:metadata:replies:userid'] = 'The author of the reply.';
$string['privacy:metadata:timecreated'] = 'Time created.';
$string['privacy:metadata:timemodified'] = 'Time last modified.';
$string['privacy:metadata:tours'] = 'Guided reading tours.';
$string['privacy:metadata:tours:name'] = 'Tour name.';
$string['privacy:metadata:tours:userid'] = 'The teacher who created the tour.';
$string['privacy:metadata:usermodified'] = 'The user who last changed the record.';
$string['privacy:reactions'] = 'Reactions';
$string['privacy:replies'] = 'Replies';
$string['privacy:tours'] = 'Guided tours';
$string['private'] = 'Private';
$string['privatenote'] = 'Private note';
$string['promptplaceholder'] = 'Ask the class a question about this passage…';
$string['queueempty'] = 'Nothing waiting.';
$string['quickhighlight'] = 'Quick highlight';
$string['ratelimit'] = 'Rate limit';
$string['ratelimit_desc'] = 'Maximum shared notes, replies and prompts per user and minute. Private highlights have a limit of their own, ten times as high. Teachers are exempt. 0 switches the limit off.';
$string['reaction_greatpoint'] = 'Great point';
$string['reaction_insightful'] = 'Insightful';
$string['reaction_needsevidence'] = 'Needs evidence';
$string['reaction_samequestion'] = 'Same question';
$string['reactions'] = 'Reactions';
$string['reactions_desc'] = 'Academic reactions students can give on shared notes. Deliberately no "like": each reaction says something useful.';
$string['rename'] = 'Rename';
$string['repliesn'] = '{$a} replies';
$string['reply'] = 'Reply';
$string['resetshared'] = 'Delete shared layer';
$string['resetshared_desc'] = 'Removes all shared notes, prompts, replies, reactions and board placements of this course, for example before a new cohort starts. Private notes of students are kept.';
$string['resetsharedconfirm'] = 'Delete all shared notes, prompts, replies and reactions of this course? Private notes are kept. This cannot be undone.';
$string['resetshareddone'] = '{$a} shared notes and prompts deleted.';
$string['retentionforever'] = 'Keep until the course or user is deleted';
$string['retentionpersonal'] = 'Keep private notes for';
$string['retentionpersonal_desc'] = 'Private notes not changed for this long are deleted by the nightly cleanup.';
$string['retentionshared'] = 'Keep shared notes and prompts for';
$string['retentionshared_desc'] = 'Shared notes, prompts and their replies not changed for this long are deleted.';
$string['retentionteacher'] = 'Keep teaching notes for';
$string['retentionteacher_desc'] = 'Staff only teaching notes not changed for this long are deleted.';
$string['rootselectors'] = 'Content containers';
$string['rootselectors_desc'] = 'Only needed for themes with a custom page structure. One line per type: <code>module=CSS selector</code>, for example <code>book=.book_content</code>. Default: <code>#region-main [role="main"]</code>.';
$string['safety'] = 'Safety';
$string['safety_desc'] = 'Guard rails for live sessions with many students.';
$string['saved'] = 'Saved.';
$string['scopeclass'] = 'Class';
$string['scopegroup'] = 'Group';
$string['searchnotes'] = 'Search notes, quotes, labels';
$string['sessiontime'] = 'Session time:';
$string['setupassistant'] = 'Setup assistant';
$string['setupintro'] = 'Four short steps. Each one shows what is configured, what still needs attention and why.';
$string['setupprogress'] = 'Setup progress';
$string['setupready'] = 'All checks passed. Teachers can now switch the annotator on in their courses.';
$string['share'] = 'Share';
$string['shared'] = 'Shared';
$string['sharednotice'] = 'Shared with the class.';
$string['sharetobrainstorm'] = 'Share to brainstorming';
$string['showauthors'] = 'Show author names to students';
$string['showauthors_desc'] = 'When off, students see "Classmate" instead of names on shared notes. Teachers always see names. Anonymous sharing often brings out more questions.';
$string['sitedisabledinfo'] = 'The annotator is switched off for the whole site. A site administrator can enable it under Site administration > Plugins > Local plugins.';
$string['sitemode'] = 'Site mode';
$string['sitemode_desc'] = 'The top level switch.<br><b>Off</b>: nothing appears anywhere.<br><b>Personal notes only</b>: private highlighting where enabled, no sharing anywhere.<br><b>Course controlled</b>: teachers choose per course, including collaborative brainstorming.';
$string['sitemodecourse'] = 'Course controlled';
$string['sitemodedisabled'] = 'Off';
$string['sitemodepersonal'] = 'Personal notes only';
$string['sitepersonalinfo'] = 'The site allows personal notes only, collaborative brainstorming is not available.';
$string['starttour'] = 'Start';
$string['statusactive'] = 'Collaborative mode active';
$string['statusexpired'] = 'Session closed';
$string['statuslocked'] = 'Session locked';
$string['stepactivation'] = 'Activation';
$string['stepactivation_desc'] = 'Switch the plugin on and choose where it appears.';
$string['stepadvanced'] = 'Advanced';
$string['stepadvanced_desc'] = 'Colours, themes and permissions.';
$string['stepcollaboration'] = 'Collaboration and safety';
$string['stepcollaboration_desc'] = 'Defaults, reactions, limits and notifications.';
$string['stepinsights'] = 'Heatmap and privacy';
$string['stepinsights_desc'] = 'Anonymity and data retention.';
$string['stepnumber'] = 'Step {$a->number}: {$a->title}';
$string['strugglingpassages'] = 'Top struggling passages';
$string['studyhub'] = 'Study hub';
$string['tabclass'] = 'Brainstorming';
$string['tabheatmap'] = 'Heatmap';
$string['tabmine'] = 'My notes';
$string['tabteaching'] = 'Teaching';
$string['tag'] = 'Tag';
$string['tag_concept'] = 'Key concept';
$string['tag_confused'] = 'Confused';
$string['tag_definition'] = 'Definition';
$string['tag_evidence'] = 'Evidence';
$string['tag_examfocus'] = 'Exam focus';
$string['tag_idea'] = 'Idea';
$string['tag_question'] = 'Question';
$string['tags'] = 'Tags';
$string['tasknotifyprompt'] = 'Notify students about a teacher prompt';
$string['taskretention'] = 'Annotator retention cleanup';
$string['teacherprompt'] = 'Teacher prompt';
$string['teachinglayerinfo'] = 'Only staff with the teaching notes permission see this layer. Students never do.';
$string['teachingnote'] = 'Teaching note';
$string['timeremaining'] = '{$a} remaining';
$string['toolbar'] = 'Annotation toolbar';
$string['totalannotators'] = 'Students';
$string['touractive'] = 'Show this tour to students';
$string['touractive_help'] = 'Inactive tours stay saved but students do not see them. Useful to prepare a tour before class.';
$string['tourintro'] = 'Introduction';
$string['tourname'] = 'Tour name';
$string['toursintro'] = 'A guided tour walks students through 3 to 15 key passages of this activity in a fixed order, with your hint at every stop. Tours can span several chapters or pages.';
$string['tourstep'] = 'Stop {$a->step} of {$a->total}';
$string['toursteps'] = 'Stops';
$string['toursteps_desc'] = 'Tick between {$a->min} and {$a->max} passages and number them in reading order. Only teacher prompts and approved shared notes can be stops, private notes never appear in a tour.';
$string['unanswered'] = 'Unanswered';
$string['unfeature'] = 'Remove from featured';
$string['unlocksession'] = 'Unlock session';
$string['unlockthread'] = 'Unlock thread';
$string['whocansee'] = 'Who can see this';
$string['windowend'] = 'Brainstorming closes';
$string['windowstart'] = 'Brainstorming opens';
$string['windowstart_help'] = 'Optional time window for live sessions. Before the start students take private notes only. After the end the shared layer becomes read only, which keeps the discussion as a record of the session.';
$string['wordlist'] = 'Words that need review';
$string['wordlist_desc'] = 'One word per line or separated by commas. Shared notes containing them go to the approval queue instead of being published. Private notes are never checked.';
$string['workshop'] = 'Brainstorming workshop';
$string['workshopintro'] = 'Synthesising {$a} shared notes and prompts from the readings of this course.';
$string['yourreply'] = 'Your reply';
