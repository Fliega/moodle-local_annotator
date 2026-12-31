# Listing for the Moodle Marketplace

## Name

Annotator & Brainstorming Studio: highlights and notes

## Short summary

Social annotation for Moodle 5.0 to 5.3: students highlight text in pages, books, lessons, forums and wikis, keep private notes or discuss a passage with their group. Teachers add questions, reading tours and a heatmap.

## Description

"I don't understand the bit on page 3, in the second paragraph, about the railway." A post like this is in every reading forum. Three people answer, two of them mean another paragraph, and the text itself is in a different window.

With Annotator the question sits on the sentence. Students select a passage in a Moodle page or book, choose a colour and write their note beside it. They can keep it to themselves or share it with the course. It is a plugin for courses in which people really have to read: history, law, literature, or a long lab manual.

**Who sees what I write?**

This is the first thing students will ask. A private note is for its author only. The teacher cannot open it either. A shared note is seen by the course, or by the own group if the course has separate groups. The other students can also be shown as "Classmate" instead of by name; teachers always see the names on shared notes.

**A chapter for Thursday**

You assign a chapter of six pages about the first railways. On one sentence, "The line paid for itself within four years", you place a question: who paid, and who earned? You switch on "think first".

The first student writes an answer. The second one opens the page and sees your question, but no answers yet. Only after writing something of their own do they see what the others think. So on Thursday you have 25 answers instead of one answer and 24 times "I agree".

Before the lesson you open the heatmap. It shows which passages were marked most often, without names, and only where at least three students marked something. If half the class has marked the paragraph about bonds, you know where to begin.

**After the reading**

Each student has a study hub in the course with all their highlights. They can take them along as flashcards for Anki or Quizlet, or as Cornell notes in a PDF. A class can also sort shared notes from several texts on a board, for example into open questions and counter-arguments. For a difficult text you can make a tour that leads through 3 to 15 passages in your order.

**What about exams?**

Quizzes, the question bank and pages shown in Safe Exam Browser are always left out. You do not have to set anything for that.

**It is quiet after the installation**

Nothing changes in any course until you allow it. Open Site administration > Plugins > Local plugins > Annotator & Brainstorming Studio > Setup assistant and set the site mode to "Course controlled". Then each teacher decides under More > Annotator settings: off, personal notes only, or collaborative. Moodle 5.0 is the oldest version it runs on. You do not need any other plugin.

**What cannot be marked**

Pictures, embedded PDF files, and content that a script adds later, such as some H5P. If you change a text, the notes usually find their passage again. If you rewrite the passage completely, the note is kept and shown as not found. In the Moodle App students can read their own notes, but not mark anything. I have not tried Safari or a screen reader yet.

**Before you tell the students "nobody sees it"**

Private highlights are counted in the heatmap, as a number, without the note and without a name. If you would rather not have that, an administrator can switch it off.

Notes stay in the database of your Moodle until the course or the account is deleted, or until a retention period you set has passed. Resetting a course does not remove them. The Privacy API exports and deletes them, and no text goes to another service.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Annotator. On a course page, the sentence The railway explains why the first town became the richer one is highlighted. The teacher asks: Does it? You answer first, then you see the answers of Tariq and Lena.
2. A learner has selected a sentence on a Moodle page. A small box offers five colours, labels such as Key concept, Question and Confused, and the choice between a private note and sharing it.
3. The page with its highlights, and beside it the shared notes: the teacher asks a question about one sentence, two learners have answered, and there is a field for a reply.
4. The heatmap for teachers: the passage that most learners marked as confusing is red, with 14 highlights and 12 confused flags. Only counts are shown, no names.
5. The brainstorming workshop of the course: shared notes sorted into columns such as Key takeaways, Counter-arguments and Open questions.
6. The study hub of a learner: all own highlights and notes of the course with search, filters, a link back to each passage, and downloads as flashcards or Cornell notes.

## Tags

annotation, highlighting, social annotation, private notes, collaborative reading, brainstorming, flashcards, heatmap

## Links

- Source code: https://github.com/Fliega/moodle-local_annotator
- Documentation: https://github.com/Fliega/moodle-local_annotator#readme
- Issue tracker: https://github.com/Fliega/moodle-local_annotator/issues
