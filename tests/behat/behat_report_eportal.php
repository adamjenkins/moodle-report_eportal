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

    /**
     * Give a student a grade in an external tool activity, as the tool itself would.
     *
     * @Given :username has the grade :grade in the external tool :name
     * @param string $username
     * @param string $grade grade out of 100
     * @param string $name activity name
     */
    public function user_has_the_grade_in_the_external_tool(string $username, string $grade, string $name): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $lti = $DB->get_record('lti', ['name' => $name], '*', MUST_EXIST);
        grade_update('mod/lti', $lti->course, 'mod', 'lti', $lti->id, 0, (object)[
            'userid' => $userid,
            'rawgrade' => (float)$grade,
        ]);
    }

    /**
     * Store the study log of one finished attempt at a MEXCBT delivery (needs tool_eportal_xapi).
     *
     * @Given :username finished the MEXCBT delivery :deliveryid at :timestamp with :raw out of :max
     * @param string $username
     * @param string $deliveryid
     * @param string $timestamp ISO 8601 with a time zone
     * @param string $raw
     * @param string $max
     */
    public function user_finished_the_mexcbt_delivery(
        string $username,
        string $deliveryid,
        string $timestamp,
        string $raw,
        string $max
    ): void {
        global $DB;
        $userid = (int)$DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        testing_util::get_data_generator()->get_plugin_generator('tool_eportal_xapi')->create_statement([
            'deliveryid' => $deliveryid,
            'result' => ['score' => ['raw' => (float)$raw, 'max' => (float)$max, 'scaled' => (float)$raw / (float)$max]],
            'timestamp' => $timestamp,
        ], $userid);
    }
}
