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

/**
 * Render tests for the report's templates: every state renders, with no missing string.
 *
 * @package    report_eportal
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class templates_test extends \advanced_testcase {
    /**
     * Render a template with the core renderer.
     *
     * @param string $name template name without component
     * @param array $context
     * @return string
     */
    private function render(string $name, array $context): string {
        global $PAGE;
        $html = $PAGE->get_renderer('core')->render_from_template('report_eportal/' . $name, $context);
        $this->assertStringNotContainsString('[[', $html);
        return $html;
    }

    /**
     * The badge shows taken and not taken.
     */
    public function test_badge(): void {
        $this->assertStringContainsString('text-bg-success', $this->render('badge', ['taken' => true]));
        $this->assertStringContainsString('>Taken</span>', $this->render('badge', ['taken' => true]));
        $html = $this->render('badge', ['taken' => false]);
        $this->assertStringContainsString('text-bg-secondary', $html);
        $this->assertStringContainsString('>Not taken</span>', $html);
    }

    /**
     * The progress cell shows the rate and a bar of that width.
     */
    public function test_progress(): void {
        $html = $this->render('progress', ['label' => '55.0%', 'percent' => 55.0]);
        $this->assertStringContainsString('55.0%', $html);
        $this->assertStringContainsString('style="width: 55%"', $html);
    }

    /**
     * The question analysis page: notices escaped, table and student count shown.
     */
    public function test_item_view(): void {
        $base = [
            'groupselector' => '',
            'backurl' => 'https://example.com/report/eportal/index.php?id=2',
            'notices' => [],
            'hasnotices' => false,
            'hastable' => true,
            'students' => 12,
            'table' => '<table id="t"></table>',
        ];
        $html = $this->render('item_view', $base);
        $this->assertStringContainsString('Based on the answers of 12 students.', $html);
        $this->assertStringContainsString('<table id="t"></table>', $html);
        $this->assertStringContainsString('Back to the class view', $html);

        $html = $this->render('item_view', [
            'notices' => [['message' => 'A & <b>B</b>']],
            'hasnotices' => true,
            'hastable' => false,
            'table' => '',
        ] + $base);
        $this->assertStringContainsString('A &amp; &lt;b&gt;B&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('Based on the answers', $html);
    }

    /**
     * The school view: notices, table and the withheld explanation.
     */
    public function test_category_view(): void {
        $html = $this->render('category_view', [
            'nomexcbt' => true,
            'nocourses' => false,
            'table' => '<table id="t"></table>',
            'withheld' => true,
            'min' => 5,
        ]);
        $this->assertStringContainsString('<table id="t"></table>', $html);
        $this->assertStringContainsString('fewer than 5 students', $html);
        $this->assertStringContainsString('taken rate and average score', $html);

        $html = $this->render('category_view', [
            'nomexcbt' => false,
            'nocourses' => true,
            'table' => '',
            'withheld' => false,
            'min' => 5,
        ]);
        $this->assertStringContainsString('There are no courses in this category.', $html);
        $this->assertStringNotContainsString('<table', $html);
    }

    /**
     * The student view prints the badge partial for MEXCBT rows only.
     */
    public function test_student_view_badge(): void {
        $row = [
            'name' => 'Check',
            'url' => null,
            'type' => 'MEXCBT',
            'ismexcbt' => true,
            'grade' => '8.00',
            'hasbadge' => true,
            'taken' => false,
            'date' => '',
            'history' => [],
            'hashistory' => false,
        ];
        $html = $this->render('student_view', [
            'isself' => true,
            'fullname' => 'Taro Yamada',
            'backurl' => null,
            'notices' => [],
            'hasnotices' => false,
            'hasrows' => true,
            'rows' => [$row, ['hasbadge' => false, 'taken' => false, 'type' => 'External tool'] + $row],
        ]);
        $this->assertSame(1, substr_count($html, '>Not taken</span>'));
    }
}
