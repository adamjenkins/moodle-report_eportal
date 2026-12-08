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

namespace report_eportal\local;

use context_course;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/grouplib.php');

/**
 * Access rules and template pieces shared by the report pages.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_helper {
    /**
     * The group the viewer may look at.
     *
     * In separate-groups mode a teacher without moodle/site:accessallgroups sees only their own
     * groups; if they belong to none, they see nobody.
     *
     * @param stdClass $course
     * @param context_course $context
     * @return int|false 0 = everyone, a group id, or false = no access to any student
     */
    public static function get_allowed_group(stdClass $course, context_course $context): int|false {
        $groupid = groups_get_course_group($course, true);
        if ($groupid === false) {
            return 0;
        }
        if (
            groups_get_course_groupmode($course) == SEPARATEGROUPS && empty($groupid)
                && !has_capability('moodle/site:accessallgroups', $context)
        ) {
            return false;
        }
        return (int)$groupid;
    }

    /**
     * Whether the current user may see this user's results page in the course.
     *
     * Self: report/eportal:viewown or :view. Anyone else: report/eportal:view, the target must be
     * a student of the course, and separate groups are respected.
     *
     * @param stdClass $course
     * @param context_course $context
     * @param int $userid the student whose page is requested
     * @return bool
     */
    public static function can_view_user(stdClass $course, context_course $context, int $userid): bool {
        global $USER;
        if ($userid === (int)$USER->id) {
            return has_any_capability(['report/eportal:viewown', 'report/eportal:view'], $context);
        }
        if (!has_capability('report/eportal:view', $context)) {
            return false;
        }
        if (!is_enrolled($context, $userid, 'report/eportal:viewown', true)) {
            return false;
        }
        return groups_user_groups_visible($course, $userid);
    }

    /**
     * The MEXCBT course module the item analysis was asked for, bound to this course.
     *
     * The id is looked up in this course's modinfo only, so a course module of another course,
     * an activity of another type or one the viewer cannot see is refused.
     *
     * @param stdClass $course the course whose report/eportal:view was checked
     * @param int $cmid the requested course module id
     * @return \cm_info
     * @throws \moodle_exception when the id does not name a visible MEXCBT activity of this course
     */
    public static function get_mexcbt_cm(stdClass $course, int $cmid): \cm_info {
        $modinfo = get_fast_modinfo($course);
        $cms = $modinfo->get_cms();
        if (!isset($cms[$cmid])) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        $cm = $cms[$cmid];
        if ($cm->modname !== data_source::TYPE_MEXCBT || !$cm->uservisible) {
            throw new \moodle_exception('invalidcoursemodule');
        }
        return $cm;
    }

    /**
     * The item-analysis privacy threshold (setting itemanalysisminstudents, at least 1).
     *
     * @return int
     */
    public static function min_students(): int {
        $value = get_config('report_eportal', 'itemanalysisminstudents');
        if ($value === false || $value === '') {
            $value = 5;
        }
        return max(1, (int)$value);
    }

    /**
     * Template context shared by the course pages: notices and course facts.
     *
     * @param data_source $source
     * @return array
     */
    public static function common_context(data_source $source): array {
        $notices = [];
        if (!data_source::has_mexcbt() && !data_source::has_xapi()) {
            $notices[] = ['message' => get_string('nomexcbt', 'report_eportal')];
        }
        $context = ['notices' => $notices, 'hasnotices' => !empty($notices)];

        $info = $source->get_course_info();
        if ($info !== null) {
            $subjects = array_values(array_filter(array_map('strval', (array)$info->subjects)));
            $context['courseinfo'] = [
                'ishomeroom' => $info->classtype === 'homeroom',
                'schoolyear' => (string)$info->schoolyear,
                'subjects' => implode(get_string('listsep', 'langconfig') . ' ', $subjects),
                'hassubjects' => !empty($subjects),
            ];
        }
        return $context;
    }
}
