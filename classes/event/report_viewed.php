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

namespace report_eportal\event;

/**
 * The learning e-portal report was viewed or exported.
 *
 * Extra data in "other":
 * - string view: class | student | item | category | export
 * - int cmid (item view only)
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class report_viewed extends \core\event\base {
    /** @var string[] allowed values of other['view'] */
    public const VIEWS = ['class', 'student', 'item', 'category', 'export'];

    /**
     * Init method.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
    }

    /**
     * Event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventreportviewed', 'report_eportal');
    }

    /**
     * Description for the logs.
     *
     * @return string
     */
    public function get_description() {
        $view = $this->other['view'];
        if ($this->relateduserid) {
            return "The user with id '{$this->userid}' viewed the learning e-portal report ({$view}) "
                . "for the user with id '{$this->relateduserid}' in context id '{$this->contextid}'.";
        }
        return "The user with id '{$this->userid}' viewed the learning e-portal report ({$view}) "
            . "in context id '{$this->contextid}'.";
    }

    /**
     * Link to the viewed page.
     *
     * @return \moodle_url
     */
    public function get_url() {
        $view = $this->other['view'];
        if ($view === 'category') {
            return new \moodle_url('/report/eportal/category.php', ['id' => $this->contextinstanceid]);
        }
        if ($view === 'student') {
            return new \moodle_url(
                '/report/eportal/user.php',
                ['id' => $this->courseid, 'userid' => $this->relateduserid]
            );
        }
        if ($view === 'item' && !empty($this->other['cmid'])) {
            return new \moodle_url('/report/eportal/item.php', ['id' => $this->courseid, 'cmid' => $this->other['cmid']]);
        }
        return new \moodle_url('/report/eportal/index.php', ['id' => $this->courseid]);
    }

    /**
     * Validate the event data.
     *
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['view']) || !in_array($this->other['view'], self::VIEWS, true)) {
            throw new \coding_exception('The \'view\' value must be set in other.');
        }
        if ($this->other['view'] === 'student' && empty($this->relateduserid)) {
            throw new \coding_exception('The \'relateduserid\' must be set for the student view.');
        }
    }

    /**
     * Mapping of "other" for backup/restore of logs.
     *
     * @return array
     */
    public static function get_other_mapping() {
        return ['cmid' => ['db' => 'course_modules', 'restore' => 'course_module']];
    }
}
