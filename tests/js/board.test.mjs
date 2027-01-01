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
 * Tests for the synthesis board: moving cards, columns and approvals.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {load, refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {click, notice, open, press, template} from './site.mjs';

const EVIL = 'n<30 & "x" <img src=x onerror=alert(1)>';
const one = (id) => ({id, color: 'yellow', exact: 'p<0.05', source: 'Page', url: '#', authorname: 'Ann', authorinitials: 'A', notehtml: '',
    reactions: [{type: 'insightful', label: 'Insightful', count: 0, mine: false}], replycount: 0, canarrange: true, canreact: true});

const start = async(answers = {}) => {
    open(template('board', {courseid: 2, contextid: 5, canarrange: true, canedit: true, canmoderate: true, activities: [], exports: [], hotspots: [],
        hasside: true, inbox: {count: 2, cards: [one(1), one(2)]}, columns: [{id: 11, name: EVIL, count: 1, cards: [one(3)]}],
        pending: [{itemid: 8, replyid: 0, quote: 'q', text: 't', author: 'Zoë', source: 'Page'}], pendingcount: 1}));
    server.answers(answers);
    const {init} = await load('board');
    init('[data-region="lannot-board"]');
    await settle(10);
};
const find = (selector) => document.querySelector(selector);
const place = (id) => find(`.lannot-bcard[data-itemid="${id}"]`).closest('[data-region="cards"]').dataset.columnid;
const move = async(id, column) => {
    await click(find(`.lannot-bcard[data-itemid="${id}"] [data-action="move-card"]`));
    await click(document.querySelectorAll('.lannot-movemenu button')[column]);
};

test('a card moves with the menu, and the message shows the name of the column as text', async() => {
    await start({'board_move_card': {success: true}});
    await move(1, 1);
    assert.deepEqual(server.requests.at(-1).args, {courseid: 2, itemid: 1, columnid: 11, position: 1});
    assert.equal(place(1), '11');
    const box = document.createElement('div');
    box.innerHTML = seen.toasts[0].message;
    assert.equal(box.querySelector('img'), null);
    assert.ok(box.textContent.includes(EVIL));
});

test('a card goes back to its place when the move was not stored', async() => {
    await start({'board_move_card': {success: true}});
    server.state = 'refused';
    await move(1, 1);
    const cards = [...document.querySelectorAll('.lannot-bcard')].map((card) => card.dataset.itemid);
    assert.deepEqual([place(1), cards, notice(), seen.toasts], ['0', ['1', '2', '3'], texts.errorconnection, []]);
});

test('the menu for moving works with the keyboard', async() => {
    await start();
    const handle = find('.lannot-bcard[data-itemid="1"] [data-action="move-card"]');
    await click(handle);
    const entries = document.querySelectorAll('.lannot-movemenu button');
    assert.equal(document.activeElement, entries[0]);
    await press(entries[0], 'ArrowUp');
    assert.equal(document.activeElement, [...entries].at(-1));
    await press(document.activeElement, 'Escape');
    assert.deepEqual([find('.lannot-movemenu'), document.activeElement], [null, handle]);
});

test('a double click reacts once', async() => {
    await start({'toggle_reaction': {active: true, count: 1}});
    const button = find('.lannot-bcard[data-itemid="1"] [data-action="react"]');
    await click(button, 2);
    assert.deepEqual([server.named('toggle_reaction').length, button.getAttribute('aria-pressed'), button.querySelector('.lannot-pill__count').textContent], [1, 'true', '1']);
});

test('the name of a new column stays in the dialogue until it is stored', async() => {
    await start({'board_column': {id: 12}});
    await click(find('[data-action="add-column"]'));
    const dialogue = seen.modals.at(-1);
    dialogue.root.querySelector('#lannot-colname').value = ' Is n<30 enough? ';
    server.state = 'loggedout';
    dialogue.press('save');
    await settle(10);
    assert.deepEqual([dialogue.isVisible(), dialogue.root.querySelector('#lannot-colname').value, notice(), seen.went],
        [true, ' Is n<30 enough? ', texts.errorsession, []]);
    server.state = 'ok';
    server.requests.length = 0;
    dialogue.press('save');
    dialogue.press('save');
    await settle(10);
    assert.deepEqual([server.requests.map(({args}) => args.name), seen.went], [['Is n<30 enough?'], ['reload']]);
});

test('an existing name comes into the dialogue as text', async() => {
    await start();
    await click(find('[data-action="rename-column"]'));
    const {root} = seen.modals.at(-1);
    assert.equal(root.querySelector('img'), null);
    assert.equal(root.querySelector('#lannot-colname').value, EVIL);
});

test('a column is deleted only after a yes', async() => {
    await start({'board_column': {id: 0}});
    await click(find('[data-action="delete-column"]'));
    seen.questions[0].answer(false);
    await settle(10);
    assert.deepEqual([server.requests.length, notice(), seen.exceptions], [0, '', []]);
    await click(find('[data-action="delete-column"]'));
    seen.questions[1].answer(true);
    await settle(10);
    assert.deepEqual([server.requests[0].args.action, server.requests[0].args.columnid, seen.went], ['delete', 11, ['reload']]);
});

test('a note leaves the list for approval only when the server has agreed', async() => {
    await start({moderate: refusal('errornopermission', 'No')});
    const button = find('[data-action="queue-approve"]');
    await click(button);
    assert.ok(button.isConnected);
    assert.equal(seen.exceptions[0].message, 'No');
    server.answers({moderate: {success: true}});
    await click(button);
    assert.equal(button.isConnected, false);
    assert.deepEqual(server.requests.at(-1).args, {itemid: 8, action: 'approve', replyid: 0});
});
