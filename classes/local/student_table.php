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

use html_writer;
use moodle_url;
use stdClass;

/**
 * Student view table: one student's activities, sortable, in course order until a column is chosen.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class student_table extends \core_table\flexible_table {
    /** @var string[] the columns, in display order */
    public const COLUMNS = ['activity', 'type', 'status', 'grade', 'lastupdated', 'history'];

    /**
     * Constructor.
     *
     * @param int $courseid the course shown
     * @param moodle_url $baseurl page URL (course and student)
     */
    public function __construct(int $courseid, moodle_url $baseurl) {
        parent::__construct('report_eportal_student_' . $courseid);
        $this->define_columns(self::COLUMNS);
        $this->define_headers([
            get_string('activity'),
            get_string('type', 'report_eportal'),
            get_string('status', 'report_eportal'),
            get_string('grade', 'report_eportal'),
            get_string('lastupdated', 'report_eportal'),
            get_string('history', 'report_eportal'),
        ]);
        $this->define_header_column('activity');
        $this->define_baseurl($baseurl);
        // No default column: the rows stay in course order until the viewer sorts them.
        $this->sortable(true);
        $this->no_sorting('history');
        $this->collapsible(false);
        $this->pageable(false);
        $this->initialbars(false);
        $this->set_attribute('class', 'generaltable report-eportal-student');
        $this->set_attribute('id', 'report-eportal-student-table');
    }

    /**
     * One activity's row, with the raw values the columns sort by.
     *
     * @param stdClass $column report column from data_source::get_columns()
     * @param stdClass|null $cell result cell from data_source::get_results()
     * @param moodle_url|null $url the activity's page, null when the viewer cannot open it
     * @param array $attempts [{date, score}] plain text, newest first
     * @return stdClass {name (formatted HTML), url, typename, display, taken: ?bool, inprogress: bool,
     *     attempts, activity: string, type: string, status: ?int, grade: ?float, lastupdated: ?int}
     */
    public static function build_row(stdClass $column, ?stdClass $cell, ?moodle_url $url, array $attempts = []): stdClass {
        $taken = $cell->taken ?? null;
        $inprogress = !empty($cell->inprogress);
        $typename = get_string('type_' . $column->type, 'report_eportal');
        return (object)[
            'name' => $column->name,
            'url' => $url,
            'typename' => $typename,
            'display' => $cell->display ?? '-',
            'taken' => $taken,
            'inprogress' => $inprogress,
            'attempts' => $attempts,
            // The sort values, named after the columns.
            'activity' => html_entity_decode(strip_tags($column->name), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'type' => $typename,
            'status' => $taken === null ? null : ($taken ? 2 : ($inprogress ? 1 : 0)),
            'grade' => $cell->grade ?? null,
            'lastupdated' => $cell->timemodified ?? null,
        ];
    }

    /**
     * Order rows by the table's sort columns. Call after setup().
     *
     * Names and types compare in natural, case-insensitive order; the status goes from not taken
     * through in progress to taken; grades and dates compare as numbers. A missing value (no
     * status, no grade, a hidden grade, no date) always comes last, in either direction. Ties
     * keep the incoming (course) order.
     *
     * @param stdClass[] $rows from build_row()
     * @return stdClass[] the same rows in display order
     */
    public function sort_rows(array $rows): array {
        $sort = $this->get_sort_columns();
        $rows = array_values($rows);
        // PHP's sort is stable, so equal rows keep their order.
        usort($rows, function (stdClass $a, stdClass $b) use ($sort): int {
            foreach ($sort as $column => $direction) {
                $va = $a->$column;
                $vb = $b->$column;
                if ($va === $vb) {
                    continue;
                }
                if ($va === null) {
                    return 1;
                }
                if ($vb === null) {
                    return -1;
                }
                $cmp = is_string($va) ? strnatcasecmp($va, $vb) : ($va <=> $vb);
                if ($cmp !== 0) {
                    return $direction == SORT_DESC ? -$cmp : $cmp;
                }
            }
            return 0;
        });
        return $rows;
    }

    /**
     * Add one activity row.
     *
     * @param stdClass $row from build_row()
     */
    public function add_activity_row(stdClass $row): void {
        global $OUTPUT;
        $this->add_data([
            // The name is already HTML-safe: it comes from cm_info::get_formatted_name().
            $row->url ? html_writer::link($row->url, $row->name) : $row->name,
            s($row->typename),
            $row->taken === null ? '-' : class_table::render_badge($row->taken, $row->inprogress),
            s($row->display),
            $row->lastupdated
                ? s(userdate($row->lastupdated, get_string('strftimedatetimeshort', 'langconfig'))) : '-',
            $row->attempts
                ? $OUTPUT->render_from_template('report_eportal/attempts', ['attempts' => $row->attempts]) : '-',
        ]);
    }

    /**
     * The whole table as HTML, sorted. Calls setup().
     *
     * @param stdClass[] $rows from build_row(), in course order
     * @return string HTML
     */
    public function render_rows(array $rows): string {
        $this->setup();
        ob_start();
        foreach ($this->sort_rows($rows) as $row) {
            $this->add_activity_row($row);
        }
        $this->finish_output();
        return ob_get_clean();
    }
}
