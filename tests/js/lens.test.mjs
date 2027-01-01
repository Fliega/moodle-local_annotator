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
 * Tests for the heatmap of teachers and for guided tours.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {seen, server, settle, texts} from './kit/moodle.mjs';
import {click, note, notice, open, root, start} from './site.mjs';

const HTML = '<p>Working memory holds seven items.</p><p>Long-term memory is large.</p>';
const heat = (groupid, confused) => ({
    blocks: [{blockkey: '1', highlights: 5, users: 4, confused, unanswered: 1, sampleid: 1, intensity: 1, confusionratio: 1}],
    totals: {annotators: 4, confused, unanswered: 1, threshold: 3}, groups: [{id: 1, name: 'Lab <1>'}, {id: 2, name: 'Lab 2'}], groupid,
});
const panel = () => document.querySelector('[data-region="heatmap"]');
const choose = (group) => {
    const field = panel().querySelector('[data-region="heat-group"]');
    field.value = String(group);
    field.dispatchEvent(new window.Event('change', {bubbles: true}));
};

test('figures belong to the group that was chosen last', async() => {
    open(HTML);
    const waiting = {};
    const drawer = await start({rights: {canheatmap: true}, answers: {'local_annotator_get_heatmap': ({groupid}) => (groupid ? new Promise((resolve) => {
        waiting[groupid] = () => resolve(heat(groupid, groupid * 11));
    }) : heat(0, 3))}});
    await click(drawer.querySelector('[data-tab="heatmap"]'));
    assert.ok(root().children[1].classList.contains('lannot-heat'));
    choose(1);
    choose(2);
    await settle(10);
    waiting[2]();
    await settle(10);
    waiting[1]();
    await settle(10);
    assert.equal(panel().querySelector('[data-region="heat-group"]').value, '2');
    assert.ok(panel().textContent.includes('22'));
    assert.ok(!panel().textContent.includes('11'));
});

test('the heatmap can be opened again after a failure', async() => {
    open(HTML);
    const drawer = await start({rights: {canheatmap: true}, answers: {'local_annotator_get_heatmap': heat(0, 3)}});
    server.state = 'down';
    await click(drawer.querySelector('[data-tab="heatmap"]'));
    assert.equal(notice(), texts.errorconnection);
    server.state = 'ok';
    await click(drawer.querySelector('[data-tab="mine"]'));
    await click(drawer.querySelector('[data-tab="heatmap"]'));
    assert.deepEqual([notice(), panel().querySelectorAll('.lannot-hotspot').length], ['', 1]);
});

const tours = [{id: 1, name: 'Tour', steps: [
    {itemid: 1, pagekey: 'chapter:1', pageurl: '/mod/book/view.php?id=4&chapterid=1', hint: 'First', quote: ''},
    {itemid: 2, pagekey: 'chapter:2', pageurl: '/mod/book/view.php?id=4&chapterid=2', hint: 'Second', quote: ''},
]}];
const bar = () => document.querySelector('.lannot-tourbar');

test('a tour goes on in the next chapter, and is over after the end', async() => {
    open(HTML);
    await start({tours, items: [note(1)], pagekey: 'chapter:1'});
    await click(document.querySelector('[data-region="tours"] button'));
    assert.ok(bar().textContent.includes('First'));
    await click(bar().querySelector('[data-action="tour-next"]'));
    assert.deepEqual(seen.went, ['https://moodle.test/mod/book/view.php?id=4&chapterid=2#lannot-2']);

    const kept = Object.fromEntries(['local_annotator_tour_5'].map((key) => [key, sessionStorage.getItem(key)]));
    open(HTML);
    Object.entries(kept).forEach(([key, value]) => sessionStorage.setItem(key, value));
    await start({tours, items: [note(2)], pagekey: 'chapter:2'});
    assert.ok(bar().textContent.includes('Second'));
    await click(bar().querySelector('[data-action="tour-exit"]'));
    assert.deepEqual([bar(), sessionStorage.getItem('local_annotator_tour_5'), seen.went], [null, null, []]);
});

test('a chapter that no longer opens does not reload the page for ever', async() => {
    open(HTML);
    sessionStorage.setItem('local_annotator_tour_5', JSON.stringify({tourid: 1, step: 1, moved: true}));
    // Moodle has opened the first chapter instead.
    await start({tours, items: [note(1)], pagekey: 'chapter:1'});
    assert.deepEqual(seen.went, []);
    assert.ok(bar().textContent.includes('Second'));
    await click(bar().querySelector('[data-action="tour-prev"]'));
    assert.ok(bar().textContent.includes('First'));
});
