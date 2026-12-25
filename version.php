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
 * Version information for Annotator & Brainstorming Studio.
 *
 * Supports Moodle 5.0 up to and including Moodle 5.3 LTS. All four releases ship
 * Bootstrap 5.3, the Hooks API and core_external, so no branch-specific code paths are
 * required. From 5.1 the plugin lives under public/local/annotator.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_annotator';
$plugin->version   = 2026122500;
$plugin->release   = '1.0.8';
$plugin->requires  = 2025041400; // Moodle 5.0.
$plugin->supported = [500, 503];
$plugin->maturity  = MATURITY_STABLE;
