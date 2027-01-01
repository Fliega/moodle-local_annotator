<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Annotator. On a course page, the sentence The railway explains why the first town became the richer one is highlighted. The teacher asks: Does it? You answer first, then you see the answers of Tariq and Lena."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-local_annotator/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md"><img src="docs/images/button-reference.svg" width="176" alt="Settings and rights"></a>
</p>

In a forum this discussion would start with "on page 3, second paragraph, the bit about the railway". With Annotator it hangs on the
sentence itself. Select a passage in a Moodle page, book, lesson, forum, glossary or wiki, and write.

**Who can read what you write?**

| You write | It is read by |
|---|---|
| a private note | you, not even the teacher |
| a shared note or a reply | the course, or your group where groups are separate |
| an answer to a question with *think first* | others, once they have answered too |
| a teaching note | teaching staff |

Teachers see on a heatmap which passages are marked often, without names, and only from three learners on. Private highlights
are counted there too, without their text. An administrator can switch that off.

<details>
<summary><b>And in the exam?</b> Quizzes, the question bank and Safe Exam Browser pages are always excluded</summary>

<br>

The plugin works only on a fixed list of reading pages. Calls to its web services for quizzes are refused as well.

</details>

<details>
<summary><b>What if the text is edited later?</b> The note finds its passage again</summary>

<br>

That works when text was added before the passage, or the passage changed a little. When it was rewritten completely, the note is
kept and marked as not found.

</details>

<details>
<summary><b>What can I do with a lot of notes?</b> Learn from them, or sort them together</summary>

<br>

Learners have all their highlights of a course in one place and can take them away as flashcards (Anki, Quizlet) or Cornell
notes (Markdown, PDF). A class can sort shared notes from several readings into themes on a board, and a teacher can lead through a
text with a tour of 3 to 15 stops.

</details>

<details>
<summary><b>What cannot be marked</b>: images, embedded PDF files, and anything in the Moodle App</summary>

<br>

The same goes for content that a script adds after the page has loaded, such as some H5P. In the app, learners see their own
notes but cannot add any. A course reset keeps all notes. [All limits](docs/reference.md#known-limitations)

</details>

### Switch it on

For Moodle 5.0 to 5.3. Upload the [ZIP](https://github.com/Fliega/moodle-local_annotator/releases) under *Site administration >
Plugins > Install plugins*, or copy it to `local/annotator` (`public/local/annotator` from Moodle 5.1 on).

**It is off after the installation.** Set the site mode to *Course controlled* in the setup assistant. Each teacher then chooses
under *More > Annotator settings*: off, personal notes only, or *Collaborative brainstorming*.

## Quality

<details>
<summary>83 unit tests, and a page with 400 paragraphs, 619 notes and 600 replies. Not tried on Safari or with screen readers.</summary>

<br>

| What | How much (version 1.0.10, Moodle 5.3; the rows marked * were measured with 1.0.9) |
|---|---|
| Unit tests | 83 tests with 337 checks, PostgreSQL and MariaDB |
| Browser tests | 15 scenarios with 201 steps in Chrome |
| JavaScript tests | 54 tests, also with a server that refuses, hangs or has ended the login |
| Data * | 120 learners in six separate groups, 619 notes, 600 replies, a page with 400 paragraphs, backup and two restores |
| Roles * | learner, tutor with and without a group, teacher, administrator, outsider; also with ids of other people, a wrong session key and too long texts |
| Changed pages * | text added before a passage, a passage changed, the whole text replaced |
| Layout * | drawer in four widths, light and dark; hub, board and tours on a phone and a laptop |

Not tested: Safari, screen readers and the Moodle App. The figures do not replace a trial on your own site; the
[test plan](https://github.com/Fliega/moodle-local_annotator/blob/main/docs/TEST_PLAN.md) has the cases and the test data.

</details>

---

[Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | GPL v3 or later, by [Fliega](http://fliega.com), no warranty
