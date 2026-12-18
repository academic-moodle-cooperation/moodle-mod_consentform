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

/**
 * Tests for the Consentform response workflow.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use availability_date\condition as date_condition;
use completion_info;
use core_availability\info_module;
use core_availability\tree;
use grade_item;
use mod_consentform\completion\custom_completion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Tests how responses affect completion, grades and activity access.
 */
#[CoversClass(custom_completion::class)]
#[CoversFunction('consentform_save_agreement')]
#[CoversFunction('consentform_update_completionstate')]
#[CoversFunction('consentform_update_grades')]
#[CoversFunction('consentform_make_entry_availability')]
#[CoversFunction('consentform_find_entry_availability')]
#[CoversFunction('consentform_delete_entry_availability')]
final class consent_workflow_test extends advanced_testcase {
    /**
     * Supplies the completion modes and expected completion after refusal.
     *
     * @return array
     */
    public static function automatic_completion_provider(): array {
        return [
            'agreement required' => [[], COMPLETION_INCOMPLETE],
            'response required' => [['completionresponded' => 1], COMPLETION_COMPLETE],
        ];
    }

    /**
     * Responses update the stored state, completion and grade for the responding student.
     *
     * @param array $settings Consentform completion settings.
     * @param int $refusalcompletion Expected completion state after refusal.
     */
    #[DataProvider('automatic_completion_provider')]
    public function test_automatic_completion_and_grades(array $settings, int $refusalcompletion): void {
        global $DB;

        [$course, $student] = $this->create_course_with_student();
        $consentform = $this->create_consentform($course, $settings + ['usegrade' => 1]);
        $otherstudent = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $completion = new completion_info($course);
        $cm = get_fast_modinfo($course)->get_cm($consentform->cmid);
        $gradeitem = grade_item::fetch([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'consentform',
            'iteminstance' => $consentform->id,
            'itemnumber' => 0,
        ]);
        $this->assertInstanceOf(grade_item::class, $gradeitem);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm)->completionstate);

        $responses = [
            CONSENTFORM_STATUS_REFUSED => [$refusalcompletion, 0],
            CONSENTFORM_STATUS_AGREED => [COMPLETION_COMPLETE, 1],
            CONSENTFORM_STATUS_REVOKED => [COMPLETION_INCOMPLETE, 0],
        ];
        $params = ['consentformcmid' => $cm->id, 'userid' => $student->id];
        foreach ($responses as $response => [$expectedcompletion, $expectedgrade]) {
            $this->assertTrue(consentform_save_agreement($response, $student->id, $cm->id));

            $this->assertSame(1, $DB->count_records('consentform_state', ['consentformcmid' => $cm->id]));
            $this->assertEquals($response, $DB->get_field('consentform_state', 'state', $params, MUST_EXIST));
            $this->assertEquals($expectedcompletion, $completion->get_data($cm)->completionstate);
            $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm, false, $otherstudent->id)->completionstate);

            $grade = $gradeitem->get_grade($student->id, false);
            $this->assertNotNull($grade->rawgrade);
            $this->assertEquals($expectedgrade, $grade->rawgrade);
        }
    }

    /**
     * A student can complete the activity manually after refusal, and later responses preserve that completion.
     */
    public function test_responses_preserve_manual_completion(): void {
        [$course, $student] = $this->create_course_with_student();
        $consentform = $this->create_consentform($course, ['completion' => COMPLETION_TRACKING_MANUAL]);
        $this->setUser($student);

        $completion = new completion_info($course);
        $cm = get_fast_modinfo($course)->get_cm($consentform->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $student->id, $cm->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($cm)->completionstate);

        $completion->update_state($cm, COMPLETION_COMPLETE);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $cm->id);
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $cm->id);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($cm)->completionstate);
    }

    /**
     * Supplies activities with and without pre-existing availability rules.
     *
     * @return array
     */
    public static function availability_provider(): array {
        return [
            'no existing restriction' => [false],
            'existing date restriction' => [true],
        ];
    }

    /**
     * Consent controls access to the target activity, and removing the rule restores its original restrictions.
     *
     * @param bool $hasexistingrestriction Whether the target activity already has an availability rule.
     */
    #[DataProvider('availability_provider')]
    public function test_consent_controls_activity_availability(bool $hasexistingrestriction): void {
        global $CFG, $DB;

        [$course, $student] = $this->create_course_with_student();
        $CFG->enableavailability = true;
        $consentform = $this->create_consentform($course);
        $originalavailability = null;
        if ($hasexistingrestriction) {
            $date = date_condition::get_json(date_condition::DIRECTION_FROM, time() - DAYSECS);
            $originalavailability = tree::get_root_json([$date], tree::OP_AND, false);
        }
        $page = $this->getDataGenerator()->create_module('page', [
            'course' => $course->id,
            'availability' => $originalavailability === null ? null : json_encode($originalavailability),
        ]);

        $cmid = $consentform->cmid;
        $this->assertSame(0, consentform_find_entry_availability($page->cmid, $cmid));
        $this->assertTrue(consentform_make_entry_availability($course->id, $page->cmid, $cmid));
        $this->assertSame(1, consentform_find_entry_availability($page->cmid, $cmid));

        $this->setUser($student);
        $target = new info_module(get_fast_modinfo($course)->get_cm($page->cmid));
        $information = '';
        $this->assertFalse($target->is_available($information));
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $cmid);
        $this->assertTrue($target->is_available($information));
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $cmid);
        $this->assertFalse($target->is_available($information));

        $this->setAdminUser();
        $this->assertTrue(consentform_delete_entry_availability($course->id, $page->cmid, $cmid));
        $this->assertSame(0, consentform_find_entry_availability($page->cmid, $cmid));
        $remainingavailability = $DB->get_field('course_modules', 'availability', ['id' => $page->cmid], MUST_EXIST);
        if ($hasexistingrestriction) {
            $this->assertEquals($originalavailability, json_decode($remainingavailability, flags: JSON_THROW_ON_ERROR));
        } else {
            $this->assertNull($remainingavailability);
        }
    }

    /**
     * Creates a course with completion tracking and an enrolled student.
     *
     * @return array Course and student records.
     */
    private function create_course_with_student(): array {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => COMPLETION_ENABLED]);
        return [$course, $generator->create_and_enrol($course, 'student')];
    }

    /**
     * Creates a Consentform using the Moodle activity creation API.
     *
     * @param stdClass $course Course record.
     * @param array $settings Consentform settings to override.
     * @return stdClass Created instance with its course module ID.
     */
    private function create_consentform(stdClass $course, array $settings = []): stdClass {
        return $this->getDataGenerator()->create_module('consentform', $settings + [
            'course' => $course->id,
            'optionrefuse' => 1,
            'optionrevoke' => 1,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);
    }
}
