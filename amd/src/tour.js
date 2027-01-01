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
 * Guided reading tours: an ordered walk through curated passages, across sub pages.
 *
 * Progress is kept in sessionStorage so a tour that continues on the next book chapter
 * picks up where it left off. Storage can be unavailable (private mode, strict policies);
 * the tour then simply works within the current page.
 *
 * @module     local_annotator/tour
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import Config from 'core/config';
import {getString} from 'core/str';

/** @type {string} Storage key prefix. */
const KEY = 'local_annotator_tour_';

export default class Tour {

    /**
     * Constructor.
     *
     * @param {object} studio
     * @param {object[]} tours
     */
    constructor(studio, tours) {
        this.studio = studio;
        this.tours = tours;
        this.current = null;
        this.step = 0;
        this.bar = null;
    }

    /**
     * Lists the tours at the top of the Brainstorming tab.
     *
     * @returns {Promise}
     */
    async renderList() {
        const region = this.studio.drawer.querySelector('[data-region="tours"]');
        if (!region) {
            return;
        }
        const title = await getString('guidedtours', 'local_annotator');
        const start = await getString('starttour', 'local_annotator');
        const wrap = document.createElement('div');
        wrap.className = 'lannot-tours';
        const heading = document.createElement('h3');
        heading.className = 'h6';
        heading.textContent = title;
        wrap.appendChild(heading);
        this.tours.forEach((tour) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-primary me-1 mb-1';
            btn.textContent = start + ': ' + tour.name + ' (' + tour.steps.length + ')';
            btn.addEventListener('click', () => this.start(tour.id));
            wrap.appendChild(btn);
        });
        region.replaceChildren(wrap);
    }

    /**
     * Starts a tour.
     *
     * @param {number} tourid
     * @returns {Promise}
     */
    async start(tourid) {
        this.current = this.tours.find((t) => t.id === tourid);
        await this.go(0);
    }

    /**
     * Continues a tour started on another page.
     */
    resume() {
        let saved = null;
        try {
            saved = JSON.parse(window.sessionStorage.getItem(KEY + this.studio.config.contextid) || 'null');
        } catch {
            saved = null;
        }
        if (!saved) {
            return;
        }
        this.current = this.tours.find((t) => t.id === saved.tourid) || null;
        if (this.current) {
            this.go(saved.step, !saved.moved);
        }
    }

    /**
     * Moves to a step, navigating to another sub page when needed.
     *
     * @param {number} step
     * @param {boolean} [move] False right after a move: when the page does not open, it must not be tried for ever.
     * @returns {Promise}
     */
    async go(step, move = true) {
        const steps = this.current.steps;
        this.step = Math.max(0, Math.min(step, steps.length - 1));
        const target = steps[this.step];
        const leave = move && target.pagekey !== this.studio.config.pagekey && target.pageurl !== '';
        this.store(leave);
        if (leave) {
            window.location.href = Config.wwwroot + target.pageurl + '#lannot-' + target.itemid;
            return;
        }
        await this.renderBar();
        this.studio.highlighter.focus(target.itemid);
        this.studio.highlighter.setActive(target.itemid);
    }

    /**
     * Renders the bottom bar.
     *
     * @returns {Promise}
     */
    async renderBar() {
        const steps = this.current.steps;
        const {html} = await Templates.renderForPromise('local_annotator/tourbar', {
            name: this.current.name,
            step: this.step + 1,
            total: steps.length,
            percent: Math.round(((this.step + 1) / steps.length) * 100),
            hint: steps[this.step].hint || steps[this.step].quote,
            hasprev: this.step > 0,
            hasnext: this.step < steps.length - 1,
        });
        if (this.bar) {
            this.bar.remove();
        }
        const wrap = document.createElement('div');
        wrap.innerHTML = html.trim();
        this.bar = wrap.firstElementChild;
        document.body.appendChild(this.bar);
        this.bar.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-action]');
            if (!btn) {
                return;
            }
            if (btn.dataset.action === 'tour-next') {
                this.go(this.step + 1);
            } else if (btn.dataset.action === 'tour-prev') {
                this.go(this.step - 1);
            } else if (btn.dataset.action === 'tour-exit') {
                this.exit();
            }
        });
    }

    /**
     * Ends the tour.
     */
    exit() {
        this.current = null;
        if (this.bar) {
            this.bar.remove();
            this.bar = null;
        }
        this.studio.highlighter.setActive(null);
        try {
            window.sessionStorage.removeItem(KEY + this.studio.config.contextid);
        } catch {
            // Storage unavailable, nothing to clear.
        }
    }

    /**
     * Saves progress.
     *
     * @param {boolean} moved Whether the page is left for the step.
     */
    store(moved) {
        try {
            window.sessionStorage.setItem(KEY + this.studio.config.contextid,
                JSON.stringify({tourid: this.current.id, step: this.step, moved}));
        } catch {
            // Storage unavailable: the tour still works on this page.
        }
    }
}
