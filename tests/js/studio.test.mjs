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
 * Tests for the drawer: writing, answering and reacting, with double clicks and with a server that is away.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {refusal, seen, server, settle, texts} from './kit/moodle.mjs';
import {card, click, note, notice, open, press, root, select, selected, shared, start, toolbar} from './site.mjs';

const HTML = '<p>Working memory holds p&lt;0.05 items.</p>';
const composer = () => document.querySelector('[data-region="composerform"]');
const field = () => composer().querySelector('[data-region="note"]');
const submit = async(form) => {
    form.requestSubmit();
    await settle(10);
};
const compose = async(passage, visibility = 'personal') => {
    await select(passage);
    await click(toolbar(`[data-action="compose"][data-visibility="${visibility}"]`));
};

test('a colour saves the passage once, also after a double click', async() => {
    open(HTML);
    await start();
    await select('p<0.05');
    await click(toolbar('[data-action="color"]'), 2);
    const [request, ...more] = server.named('create_annotation');
    assert.deepEqual([request.args.anchor.exact, request.args.visibility, more], ['p<0.05', 'personal', []]);
    assert.equal(root().querySelector('mark').textContent, 'p<0.05');
    assert.deepEqual([selected(), seen.toasts.length], [false, 1]);
});

for (const [state, code] of [['refused', 'errorconnection'], ['down', 'errorconnection'], ['garbage', 'errorconnection'], ['loggedout', 'errorsession']]) {
    test(`server ${state}: a typed note stays, and can be saved afterwards`, async() => {
        open(HTML);
        const drawer = await start();
        await compose('p<0.05');
        field().value = 'Is n<30 & enough? 🙂';
        server.state = state;
        await submit(composer());
        assert.equal(notice(), texts[code]);
        assert.deepEqual([field().value, seen.exceptions, seen.went, drawer.hidden], ['Is n<30 & enough? 🙂', [], [], false]);
        server.state = 'ok';
        await submit(composer());
        assert.deepEqual([composer(), notice()], [null, '']);
        assert.equal(server.named('create_annotation').at(-1).args.note, 'Is n<30 & enough? 🙂');
        assert.equal(document.querySelectorAll('[data-region="list-mine"] .lannot-card').length, 1);
    });
}

test('a passage stays selected when the colour could not be saved', async() => {
    open(HTML);
    await start();
    await select('p<0.05');
    server.state = 'refused';
    await click(toolbar('[data-action="color"]'));
    assert.deepEqual([notice(), selected(), root().querySelector('mark')], [texts.errorconnection, true, null]);
});

test('a refusal of Moodle is shown with its own words', async() => {
    open(HTML);
    await start({answers: {'local_annotator_create_annotation': refusal('errorratelimit', texts.errorratelimit)}});
    await compose('p<0.05');
    field().value = 'Text';
    await submit(composer());
    assert.deepEqual([seen.exceptions.map((one) => one.message), notice(), field().value], [[texts.errorratelimit], '', 'Text']);
});

test('Escape and another note do not throw away what was typed', async() => {
    open(HTML);
    await start({items: [note(7, {note: 'Old', labels: 'exam'}), note(8, {exact: 'items', start: 28, end: 33, note: 'Other'})]});
    await click(card(7).querySelector('[data-action="edit"]'));
    field().value = 'Half a sentence';
    await press(field(), 'Escape');
    assert.equal(composer(), null);
    await click(card(8).querySelector('[data-action="edit"]'));
    assert.equal(field().value, 'Other');
    field().value = 'Second text';
    await click(card(7).querySelector('[data-action="edit"]'));
    assert.deepEqual([field().value, composer().querySelector('[data-region="labels"]').value], ['Half a sentence', 'exam']);
    await submit(composer());
    await click(card(8).querySelector('[data-action="edit"]'));
    assert.equal(field().value, 'Second text');
    // The cross says that the text is not wanted.
    await click(composer().querySelector('[data-action="cancel-compose"]'));
    await click(card(8).querySelector('[data-action="edit"]'));
    assert.equal(field().value, 'Other');
    // A saved note opens with its stored text.
    await click(card(7).querySelector('[data-action="edit"]'));
    assert.equal(field().value, 'Half a sentence');
    assert.equal(server.named('update_annotation').length, 1);
});

test('a new note is there again when the same passage is selected', async() => {
    open(HTML);
    await start();
    await compose('p<0.05');
    field().value = 'Half a sentence';
    await press(field(), 'Escape');
    await compose('items');
    assert.equal(field().value, '');
    await compose('p<0.05');
    assert.equal(field().value, 'Half a sentence');
    // Saved while the next note is begun already: the text is done with.
    composer().requestSubmit();
    await compose('items');
    await settle(10);
    await compose('p<0.05');
    assert.equal(field().value, '');
});

test('a double click reacts once', async() => {
    open(HTML);
    let mine = false;
    await start({items: [shared(3)], answers: {'local_annotator_toggle_reaction': () => {
        mine = !mine;
        return {active: mine, count: mine ? 1 : 0};
    }}});
    const button = card(3).querySelector('[data-action="react"]');
    await click(button, 2);
    assert.deepEqual([server.named('toggle_reaction').length, button.getAttribute('aria-pressed')], [1, 'true']);
    await click(button);
    assert.deepEqual([server.named('toggle_reaction').length, button.getAttribute('aria-pressed')], [2, 'false']);
});

test('a reaction that failed can be given again', async() => {
    open(HTML);
    await start({items: [shared(3)], answers: {'local_annotator_toggle_reaction': {active: true, count: 1}}});
    const button = card(3).querySelector('[data-action="react"]');
    server.state = 'down';
    await click(button);
    assert.deepEqual([notice(), button.getAttribute('aria-pressed')], [texts.errorconnection, 'false']);
    server.state = 'ok';
    await click(button);
    assert.equal(button.getAttribute('aria-pressed'), 'true');
});

test('a reply is sent once, and not again when the thread cannot be loaded afterwards', async() => {
    open(HTML);
    await start({items: [shared(3)], answers: {'local_annotator_add_reply': () => {
        server.state = 'refused';
        return {id: 1};
    }}});
    await click(card(3).querySelector('[data-action="thread"]'));
    const form = card(3).querySelector('[data-region="replyform"]');
    const reply = form.querySelector('textarea');
    assert.equal(document.activeElement, reply);
    reply.value = 'Yes, x<y';
    form.requestSubmit();
    await submit(form);
    assert.deepEqual(server.named('add_reply').map(({args}) => args), [{itemid: 3, body: 'Yes, x<y'}]);
    assert.deepEqual([notice(), reply.value], [texts.errorconnection, '']);
});

test('after sharing, the drawer shows the list with the new note', async() => {
    open(HTML);
    const drawer = await start();
    await compose('p<0.05', 'shared');
    assert.equal(drawer.querySelector('[data-panel="class"]').hidden, false);
    field().value = 'For all';
    await submit(composer());
    const listed = drawer.querySelector('.lannot-card');
    assert.equal(listed.closest('[data-panel]').hidden, false);
});

test('a reply that failed stays in its field', async() => {
    open(HTML);
    await start({items: [shared(3)]});
    await click(card(3).querySelector('[data-action="thread"]'));
    const form = card(3).querySelector('[data-region="replyform"]');
    form.querySelector('textarea').value = 'Yes, x<y';
    server.state = 'loggedout';
    await submit(form);
    assert.deepEqual([notice(), form.querySelector('textarea').value], [texts.errorsession, 'Yes, x<y']);
});

test('a reply in progress survives a new highlight', async() => {
    open(HTML);
    await start({items: [shared(3)]});
    await click(card(3).querySelector('[data-action="thread"]'));
    card(3).querySelector('textarea').value = 'Half a reply';
    await select('p<0.05');
    await click(toolbar('[data-action="color"]'));
    assert.equal(document.querySelectorAll('.lannot-card').length, 2);
    assert.equal(card(3).querySelector('textarea').value, 'Half a reply');
    assert.equal(card(3).querySelector('[data-action="thread"]').getAttribute('aria-expanded'), 'true');
    assert.equal(document.querySelectorAll('#lannot-thread-3').length, 1);
});

test('a note is deleted only after a yes, and stays when the server is away', async() => {
    open(HTML);
    await start({items: [note(7)], answers: {'local_annotator_delete_annotation': {success: true}}});
    const press = async(yes) => {
        await click(card(7).querySelector('[data-action="delete"]'), 2);
        assert.equal(seen.questions.length, 1);
        seen.questions.pop().answer(yes);
        await settle(10);
    };
    await press(false);
    assert.equal(server.named('delete_annotation').length, 0);
    server.state = 'refused';
    await press(true);
    assert.ok(card(7) && root().querySelector('mark'));
    server.state = 'ok';
    await press(true);
    assert.deepEqual([card(7), root().querySelector('mark')], [null, null]);
});

test('names and notes of others are text, never code', async() => {
    open(HTML);
    const evil = '<img src=x onerror=alert(1)>';
    await start({items: [shared(3, {authorname: evil, exact: evil, labels: evil.replaceAll(' ', '')})], tours: [{id: 1, name: evil, steps: [{itemid: 3, pagekey: 'main', pageurl: '', hint: evil, quote: ''}]}]});
    await click(document.querySelector('[data-region="tours"] button'));
    assert.equal(document.querySelectorAll('img').length, 0);
    assert.equal(card(3).querySelector('.lannot-card__name').textContent, evil);
    assert.ok(document.querySelector('.lannot-tourbar').textContent.includes(evil));
});

test('arrow keys move between the tabs, and Escape closes the drawer', async() => {
    open(HTML);
    const drawer = await start({items: [shared(3)]});
    await click(document.querySelector('.lannot-launcher'));
    const tabs = drawer.querySelectorAll('[role="tab"]');
    await press(tabs[0], 'ArrowRight');
    assert.deepEqual([tabs[1].getAttribute('aria-selected'), document.activeElement], ['true', tabs[1]]);
    await press(tabs[1], 'Escape');
    assert.deepEqual([drawer.hidden, document.activeElement], [true, document.querySelector('.lannot-launcher')]);
});

test('without a connection at the start, the page says so and stays readable', async() => {
    open(HTML);
    server.state = 'refused';
    assert.equal(await start(), null);
    assert.equal(notice(), texts.errorconnection);
    assert.equal(seen.pending.length, 0);
});
