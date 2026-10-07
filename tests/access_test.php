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

use report_eportal\local\page_helper;

/**
 * Access rules: a student sees only their own results; teachers respect separate groups.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(page_helper::class)]
final class access_test extends \advanced_testcase {
    /**
     * Default archetype grants match RELATIONS §6.1.
     */
    public function test_default_capabilities(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = \context_course::instance($course->id);
        $student = $gen->create_and_enrol($course, 'student');
        $teacher = $gen->create_and_enrol($course, 'teacher');
        $editor = $gen->create_and_enrol($course, 'editingteacher');

        $this->assertTrue(has_capability('report/eportal:viewown', $context, $student));
        $this->assertFalse(has_capability('report/eportal:view', $context, $student));
        $this->assertFalse(has_capability('report/eportal:export', $context, $student));
        $this->assertTrue(has_capability('report/eportal:view', $context, $teacher));
        $this->assertFalse(has_capability('report/eportal:export', $context, $teacher));
        $this->assertTrue(has_capability('report/eportal:export', $context, $editor));
        $this->assertFalse(has_capability(
            'report/eportal:viewcategory',
            \context_coursecat::instance($course->category),
            $editor
        ));
    }

    /**
     * A student may open only their own page.
     */
    public function test_student_sees_only_own(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $context = \context_course::instance($course->id);
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');

        $this->setUser($student1);
        $this->assertTrue(page_helper::can_view_user($course, $context, (int)$student1->id));
        $this->assertFalse(page_helper::can_view_user($course, $context, (int)$student2->id));
    }

    /**
     * A teacher may open students of the course only, within their groups in separate-groups mode.
     */
    public function test_teacher_and_groups(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $context = \context_course::instance($course->id);
        $teacher = $gen->create_and_enrol($course, 'teacher');
        $studenta = $gen->create_and_enrol($course, 'student');
        $studentb = $gen->create_and_enrol($course, 'student');
        $outsider = $gen->create_user();
        $groupa = $gen->create_group(['courseid' => $course->id]);
        $groupb = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $gen->create_group_member(['groupid' => $groupa->id, 'userid' => $studenta->id]);
        $gen->create_group_member(['groupid' => $groupb->id, 'userid' => $studentb->id]);

        $this->setUser($teacher);
        $this->assertTrue(page_helper::can_view_user($course, $context, (int)$studenta->id));
        $this->assertFalse(page_helper::can_view_user($course, $context, (int)$studentb->id));
        $this->assertFalse(page_helper::can_view_user($course, $context, (int)$outsider->id));
        $this->assertSame((int)$groupa->id, page_helper::get_allowed_group($course, $context));

        // A teacher in no group sees nobody.
        $lonely = $gen->create_and_enrol($course, 'teacher');
        $this->setUser($lonely);
        $this->assertFalse(page_helper::get_allowed_group($course, $context));
    }

    /**
     * The threshold setting is read with a floor of 1.
     */
    public function test_min_students(): void {
        $this->resetAfterTest();
        $this->assertSame(5, page_helper::min_students());
        set_config('itemanalysisminstudents', 0, 'report_eportal');
        $this->assertSame(1, page_helper::min_students());
        set_config('itemanalysisminstudents', 12, 'report_eportal');
        $this->assertSame(12, page_helper::min_students());
    }
}
