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
 * Class view: students × MEXCBT and external tool results, with a 学習指導要領コード filter.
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
$code = optional_param('code', '', PARAM_ALPHANUMEXT);

$course = get_course($id);
require_login($course);
$context = context_course::instance($course->id);

if (!has_capability('report/eportal:view', $context)) {
    // Students go to their own page.
    require_capability('report/eportal:viewown', $context);
    redirect(new moodle_url('/report/eportal/user.php', ['id' => $course->id]));
}

$url = new moodle_url('/report/eportal/index.php', ['id' => $course->id]);
if ($code !== '') {
    $url->param('code', $code);
}
$PAGE->set_url($url);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('classview', 'report_eportal') . moodle_page::TITLE_SEPARATOR . format_string($course->shortname));
$PAGE->set_heading(format_string($course->fullname));

$groupid = page_helper::get_allowed_group($course, $context);

$source = new data_source($course);
$columns = $source->get_columns((int)$USER->id, $code);
$showuuid = get_config('report_eportal', 'showuuid') && data_source::has_identity();

// Build the table first (it needs setup() before the sort order is known).
$table = new class_table(
    (int)$course->id,
    $url,
    $columns,
    $showuuid,
    has_capability('moodle/site:viewfullnames', $context)
);
$table->setup();
$students = $groupid === false ? [] : $source->get_students((int)$groupid, $table->get_user_orderby());
$results = $source->get_results($columns, array_keys($students), has_capability('moodle/grade:viewhidden', $context));
$uuids = [];
if ($showuuid) {
    foreach ($students as $student) {
        $uuids[(int)$student->id] = data_source::get_uuid((int)$student->id);
    }
}
// Result and UUID columns are sorted in PHP; name columns were sorted by the query.
$students = $table->sort_students($students, $results, $uuids);
ob_start();
foreach ($students as $student) {
    $table->add_student(
        $student,
        $results[(int)$student->id] ?? [],
        $uuids[(int)$student->id] ?? null
    );
}
$table->finish_output();
$tablehtml = ob_get_clean();

\report_eportal\event\report_viewed::create([
    'context' => $context,
    'other' => ['view' => 'class'],
])->trigger();

$templatecontext = page_helper::common_context($source);
$templatecontext['groupselector'] = groups_print_course_menu($course, $url, true);
$templatecontext['nogroupaccess'] = $groupid === false;
$templatecontext['hasstudents'] = !empty($students);
$templatecontext['hascolumns'] = !empty($columns);
$templatecontext['table'] = $tablehtml;

// Filter by 学習指導要領コード.
$codes = $source->get_standard_codes();
if ($codes) {
    $options = array_combine($codes, $codes);
    $templatecontext['codefilter'] = $OUTPUT->single_select(
        new moodle_url('/report/eportal/index.php', ['id' => $course->id]),
        'code',
        $options,
        $code,
        ['' => get_string('allcodes', 'report_eportal')],
        'report-eportal-codefilter',
        ['label' => get_string('standardcodefilter', 'report_eportal')]
    );
}

// Item analysis links (need both mod_mexcbt and tool_eportal_xapi).
$templatecontext['itemlinks'] = [];
if (data_source::has_xapi()) {
    foreach ($columns as $column) {
        if ($column->type === data_source::TYPE_MEXCBT && !empty($column->deliveryid)) {
            $templatecontext['itemlinks'][] = [
                'name' => $column->name,
                'url' => (new moodle_url('/report/eportal/item.php', ['id' => $course->id, 'cmid' => $column->cmid]))->out(false),
            ];
        }
    }
}
$templatecontext['hasitemlinks'] = !empty($templatecontext['itemlinks']);

if (has_capability('report/eportal:export', $context) && $groupid !== false && $students) {
    $templatecontext['exportselector'] = $OUTPUT->download_dataformat_selector(
        get_string('exportdata', 'report_eportal'),
        new moodle_url('/report/eportal/export.php'),
        'dataformat',
        ['id' => $course->id, 'code' => $code, 'group' => (int)$groupid]
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('classview', 'report_eportal'));
echo $OUTPUT->render_from_template('report_eportal/class_view', $templatecontext);
echo $OUTPUT->footer();
