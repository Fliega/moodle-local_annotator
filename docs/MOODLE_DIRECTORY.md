# Listing for the Moodle plugins directory

## Name

Annotator & Brainstorming Studio: highlights and notes

## Short summary

Social annotation for Moodle 5.0 to 5.3: students highlight text in pages, books, lessons, forums and wikis, keep private notes or discuss a passage with their group. Teachers add prompts, reading tours and a heatmap.

## Description

A teacher assigns a chapter and opens a forum for questions. The posts say "in the third paragraph" or "the part about costs", and nobody finds the place. How closely the chapter was read, and where people got stuck, remains a guess.

With Annotator & Brainstorming Studio, the note sits on the sentence it is about. Students select text in a Moodle page, choose a colour and write. The teacher decides whether these notes stay personal or become a discussion.

### Reading and studying

- Five highlight colours with a meaning each, for example key concept, evidence or question
- Private notes with labels, which other users cannot read in the plugin, including teachers
- A study hub in each course that collects all highlights, with filters and a link back to the passage
- Export as flashcards for Anki and Quizlet, or as Cornell notes in Markdown or PDF
- Highlights that find their passage again after small edits to the text

### Discussing a text in class

- Teachers place a prompt on a passage. With "think first", students see the replies of others only after they have answered.
- Shared notes can be answered, and four reactions are available, such as "Same question".
- A guided tour leads through 3 to 15 passages in a fixed order, with a hint at each stop.
- The brainstorming workshop collects shared notes from several readings on a board, where they are sorted into themes.
- A heatmap shows which passages are marked often or cause confusion. It shows counts and no names.
- Shared notes can wait for approval, and a discussion can be limited to a time window.

### Off until you allow it

After installation, nothing appears in courses. Administrators choose for the site: off, personal notes only, or course controlled. Teachers then choose for their course and for single activities. Quizzes, the question bank and grading pages are always excluded.

By default, students can highlight, share, reply and export their own notes. Teachers and non-editing teachers can also write prompts, moderate and open the heatmap. The settings of a course are changed by editing teachers and managers. With separate groups, students see the shared notes of their own group and of teachers, unless the course allows sharing across groups.

### Privacy by configuration

Highlights, notes, replies and reactions are stored in the database of your Moodle site and are not sent to other services. The Moodle Privacy API covers export and deletion. Separate retention periods can be set for private, shared and teaching notes. By default, notes are kept until the course or the user is deleted.

Two settings deserve a decision before you start. Private highlights are counted in the heatmap by default, without names or note text, and this can be switched off. A passage appears in the heatmap only when at least three students have marked it, and you can change this number. Students can also be shown as "Classmate" to each other, while teachers always see the names on shared notes.

### From installation to the first reading

1. Install the plugin and complete the upgrade.
2. Open Site administration > Plugins > Local plugins > Annotator & Brainstorming Studio > Setup assistant. It has four steps and checks the configuration.
3. Set the site mode to Course controlled.
4. In a course, open More > Annotator settings and select Collaborative brainstorming or Personal notes only.
5. Open a page or book and select a sentence. The Margin Studio button opens the notes at the side.

### Where it works, and where it does not

Pages, books, lessons, forums, glossaries, wikis and the course page are included. Other types, such as assignment descriptions and folders, can be added in the settings.

- Text can be marked, but not images or embedded PDF files.
- Content that is loaded later by JavaScript, such as some H5P content, cannot be annotated.
- If a passage is rewritten completely, the note is kept and shown as not found.
- In the Moodle App, students can read their own notes, but cannot highlight.
- No other plugin is needed. It is tested on PostgreSQL and MariaDB.

## Tags

annotation, highlighting, social annotation, private notes, collaborative reading, brainstorming, flashcards, heatmap

## Links

- Source code: https://github.com/Fliega/moodle-local_annotator
- Documentation: https://github.com/Fliega/moodle-local_annotator#readme
- Issue tracker: https://github.com/Fliega/moodle-local_annotator/issues
