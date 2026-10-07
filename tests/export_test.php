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

use report_eportal\local\data_source;
use report_eportal\local\exporter;

/**
 * Tests for the class-view export.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(exporter::class)]
final class export_test extends \advanced_testcase {
    /**
     * Header and rows line up; grades and kana are exported; the UUID column follows ltisource_eportal.
     */
    public function test_build(): void {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $lti = $gen->create_module('lti', ['course' => $course->id, 'name' => 'Drill & practice']);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->create_and_enrol($course, 'student', [
            'lastname' => '山田', 'firstname' => '太郎',
            'lastnamephonetic' => 'ヤマダ', 'firstnamephonetic' => 'タロウ',
        ]);
        grade_update(
            'mod/lti',
            $course->id,
            'mod',
            'lti',
            $lti->id,
            0,
            [$student->id => (object)['userid' => $student->id, 'rawgrade' => 72]]
        );

        [$columns, $rows] = (new exporter($course))->build((int)$teacher->id, 0, '', true);

        $this->assertCount(1, $rows);
        $row = $rows[0];
        $this->assertSame(array_keys($columns), array_keys($row));
        $this->assertSame('ヤマダ', $row['lastnamephonetic']);
        $this->assertSame('タロウ', $row['firstnamephonetic']);
        $key = 'lti_' . $lti->cmid;
        $this->assertSame('Drill & practice', $columns[$key]); // Entities decoded for the file.
        $this->assertSame('72.00', $row[$key]);

        $this->assertSame(data_source::has_identity(), array_key_exists('uuid', $columns));
        $this->assertArrayNotHasKey($teacher->id, $rows);
    }

    /**
     * The UUID column carries the identity layer's value when it is installed.
     */
    public function test_build_with_identity(): void {
        if (!data_source::has_identity()) {
            $this->markTestSkipped('ltisource_eportal is not installed.');
        }
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $gen->create_module('lti', ['course' => $course->id]);
        $teacher = $gen->create_and_enrol($course, 'editingteacher');
        $student = $gen->get_plugin_generator('ltisource_eportal')->create_eportal_user([
            'eportalclassname' => '1組',
            'eportalshussekino' => '7',
        ]);
        $gen->enrol_user($student->id, $course->id, 'student');
        $uuid = \ltisource_eportal\identity::get_or_create_uuid((int)$student->id);

        [, $rows] = (new exporter($course))->build((int)$teacher->id, 0, '', true);
        $this->assertSame($uuid, $rows[0]['uuid']);
        $this->assertSame('1組', $rows[0]['classname']);
        $this->assertSame('7', $rows[0]['shussekino']);
    }
}
