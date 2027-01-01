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
 * Margin Studio controller: ties the highlighter, the selection toolbar, the drawer, the
 * heatmap lens and guided tours together on one reading page.
 *
 * State lives in one Map of items keyed by id. Every change goes through the server first
 * and the UI is updated from the server response, so what the student sees is always what
 * was stored. Lists are re-rendered with one template call per tab; on pages with hundreds
 * of notes this is faster than patching individual cards and keeps the DOM simple.
 *
 * @module     local_annotator/studio
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* eslint-disable complexity, no-nested-ternary */

import Templates from 'core/templates';
import Notification from 'core/notification';
import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {getStrings} from 'core/str';
import {prefetchTemplates} from 'core/prefetch';
import * as Repository from 'local_annotator/repository';
import {tell} from 'local_annotator/request';
import Highlighter from 'local_annotator/highlighter';
import Popover from 'local_annotator/popover';
import Heatmap from 'local_annotator/heatmap';
import Tour from 'local_annotator/tour';

/** @type {string[]} Semantic tags, mirrors annotation_manager::TAGS. */
const TAGS = ['concept', 'evidence', 'definition', 'question', 'confused', 'idea', 'examfocus'];

/** @type {string[]} Strings used by this module. */
const STRINGS = [
    'highlight', 'emptymine', 'emptyclass', 'emptyteaching', 'composepersonal', 'composeshared', 'composeprompt',
    'composeteacher', 'editnote', 'confirmdeletetitle', 'confirmdelete', 'saved', 'deleted', 'pendingnotice',
    'highlightsaved', 'sharednotice', 'drawerclosed', ...TAGS.map((t) => 'tag_' + t),
];

export default class Studio {

    /**
     * Constructor.
     *
     * @param {object} config Page config from the footer hook.
     * @param {HTMLElement} root Reading container.
     * @param {object} data Response of get_page_annotations.
     */
    constructor(config, root, data) {
        this.config = config;
        this.root = root;
        this.data = data;
        this.policy = data.policy;
        this.items = new Map(data.items.map((i) => [i.id, i]));
        this.str = {};
        this.tab = 'mine';
        this.pendingRange = null;
        this.pendingAnchor = null;
        this.composer = null;
        this.drawer = null;
        this.launcher = null;
        this.saving = new Set();
        /** @type {Map<string, object>} Typed texts of notes that were closed before they were saved. */
        this.drafts = new Map();
        this.rtf = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, {numeric: 'auto'});
    }

    /**
     * Builds the UI.
     *
     * @returns {Promise}
     */
    async start() {
        const values = await getStrings(STRINGS.map((key) => ({key, component: 'local_annotator'})));
        STRINGS.forEach((key, i) => {
            this.str[key] = values[i];
        });
        this.tags = TAGS.map((tag) => ({tag, label: this.str['tag_' + tag]}));

        await this.renderDrawer();
        // A note can be written after the connection was lost, so its form has to be here before.
        prefetchTemplates(['local_annotator/composer', 'local_annotator/thread']);

        this.highlighter = new Highlighter(this.root, {
            onSelect: (range, rect) => this.onSelect(range, rect),
            onClear: () => this.popover.hide(),
            onActivate: (id) => this.openItem(id),
        }, {highlight: this.str.highlight});

        this.popover = new Popover({
            palette: this.data.palette,
            tags: this.tags,
            canhighlight: this.policy.canhighlight,
            canshare: this.policy.canshare,
            canprompt: this.policy.canprompt && !this.policy.readonly,
            canteachernotes: this.policy.canteachernotes,
        }, {
            onColor: (color, tag) => this.quickHighlight(color, tag),
            onCompose: (visibility, tag) => this.openComposer({visibility, tag}),
        });
        await this.popover.render();

        this.highlighter.paintAll([...this.items.values()]);
        await this.renderLists();

        if (this.policy.canheatmap) {
            this.heatmap = new Heatmap(this);
        }
        if (this.data.tours.length) {
            this.tour = new Tour(this, this.data.tours);
            await this.tour.renderList();
            this.tour.resume();
        }
        this.handleHash();
        window.addEventListener('hashchange', () => this.handleHash());
    }

    /**
     * Renders the drawer shell and wires its events.
     *
     * @returns {Promise}
     */
    async renderDrawer() {
        const p = this.policy;
        const context = {
            side: this.config.side,
            collaborative: p.collaborative,
            canteachernotes: p.canteachernotes,
            canheatmap: p.canheatmap,
            readonly: p.readonly,
            locked: p.locked,
            expired: p.expired,
            notstarted: p.notstarted,
            timestartformatted: p.timestart ? new Date(p.timestart * 1000).toLocaleString() : '',
            premoderation: p.premoderation && p.canshare && !p.canmoderate,
            blindlocked: this.data.blindlocked,
            studyhuburl: this.data.studyhuburl,
            workshopurl: this.data.workshopurl,
        };
        const {html, js} = await Templates.renderForPromise('local_annotator/drawer', context);
        await Templates.appendNodeContents(document.body, html, js);
        this.launcher = document.querySelector('.lannot-launcher');
        this.drawer = document.getElementById('lannot-drawer');

        this.launcher.addEventListener('click', () => this.toggleDrawer());
        this.drawer.addEventListener('click', (e) => this.onDrawerClick(e));
        this.drawer.addEventListener('submit', (e) => this.onDrawerSubmit(e));
        this.drawer.addEventListener('keydown', (e) => this.onDrawerKey(e));
        this.drawer.querySelector('[data-region="search"]').addEventListener('input', () => this.renderList('mine'));
        document.addEventListener('keydown', (e) => {
            if (e.altKey && e.shiftKey && e.code === 'KeyM') {
                e.preventDefault();
                this.toggleDrawer();
            }
        });
    }

    /**
     * Opens or closes the drawer, moving focus in and back out.
     *
     * @param {boolean|null} open
     */
    toggleDrawer(open = null) {
        const show = open === null ? this.drawer.hidden : open;
        this.drawer.hidden = !show;
        this.launcher.setAttribute('aria-expanded', show ? 'true' : 'false');
        document.body.classList.toggle('lannot-drawer-open', show);
        document.body.classList.toggle('lannot-drawer-open--' + this.config.side, show);
        if (show) {
            this.drawer.focus();
        } else {
            this.highlighter.setActive(null);
            this.launcher.focus();
        }
    }

    /**
     * Switches the visible tab.
     *
     * @param {string} tab
     */
    selectTab(tab) {
        this.tab = tab;
        this.drawer.querySelectorAll('[role="tab"]').forEach((t) => {
            const selected = t.dataset.tab === tab;
            t.setAttribute('aria-selected', selected ? 'true' : 'false');
            t.tabIndex = selected ? 0 : -1;
        });
        this.drawer.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== tab;
        });
        if (this.heatmap) {
            if (tab === 'heatmap') {
                this.heatmap.open();
            }
        }
    }

    /**
     * Which tab an item belongs to.
     *
     * @param {object} item
     * @returns {string}
     */
    tabOf(item) {
        if (item.visibility === 'teacher') {
            return 'teaching';
        }
        if (item.visibility === 'prompt' || (item.visibility === 'shared' && !item.isown)) {
            return 'class';
        }
        return 'mine';
    }

    /**
     * Template context of one card.
     *
     * @param {object} item
     * @returns {object}
     */
    cardContext(item) {
        const p = this.policy;
        const social = item.visibility === 'shared' || item.visibility === 'prompt';
        const tag = this.tags.find((t) => t.tag === item.tag);
        const reactions = this.data.reactions.map((r) => {
            const state = item.reactions.find((x) => x.type === r.type) || {count: 0, mine: false};
            return {type: r.type, label: r.label, count: state.count, mine: state.mine};
        });
        return {
            id: item.id,
            color: item.color,
            exact: item.exact.length > 240 ? item.exact.slice(0, 237) + '…' : item.exact,
            authorname: item.authorname,
            authorinitials: item.authorinitials,
            isprompt: item.visibility === 'prompt',
            isfeatured: item.featured,
            ispending: item.status === 1,
            ispersonal: item.visibility === 'personal',
            isownshared: item.isown && item.visibility === 'shared' && item.status === 0,
            isteacher: item.visibility === 'teacher',
            isshared: item.visibility === 'shared',
            orphan: this.highlighter.orphans.has(item.id),
            notehtml: item.notehtml,
            labels: item.labels ? item.labels.split(' ').map((label) => ({label})) : [],
            hastag: !!tag,
            tag: item.tag,
            taglabel: tag ? tag.label : '',
            reactions,
            canreact: social && reactions.length > 0 && p.canreply && item.status === 0,
            replycount: item.replycount,
            canreply: social && item.status === 0 && (p.canreply || item.replycount > 0),
            canedit: item.canedit,
            candelete: item.candelete,
            canshare: item.isown && item.visibility === 'personal' && p.canshare,
            canmoderate: social && p.canmoderate,
            locked: item.locked,
            timeago: this.timeago(item.timemodified),
        };
    }

    /**
     * Relative time label.
     *
     * @param {number} timestamp
     * @returns {string}
     */
    timeago(timestamp) {
        const diff = timestamp - Math.floor(Date.now() / 1000);
        const abs = Math.abs(diff);
        const units = [[60, 'second', 1], [3600, 'minute', 60], [86400, 'hour', 3600], [604800, 'day', 86400],
            [2629800, 'week', 604800], [31557600, 'month', 2629800], [Infinity, 'year', 31557600]];
        for (const [limit, unit, size] of units) {
            if (abs < limit) {
                return this.rtf.format(Math.round(diff / size), unit);
            }
        }
        return '';
    }

    /**
     * Renders all tabs and counters.
     *
     * @returns {Promise}
     */
    async renderLists() {
        await Promise.all(['mine', 'class', 'teaching'].map((tab) => this.renderList(tab)));
        const count = [...this.items.values()].filter((i) => this.tabOf(i) === 'mine').length;
        this.launcher.querySelector('[data-region="launcher-count"]').textContent = count;
    }

    /**
     * Renders one tab.
     *
     * @param {string} tab
     * @returns {Promise}
     */
    async renderList(tab) {
        const region = this.drawer.querySelector('[data-region="list-' + tab + '"]');
        if (!region) {
            return;
        }
        let list = [...this.items.values()].filter((i) => this.tabOf(i) === tab);
        if (tab === 'mine') {
            const q = (this.drawer.querySelector('[data-region="search"]').value || '').trim().toLowerCase();
            if (q) {
                list = list.filter((i) => (i.exact + ' ' + (i.note || '') + ' ' + i.labels).toLowerCase().includes(q));
            }
            list.sort((a, b) => a.start - b.start);
        } else {
            list.sort((a, b) => (b.visibility === 'prompt') - (a.visibility === 'prompt')
                || b.featured - a.featured || a.start - b.start);
        }
        const counter = this.drawer.querySelector('[data-region="count-' + tab + '"]');
        if (counter) {
            counter.textContent = [...this.items.values()].filter((i) => this.tabOf(i) === tab).length;
        }
        const {html, js} = await Templates.renderForPromise('local_annotator/cards', {
            cards: list.map((i) => this.cardContext(i)),
            empty: this.str['empty' + tab],
        });
        // Open threads move to the new cards, because a reply may have been started there.
        const threads = [...region.querySelectorAll('[data-region="thread"]:not([hidden])')];
        const focused = document.activeElement;
        await Templates.replaceNodeContents(region, html, js);
        threads.forEach((thread) => {
            const card = region.querySelector('[data-region="thread"]#' + thread.id)?.closest('.lannot-card');
            if (card) {
                card.querySelector('[data-region="thread"]').replaceWith(thread);
                card.querySelector('[data-action="thread"]')?.setAttribute('aria-expanded', 'true');
                if (thread.contains(focused)) {
                    focused.focus();
                }
            }
        });
    }

    /**
     * Selection inside the container.
     *
     * @param {Range} range
     * @param {DOMRect} rect
     */
    onSelect(range, rect) {
        this.pendingRange = range;
        this.popover.show(rect);
    }

    /**
     * Creates a private highlight straight from a colour swatch.
     *
     * @param {string} color
     * @param {string} tag
     * @returns {Promise}
     */
    async quickHighlight(color, tag) {
        const anchor = this.pendingRange ? this.highlighter.describe(this.pendingRange) : null;
        this.popover.hide();
        if (!anchor) {
            return;
        }
        if (await this.save({visibility: 'personal', color, tag, note: '', labels: ''}, anchor)) {
            this.toast(this.str.highlightsaved);
            window.getSelection().removeAllRanges();
        }
    }

    /**
     * Opens the composer for a new annotation or for editing one.
     *
     * @param {object} options {visibility, tag, item}
     * @returns {Promise}
     */
    async openComposer(options) {
        const item = options.item || null;
        if (!item) {
            this.pendingAnchor = this.pendingRange ? this.highlighter.describe(this.pendingRange) : null;
            if (!this.pendingAnchor) {
                return;
            }
        }
        this.popover.hide();
        this.keepDraft();
        const visibility = item ? item.visibility : options.visibility;
        const key = item ? 'edit:' + item.id : JSON.stringify([visibility, this.pendingAnchor.start, this.pendingAnchor.exact]);
        const saved = {note: item ? (item.note || '') : '', labels: item ? item.labels : ''};
        this.composer = {
            key,
            saved,
            item,
            visibility,
            tag: item ? item.tag : (options.tag || ''),
            color: item ? item.color : (visibility === 'prompt' ? 'yellow' : this.defaultColor(options.tag)),
        };
        const titles = {personal: 'composepersonal', shared: 'composeshared', prompt: 'composeprompt',
            teacher: 'composeteacher'};
        const context = {
            editing: !!item,
            title: item ? this.str.editnote : this.str[titles[visibility]],
            exact: (item ? item.exact : this.pendingAnchor.exact).slice(0, 300),
            ...saved,
            ...this.drafts.get(key),
            visibility,
            ispersonal: visibility === 'personal',
            isshared: visibility === 'shared',
            isprompt: visibility === 'prompt',
            isteacher: visibility === 'teacher',
            canshare: this.policy.canshare && ['personal', 'shared'].includes(visibility),
            grouped: false,
        };
        const region = this.drawer.querySelector('[data-region="composer"]');
        const {html, js} = await Templates.renderForPromise('local_annotator/composer', context);
        await Templates.replaceNodeContents(region, html, js);
        this.toggleDrawer(true);
        if (!item) {
            this.selectTab(visibility === 'teacher' ? 'teaching' : (visibility === 'personal' ? 'mine' : 'class'));
        }
        region.querySelector('textarea').focus();
    }

    /**
     * Picks a colour that matches a tag, so a "question" note is pink without extra clicks.
     *
     * @param {string} tag
     * @returns {string}
     */
    defaultColor(tag) {
        return {question: 'pink', confused: 'pink', definition: 'blue', evidence: 'green', examfocus: 'purple'}[tag]
            || 'yellow';
    }

    /**
     * Remembers what was typed into the open composer. It is there again when the same note is opened.
     */
    keepDraft() {
        const form = this.drawer.querySelector('[data-region="composerform"]');
        if (!this.composer || !form) {
            return;
        }
        const {key, saved} = this.composer;
        const note = form.querySelector('[data-region="note"]').value;
        const labels = form.querySelector('[data-region="labels"]')?.value ?? saved.labels;
        if (note !== saved.note || labels !== saved.labels) {
            this.drafts.set(key, {note, labels});
        } else {
            this.drafts.delete(key);
        }
    }

    /**
     * Closes the composer.
     */
    closeComposer() {
        this.composer = null;
        this.pendingAnchor = null;
        const region = this.drawer.querySelector('[data-region="composer"]');
        region.innerHTML = '';
    }

    /**
     * Saves a new annotation and paints it.
     *
     * @param {object} fields visibility, color, tag, note, labels, blindfirst
     * @param {object} anchor
     * @returns {Promise<object|null>}
     */
    async save(fields, anchor) {
        // A double click on a colour sends the same passage twice while the first reply is still on its way.
        const key = JSON.stringify([fields.visibility, anchor]);
        if (this.saving.has(key)) {
            return null;
        }
        this.saving.add(key);
        const pending = new Pending('local_annotator/save');
        try {
            const item = await Repository.createAnnotation({
                contextid: this.config.contextid,
                pagekey: this.config.pagekey,
                pageurl: this.config.pageurl,
                visibility: fields.visibility,
                color: fields.color,
                tag: fields.tag || '',
                labels: fields.labels || '',
                note: fields.note || '',
                blindfirst: !!fields.blindfirst,
                anchor,
            });
            this.items.set(item.id, item);
            this.highlighter.paint(item);
            await this.renderLists();
            if (item.status === 1) {
                this.announce(this.str.pendingnotice);
                Notification.addNotification({message: this.str.pendingnotice, type: 'info'});
            }
            return item;
        } catch (e) {
            tell(e);
            return null;
        } finally {
            this.saving.delete(key);
            pending.resolve();
        }
    }

    /**
     * Opens the drawer on an item and highlights its card.
     *
     * @param {number} id
     * @returns {Promise}
     */
    async openItem(id) {
        const item = this.items.get(id);
        if (!item) {
            return;
        }
        this.toggleDrawer(true);
        this.selectTab(this.tabOf(item));
        this.highlighter.setActive(id);
        const card = this.drawer.querySelector('.lannot-card[data-id="' + id + '"]');
        if (card) {
            card.scrollIntoView({block: 'nearest'});
            card.classList.add('lannot-card--active');
            setTimeout(() => card.classList.remove('lannot-card--active'), 1600);
            const quote = card.querySelector('.lannot-card__quote');
            if (quote) {
                quote.focus();
            }
        }
    }

    /**
     * Click delegation inside the drawer.
     *
     * @param {Event} e
     * @returns {Promise}
     */
    async onDrawerClick(e) {
        const btn = e.target.closest('[data-action], [role="tab"], [data-visibility]');
        // The second click of a double click must not take the first one back.
        if (!btn || btn.dataset.busy) {
            return;
        }
        btn.dataset.busy = '1';
        try {
            await this.act(btn);
        } finally {
            delete btn.dataset.busy;
        }
    }

    /**
     * Does what a button in the drawer stands for.
     *
     * @param {HTMLElement} btn
     * @returns {Promise}
     */
    async act(btn) {
        if (btn.getAttribute('role') === 'tab') {
            this.selectTab(btn.dataset.tab);
            return;
        }
        if (btn.classList.contains('lannot-seg__opt') && btn.dataset.visibility) {
            btn.parentElement.querySelectorAll('[role="radio"]').forEach((o) => o.setAttribute('aria-checked', 'false'));
            btn.setAttribute('aria-checked', 'true');
            if (this.composer) {
                this.composer.visibility = btn.dataset.visibility;
            }
            return;
        }
        const card = btn.closest('.lannot-card');
        const id = card ? parseInt(card.dataset.id, 10) : 0;
        const item = id ? this.items.get(id) : null;

        switch (btn.dataset.action) {
            case 'close-drawer':
                this.toggleDrawer(false);
                break;
            case 'toggle-help': {
                const help = this.drawer.querySelector('#lannot-help');
                help.hidden = !help.hidden;
                btn.setAttribute('aria-expanded', help.hidden ? 'false' : 'true');
                break;
            }
            case 'cancel-compose':
                this.drafts.delete(this.composer?.key);
                this.closeComposer();
                break;
            case 'jump':
                if (item && !this.highlighter.focus(id)) {
                    this.announce(this.str.highlight);
                }
                this.highlighter.setActive(id);
                break;
            case 'edit':
                await this.openComposer({item});
                break;
            case 'share':
                if (await this.update(item, {visibility: 'shared'})) {
                    this.toast(this.str.sharednotice);
                }
                break;
            case 'delete':
                await this.remove(item);
                break;
            case 'react':
                await this.react(item, btn);
                break;
            case 'thread':
                await this.toggleThread(card, item, btn);
                break;
            case 'delete-reply':
                await this.deleteReply(card, item, btn);
                break;
            case 'modmenu': {
                const menu = card.querySelector('.lannot-modmenu');
                menu.hidden = !menu.hidden;
                btn.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
                break;
            }
            case 'mod':
                await this.moderate(item, btn.dataset.mod);
                break;
        }
    }

    /**
     * Form submits inside the drawer: composer and reply forms.
     *
     * @param {Event} e
     * @returns {Promise}
     */
    async onDrawerSubmit(e) {
        e.preventDefault();
        const form = e.target;
        // The second click of a double click must not post the note again.
        if (form.dataset.busy) {
            return;
        }
        form.dataset.busy = '1';
        try {
            await this.submitForm(form);
        } finally {
            delete form.dataset.busy;
        }
    }

    /**
     * Saves the composer or a reply. The text stays in the form when it could not be saved.
     *
     * @param {HTMLFormElement} form
     */
    async submitForm(form) {
        if (form.dataset.region === 'composerform' && this.composer) {
            const note = form.querySelector('[data-region="note"]').value;
            const labelsfield = form.querySelector('[data-region="labels"]');
            const labels = labelsfield ? labelsfield.value : '';
            const blind = form.querySelector('[data-region="blindfirst"]');
            const c = this.composer;
            if (c.item) {
                const changes = {note, labels};
                if (c.visibility !== c.item.visibility) {
                    changes.visibility = c.visibility;
                }
                if (!await this.update(c.item, changes)) {
                    return;
                }
                this.toast(this.str.saved);
            } else {
                const saved = await this.save({visibility: c.visibility, color: c.color, tag: c.tag, note, labels,
                    blindfirst: blind && blind.checked}, this.pendingAnchor);
                if (!saved) {
                    return;
                }
                if (this.composer === c) {
                    window.getSelection().removeAllRanges();
                    // An own shared note is listed with the own notes, not on the tab where it was written.
                    this.selectTab(this.tabOf(saved));
                }
                this.announce(this.str.saved);
            }
            this.drafts.delete(c.key);
            // Another note may have been started while this one was saved.
            if (this.composer === c) {
                this.closeComposer();
            }
        } else if (form.dataset.region === 'replyform') {
            const card = form.closest('.lannot-card');
            const item = this.items.get(parseInt(card.dataset.id, 10));
            const textarea = form.querySelector('textarea');
            if (!textarea.value.trim()) {
                return;
            }
            try {
                await Repository.addReply(item.id, textarea.value);
                // The reply is stored. If the thread cannot be loaded now, it must not be sent again.
                textarea.value = '';
                item.replycount++;
                await this.loadThread(card, item);
            } catch (err) {
                tell(err);
            }
        }
    }

    /**
     * Keyboard support inside the drawer: roving tabs and Escape.
     *
     * @param {KeyboardEvent} e
     */
    onDrawerKey(e) {
        if (e.key === 'Escape') {
            if (this.composer) {
                this.keepDraft();
                this.closeComposer();
            } else {
                this.toggleDrawer(false);
            }
            e.preventDefault();
            return;
        }
        const tab = e.target.closest('[role="tab"]');
        if (tab && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) {
            const tabs = [...this.drawer.querySelectorAll('[role="tab"]')];
            const next = tabs[(tabs.indexOf(tab) + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
            this.selectTab(next.dataset.tab);
            next.focus();
            e.preventDefault();
        }
    }

    /**
     * Updates an item on the server and in the UI.
     *
     * @param {object} item
     * @param {object} changes
     * @returns {Promise<boolean>} True when the server accepted the change.
     */
    async update(item, changes) {
        try {
            const updated = await Repository.updateAnnotation({id: item.id, ...changes});
            this.items.set(updated.id, updated);
            this.highlighter.restyle(updated);
            await this.renderLists();
            if (updated.status === 1 && changes.visibility === 'shared') {
                Notification.addNotification({message: this.str.pendingnotice, type: 'info'});
            }
            return true;
        } catch (e) {
            tell(e);
            return false;
        }
    }

    /**
     * Visible confirmation plus a screen reader announcement.
     *
     * @param {string} message
     */
    toast(message) {
        addToast(message);
        this.announce(message);
    }

    /**
     * Deletes an item after confirmation.
     *
     * @param {object} item
     * @returns {Promise}
     */
    async remove(item) {
        try {
            await Notification.saveCancelPromise(this.str.confirmdeletetitle, this.str.confirmdelete, this.str.confirmdeletetitle);
        } catch {
            return;
        }
        try {
            await Repository.deleteAnnotation(item.id);
            this.items.delete(item.id);
            this.highlighter.unpaint(item.id);
            await this.renderLists();
            this.toast(this.str.deleted);
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Toggles a reaction.
     *
     * @param {object} item
     * @param {HTMLElement} btn
     * @returns {Promise}
     */
    async react(item, btn) {
        try {
            const result = await Repository.toggleReaction(item.id, btn.dataset.reaction);
            const entry = item.reactions.find((r) => r.type === btn.dataset.reaction);
            if (entry) {
                entry.count = result.count;
                entry.mine = result.active;
            } else {
                item.reactions.push({type: btn.dataset.reaction, count: result.count, mine: result.active});
            }
            btn.setAttribute('aria-pressed', result.active ? 'true' : 'false');
            btn.querySelector('.lannot-pill__count').textContent = result.count;
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Opens or closes the reply thread of a card.
     *
     * @param {HTMLElement} card
     * @param {object} item
     * @param {HTMLElement} btn
     * @returns {Promise}
     */
    async toggleThread(card, item, btn) {
        const region = card.querySelector('[data-region="thread"]');
        if (!region.hidden) {
            region.hidden = true;
            btn.setAttribute('aria-expanded', 'false');
            return;
        }
        btn.setAttribute('aria-expanded', 'true');
        await this.loadThread(card, item);
        region.hidden = false;
        const textarea = region.querySelector('textarea');
        if (textarea) {
            textarea.focus();
        }
    }

    /**
     * Loads and renders a thread.
     *
     * @param {HTMLElement} card
     * @param {object} item
     * @returns {Promise}
     */
    async loadThread(card, item) {
        try {
            const thread = await Repository.getThread(item.id);
            const {html, js} = await Templates.renderForPromise('local_annotator/thread', {
                itemid: item.id,
                replies: thread.replies.map((r) => ({...r, timeago: this.timeago(r.timecreated)})),
                blindlocked: thread.blindlocked,
                hiddencount: thread.hiddencount,
                canreply: thread.canreply,
            });
            // The list may have been drawn again in the meantime.
            const region = (card.isConnected ? card : this.drawer).querySelector('#lannot-thread-' + item.id);
            if (region) {
                await Templates.replaceNodeContents(region, html, js);
            }
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Deletes a reply.
     *
     * @param {HTMLElement} card
     * @param {object} item
     * @param {HTMLElement} btn
     * @returns {Promise}
     */
    async deleteReply(card, item, btn) {
        const li = btn.closest('[data-replyid]');
        try {
            await Notification.saveCancelPromise(this.str.confirmdeletetitle, this.str.confirmdelete, this.str.confirmdeletetitle);
        } catch {
            return;
        }
        try {
            await Repository.deleteReply(parseInt(li.dataset.replyid, 10));
            item.replycount = Math.max(0, item.replycount - 1);
            await this.loadThread(card, item);
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Moderation action on an item.
     *
     * @param {object} item
     * @param {string} action
     * @returns {Promise}
     */
    async moderate(item, action) {
        try {
            await Repository.moderate(item.id, action);
            if (action === 'hide') {
                this.items.delete(item.id);
                this.highlighter.unpaint(item.id);
            } else {
                item.status = 0;
                item.featured = action === 'feature' ? true : (action === 'unfeature' ? false : item.featured);
                item.locked = action === 'lock' ? true : (action === 'unlock' ? false : item.locked);
                this.highlighter.restyle(item);
            }
            await this.renderLists();
        } catch (e) {
            tell(e);
        }
    }

    /**
     * Handles #lannot-ID links from the study hub, notifications and tours.
     */
    handleHash() {
        const match = /^#lannot-(\d+)$/.exec(window.location.hash);
        if (!match) {
            return;
        }
        const id = parseInt(match[1], 10);
        if (this.highlighter.focus(id)) {
            this.openItem(id);
        }
    }

    /**
     * Programmatic selection, used by the heatmap "post prompt" action.
     *
     * @param {Range} range
     * @returns {Promise}
     */
    async composeFor(range) {
        this.pendingRange = range;
        await this.openComposer({visibility: 'prompt'});
    }

    /**
     * Screen reader announcement.
     *
     * @param {string} message
     */
    announce(message) {
        const region = this.drawer.querySelector('[data-region="announce"]');
        region.textContent = '';
        setTimeout(() => {
            region.textContent = message;
        }, 50);
    }
}
