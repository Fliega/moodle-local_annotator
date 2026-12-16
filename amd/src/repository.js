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
 * Thin wrappers around the plugin's external functions.
 *
 * @module     local_annotator/repository
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';

/**
 * Calls one external function.
 *
 * @param {string} methodname Without the local_annotator_ prefix.
 * @param {object} args
 * @returns {Promise}
 */
const call = (methodname, args) => Ajax.call([{methodname: 'local_annotator_' + methodname, args}])[0];

export const getPage = (contextid, pagekey) => call('get_page_annotations', {contextid, pagekey});
export const createAnnotation = (args) => call('create_annotation', args);
export const updateAnnotation = (args) => call('update_annotation', args);
export const deleteAnnotation = (id) => call('delete_annotation', {id});
export const getThread = (itemid) => call('get_thread', {itemid});
export const addReply = (itemid, body) => call('add_reply', {itemid, body});
export const deleteReply = (id) => call('delete_reply', {id});
export const toggleReaction = (itemid, reaction) => call('toggle_reaction', {itemid, reaction});
export const moderate = (itemid, action, replyid = 0) => call('moderate', {itemid, action, replyid});
export const getHeatmap = (contextid, pagekey, groupid) => call('get_heatmap', {contextid, pagekey, groupid});
export const moveCard = (courseid, itemid, columnid, position) =>
    call('board_move_card', {courseid, itemid, columnid, position});
export const boardColumn = (courseid, action, columnid, name, position) =>
    call('board_column', {courseid, action, columnid, name, position});
export const setLock = (contextid, locked) => call('set_lock', {contextid, locked});
