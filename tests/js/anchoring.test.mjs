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
/**
 * Tests for finding the passage of a note again, also after the page was changed.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load} from './kit/moodle.mjs';
import {open, rangeOver, root} from './site.mjs';

const TEXT = '<p>Working memory holds about seven items.</p><p>Long-term memory is large.</p><p>Working memory is tested daily.</p>';

/** Describes a passage on one page and looks for it on another. Returns the text around the find. */
const follow = async(before, passage, after, occurrence = 0) => {
    open(before);
    const {describe} = await load('anchoring');
    const anchor = describe(root(), rangeOver(passage, occurrence));
    open(after);
    const {buildIndex, locate} = await load('anchoring');
    const index = buildIndex(root());
    const place = locate(index, anchor);
    return place && [index.text.slice(place.start, place.end), index.text.slice(place.end, place.end + 10)];
};

test('a passage is described with its text, its surroundings and its block', async() => {
    open(TEXT);
    const {describe} = await load('anchoring');
    const anchor = describe(root(), rangeOver('memory holds'));
    assert.deepEqual([anchor.exact, anchor.prefix, anchor.start, anchor.end, anchor.blockkey], ['memory holds', 'Working ', 8, 20, '0']);
    assert.equal(anchor.suffix, ' about seven items.Long-term mem');
});

test('spaces at the edges of a selection do not belong to the passage', async() => {
    open('<p>One  two three</p>');
    const {describe} = await load('anchoring');
    assert.deepEqual((({exact, start, end}) => [exact, start, end])(describe(root(), rangeOver('  two '))), ['two', 5, 8]);
});

test('an emoji is never cut in half, because the server refuses such a request', async() => {
    for (let shift = 0; shift < 2; shift++) {
        open(`<p>${'x'.repeat(shift)}${'🙂'.repeat(30)}the passage${'🙂'.repeat(30)}</p>`);
        const {describe} = await load('anchoring');
        const anchor = describe(root(), rangeOver('the passage'));
        assert.ok(anchor.prefix.isWellFormed() && anchor.suffix.isWellFormed());
        assert.ok(anchor.prefix.length >= 31);
    }
    // Two units before the passage are enough to begin in the middle of an emoji.
    open(`<p>🙂${'a'.repeat(31)}the passage${'b'.repeat(31)}🙂</p>`);
    const {describe} = await load('anchoring');
    const anchor = describe(root(), rangeOver('the passage'));
    assert.deepEqual([anchor.prefix, anchor.suffix], ['a'.repeat(31), 'b'.repeat(31)]);
});

test('a passage is found again after changes of the page', async() => {
    assert.deepEqual(await follow(TEXT, 'Working memory', `<p>New first line.</p>${TEXT}`), ['Working memory', ' holds abo']);
    assert.deepEqual(await follow(TEXT, 'Working memory', `<p>New first line.</p>${TEXT}`, 1), ['Working memory', ' is tested']);
    assert.deepEqual(await follow(TEXT, 'about seven items', TEXT.replace('about seven', '<b>about</b>\n   seven')), ['about\n   seven items', '.Long-term']);
    assert.deepEqual(await follow(TEXT, 'Long-term memory is large', TEXT.replace('is large', 'is very large')), ['Long-term memory is very large', '.Working m']);
});

test('a passage that is gone is not put somewhere else', async() => {
    assert.equal(await follow(TEXT, 'about seven items', '<p>Working memory is small.</p>'), null);
    assert.equal(await follow(TEXT, 'about seven items', ''), null);
});

test('signs, emoji and right-to-left text keep their places', async() => {
    const page = '<p>If p&lt;0.05 &amp; n&gt;30 🙂 then</p><p dir="rtl">الذاكرة العاملة محدودة</p>';
    for (const passage of ['p<0.05 & n>30', '🙂 then', 'العاملة', 'thenالذاكرة']) {
        assert.equal((await follow(page, passage, `<p>שלום 🎓</p>${page}`))[0], passage);
    }
});

test('texts of buttons and hidden labels do not move the places', async() => {
    open('<p>One <button>Play</button><span class="visually-hidden">hidden</span>two</p>');
    const {buildIndex} = await load('anchoring');
    assert.equal(buildIndex(root()).text, 'One two');
});

test('the key of a block leads back to it', async() => {
    open(`<div>${TEXT}</div><ul><li>A <b>bold</b> item</li></ul>`);
    const {blockKeyOf, elementOfBlockKey} = await load('anchoring');
    const item = root().querySelector('li');
    const key = blockKeyOf(root(), root().querySelector('b').firstChild);
    assert.equal(elementOfBlockKey(root(), key), item);
    assert.equal(elementOfBlockKey(root(), '9.9'), null);
    assert.equal(elementOfBlockKey(root(), ''), null);
});
