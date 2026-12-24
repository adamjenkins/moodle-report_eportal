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
 * Download the class view (CSV or any enabled data format).
 *
 * The 利用者識別子（UUID） column is included whenever ltisource_eportal is installed: the
 * showuuid setting governs the screen only, and a download needs report/eportal:export.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_eportal\local\data_source;
use report_eportal\local\exporter;
use report_eportal\local\page_helper;

$id = required_param('id', PARAM_INT);
$dataformat = required_param('dataformat', PARAM_ALPHA);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/eportal:view', $context);
require_capability('report/eportal:export', $context);

// The group comes from the session (groups_get_course_group reads the "group" parameter itself).
$groupid = page_helper::get_allowed_group($course, $context);
if ($groupid === false) {
    throw new moodle_exception('nogroupaccess', 'report_eportal');
}

// Read as text and accepted only when the course lists the code (codes are free strings).
$code = page_helper::get_code_param(new data_source($course));

$exporter = new exporter($course);
[$columns, $rows] = $exporter->build(
    (int)$USER->id,
    (int)$groupid,
    $code,
    has_capability('moodle/grade:viewhidden', $context),
    // Names and activity names are escaped for the formats that print cells as HTML (HTML, PDF).
    $dataformat
);

\report_eportal\event\report_viewed::create([
    'context' => $context,
    'other' => ['view' => 'export'],
])->trigger();

$filename = clean_filename(get_string('exportfilename', 'report_eportal', format_string(
    $course->shortname,
    true,
    ['context' => $context]
)));
\core\dataformat::download_data($filename, $dataformat, $columns, new ArrayIterator($rows));
die();
