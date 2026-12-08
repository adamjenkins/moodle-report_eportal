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
 * Category view: aggregated figures per course for a school (one course category per school),
 * for school admins and board staff.
 *
 * Only aggregates are shown; a figure over fewer students than the privacy threshold is withheld.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_eportal\local\category_table;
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

// The listing's own course records (with cacherev), so no extra query per course.
$courses = [];
foreach ($category->get_courses(['recursive' => true, 'sort' => ['sortorder' => 1]]) as $listing) {
    $courses[] = (object)[
        'id' => (int)$listing->id,
        'category' => (int)$listing->category,
        'shortname' => $listing->shortname,
        'fullname' => $listing->fullname,
        'visible' => $listing->visible,
        'cacherev' => $listing->cacherev,
    ];
}

$table = new category_table((int)$category->id, $url);
$table->pagesize(category_table::PERPAGE, count($courses));
$table->setup();
$start = (int)$table->get_page_start();

if ($table->sort_needs_figures()) {
    // Sorting by a figure needs every course's figures.
    $rows = $table->sort_rows(array_map(fn($course) => category_table::build_row($course, $min), $courses));
    $rows = array_slice($rows, $start, category_table::PERPAGE);
} else {
    // Sorting by name: compute only the courses on this page.
    $rows = $table->sort_rows(array_map([category_table::class, 'name_row'], $courses));
    $rows = array_map(
        fn($row) => category_table::build_row($row->course, $min),
        array_slice($rows, $start, category_table::PERPAGE)
    );
}
$withheld = false;
foreach ($rows as $row) {
    $withheld = $withheld || $row->withheld || $row->averagewithheld;
}

\report_eportal\event\report_viewed::create([
    'context' => $context,
    'other' => ['view' => 'category'],
])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('categoryview', 'report_eportal'));
if (!data_source::has_mexcbt()) {
    // Only the MEXCBT figures come from mod_mexcbt; the counts of activities still show.
    echo $OUTPUT->notification(get_string('nomexcbtcategory', 'report_eportal'), 'info');
}
if (!$courses) {
    echo $OUTPUT->notification(get_string('nocourses', 'report_eportal'), 'info');
} else {
    foreach ($rows as $row) {
        $table->add_course_row($row);
    }
    $table->finish_output();
    if ($withheld) {
        echo html_writer::tag('p', s(get_string('withheldexplained', 'report_eportal', $min)), ['class' => 'text-muted']);
    }
}
echo $OUTPUT->footer();
