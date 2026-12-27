# Annotator & Brainstorming Studio for Moodle

A local plugin for highlighting, private notes and discussion directly on the text of Moodle pages, books, lessons,
forums, glossaries and wikis.

[![CI](https://github.com/Fliega/moodle-local_annotator/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-local_annotator/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-local_annotator?include_prereleases&label=release)](https://github.com/Fliega/moodle-local_annotator/releases)
![Moodle 5.0 to 5.3](https://img.shields.io/badge/Moodle-5.0%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Installation](#installation) ·
[Governance](#governance) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Course page with highlights and the Margin Studio drawer](docs/screenshots/reading.png)

## Overview

Discussions about a reading usually take place in a forum, separate from the text. Annotator places notes, questions and
replies on the passage they refer to. Learners keep private study notes and, where the teacher allows it, discuss passages
with the course or their group. Teachers can post prompts on a passage and see which passages are marked often.

One plugin covers all supported content types. It is switched off after the installation. Administrators and teachers
decide for the site, the course and the activity whether it is available, and in which mode. Quizzes and the question bank
are always excluded.

## Features

### Learners

- Highlights in five colours with a meaning each; administrators can rename the meanings
- Private notes with labels, which other users, including teachers, cannot read
- Study hub for each course with all highlights, filters by activity, colour, label and text, and links back to the
  passage
- Export as flashcards for Anki and Quizlet (CSV) and as Cornell notes (Markdown or PDF), created on the server
- Highlights that are found again after a text was edited; when a passage no longer exists, the note is kept and marked

### Teachers

- Prompts on a passage, optionally with *think first*: replies stay hidden until a learner has answered
- Shared notes, replies and four reactions: Insightful, Same question, Great point, Needs evidence
- Featured notes, approval before publication, and locking of a thread or a session
- Time windows: notes stay private before the start, and the discussion is read-only after the end
- Heatmap of engagement or confusion with a ranked list of passages, without names
- Guided reading tours with 3 to 15 stops and a hint at each stop, also across book chapters
- Synthesis board that sorts shared notes from several readings into themes, with export as CSV or JSON
- Teaching notes that only teaching staff can see

### Administrators

- Setup assistant in four steps with checks of the configuration
- Limits for note length and number of notes, a word list, retention periods and an anonymity threshold
- Cached policies, background tasks for notifications, and nightly cleanup

## Screenshots

The images are mockups with example data. They show the layout of the pages.

**Synthesis board**

![Synthesis board with notes sorted into columns](docs/screenshots/board.png)

**Heatmap of a reading**

![Text with shaded passages and the ranked list of passages](docs/screenshots/heatmap.png)

**Study hub**

![Study hub with the highlights of a course](docs/screenshots/studyhub.png)

**Setup assistant**

![Setup assistant with the four steps and configuration checks](docs/screenshots/setup.png)

## Compatibility

| | |
| --- | --- |
| Component | `local_annotator` |
| Install path | `local/annotator` |
| Moodle | 5.0 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested), MySQL |
| Release | 1.0.9 (stable) |
| Dependencies | None |

PDF export uses the TCPDF library that is part of Moodle. No additional PHP extensions are needed.

## Quality

| What | How much, version 1.0.9 |
| --- | --- |
| Unit tests | 54 tests with 204 checks, on Moodle 5.3 with PostgreSQL and MariaDB |
| Browser tests | 11 scenarios with 112 steps in Chrome on Moodle 5.3 |
| Data | 120 learners in six separate groups, 619 notes, 600 replies, a page with 400 paragraphs, backup and two restores |
| Roles | learner, two non-editing teachers with and without a group, teacher, administrator and a person outside of the course, also with ids of other people, a wrong session key and too long texts |
| Changed pages | text added before a passage, a passage changed, the whole text replaced |
| Layout | drawer in four widths, light and dark; hub, board and tours on a phone and a laptop |

Not tested: Safari, screen readers and the Moodle App. The figures do not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-local_annotator/blob/main/docs/TEST_PLAN.md) describes the cases, the test data and the
measured figures.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-local_annotator/releases) and upload it
   under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to `local/annotator`
   (`public/local/annotator` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.
3. Open *Site administration > Plugins > Local plugins > Annotator & Brainstorming Studio > Setup assistant*.

When the plugin is uninstalled, its tables, settings, caches and tasks are removed. To pause it without losing data, set
the site mode to *Off*.

## Quick start

1. In step 1 of the setup assistant, set *Site mode* to *Course controlled*. With the course default *Off*, teachers
   decide for their own courses.
2. In step 2, check approval, *think first*, the rate limit and notifications.
3. In step 3, check the anonymity threshold and the retention periods.
4. In a course, open *More > Annotator settings* and select *Collaborative brainstorming*.
5. Open a page of the course. Selecting text opens the toolbar, and the *Margin Studio* button opens the drawer.

## Configuration

| Setting | Default | Purpose |
| --- | --- | --- |
| Site mode | Off | Off, personal notes only, or course controlled |
| Default for courses | Off | Mode of courses until a teacher changes it |
| Content types | Page, book, lesson, forum, glossary, wiki, course page | Further types can be enabled, such as assignment descriptions and folders |
| Rate limit | 30 | Shared notes, replies and prompts per user and minute; teachers are exempt |
| Maximum length of quotes and notes | 2,000 and 5,000 characters | Limits per highlight |
| Words that need review | Empty | Shared notes with these words go to the approval queue |
| Show author names | On | When off, learners see "Classmate" instead of names; teachers always see names |
| Notifications | On | Messages about replies and teacher prompts |
| Count private highlights in the heatmap | On | Private highlights are counted without names or note text |
| Anonymity threshold | 3 | Minimum number of learners per passage in the heatmap |
| Retention periods | Unlimited | Separate periods for private, shared and teaching notes |

If a theme has a very different page structure, the reading area can be set with a selector in step 4.

## Governance

Every page view and every web service call applies the same four tiers. A lower tier can restrict what a higher tier
allows, but not extend it.

| Tier | Role | Options |
| --- | --- | --- |
| Site | Administrator | Mode, content types, limits, word list, retention, anonymity threshold |
| Course | Editing teacher | Off, personal or collaborative; think first, approval, sharing across groups, board access, lock, time window |
| Activity | Editing teacher | Inherit, off, personal or collaborative, in the activity settings |
| Permissions | Administrator, teacher | Nine capabilities that can be changed per role, course or activity |

The plugin works only on a fixed list of page types that contain reading content. Quiz pages, the question bank, grading
pages, administration and user pages, and the `secure` layout used with Safe Exam Browser are excluded. Web service calls
for quiz and question bank modules are refused as well.

## Capabilities

| Capability | Default roles | Purpose |
| --- | --- | --- |
| `local/annotator:highlight` | Student, teachers, manager | Highlight and take private notes |
| `local/annotator:share` | Student, teachers, manager | Share notes with the course or group |
| `local/annotator:reply` | Student, teachers, manager | Reply and react |
| `local/annotator:createprompts` | Teachers, manager | Prompts, tours and synthesis board |
| `local/annotator:teachernotes` | Teachers, manager | Teaching notes for staff |
| `local/annotator:viewheatmap` | Teachers, manager | Heatmap |
| `local/annotator:moderate` | Teachers, manager | Approve, hide, feature and lock |
| `local/annotator:manage` | Editing teacher, manager | Course and activity settings |
| `local/annotator:export` | Student, teachers, manager | Exports of notes and workshop results |

## Web services

Thirteen AJAX functions named `local_annotator_*` serve the reading pages and the board. They require a logged-in session.
Each call validates the context and applies the exclusions, the four tiers, group rules, *think first* and the visibility
of subpages such as hidden book chapters. Notes are treated as plain text. No web service user or token is created, and the
plugin does not connect to external systems.

## Security and privacy

- The Privacy API is implemented for export and deletion, including replies and reactions to notes of other people. Tours,
  board columns and settings are kept, without the reference to the user.
- The heatmap shows counts only. Passages and page totals below the anonymity threshold are left out. Teachers limited to
  their own groups see figures for these groups only.
- By default, private highlights are included in the heatmap counts. This can be switched off.
- Retention periods for private, shared and teaching notes are applied by a nightly task.

## Backup and restore

Course backups contain the course settings and the synthesis board. Activity backups contain the activity settings and
tours and, when user data is included, notes, replies and reactions. Chapter, page and discussion references are mapped to
the new ids on restore.

## Accessibility

- `Alt+Shift+A` opens the toolbar for the selected text, and `Alt+Shift+M` opens or closes the Margin Studio.
- Tabs work with the arrow keys. Board cards have a *Move to* menu as an alternative to drag and drop.
- Changes are announced to screen readers. Highlights are labelled and can receive the keyboard focus.
- Heatmap passages carry a text label in addition to the colour. The reduced motion setting is respected.

## Known limitations

- Highlights apply to text, not to images, formulas shown as images or embedded PDF files.
- Content that JavaScript creates after the page has loaded, such as some H5P content, cannot be annotated.
- When a passage is rewritten completely, the highlight is shown as not found and is not moved to another passage.
- In the Moodle App, a *Study notes* tab shows the learner's own highlights and notes. Highlighting in the app is not
  available.
- A course reset keeps all highlights, notes and prompts. To remove them, set retention periods (for the whole site), delete the
  activity, or delete them one by one: authors their own, moderators the shared ones.

## Roadmap

- Highlighting in the Moodle App for pages and books
- PDF annotation for File resources with a bundled viewer
- Report builder data sources for participation
- Rubric criterion for annotations in assignments, through an optional companion plugin
- Sharing a synthesis board between courses
- Live updates of the board through the real-time API of Moodle where it is available

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
