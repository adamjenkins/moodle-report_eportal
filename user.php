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
 * Student view: one student's own results and history in a course.
 *
 * Students reach only their own page (report/eportal:viewown). It shows a student-safe subset:
 * no UUID, no other student, no item analysis, and hidden grades stay hidden.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_eportal\local\class_table;
use report_eportal\local\data_source;
use report_eportal\local\page_helper;

$id = required_param('id', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);

if (!$userid) {
    $userid = (int)$USER->id;
}
if (!page_helper::can_view_user($course, $context, $userid)) {
    if ($userid === (int)$USER->id) {
        require_capability('report/eportal:viewown', $context);
    }
    throw new required_capability_exception($context, 'report/eportal:view', 'nopermissions', '');
}
$user = core_user::get_user($userid, '*', MUST_EXIST);
$isself = $userid === (int)$USER->id;

$url = new moodle_url('/report/eportal/user.php', ['id' => $course->id, 'userid' => $userid]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$title = $isself ? get_string('myresults', 'report_eportal') : get_string('studentview', 'report_eportal');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$source = new data_source($course);
// Columns as the student sees them: an activity hidden from the student is not on their page.
$columns = $source->get_columns($userid);
$canviewhidden = has_capability('moodle/grade:viewhidden', $context);
$results = $source->get_results($columns, [$userid], $canviewhidden)[$userid] ?? [];
$modinfo = get_fast_modinfo($course, (int)$USER->id);

$rows = [];
foreach ($columns as $column) {
    $cell = $results[$column->key] ?? null;
    $cm = $modinfo->get_cm($column->cmid);
    $row = [
        'name' => $column->name,
        'url' => $cm->uservisible && $cm->url ? $cm->url->out(false) : null,
        'ismexcbt' => $column->type === data_source::TYPE_MEXCBT,
        'type' => get_string('type_' . $column->type, 'report_eportal'),
        'grade' => $cell ? $cell->display : '-',
        'hasbadge' => $cell && $cell->taken !== null,
        'badge' => $cell && $cell->taken !== null ? class_table::render_badge($cell->taken) : '',
        'date' => $cell && $cell->timemodified
            ? userdate($cell->timemodified, get_string('strftimedatetimeshort', 'langconfig')) : '',
        'history' => [],
    ];
    // Attempt history from the study logs: only when the grade is not hidden from the viewer.
    if ($column->type === data_source::TYPE_MEXCBT && !empty($column->deliveryid) && !($cell && $cell->hidden)) {
        foreach (data_source::get_attempt_history($userid, (string)$column->deliveryid) as $attempt) {
            $score = '-';
            if ($attempt->scoreraw !== null && $attempt->scoremax !== null) {
                $score = format_float($attempt->scoreraw, -1) . ' / ' . format_float($attempt->scoremax, -1);
            } else if ($attempt->scorescaled !== null) {
                $score = format_float(100 * $attempt->scorescaled, 1) . '%';
            }
            $row['history'][] = [
                'date' => userdate($attempt->timestamp, get_string('strftimedatetimeshort', 'langconfig')),
                'score' => $score,
            ];
        }
    }
    $row['hashistory'] = !empty($row['history']);
    $rows[] = $row;
}

// A student looking at their own results is participating; anyone else is teaching.
$eventclass = $isself ? \report_eportal\event\own_report_viewed::class : \report_eportal\event\report_viewed::class;
$eventclass::create([
    'context' => $context,
    'relateduserid' => $userid,
    'other' => ['view' => 'student'],
])->trigger();

$templatecontext = page_helper::common_context($source);
$templatecontext += [
    'isself' => $isself,
    'fullname' => fullname($user, has_capability('moodle/site:viewfullnames', $context)),
    'rows' => $rows,
    'hasrows' => !empty($rows),
    'backurl' => has_capability('report/eportal:view', $context)
        ? (new moodle_url('/report/eportal/index.php', ['id' => $course->id]))->out(false) : null,
];

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->render_from_template('report_eportal/student_view', $templatecontext);
echo $OUTPUT->footer();
