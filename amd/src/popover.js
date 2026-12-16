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
 * Floating selection toolbar: colours, tags and the "where does this go" choice.
 *
 * The toolbar never steals focus when it appears, so a student selecting text with the
 * keyboard keeps their selection. Alt+Shift+A moves focus into the toolbar, Escape closes
 * it and returns focus to where it was.
 *
 * @module     local_annotator/popover
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';

export default class Popover {

    /**
     * Constructor.
     *
     * @param {object} context Template context (palette, tags, permission flags).
     * @param {object} handlers {onColor(color, tag), onCompose(visibility, tag)}
     */
    constructor(context, handlers) {
        this.context = context;
        this.handlers = handlers;
        this.node = null;
        this.tag = '';
        this.returnFocus = null;
    }

    /**
     * Renders the toolbar once and wires events.
     *
     * @returns {Promise}
     */
    async render() {
        const {html} = await Templates.renderForPromise('local_annotator/popover', this.context);
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        this.node = wrap.firstElementChild;
        this.node.hidden = true;
        document.body.appendChild(this.node);

        // Keep the text selection alive while clicking toolbar buttons.
        this.node.addEventListener('mousedown', (e) => e.preventDefault());
        this.node.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-action]');
            if (!btn) {
                return;
            }
            if (btn.dataset.action === 'tag') {
                const pressed = btn.getAttribute('aria-pressed') === 'true';
                this.node.querySelectorAll('[data-action="tag"]').forEach((b) => b.setAttribute('aria-pressed', 'false'));
                btn.setAttribute('aria-pressed', pressed ? 'false' : 'true');
                this.tag = pressed ? '' : btn.dataset.tag;
            } else if (btn.dataset.action === 'color') {
                this.handlers.onColor(btn.dataset.color, this.tag);
            } else if (btn.dataset.action === 'compose') {
                this.handlers.onCompose(btn.dataset.visibility, this.tag);
            }
        });
        this.node.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                this.hide(true);
            }
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                const buttons = [...this.node.querySelectorAll('button')];
                const i = buttons.indexOf(document.activeElement);
                const next = buttons[(i + (e.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length];
                next.focus();
                e.preventDefault();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (!this.node.hidden && e.altKey && e.shiftKey && e.code === 'KeyA') {
                e.preventDefault();
                this.returnFocus = document.activeElement;
                (this.node.querySelector('button') || this.node).focus();
            }
        });
    }

    /**
     * Shows the toolbar near a selection rectangle, flipping above or below as space allows.
     *
     * @param {DOMRect} rect
     */
    show(rect) {
        if (!this.node) {
            return;
        }
        this.tag = '';
        this.node.querySelectorAll('[data-action="tag"]').forEach((b) => b.setAttribute('aria-pressed', 'false'));
        this.node.hidden = false;
        const box = this.node.getBoundingClientRect();
        const margin = 8;
        let top = rect.bottom + margin;
        if (top + box.height > window.innerHeight - margin) {
            top = Math.max(margin, rect.top - box.height - margin);
        }
        let left = rect.left + rect.width / 2 - box.width / 2;
        left = Math.max(margin, Math.min(left, document.documentElement.clientWidth - box.width - margin));
        this.node.style.top = (top + window.scrollY) + 'px';
        this.node.style.left = (left + window.scrollX) + 'px';
    }

    /**
     * Hides the toolbar.
     *
     * @param {boolean} restoreFocus
     */
    hide(restoreFocus = false) {
        if (!this.node || this.node.hidden) {
            return;
        }
        this.node.hidden = true;
        if (restoreFocus && this.returnFocus) {
            this.returnFocus.focus();
        }
        this.returnFocus = null;
    }

    /**
     * Whether the toolbar is open.
     *
     * @returns {boolean}
     */
    isOpen() {
        return this.node && !this.node.hidden;
    }
}
