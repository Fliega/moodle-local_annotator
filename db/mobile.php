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
 * Mobile app support: a read only Study notes tab in the course.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'local_annotator' => [
        'handlers' => [
            'studynotes' => [
                'delegate' => 'CoreCourseOptionsDelegate',
                'method' => 'mobile_course_view',
                'displaydata' => [
                    'title' => 'mobilestudynotes',
                    'class' => 'local-annotator-mobile',
                ],
                'priority' => 400,
            ],
        ],
        'lang' => [
            ['mobilestudynotes', 'local_annotator'],
            ['mobilenonotes', 'local_annotator'],
        ],
    ],
];
