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
 * Navigation callbacks for the learning e-portal results report.
 *
 * The legacy extend_navigation_* callbacks are what core reports still use in 5.3
 * (public/report/progress/lib.php:35, public/report/insights/lib.php:83); no hook replaces them.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Add the report to the course navigation for teachers (class view) and students (own results).
 *
 * @param navigation_node $navigation the node to extend
 * @param stdClass $course the course
 * @param context $context the course context
 */
function report_eportal_extend_navigation_course($navigation, $course, $context) {
    if (has_capability('report/eportal:view', $context)) {
        $url = new moodle_url('/report/eportal/index.php', ['id' => $course->id]);
        $navigation->add(
            get_string('pluginname', 'report_eportal'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'report_eportal',
            new pix_icon('i/report', '')
        );
    } else if (has_capability('report/eportal:viewown', $context)) {
        $url = new moodle_url('/report/eportal/user.php', ['id' => $course->id]);
        $navigation->add(
            get_string('myresults', 'report_eportal'),
            $url,
            navigation_node::TYPE_SETTING,
            null,
            'report_eportal',
            new pix_icon('i/report', '')
        );
    }
}

/**
 * Add the school (category) view to the category navigation.
 *
 * @param navigation_node $navigation the node to extend
 * @param context_coursecat $context the category context
 */
function report_eportal_extend_navigation_category_settings($navigation, $context) {
    if (has_capability('report/eportal:viewcategory', $context)) {
        $url = new moodle_url('/report/eportal/category.php', ['id' => $context->instanceid]);
        $navigation->add_node(navigation_node::create(
            get_string('categoryview', 'report_eportal'),
            $url,
            navigation_node::NODETYPE_LEAF,
            null,
            'report_eportal',
            new pix_icon('i/report', '')
        ));
    }
}
