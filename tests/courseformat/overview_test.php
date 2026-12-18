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
 * Tests for the Consentform course overview.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform\courseformat;

use advanced_testcase;
use core\output\action_link;
use core_courseformat\local\overview\overviewfactory;
use moodle_url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Verifies participant decisions and teacher totals from the activities overview.
 */
#[CoversClass(overview::class)]
final class overview_test extends advanced_testcase {
    /** @var stdClass Course displayed in the overview. */
    private stdClass $course;

    /** @var stdClass Consentform activity displayed in the overview. */
    private stdClass $form;

    /**
     * Creates a course with a Consentform whose refusal and revocation buttons are disabled.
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
     * Supplies the recorded states and their overview labels.
     *
     * @return array
     */
    public static function decisions_provider(): array {
        return [
            'agreed' => [CONSENTFORM_STATUS_AGREED, 'agreed'],
            'refused' => [CONSENTFORM_STATUS_REFUSED, 'refused'],
            'revoked' => [CONSENTFORM_STATUS_REVOKED, 'revoked'],
            'no response' => [CONSENTFORM_STATUS_NOACTION, 'noaction'],
        ];
    }

    /**
     * A student sees their own decision and has no access to the management action.
     *
     * @param int $state Expected decision.
     * @param string $labelkey String identifier for the decision label.
     */
    #[DataProvider('decisions_provider')]
    public function test_student_overview_shows_own_decision(int $state, string $labelkey): void {
        $generator = $this->getDataGenerator();
        $student = $generator->create_and_enrol($this->course);
        $peer = $generator->create_and_enrol($this->course);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $peer->id, $this->form->cmid);
        if ($state !== CONSENTFORM_STATUS_NOACTION) {
            consentform_save_agreement($state, $student->id, $this->form->cmid);
        }

        $this->setUser($student);
        $overview = overviewfactory::create(get_fast_modinfo($this->course)->get_cm($this->form->cmid));
        $items = $overview->get_extra_overview_items();

        $this->assertSame(['mydecision'], array_keys($items));
        $this->assertSame($state, $items['mydecision']->get_value());
        $this->assertSame(get_string($labelkey, 'mod_consentform'), $items['mydecision']->get_content());
        $this->assertNull($overview->get_actions_overview());
    }

    /**
     * The teacher sees active participants' totals and a link to the current form's participant report.
     */
    public function test_teacher_overview_counts_active_participants(): void {
        $generator = $this->getDataGenerator();
        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        foreach ([CONSENTFORM_STATUS_AGREED, CONSENTFORM_STATUS_REFUSED, CONSENTFORM_STATUS_REVOKED] as $state) {
            $student = $generator->create_and_enrol($this->course);
            consentform_save_agreement($state, $student->id, $this->form->cmid);
        }

        $waiting = $generator->create_and_enrol($this->course);
        $otherform = $generator->create_module('consentform', ['course' => $this->course->id]);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $waiting->id, $otherform->cmid);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $teacher->id, $this->form->cmid);
        $suspended = $generator->create_and_enrol($this->course, status: ENROL_USER_SUSPENDED);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $suspended->id, $this->form->cmid);

        $this->setUser($teacher);
        $overview = overviewfactory::create(get_fast_modinfo($this->course)->get_cm($this->form->cmid));
        $items = $overview->get_extra_overview_items();

        $this->assertSame(['agreed', 'refused', 'revoked', 'noaction'], array_keys($items));
        foreach ($items as $category => $item) {
            $this->assertEquals(1, $item->get_value(), $category);
            $this->assertSame(get_string('count_of_total', 'moodle', ['count' => 1, 'total' => 4]), $item->get_content());
        }
        $action = $overview->get_actions_overview();
        $this->assertNotNull($action);
        $this->assertSame(get_string('manage', 'mod_consentform'), $action->get_value());
        $link = $action->get_content();
        $this->assertInstanceOf(action_link::class, $link);
        $expectedurl = new moodle_url('/mod/consentform/listusers.php', ['id' => $this->form->cmid]);
        $this->assertTrue($expectedurl->compare($link->url));
    }

    /**
     * An empty teacher overview distinguishes zero totals from disabled response options.
     */
    public function test_teacher_overview_without_participants(): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $overview = overviewfactory::create(get_fast_modinfo($this->course)->get_cm($this->form->cmid));
        $items = $overview->get_extra_overview_items();

        $zerototal = get_string('count_of_total', 'moodle', ['count' => 0, 'total' => 0]);
        $this->assertSame($zerototal, $items['agreed']->get_content());
        $this->assertSame($zerototal, $items['noaction']->get_content());
        $this->assertSame('-', $items['refused']->get_content());
        $this->assertSame('-', $items['revoked']->get_content());
    }
}
