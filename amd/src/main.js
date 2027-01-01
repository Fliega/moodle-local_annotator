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
 * Entry point called by the footer hook on eligible reading pages.
 *
 * @module     local_annotator/main
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import * as Repository from 'local_annotator/repository';
import {prepare, tell} from 'local_annotator/request';
import Studio from 'local_annotator/studio';

/**
 * Starts the reading layer.
 *
 * Bails out quietly when the container is missing (a theme with a different layout, or a
 * page variant without content). Admins can set a container selector per module for such
 * themes in the advanced settings.
 *
 * @param {object} config {contextid, courseid, pagekey, pageurl, root, side}
 * @returns {Promise}
 */
export const init = async(config) => {
    if (document.body.dataset.lannotReady) {
        return;
    }
    const root = document.querySelector(config.root);
    if (!root) {
        return;
    }
    document.body.dataset.lannotReady = '1';
    const pending = new Pending('local_annotator/main:init');
    try {
        await prepare();
        const data = await Repository.getPage(config.contextid, config.pagekey);
        if (data.policy.mode === 'disabled') {
            return;
        }
        root.classList.add('lannot-root');
        const studio = new Studio(config, root, data);
        await studio.start();
    } catch (e) {
        tell(e);
    } finally {
        pending.resolve();
    }
};
