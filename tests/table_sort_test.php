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

use moodle_url;
use report_eportal\local\category_table;
use report_eportal\local\class_table;
use report_eportal\local\item_table;

/**
 * Sorting of the report tables: every data column sorts both ways, empty values last.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(class_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(item_table::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(category_table::class)]
final class table_sort_test extends \advanced_testcase {
    /**
     * Ids of the given records, in order.
     *
     * @param array $records
     * @param string $field
     * @return array
     */
    private function ids(array $records, string $field = 'id'): array {
        return array_values(array_map(fn($r) => $r->$field, $records));
    }

    /**
     * The class view sorts by a result column and by UUID, with empty values last.
     */
    public function test_class_table_result_and_uuid_columns(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $column = (object)['key' => 'lti_7', 'type' => 'lti', 'name' => 'Drill'];
        $students = [
            11 => (object)['id' => 11, 'lastname' => 'Abe', 'firstname' => 'A'],
            12 => (object)['id' => 12, 'lastname' => 'Baba', 'firstname' => 'B'],
            13 => (object)['id' => 13, 'lastname' => 'Chiba', 'firstname' => 'C'],
            14 => (object)['id' => 14, 'lastname' => 'Doi', 'firstname' => 'D'],
        ];
        $results = [
            11 => ['lti_7' => (object)['grade' => 50.0]],
            12 => ['lti_7' => (object)['grade' => null]],
            13 => ['lti_7' => (object)['grade' => 90.0]],
            14 => [],
        ];
        $uuids = [11 => 'c-uuid', 12 => 'a-uuid', 13 => null, 14 => 'b-uuid'];

        $make = function (string $sortby, int $order) use ($course, $column): class_table {
            $table = new class_table(
                (int)$course->id,
                new moodle_url('/report/eportal/index.php', ['id' => $course->id]),
                ['lti_7' => $column],
                true,
                true
            );
            $table->set_sortdata([['sortby' => $sortby, 'sortorder' => $order]]);
            $table->setup();
            return $table;
        };

        $sorted = $make('lti_7', SORT_DESC)->sort_students($students, $results, $uuids);
        $this->assertSame([13, 11, 12, 14], $this->ids($sorted));
        $this->assertSame([13, 11, 12, 14], array_keys($sorted));
        $sorted = $make('lti_7', SORT_ASC)->sort_students($students, $results, $uuids);
        $this->assertSame([11, 13, 12, 14], $this->ids($sorted));

        $sorted = $make('uuid', SORT_ASC)->sort_students($students, $results, $uuids);
        $this->assertSame([12, 14, 11, 13], $this->ids($sorted));
        $sorted = $make('uuid', SORT_DESC)->sort_students($students, $results, $uuids);
        $this->assertSame([11, 14, 12, 13], $this->ids($sorted));

        // Name sorts are left to the query: the order given is kept.
        $sorted = $make('lastname', SORT_DESC)->sort_students($students, $results, $uuids);
        $this->assertSame([11, 12, 13, 14], $this->ids($sorted));
    }

    /**
     * The question analysis sorts by label (natural order), counts and correct rate.
     */
    public function test_item_table(): void {
        $this->resetAfterTest();
        $items = [
            (object)['objectid' => 'i1', 'label' => 'Question 10', 'answered' => 3, 'correct' => 1, 'percent' => 50.0],
            (object)['objectid' => 'i2', 'label' => 'Question 2', 'answered' => 5, 'correct' => 0, 'percent' => null],
            (object)['objectid' => 'i3', 'label' => 'Question 1', 'answered' => 4, 'correct' => 4, 'percent' => 100.0],
        ];
        $make = function (string $sortby, int $order): item_table {
            $table = new item_table(99, new moodle_url('/report/eportal/item.php', ['id' => 1, 'cmid' => 99]));
            $table->set_sortdata([['sortby' => $sortby, 'sortorder' => $order]]);
            $table->setup();
            return $table;
        };

        $this->assertSame(['i3', 'i2', 'i1'], $this->ids($make('item', SORT_ASC)->sort_items($items), 'objectid'));
        $this->assertSame(['i1', 'i2', 'i3'], $this->ids($make('item', SORT_DESC)->sort_items($items), 'objectid'));
        $this->assertSame(['i2', 'i3', 'i1'], $this->ids($make('answered', SORT_DESC)->sort_items($items), 'objectid'));
        $this->assertSame(['i2', 'i1', 'i3'], $this->ids($make('correct', SORT_ASC)->sort_items($items), 'objectid'));
        $this->assertSame(['i3', 'i1', 'i2'], $this->ids($make('percent', SORT_DESC)->sort_items($items), 'objectid'));
        $this->assertSame(['i1', 'i3', 'i2'], $this->ids($make('percent', SORT_ASC)->sort_items($items), 'objectid'));
    }

    /**
     * The school view sorts by name and by each figure, withheld figures last.
     */
    public function test_category_table(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $category = $gen->create_category();
        $row = function (string $name, int $students, ?float $average): \stdClass {
            return (object)[
                'course' => (object)['id' => 0, 'fullname' => $name],
                'name' => $name,
                'classtype' => null,
                'students' => $students,
                'mexcbt' => 1,
                'lti' => 0,
                'taken' => $average,
                'average' => $average,
                'withheld' => $average === null,
                'averagewithheld' => false,
            ];
        };
        $rows = [$row('Class 10', 30, 55.0), $row('Class 2', 3, null), $row('Class 1', 25, 80.0)];
        $make = function (string $sortby, int $order) use ($category): category_table {
            $table = new category_table((int)$category->id, new moodle_url('/report/eportal/category.php'));
            $table->set_sortdata([['sortby' => $sortby, 'sortorder' => $order]]);
            $table->setup();
            return $table;
        };

        $table = $make('course', SORT_ASC);
        $this->assertFalse($table->sort_needs_figures());
        $this->assertSame(['Class 1', 'Class 2', 'Class 10'], $this->ids($table->sort_rows($rows), 'name'));
        $table = $make('average', SORT_DESC);
        $this->assertTrue($table->sort_needs_figures());
        $this->assertSame(['Class 1', 'Class 10', 'Class 2'], $this->ids($table->sort_rows($rows), 'name'));
        $this->assertSame(['Class 10', 'Class 1', 'Class 2'], $this->ids($make('average', SORT_ASC)->sort_rows($rows), 'name'));
        $this->assertSame(['Class 2', 'Class 1', 'Class 10'], $this->ids($make('students', SORT_ASC)->sort_rows($rows), 'name'));
    }

    /**
     * A course row from the listing record: counts filled, figures withheld below the threshold.
     */
    public function test_category_build_row(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['fullname' => 'Year 5 Class 1', 'summary' => '']);
        $gen->create_module('lti', ['course' => $course->id]);
        $gen->create_and_enrol($course, 'student');
        $gen->create_and_enrol($course, 'student');
        $this->setAdminUser();

        $record = (object)['id' => (int)$course->id, 'fullname' => $course->fullname, 'cacherev' => $course->cacherev];
        $row = category_table::build_row($record, 5);
        $this->assertSame('Year 5 Class 1', $row->name);
        $this->assertSame(2, $row->students);
        $this->assertSame(1, $row->lti);
        $this->assertSame(0, $row->mexcbt);
        $this->assertNull($row->taken);
        $this->assertNull($row->average);
    }
}
