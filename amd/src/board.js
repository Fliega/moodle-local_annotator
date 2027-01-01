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
 * Synthesis board: drag and drop with a full keyboard alternative.
 *
 * Mouse and touch users drag cards between columns. Keyboard and screen reader users press
 * the card handle, which opens a short "Move to" menu listing every column; arrow keys move
 * through it and Enter places the card at the end of the chosen column. Both paths call the
 * same server function and announce the result.
 *
 * The DOM is moved optimistically and rolled back if the server refuses, so dragging feels
 * instant even on a slow connection.
 *
 * @module     local_annotator/board
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Notification from 'core/notification';
import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import {getString, getStrings} from 'core/str';
import {add as addToast} from 'core/toast';
import * as Repository from 'local_annotator/repository';
import {prepare, tell} from 'local_annotator/request';

/**
 * Initialises the board.
 *
 * @param {string} selector Board root selector.
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root) {
        return;
    }
    const courseid = parseInt(root.dataset.courseid, 10);
    const contextid = parseInt(root.dataset.contextid, 10);
    const canarrange = root.dataset.canarrange === '1';
    const announce = (msg) => {
        const region = root.querySelector('[data-region="board-announce"]');
        region.textContent = msg;
    };
    let dragged = null;
    prepare().catch(tell);

    /**
     * Position of a card inside its column.
     *
     * @param {HTMLElement} card
     * @returns {number}
     */
    const positionOf = (card) => [...card.parentElement.querySelectorAll('.lannot-bcard')].indexOf(card);

    /**
     * Persists a move and rolls back on error.
     *
     * @param {HTMLElement} card
     * @param {HTMLElement} from Previous container.
     * @param {HTMLElement|null} before Previous next sibling.
     * @returns {Promise}
     */
    const persist = async(card, from, before) => {
        const container = card.closest('[data-region="cards"]');
        const columnid = parseInt(container.dataset.columnid, 10);
        try {
            await Repository.moveCard(courseid, parseInt(card.dataset.itemid, 10), columnid, positionOf(card));
            updateCounts(root);
            const name = container.closest('.lannot-col').querySelector('[data-region="colname"]').textContent.trim();
            const message = await getString('cardmoved', 'local_annotator', name);
            // A toast prints HTML, and the name of the column is text.
            const safe = document.createElement('div');
            safe.textContent = message;
            addToast(safe.innerHTML);
            announce(message);
        } catch (e) {
            from.insertBefore(card, before);
            updateCounts(root);
            tell(e);
        }
    };

    if (canarrange) {
        // A thin marker shows where the card will land. The card itself is only moved on drop:
        // moving the drag source while the browser is still dragging it can end the drag early,
        // in which case neither "drop" nor "dragend" fire and nothing is saved.
        const marker = document.createElement('div');
        marker.className = 'lannot-dropmarker';
        marker.setAttribute('aria-hidden', 'true');

        const cleanup = () => {
            if (dragged) {
                dragged.card.classList.remove('lannot-bcard--dragging');
            }
            dragged = null;
            marker.remove();
            root.classList.remove('lannot-board--dragging');
            root.querySelectorAll('.lannot-col--over').forEach((c) => c.classList.remove('lannot-col--over'));
        };

        root.addEventListener('dragstart', (e) => {
            const card = e.target.closest('.lannot-bcard');
            if (!card) {
                return;
            }
            dragged = {card, from: card.parentElement, before: card.nextElementSibling};
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', card.dataset.itemid);
            // Style changes wait one frame, otherwise the browser's drag image is captured greyed out.
            requestAnimationFrame(() => {
                if (dragged) {
                    card.classList.add('lannot-bcard--dragging');
                    root.classList.add('lannot-board--dragging');
                }
            });
        });

        root.addEventListener('dragover', (e) => {
            const container = e.target.closest('[data-region="cards"]');
            if (!container || !dragged) {
                return;
            }
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            const column = container.closest('.lannot-col');
            if (!column.classList.contains('lannot-col--over')) {
                root.querySelectorAll('.lannot-col--over').forEach((c) => c.classList.remove('lannot-col--over'));
                column.classList.add('lannot-col--over');
            }
            const after = [...container.querySelectorAll('.lannot-bcard')]
                .filter((c) => c !== dragged.card)
                .find((c) => e.clientY < c.getBoundingClientRect().top + c.offsetHeight / 2);
            const anchor = after || container.querySelector('.lannot-col__drop');
            if (marker.parentElement !== container || marker.nextElementSibling !== anchor) {
                container.insertBefore(marker, anchor);
            }
        });

        root.addEventListener('drop', async(e) => {
            if (!dragged || !marker.parentElement) {
                cleanup();
                return;
            }
            e.preventDefault();
            const {card, from, before} = dragged;
            const container = marker.parentElement;
            container.insertBefore(card, marker);
            cleanup();
            if (card.parentElement === from && card.nextElementSibling === before) {
                return;
            }
            await persist(card, from, before);
        });

        // Fires after drop as well as after a cancelled drag (Escape, drop outside the board).
        root.addEventListener('dragend', cleanup);
    }

    /**
     * Does what a button of the board stands for.
     *
     * @param {HTMLElement} btn
     * @returns {Promise}
     */
    const act = async(btn) => {
        const card = btn.closest('.lannot-bcard');
        const column = btn.closest('.lannot-col');
        switch (btn.dataset.action) {
            case 'move-card':
                await openMoveMenu(root, btn, card, persist);
                break;
            case 'react':
                try {
                    const result = await Repository.toggleReaction(parseInt(card.dataset.itemid, 10), btn.dataset.reaction);
                    btn.setAttribute('aria-pressed', result.active ? 'true' : 'false');
                    btn.querySelector('.lannot-pill__count').textContent = result.count;
                } catch (err) {
                    tell(err);
                }
                break;
            case 'add-column':
                await columnDialog(courseid, 'create', 0, '');
                break;
            case 'rename-column':
                await columnDialog(courseid, 'rename', parseInt(column.dataset.columnid, 10),
                    column.querySelector('[data-region="colname"]').textContent.trim());
                break;
            case 'delete-column':
                try {
                    const [title, question] = await getStrings([
                        {key: 'deletecolumn', component: 'local_annotator'},
                        {key: 'deletecolumnconfirm', component: 'local_annotator'},
                    ]);
                    await Notification.saveCancelPromise(title, question, title);
                    await Repository.boardColumn(courseid, 'delete', parseInt(column.dataset.columnid, 10), '', 0);
                    window.location.reload();
                } catch (err) {
                    if (err && err.message) {
                        tell(err);
                    }
                }
                break;
            case 'lock-session':
                try {
                    const locked = btn.getAttribute('aria-pressed') !== 'true';
                    await Repository.setLock(contextid, locked);
                    window.location.reload();
                } catch (err) {
                    tell(err);
                }
                break;
            case 'queue-approve':
            case 'queue-hide': {
                const li = btn.closest('[data-itemid]');
                try {
                    await Repository.moderate(parseInt(li.dataset.itemid, 10),
                        btn.dataset.action === 'queue-approve' ? 'approve' : 'hide', parseInt(li.dataset.replyid, 10) || 0);
                    li.remove();
                } catch (err) {
                    tell(err);
                }
                break;
            }
        }
    };

    root.addEventListener('click', async(e) => {
        const btn = e.target.closest('[data-action]');
        // The second click of a double click must not take the first one back.
        if (!btn || btn.dataset.busy) {
            return;
        }
        btn.dataset.busy = '1';
        try {
            await act(btn);
        } finally {
            delete btn.dataset.busy;
        }
    });

    const filter = root.querySelector('[data-region="board-filter"]');
    if (filter) {
        filter.addEventListener('change', () => filter.form.submit());
    }
};

/**
 * Refreshes the "(n)" counters in the column headers.
 *
 * @param {HTMLElement} root
 */
const updateCounts = (root) => {
    root.querySelectorAll('.lannot-col').forEach((col) => {
        const counter = col.querySelector('[data-region="colcount"]');
        if (counter) {
            counter.textContent = '(' + col.querySelectorAll('.lannot-bcard').length + ')';
        }
    });
};

/**
 * Keyboard friendly "Move to" menu.
 *
 * @param {HTMLElement} root
 * @param {HTMLElement} handle
 * @param {HTMLElement} card
 * @param {Function} persist
 * @returns {Promise}
 */
const openMoveMenu = async(root, handle, card, persist) => {
    root.querySelectorAll('.lannot-movemenu').forEach((m) => m.remove());
    const label = await getString('moveto', 'local_annotator');
    const menu = document.createElement('div');
    menu.className = 'lannot-movemenu shadow';
    menu.setAttribute('role', 'menu');
    menu.setAttribute('aria-label', label);
    root.querySelectorAll('.lannot-col').forEach((col) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'dropdown-item';
        item.setAttribute('role', 'menuitem');
        item.textContent = col.querySelector('[data-region="colname"]').textContent.trim();
        item.addEventListener('click', async() => {
            const from = card.parentElement;
            const before = card.nextElementSibling;
            const container = col.querySelector('[data-region="cards"]');
            container.insertBefore(card, container.querySelector('.lannot-col__drop'));
            menu.remove();
            await persist(card, from, before);
            card.querySelector('[data-action="move-card"]').focus();
        });
        menu.appendChild(item);
    });
    menu.addEventListener('keydown', (e) => {
        const items = [...menu.querySelectorAll('button')];
        const i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            items[(i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length].focus();
        } else if (e.key === 'Escape') {
            menu.remove();
            handle.focus();
        }
    });
    handle.after(menu);
    menu.querySelector('button').focus();
};

/**
 * Create or rename dialog for a column.
 *
 * @param {number} courseid
 * @param {string} action
 * @param {number} columnid
 * @param {string} current
 * @returns {Promise}
 */
const columnDialog = async(courseid, action, columnid, current) => {
    const [title, label] = await getStrings([
        {key: action === 'create' ? 'newcolumn' : 'rename', component: 'local_annotator'},
        {key: 'columnname', component: 'local_annotator'},
    ]);
    const wrap = document.createElement('div');
    const lbl = document.createElement('label');
    lbl.className = 'form-label';
    lbl.htmlFor = 'lannot-colname';
    lbl.textContent = label;
    const input = document.createElement('input');
    input.type = 'text';
    input.id = 'lannot-colname';
    input.className = 'form-control';
    input.maxLength = 255;
    // The dialogue gets the field as HTML, which holds the attribute only.
    input.setAttribute('value', current);
    wrap.append(lbl, input);
    const modal = await ModalSaveCancel.create({title, body: wrap.outerHTML, show: true, removeOnClose: true});
    modal.getRoot().on(ModalEvents.shown, () => modal.getRoot()[0].querySelector('#lannot-colname').focus());
    let busy = false;
    modal.getRoot().on(ModalEvents.save, async(e) => {
        // The dialogue stays open until the name is stored, else a failure would take it away.
        e.preventDefault();
        const name = modal.getRoot()[0].querySelector('#lannot-colname').value.trim();
        if (!name || busy) {
            return;
        }
        busy = true;
        try {
            await Repository.boardColumn(courseid, action, columnid, name, 0);
            window.location.reload();
        } catch (err) {
            busy = false;
            tell(err);
        }
    });
};
