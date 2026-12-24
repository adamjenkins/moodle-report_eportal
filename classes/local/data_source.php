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

use context_course;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->libdir . '/enrollib.php');

/**
 * Every read the report makes, with the soft-dependency guards in one place.
 *
 * Sibling plugins of the 学習eポータル suite are called only through their public API classes and
 * only when the plugin is installed and the class exists; every sibling call has a fallback. This
 * class reads raw data and does NOT check capabilities: the pages do that before they call it.
 *
 * @package    report_eportal
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class data_source {
    /** @var string[] MEXCBT activityProgress values that count as "taken" (受検済み). */
    public const TAKEN_STATUSES = ['Submitted', 'Completed'];

    /** @var string[] MEXCBT activityProgress values of a test the student has opened but not handed in (受検中). */
    public const INPROGRESS_STATUSES = ['Started', 'InProgress'];

    /** @var string xAPI verb IRI for a completed test (相互運用標準モデル V6 資料8, p.148-149). */
    public const VERB_COMPLETED = 'http://adlnet.gov/expapi/verbs/completed';

    /** @var string Column type: a MEXCBT activity. */
    public const TYPE_MEXCBT = 'mexcbt';

    /** @var string Column type: an external tool (LTI) activity. */
    public const TYPE_LTI = 'lti';

    /** @var stdClass the course */
    protected stdClass $course;

    /** @var context_course the course context */
    protected context_course $context;

    /** @var array|null cache of MEXCBT activities keyed by mexcbt id */
    protected ?array $mexcbtcache = null;

    /**
     * Constructor.
     *
     * @param stdClass $course the course record
     */
    public function __construct(stdClass $course) {
        $this->course = $course;
        $this->context = context_course::instance($course->id);
    }

    /**
     * Whether a sibling plugin is installed and its API class can be loaded.
     *
     * @param string $component frankenstyle component
     * @param string $class fully qualified API class name
     * @return bool
     */
    public static function is_available(string $component, string $class): bool {
        $info = \core\plugin_manager::instance()->get_plugin_info($component);
        if ($info === null || empty($info->versiondb)) {
            return false;
        }
        return class_exists($class);
    }

    /**
     * Whether mod_mexcbt's API is available.
     *
     * @return bool
     */
    public static function has_mexcbt(): bool {
        return self::is_available('mod_mexcbt', '\mod_mexcbt\api');
    }

    /**
     * Whether tool_eportal_xapi's read API is available.
     *
     * @return bool
     */
    public static function has_xapi(): bool {
        return self::is_available('tool_eportal_xapi', '\tool_eportal_xapi\api');
    }

    /**
     * Whether tool_oneroster's API is available.
     *
     * @return bool
     */
    public static function has_oneroster(): bool {
        return self::is_available('tool_oneroster', '\tool_oneroster\api');
    }

    /**
     * Whether ltisource_eportal's identity API is available.
     *
     * @return bool
     */
    public static function has_identity(): bool {
        return self::is_available('ltisource_eportal', '\ltisource_eportal\identity');
    }

    /**
     * The course record.
     *
     * @return stdClass
     */
    public function get_course(): stdClass {
        return $this->course;
    }

    /**
     * The course context.
     *
     * @return context_course
     */
    public function get_context(): context_course {
        return $this->context;
    }

    /**
     * Users counted as students: enrolled with report/eportal:viewown, active enrolments only.
     *
     * @param int $groupid 0 for all, otherwise one group
     * @param string $orderby SQL ORDER BY on the user table aliased "u" (already validated), '' for the default
     * @return stdClass[] user records with id and every name field, keyed by id
     */
    public function get_students(int $groupid = 0, string $orderby = ''): array {
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $fields = 'u.id, u.idnumber, ' . $namefields;
        return get_enrolled_users(
            $this->context,
            'report/eportal:viewown',
            $groupid,
            $fields,
            $orderby !== '' ? $orderby : null,
            0,
            0,
            true
        );
    }

    /**
     * MEXCBT activities in the course, from mod_mexcbt's API. Empty when mod_mexcbt is absent.
     *
     * @return stdClass[] keyed by mexcbt id; fields as \mod_mexcbt\api::get_activities_in_course() returns them
     */
    public function get_mexcbt_activities(): array {
        if ($this->mexcbtcache !== null) {
            return $this->mexcbtcache;
        }
        $this->mexcbtcache = [];
        if (!self::has_mexcbt()) {
            return $this->mexcbtcache;
        }
        foreach (\mod_mexcbt\api::get_activities_in_course((int)$this->course->id) as $activity) {
            $activity->academicstandardcodes = array_values(array_filter(
                array_map('strval', (array)($activity->academicstandardcodes ?? [])),
                fn(string $code): bool => $code !== ''
            ));
            $this->mexcbtcache[(int)$activity->id] = $activity;
        }
        return $this->mexcbtcache;
    }

    /**
     * Every distinct 学習指導要領コード used by the course's MEXCBT activities, sorted.
     *
     * @return string[]
     */
    public function get_standard_codes(): array {
        $codes = [];
        foreach ($this->get_mexcbt_activities() as $activity) {
            foreach ($activity->academicstandardcodes as $code) {
                $codes[$code] = $code;
            }
        }
        ksort($codes, SORT_STRING);
        return array_values($codes);
    }

    /**
     * The report columns: MEXCBT and LTI activities the viewer can see, in course order.
     *
     * With a 学習指導要領コード filter, only MEXCBT activities carrying that code remain (LTI tools
     * carry no codes).
     *
     * @param int $viewerid the user looking at the report (visibility is checked for them)
     * @param string $code 学習指導要領コード filter, '' for none
     * @return stdClass[] {key, type, cmid, instance, name, deliveryid, codes, reviewable}
     */
    public function get_columns(int $viewerid, string $code = ''): array {
        $modinfo = get_fast_modinfo($this->course, $viewerid);
        $mexcbt = $this->get_mexcbt_activities();
        $columns = [];
        foreach ($modinfo->get_cms() as $cm) {
            if (!in_array($cm->modname, [self::TYPE_MEXCBT, self::TYPE_LTI], true) || !$cm->uservisible) {
                continue;
            }
            $column = (object)[
                'key' => $cm->modname . '_' . $cm->id,
                'type' => $cm->modname,
                'cmid' => (int)$cm->id,
                'instance' => (int)$cm->instance,
                'name' => $cm->get_formatted_name(),
                'deliveryid' => null,
                'codes' => [],
                'reviewable' => false,
            ];
            if ($cm->modname === self::TYPE_MEXCBT) {
                if (isset($mexcbt[(int)$cm->instance])) {
                    $activity = $mexcbt[(int)$cm->instance];
                    $column->deliveryid = $activity->deliveryid ?? null;
                    $column->codes = $activity->academicstandardcodes;
                    $column->reviewable = !empty($activity->reviewable);
                }
            }
            if ($code !== '' && !in_array($code, $column->codes, true)) {
                continue;
            }
            $columns[$column->key] = $column;
        }
        return $columns;
    }

    /**
     * Results per user and column.
     *
     * Gradebook grades come from grade_get_grades() for both module types (always available).
     * MEXCBT progress comes from mod_mexcbt's API when it is installed.
     *
     * @param stdClass[] $columns from get_columns()
     * @param int[] $userids users to read
     * @param bool $canviewhidden whether the viewer may see hidden grades
     * @return array [userid][columnkey] => stdClass{grade: ?float, display: string, hidden: bool,
     *     status: ?string, taken: ?bool, inprogress: bool, timemodified: ?int, scoregiven: ?float,
     *     scoremaximum: ?float}; timemodified is the last MEXCBT result, or for LTI when the grade was given
     */
    public function get_results(array $columns, array $userids, bool $canviewhidden): array {
        $results = [];
        $userids = array_values(array_map('intval', $userids));
        foreach ($userids as $userid) {
            $results[$userid] = [];
        }
        if (!$userids) {
            return $results;
        }
        $hasmexcbt = self::has_mexcbt();
        foreach ($columns as $column) {
            $grades = grade_get_grades($this->course->id, 'mod', $column->type, $column->instance, $userids);
            $item = $grades->items[0] ?? null;
            $progress = [];
            if ($column->type === self::TYPE_MEXCBT && $hasmexcbt) {
                $progress = \mod_mexcbt\api::get_results($column->instance, $userids);
            }
            foreach ($userids as $userid) {
                $cell = (object)[
                    'grade' => null,
                    'display' => '-',
                    'hidden' => false,
                    'status' => null,
                    'taken' => null,
                    'inprogress' => false,
                    'timemodified' => null,
                    'scoregiven' => null,
                    'scoremaximum' => null,
                ];
                if ($item && isset($item->grades[$userid])) {
                    $grade = $item->grades[$userid];
                    $hidden = !empty($item->hidden) || !empty($grade->hidden);
                    if ($hidden && !$canviewhidden) {
                        $cell->hidden = true;
                        $cell->display = get_string('hiddengrade', 'report_eportal');
                    } else if ($grade->grade !== null && $grade->grade !== false) {
                        $cell->grade = (float)$grade->grade;
                        $cell->display = (string)$grade->str_grade;
                        // Never for a hidden grade: its date would show that a grade exists.
                        if ($column->type === self::TYPE_LTI && !empty($grade->dategraded)) {
                            $cell->timemodified = (int)$grade->dategraded;
                        }
                    }
                }
                if ($column->type === self::TYPE_MEXCBT && $hasmexcbt) {
                    $cell->taken = false;
                    if (isset($progress[$userid])) {
                        $result = $progress[$userid];
                        $cell->status = $result->activityprogress !== null ? (string)$result->activityprogress : null;
                        $cell->taken = in_array($cell->status, self::TAKEN_STATUSES, true);
                        $cell->inprogress = in_array($cell->status, self::INPROGRESS_STATUSES, true);
                        $cell->timemodified = $result->timemodified !== null ? (int)$result->timemodified : null;
                        if (!$cell->hidden) {
                            $cell->scoregiven = $result->scoregiven !== null ? (float)$result->scoregiven : null;
                            $cell->scoremaximum = $result->scoremaximum !== null ? (float)$result->scoremaximum : null;
                        }
                    }
                }
                $results[$userid][$column->key] = $cell;
            }
        }
        return $results;
    }

    /**
     * Course facts from tool_oneroster (homeroom or subject class), or null.
     *
     * @return object|null \tool_oneroster\course_info when available
     */
    public function get_course_info(): ?object {
        if (!self::has_oneroster()) {
            return null;
        }
        return \tool_oneroster\api::get_course_info((int)$this->course->id);
    }

    /**
     * The user's 利用者識別子（UUID）, or null when ltisource_eportal is absent or no UUID is assigned.
     *
     * @param int $userid
     * @return string|null
     */
    public static function get_uuid(int $userid): ?string {
        if (!self::has_identity()) {
            return null;
        }
        return \ltisource_eportal\identity::get_uuid($userid);
    }

    /**
     * The user's 出席番号 and 主所属クラス from ltisource_eportal, when available.
     *
     * @param int $userid
     * @return stdClass{classname: ?string, shussekino: ?string}
     */
    public static function get_roster_profile(int $userid): stdClass {
        $out = (object)['classname' => null, 'shussekino' => null];
        if (!self::has_identity()) {
            return $out;
        }
        $profile = \ltisource_eportal\identity::get_profile($userid);
        $out->classname = $profile->classname;
        $out->shussekino = $profile->shussekino;
        return $out;
    }

    /**
     * A student's completed attempts for one delivery, newest first (study logs).
     *
     * @param int $userid
     * @param string $deliveryid
     * @return stdClass[] {timestamp: int, scoreraw: ?float, scoremax: ?float, scorescaled: ?float, success: ?bool}
     */
    public static function get_attempt_history(int $userid, string $deliveryid): array {
        if (!self::has_xapi() || $deliveryid === '') {
            return [];
        }
        $records = \tool_eportal_xapi\api::get_statements_for_users(
            [$userid],
            ['verb' => self::VERB_COMPLETED, 'deliveryid' => $deliveryid]
        );
        $out = [];
        foreach ($records as $record) {
            if ((int)$record->userid !== $userid) {
                continue;
            }
            $out[] = (object)[
                'timestamp' => (int)$record->timestamp,
                'scoreraw' => $record->scoreraw,
                'scoremax' => $record->scoremax,
                'scorescaled' => $record->scorescaled,
                'success' => $record->success,
            ];
        }
        usort($out, fn($a, $b) => $b->timestamp <=> $a->timestamp);
        return $out;
    }

    /**
     * Per-item correct rates for one delivery, from `answered` study-log statements.
     *
     * Only each student's latest answer to an item counts. Items are labelled from the
     * question metadata (MEXCBT getMetaInfo, V6 p.70-77) when it has been fetched.
     *
     * @param string $deliveryid
     * @param int[] $userids the students in scope
     * @return stdClass{available: bool, students: int, items: stdClass[]} items are
     *     {objectid, label, codes: string[], answered: int, scored: int, correct: int, percent: ?float}
     */
    public static function get_item_analysis(string $deliveryid, array $userids): stdClass {
        $out = (object)['available' => false, 'students' => 0, 'items' => []];
        if (!self::has_xapi() || $deliveryid === '' || !$userids) {
            return $out;
        }
        $out->available = true;
        $userids = array_values(array_map('intval', $userids));
        $records = \tool_eportal_xapi\api::get_answered($deliveryid, $userids);

        // Latest answer per (item, user).
        $latest = [];
        foreach ($records as $record) {
            if ($record->userid === null || !in_array((int)$record->userid, $userids, true)) {
                continue;
            }
            $key = $record->objectid;
            $uid = (int)$record->userid;
            if (!isset($latest[$key][$uid]) || $latest[$key][$uid]->timestamp < $record->timestamp) {
                $latest[$key][$uid] = $record;
            }
        }

        $labels = self::get_item_labels(\tool_eportal_xapi\api::get_metainfo($deliveryid));
        $students = [];
        foreach ($latest as $objectid => $answers) {
            $item = (object)[
                'objectid' => (string)$objectid,
                'label' => '',
                'codes' => [],
                'answered' => count($answers),
                'scored' => 0,
                'correct' => 0,
                'percent' => null,
            ];
            foreach ($answers as $uid => $answer) {
                $students[$uid] = true;
                if ($answer->success !== null) {
                    $item->scored++;
                    if ($answer->success) {
                        $item->correct++;
                    }
                }
            }
            if ($item->scored > 0) {
                $item->percent = round(100 * $item->correct / $item->scored, 1);
            }
            [$item->label, $item->codes] = self::label_for_object((string)$objectid, $labels);
            $out->items[] = $item;
        }
        usort($out->items, fn($a, $b) => strcmp($a->objectid, $b->objectid));
        $out->students = count($students);
        return $out;
    }

    /**
     * Item labels and codes from a decoded getMetaInfo response (V6 p.70-77).
     *
     * @param array|null $metainfo
     * @return array [item_id => ['title' => string, 'codes' => string[]]]
     */
    public static function get_item_labels(?array $metainfo): array {
        $labels = [];
        if (!$metainfo || empty($metainfo['item_meta_list']) || !is_array($metainfo['item_meta_list'])) {
            return $labels;
        }
        foreach ($metainfo['item_meta_list'] as $index => $meta) {
            if (!is_array($meta) || empty($meta['item_id'])) {
                continue;
            }
            $codes = [];
            for ($i = 1; $i <= 9; $i++) {
                $value = trim((string)($meta['i_translation_cd_' . $i] ?? ''));
                if ($value !== '') {
                    $codes[] = $value;
                }
            }
            $title = trim((string)($meta['i_content_title'] ?? ''));
            $labels[(string)$meta['item_id']] = [
                'title' => $title !== '' ? $title : get_string('itemnumber', 'report_eportal', $index + 1),
                'codes' => $codes,
            ];
        }
        return $labels;
    }

    /**
     * Label and codes for a statement object id.
     *
     * Item statements use the item id; interaction statements append "?activity=<interaction id>"
     * (V6 資料8 type 2, p.152-154).
     *
     * @param string $objectid
     * @param array $labels from get_item_labels()
     * @return array [string label, string[] codes]
     */
    public static function label_for_object(string $objectid, array $labels): array {
        $itemid = $objectid;
        $interaction = null;
        $pos = strpos($objectid, '?');
        if ($pos !== false) {
            $itemid = substr($objectid, 0, $pos);
            parse_str(substr($objectid, $pos + 1), $query);
            $interaction = isset($query['activity']) ? (string)$query['activity'] : null;
        }
        if (isset($labels[$itemid])) {
            $label = $labels[$itemid]['title'];
            $codes = $labels[$itemid]['codes'];
        } else {
            $hash = strrpos($itemid, '#');
            $label = $hash !== false ? substr($itemid, $hash + 1) : $itemid;
            $codes = [];
        }
        if ($interaction !== null && $interaction !== '') {
            $label .= ' / ' . $interaction;
        }
        return [$label, $codes];
    }

    /**
     * Aggregated figures for one course, for the category view. No per-student data.
     *
     * The average leaves out scores whose grade item, or whose grade, is hidden in the gradebook,
     * unless the viewer may see hidden grades in this course. The taken rate is not a grade and
     * counts every MEXCBT activity.
     *
     * @param int $minstudents privacy threshold below which averages are withheld
     * @param bool $canviewhidden whether the viewer has moodle/grade:viewhidden in this course
     * @return stdClass{students: int, mexcbt: int, lti: int, takenpercent: ?float, averagepercent: ?float, withheld: bool}
     */
    public function get_course_summary(int $minstudents, bool $canviewhidden = false): stdClass {
        $students = $this->get_students();
        $userids = array_keys($students);
        $modinfo = get_fast_modinfo($this->course, -1);
        $summary = (object)[
            'students' => count($userids),
            'mexcbt' => count($modinfo->get_instances_of(self::TYPE_MEXCBT)),
            'lti' => count($modinfo->get_instances_of(self::TYPE_LTI)),
            'takenpercent' => null,
            'averagepercent' => null,
            'withheld' => false,
        ];
        if (!$userids || !self::has_mexcbt() || !$summary->mexcbt) {
            return $summary;
        }
        if (count($userids) < $minstudents) {
            $summary->withheld = true;
            return $summary;
        }
        $taken = 0;
        $expected = 0;
        $percentsum = 0.0;
        $percentcount = 0;
        $scoredusers = [];
        foreach ($this->get_mexcbt_activities() as $activity) {
            $expected += count($userids);
            $itemhidden = false;
            $hiddenusers = [];
            if (!$canviewhidden) {
                $grades = grade_get_grades($this->course->id, 'mod', self::TYPE_MEXCBT, (int)$activity->id, $userids);
                $item = $grades->items[0] ?? null;
                if ($item) {
                    $itemhidden = !empty($item->hidden);
                    foreach ($item->grades as $userid => $grade) {
                        if (!empty($grade->hidden)) {
                            $hiddenusers[(int)$userid] = true;
                        }
                    }
                }
            }
            foreach (\mod_mexcbt\api::get_results((int)$activity->id, $userids) as $userid => $result) {
                if (in_array((string)$result->activityprogress, self::TAKEN_STATUSES, true)) {
                    $taken++;
                }
                if ($itemhidden || isset($hiddenusers[(int)$userid])) {
                    continue;
                }
                if ($result->scoregiven !== null && !empty($result->scoremaximum)) {
                    $percentsum += 100 * (float)$result->scoregiven / (float)$result->scoremaximum;
                    $percentcount++;
                    $scoredusers[(int)$userid] = true;
                }
            }
        }
        if ($expected > 0) {
            $summary->takenpercent = round(100 * $taken / $expected, 1);
        }
        // An average over fewer students than the threshold could reveal one child's score.
        if ($percentcount > 0 && count($scoredusers) >= $minstudents) {
            $summary->averagepercent = round($percentsum / $percentcount, 1);
        }
        return $summary;
    }
}
