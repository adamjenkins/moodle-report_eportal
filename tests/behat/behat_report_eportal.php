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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Behat page resolvers for report_eportal.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_report_eportal extends behat_base {
    /**
     * Resolve "report_eportal > <page>" URLs.
     *
     * - "Class view": identifier = course shortname;
     * - "Student view": identifier = "<course shortname>/<username>";
     * - "Category view": identifier = category idnumber.
     *
     * @param string $type page type
     * @param string $identifier page identifier
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        switch (strtolower($type)) {
            case 'class view':
                $courseid = $this->get_course_id($identifier);
                return new moodle_url('/report/eportal/index.php', ['id' => $courseid]);
            case 'student view':
                [$shortname, $username] = explode('/', $identifier, 2);
                $courseid = $this->get_course_id($shortname);
                $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
                return new moodle_url('/report/eportal/user.php', ['id' => $courseid, 'userid' => $userid]);
            case 'category view':
                $categoryid = $DB->get_field('course_categories', 'id', ['idnumber' => $identifier], MUST_EXIST);
                return new moodle_url('/report/eportal/category.php', ['id' => $categoryid]);
            default:
                throw new Exception("Unrecognised report_eportal page type '{$type}'.");
        }
    }
}
