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
use report_eportal\local\page_helper;

/**
 * Tests for the 学習指導要領コード filter of the class view.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(page_helper::class)]
final class page_helper_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        unset($_GET['code'], $_POST['code']);
        parent::tearDown();
    }

    /**
     * A course with one MEXCBT activity carrying the given codes.
     *
     * The codes are written to the table directly, as a backup file or a Deep Linking response can
     * store any string there.
     *
     * @param string[] $codes
     * @return \stdClass the course
     */
    private function course_with_codes(array $codes): \stdClass {
        global $DB;
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['summary' => '']);
        $mexcbt = $gen->create_module('mexcbt', [
            'course' => $course->id,
            'name' => 'Code check',
            'deliveryid' => 'http://cbt.mock.local/tao.rdf#d-codes',
        ]);
        $DB->set_field('mexcbt', 'academicstandardcodes', json_encode($codes), ['id' => $mexcbt->id]);
        return $course;
    }

    /**
     * A code containing HTML is escaped in the filter menu's option label (core prints labels raw).
     */
    public function test_code_filter_escapes_codes(): void {
        global $PAGE;
        if (!data_source::has_mexcbt()) {
            $this->markTestSkipped('mod_mexcbt is not installed.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course_with_codes(['A&amp;<b>bold</b>', '8350731111000000']);
        $PAGE->set_url(new \moodle_url('/report/eportal/index.php', ['id' => $course->id]));
        $PAGE->set_context(\context_course::instance($course->id));

        $html = page_helper::code_filter($PAGE->get_renderer('core'), new data_source($course), '');

        $this->assertStringContainsString('>A&amp;amp;&lt;b&gt;bold&lt;/b&gt;</option>', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
        $this->assertStringContainsString('>8350731111000000</option>', $html);
    }

    /**
     * No codes, no menu.
     */
    public function test_code_filter_without_codes(): void {
        global $PAGE;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $PAGE->set_url(new \moodle_url('/report/eportal/index.php', ['id' => $course->id]));
        $this->assertNull(page_helper::code_filter($PAGE->get_renderer('core'), new data_source($course), ''));
    }

    /**
     * A listed code with a dot, a space and kanji is accepted as it is; a code the course does not list is not.
     */
    public function test_code_param_accepts_listed_codes_only(): void {
        if (!data_source::has_mexcbt()) {
            $this->markTestSkipped('mod_mexcbt is not installed.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->course_with_codes(['A1.2 算数', '8350731111000000']);
        $source = new data_source($course);

        $_GET['code'] = 'A1.2 算数';
        $this->assertSame('A1.2 算数', page_helper::get_code_param($source));
        // The filter then keeps the activity carrying that code.
        $this->assertCount(1, $source->get_columns((int)get_admin()->id, page_helper::get_code_param($source)));

        $_GET['code'] = '8350731111000000';
        $this->assertSame('8350731111000000', page_helper::get_code_param($source));

        $_GET['code'] = 'A12';
        $this->assertSame('', page_helper::get_code_param($source));

        unset($_GET['code']);
        $this->assertSame('', page_helper::get_code_param($source));
    }
}
