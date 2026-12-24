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
 * Builds the class-view export (header row and data rows) for \core\dataformat.
 *
 * The caller checks report/eportal:view and :export first.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exporter {
    /** @var data_source */
    protected data_source $source;

    /**
     * Constructor.
     *
     * @param stdClass $course
     */
    public function __construct(stdClass $course) {
        $this->source = new data_source($course);
    }

    /**
     * Build the export.
     *
     * Columns: UUID, class and attendance number (when ltisource_eportal is installed), the four
     * name fields, then per activity its grade, and for MEXCBT also its status. Rows are ordered
     * by class and attendance number when those are known, otherwise by name.
     *
     * Core's HTML and PDF writers print headers and cells as HTML without escaping them, while
     * student names, roster class names and activity names are plain text. For a data format that
     * prints HTML, every header and cell is therefore escaped here.
     *
     * @param int $viewerid the exporting user (activity visibility)
     * @param int $groupid 0 = everyone
     * @param string $code 学習指導要領コード filter, '' for none
     * @param bool $canviewhidden whether hidden grades are included
     * @param string $dataformat data format plugin the export is for (csv, html, pdf ...), '' for plain values
     * @return array [string[] column headers keyed by column id, array[] rows]
     */
    public function build(
        int $viewerid,
        int $groupid,
        string $code,
        bool $canviewhidden,
        string $dataformat = ''
    ): array {
        $hasidentity = data_source::has_identity();
        $columns = [];
        if ($hasidentity) {
            $columns['uuid'] = get_string('uuid', 'report_eportal');
            $columns['classname'] = get_string('classname', 'report_eportal');
            $columns['shussekino'] = get_string('shussekino', 'report_eportal');
        }
        $columns['lastname'] = get_string('lastname');
        $columns['firstname'] = get_string('firstname');
        $columns['lastnamephonetic'] = get_string('lastnamephonetic');
        $columns['firstnamephonetic'] = get_string('firstnamephonetic');

        $reportcolumns = $this->source->get_columns($viewerid, $code);
        foreach ($reportcolumns as $column) {
            $name = html_entity_decode(strip_tags($column->name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $columns[$column->key] = $name;
            if ($column->type === data_source::TYPE_MEXCBT && data_source::has_mexcbt()) {
                $columns[$column->key . '_status'] = get_string('statuscolumn', 'report_eportal', $name);
            }
        }

        $students = $this->source->get_students($groupid);
        $results = $this->source->get_results($reportcolumns, array_keys($students), $canviewhidden);
        $rows = [];
        foreach ($students as $student) {
            $userid = (int)$student->id;
            $row = [];
            if ($hasidentity) {
                $profile = data_source::get_roster_profile($userid);
                $row['uuid'] = (string)data_source::get_uuid($userid);
                $row['classname'] = (string)$profile->classname;
                $row['shussekino'] = (string)$profile->shussekino;
            }
            $row['lastname'] = (string)$student->lastname;
            $row['firstname'] = (string)$student->firstname;
            $row['lastnamephonetic'] = (string)$student->lastnamephonetic;
            $row['firstnamephonetic'] = (string)$student->firstnamephonetic;
            foreach ($reportcolumns as $column) {
                $cell = $results[$userid][$column->key] ?? null;
                $row[$column->key] = $cell ? ($cell->grade !== null ? $cell->display : ($cell->hidden ? $cell->display : '')) : '';
                if (array_key_exists($column->key . '_status', $columns)) {
                    $status = '';
                    if ($cell && $cell->taken !== null) {
                        $status = get_string(match (true) {
                            $cell->taken => 'status_taken',
                            $cell->inprogress => 'status_inprogress',
                            default => 'status_nottaken',
                        }, 'report_eportal');
                    }
                    $row[$column->key . '_status'] = $status;
                }
            }
            $rows[] = $row;
        }

        if ($hasidentity) {
            // Stable sort: class, then attendance number (numeric when it is a number).
            $index = 0;
            foreach ($rows as &$row) {
                $row['__order'] = $index++;
            }
            unset($row);
            usort($rows, function (array $a, array $b): int {
                return [$a['classname'], (int)$a['shussekino'], $a['shussekino'], $a['__order']]
                    <=> [$b['classname'], (int)$b['shussekino'], $b['shussekino'], $b['__order']];
            });
            foreach ($rows as &$row) {
                unset($row['__order']);
            }
            unset($row);
        }

        // Keep every row in header order.
        $keys = array_keys($columns);
        $rows = array_map(function (array $row) use ($keys): array {
            $ordered = [];
            foreach ($keys as $key) {
                $ordered[$key] = $row[$key] ?? '';
            }
            return $ordered;
        }, $rows);

        // Core escapes formula-like values in data rows but writes the header row as given, and
        // activity names are chosen by teachers: neutralise a leading = + - @ in the headers too.
        $columns = array_map([\core\dataformat::class, 'escape_spreadsheet_formula'], $columns);

        if ($dataformat !== '' && \core\dataformat::get_format_instance($dataformat)->supports_html()) {
            $escape = fn($value): string => s((string)$value);
            $columns = array_map($escape, $columns);
            $rows = array_map(fn(array $row): array => array_map($escape, $row), $rows);
        }

        return [$columns, $rows];
    }
}
