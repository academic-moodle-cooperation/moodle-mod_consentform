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
 * Tests for Consentform's privacy provider.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform\privacy;

use context_course;
use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Tests discovery, export and deletion of Consentform response data.
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var int Fixed timestamp for stored test responses. */
    private const RESPONSE_TIME = 1700000000;

    /** @var stdClass Course containing the consent forms. */
    private stdClass $course;

    /** @var context_module First consent form context. */
    private context_module $first;

    /** @var context_module Second consent form context. */
    private context_module $second;

    /** @var stdClass User whose data is requested. */
    private stdClass $student;

    /** @var stdClass Another enrolled user. */
    private stdClass $otherstudent;

    /**
     * Creates two forms and two enrolled students.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $firstform = $generator->create_module('consentform', ['course' => $this->course->id]);
        $secondform = $generator->create_module('consentform', ['course' => $this->course->id]);
        $this->first = context_module::instance($firstform->cmid);
        $this->second = context_module::instance($secondform->cmid);
        $this->student = $generator->create_and_enrol($this->course);
        $this->otherstudent = $generator->create_and_enrol($this->course);
    }

    /**
     * Only forms with a stored response for the requested student are returned.
     */
    public function test_get_contexts_for_userid(): void {
        $this->record_response($this->first, $this->student, CONSENTFORM_STATUS_REVOKED);
        $this->record_response($this->second, $this->otherstudent, CONSENTFORM_STATUS_AGREED);

        $contextlist = provider::get_contexts_for_userid($this->student->id);
        $this->assertEquals([$this->first->id], $contextlist->get_contextids());
    }

    /**
     * Only users with a response in the requested activity context are returned.
     */
    public function test_get_users_in_context(): void {
        $this->record_response($this->first, $this->student, CONSENTFORM_STATUS_REFUSED);
        $this->record_response($this->second, $this->otherstudent, CONSENTFORM_STATUS_AGREED);

        $userlist = new userlist($this->first, 'mod_consentform');
        provider::get_users_in_context($userlist);
        $this->assertEquals([$this->student->id], $userlist->get_userids());

        $userlist = new userlist(context_course::instance($this->course->id), 'mod_consentform');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());
    }

    /**
     * Supplies the supported response statuses and their export labels.
     *
     * @return array
     */
    public static function export_status_provider(): array {
        return [
            'agreement' => [CONSENTFORM_STATUS_AGREED, 'agreed'],
            'refusal' => [CONSENTFORM_STATUS_REFUSED, 'refused'],
            'revocation' => [CONSENTFORM_STATUS_REVOKED, 'revoked'],
        ];
    }

    /**
     * The export contains the student's response label and timestamp.
     *
     * @param int $status Stored response status.
     * @param string $labelkey Language string key for the exported response.
     */
    #[DataProvider('export_status_provider')]
    public function test_export_user_response(int $status, string $labelkey): void {
        $responseid = $this->record_response($this->first, $this->student, $status);
        $otherresponseid = $this->record_response($this->first, $this->otherstudent, CONSENTFORM_STATUS_AGREED);
        $this->export_context_data_for_user($this->student->id, $this->first, 'mod_consentform');

        $writer = writer::with_context($this->first);
        $action = get_string('action', 'moodle');
        $data = $writer->get_data([$action . ' ID ' . $responseid]);
        $this->assertEquals((object) [
            get_string('timestamp', 'consentform') => userdate(self::RESPONSE_TIME),
            get_string('state', 'consentform') => get_string($labelkey, 'consentform'),
        ], $data);
        $this->assertEmpty($writer->get_data([$action . ' ID ' . $otherresponseid]));
    }

    /**
     * Deleting a student's data preserves responses from other students.
     */
    public function test_delete_data_for_user_preserves_other_users(): void {
        global $DB;

        $this->record_response($this->first, $this->student, CONSENTFORM_STATUS_AGREED);
        $this->record_response($this->second, $this->student, CONSENTFORM_STATUS_REVOKED);
        $otherresponseid = $this->record_response($this->first, $this->otherstudent, CONSENTFORM_STATUS_REFUSED);
        $approved = new approved_contextlist($this->student, 'mod_consentform', [$this->first->id, $this->second->id]);

        provider::delete_data_for_user($approved);

        $this->assertFalse($DB->record_exists('consentform_state', ['userid' => $this->student->id]));
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $otherresponseid]));
    }

    /**
     * The response table describes the responding user and their answer in the Privacy API.
     */
    public function test_get_metadata_describes_response_data(): void {
        $metadata = provider::get_metadata(new collection('mod_consentform'))->get_collection();
        $tables = array_filter($metadata, static fn($item) =>
            $item instanceof database_table && $item->get_name() === 'consentform_state');

        $this->assertCount(1, $tables);
        $table = reset($tables);
        $this->assertSame('privacy:metadata:consentform_state', $table->get_summary());
        $fields = $table->get_privacy_fields();
        $this->assertSame('privacy:metadata:userid', $fields['userid'] ?? null);
        $this->assertSame('privacy:metadata:state', $fields['state'] ?? null);
    }

    /**
     * Deleting an approved user list checks both the listed users and the activity context.
     */
    public function test_delete_data_for_users_respects_approved_userlist(): void {
        global $DB;

        $responseid = $this->record_response($this->first, $this->student, CONSENTFORM_STATUS_AGREED);
        $otherresponseid = $this->record_response($this->second, $this->student, CONSENTFORM_STATUS_REVOKED);

        $approved = new approved_userlist($this->first, 'mod_consentform', [$this->otherstudent->id]);
        provider::delete_data_for_users($approved);
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $responseid]));

        $approved = new approved_userlist($this->first, 'mod_consentform', [$this->student->id]);
        provider::delete_data_for_users($approved);
        $this->assertFalse($DB->record_exists('consentform_state', ['id' => $responseid]));
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $otherresponseid]));
    }

    /**
     * Deleting every response from a context applies only to the specified activity.
     */
    public function test_delete_all_users_requires_an_activity_context(): void {
        global $DB;

        $responseid = $this->record_response($this->first, $this->student, CONSENTFORM_STATUS_AGREED);
        $otherresponseid = $this->record_response($this->second, $this->otherstudent, CONSENTFORM_STATUS_REFUSED);

        provider::delete_data_for_all_users_in_context(context_course::instance($this->course->id));
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $responseid]));
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $otherresponseid]));

        provider::delete_data_for_all_users_in_context($this->first);
        $this->assertFalse($DB->record_exists('consentform_state', ['id' => $responseid]));
        $this->assertTrue($DB->record_exists('consentform_state', ['id' => $otherresponseid]));
    }

    /**
     * Stores a response with a known timestamp.
     *
     * @param context_module $context Consentform context.
     * @param stdClass $student Student record.
     * @param int $status Response status.
     * @return int ID of the stored response.
     */
    private function record_response(context_module $context, stdClass $student, int $status): int {
        global $DB;

        return $DB->insert_record('consentform_state', [
            'consentformcmid' => $context->instanceid,
            'userid' => $student->id,
            'state' => $status,
            'timestamp' => self::RESPONSE_TIME,
        ]);
    }
}
