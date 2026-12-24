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
 * Class view table: students × MEXCBT and external tool activities.
 *
 * A flexible_table with a "fullname" column, so the sort links follow the site's name format,
 * including the phonetic (フリガナ) fields when the format contains them
 * (core_table\flexible_table::get_sort_columns()).
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class class_table extends \core_table\flexible_table {
    /** @var stdClass[] report columns from data_source::get_columns() */
    protected array $reportcolumns;

    /** @var bool whether the UUID column is shown */
    protected bool $showuuid;

    /** @var int course id */
    protected int $courseid;

    /** @var bool whether the viewer sees full names */
    protected bool $viewfullnames;

    /**
     * Constructor.
     *
     * @param int $courseid
     * @param moodle_url $baseurl page URL (keeps the filter parameters)
     * @param stdClass[] $reportcolumns from data_source::get_columns()
     * @param bool $showuuid show the 利用者識別子（UUID） column
     * @param bool $viewfullnames whether the viewer has moodle/site:viewfullnames
     */
    public function __construct(
        int $courseid,
        moodle_url $baseurl,
        array $reportcolumns,
        bool $showuuid,
        bool $viewfullnames
    ) {
        parent::__construct('report_eportal_class_' . $courseid);
        $this->courseid = $courseid;
        $this->reportcolumns = $reportcolumns;
        $this->showuuid = $showuuid;
        $this->viewfullnames = $viewfullnames;

        $columns = ['fullname'];
        $headers = [get_string('fullnameuser')];
        if ($showuuid) {
            $columns[] = 'uuid';
            $headers[] = get_string('uuid', 'report_eportal');
        }
        foreach ($reportcolumns as $column) {
            $columns[] = $column->key;
            $headers[] = $column->name;
        }
        $this->define_columns($columns);
        $this->define_headers($headers);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'lastname');
        foreach ($reportcolumns as $column) {
            $this->column_class($column->key, 'report-eportal-result text-center');
        }
        $this->collapsible(false);
        $this->pageable(false);
        $this->initialbars(false);
        $this->set_attribute('class', 'generaltable report-eportal-class');
        $this->set_attribute('id', 'report-eportal-class-table');
    }

    /**
     * ORDER BY for the student query, built only from name fields (aliased "u").
     *
     * A sort key that is not a user name field (for example a crafted "fullname") is dropped,
     * so nothing from the request reaches SQL unchecked. Call after setup().
     *
     * @return string '' when there is nothing to sort by
     */
    public function get_user_orderby(): string {
        $allowed = \core_user\fields::get_name_fields();
        $parts = [];
        foreach ($this->get_sort_columns() as $column => $direction) {
            if (!in_array($column, $allowed, true)) {
                continue;
            }
            $parts[] = 'u.' . $column . ($direction == SORT_DESC ? ' DESC' : ' ASC');
        }
        if ($parts) {
            $parts[] = 'u.id ASC';
        }
        return implode(', ', $parts);
    }

    /**
     * Order the students by the table's sort columns, for the columns SQL cannot sort.
     *
     * The query already orders by the name fields. When a result or UUID column is among the
     * sort columns, the whole order is applied here instead: names compare case-insensitively,
     * results by grade and UUIDs as text. An empty value (no grade, a hidden grade, no UUID)
     * always comes last, in either direction. Ties keep the query's order. Call after setup().
     *
     * @param stdClass[] $students user records keyed by id, in the query's order
     * @param array $results [userid][columnkey] => cell from data_source::get_results()
     * @param array $uuids [userid] => ?string UUID
     * @return stdClass[] the same records, keyed by id, in display order
     */
    public function sort_students(array $students, array $results, array $uuids): array {
        $namefields = \core_user\fields::get_name_fields();
        $sort = $this->get_sort_columns();
        $needsphp = false;
        foreach (array_keys($sort) as $column) {
            if (!in_array($column, $namefields, true)) {
                $needsphp = true;
            }
        }
        if (!$needsphp) {
            return $students;
        }
        $keys = array_keys($students);
        $position = array_flip($keys);
        usort($keys, function ($a, $b) use ($students, $results, $uuids, $sort, $namefields, $position): int {
            foreach ($sort as $column => $direction) {
                if (in_array($column, $namefields, true)) {
                    $va = \core_text::strtolower((string)($students[$a]->$column ?? ''));
                    $vb = \core_text::strtolower((string)($students[$b]->$column ?? ''));
                    $va = $va === '' ? null : $va;
                    $vb = $vb === '' ? null : $vb;
                } else if ($column === 'uuid') {
                    $va = isset($uuids[$a]) && $uuids[$a] !== '' ? (string)$uuids[$a] : null;
                    $vb = isset($uuids[$b]) && $uuids[$b] !== '' ? (string)$uuids[$b] : null;
                } else {
                    $va = $results[$a][$column]->grade ?? null;
                    $vb = $results[$b][$column]->grade ?? null;
                }
                if ($va === $vb) {
                    continue;
                }
                if ($va === null) {
                    return 1;
                }
                if ($vb === null) {
                    return -1;
                }
                $cmp = is_string($va) ? strcmp($va, $vb) : ($va <=> $vb);
                if ($cmp !== 0) {
                    return $direction == SORT_DESC ? -$cmp : $cmp;
                }
            }
            return $position[$a] <=> $position[$b];
        });
        $sorted = [];
        foreach ($keys as $key) {
            $sorted[$key] = $students[$key];
        }
        return $sorted;
    }

    /**
     * Add one student row.
     *
     * @param stdClass $user user record with the name fields
     * @param stdClass[] $cells [columnkey => cell] from data_source::get_results()
     * @param string|null $uuid the user's UUID (only used when the column is shown)
     */
    public function add_student(stdClass $user, array $cells, ?string $uuid): void {
        $url = new moodle_url('/report/eportal/user.php', ['id' => $this->courseid, 'userid' => $user->id]);
        $row = [html_writer::link($url, s(fullname($user, $this->viewfullnames)))];
        if ($this->showuuid) {
            $row[] = $uuid !== null ? html_writer::tag('code', s($uuid)) : '-';
        }
        foreach ($this->reportcolumns as $column) {
            $row[] = self::render_cell($column, $cells[$column->key] ?? null);
        }
        $this->add_data($row);
    }

    /**
     * HTML for one result cell: the grade, plus a 受検済み/受検中/未受検 badge for MEXCBT.
     *
     * @param stdClass $column report column
     * @param stdClass|null $cell result cell
     * @return string HTML
     */
    public static function render_cell(stdClass $column, ?stdClass $cell): string {
        if ($cell === null) {
            return '-';
        }
        $html = html_writer::span(s($cell->display), 'report-eportal-grade');
        if ($column->type === data_source::TYPE_MEXCBT && $cell->taken !== null) {
            $html .= ' ' . self::render_badge($cell->taken, !empty($cell->inprogress));
        }
        return $html;
    }

    /**
     * A taken / in-progress / not-taken badge.
     *
     * @param bool $taken
     * @param bool $inprogress started but not handed in (ignored when taken)
     * @return string HTML of the report_eportal/badge template
     */
    public static function render_badge(bool $taken, bool $inprogress = false): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('report_eportal/badge', [
            'taken' => $taken,
            'inprogress' => !$taken && $inprogress,
        ]);
    }
}
