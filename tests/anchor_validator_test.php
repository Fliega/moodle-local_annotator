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

use local_annotator\local\anchoring\anchor_validator;

/**
 * Tests for anchor validation.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_annotator\local\anchoring\anchor_validator
 */
final class anchor_validator_test extends \advanced_testcase {
    /**
     * A normal anchor passes and keeps markup as plain text.
     */
    public function test_valid_anchor(): void {
        $this->resetAfterTest();
        $result = anchor_validator::validate([
            'exact' => 'Working memory <b>holds</b> 4 to 7 items',
            'prefix' => str_repeat('a', 100) . 'before ',
            'suffix' => ' after' . str_repeat('z', 100),
            'start' => 10,
            'end' => 50,
            'blockkey' => '0.3.1',
        ]);
        $this->assertSame('Working memory <b>holds</b> 4 to 7 items', $result['exact']);
        $this->assertSame(anchor_validator::CONTEXT_LENGTH, \core_text::strlen($result['prefix']));
        $this->assertStringEndsWith('before ', $result['prefix']);
        $this->assertStringStartsWith(' after', $result['suffix']);
        $this->assertSame('0.3.1', $result['blockkey']);
    }

    /**
     * Control characters are removed, an invalid block key is dropped.
     */
    public function test_cleaning(): void {
        $this->resetAfterTest();
        $result = anchor_validator::validate([
            'exact' => "Line\x00one\x07 two", 'start' => 0, 'end' => 12, 'blockkey' => '0.1"]); alert(1)//',
        ]);
        $this->assertSame('Lineone two', $result['exact']);
        $this->assertSame('', $result['blockkey']);
    }

    /**
     * A passage above the limit is refused with a message that names the limit.
     */
    public function test_quote_too_long(): void {
        $this->resetAfterTest();
        set_config('maxquote', 50, 'local_annotator');
        $this->expectExceptionMessage(get_string('errorquotetoolong', 'local_annotator', 50));
        anchor_validator::validate(['exact' => str_repeat('x', 51), 'start' => 0, 'end' => 51]);
    }

    /**
     * Long texts are cut at a word, and a "<" in them stays.
     */
    public function test_shorten(): void {
        $this->assertSame('p<0.05', anchor_validator::shorten('p<0.05', 80));
        $this->assertSame('p<0.05 and...', anchor_validator::shorten('p<0.05 and further results', 18));
        $this->assertSame('ααααα...', anchor_validator::shorten(str_repeat('α', 30), 8));
    }

    /**
     * Unusable anchors are rejected.
     *
     * @dataProvider invalid_provider
     * @param array $anchor
     */
    public function test_invalid(array $anchor): void {
        $this->resetAfterTest();
        set_config('maxquote', 50, 'local_annotator');
        $this->expectException(\invalid_parameter_exception::class);
        anchor_validator::validate($anchor);
    }

    /**
     * Invalid anchors.
     *
     * @return array
     */
    public static function invalid_provider(): array {
        return [
            'empty' => [['exact' => '   ', 'start' => 0, 'end' => 1]],
            'negative' => [['exact' => 'abc', 'start' => -1, 'end' => 2]],
            'reversed' => [['exact' => 'abc', 'start' => 10, 'end' => 2]],
        ];
    }
}
