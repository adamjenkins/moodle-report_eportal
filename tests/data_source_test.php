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

namespace report_eportal;

use report_eportal\local\class_table;
use report_eportal\local\data_source;

/**
 * Tests for the data source, with and without the sibling plugins.
 *
 * PHPUnit installs every plugin on disk, so each sibling path runs only when that sibling is
 * present; the "absent" paths are tested through data_source::is_available() with a component
 * that does not exist.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(data_source::class)]
final class data_source_test extends \advanced_testcase {
    /**
     * Course with one LTI activity, one teacher and two students.
     *
     * @return array [course, lti, teacher, student1, student2]
     */
    private function setup_course(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $lti = $gen->create_module('lti', ['course' => $course->id, 'name' => 'Drill tool']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student1 = $gen->create_and_enrol($course, 'student', ['lastname' => 'Yamada', 'firstname' => 'Taro']);
        $student2 = $gen->create_and_enrol($course, 'student', ['lastname' => 'Abe', 'firstname' => 'Hana']);
        return [$course, $lti, $teacher, $student1, $student2];
    }

    /**
     * A component that is not installed is reported unavailable.
     */
    public function test_is_available_absent(): void {
        $this->assertFalse(data_source::is_available('tool_doesnotexist', '\tool_doesnotexist\api'));
        // Installed plugin, missing class.
        $this->assertFalse(data_source::is_available('report_eportal', '\report_eportal\no_such_class'));
        // Installed plugin, existing class.
        $this->assertTrue(data_source::is_available('report_eportal', data_source::class));
    }

    /**
     * Students are users with report/eportal:viewown; teachers are not listed.
     */
    public function test_get_students(): void {
        $this->resetAfterTest();
        [$course, , $teacher, $student1, $student2] = $this->setup_course();
        $source = new data_source($course);
        $students = $source->get_students(0, 'u.lastname ASC');
        $this->assertSame([(int)$student2->id, (int)$student1->id], array_map('intval', array_keys($students)));
        $this->assertArrayNotHasKey($teacher->id, $students);
        $this->assertObjectHasProperty('lastnamephonetic', reset($students));
    }

    /**
     * LTI columns follow activity visibility for the viewer; gradebook grades are read.
     */
    public function test_columns_and_gradebook_results(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        [$course, $lti, $teacher, $student1, $student2] = $this->setup_course();
        grade_update(
            'mod/lti',
            $course->id,
            'mod',
            'lti',
            $lti->id,
            0,
            [$student1->id => (object)['userid' => $student1->id, 'rawgrade' => 80]]
        );

        $source = new data_source($course);
        $columns = $source->get_columns((int)$teacher->id);
        $this->assertCount(1, $columns);
        $column = reset($columns);
        $this->assertSame('lti', $column->type);
        $this->assertSame((int)$lti->cmid, $column->cmid);

        $results = $source->get_results($columns, [$student1->id, $student2->id], false);
        $this->assertEqualsWithDelta(80.0, $results[$student1->id][$column->key]->grade, 0.001);
        $this->assertNull($results[$student2->id][$column->key]->grade);
        $this->assertSame('-', $results[$student2->id][$column->key]->display);
        // No MEXCBT status on an LTI column.
        $this->assertNull($results[$student1->id][$column->key]->taken);

        // Hide the activity: the student no longer sees the column, the teacher still does.
        set_coursemodule_visible($lti->cmid, 0);
        $source = new data_source(get_course($course->id));
        $this->assertCount(0, $source->get_columns((int)$student1->id));
        $this->assertCount(1, $source->get_columns((int)$teacher->id));
    }

    /**
     * A hidden grade item is masked unless the viewer may see hidden grades.
     */
    public function test_hidden_grade(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        [$course, $lti, $teacher, $student1] = $this->setup_course();
        grade_update(
            'mod/lti',
            $course->id,
            'mod',
            'lti',
            $lti->id,
            0,
            [$student1->id => (object)['userid' => $student1->id, 'rawgrade' => 55]]
        );
        $item = \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'lti', 'iteminstance' => $lti->id]);
        $item->set_hidden(1);

        $source = new data_source($course);
        $columns = $source->get_columns((int)$teacher->id);
        $key = array_key_first($columns);

        $masked = $source->get_results($columns, [$student1->id], false)[$student1->id][$key];
        $this->assertTrue($masked->hidden);
        $this->assertNull($masked->grade);
        $this->assertSame(get_string('hiddengrade', 'report_eportal'), $masked->display);

        $shown = $source->get_results($columns, [$student1->id], true)[$student1->id][$key];
        $this->assertFalse($shown->hidden);
        $this->assertEqualsWithDelta(55.0, $shown->grade, 0.001);
    }

    /**
     * An external tool's last update is the date its grade was given; a hidden grade's date is not shown.
     */
    public function test_lti_last_updated(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        [$course, $lti, $teacher, $student1, $student2] = $this->setup_course();
        $graded = 1790000000;
        grade_update(
            'mod/lti',
            $course->id,
            'mod',
            'lti',
            $lti->id,
            0,
            [$student1->id => (object)['userid' => $student1->id, 'rawgrade' => 55, 'dategraded' => $graded]]
        );

        $source = new data_source($course);
        $columns = $source->get_columns((int)$teacher->id);
        $key = array_key_first($columns);
        $results = $source->get_results($columns, [$student1->id, $student2->id], false);
        $this->assertSame($graded, $results[$student1->id][$key]->timemodified);
        $this->assertNull($results[$student2->id][$key]->timemodified);

        $item = \grade_item::fetch(['courseid' => $course->id, 'itemmodule' => 'lti', 'iteminstance' => $lti->id]);
        $item->set_hidden(1);
        $masked = $source->get_results($columns, [$student1->id], false)[$student1->id][$key];
        $this->assertNull($masked->timemodified);
        $shown = $source->get_results($columns, [$student1->id], true)[$student1->id][$key];
        $this->assertSame($graded, $shown->timemodified);
    }

    /**
     * Labels come from getMetaInfo (V6 p.70-77); interaction ids are appended; unknown items fall back.
     */
    public function test_item_labels(): void {
        $this->resetAfterTest();
        $metainfo = [
            'delivery_id' => 'http://cbt.mexcbt.mext.go.jp/tao.rdf#d1',
            'item_meta_list' => [
                [
                    'item_id' => 'http://cbt.mexcbt.mext.go.jp/tao.rdf#i1',
                    'i_content_title' => '練習問題１',
                    'i_translation_cd_1' => '8350731111000000',
                    'i_translation_cd_2' => '',
                ],
                [
                    'item_id' => 'http://cbt.mexcbt.mext.go.jp/tao.rdf#i2',
                    'i_content_title' => '',
                ],
            ],
        ];
        $labels = data_source::get_item_labels($metainfo);
        $this->assertSame('練習問題１', $labels['http://cbt.mexcbt.mext.go.jp/tao.rdf#i1']['title']);
        $this->assertSame(['8350731111000000'], $labels['http://cbt.mexcbt.mext.go.jp/tao.rdf#i1']['codes']);
        $this->assertSame(
            get_string('itemnumber', 'report_eportal', 2),
            $labels['http://cbt.mexcbt.mext.go.jp/tao.rdf#i2']['title']
        );

        [$label] = data_source::label_for_object('http://cbt.mexcbt.mext.go.jp/tao.rdf#i1?activity=Res_01', $labels);
        $this->assertSame('練習問題１ / Res_01', $label);
        [$label, $codes] = data_source::label_for_object('http://cbt.mexcbt.mext.go.jp/tao.rdf#i9', $labels);
        $this->assertSame('i9', $label);
        $this->assertSame([], $codes);
        $this->assertSame([], data_source::get_item_labels(null));
    }

    /**
     * Without a sibling, the soft paths return their fallbacks.
     */
    public function test_absent_fallbacks(): void {
        $this->resetAfterTest();
        [$course, , , $student1] = $this->setup_course();
        $source = new data_source($course);
        if (!data_source::has_identity()) {
            $this->assertNull(data_source::get_uuid((int)$student1->id));
            $this->assertNull(data_source::get_roster_profile((int)$student1->id)->shussekino);
        }
        if (!data_source::has_oneroster()) {
            $this->assertNull($source->get_course_info());
        }
        if (!data_source::has_xapi()) {
            $this->assertFalse(data_source::get_item_analysis('x', [(int)$student1->id])->available);
            $this->assertSame([], data_source::get_attempt_history((int)$student1->id, 'x'));
        }
        if (!data_source::has_mexcbt()) {
            $this->assertSame([], $source->get_mexcbt_activities());
            $this->assertSame([], $source->get_standard_codes());
        }
        // Empty inputs never call a sibling.
        $this->assertFalse(data_source::get_item_analysis('', [(int)$student1->id])->available);
        $this->assertFalse(data_source::get_item_analysis('x', [])->available);
    }

    /**
     * With mod_mexcbt: status, code filter and the course summary.
     */
    public function test_mexcbt_path(): void {
        if (!data_source::has_mexcbt()) {
            $this->markTestSkipped('mod_mexcbt is not installed.');
        }
        $this->resetAfterTest();
        [$course, , $teacher, $student1, $student2] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $math = $gen->create_module('mexcbt', [
            'course' => $course->id,
            'name' => 'Maths check',
            'deliveryid' => 'http://cbt.mock.local/tao.rdf#d-math',
            'academicstandardcodes' => json_encode(['8350731111000000']),
        ]);
        $gen->create_module('mexcbt', [
            'course' => $course->id,
            'name' => 'Japanese check',
            'deliveryid' => 'http://cbt.mock.local/tao.rdf#d-ja',
            'academicstandardcodes' => json_encode(['8150000000000000']),
        ]);
        $gen->get_plugin_generator('mod_mexcbt')->create_score((int)$math->id, (int)$student1->id, [
            'activityprogress' => 'Completed',
            'gradingprogress' => 'FullyGraded',
            'scoregiven' => 8,
            'scoremaximum' => 10,
        ]);

        $source = new data_source($course);
        $this->assertSame(['8150000000000000', '8350731111000000'], $source->get_standard_codes());

        $all = $source->get_columns((int)$teacher->id);
        $this->assertCount(3, $all); // Two MEXCBT + one LTI.

        $filtered = $source->get_columns((int)$teacher->id, '8350731111000000');
        $this->assertCount(1, $filtered);
        $column = reset($filtered);
        $this->assertSame('mexcbt', $column->type);
        $this->assertSame('http://cbt.mock.local/tao.rdf#d-math', $column->deliveryid);

        $results = $source->get_results($filtered, [$student1->id, $student2->id], false);
        $this->assertTrue($results[$student1->id][$column->key]->taken);
        $this->assertSame('Completed', $results[$student1->id][$column->key]->status);
        $this->assertFalse($results[$student2->id][$column->key]->taken);

        // Two students < threshold 5: withheld.
        $this->assertTrue($source->get_course_summary(5)->withheld);
        $summary = $source->get_course_summary(1);
        $this->assertSame(2, $summary->students);
        $this->assertSame(2, $summary->mexcbt);
        $this->assertSame(1, $summary->lti);
        $this->assertEqualsWithDelta(25.0, $summary->takenpercent, 0.01); // 1 of 4.
        $this->assertEqualsWithDelta(80.0, $summary->averagepercent, 0.01);
    }

    /**
     * A MEXCBT test the student has started but not handed in is "In progress", not "Not taken".
     *
     * @param string $progress activityProgress sent by MEXCBT
     * @param string $expected the badge text
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('progress_provider')]
    public function test_progress_badge(string $progress, string $expected): void {
        if (!data_source::has_mexcbt()) {
            $this->markTestSkipped('mod_mexcbt is not installed.');
        }
        $this->resetAfterTest();
        [$course, , $teacher, $student1] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $mexcbt = $gen->create_module('mexcbt', ['course' => $course->id, 'name' => 'Maths check']);
        $gen->get_plugin_generator('mod_mexcbt')->create_score((int)$mexcbt->id, (int)$student1->id, [
            'activityprogress' => $progress,
            'gradingprogress' => 'NotReady',
            'scoregiven' => null,
            'scoremaximum' => null,
        ]);

        $source = new data_source($course);
        $columns = $source->get_columns((int)$teacher->id);
        $key = 'mexcbt_' . $mexcbt->cmid;
        $cell = $source->get_results($columns, [$student1->id], false)[$student1->id][$key];
        $html = class_table::render_cell($columns[$key], $cell);
        $this->assertStringContainsString('>' . $expected . '</span>', $html);
        // Only a test that was handed in counts as taken in the school view: 0 or 1 of 2 students.
        $summary = $source->get_course_summary(1);
        $this->assertEqualsWithDelta($expected === 'Taken' ? 50.0 : 0.0, $summary->takenpercent, 0.01);
    }

    /**
     * Every activityProgress value with its badge.
     *
     * @return array[]
     */
    public static function progress_provider(): array {
        return [
            'Initialized' => ['Initialized', 'Not taken'],
            'Started' => ['Started', 'In progress'],
            'InProgress' => ['InProgress', 'In progress'],
            'Submitted' => ['Submitted', 'Taken'],
            'Completed' => ['Completed', 'Taken'],
        ];
    }

    /**
     * School averages leave out grade items hidden in the gradebook unless the viewer may see hidden grades.
     */
    public function test_course_summary_hidden_grade_items(): void {
        global $CFG;
        if (!data_source::has_mexcbt()) {
            $this->markTestSkipped('mod_mexcbt is not installed.');
        }
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        [$course, , , $student1, $student2] = $this->setup_course();
        $gen = $this->getDataGenerator();
        $mgen = $gen->get_plugin_generator('mod_mexcbt');
        $shown = $gen->create_module('mexcbt', [
            'course' => $course->id,
            'name' => 'Shown check',
            'deliveryid' => 'http://cbt.mock.local/tao.rdf#d-shown',
        ]);
        $hidden = $gen->create_module('mexcbt', [
            'course' => $course->id,
            'name' => 'Hidden check',
            'deliveryid' => 'http://cbt.mock.local/tao.rdf#d-hidden',
        ]);
        $mgen->create_score((int)$shown->id, (int)$student1->id, ['scoregiven' => 8, 'scoremaximum' => 10]);
        $mgen->create_score((int)$shown->id, (int)$student2->id, ['scoregiven' => 6, 'scoremaximum' => 10]);
        $mgen->create_score((int)$hidden->id, (int)$student1->id, ['scoregiven' => 2, 'scoremaximum' => 10]);
        $mgen->create_score((int)$hidden->id, (int)$student2->id, ['scoregiven' => 0, 'scoremaximum' => 10]);
        $item = \grade_item::fetch([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'mexcbt',
            'iteminstance' => $hidden->id,
            'itemnumber' => 0,
        ]);
        $this->assertInstanceOf(\grade_item::class, $item);
        $item->set_hidden(1);

        $source = new data_source($course);
        // Without moodle/grade:viewhidden: only the shown activity, (80 + 60) / 2.
        $summary = $source->get_course_summary(1, false);
        $this->assertEqualsWithDelta(70.0, $summary->averagepercent, 0.01);
        $this->assertEqualsWithDelta(100.0, $summary->takenpercent, 0.01);
        // With it: every score, (80 + 60 + 20 + 0) / 4.
        $summary = $source->get_course_summary(1, true);
        $this->assertEqualsWithDelta(40.0, $summary->averagepercent, 0.01);
    }

    /**
     * With tool_eportal_xapi: per-item correct rate, latest answer per student only.
     */
    public function test_item_analysis_with_xapi(): void {
        if (!data_source::has_xapi()) {
            $this->markTestSkipped('tool_eportal_xapi is not installed.');
        }
        $this->resetAfterTest();
        [, , , $student1, $student2] = $this->setup_course();
        $xgen = $this->getDataGenerator()->get_plugin_generator('tool_eportal_xapi');
        $delivery = 'http://cbt.mock.local/tao.rdf#d-item';
        $item = 'http://cbt.mock.local/tao.rdf#i-q1';
        $answered = ['id' => 'http://adlnet.gov/expapi/verbs/answered', 'display' => ['en' => 'answered']];
        $make = function (int $userid, bool $success, string $time) use ($xgen, $delivery, $item, $answered) {
            $xgen->create_statement([
                'deliveryid' => $delivery,
                'verb' => $answered,
                'object' => ['id' => $item, 'definition' => ['type' => 'http://adlnet.gov/expapi/activities/cmi.interaction']],
                'result' => ['success' => $success, 'completion' => true],
                'timestamp' => $time,
            ], $userid);
        };
        // Student 1 first wrong, then right: only the latest counts.
        $make((int)$student1->id, false, '2026-10-01T01:00:00.000+00:00');
        $make((int)$student1->id, true, '2026-10-01T02:00:00.000+00:00');
        $make((int)$student2->id, false, '2026-10-01T01:30:00.000+00:00');

        $analysis = data_source::get_item_analysis($delivery, [(int)$student1->id, (int)$student2->id]);
        $this->assertTrue($analysis->available);
        $this->assertSame(2, $analysis->students);
        $this->assertCount(1, $analysis->items);
        $row = $analysis->items[0];
        $this->assertSame($item, $row->objectid);
        $this->assertSame(2, $row->answered);
        $this->assertSame(1, $row->correct);
        $this->assertEqualsWithDelta(50.0, $row->percent, 0.01);

        // A student outside the scope is not counted.
        $only1 = data_source::get_item_analysis($delivery, [(int)$student1->id]);
        $this->assertSame(1, $only1->students);
        $this->assertEqualsWithDelta(100.0, $only1->items[0]->percent, 0.01);
    }
}
