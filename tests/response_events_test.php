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
 * Tests for Consentform response events and response history.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use context_module;
use core\event\base;
use mod_consentform\event\agreement_agree;
use mod_consentform\event\agreement_refuse;
use mod_consentform\event\agreement_revoke;
use moodle_url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Verifies the metadata and history available for participant responses.
 */
#[CoversClass(agreement_agree::class)]
#[CoversClass(agreement_refuse::class)]
#[CoversClass(agreement_revoke::class)]
#[CoversFunction('consentform_get_agreementlogentry')]
final class response_events_test extends advanced_testcase {
    /**
     * Supplies each participant response event and its language string.
     *
     * @return array
     */
    public static function response_event_provider(): array {
        return [
            'agreement' => [agreement_agree::class, 'eventagreementagree'],
            'refusal' => [agreement_refuse::class, 'eventagreementrefuse'],
            'revocation' => [agreement_revoke::class, 'eventagreementrevoke'],
        ];
    }

    /**
     * A response event identifies the participant and links to the correct activity.
     *
     * @param class-string<base> $eventclass Class for the recorded response.
     * @param string $namekey Language string for the event name.
     */
    #[DataProvider('response_event_provider')]
    public function test_response_event_identifies_participant_and_activity(string $eventclass, string $namekey): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('consentform', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course);
        $context = context_module::instance($activity->cmid);
        $this->setUser($student);

        $sink = $this->redirectEvents();
        $eventclass::create(['objectid' => $activity->cmid, 'context' => $context])->trigger();
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $event = $events[0];
        $this->assertInstanceOf($eventclass, $event);
        $this->assertEquals($student->id, $event->userid);
        $this->assertEquals($course->id, $event->courseid);
        $this->assertEquals($context->id, $event->contextid);
        $this->assertEquals($activity->cmid, $event->contextinstanceid);
        $this->assertSame('u', $event->crud);
        $this->assertSame(base::LEVEL_PARTICIPATING, $event->edulevel);
        $this->assertSame(get_string($namekey, 'mod_consentform'), $event::get_name());
        $expectedurl = new moodle_url('/mod/consentform/view.php', ['id' => $activity->cmid]);
        $this->assertTrue($expectedurl->compare($event->get_url()));
    }

    /**
     * A revocation replaces the previous response time shown to the student.
     */
    public function test_response_history_shows_latest_timestamp(): void {
        global $DB, $PAGE;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('consentform', ['course' => $course->id, 'optionrevoke' => 1]);
        $student = $generator->create_and_enrol($course);
        $this->setUser($student);
        $PAGE->set_context(context_module::instance($activity->cmid));

        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $activity->cmid);
        $conditions = ['consentformcmid' => $activity->cmid, 'userid' => $student->id];
        $agreedat = time() - DAYSECS;
        $DB->set_field('consentform_state', 'timestamp', $agreedat, $conditions);
        $agreement = consentform_get_agreementlogentry($activity->cmid, $student->id, CONSENTFORM_STATUS_AGREED);
        $this->assertStringContainsString(get_string('agreementlogentry', 'consentform', userdate($agreedat)), $agreement);

        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $student->id, $activity->cmid);
        $revokedat = $DB->get_field('consentform_state', 'timestamp', $conditions, MUST_EXIST);
        $revocation = consentform_get_agreementlogentry($activity->cmid, $student->id, CONSENTFORM_STATUS_REVOKED);
        $this->assertStringContainsString(get_string('revokelogentry', 'consentform', userdate($revokedat)), $revocation);
        $this->assertStringNotContainsString(userdate($agreedat), $revocation);
    }

    /**
     * Other participants' responses and responses to other forms do not appear in the history.
     */
    public function test_response_history_is_scoped_to_student_and_activity(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $activity = $generator->create_module('consentform', ['course' => $course->id]);
        $otheractivity = $generator->create_module('consentform', ['course' => $course->id]);
        $student = $generator->create_and_enrol($course);
        $peer = $generator->create_and_enrol($course);

        $this->setUser($peer);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $peer->id, $activity->cmid);
        $this->setUser($student);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $student->id, $otheractivity->cmid);

        $this->assertSame('', consentform_get_agreementlogentry($activity->cmid, $student->id, CONSENTFORM_STATUS_AGREED));
    }
}
