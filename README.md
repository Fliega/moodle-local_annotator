# Annotator & Brainstorming Studio for Moodle

**Close reading and class discussion on the text itself, with the teacher in control.**

![Moodle](https://img.shields.io/badge/Moodle-5.0%20%E2%80%93%205.3%20LTS-f98012)
![PHP](https://img.shields.io/badge/PHP-8.2%20%7C%208.3%20%7C%208.4-777bb4)
![License](https://img.shields.io/badge/license-GPL%20v3-blue)
![CI](https://github.com/Fliega/moodle-local_annotator/actions/workflows/ci.yml/badge.svg)

Students highlight passages in pages, books, lessons, forums and wikis, keep private study notes and, when the teacher opens it, discuss passages with the class right in the margin. Teachers see where a reading loses people, post prompts on the exact sentence that matters and pull the best thinking from several readings onto one synthesis board.

It is one local plugin for all supported content types. It is off until someone switches it on, and it never touches quizzes.

![Reading view with the Margin Studio](docs/screenshots/reading.png)

---

## Why this exists

Reading assignments are where many students quietly fall behind. Forums sit next to the text, not on it. The question "what did you not understand in chapter 3?" usually gets silence. And teachers rarely find out which paragraph lost the class until the exam does.

Annotator puts the conversation on the passage. It also gives teachers an anonymous picture of where students struggle while there is still time to react.

## Features

### For students
- **Highlight in five colours** with a meaning each (key concept, evidence, definition, question, exam focus). Admins can rename the meanings.
- **Private notes with labels** (`#midterm`, `#formel`). Nobody else ever sees them, teachers included.
- **Study hub** for each course: every highlight in one place, filtered by activity, colour, tag or search, with a jump back link that opens the page and scrolls to the passage.
- **Exports** as Anki/Quizlet flashcards (CSV) and Cornell notes (Markdown or PDF), generated on the server with no external service.
- **Highlights survive edits.** If a teacher rewords a paragraph, the highlight finds its passage again. If the passage is gone, the note stays listed and marked, never silently lost.

### For teachers
- **Teacher prompts** on a passage, with optional *think first* (Think-Pair-Share): replies stay hidden until each student has answered.
- **Shared notes, replies and academic reactions** (*Insightful*, *Same question*, *Great point*, *Needs evidence*). There is no "like" button.
- **Featured insights, approval before publishing, locking** of a thread or a whole session.
- **Time windows** for live seminars. Before the start notes stay private; after the end the discussion is kept as a read only record.
- **Heatmap lens** over the reading: shading by engagement or confusion, a ranked list of struggling passages and a "post a prompt here" button. The counts are anonymous and have a minimum group size.
- **Guided reading tours**: 3 to 15 stops through a long text, across book chapters, with a hint at each stop.
- **Synthesis board**: shared notes from several readings sorted into themes by drag and drop, with full keyboard support. Export as CSV or JSON.
- **Teaching layer**: notes for co-teachers and TAs that students never see.

![Synthesis board](docs/screenshots/board.png)

### For admins
- **A guided setup** in four steps with live health checks: what is configured, what needs attention, what comes next.
- **Off by default**, and every tier can only narrow what the tier above allows.
- **Built for scale**: MUC caching, a fixed number of queries per page, ad hoc tasks for mass notifications, a sliding window rate limiter and batched cleanup.

![Setup assistant](docs/screenshots/setup.png)

## Use cases

- **Flipped classroom**: students annotate before class. The teacher opens the heatmap ten minutes before the session and starts with the passage that confused the most people.
- **Seminar reading groups**: a time windowed brainstorming session per group, locked at the end and exported for grading participation.
- **Language and law courses**: close reading of a text with teacher prompts on key clauses and a guided tour through the argument.
- **Large lecture courses**: private highlighting only, so students get a personal study notebook with flashcard export and no moderation overhead.
- **Co-teaching**: the teaching layer collects "clarify this on Tuesday" notes directly on the course material.

## Governance: four tiers

Every page view and every API call goes through the same cascade. A lower tier can narrow what is allowed, never widen it.

| Tier | Who | What |
|---|---|---|
| 1. Site | Admin | Off, personal notes only, or course controlled. Choose the content types. Guard rails: limits, word list, rate limit, retention, anonymity threshold. |
| 2. Course | Editing teacher | Off, personal, or collaborative. Think first, approval, cross group sharing, board access, lock, time window. |
| 3. Activity | Editing teacher | Inherit, off, personal, collaborative, set in the activity settings form. |
| 4. Roles | Admin, teacher | Nine capabilities that can be overridden per role, course or activity. |

**Exam safety.** The layer uses an allow list of reading page types. Quiz pages, the question bank, grading screens, administration, user pages and the Safe Exam Browser `secure` layout are never eligible. Quiz and question bank modules are also refused by name in every external function, so a future page type cannot slip through.

![Heatmap lens](docs/screenshots/heatmap.png)

## Requirements

- Moodle 5.0 up to 5.3 LTS (CI matrix: 5.0, 5.1, 5.2 and 5.3)
- PHP 8.2 or later
- PostgreSQL, MariaDB or MySQL
- No extra PHP extensions. PDF export uses the TCPDF library that ships with Moodle.

## Installation

1. Copy the folder to `public/local/annotator` (Moodle 5.1 and later) or `local/annotator` (Moodle 5.0).
2. Visit *Site administration > Notifications* and confirm the upgrade.
3. Open *Site administration > Plugins > Local plugins > Annotator & Brainstorming Studio > Setup assistant*.

Or install the ZIP through *Site administration > Plugins > Install plugins*.

### Quick start

1. **Step 1, Activation**: set *Site mode* to *Course controlled*. Keep the course default on *Off* if you want teachers to opt in.
2. **Step 2, Collaboration and safety**: review think first, approval, the rate limit and notifications.
3. **Step 3, Heatmap and privacy**: keep the anonymity threshold at 3 or more and choose retention periods.
4. In a course: *More > Annotator settings*, choose *Collaborative brainstorming*, save.
5. Open any page. The **Margin Studio** button appears at the bottom right. Select text and the toolbar appears.

### Uninstalling

Use *Site administration > Plugins > Plugins overview > Uninstall*. All tables, settings, caches and tasks are removed. To pause the plugin without losing data, set the site mode to *Off*.

## Capabilities

| Capability | Default roles | Purpose |
|---|---|---|
| `local/annotator:highlight` | student, teacher, editingteacher, manager | Highlight and take private notes |
| `local/annotator:share` | student, teacher, editingteacher, manager | Share notes with the class or group |
| `local/annotator:reply` | student, teacher, editingteacher, manager | Reply and react |
| `local/annotator:createprompts` | teacher, editingteacher, manager | Prompts, tours, synthesis board |
| `local/annotator:teachernotes` | teacher, editingteacher, manager | Staff only teaching layer |
| `local/annotator:viewheatmap` | teacher, editingteacher, manager | Anonymous heatmap |
| `local/annotator:moderate` | teacher, editingteacher, manager | Approve, hide, feature, lock |
| `local/annotator:manage` | editingteacher, manager | Course and activity settings |
| `local/annotator:export` | student, teacher, editingteacher, manager | Study and workshop exports |

## Web services

Thirteen AJAX functions under `local_annotator_*` serve the reading layer and the board. They all:

- require a logged in session and run `validate_context()`,
- go through the exam guard and the full policy cascade again, whatever the browser claims,
- validate every parameter with the strictest type and treat notes as plain text, never as HTML,
- enforce group isolation, *think first* and restricted sub pages (hidden chapters, Q&A discussions) on the server, so hidden content never reaches the browser.

No web service user or token is created. The plugin does not talk to external systems and nothing outside Moodle needs access, so the API stays session only, which keeps the attack surface small. If an integration needs access later, the functions can be added to a custom service in the usual way.

## Privacy

- Full Privacy API: export and deletion per user and per context, including replies and reactions on other people's notes.
- Teaching artefacts such as tours, board columns and settings are kept on deletion requests, with the user reference removed.
- The heatmap shows counts only. Passages and page totals below the anonymity threshold are left out, and teachers limited to their own groups only get figures about these groups. Counting private highlights is an admin setting.
- Retention periods for private, shared and staff notes are applied by a nightly task with a time budget.

## Backup and restore

Course backups include the course setting and the synthesis board. Activity backups include the activity setting and tours, plus annotations, replies and reactions when user data is included. On restore, chapter, page and discussion references are mapped to the new ids.

## Accessibility

- Every action works with the keyboard: `Alt+Shift+A` opens the selection toolbar, `Alt+Shift+M` toggles the Margin Studio, tabs use arrow keys, and board cards have a "Move to" menu as the alternative to drag and drop.
- Screen reader announcements for saves, moves and approvals. Highlights are labelled and focusable.
- Hotspots carry a text badge, not colour alone. Respects reduced motion and uses the theme's own colours.

## Moodle App

The app gets a **Study notes** tab in each course with the student's highlights and notes. Highlighting inside the app is on the roadmap, because the app renders activity content with its own components.

## Known limitations

- Highlights cover text, not images, formulas rendered as images, or embedded PDFs.
- Content that is rebuilt by JavaScript after the page loads (some H5P content, for example) is not annotated.
- If a passage is rewritten completely, the highlight shows as "could not be found". It is kept, not moved to another passage.
- Themes with a very different page structure may need a container selector in Step 4 of the setup.

## Roadmap

- Highlighting inside the Moodle App for pages and books
- PDF annotation for File resources, using a bundled local viewer
- Report builder datasources for participation analytics
- Assignment rubric criterion "quality of annotation" via an optional companion plugin
- Sharing a synthesis board between courses of a programme
- Live updates on the board through Moodle's real time API where it is available

## Development

```bash
# Inside your Moodle root (or public/ on 5.1+)
npx grunt amd --root=local/annotator
vendor/bin/phpunit --testsuite local_annotator_testsuite
php admin/tool/behat/cli/run.php --tags=@local_annotator
```

CI runs `moodle-plugin-ci` against 5.0, 5.1, 5.2 and 5.3 on PostgreSQL and MariaDB: phplint, phpcs, phpdoc, validate, savepoints, mustache, grunt, PHPUnit and Behat.

## License

GNU GPL v3 or later. See [LICENSE](https://www.gnu.org/licenses/gpl-3.0.html).

Copyright 2026 [Fliega](https://github.com/Fliega).

Use at your own risk.
