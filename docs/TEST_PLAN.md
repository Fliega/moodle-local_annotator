# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 5.0 to 5.3 with PHP 8.2 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `local/annotator` (from Moodle 5.1 on `public/local/annotator`), installed under *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- Chrome, Edge or Firefox, and a phone or the phone view of the browser with 390 pixels width

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php local/annotator/tests/real/seed.php --students=120 --notes=600 --password=choose-one
```

The script switches the site mode to *Course controlled* and creates one course. Delete the course and the people
`an_...` afterwards.

## Test data

| Data | Content |
|---|---|
| Course ANNO, "Close reading A & B" | *Collaborative brainstorming*, six separate groups, one named `Lab "B" & <i>co</i>` |
| "Long text" | 400 paragraphs, each with "(p<0.05, n<30)" |
| "Short text", "Arabic text" | two paragraphs, 30 paragraphs from right to left |
| Notes | 600 on the long page: 400 shared with the own group, 200 private, 600 replies, 200 reactions |
| Guided tour | "Five results, p<0.05" with five stops |
| `an_teacher` | teacher with editing rights |
| `an_tutor`, `an_nogroup` | non-editing teachers, one in the second group, one in no group |
| `an_s1` to `an_s120` | learners, names such as `<b>Ann</b>`, Łukasz, محمد and 王; `an_s50` and `an_s100` are in no group |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite local_annotator_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_quote_too_long` | no failures |
| JavaScript tests, in the folder of the plugin, Node.js 22.15 or later | `node --test 'tests/js/*.test.mjs'` | `fail 0` |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@local_annotator` | all scenarios pass |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 local/annotator` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit, JavaScript or browser test.

## Short round

- [ ] TP-01 Open "Short text" as `an_s7` and select "a few more words". The toolbar with the colours appears. A click on a
  colour marks the passage.
- [ ] TP-02 Select "(p<0.05, n<30)" and mark it. The whole passage is marked, also after a reload.
- [ ] TP-03 Open *Margin Studio*. Both notes are under *My notes*, with the full quote.
- [ ] TP-04 Write the note "Is n<30 enough?", save, reload. The text is complete.
- [ ] TP-05 Open "Long text" as `an_s5`. The page can be scrolled while the highlights appear.
- [ ] TP-06 *Brainstorming* shows notes of the own group only.
- [ ] TP-07 Reply to a note of the group. A double click on *Reply* saves one reply. (automatic)
- [ ] TP-08 Start the tour "Five results, p<0.05" and go through the five stops. Each one scrolls to its passage.
- [ ] TP-09 Open the study hub as `an_s7`. *Jump to passage* leads to the mark.
- [ ] TP-10 As `an_teacher`, open the workshop, add the column "A & B" and drag a card into it. It stays after a reload.
- [ ] TP-11 Open a quiz attempt. There is no *Margin Studio* button. (automatic)
- [ ] TP-12 Look at the drawer in dark mode and with 390 pixels width. All tabs can be reached.

## Reading and writing notes, as a learner

- [ ] TP-20 Mark a passage in "Arabic text". Mark and quote are complete and the note is written from right to left.
- [ ] TP-21 Change a private note to shared. `an_s13` of the same group sees it, `an_s8` of another group does not.
- [ ] TP-22 Set two notes with the same colour and search for "n<30" in the study hub. Both are found.
- [ ] TP-23 Export flashcards, Markdown and PDF. "p<0.05" is complete in all three. A quote in Arabic or Chinese is readable
  in the PDF. (automatic)
- [ ] TP-24 Delete a note with replies. It is gone for the others too.
- [ ] TP-25 At 390 pixels, open the course index and then the block drawer. The button "Margin Studio" is behind them, and every
  entry can be tapped. Close them and open the studio. (automatic)

- [ ] TP-26 Write half a note, press Escape, open an older note, then select the first passage again. The half note is there. The
  cross of the form throws it away. (automatic)
- [ ] TP-27 Begin a reply under *Brainstorming*, then mark a passage on the page. The reply is still in its field. (automatic)
- [ ] TP-28 Double-click a reaction. It is counted once and stays after a reload. (automatic)
- [ ] TP-29 Write a page with an emoji, 31 letters and a word, and mark the word. It is saved. (automatic)

## Text that changes after it was marked

Mark "(p<0.05, n<30)" and "a few more words" in "Short text" as `an_s7`, then edit the page as `an_teacher`.

- [ ] TP-30 Put a new paragraph in front. Both marks are still on their words.
- [ ] TP-31 Change the second passage to "a few more new words". The mark is still there, on the changed words.
- [ ] TP-32 Replace the whole text. No wrong passage is marked. The drawer keeps both notes and says "This passage was
  changed and could not be found on the page. Your note is safe."
- [ ] TP-33 Put the old text back. Both marks return.

## Teaching and moderation

- [ ] TP-40 As `an_teacher`, set *Annotator settings* to approval. A shared note of a learner waits under *Waiting for
  approval* and appears for the group after *Approve*.
- [ ] TP-41 Open the heatmap. Passages with fewer than three learners are not shown, and no names appear.
- [ ] TP-42 Lock the session. Learners read, but cannot add a shared note or a reply. Unlock it again.
- [ ] TP-43 Create a tour with the hint "Look at n<30". The hint is complete in the tour. (automatic)
- [ ] TP-44 Export the summary as CSV and JSON. Names and quotes are complete, `=1+1` in a note does not become a formula.
- [ ] TP-45 `an_tutor` sees the notes of the second group, `an_nogroup` only those of the teachers.

- [ ] TP-46 Create the group "A lunch table" without *Show group in dropdown menu for activities in group mode* and put `an_s2` and
  `an_s13` of different groups into it. A new shared note of `an_s2` reaches the own group only, and the heatmap does not offer the
  lunch table. (automatic)
- [ ] TP-47 Put a word on the word list and share "p<" followed by this word. The note waits for approval. (automatic)
- [ ] TP-48 Add a board column "Significant (p<0.05)", then rename it. The dialogue begins with the full name. (automatic)
- [ ] TP-49 In the heatmap, change the group twice, quickly, on a slow network. The figures belong to the group that is shown.
  (automatic)

## Refused access

- [ ] TP-50 As a learner, open `course_settings.php`, `tours.php` and `setup.php`. All refuse.
- [ ] TP-51 As a person outside of the course, open the study hub and the workshop. The enrolment page appears.
- [ ] TP-52 Call `local_annotator_get_thread` with a note of another group, with a private note and with the id 99999999. All
  refuse. The same holds for a teacher and a private note. (automatic)
- [ ] TP-53 Call `local_annotator_create_annotation` with a wrong session key and with a note of 100,000 characters. Both
  refuse, nothing is stored.

- [ ] TP-54 As `an_tutor`, call `local_annotator_get_heatmap` and the CSV export of the heatmap with a discussion of another group. Both
  refuse. (automatic, without the export)
- [ ] TP-55 Take a learner with a shared note out of the course, then reply to the note. The learner gets no message. (automatic)

## Failures

- [ ] TP-60 Write a note, end the session in a second tab, then save. A message appears, the text stays in the field and the
  page does not change to the login page. (automatic)
- [ ] TP-61 Empty the cache of the browser, open the page, switch the network off and save a reply. The message appears without a
  connection, the text stays, and it is saved after the network is back.
- [ ] TP-66 After TP-60, log in again in the second tab and save in the first one. The note is stored. Log in as somebody else instead:
  nothing is stored in the name of this person. (automatic)
- [ ] TP-67 Start a tour through two chapters of a book, delete the second chapter and press *Next* as `an_teacher`. The page does not
  reload again and again. (automatic)
- [ ] TP-62 Slow the network down to 8 seconds per request and click *Save changes* twice. One note is stored.
- [ ] TP-65 Slow the network down, save a note and at once edit another one. The second note stays open with its text. (automatic)
- [ ] TP-63 Mark a passage that is longer than the limit. A message names the limit.
- [ ] TP-64 Hide the activity while `an_s7` has it open. Saving is refused. The study hub neither shows nor
  counts the note. (automatic)

## Copies and deletion

- [ ] TP-70 Back up ANNO with user data and restore it twice as new courses. Each copy has all notes, replies, reactions, the
  tour with five stops and the columns of the board. (automatic)
- [ ] TP-74 Mark a passage in the second chapter of a book, delete the book and take it back from the recycle bin. The mark is on its
  chapter, and *Jump to passage* opens it. (automatic)
- [ ] TP-71 Export the personal data of `an_s5`. Notes, private notes and replies are complete.
- [ ] TP-72 Delete the personal data of `an_s5` in the course. The notes are gone, those of the others stay. (automatic)
- [ ] TP-73 Give `an_s2` and `an_s13` a new group, share a note there as `an_s2` and delete the group. The author, teachers of
  all groups and people who share another group with the author see the note. `an_s13` and `an_nogroup` do not.

## Real test

Use the data of the script with 120 learners.

1. Open "Long text" as `an_s5`, as `an_tutor` and as `an_teacher` with the performance panel of the browser. Goal: no
   block of the page over 200 ms while the highlights are drawn.
2. Let two learners of one group share and reply at the same time while the teacher moves cards on the board.
3. Go through TP-30 to TP-33 with the notes of step 2.
4. End the session and cut the network while a note is written. No text may be lost.

Figures from version 1.0.9, Moodle 5.3 with PostgreSQL, Chrome 156, on a laptop:

| What | Measured | Limit |
|---|---|---|
| Longest block of the page while 405 notes are drawn on 400 paragraphs | 66 ms, with version 1.0.8 it was 2.8 s | 200 ms |
| Study hub and workshop with 404 shared notes | 1.4 s and 2.5 s until the page is ready | 5 s |
| Backup and restore with 619 notes and 600 replies | 2.5 s and 3.9 s | 30 s |

## Tracing a problem

- No *Margin Studio* button: look at the site mode, *Annotator settings* of the course and the settings of the activity. The
  lowest tier wins.
- A mark is missing: the drawer says whether the passage was found. Compare the quote with the text of the page.
- Notes of others are missing: check groups, *think first* and the approval queue.
- Tables: `local_annotator_items` holds the notes, `local_annotator_replies` the replies.
- A report needs the versions of Moodle, plugin and browser, the theme, the type of activity, the group mode and the browser
  console.
