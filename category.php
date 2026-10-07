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
 * Category view: aggregated figures per course for a school (one category per school,
 * owner decision 7), for school admins and board staff.
 *
 * Only aggregates are shown; a figure over fewer students than the privacy threshold is withheld.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_eportal\local\data_source;
use report_eportal\local\page_helper;

$id = required_param('id', PARAM_INT);

$category = core_course_category::get($id, MUST_EXIST, true);
$context = context_coursecat::instance($category->id);
require_login();
require_capability('report/eportal:viewcategory', $context);

$url = new moodle_url('/report/eportal/category.php', ['id' => $category->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('categoryview', 'report_eportal') . moodle_page::TITLE_SEPARATOR
    . $category->get_formatted_name());
$PAGE->set_heading($category->get_formatted_name());

$min = page_helper::min_students();
$table = new html_table();
$table->id = 'report-eportal-category-table';
$table->attributes['class'] = 'generaltable report-eportal-category';
$table->head = [
    get_string('course'),
    get_string('classtype', 'report_eportal'),
    get_string('students', 'report_eportal'),
    get_string('mexcbtactivities', 'report_eportal'),
    get_string('ltiactivities', 'report_eportal'),
    get_string('takenpercent', 'report_eportal'),
    get_string('averagepercent', 'report_eportal'),
];
$table->data = [];
$withheld = false;

$courses = $category->get_courses(['recursive' => true, 'sort' => ['sortorder' => 1]]);
foreach ($courses as $courselisting) {
    $course = get_course($courselisting->id);
    $coursecontext = context_course::instance($course->id);
    $source = new data_source($course);
    $summary = $source->get_course_summary($min);
    $withheld = $withheld || $summary->withheld || ($summary->takenpercent !== null && $summary->averagepercent === null);

    $name = format_string($course->fullname, true, ['context' => $coursecontext]);
    if (has_capability('report/eportal:view', $coursecontext)) {
        $name = html_writer::link(new moodle_url('/report/eportal/index.php', ['id' => $course->id]), $name);
    }
    $info = $source->get_course_info();
    $type = '-';
    if ($info !== null) {
        $type = get_string($info->classtype === 'homeroom' ? 'homeroom' : 'subjectclass', 'report_eportal');
        $subjects = array_values(array_filter(array_map('strval', (array)$info->subjects)));
        if ($subjects) {
            $type .= ' (' . s(implode(get_string('listsep', 'langconfig') . ' ', $subjects)) . ')';
        }
    }
    $fmt = fn(?float $v): string => $v === null ? '-' : format_float($v, 1) . '%';
    $table->data[] = [
        $name,
        $type,
        (int)$summary->students,
        (int)$summary->mexcbt,
        (int)$summary->lti,
        $summary->withheld ? get_string('withheld', 'report_eportal') : $fmt($summary->takenpercent),
        $summary->withheld ? get_string('withheld', 'report_eportal') : $fmt($summary->averagepercent),
    ];
}

\report_eportal\event\report_viewed::create([
    'context' => $context,
    'other' => ['view' => 'category'],
])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('categoryview', 'report_eportal'));
if (!data_source::has_mexcbt()) {
    echo $OUTPUT->notification(get_string('nomexcbt', 'report_eportal'), 'info');
}
if (!$table->data) {
    echo $OUTPUT->notification(get_string('nocourses', 'report_eportal'), 'info');
} else {
    echo html_writer::table($table);
    if ($withheld) {
        echo html_writer::tag('p', s(get_string('withheldexplained', 'report_eportal', $min)), ['class' => 'text-muted']);
    }
}
echo $OUTPUT->footer();
