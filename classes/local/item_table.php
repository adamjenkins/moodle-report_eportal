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

namespace report_eportal\local;

use html_writer;
use moodle_url;
use stdClass;

/**
 * Item analysis table for one MEXCBT delivery: % correct per item.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class item_table extends \core_table\flexible_table {
    /**
     * Constructor.
     *
     * @param int $cmid the MEXCBT course module id
     * @param moodle_url $baseurl page URL
     */
    public function __construct(int $cmid, moodle_url $baseurl) {
        parent::__construct('report_eportal_item_' . $cmid);
        $this->define_columns(['item', 'codes', 'answered', 'correct', 'percent']);
        $this->define_headers([
            get_string('item', 'report_eportal'),
            get_string('standardcodes', 'report_eportal'),
            get_string('answered', 'report_eportal'),
            get_string('correct', 'report_eportal'),
            get_string('percentcorrect', 'report_eportal'),
        ]);
        $this->define_baseurl($baseurl);
        $this->sortable(true, 'item');
        $this->no_sorting('codes');
        $this->collapsible(false);
        $this->pageable(false);
        $this->column_class('answered', 'text-end');
        $this->column_class('correct', 'text-end');
        $this->column_class('percent', 'text-end');
        $this->set_attribute('class', 'generaltable report-eportal-items');
        $this->set_attribute('id', 'report-eportal-item-table');
    }

    /**
     * Order the items by the table's sort columns. Call after setup().
     *
     * Question labels compare in natural order ("Question 2" before "Question 10"); "Correct"
     * sorts by the number of correct answers; a question with no scored answer has no correct
     * rate and always comes last. Ties keep the incoming order (by item id).
     *
     * @param stdClass[] $items from data_source::get_item_analysis()
     * @return stdClass[] the same items in display order
     */
    public function sort_items(array $items): array {
        $sort = $this->get_sort_columns();
        if (!$sort) {
            return array_values($items);
        }
        $items = array_values($items);
        $position = [];
        foreach ($items as $index => $item) {
            $position[spl_object_id($item)] = $index;
        }
        usort($items, function (stdClass $a, stdClass $b) use ($sort, $position): int {
            foreach ($sort as $column => $direction) {
                switch ($column) {
                    case 'item':
                        $cmp = strnatcasecmp((string)$a->label, (string)$b->label);
                        break;
                    case 'answered':
                        $cmp = (int)$a->answered <=> (int)$b->answered;
                        break;
                    case 'correct':
                        $cmp = (int)$a->correct <=> (int)$b->correct;
                        break;
                    case 'percent':
                        if ($a->percent === null || $b->percent === null) {
                            if ($a->percent === $b->percent) {
                                $cmp = 0;
                                break;
                            }
                            // No correct rate: last in either direction.
                            return $a->percent === null ? 1 : -1;
                        }
                        $cmp = (float)$a->percent <=> (float)$b->percent;
                        break;
                    default:
                        $cmp = 0;
                }
                if ($cmp !== 0) {
                    return $direction == SORT_DESC ? -$cmp : $cmp;
                }
            }
            return $position[spl_object_id($a)] <=> $position[spl_object_id($b)];
        });
        return $items;
    }

    /**
     * Add one item row.
     *
     * @param stdClass $item from data_source::get_item_analysis()
     */
    public function add_item(stdClass $item): void {
        $codes = $item->codes ? implode(' ', array_map(fn($c) => html_writer::tag('code', s($c)), $item->codes)) : '-';
        if ($item->percent === null) {
            $percent = get_string('notscored', 'report_eportal');
        } else {
            $percent = format_float($item->percent, 1) . '%';
            $percent .= html_writer::div(
                html_writer::div('', 'progress-bar', [
                    'style' => 'width: ' . (float)$item->percent . '%',
                ]),
                'progress report-eportal-bar',
                ['role' => 'presentation']
            );
        }
        $this->add_data([
            html_writer::span(s($item->label), '', ['title' => $item->objectid]),
            $codes,
            (int)$item->answered,
            (int)$item->correct . ' / ' . (int)$item->scored,
            $percent,
        ]);
    }
}
