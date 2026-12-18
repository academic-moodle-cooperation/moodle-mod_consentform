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
 * Tests for the Consentform activity lifecycle.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use core_courseformat\local\cmactions;
use grade_item;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Tests the plugin callbacks for settings changes and cleanup.
 */
#[CoversFunction('consentform_update_instance')]
#[CoversFunction('consentform_grade_item_update')]
#[CoversFunction('consentform_update_grades')]
#[CoversFunction('consentform_delete_instance')]
#[CoversFunction('consentform_reset_userdata')]
final class lifecycle_test extends advanced_testcase {
    /**
     * The response rule replaces the agreement rule when both are submitted.
     */
    public function test_update_normalises_completion_rules(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => COMPLETION_ENABLED]);
        $form = $generator->create_module('consentform', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $this->update_consentform($form, ['completionagree' => 1, 'completionresponded' => 1]);
        $updated = $DB->get_record('consentform', ['id' => $form->id], '*', MUST_EXIST);
        $this->assertEquals(0, $updated->completionagree);
        $this->assertEquals(1, $updated->completionresponded);

        $this->update_consentform($form, ['completionagree' => 1, 'completionresponded' => 0]);
        $updated = $DB->get_record('consentform', ['id' => $form->id], '*', MUST_EXIST);
        $this->assertEquals(1, $updated->completionagree);
        $this->assertEquals(0, $updated->completionresponded);
    }

    /**
     * Turning grading on records a grade for each existing response.
     */
    public function test_enabling_grades_backfills_existing_responses(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id]);
        $agreed = $generator->create_and_enrol($course);
        $refused = $generator->create_and_enrol($course);
        $revoked = $generator->create_and_enrol($course);
        $unanswered = $generator->create_and_enrol($course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $agreed->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $refused->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $revoked->id, $form->cmid);

        $this->update_consentform($form, ['usegrade' => 1]);
        $gradeitem = grade_item::fetch([
            'courseid' => $course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'consentform',
            'iteminstance' => $form->id,
            'itemnumber' => 0,
        ]);
        $this->assertInstanceOf(grade_item::class, $gradeitem);
        $this->assertEquals(1, $gradeitem->get_grade($agreed->id, false)->rawgrade);
        $refusedgrade = $gradeitem->get_grade($refused->id, false)->rawgrade;
        $revokedgrade = $gradeitem->get_grade($revoked->id, false)->rawgrade;
        $this->assertNotNull($refusedgrade);
        $this->assertEquals(0, $refusedgrade);
        $this->assertNotNull($revokedgrade);
        $this->assertEquals(0, $revokedgrade);
        $this->assertNull($gradeitem->get_grade($unanswered->id, false)->rawgrade);
    }

    /**
     * Turning grades off keeps responses, and enabling them again uses the current response.
     */
    public function test_disabling_and_reenabling_grades_uses_current_responses(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id, 'usegrade' => 1]);
        $first = $generator->create_and_enrol($course);
        $second = $generator->create_and_enrol($course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $first->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $second->id, $form->cmid);

        $this->update_consentform($form, ['usegrade' => 0]);
        $this->assertFalse(grade_item::fetch($this->grade_item_conditions($form)));
        $this->assertSame(2, $DB->count_records('consentform_state', ['consentformcmid' => $form->cmid]));
        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $first->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $second->id, $form->cmid);
        $this->assertFalse(grade_item::fetch($this->grade_item_conditions($form)));

        $this->update_consentform($form, ['usegrade' => 1]);
        $gradeitem = grade_item::fetch($this->grade_item_conditions($form));
        $this->assertInstanceOf(grade_item::class, $gradeitem);
        $revokedgrade = $gradeitem->get_grade($first->id, false)->rawgrade;
        $this->assertNotNull($revokedgrade);
        $this->assertEquals(0, $revokedgrade);
        $this->assertEquals(1, $gradeitem->get_grade($second->id, false)->rawgrade);
    }

    /**
     * Updating one learner clears their stale grade after their response has been removed.
     */
    public function test_single_user_grade_update_clears_grade_without_response(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id, 'usegrade' => 1]);
        $student = $generator->create_and_enrol($course);
        $otherstudent = $generator->create_and_enrol($course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $otherstudent->id, $form->cmid);
        $item = grade_item::fetch($this->grade_item_conditions($form));
        $this->assertInstanceOf(grade_item::class, $item);
        $this->assertEquals(1, $item->get_grade($student->id, false)->rawgrade);

        $DB->delete_records('consentform_state', ['consentformcmid' => $form->cmid, 'userid' => $student->id]);
        consentform_update_grades($form, $student->id);

        $this->assertNull($item->get_grade($student->id, false)->rawgrade);
        $this->assertEquals(1, $item->get_grade($otherstudent->id, false)->rawgrade);
    }

    /**
     * Moodle's activity delete action removes the grade item and retains unrelated grades.
     */
    public function test_moodle_activity_delete_cleans_up_grades(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_module('consentform', ['course' => $course->id, 'usegrade' => 1]);
        $second = $generator->create_module('consentform', ['course' => $course->id, 'usegrade' => 1]);
        $student = $generator->create_and_enrol($course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $first->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $second->cmid);

        (new cmactions($course))->delete($first->cmid);

        $this->assertFalse(grade_item::fetch($this->grade_item_conditions($first)));
        $remaining = grade_item::fetch($this->grade_item_conditions($second));
        $this->assertInstanceOf(grade_item::class, $remaining);
        $this->assertEquals(1, $remaining->get_grade($student->id, false)->rawgrade);
    }

    /**
     * A Moodle course reset clears the grade and keeps the configured item.
     */
    public function test_moodle_course_reset_keeps_grade_item_and_clears_grade(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id, 'usegrade' => 1]);
        $other = $generator->create_module('consentform', ['course' => $othercourse->id, 'usegrade' => 1]);
        $student = $generator->create_and_enrol($course);
        $generator->enrol_user($student->id, $othercourse->id, 'student');
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $form->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $other->cmid);
        $original = grade_item::fetch($this->grade_item_conditions($form));
        $this->assertInstanceOf(grade_item::class, $original);
        $this->assertEquals(1, $original->get_grade($student->id, false)->rawgrade);

        reset_course_userdata((object) ['id' => $course->id, 'reset_consentform' => 1]);

        $reset = grade_item::fetch($this->grade_item_conditions($form));
        $this->assertInstanceOf(grade_item::class, $reset);
        $this->assertSame($original->id, $reset->id);
        $this->assertNull($reset->get_grade($student->id, false)->rawgrade);
        $remaining = grade_item::fetch($this->grade_item_conditions($other));
        $this->assertInstanceOf(grade_item::class, $remaining);
        $this->assertEquals(1, $remaining->get_grade($student->id, false)->rawgrade);
    }

    /**
     * Deleting an activity removes its responses and preserves another form's responses.
     */
    public function test_delete_activity_removes_only_its_responses(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $first = $generator->create_module('consentform', ['course' => $course->id]);
        $second = $generator->create_module('consentform', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $first->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $student->id, $second->cmid);

        $this->assertTrue(consentform_delete_instance($first->id));

        $this->assertFalse($DB->record_exists('consentform', ['id' => $first->id]));
        $this->assertFalse($DB->record_exists('consentform_state', ['consentformcmid' => $first->cmid]));
        $this->assertTrue($DB->record_exists('consentform_state', [
            'consentformcmid' => $second->cmid,
            'userid' => $student->id,
            'state' => CONSENTFORM_STATUS_REFUSED,
        ]));
    }

    /**
     * Supplies both settings of the course reset option.
     *
     * @return array
     */
    public static function reset_option_provider(): array {
        return [
            'keep responses' => [false],
            'clear responses' => [true],
        ];
    }

    /**
     * Resetting responses is optional and scoped to the selected course.
     *
     * @param bool $resetresponses Whether to reset Consentform responses.
     */
    #[DataProvider('reset_option_provider')]
    public function test_reset_course_responses(bool $resetresponses): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $student = $generator->create_and_enrol($course);
        $generator->enrol_user($student->id, $othercourse->id, 'student');
        $first = $generator->create_module('consentform', ['course' => $course->id]);
        $second = $generator->create_module('consentform', ['course' => $course->id]);
        $other = $generator->create_module('consentform', ['course' => $othercourse->id]);
        foreach ([$first, $second, $other] as $form) {
            consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $form->cmid);
        }

        $result = consentform_reset_userdata((object) ['courseid' => $course->id, 'reset_consentform' => $resetresponses]);

        $this->assertCount((int) $resetresponses, $result);
        foreach ([$first, $second] as $form) {
            $this->assertSame(!$resetresponses, $DB->record_exists('consentform_state', ['consentformcmid' => $form->cmid]));
            $this->assertTrue($DB->record_exists('consentform', ['id' => $form->id]));
        }
        $this->assertTrue($DB->record_exists('consentform_state', ['consentformcmid' => $other->cmid]));
    }

    /**
     * Updates a form through its activity update callback.
     *
     * @param stdClass $form Form record.
     * @param array $settings Changed settings.
     */
    private function update_consentform(stdClass $form, array $settings): void {
        $update = (object) ($settings + (array) $form);
        $update->instance = $form->id;
        $update->coursemodule = $form->cmid;
        $update->confirmationtext_editor = ['text' => $form->confirmationtext, 'itemid' => 0];
        $this->assertTrue(consentform_update_instance($update));
    }

    /**
     * Identifies the grade item belonging to a Consentform instance.
     *
     * @param stdClass $form Form record.
     * @return array Grade item lookup conditions.
     */
    private function grade_item_conditions(stdClass $form): array {
        return [
            'courseid' => $form->course,
            'itemtype' => 'mod',
            'itemmodule' => 'consentform',
            'iteminstance' => $form->id,
            'itemnumber' => 0,
        ];
    }
}
