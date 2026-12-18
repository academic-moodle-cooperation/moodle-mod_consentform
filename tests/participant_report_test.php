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
 * Tests for Consentform participant reports.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use context_course;
use context_module;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Covers the participant lists and statistics shown to teachers.
 */
#[CoversFunction('consentform_get_listusers')]
#[CoversFunction('consentform_statistics_listusers')]
final class participant_report_test extends advanced_testcase {
    /** @var stdClass Course under test. */
    private stdClass $course;

    /** @var stdClass Course module under test. */
    private stdClass $cm;

    /** @var array<int, int[]> Participant IDs by response status. */
    private array $participants;

    /**
     * Creates responses in an activity with active and suspended enrolments.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $this->course->id]);
        $this->cm = get_coursemodule_from_id('consentform', $form->cmid, strictness: MUST_EXIST);

        $this->participants = [
            CONSENTFORM_STATUS_AGREED => [
                $this->create_participant('Baker', CONSENTFORM_STATUS_AGREED, 1700000200),
                $this->create_participant('Adams', CONSENTFORM_STATUS_AGREED, 1700000100),
            ],
            CONSENTFORM_STATUS_REFUSED => [$this->create_participant('Clark', CONSENTFORM_STATUS_REFUSED, 1700000300)],
            CONSENTFORM_STATUS_REVOKED => [$this->create_participant('Day', CONSENTFORM_STATUS_REVOKED, 1700000400)],
            CONSENTFORM_STATUS_NOACTION => [],
        ];
        $waiting = $generator->create_and_enrol($this->course, 'student', ['lastname' => 'Ellis']);
        $this->participants[CONSENTFORM_STATUS_NOACTION][] = (int) $waiting->id;
        $otherform = $generator->create_module('consentform', ['course' => $this->course->id]);
        consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $waiting->id, $otherform->cmid);

        $teacher = $generator->create_and_enrol($this->course, 'editingteacher');
        $suspended = $generator->create_and_enrol($this->course, status: ENROL_USER_SUSPENDED);
        $outsider = $generator->create_user();
        foreach ([$teacher, $suspended, $outsider] as $excluded) {
            consentform_save_agreement(CONSENTFORM_STATUS_AGREED, $excluded->id, $this->cm->id);
        }
    }

    /**
     * Each report tab lists the active students with the matching response.
     */
    public function test_response_tabs(): void {
        $context = context_module::instance($this->cm->id);
        foreach ($this->participants as $status => $userids) {
            $rows = consentform_get_listusers('lastname', 'ASC', $status, $context, $this->cm);
            $this->assertEqualsCanonicalizing($userids, array_keys($rows));
            foreach ($rows as $row) {
                $this->assertEquals($status, $row->state);
            }
        }

        $allrows = consentform_get_listusers('lastname', 'ASC', CONSENTFORM_ALL, $context, $this->cm);
        $this->assertSame(['Adams', 'Baker', 'Clark', 'Day', 'Ellis'], array_column($allrows, 'lastname'));
        $waiting = $allrows[$this->participants[CONSENTFORM_STATUS_NOACTION][0]];
        $this->assertEquals(CONSENTFORM_STATUS_NOACTION, $waiting->state);
        $this->assertSame(CONSENTFORM_NOTIMESTAMP, $waiting->timestamp);
    }

    /**
     * Revocation moves a participant from the agreement report into the revocation report.
     */
    public function test_revocation_updates_report_membership(): void {
        $coursecontext = context_course::instance($this->course->id);
        $userid = $this->participants[CONSENTFORM_STATUS_AGREED][0];
        $agreements = consentform_get_listusers('lastname', 'ASC', CONSENTFORM_STATUS_AGREED, $coursecontext, $this->cm);
        $this->assertArrayHasKey($userid, $agreements);

        consentform_save_agreement(CONSENTFORM_STATUS_REVOKED, $userid, $this->cm->id);

        $agreements = consentform_get_listusers('lastname', 'ASC', CONSENTFORM_STATUS_AGREED, $coursecontext, $this->cm);
        $revocations = consentform_get_listusers('lastname', 'ASC', CONSENTFORM_STATUS_REVOKED, $coursecontext, $this->cm);
        $all = consentform_get_listusers('lastname', 'ASC', CONSENTFORM_ALL, $coursecontext, $this->cm);
        $this->assertArrayNotHasKey($userid, $agreements);
        $this->assertArrayHasKey($userid, $revocations);
        $this->assertSame(5, count($all));
        $this->assertArrayHasKey($userid, $all);
        $this->assertEquals(CONSENTFORM_STATUS_REVOKED, $all[$userid]->state);
        $this->assertSame([1, 1, 2, 1, 5], consentform_statistics_listusers($coursecontext, $this->cm->id));
    }

    /**
     * Returns the expected order of response timestamps for each direction.
     *
     * @return array
     */
    public static function timestamp_order_provider(): array {
        return [
            'oldest first' => ['ASC', ['Adams', 'Baker']],
            'newest first' => ['DESC', ['Baker', 'Adams']],
        ];
    }

    /**
     * The agreement tab supports both timestamp sort directions.
     *
     * @param string $direction Sort direction.
     * @param array $expectedlastnames Expected last names in display order.
     */
    #[DataProvider('timestamp_order_provider')]
    public function test_agreements_sort_by_timestamp(string $direction, array $expectedlastnames): void {
        $context = context_module::instance($this->cm->id);
        $rows = consentform_get_listusers('timestamp', $direction, CONSENTFORM_STATUS_AGREED, $context, $this->cm);
        $this->assertSame($expectedlastnames, array_column($rows, 'lastname'));
    }

    /**
     * Statistics count each response, including unanswered forms, among active students.
     */
    public function test_statistics_count_active_students(): void {
        $context = context_course::instance($this->course->id);
        $this->assertSame([2, 1, 1, 1, 5], consentform_statistics_listusers($context, $this->cm->id));
    }

    /**
     * Creates a student response with a fixed timestamp for report ordering.
     *
     * @param string $lastname Student's last name.
     * @param int $status Response status.
     * @param int $timestamp Recorded response time.
     * @return int Student ID.
     */
    private function create_participant(string $lastname, int $status, int $timestamp): int {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', ['lastname' => $lastname]);
        $DB->insert_record('consentform_state', [
            'consentformcmid' => $this->cm->id,
            'userid' => $student->id,
            'state' => $status,
            'timestamp' => $timestamp,
        ]);
        return (int) $student->id;
    }
}
