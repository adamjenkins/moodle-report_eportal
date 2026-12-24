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

use report_eportal\local\category_table;
use report_eportal\local\summary_cache;

/**
 * Tests for the school view's course summary cache and its invalidation.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(summary_cache::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(category_table::class)]
final class summary_cache_test extends \advanced_testcase {
    /**
     * The course record as the school view's listing gives it (with the current cacherev).
     *
     * @param int $courseid
     * @return \stdClass
     */
    private function listing_record(int $courseid): \stdClass {
        global $DB;
        $course = $DB->get_record('course', ['id' => $courseid], 'id, category, shortname, fullname, visible, cacherev');
        $course->id = (int)$course->id;
        return $course;
    }

    /**
     * Figures are served from the cache until an event or a course cache revision says they changed.
     */
    public function test_figures_are_cached_and_invalidated(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $lti = $gen->create_module('lti', ['course' => $course->id]);
        $student1 = $gen->create_and_enrol($course, 'student');
        $student2 = $gen->create_and_enrol($course, 'student');
        $courseid = (int)$course->id;

        $this->assertSame(2, category_table::build_row($this->listing_record($courseid), 5)->students);

        // A change no event reports (a direct database write) is not seen: the figures come from the cache.
        $DB->delete_records('user_enrolments', ['userid' => $student2->id]);
        $this->assertSame(2, category_table::build_row($this->listing_record($courseid), 5)->students);

        // Enrolling students fires user_enrolment_created, so the course's figures are computed again.
        $gen->enrol_user($gen->create_user()->id, $courseid, 'student');
        $gen->enrol_user($gen->create_user()->id, $courseid, 'student');
        $this->assertSame(3, category_table::build_row($this->listing_record($courseid), 5)->students);

        // A grade fires user_graded, which drops the course's entry.
        $cache = \cache::make('report_eportal', summary_cache::AREA);
        $this->assertNotFalse($cache->get($courseid));
        grade_update(
            'mod/lti',
            $courseid,
            'mod',
            'lti',
            $lti->id,
            0,
            [$student1->id => (object)['userid' => $student1->id, 'rawgrade' => 50]]
        );
        $this->assertFalse($cache->get($courseid));

        // A new course cache revision (activities changed) is not served the old figures.
        $this->assertSame(3, category_table::build_row($this->listing_record($courseid), 5)->students);
        $DB->delete_records('user_enrolments', ['userid' => $student1->id]);
        rebuild_course_cache($courseid);
        $this->assertSame(2, category_table::build_row($this->listing_record($courseid), 5)->students);
    }

    /**
     * Each threshold and hidden-grade view is kept apart, and a purge clears them all.
     */
    public function test_variants_and_purge(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $gen->create_and_enrol($course, 'student');
        $record = $this->listing_record((int)$course->id);

        $a = summary_cache::get($record, 5, false);
        $b = summary_cache::get($record, 1, true);
        $this->assertSame(1, (int)$a->summary->students);
        $this->assertSame(1, (int)$b->summary->students);
        $entry = \cache::make('report_eportal', summary_cache::AREA)->get((int)$course->id);
        $this->assertSame(['5_0', '1_1'], array_keys($entry['variants']));

        summary_cache::purge_course((int)$course->id);
        $this->assertFalse(\cache::make('report_eportal', summary_cache::AREA)->get((int)$course->id));
    }
}
