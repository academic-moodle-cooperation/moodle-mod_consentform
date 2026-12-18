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
 * Tests for the Consentform file callback.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use context_course;
use core\exception\moodle_exception;
use PHPUnit\Framework\Attributes\CoversFunction;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/lib.php');

/**
 * Checks the context, file area and capability checks for confirmation attachments.
 */
#[CoversFunction('consentform_pluginfile')]
final class pluginfile_test extends advanced_testcase {
    /** @var stdClass Course containing the form. */
    private stdClass $course;

    /** @var stdClass Consentform activity under test. */
    private stdClass $form;

    /**
     * Creates an activity for file callback tests.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->form = $generator->create_module('consentform', ['course' => $this->course->id]);
    }

    /**
     * Confirmation attachments are only served from a module context.
     */
    public function test_rejects_course_context(): void {
        $cm = get_fast_modinfo($this->course)->get_cm($this->form->cmid);
        $this->assertFalse(consentform_pluginfile(
            $this->course,
            $cm,
            context_course::instance($this->course->id),
            'consentform',
            [0, 'terms.txt'],
            false,
            ['dontdie' => true],
        ));
    }

    /**
     * Moodle core handles the intro file area, outside the confirmation attachment callback.
     */
    public function test_rejects_intro_file_area(): void {
        $student = $this->getDataGenerator()->create_and_enrol($this->course);
        $this->setUser($student);
        $cm = get_fast_modinfo($this->course)->get_cm($this->form->cmid);
        $this->assertFalse(consentform_pluginfile(
            $this->course,
            $cm,
            $cm->context,
            'intro',
            ['terms.txt'],
            false,
            ['dontdie' => true],
        ));
    }

    /**
     * Course enrolment alone does not allow access if the module view capability is prohibited.
     */
    public function test_rejects_enrolled_user_without_view_capability(): void {
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($this->course);
        $cm = get_fast_modinfo($this->course)->get_cm($this->form->cmid);
        $roleid = $generator->create_role();
        assign_capability('mod/consentform:view', CAP_PROHIBIT, $roleid, $cm->context->id);
        role_assign($roleid, $student->id, $cm->context->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $cm->context->id,
            'component' => 'mod_consentform',
            'filearea' => 'consentform',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'terms.txt',
        ], 'Test confirmation terms');

        $this->setUser($student);
        $cm = get_fast_modinfo($this->course)->get_cm($this->form->cmid);
        try {
            $this->assertFalse(consentform_pluginfile(
                $this->course,
                $cm,
                $cm->context,
                'consentform',
                [0, 'terms.txt'],
                false,
                ['dontdie' => true],
            ));
        } catch (moodle_exception $exception) {
            // In PHPUnit, Moodle's activity visibility check raises an exception instead of redirecting.
            $this->assertSame('redirecterrordetected', $exception->errorcode);
        }
    }
}
