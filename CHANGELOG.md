# Changelog

Maintained by [Fliega](http://fliega.com).

## 1.0.10 (2027-01-01)

- Fixed: groups that are only for messages separated people like other groups. A shared note could be filed under such a group: its
  members read it, the own group did not. Stored notes of this kind are shown to the right people now.
- Fixed: a tutor could call up the heatmap of a forum discussion of another group.
- Fixed: authors who had left the course, or could no longer open the activity, still got replies by message. Prompts are no longer
  announced when the shared layer was switched off before the messages are sent.
- Fixed: an activity that came back from the recycle bin, or was copied alone, had its notes on the old chapters and discussions, where
  nobody could see them, and links to the deleted activity.
- Fixed: when the author of a note was missing in a restored course, the replies to it appeared below another note.
- Fixed: a passage next to an emoji could not be saved in some places.
- Fixed: the word list for approval did not see words after a "<".
- Fixed: the name of a board column or a tour with a "<", such as "p<0.05", was refused or cut, and the dialogue for renaming a column was
  empty. The dialogue stays open until the name is stored.
- Fixed: the study hub counted notes of hidden activities, and pages could be empty. A search for "0" listed all notes.
- Without a connection, or after the session has ended, a message says so in plain words, and the typed text stays. After a new login in
  another tab, saving goes on in the open page.
- A half-written note is there again after Escape, or after another note was opened. A half-written reply stays when the list changes.
- A double click on a reaction took it back at once. A reply was sent twice when the thread could not be loaded after the first time.
- After sharing a note, the drawer shows the list that contains it.
- The heatmap showed the figures of an earlier group when its answer came last. A tour to a chapter that no longer exists reloaded the
  page again and again.
- Privacy: the export of personal data names the group of a shared note.

## 1.0.9 (2026-12-26)

- Fixed: passages, notes and hints of a tour with a "<", such as "p<0.05", could not be saved or were cut. The drawer of
  a page with such a note stayed empty.
- Fixed: a note or reply was lost when saving failed, for example after the session had ended. The page was replaced by the
  login page. The text now stays in its field and a message says why it was not saved.
- Fixed: a note that was started while another one was saved was closed and lost.
- Fixed: a double click could save a highlight or a reply twice.
- Long pages with many highlights stay usable while the highlights are drawn. A page with 400 paragraphs and 400 notes was
  blocked for almost three seconds.
- The PDF of the study hub shows Arabic, Chinese and other scripts instead of question marks.
- A passage that is too long is refused with a clear message.
- On phones, the button "Margin Studio" lies below the open course index and the open block drawer. It covered their entries.

## 1.0.8 (2026-12-25)

- Fixed: the workshop page ended with an error on Moodle 5.3 with debugging switched on.
- Fixed: the synthesis board got its default columns twice when several people opened it at the same moment.
- Fixed: the export for Anki ended with an error when there were no notes.
- Privacy: the export of personal data includes the settings, board columns and card positions a person changed last.
- Names with characters such as `&` are shown correctly, and names of board columns are shown as text in messages.
- Layout: the tabs of the drawer keep their height with many notes, icon buttons are larger, and the launcher leaves the help
  button of the theme, the sticky footer and open drawers free.

## 1.0.7 (2026-12-23)

Security and privacy fixes. Updating is recommended for every site that uses the collaborative mode.

- Fixed: the reading layer never appeared on activity pages such as pages, books and forums, only on the
  course page.
- Separate groups now also apply to activities without a group mode of their own, such as pages and
  books: they follow the group mode of the course. Notes in these activities used to be visible to
  all groups.
- Replies to a prompt follow the group rules too: with separate groups and without cross group
  sharing, users read their own replies and those of staff and of their groups. Counts, the approval
  queue, moderation and notifications use the same rule.
- Notes that lost their group, or whose author has none, are no longer shown to all groups.
- A note hidden by a moderator stays hidden when its author takes it back and shares it again.
  Approval, word list and rate limit also apply when a private note is shared or a shared text is
  changed.
- Think first is enforced on the board and for single threads, not only on the page.
- The approval queue lists only notes and replies the moderator may see.
- Heatmap figures, hotspots and the heatmap export are limited to the teacher's own groups where
  group access is limited. Page totals follow the anonymity threshold.
- Locking a course that uses the site defaults keeps approval and think first switched on. An activity
  that follows the course can be locked on its own.
- Guided tours leave out stops the reader may not see.
- Notes and prompts on hidden book chapters, in Q&A discussions before the first own answer, in
  discussions and wikis of others and in restricted course sections are only shown to people who can
  open that page.
- Prompts, shared notes and teaching notes can only be edited while the author still holds the
  matching capability. Private highlights have a rate limit of their own.
- Restore checks links and choices in the backup file. The privacy export finds people who only
  arranged board cards.
- Fixed: the text before and after a quote lost its outer space, which made finding a passage again
  less precise.

## 1.0.6 (2026-12-11)

- Fixed: dragged board cards stayed greyed out and their new position was not saved. The card
  is now placed on drop, with a position marker while dragging, so the browser always completes
  the drag. The move endpoint no longer validates two contexts in one request.
- "Drop a card here" is a hint, not a control: it only shows in empty columns and while dragging.
- Moves update the column counters and show a confirmation toast.

## 1.0.5 (2026-12-11)

- Fixed: editing a note failed with "Invalid parameter value" and "Share" did nothing. Optional
  parameters of `local_annotator_update_annotation` shifted position when some were omitted;
  they now default to null so every value stays in its own field.
- Share, save, delete and quick highlights show a confirmation toast. Own shared notes carry a
  "Shared" badge.

## 1.0.4 (2026-12-11)

- Supported versions are now Moodle 5.0 to 5.3 LTS. Moodle 4.5 is no longer supported.
- Removed the Bootstrap fallback rules that were only needed on 4.5.
- JavaScript build files now ship with source maps, in the same layout as `grunt amd`.

## 1.0.3 (2026-12-11)

- Front end uses Bootstrap 5.3 classes only: removed `badge-*`, `custom-select` and `sr-only`,
  replaced `text-muted` with `text-body-secondary` and badge colours with `text-bg-*`.
- CSS reads only `--bs-*` custom properties. Scoped fallbacks keep the same look on Moodle 4.5.

## 1.0.2 (2026-12-11)

- Upgrade fix: the default change failed on `blockkey` because Moodle cannot alter a column that
  belongs to an index. The step now drops the `(contextid, blockkey)` index, changes the defaults of
  all five fields and recreates the index. It also completes cleanly after the failed 1.0.1 attempt.

## 1.0.1 (2026-12-11)

- Database: removed the empty string default from the NOT NULL fields tag, labels, quoteprefix,
  quotesuffix and blockkey of local_annotator_items. The upgrade step changes existing installs.

## 1.0.0 (2026-12-11)

First public release.

- Four tier governance: site, course, activity, capabilities. Off by default.
- Hard exclusion of quizzes, question bank, grading and admin pages.
- Text anchoring that survives edits, with orphan detection.
- Margin Studio drawer: private notes, shared brainstorming, staff teaching layer, heatmap.
- Teacher prompts with Think-Pair-Share (blind first), reactions, featured insights, moderation queue.
- Guided reading tours across chapters and pages.
- Cross activity synthesis board with keyboard accessible drag and drop.
- Study hub with filters and jump back links; Anki CSV, Cornell Markdown and PDF exports.
- Workshop summary (CSV, JSON) and heatmap (CSV) exports.
- Privacy API, backup and restore, retention cleanup task, Moodle App study notes tab.
