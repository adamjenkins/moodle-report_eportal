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
 * Event observers: changes that make a course's cached school-view figures stale.
 *
 * The mod_mexcbt event is a soft dependency: without mod_mexcbt it never fires.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\core\event\user_graded',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\grade_deleted',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\grade_item_updated',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\grade_item_deleted',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\user_enrolment_created',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\user_enrolment_updated',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\user_enrolment_deleted',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\role_assigned',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\role_unassigned',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\core\event\course_deleted',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
    [
        'eventname' => '\mod_mexcbt\event\score_received',
        'callback' => '\report_eportal\observer::course_figures_changed',
    ],
];
