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

namespace local_annotator;

use local_annotator\local\export\study_exporter;

/**
 * Tests for the texts of the PDF export.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\export\study_exporter
 */
final class study_exporter_test extends \advanced_testcase {
    /**
     * Letters that the usual font does not have get a font that has them, or a box.
     */
    public function test_letters_in_pdf(): void {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf();
        $this->assertSame('freesans', study_exporter::pdf_font($pdf, 'Gedächtnis, память'));
        $this->assertSame('freeserif', study_exporter::pdf_font($pdf, 'الذاكرة'));
        $this->assertSame('freeserif', study_exporter::pdf_font($pdf, 'ความจำ'));
        $this->assertSame("p&lt;0.05 \u{25A1}\u{25A1}", study_exporter::printable("p&lt;0.05 記\u{1F600}"));
    }
}
