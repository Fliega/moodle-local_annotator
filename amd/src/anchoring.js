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
 * Text anchoring engine: describes a DOM selection as W3C style selectors and finds it again.
 *
 * An anchor has three parts:
 *  - TextQuoteSelector: the exact text plus up to 32 characters before and after it.
 *  - TextPositionSelector: start and end offsets in the text of the reading container.
 *  - A block key: the child index path from the container to the paragraph, used by the heatmap.
 *
 * Re-anchoring tries, in this order:
 *  1. Offsets still point at the exact text: done, nothing changed on the page.
 *  2. The exact text occurs elsewhere: every occurrence is scored by how well its context
 *     matches the stored prefix and suffix and by its distance to the old offset.
 *  3. Whitespace was edited: the search runs again on whitespace normalised text.
 *  4. The quote itself was edited slightly: the stored prefix and suffix are located and the
 *     text between them is accepted when it is similar enough (Dice coefficient on bigrams).
 *
 * Anything that fails all four is reported as orphaned. The drawer still lists it with its
 * quote, so no note is ever silently lost.
 *
 * @module     local_annotator/anchoring
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable no-bitwise */

/** @type {number} Characters of context stored on each side of a quote. */
export const CONTEXT = 32;

/**
 * Subtrees that never take part in anchoring (UI chrome, forms, our own widgets).
 *
 * The list also contains the legacy .sr-only class: course content written in older
 * editors still uses it, and its hidden text must not shift the text offsets. The plugin
 * itself only uses .visually-hidden.
 *
 * @type {string}
 */
export const EXCLUDED = [
    'script', 'style', 'noscript', 'textarea', 'input', 'select', 'button', 'form', 'nav', 'svg',
    '[role="navigation"]', '[contenteditable="true"]', '.lannot-ui', '.activity-header', '.activity-information',
    '[data-region="activity-information"]', '.action-menu', '.sr-only', '.visually-hidden', '.accesshide',
].join(',');

/** @type {string} Elements treated as blocks for the heatmap. */
const BLOCKS = 'p,li,h1,h2,h3,h4,h5,h6,blockquote,pre,td,th,dd,dt,figcaption';

/**
 * Builds a flat text index of a container.
 *
 * @param {HTMLElement} root
 * @returns {{text: string, nodes: Array<{node: Text, start: number, end: number}>}}
 */
export const buildIndex = (root) => {
    const nodes = [];
    let text = '';
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => {
            const parent = node.parentElement;
            if (!parent || parent.closest(EXCLUDED)) {
                return NodeFilter.FILTER_REJECT;
            }
            return NodeFilter.FILTER_ACCEPT;
        },
    });
    let node = walker.nextNode();
    while (node) {
        const value = node.nodeValue;
        nodes.push({node, start: text.length, end: text.length + value.length});
        text += value;
        node = walker.nextNode();
    }
    return {text, nodes};
};

/**
 * Converts a DOM boundary (container + offset) to a global text offset.
 *
 * @param {object} index Result of buildIndex.
 * @param {Node} container
 * @param {number} offset
 * @returns {number|null}
 */
const toGlobal = (index, container, offset) => {
    if (container.nodeType === Node.TEXT_NODE) {
        const entry = index.nodes.find((n) => n.node === container);
        return entry ? entry.start + offset : null;
    }
    // Element boundary: find the first indexed text node at or after the boundary.
    const child = container.childNodes[offset] || null;
    for (const entry of index.nodes) {
        if (child === null) {
            if (container.contains(entry.node)) {
                continue;
            }
            if (container.compareDocumentPosition(entry.node) & Node.DOCUMENT_POSITION_FOLLOWING) {
                return entry.start;
            }
        } else if (child === entry.node || child.contains(entry.node)
                || (child.compareDocumentPosition(entry.node) & Node.DOCUMENT_POSITION_FOLLOWING)) {
            return entry.start;
        }
    }
    return index.text.length;
};

/**
 * Index path from the root to the nearest block ancestor of a node, e.g. "0.3.1".
 *
 * @param {HTMLElement} root
 * @param {Node} node
 * @returns {string}
 */
export const blockKeyOf = (root, node) => {
    let el = node.nodeType === Node.TEXT_NODE ? node.parentElement : node;
    while (el && el !== root && !el.matches(BLOCKS)) {
        el = el.parentElement;
    }
    if (!el || el === root) {
        el = node.nodeType === Node.TEXT_NODE ? node.parentElement : node;
    }
    const path = [];
    while (el && el !== root) {
        const parent = el.parentElement;
        if (!parent) {
            return '';
        }
        path.unshift(Array.prototype.indexOf.call(parent.children, el));
        el = parent;
    }
    return el === root ? path.join('.') : '';
};

/**
 * Resolves a block key back to an element.
 *
 * @param {HTMLElement} root
 * @param {string} key
 * @returns {HTMLElement|null}
 */
export const elementOfBlockKey = (root, key) => {
    if (!key) {
        return null;
    }
    let el = root;
    for (const part of key.split('.')) {
        el = el.children[parseInt(part, 10)];
        if (!el) {
            return null;
        }
    }
    return el;
};

/**
 * Describes a range as an anchor.
 *
 * Leading and trailing whitespace is trimmed from the selection first, double clicking a
 * word in most browsers selects the trailing space too.
 *
 * @param {HTMLElement} root
 * @param {Range} range
 * @returns {object|null} {exact, prefix, suffix, start, end, blockkey} or null.
 */
export const describe = (root, range) => {
    const index = buildIndex(root);
    let start = toGlobal(index, range.startContainer, range.startOffset);
    let end = toGlobal(index, range.endContainer, range.endOffset);
    if (start === null || end === null || end <= start) {
        return null;
    }
    while (start < end && /\s/.test(index.text[start])) {
        start++;
    }
    while (end > start && /\s/.test(index.text[end - 1])) {
        end--;
    }
    if (end <= start) {
        return null;
    }
    const startnode = index.nodes.find((n) => n.start <= start && n.end > start);
    return {
        exact: index.text.slice(start, end),
        // An emoji has two units. Half of one is no text, and the server refuses the whole request.
        prefix: index.text.slice(Math.max(0, start - CONTEXT), start).replace(/^[\uDC00-\uDFFF]/, ''),
        suffix: index.text.slice(end, end + CONTEXT).replace(/[\uD800-\uDBFF]$/, ''),
        start,
        end,
        blockkey: startnode ? blockKeyOf(root, startnode.node) : '',
    };
};

/**
 * Dice coefficient on character bigrams, 0..1.
 *
 * @param {string} a
 * @param {string} b
 * @returns {number}
 */
export const similarity = (a, b) => {
    a = a.toLowerCase();
    b = b.toLowerCase();
    if (a === b) {
        return 1;
    }
    if (a.length < 2 || b.length < 2) {
        return 0;
    }
    const grams = new Map();
    for (let i = 0; i < a.length - 1; i++) {
        const g = a.substr(i, 2);
        grams.set(g, (grams.get(g) || 0) + 1);
    }
    let hits = 0;
    for (let i = 0; i < b.length - 1; i++) {
        const g = b.substr(i, 2);
        const count = grams.get(g) || 0;
        if (count > 0) {
            grams.set(g, count - 1);
            hits++;
        }
    }
    return (2 * hits) / (a.length + b.length - 2);
};

/**
 * Length of the common suffix of a and common prefix of b, scored against the stored context.
 *
 * @param {string} text Full text.
 * @param {number} start Candidate start.
 * @param {number} end Candidate end.
 * @param {object} anchor
 * @returns {number} 0..1
 */
const contextScore = (text, start, end, anchor) => {
    const before = text.slice(Math.max(0, start - anchor.prefix.length), start);
    const after = text.slice(end, end + anchor.suffix.length);
    const p = anchor.prefix.length ? similarity(before, anchor.prefix) : 1;
    const s = anchor.suffix.length ? similarity(after, anchor.suffix) : 1;
    return (p + s) / 2;
};

/**
 * Collapses whitespace and returns the normalised text with a map back to original offsets.
 *
 * @param {string} text
 * @returns {{text: string, map: number[]}}
 */
const normalise = (text) => {
    let out = '';
    const map = [];
    let space = false;
    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        if (/\s/.test(ch)) {
            if (!space) {
                out += ' ';
                map.push(i);
            }
            space = true;
        } else {
            out += ch;
            map.push(i);
            space = false;
        }
    }
    map.push(text.length);
    return {text: out, map};
};

/**
 * Finds the best occurrence of a needle.
 *
 * @param {string} text
 * @param {string} needle
 * @param {object} anchor
 * @param {number[]|null} map Offset map when searching normalised text.
 * @returns {{start: number, end: number, score: number}|null}
 */
const bestOccurrence = (text, needle, anchor, map) => {
    let best = null;
    let pos = text.indexOf(needle);
    let guard = 0;
    while (pos !== -1 && guard++ < 500) {
        const start = map ? map[pos] : pos;
        const end = map ? map[pos + needle.length - 1] + 1 : pos + needle.length;
        const distance = Math.abs(start - anchor.start) / Math.max(1, text.length);
        const score = contextScore(map ? anchor.fulltext : text, start, end, anchor) - distance * 0.2;
        if (!best || score > best.score) {
            best = {start, end, score};
        }
        pos = text.indexOf(needle, pos + 1);
    }
    return best;
};

/**
 * Locates an anchor in the current text.
 *
 * @param {object} index Result of buildIndex.
 * @param {object} anchor {exact, prefix, suffix, start, end}
 * @returns {{start: number, end: number}|null}
 */
export const locate = (index, anchor) => {
    const text = index.text;
    const exact = anchor.exact;
    if (!exact) {
        return null;
    }
    // 1. Unchanged.
    if (text.slice(anchor.start, anchor.end) === exact) {
        return {start: anchor.start, end: anchor.end};
    }
    // 2. Moved.
    const exactHit = bestOccurrence(text, exact, anchor, null);
    if (exactHit) {
        return exactHit;
    }
    // 3. Whitespace changes.
    const norm = normalise(text);
    const needle = normalise(exact).text.trim();
    const normHit = needle ? bestOccurrence(norm.text, needle, {...anchor, fulltext: text}, norm.map) : null;
    if (normHit) {
        return normHit;
    }
    // 4. Small edits inside the quote: bracket it with prefix and suffix.
    if (anchor.prefix.length >= 8 && anchor.suffix.length >= 8) {
        let pos = text.indexOf(anchor.prefix);
        let guard = 0;
        while (pos !== -1 && guard++ < 50) {
            const start = pos + anchor.prefix.length;
            const limit = start + Math.ceil(exact.length * 1.5) + anchor.suffix.length;
            const end = text.indexOf(anchor.suffix, start);
            if (end !== -1 && end <= limit && similarity(text.slice(start, end), exact) >= 0.7) {
                return {start, end};
            }
            pos = text.indexOf(anchor.prefix, pos + 1);
        }
    }
    return null;
};

/**
 * Returns the text node pieces covering [start, end).
 *
 * @param {object} index
 * @param {number} start
 * @param {number} end
 * @returns {Array<{node: Text, from: number, to: number}>}
 */
export const piecesOf = (index, start, end) => {
    const pieces = [];
    for (const entry of index.nodes) {
        if (entry.end <= start) {
            continue;
        }
        if (entry.start >= end) {
            break;
        }
        const from = Math.max(0, start - entry.start);
        const to = Math.min(entry.node.nodeValue.length, end - entry.start);
        if (to > from && entry.node.nodeValue.slice(from, to).trim() !== '') {
            pieces.push({node: entry.node, from, to});
        }
    }
    return pieces;
};

/**
 * Builds a DOM range for offsets, used for programmatic selections (heatmap "post prompt").
 *
 * @param {object} index
 * @param {number} start
 * @param {number} end
 * @returns {Range|null}
 */
export const rangeOf = (index, start, end) => {
    const pieces = piecesOf(index, start, end);
    if (!pieces.length) {
        return null;
    }
    const range = document.createRange();
    range.setStart(pieces[0].node, pieces[0].from);
    const last = pieces[pieces.length - 1];
    range.setEnd(last.node, last.to);
    return range;
};
