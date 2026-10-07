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
 * Item analysis for one MEXCBT activity: % correct per item from `answered` study logs.
 *
 * Shown only when at least `itemanalysisminstudents` students answered, so a small group cannot
 * be used to read one child's answers.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use report_eportal\local\data_source;
use report_eportal\local\item_table;
use report_eportal\local\page_helper;

$id = required_param('id', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);
require_capability('report/eportal:view', $context);

$modinfo = get_fast_modinfo($course);
$cm = $modinfo->get_cm($cmid);
if ($cm->modname !== data_source::TYPE_MEXCBT || !$cm->uservisible) {
    throw new moodle_exception('invalidcoursemodule');
}

$url = new moodle_url('/report/eportal/item.php', ['id' => $course->id, 'cmid' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('itemanalysis', 'report_eportal') . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$groupid = page_helper::get_allowed_group($course, $context);
$source = new data_source($course);
$activities = $source->get_mexcbt_activities();
$activity = $activities[(int)$cm->instance] ?? null;

\report_eportal\event\report_viewed::create([
    'context' => $context,
    'other' => ['view' => 'item', 'cmid' => (int)$cm->id],
])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('itemanalysisfor', 'report_eportal', $cm->get_formatted_name()));
echo groups_print_course_menu($course, $url, true);
echo html_writer::link(
    new moodle_url('/report/eportal/index.php', ['id' => $course->id]),
    get_string('backtoclassview', 'report_eportal'),
    ['class' => 'd-inline-block mb-3']
);

if ($groupid === false) {
    echo $OUTPUT->notification(get_string('nogroupaccess', 'report_eportal'), 'info');
} else if (!data_source::has_xapi() || $activity === null || empty($activity->deliveryid)) {
    echo $OUTPUT->notification(get_string('itemanalysisunavailable', 'report_eportal'), 'info');
} else {
    $students = $source->get_students((int)$groupid);
    $analysis = data_source::get_item_analysis((string)$activity->deliveryid, array_keys($students));
    $min = page_helper::min_students();
    if ($analysis->students < $min) {
        echo $OUTPUT->notification(get_string('itemanalysistoofew', 'report_eportal', $min), 'info');
    } else if (!$analysis->items) {
        echo $OUTPUT->notification(get_string('noanswers', 'report_eportal'), 'info');
    } else {
        echo html_writer::tag('p', s(get_string('itemanalysisstudents', 'report_eportal', $analysis->students)));
        $table = new item_table((int)$cm->id, $url);
        $table->setup();
        foreach ($analysis->items as $item) {
            $table->add_item($item);
        }
        $table->finish_output();
    }
}

echo $OUTPUT->footer();
