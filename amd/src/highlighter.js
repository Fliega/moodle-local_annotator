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
 * Paints and removes highlights, and reports text selections inside the reading container.
 *
 * Highlights are <mark> elements wrapped around text node pieces. The text content of the
 * page never changes, so offsets stay valid while highlights are added and removed. The
 * text index is rebuilt between paints because wrapping splits text nodes.
 *
 * Only the first mark of an annotation is focusable, so keyboard users tab through
 * annotations, not through every fragment of a highlight spanning several elements.
 *
 * @module     local_annotator/highlighter
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {buildIndex, describe, locate, piecesOf, EXCLUDED} from 'local_annotator/anchoring';

export default class Highlighter {

    /**
     * Constructor.
     *
     * @param {HTMLElement} root Reading container.
     * @param {object} handlers {onSelect(range, rect, viaKeyboard), onClear(), onActivate(id)}
     * @param {object} labels {highlight: string} Accessible label prefix.
     */
    constructor(root, handlers, labels) {
        this.root = root;
        this.handlers = handlers;
        this.labels = labels;
        this.orphans = new Set();
        this.selectionTimer = null;
        this.bind();
    }

    /**
     * Event wiring. Selection is checked after mouseup, touchend and keyup, with a short
     * delay so the browser has finished updating the selection.
     */
    bind() {
        const check = (viaKeyboard) => {
            clearTimeout(this.selectionTimer);
            this.selectionTimer = setTimeout(() => this.checkSelection(viaKeyboard), viaKeyboard ? 350 : 30);
        };
        this.root.addEventListener('mouseup', () => check(false));
        this.root.addEventListener('touchend', () => check(false), {passive: true});
        document.addEventListener('keyup', (e) => {
            if (e.shiftKey || e.key === 'Shift' || (e.key === 'a' && (e.ctrlKey || e.metaKey))) {
                check(true);
            }
        });
        this.root.addEventListener('click', (e) => {
            const mark = e.target.closest('mark.lannot-hl');
            if (mark && window.getSelection().isCollapsed) {
                this.handlers.onActivate(parseInt(mark.dataset.lannotId, 10));
            }
        });
        this.root.addEventListener('keydown', (e) => {
            const mark = e.target.closest('mark.lannot-hl');
            if (mark && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                this.handlers.onActivate(parseInt(mark.dataset.lannotId, 10));
            }
        });
    }

    /**
     * Reports a usable selection inside the container, or clears the popover.
     *
     * @param {boolean} viaKeyboard
     */
    checkSelection(viaKeyboard) {
        const sel = window.getSelection();
        if (!sel || sel.isCollapsed || !sel.rangeCount) {
            this.handlers.onClear();
            return;
        }
        const range = sel.getRangeAt(0);
        const common = range.commonAncestorContainer;
        const el = common.nodeType === Node.TEXT_NODE ? common.parentElement : common;
        if (!this.root.contains(el) || (el.closest && el.closest(EXCLUDED)) || range.toString().trim().length < 2) {
            this.handlers.onClear();
            return;
        }
        const rects = range.getClientRects();
        const rect = rects.length ? rects[rects.length - 1] : range.getBoundingClientRect();
        this.handlers.onSelect(range.cloneRange(), rect, viaKeyboard);
    }

    /**
     * Turns a range into an anchor.
     *
     * @param {Range} range
     * @returns {object|null}
     */
    describe(range) {
        return describe(this.root, range);
    }

    /**
     * Paints many items. Items are painted from the last to the first position.
     *
     * @param {object[]} items
     */
    paintAll(items) {
        const sorted = [...items].sort((a, b) => b.start - a.start);
        sorted.forEach((item) => this.unpaint(item.id));
        // Marks do not change the text, so one index serves all items. Building it for each would block long pages.
        const index = buildIndex(this.root);
        sorted.forEach((item) => this.paintWith(index, item));
    }

    /**
     * Paints one item. Unlocatable items are remembered as orphans.
     *
     * @param {object} item
     * @returns {boolean} True when painted.
     */
    paint(item) {
        this.unpaint(item.id);
        return this.paintWith(buildIndex(this.root), item);
    }

    /**
     * Paints an item that has no marks yet and keeps the index up to date.
     *
     * @param {object} index Result of buildIndex.
     * @param {object} item
     * @returns {boolean} True when painted.
     */
    paintWith(index, item) {
        const pos = locate(index, item);
        if (!pos) {
            this.orphans.add(item.id);
            return false;
        }
        this.orphans.delete(item.id);
        const pieces = piecesOf(index, pos.start, pos.end);
        pieces.forEach((piece, i) => {
            const at = index.nodes.findIndex((entry) => entry.node === piece.node);
            const {start, end} = index.nodes[at];
            const parts = [];
            let node = piece.node;
            if (piece.to < node.nodeValue.length) {
                parts.unshift({node: node.splitText(piece.to), start: start + piece.to, end});
            }
            if (piece.from > 0) {
                node = node.splitText(piece.from);
                parts.unshift({node: piece.node, start, end: start + piece.from});
                parts.splice(1, 0, {node, start: start + piece.from, end: start + piece.to});
            } else {
                parts.unshift({node, start, end: start + piece.to});
            }
            index.nodes.splice(at, 1, ...parts);
            const mark = document.createElement('mark');
            mark.className = this.classesFor(item);
            mark.dataset.lannotId = item.id;
            if (i === 0) {
                mark.id = 'lannot-' + item.id;
                mark.tabIndex = 0;
                mark.setAttribute('role', 'button');
                mark.setAttribute('aria-label', this.labels.highlight + ': ' + item.exact.slice(0, 80));
            }
            node.parentNode.insertBefore(mark, node);
            mark.appendChild(node);
        });
        return true;
    }

    /**
     * CSS classes of a mark.
     *
     * @param {object} item
     * @returns {string}
     */
    classesFor(item) {
        const classes = ['lannot-hl', 'lannot-hl--' + item.color, 'lannot-hl--' + item.visibility];
        if (item.featured) {
            classes.push('lannot-hl--featured');
        }
        if (item.status !== 0) {
            classes.push('lannot-hl--pending');
        }
        return classes.join(' ');
    }

    /**
     * Updates classes of an already painted item.
     *
     * @param {object} item
     */
    restyle(item) {
        this.marksOf(item.id).forEach((mark) => {
            mark.className = this.classesFor(item);
        });
    }

    /**
     * Removes the marks of an item and merges the text nodes again.
     *
     * @param {number} id
     */
    unpaint(id) {
        this.marksOf(id).forEach((mark) => {
            const parent = mark.parentNode;
            while (mark.firstChild) {
                parent.insertBefore(mark.firstChild, mark);
            }
            parent.removeChild(mark);
            parent.normalize();
        });
    }

    /**
     * Marks of an item.
     *
     * @param {number} id
     * @returns {HTMLElement[]}
     */
    marksOf(id) {
        return [...this.root.querySelectorAll('mark.lannot-hl[data-lannot-id="' + parseInt(id, 10) + '"]')];
    }

    /**
     * Scrolls to an item and plays a short pulse. Honours reduced motion settings.
     *
     * @param {number} id
     * @returns {boolean} False when the item is not on the page.
     */
    focus(id) {
        const marks = this.marksOf(id);
        if (!marks.length) {
            return false;
        }
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        marks[0].scrollIntoView({behavior: reduce ? 'auto' : 'smooth', block: 'center'});
        marks.forEach((m) => {
            m.classList.remove('lannot-hl--pulse');
            // Force a reflow so the animation restarts.
            void m.offsetWidth;
            m.classList.add('lannot-hl--pulse');
        });
        marks[0].focus({preventScroll: true});
        return true;
    }

    /**
     * Marks the active item while its card is open in the drawer.
     *
     * @param {number|null} id
     */
    setActive(id) {
        this.root.querySelectorAll('mark.lannot-hl--active').forEach((m) => m.classList.remove('lannot-hl--active'));
        if (id) {
            this.marksOf(id).forEach((m) => m.classList.add('lannot-hl--active'));
        }
    }
}
