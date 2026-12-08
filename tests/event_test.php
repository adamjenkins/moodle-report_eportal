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

use report_eportal\event\own_report_viewed;
use report_eportal\event\report_viewed;

/**
 * Report events: a student's view of their own results is participation, a teacher's view teaching.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(report_viewed::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(own_report_viewed::class)]
final class event_test extends \advanced_testcase {
    /**
     * Education levels and the shared data of both events.
     */
    public function test_education_levels(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $context = \context_course::instance($course->id);
        $student = $gen->create_and_enrol($course, 'student');
        $this->setUser($student);

        $sink = $this->redirectEvents();
        own_report_viewed::create([
            'context' => $context,
            'relateduserid' => $student->id,
            'other' => ['view' => 'student'],
        ])->trigger();
        report_viewed::create([
            'context' => $context,
            'other' => ['view' => 'class'],
        ])->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(2, $events);
        $this->assertInstanceOf(own_report_viewed::class, $events[0]);
        $this->assertSame(\core\event\base::LEVEL_PARTICIPATING, $events[0]->edulevel);
        $this->assertSame((int)$student->id, (int)$events[0]->relateduserid);
        $this->assertStringContainsString('/report/eportal/user.php', $events[0]->get_url()->out(false));
        $this->assertSame(\core\event\base::LEVEL_TEACHING, $events[1]->edulevel);
    }
}
