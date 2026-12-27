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

namespace local_annotator\local\export;

use local_annotator\local\collaboration\notifier;
use stdClass;

/**
 * Builds the export files. All formats are generated locally, no external service is used,
 * which matters for exam networks without internet access.
 *
 * Formats:
 *  - Anki / Quizlet CSV: front = quote, back = note, third column = tags. Both tools import it.
 *  - Cornell notes in Markdown and PDF: cues (tags and labels) beside notes, per activity, with
 *    an empty summary area for the student, which is the part of the method that matters.
 *  - Workshop summary CSV / JSON for teachers: prompts and shared notes with reactions, replies
 *    and their place on the synthesis board.
 *  - Heatmap CSV: the anonymous aggregates of one page.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class study_exporter {
    /** @var string Letters that the usual font for PDF files does not have. */
    private const OTHER_SCRIPTS = '/[\p{Arabic}\p{Thaana}\p{Gujarati}\p{Oriya}\p{Tamil}\p{Sinhala}\p{Thai}\p{Ethiopic}]/u';

    /**
     * Constructor.
     *
     * @param stdClass $course
     */
    public function __construct(
        /** @var stdClass Course to export. */
        private readonly stdClass $course,
    ) {
    }

    /**
     * Sends an Anki compatible CSV.
     *
     * @param stdClass[] $items
     */
    public function anki(array $items): void {
        $rows = [];
        foreach ($items as $item) {
            $tags = array_filter(array_merge([$item->tag], explode(' ', (string)$item->labels)));
            $back = trim((string)$item->notebody) !== '' ? $item->notebody : get_string('ankinonote', 'local_annotator');
            $rows[] = [$item->quoteexact, $back, implode(' ', $tags)];
        }
        $this->send_csv('anki', $rows, false);
    }

    /**
     * Sends Cornell notes as Markdown.
     *
     * @param stdClass[] $items
     */
    public function markdown(array $items): void {
        $md = '# ' . get_string('cornelltitle', 'local_annotator', $this->course_name()) . "\n\n";
        $md .= '_' . userdate(time()) . "_\n\n";
        foreach ($this->group_by_activity($items) as $group) {
            $md .= '## ' . $group['name'] . "\n\n";
            $md .= '| ' . get_string('cornellcues', 'local_annotator') . ' | ' . get_string('cornellnotes', 'local_annotator')
                . " |\n|---|---|\n";
            foreach ($group['items'] as $item) {
                $cues = $this->cues($item);
                $note = '> ' . $this->md_cell($item->quoteexact);
                if (trim((string)$item->notebody) !== '') {
                    $note .= '<br>' . $this->md_cell($item->notebody);
                }
                $note .= ' [↗](' . notifier::item_url($item)->out(false) . ')';
                $md .= '| ' . $this->md_cell($cues) . ' | ' . $note . " |\n";
            }
            $md .= "\n**" . get_string('cornellsummary', 'local_annotator') . "**\n\n"
                . '_' . get_string('cornellsummaryhint', 'local_annotator') . "_\n\n---\n\n";
        }
        $this->send('cornell.md', 'text/markdown', $md);
    }

    /**
     * Sends Cornell notes as PDF, built with the TCPDF library shipped with Moodle.
     *
     * @param stdClass[] $items
     */
    public function pdf(array $items): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        $pdf->SetTitle(get_string('cornelltitle', 'local_annotator', $this->course_name()));
        $pdf->SetCreator('Moodle local_annotator');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(true);
        $pdf->SetMargins(15, 15, 15);
        $html = '<h1 style="font-size:16pt">' . s(get_string(
            'cornelltitle',
            'local_annotator',
            $this->course_name()
        )) . '</h1>';
        foreach ($this->group_by_activity($items) as $group) {
            $html .= '<h2 style="font-size:12pt;color:#0f6cbf">' . s($group['name']) . '</h2>';
            $html .= '<table cellpadding="4" border="0.3" style="border-color:#cccccc"><tr style="background-color:#f2f2f2">'
                . '<th width="28%"><b>' . s(get_string('cornellcues', 'local_annotator')) . '</b></th>'
                . '<th width="72%"><b>' . s(get_string('cornellnotes', 'local_annotator')) . '</b></th></tr>';
            foreach ($group['items'] as $item) {
                $html .= '<tr nobr="true"><td width="28%">' . s($this->cues($item)) . '</td><td width="72%"><i>“'
                    . s($item->quoteexact) . '”</i>';
                if (trim((string)$item->notebody) !== '') {
                    $html .= '<br>' . nl2br(s($item->notebody));
                }
                $html .= '</td></tr>';
            }
            $html .= '</table><p><b>' . s(get_string('cornellsummary', 'local_annotator')) . '</b></p>'
                . '<table cellpadding="20" border="0.3"><tr><td> </td></tr></table><br>';
        }
        $html = self::printable($html);
        $pdf->SetFont(self::pdf_font($pdf, $html), '', 10);
        $pdf->AddPage();
        $pdf->writeHTML($html);
        $pdf->Output(clean_filename($this->filename('cornell') . '.pdf'), 'D');
        exit;
    }

    /**
     * Chooses a font that has the letters of a text.
     *
     * @param \pdf $pdf
     * @param string $html
     * @return string
     */
    public static function pdf_font(\pdf $pdf, string $html): string {
        global $CFG;
        if (!empty($CFG->pdfexportfont)) {
            return (string)array_key_first($pdf->get_export_fontlist());
        }
        return preg_match(self::OTHER_SCRIPTS, $html) ? 'freeserif' : 'freesans';
    }

    /**
     * Shows a box for emojis and for Chinese, Japanese and Korean characters without a font of the site. The fonts of
     * Moodle do not have them, and next to Arabic text the PDF library gives a warning.
     *
     * @param string $html
     * @return string
     */
    public static function printable(string $html): string {
        global $CFG;
        $missing = empty($CFG->pdfexportfont) ? '\x{3400}-\x{9FFF}\x{AC00}-\x{D7A3}\x{E000}-\x{F8FF}' : '';
        return preg_replace("/[{$missing}\\x{10000}-\\x{10FFFF}]/u", "\u{25A1}", $html) ?? $html;
    }

    /**
     * Teacher workshop summary rows.
     *
     * @param stdClass[] $items Decorated items with board column names.
     * @param string $format csv or json.
     */
    public function workshop(array $items, string $format): void {
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'id' => (int)$item->id,
                'type' => $item->visibility,
                'status' => (int)$item->status,
                'activity' => $item->source,
                'quote' => $item->quoteexact,
                'note' => (string)$item->notebody,
                'author' => $item->authorname,
                'group' => $item->groupname ?? '',
                'tag' => $item->tag,
                'featured' => (int)$item->featured,
                'replies' => (int)$item->replycount,
                'reactions' => array_sum(array_column($item->reactions, 'count')),
                'boardcolumn' => $item->columnname ?? '',
                'created' => userdate($item->timecreated, '%Y-%m-%d %H:%M'),
            ];
        }
        if ($format === 'json') {
            $this->send('workshop.json', 'application/json', json_encode([
                'course' => $this->course_name(),
                'exported' => date(DATE_ATOM),
                'items' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $this->send_csv('workshop', array_merge([array_keys($rows[0] ?? ['id' => 0])], array_map('array_values', $rows)), true);
    }

    /**
     * Heatmap CSV.
     *
     * @param array $blocks From heatmap_analyzer::for_page().
     * @param string[] $samples Sample quotes keyed by item id.
     */
    public function heatmap(array $blocks, array $samples): void {
        $rows = [[
            get_string('heatcsvblock', 'local_annotator'), get_string('heatcsvpassage', 'local_annotator'),
            get_string('heatcsvhighlights', 'local_annotator'), get_string('heatcsvusers', 'local_annotator'),
            get_string('heatcsvconfused', 'local_annotator'), get_string('heatcsvunanswered', 'local_annotator'),
        ]];
        foreach ($blocks as $b) {
            $rows[] = [$b['blockkey'], $samples[$b['sampleid']] ?? '', $b['highlights'], $b['users'], $b['confused'],
                $b['unanswered']];
        }
        $this->send_csv('heatmap', $rows, true);
    }

    /**
     * Course name as plain text, every format escapes for itself.
     *
     * @return string
     */
    private function course_name(): string {
        return format_string($this->course->fullname, true, ['escape' => false]);
    }

    /**
     * Groups items by activity in course order.
     *
     * @param stdClass[] $items
     * @return array[]
     */
    private function group_by_activity(array $items): array {
        $modinfo = get_fast_modinfo($this->course);
        $groups = [];
        foreach ($items as $item) {
            $key = (int)$item->cmid;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'name' => $key && isset($modinfo->cms[$key]) ? $modinfo->cms[$key]->get_formatted_name(['escape' => false])
                        : get_string('coursepage', 'local_annotator'),
                    'items' => [],
                ];
            }
            $groups[$key]['items'][] = $item;
        }
        return $groups;
    }

    /**
     * Cue column text: tag and labels.
     *
     * @param stdClass $item
     * @return string
     */
    private function cues(stdClass $item): string {
        $parts = [];
        if ($item->tag !== '') {
            $parts[] = get_string('tag_' . $item->tag, 'local_annotator');
        }
        foreach (array_filter(explode(' ', (string)$item->labels)) as $label) {
            $parts[] = '#' . $label;
        }
        return implode(', ', $parts);
    }

    /**
     * Escapes text for a Markdown table cell.
     *
     * @param string $text
     * @return string
     */
    private function md_cell(string $text): string {
        return str_replace(['|', "\r\n", "\n", "\r"], ['\\|', '<br>', '<br>', '<br>'], $text);
    }

    /**
     * Base file name.
     *
     * @param string $kind
     * @return string
     */
    private function filename(string $kind): string {
        return clean_filename($this->course->shortname . '-' . $kind . '-' . date('Ymd'));
    }

    /**
     * Sends CSV through Moodle's writer. Formula characters are neutralised against CSV injection.
     *
     * @param string $kind
     * @param array $rows
     * @param bool $hasheader
     */
    private function send_csv(string $kind, array $rows, bool $hasheader): void {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');
        $writer = new \csv_export_writer();
        $writer->set_filename($this->filename($kind));
        // The writer cannot send a file it never wrote to.
        $rows = $rows ?: [[]];
        foreach ($rows as $i => $row) {
            $safe = array_map(static function ($cell) use ($hasheader, $i) {
                $cell = (string)$cell;
                if (!($hasheader && $i === 0) && $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $cell = "'" . $cell;
                }
                return $cell;
            }, $row);
            $writer->add_data($safe);
        }
        $writer->download_file();
        exit;
    }

    /**
     * Sends a text file.
     *
     * @param string $suffix
     * @param string $mimetype
     * @param string $content
     */
    private function send(string $suffix, string $mimetype, string $content): void {
        send_file(
            $content,
            $this->filename(pathinfo($suffix, PATHINFO_FILENAME)) . '.' . pathinfo($suffix, PATHINFO_EXTENSION),
            0,
            0,
            true,
            true,
            $mimetype
        );
        exit;
    }
}
