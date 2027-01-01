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
 * A reading page with the drawer, and what the tests need from a browser besides the kit: selections and ranges.
 *
 * @module     local_annotator/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Text} from './kit/dom.mjs';
import {load, page, server, settle, template} from './kit/moodle.mjs';

Text.prototype.splitText ??= function(offset) {
    const rest = this.ownerDocument.createTextNode(this.nodeValue.slice(offset));
    this.nodeValue = this.nodeValue.slice(0, offset);
    this.after(rest);
    return rest;
};

/** A range between two places in text nodes. */
class Range {
    setStart(node, offset) {
        Object.assign(this, {startContainer: node, startOffset: offset});
    }
    setEnd(node, offset) {
        Object.assign(this, {endContainer: node, endOffset: offset});
    }
    get commonAncestorContainer() {
        let node = this.startContainer;
        while (!node.contains(this.endContainer)) {
            node = node.parentNode;
        }
        return node;
    }
    toString() {
        const all = globalThis.document.createTreeWalker(this.commonAncestorContainer.parentNode, 4);
        let text = '';
        let inside = false;
        for (let node = all.nextNode(); node; node = all.nextNode()) {
            const from = node === this.startContainer ? this.startOffset : 0;
            inside ||= node === this.startContainer;
            text += inside ? node.nodeValue.slice(from, node === this.endContainer ? this.endOffset : undefined) : '';
            if (node === this.endContainer) {
                break;
            }
        }
        return text;
    }
    getClientRects() {
        return [{left: 10, top: 10, bottom: 30, right: 90, width: 80, height: 20}];
    }
    cloneRange() {
        return Object.assign(new Range(), this);
    }
}

let selection = null;

/** Opens a page with this HTML in the reading area. */
export const open = (html = '', options = {}) => {
    const document = page(`<div id="region-main" role="main">${html}</div>`, options);
    selection = null;
    document.createRange = () => new Range();
    globalThis.window.getSelection = () => ({
        get isCollapsed() {
            return !selection;
        },
        get rangeCount() {
            return selection ? 1 : 0;
        },
        getRangeAt: () => selection,
        removeAllRanges: () => {
            selection = null;
        },
    });
    return document;
};

export const root = () => globalThis.document.querySelector('#region-main');

/** Range over the given occurrence of a text, also across elements. */
export const rangeOver = (text, occurrence = 0) => {
    const nodes = [];
    const walker = globalThis.document.createTreeWalker(root(), 4);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        nodes.push(node);
    }
    let start = -1;
    for (let i = 0; i <= occurrence; i++) {
        start = nodes.map((node) => node.nodeValue).join('').indexOf(text, start + 1);
    }
    const range = new Range();
    let seen = 0;
    nodes.forEach((node) => {
        const length = node.nodeValue.length;
        if (start >= seen && start < seen + length) {
            range.setStart(node, start - seen);
        }
        if (start + text.length > seen && start + text.length <= seen + length) {
            range.setEnd(node, start + text.length - seen);
        }
        seen += length;
    });
    return range;
};

/** A person selects a text with the mouse. */
export const select = async(text) => {
    selection = rangeOver(text);
    root().dispatchEvent(new globalThis.window.Event('mouseup', {bubbles: true}));
    // The page looks at the selection a moment later, when the browser has finished it.
    await new Promise((resolve) => setTimeout(resolve, 50));
};

export const selected = () => selection !== null;

/** A note as the server sends it. */
export const note = (id, more = {}) => ({
    id, visibility: 'personal', status: 0, color: 'yellow', tag: '', labels: '', featured: false, locked: false, blindfirst: false,
    exact: 'Working memory', prefix: '', suffix: '', start: 0, end: 14, blockkey: '0', note: '', notehtml: '', authorname: 'Ann',
    authorinitials: 'A', isown: true, canedit: true, candelete: true, replycount: 0, reactions: [], timecreated: 1, timemodified: 1, ...more,
});

/** A note of somebody else in the shared layer. */
export const shared = (id, more = {}) => note(id, {visibility: 'shared', isown: false, canedit: false, candelete: false, ...more});

const policy = {
    mode: 'collaborative', collaborative: true, readonly: false, locked: false, expired: false, notstarted: false, timestart: 0, timeend: 0,
    blindfirst: false, premoderation: false, canhighlight: true, canshare: true, canreply: true, canprompt: false, canteachernotes: false,
    canmoderate: false, canheatmap: false, canexport: true, canmanage: false,
};

/** Starts the reading layer and returns the drawer. Services answer like a server that stores everything. */
export const start = async({items = [], tours = [], answers = {}, rights = {}, pagekey = 'main'} = {}) => {
    let id = 100;
    const known = new Map(items.map((item) => [item.id, item]));
    server.answers({
        'local_annotator_get_page_annotations': {
            policy: {...policy, ...rights}, items, tours, blindlocked: false, studyhuburl: '#', workshopurl: '',
            palette: [{color: 'yellow', label: 'Important'}, {color: 'pink', label: 'Unclear'}],
            reactions: [{type: 'insightful', label: 'Insightful'}],
        },
        'local_annotator_create_annotation': ({anchor, ...fields}) => note(++id, {...anchor, ...fields}),
        'local_annotator_update_annotation': ({id: which, ...changes}) => ({...known.get(which) ?? note(which), ...changes}),
        'local_annotator_get_thread': {replies: [], blindlocked: false, hiddencount: 0, canreply: true},
        ...answers,
    });
    const {init} = await load('main');
    await init({contextid: 5, courseid: 2, pagekey, pageurl: '/mod/page/view.php?id=4', root: '#region-main', side: 'right'});
    await settle(10);
    return globalThis.document.getElementById('lannot-drawer');
};

/** Clicks and waits until the page is quiet. */
export const click = async(element, times = 1) => {
    for (let i = 0; i < times; i++) {
        element.click();
    }
    await settle(10);
};

/** The toolbar above a selection. */
export const toolbar = (selector) => globalThis.document.querySelector(`.lannot-pop ${selector}`);

export const card = (id) => globalThis.document.querySelector(`.lannot-card[data-id="${id}"]`);

export const press = async(element, key) => {
    element.dispatchEvent(new globalThis.window.KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));
    await settle(10);
};

/** Message about a lost request that a person sees now, without the help of the server. */
export const notice = () => globalThis.document.querySelector('.lannot-notice')?.textContent ?? '';

export {template};
