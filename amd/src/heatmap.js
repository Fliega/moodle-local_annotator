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
 * Teacher heatmap lens: shades paragraphs by engagement or confusion.
 *
 * Shading uses a CSS custom property on the block element (--lannot-heat, 0..1) and one
 * class, so the reading content itself is never rewritten and switching the lens off
 * leaves no trace. Colours run from a cool blue for low activity through amber to red
 * for confusion hotspots; hotspots also get a small badge with their counts, because
 * colour alone is not accessible.
 *
 * @module     local_annotator/heatmap
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Templates from 'core/templates';
import {getString} from 'core/str';
import * as Repository from 'local_annotator/repository';
import {tell} from 'local_annotator/request';
import {elementOfBlockKey, buildIndex, rangeOf} from 'local_annotator/anchoring';
import Config from 'core/config';

export default class Heatmap {

    /**
     * Constructor.
     *
     * @param {object} studio The page controller.
     */
    constructor(studio) {
        this.studio = studio;
        this.active = false;
        this.mode = 'confusion';
        this.groupid = 0;
        this.opacity = 60;
        this.data = null;
        this.bound = false;
        this.request = 0;
    }

    /**
     * Called when the Heatmap tab opens: loads data and switches the lens on.
     *
     * @returns {Promise}
     */
    async open() {
        if (!this.data) {
            this.active = true;
            await this.load();
        }
    }

    /**
     * Fetches the aggregates and renders panel and overlay.
     *
     * @returns {Promise}
     */
    async load() {
        const request = ++this.request;
        try {
            const data = await Repository.getHeatmap(this.studio.config.contextid, this.studio.config.pagekey, this.groupid);
            // Another group was chosen in the meantime.
            if (request !== this.request) {
                return;
            }
            this.data = data;
            this.groupid = this.data.groupid;
            await this.renderPanel();
            this.apply();
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Renders the controls.
     *
     * @returns {Promise}
     */
    async renderPanel() {
        const region = this.studio.drawer.querySelector('[data-region="heatmap"]');
        const root = this.studio.root;
        const hotspots = this.data.blocks
            .filter((b) => this.mode === 'engagement' || b.confused > 0)
            .slice(0, 8)
            .map((b, i) => {
                const el = elementOfBlockKey(root, b.blockkey);
                const text = el ? el.textContent.trim().replace(/\s+/g, ' ') : '';
                return {...b, rank: i + 1, quote: text.length > 90 ? text.slice(0, 87) + '…' : text};
            })
            .filter((b) => b.quote !== '');
        const url = new URL(Config.wwwroot + '/local/annotator/export.php');
        url.searchParams.set('id', this.studio.config.courseid);
        url.searchParams.set('format', 'heatmapcsv');
        url.searchParams.set('contextid', this.studio.config.contextid);
        url.searchParams.set('pagekey', this.studio.config.pagekey);
        url.searchParams.set('sesskey', Config.sesskey);
        const {html, js} = await Templates.renderForPromise('local_annotator/heatmap_panel', {
            active: this.active,
            confusion: this.mode === 'confusion',
            opacity: this.opacity,
            groups: this.data.groups.map((g) => ({...g, selected: g.id === this.groupid})),
            hasgroups: this.data.groups.length > 0,
            annotators: this.data.totals.annotators,
            confused: this.data.totals.confused,
            unanswered: this.data.totals.unanswered,
            threshold: this.data.totals.threshold,
            hotspots,
            exporturl: url.toString(),
            canprompt: this.studio.policy.canprompt && !this.studio.policy.readonly,
        });
        await Templates.replaceNodeContents(region, html, js);
        if (!this.bound) {
            this.bind(region);
            this.bound = true;
        }
    }

    /**
     * Control events, delegated on the panel region.
     *
     * @param {HTMLElement} region
     */
    bind(region) {
        region.addEventListener('change', async(e) => {
            if (e.target.matches('[data-region="heat-on"]')) {
                this.active = e.target.checked;
                this.apply();
            } else if (e.target.matches('[data-region="heat-group"]')) {
                this.groupid = parseInt(e.target.value, 10);
                await this.load();
            }
        });
        region.addEventListener('input', (e) => {
            if (e.target.matches('[data-region="heat-opacity"]')) {
                this.opacity = parseInt(e.target.value, 10);
                this.studio.root.style.setProperty('--lannot-heat-opacity', (this.opacity / 100).toString());
            }
        });
        region.addEventListener('click', async(e) => {
            const modebtn = e.target.closest('[data-heatmode]');
            if (modebtn) {
                this.mode = modebtn.dataset.heatmode;
                await this.renderPanel();
                this.apply();
                return;
            }
            const spot = e.target.closest('.lannot-hotspot');
            if (!spot) {
                return;
            }
            const el = elementOfBlockKey(this.studio.root, spot.dataset.blockkey);
            if (!el) {
                return;
            }
            if (e.target.closest('[data-action="heat-jump"]')) {
                el.scrollIntoView({block: 'center'});
                el.classList.add('lannot-heat--focus');
                setTimeout(() => el.classList.remove('lannot-heat--focus'), 1500);
            } else if (e.target.closest('[data-action="heat-prompt"]')) {
                const index = buildIndex(this.studio.root);
                const first = index.nodes.find((n) => el.contains(n.node));
                const last = [...index.nodes].reverse().find((n) => el.contains(n.node));
                const range = first && last ? rangeOf(index, first.start, last.end) : null;
                if (range) {
                    await this.studio.composeFor(range);
                }
            }
        });
    }

    /**
     * Applies or removes the shading.
     */
    apply() {
        const root = this.studio.root;
        root.querySelectorAll('.lannot-heat').forEach((el) => {
            el.classList.remove('lannot-heat', 'lannot-heat--hot');
            el.style.removeProperty('--lannot-heat');
            el.removeAttribute('data-lannot-heatlabel');
        });
        root.classList.toggle('lannot-heat-on', this.active);
        if (!this.active || !this.data) {
            return;
        }
        root.style.setProperty('--lannot-heat-opacity', (this.opacity / 100).toString());
        this.data.blocks.forEach(async(block) => {
            const el = elementOfBlockKey(root, block.blockkey);
            if (!el) {
                return;
            }
            const value = this.mode === 'confusion' ? Math.min(1, block.confusionratio * 0.6 + block.intensity * 0.4)
                : block.intensity;
            el.classList.add('lannot-heat');
            el.style.setProperty('--lannot-heat', value.toFixed(3));
            if (this.mode === 'confusion' && block.confused > 0 && value >= 0.5) {
                el.classList.add('lannot-heat--hot');
                el.dataset.lannotHeatlabel = await getString('heatbadge', 'local_annotator', {
                    highlights: block.highlights, confused: block.confused, unanswered: block.unanswered,
                });
            }
        });
    }
}
