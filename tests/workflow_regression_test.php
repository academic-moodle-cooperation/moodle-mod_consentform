<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_consentform;

use advanced_testcase;
use availability_completion\condition as completion_condition;
use availability_date\condition as date_condition;
use completion_info;
use core_availability\tree;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use stdClass;

/**
 * Regression coverage for consent activity completion, restrictions, exports and grading.
 *
 * @package    mod_consentform
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(consentform_export::class)]
#[CoversFunction('consentform_update_instance')]
#[CoversFunction('consentform_find_entry_availability')]
#[CoversFunction('consentform_delete_entry_availability')]
#[CoversFunction('consentform_remove_availability_condition')]
#[CoversFunction('consentform_grade_item_update')]
#[CoversFunction('consentform_update_grades')]
#[CoversFunction('consentform_reset_userdata')]
final class workflow_regression_test extends advanced_testcase {
    /** @var stdClass Test course */
    private stdClass $course;

    protected function setUp(): void {
        parent::setUp();
        global $CFG;
        require_once($CFG->dirroot . '/mod/consentform/locallib.php');
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once($CFG->libdir . '/gradelib.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('enablecompletion', 1);
        set_config('enableavailability', 1);
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
    }

    /**
     * The unlocked rule edit recalculates both prior refusals and agreements.
     */
    public function test_rule_edit_recalculates_existing_responses(): void {
        global $DB;

        $refusing = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $agreeing = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $activity = $this->create_consent(['completionagree' => 0, 'completionresponded' => 1]);
        $cm = get_coursemodule_from_id('consentform', $activity->coursemodule, $this->course->id, false, MUST_EXIST);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $refusing->id, $cm->id);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $agreeing->id, $cm->id);
        $completion = new completion_info($this->course);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $refusing->id)->completionstate);

        $this->update_consent($cm, ['completionunlocked' => 1, 'completionagree' => 1, 'completionresponded' => 0]);

        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $refusing->id)->completionstate);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm, false, $agreeing->id)->completionstate);
        $this->assertEquals(CONSENTFORM_STATUS_REFUSED, $DB->get_field('consentform_state', 'state', [
            'consentformcmid' => $cm->id, 'userid' => $refusing->id,
        ]));
    }

    /**
     * Removing the older restriction preserves the newer restriction and the previous access settings.
     */
    public function test_remove_older_nested_dependency(): void {
        global $DB;

        $older = $this->create_consent();
        $newer = $this->create_consent();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        consentform_make_entry_availability($this->course->id, $page->cmid, $older->coursemodule);
        consentform_make_entry_availability($this->course->id, $page->cmid, $newer->coursemodule);

        $this->assertSame(1, consentform_find_entry_availability($page->cmid, $older->coursemodule));
        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $page->cmid, $older->coursemodule));
        $this->assertSame(0, consentform_find_entry_availability($page->cmid, $older->coursemodule));
        $this->assertSame(1, consentform_find_entry_availability($page->cmid, $newer->coursemodule));

        $date = date_condition::get_json(date_condition::DIRECTION_FROM, 1900000000);
        $previous = tree::get_root_json([$date], tree::OP_OR, false);
        $DB->set_field('course_modules', 'availability', json_encode($previous), ['id' => $page->cmid]);
        consentform_make_entry_availability($this->course->id, $page->cmid, $older->coursemodule);
        consentform_make_entry_availability($this->course->id, $page->cmid, $newer->coursemodule);

        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $page->cmid, $older->coursemodule));
        $remaining = json_decode($DB->get_field('course_modules', 'availability', ['id' => $page->cmid]));
        $this->assertEquals(completion_condition::get_json($newer->coursemodule, COMPLETION_COMPLETE), $remaining->c[0]);
        $this->assertEquals($previous, $remaining->c[1]->c[0]);

        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $page->cmid, $newer->coursemodule));
        $this->assertSame($previous->op, json_decode($DB->get_field('course_modules', 'availability', ['id' => $page->cmid]))->op);
        $this->assertEquals($previous, json_decode($DB->get_field('course_modules', 'availability', ['id' => $page->cmid])));
    }

    /**
     * Manually configured alternatives and negations remain protected.
     */
    public function test_dependency_management_preserves_alternatives_and_negation(): void {
        global $DB;

        $consent = $this->create_consent();
        $other = $this->create_consent();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $this->course->id]);
        $conditions = [
            completion_condition::get_json($consent->coursemodule, COMPLETION_COMPLETE),
            completion_condition::get_json($other->coursemodule, COMPLETION_COMPLETE),
        ];
        foreach ([tree::OP_OR => 2, tree::OP_NOT_AND => -1] as $operator => $expected) {
            $availability = json_encode(tree::get_root_json($conditions, $operator, false));
            $DB->set_field('course_modules', 'availability', $availability, ['id' => $page->cmid]);
            $this->assertSame($expected, consentform_find_entry_availability($page->cmid, $consent->coursemodule));
            $this->assertFalse(consentform_delete_entry_availability($this->course->id, $page->cmid, $consent->coursemodule));
            $this->assertSame($availability, $DB->get_field('course_modules', 'availability', ['id' => $page->cmid]));
        }
    }

    /**
     * The production CSV writer round-trips special characters in participant fields.
     */
    public function test_csv_preserves_field_boundaries(): void {
        $row = ['North;South', 'A "name"', 'student@example.invalid', '2026-12-02', "Line one\nLine two"];
        $export = new consentform_export();
        $export->init('csv', [$row], 'consentform');
        $csv = $export->get_csv_writer()->print_csv_data(true);
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);

        $this->assertCount(5, fgetcsv($stream, 0, ';', '"', ''));
        $this->assertSame($row, fgetcsv($stream, 0, ';', '"', ''));
        $this->assertFalse(fgetcsv($stream, 0, ';', '"', ''));
        fclose($stream);
    }

    /**
     * Saving a new name updates the same grade item and retains its grades.
     */
    public function test_activity_rename_updates_its_grade_item(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $activity = $this->create_consent(['name' => 'Original', 'usegrade' => 1]);
        $cm = get_coursemodule_from_id('consentform', $activity->coursemodule, $this->course->id, false, MUST_EXIST);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $cm->id);
        $item = $this->get_grade_item($activity->id);

        $this->update_consent($cm, ['name' => 'Renamed']);

        $updated = $this->get_grade_item($activity->id);
        $this->assertSame($item->id, $updated->id);
        $this->assertSame('Renamed', $updated->itemname);
        $this->assertEquals(GRADEVALUETOWRITE, $this->get_raw_grade($updated->id, $student->id));
    }

    /**
     * Rebuilding the gradebook restores response grades and skips ungraded forms.
     */
    public function test_gradebook_rebuild_and_single_user_update(): void {
        global $DB;

        $agreeing = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $refusing = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $graded = $this->create_consent(['usegrade' => 1]);
        $ungraded = $this->create_consent();
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $agreeing->id, $graded->coursemodule);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $refusing->id, $graded->coursemodule);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $agreeing->id, $ungraded->coursemodule);

        remove_course_grades($this->course->id, false);
        grade_grab_course_grades($this->course->id, 'consentform');

        $this->assertFalse($this->get_grade_item($ungraded->id));
        $item = $this->get_grade_item($graded->id);
        $this->assertEquals(GRADEVALUETOWRITE, $this->get_raw_grade($item->id, $agreeing->id));
        $this->assertNotFalse($this->get_raw_grade($item->id, $refusing->id));
        $this->assertEquals(0, $this->get_raw_grade($item->id, $refusing->id));

        $DB->delete_records('grade_grades', ['itemid' => $item->id]);
        $instance = $DB->get_record('consentform', ['id' => $graded->id], '*', MUST_EXIST);
        consentform_update_grades($instance, $agreeing->id);
        $this->assertEquals(GRADEVALUETOWRITE, $this->get_raw_grade($item->id, $agreeing->id));
        $this->assertFalse($this->get_raw_grade($item->id, $refusing->id));
    }

    /**
     * The consent-only reset clears consent data and grades while retaining the configured item.
     */
    public function test_consent_reset_keeps_grade_item_and_resets_activity_completion(): void {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $activity = $this->create_consent(['usegrade' => 1]);
        $consentcm = get_coursemodule_from_id('consentform', $activity->coursemodule, $this->course->id, false, MUST_EXIST);
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id, 'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $pagecm = get_coursemodule_from_id('page', $page->cmid, $this->course->id, false, MUST_EXIST);
        $completion = new completion_info($this->course);
        $completion->update_state($pagecm, COMPLETION_COMPLETE, $student->id);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $consentcm->id);
        $item = $this->get_grade_item($activity->id);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($consentcm, false, $student->id)->completionstate);

        consentform_reset_userdata((object) ['courseid' => $this->course->id, 'reset_consentform' => 1]);

        $this->assertFalse($DB->record_exists('consentform_state', ['consentformcmid' => $consentcm->id]));
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($consentcm, false, $student->id)->completionstate);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($pagecm, false, $student->id)->completionstate);
        $this->assertSame($item->id, $this->get_grade_item($activity->id)->id);
        $this->assertFalse($this->get_raw_grade($item->id, $student->id));
    }

    /**
     * Create a Consentform using the normal activity creation API.
     *
     * @param array $settings Instance and course module settings
     * @return stdClass Created module and instance IDs
     */
    private function create_consent(array $settings = []): stdClass {
        global $DB;
        return add_moduleinfo((object) ($settings + [
            'modulename' => 'consentform',
            'module' => $DB->get_field('modules', 'id', ['name' => 'consentform'], MUST_EXIST),
            'course' => $this->course->id,
            'section' => 0,
            'name' => 'Test consent',
            'cmidnumber' => '',
            'visible' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'confirmationtext' => '<p>Test response</p>',
            'completionagree' => 1,
            'completionresponded' => 0,
            'usegrade' => 0,
            'confirmincourseoverview' => 0,
        ]), $this->course);
    }

    /**
     * Save edited settings through Moodle's activity update API.
     *
     * @param stdClass $cm Course module
     * @param array $settings Settings to change
     */
    private function update_consent(stdClass $cm, array $settings): void {
        [, , , $data] = get_moduleinfo_data($cm, $this->course);
        $data->confirmationtext_editor = ['text' => $data->confirmationtext, 'itemid' => 0];
        update_moduleinfo($cm, (object) ($settings + (array) $data), $this->course);
    }

    /**
     * Look up the consent activity's single gradebook item.
     *
     * @param int $instanceid Consentform instance ID
     * @return stdClass|false Grade item, if one exists
     */
    private function get_grade_item(int $instanceid): stdClass|false {
        global $DB;
        return $DB->get_record('grade_items', [
            'courseid' => $this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'consentform',
            'iteminstance' => $instanceid,
            'itemnumber' => 0,
        ]);
    }

    /**
     * Read a raw activity grade.
     *
     * @param int $itemid Grade item ID
     * @param int $userid Graded participant
     * @return string|false|null Raw grade or false if there is no grade row
     */
    private function get_raw_grade(int $itemid, int $userid): string|false|null {
        global $DB;
        return $DB->get_field('grade_grades', 'rawgrade', ['itemid' => $itemid, 'userid' => $userid]);
    }
}
