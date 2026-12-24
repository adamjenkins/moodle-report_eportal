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

namespace report_eportal;

use report_eportal\local\summary_cache;

/**
 * Event observers: keep the school view's course summary cache current.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Something the course summary counts has changed in a course: drop its cached figures.
     *
     * Registered for grades, grade items, enrolments, role assignments, course resets and
     * deletions, and mod_mexcbt's score_received (db/events.php).
     *
     * @param \core\event\base $event
     */
    public static function course_figures_changed(\core\event\base $event): void {
        summary_cache::purge_course((int)$event->courseid);
    }
}
