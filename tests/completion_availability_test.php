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
 * Tests for Consentform completion metadata and combined access restrictions.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use availability_completion\condition as completion_condition;
use completion_info;
use core_availability\info_module;
use core_availability\tree;
use PHPUnit\Framework\Attributes\CoversFunction;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Tests the completion settings presented to Moodle and their effect on dependent activities.
 */
#[CoversFunction('consentform_get_coursemodule_info')]
#[CoversFunction('mod_consentform_get_completion_active_rule_descriptions')]
#[CoversFunction('consentform_save_agreement')]
#[CoversFunction('consentform_make_entry_availability')]
#[CoversFunction('consentform_delete_entry_availability')]
final class completion_availability_test extends advanced_testcase {
    /**
     * @var stdClass Course with completion tracking enabled.
     */
    private stdClass $course;

    /**
     * Prepares a course for testing activity completion and restrictions.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $CFG->enableavailability = true;
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => COMPLETION_ENABLED]);
    }

    /**
     * Selecting response completion exposes only that active rule in the course module.
     */
    public function test_response_completion_metadata(): void {
        $form = $this->create_consentform(['completionagree' => 1, 'completionresponded' => 1]);
        $cm = get_fast_modinfo($this->course)->get_cm($form->cmid);

        $this->assertSame(
            ['completionagree' => 0, 'completionresponded' => 1],
            $cm->customdata['customcompletionrules']
        );
        $this->assertSame(
            [get_string('completionresponded', 'mod_consentform')],
            mod_consentform_get_completion_active_rule_descriptions($cm)
        );
    }

    /**
     * Manual completion exposes no automatic rules, even with stored agreement settings.
     */
    public function test_manual_completion_metadata(): void {
        $form = $this->create_consentform([
            'completion' => COMPLETION_TRACKING_MANUAL,
            'completionagree' => 1,
        ]);
        $cm = get_fast_modinfo($this->course)->get_cm($form->cmid);

        $this->assertArrayNotHasKey('customcompletionrules', (array) $cm->customdata);
        $this->assertSame([], mod_consentform_get_completion_active_rule_descriptions($cm));
    }

    /**
     * A response in one form leaves the same student's completion in a second form untouched.
     */
    public function test_completion_is_scoped_to_the_answered_form(): void {
        $first = $this->create_consentform();
        $second = $this->create_consentform(['completionresponded' => 1]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course);
        $this->setUser($student);
        $completion = new completion_info($this->course);
        $modinfo = get_fast_modinfo($this->course);
        $firstcm = $modinfo->get_cm($first->cmid);
        $secondcm = $modinfo->get_cm($second->cmid);

        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $first->cmid);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($firstcm)->completionstate);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($secondcm)->completionstate);

        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $student->id, $second->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $first->cmid);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_data($firstcm)->completionstate);
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_data($secondcm)->completionstate);
    }

    /**
     * Linked forms are cumulative and removing the latest link preserves the first form's restriction.
     */
    public function test_two_consentform_restrictions_are_cumulative(): void {
        $first = $this->create_consentform();
        $second = $this->create_consentform();
        $generator = $this->getDataGenerator();
        $target = $generator->create_module('page', ['course' => $this->course->id]);
        $student = $generator->create_and_enrol($this->course);
        $courseid = $this->course->id;

        $this->assertTrue(consentform_make_entry_availability($courseid, $target->cmid, $first->cmid));
        $this->assertTrue(consentform_make_entry_availability($courseid, $target->cmid, $second->cmid));

        $this->setUser($student);
        $targetinfo = new info_module(get_fast_modinfo($this->course)->get_cm($target->cmid));
        $information = '';
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $first->cmid);
        $this->assertFalse($targetinfo->is_available($information));
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $second->cmid);
        $this->assertTrue($targetinfo->is_available($information));
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $first->cmid);
        $this->assertFalse($targetinfo->is_available($information));

        $this->setAdminUser();
        $this->assertTrue(consentform_delete_entry_availability($courseid, $target->cmid, $second->cmid));
        $this->setUser($student);
        $targetinfo = new info_module(get_fast_modinfo($this->course)->get_cm($target->cmid));
        $this->assertFalse($targetinfo->is_available($information));
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $second->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $first->cmid);
        $this->assertTrue($targetinfo->is_available($information));
    }

    /**
     * The response rule can unlock an activity after refusal once its existing alternatives are met.
     */
    public function test_refusal_unlocks_activity_only_when_existing_restriction_is_met(): void {
        $generator = $this->getDataGenerator();
        $firstoption = $generator->create_module('page', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $secondoption = $generator->create_module('page', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $alternatives = tree::get_root_json([
            completion_condition::get_json($firstoption->cmid, COMPLETION_COMPLETE),
            completion_condition::get_json($secondoption->cmid, COMPLETION_COMPLETE),
        ], tree::OP_OR);
        $target = $generator->create_module('page', [
            'course' => $this->course->id,
            'availability' => json_encode($alternatives, JSON_THROW_ON_ERROR),
        ]);
        $form = $this->create_consentform(['optionrefuse' => 1, 'completionresponded' => 1]);
        $student = $generator->create_and_enrol($this->course);
        $this->assertTrue(consentform_make_entry_availability($this->course->id, $target->cmid, $form->cmid));

        $this->setUser($student);
        $modinfo = get_fast_modinfo($this->course);
        $targetinfo = new info_module($modinfo->get_cm($target->cmid));
        $information = '';
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $student->id, $form->cmid);
        $this->assertFalse($targetinfo->is_available($information));

        $completion = new completion_info($this->course);
        $completion->update_state($modinfo->get_cm($secondoption->cmid), COMPLETION_COMPLETE);
        $this->assertTrue($targetinfo->is_available($information));
    }

    /**
     * Creates a Consentform with automatic completion by default.
     *
     * @param array $settings Overrides for the form.
     * @return stdClass Activity record with course module ID.
     */
    private function create_consentform(array $settings = []): stdClass {
        return $this->getDataGenerator()->create_module('consentform', $settings + [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'optionrevoke' => 1,
        ]);
    }
}
