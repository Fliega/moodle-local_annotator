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
 * Tests for the marks on the page.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load} from './kit/moodle.mjs';
import {note, open, rangeOver, root} from './site.mjs';

const HTML = '<p>If p&lt;0.05 &amp; <b>n&gt;30</b> 🙂 then</p><p dir="rtl">الذاكرة العاملة</p>';

const start = async(html = HTML) => {
    open(html);
    const {default: Highlighter} = await load('highlighter');
    const activated = [];
    const marker = new Highlighter(root(), {onSelect: () => undefined, onClear: () => undefined, onActivate: (id) => activated.push(id)}, {highlight: 'Note'});
    return {marker, activated};
};

/** A note on a passage of the page. */
const on = (marker, id, passage, more = {}) => note(id, {...marker.describe(rangeOver(passage)), ...more});

/** Marked text without spaces: a space between two elements gets no mark of its own. */
const marked = (marker, id) => marker.marksOf(id).map((mark) => mark.textContent).join('').replaceAll(' ', '');
const dense = (text) => text.replaceAll(' ', '');

test('marks cover their passage, also when they overlap, and leave the page as it was', async() => {
    const {marker} = await start();
    const before = root().innerHTML;
    const passages = ['p<0.05 & n>30 🙂', '0.05 & n', 'n>30', '🙂 then', 'العاملة', 'p<0.05'];
    const items = passages.map((passage, i) => on(marker, i + 1, passage));
    marker.paintAll(items);
    items.forEach((item, i) => assert.equal(marked(marker, item.id), dense(passages[i])));
    assert.equal(marker.orphans.size, 0);
    marker.paintAll(items);
    items.forEach((item, i) => assert.equal(marked(marker, item.id), dense(passages[i])));
    items.forEach((item) => marker.unpaint(item.id));
    assert.equal(root().innerHTML, before);
});

test('one note painted later finds its passage between the marks of others', async() => {
    const {marker} = await start();
    const late = on(marker, 9, '& n>30');
    marker.paintAll([on(marker, 1, 'p<0.05 & n'), on(marker, 2, '>30 🙂')]);
    assert.equal(marker.paint(late), true);
    assert.equal(marked(marker, 9), dense('& n>30'));
});

test('only the first part of a note is a button, and the keyboard opens it', async() => {
    const {marker, activated} = await start();
    marker.paint(on(marker, 4, '0.05 & n>30'));
    const marks = marker.marksOf(4);
    assert.deepEqual(marks.map((mark) => mark.getAttribute('role')), ['button', null]);
    assert.equal(marks[0].getAttribute('aria-label'), 'Note: 0.05 & n>30');
    for (const key of ['Enter', ' ', 'a']) {
        marks[0].dispatchEvent(new globalThis.window.KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));
    }
    marks[1].click();
    assert.deepEqual(activated, [4, 4, 4]);
});

test('a note without its passage is remembered until the passage is there', async() => {
    const {marker} = await start();
    const item = note(3, {exact: 'Something else entirely', start: 0, end: 23});
    assert.equal(marker.paint(item), false);
    assert.deepEqual([marker.orphans.has(3), marker.focus(3)], [true, false]);
    root().insertAdjacentHTML('beforeend', '<p>Something else entirely</p>');
    assert.equal(marker.paint(item), true);
    assert.equal(marker.orphans.has(3), false);
});

test('six hundred notes on a long page are painted in one go', async() => {
    const {marker} = await start(Array.from({length: 300}, (_, i) => `<p>Sentence number ${i} about memory.</p>`).join(''));
    const text = root().textContent;
    const items = Array.from({length: 600}, (_, i) => {
        const exact = `number ${i % 300} about`;
        const at = text.indexOf(exact);
        return note(i + 1, {exact, start: at, end: at + exact.length});
    });
    const begin = performance.now();
    marker.paintAll(items);
    assert.ok(performance.now() - begin < 10000);
    assert.equal(marker.orphans.size, 0);
    assert.equal(marked(marker, 600), dense('number 299 about'));
});
