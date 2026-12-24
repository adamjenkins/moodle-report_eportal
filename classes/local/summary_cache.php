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

use stdClass;

/**
 * Cache of the per-course figures shown in the school (category) view.
 *
 * Sorting the school view by a figure needs the figures of every course in the category tree, and
 * each course's summary reads enrolments, modinfo, the gradebook and mod_mexcbt. The figures are
 * kept in the application cache `report_eportal/coursesummary`, keyed by course id, and are
 * aggregates only (no per-student data). An entry is dropped:
 *
 * - when the course cache revision changes (activities added, removed, hidden or moved);
 * - by \report_eportal\observer on grades, grade items, enrolments, role assignments, course resets
 *   and MEXCBT scores in the course;
 * - after the definition's time to live (db/caches.php), for changes no event reports, such as a
 *   capability override or a OneRoster class type.
 *
 * One entry holds every variant (threshold and hidden-grade view) of one course, so a purge by
 * course id clears them all. Names and class-type labels are not cached: they follow the viewer's
 * language and are built per request.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class summary_cache {
    /** @var string cache area (db/caches.php) */
    public const AREA = 'coursesummary';

    /**
     * The course's figures for the school view, computed when not cached.
     *
     * @param stdClass $course course record (id; cacherev when known)
     * @param int $min privacy threshold
     * @param bool $canviewhidden whether the viewer has moodle/grade:viewhidden in the course
     * @return stdClass {summary: stdClass from data_source::get_course_summary(), classtype: ?string
     *     ('homeroom' or another OneRoster class type, null without tool_oneroster), subjects: string[]}
     */
    public static function get(stdClass $course, int $min, bool $canviewhidden): stdClass {
        $cache = \cache::make('report_eportal', self::AREA);
        $courseid = (int)$course->id;
        $cacherev = (int)($course->cacherev ?? 0);
        $variant = $min . '_' . (int)$canviewhidden;

        $entry = $cache->get($courseid);
        if (!is_array($entry) || ($entry['cacherev'] ?? null) !== $cacherev) {
            $entry = ['cacherev' => $cacherev, 'variants' => []];
        }
        if (isset($entry['variants'][$variant])) {
            return (object)$entry['variants'][$variant];
        }

        $source = new data_source($course);
        $summary = $source->get_course_summary($min, $canviewhidden);
        $info = $source->get_course_info();
        $figures = [
            'summary' => $summary,
            'classtype' => $info !== null ? (string)$info->classtype : null,
            'subjects' => $info !== null ? array_values(array_filter(array_map('strval', (array)$info->subjects))) : [],
        ];
        $entry['variants'][$variant] = $figures;
        $cache->set($courseid, $entry);
        return (object)$figures;
    }

    /**
     * Drop the cached figures of one course.
     *
     * @param int $courseid
     */
    public static function purge_course(int $courseid): void {
        if ($courseid <= 0) {
            return;
        }
        \cache::make('report_eportal', self::AREA)->delete($courseid);
    }
}
