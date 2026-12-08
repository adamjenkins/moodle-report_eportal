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
use html_writer;
use moodle_url;
use stdClass;

/**
 * School (category) view table: aggregated figures per course, sortable and paged.
 *
 * The figures are computed in PHP, so the rows are sorted in PHP too. When the table is sorted by
 * course name only, just the courses on the current page are computed.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class category_table extends \core_table\flexible_table {
    /** @var int courses per page */
    public const PERPAGE = 50;

    /** @var string[] the columns, in display order */
    public const COLUMNS = ['course', 'classtype', 'students', 'mexcbt', 'lti', 'taken', 'average'];

    /**
     * Constructor.
     *
     * @param int $categoryid the category shown
     * @param moodle_url $baseurl page URL
     */
    public function __construct(int $categoryid, moodle_url $baseurl) {
        parent::__construct('report_eportal_category_' . $categoryid);
        $this->define_columns(self::COLUMNS);
        $this->define_headers([
            get_string('course'),
            get_string('classtype', 'report_eportal'),
            get_string('students', 'report_eportal'),
            get_string('mexcbtactivities', 'report_eportal'),
            get_string('ltiactivities', 'report_eportal'),
            get_string('takenpercent', 'report_eportal'),
            get_string('averagepercent', 'report_eportal'),
        ]);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'course');
        $this->collapsible(false);
        $this->initialbars(false);
        foreach (['students', 'mexcbt', 'lti', 'taken', 'average'] as $column) {
            $this->column_class($column, 'text-end');
        }
        $this->set_attribute('class', 'generaltable report-eportal-category');
        $this->set_attribute('id', 'report-eportal-category-table');
    }

    /**
     * Whether the current sort needs the figures of every course (anything but the course name).
     *
     * Call after setup().
     *
     * @return bool
     */
    public function sort_needs_figures(): bool {
        return (bool)array_diff(array_keys($this->get_sort_columns()), ['course']);
    }

    /**
     * A row with only the course name filled in, for sorting by name before the figures exist.
     *
     * @param stdClass $course course record (id, fullname)
     * @return stdClass row; see build_row()
     */
    public static function name_row(stdClass $course): stdClass {
        $context = context_course::instance($course->id);
        return (object)[
            'course' => $course,
            'name' => format_string($course->fullname, true, ['context' => $context]),
            'classtype' => null,
            'students' => null,
            'mexcbt' => null,
            'lti' => null,
            'taken' => null,
            'average' => null,
            'withheld' => false,
            'averagewithheld' => false,
        ];
    }

    /**
     * Compute one course's row: aggregates only, no per-student data.
     *
     * @param stdClass $course course record (id, fullname, cacherev)
     * @param int $min privacy threshold
     * @return stdClass {course, name, classtype: ?string, students, mexcbt, lti, taken: ?float,
     *     average: ?float, withheld: bool, averagewithheld: bool}
     */
    public static function build_row(stdClass $course, int $min): stdClass {
        $row = self::name_row($course);
        $context = context_course::instance($course->id);
        $source = new data_source($course);
        $summary = $source->get_course_summary($min, has_capability('moodle/grade:viewhidden', $context));
        $info = $source->get_course_info();
        if ($info !== null) {
            $type = get_string($info->classtype === 'homeroom' ? 'homeroom' : 'subjectclass', 'report_eportal');
            $subjects = array_values(array_filter(array_map('strval', (array)$info->subjects)));
            if ($subjects) {
                $type .= ' (' . implode(get_string('listsep', 'langconfig') . ' ', $subjects) . ')';
            }
            $row->classtype = $type;
        }
        $row->students = (int)$summary->students;
        $row->mexcbt = (int)$summary->mexcbt;
        $row->lti = (int)$summary->lti;
        $row->withheld = (bool)$summary->withheld;
        $row->taken = $summary->withheld ? null : $summary->takenpercent;
        $row->average = $summary->withheld ? null : $summary->averagepercent;
        $row->averagewithheld = !$summary->withheld && $summary->takenpercent !== null
            && $summary->averagepercent === null;
        return $row;
    }

    /**
     * Order rows by the table's sort columns. Call after setup().
     *
     * Names and class types compare in natural, case-insensitive order; counts and percentages as
     * numbers. A missing or withheld value always comes last, in either direction. Ties keep the
     * incoming order.
     *
     * @param stdClass[] $rows from build_row() or name_row()
     * @return stdClass[] the same rows in display order
     */
    public function sort_rows(array $rows): array {
        $sort = $this->get_sort_columns();
        $rows = array_values($rows);
        if (!$sort) {
            return $rows;
        }
        $position = [];
        foreach ($rows as $index => $row) {
            $position[spl_object_id($row)] = $index;
        }
        usort($rows, function (stdClass $a, stdClass $b) use ($sort, $position): int {
            foreach ($sort as $column => $direction) {
                $field = $column === 'course' ? 'name' : $column;
                if (!in_array($column, self::COLUMNS, true)) {
                    continue;
                }
                $va = $a->$field;
                $vb = $b->$field;
                if ($va === $vb) {
                    continue;
                }
                if ($va === null) {
                    return 1;
                }
                if ($vb === null) {
                    return -1;
                }
                $cmp = is_string($va) ? strnatcasecmp($va, (string)$vb) : ($va <=> $vb);
                if ($cmp !== 0) {
                    return $direction == SORT_DESC ? -$cmp : $cmp;
                }
            }
            return $position[spl_object_id($a)] <=> $position[spl_object_id($b)];
        });
        return $rows;
    }

    /**
     * Add one course row.
     *
     * @param stdClass $row from build_row()
     */
    public function add_course_row(stdClass $row): void {
        $context = context_course::instance($row->course->id);
        $name = $row->name; // Already HTML-safe from format_string().
        if (has_capability('report/eportal:view', $context)) {
            $name = html_writer::link(new moodle_url('/report/eportal/index.php', ['id' => $row->course->id]), $name);
        }
        $fmt = fn(?float $v): string => $v === null ? '-' : format_float($v, 1) . '%';
        $withheld = get_string('withheld', 'report_eportal');
        $this->add_data([
            $name,
            $row->classtype === null ? '-' : s($row->classtype),
            (int)$row->students,
            (int)$row->mexcbt,
            (int)$row->lti,
            $row->withheld ? $withheld : $fmt($row->taken),
            $row->withheld ? $withheld : $fmt($row->average),
        ]);
    }
}
