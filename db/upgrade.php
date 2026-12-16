<?php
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
 * Upgrade steps.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Runs the upgrade steps between the installed version and this release.
 *
 * Version 1.0.0 is the first public release, so there is nothing to migrate yet. New
 * steps go below in ascending order, each closed by upgrade_plugin_savepoint(). Data
 * migrations on local_annotator_items must work in batches with recordsets because
 * the table can hold millions of rows on large sites.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_local_annotator_upgrade(int $oldversion): bool {
    global $DB;

    $dbman = $DB->get_manager();

    // Automatically generated Moodle v5.0.0 release upgrade line.
    // Put any upgrade step following this.

    if ($oldversion < 2026121102) {
        // NOT NULL char fields must not carry an empty string default: Oracle stores '' as NULL,
        // and the XMLDB checks report the mismatch. The code always writes these fields, so the
        // default is dropped. Existing rows already hold values and stay untouched.
        //
        // Moodle refuses to alter a column that is part of an index, so every index that covers
        // one of the fields is dropped first and recreated afterwards. The step is safe to run
        // again after a partial run: changing a default that is already gone is a no-op, and the
        // index checks only drop or add what is actually there or missing.
        $table = new xmldb_table('local_annotator_items');
        $fields = [
            new xmldb_field('tag', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'color'),
            new xmldb_field('labels', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'tag'),
            new xmldb_field('quoteprefix', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'quoteexact'),
            new xmldb_field('quotesuffix', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'quoteprefix'),
            new xmldb_field('blockkey', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'endoffset'),
        ];
        // All indexes of the table that contain one of the fields above (see install.xml).
        $indexes = [
            new xmldb_index('ctxblock', XMLDB_INDEX_NOTUNIQUE, ['contextid', 'blockkey']),
        ];

        foreach ($indexes as $index) {
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }
        }
        foreach ($fields as $field) {
            if ($dbman->field_exists($table, $field)) {
                $dbman->change_field_default($table, $field);
            }
        }
        foreach ($indexes as $index) {
            if (!$dbman->index_exists($table, $index)) {
                $dbman->add_index($table, $index);
            }
        }
        upgrade_plugin_savepoint(true, 2026121102, 'local', 'annotator');
    }

    return true;
}
