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
 * Tests for the Consentform participant report output.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use context_course;
use DOMDocument;
use DOMElement;
use DOMXPath;
use moodle_url;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Covers participant report rendering and status ordering.
 */
#[CoversFunction('consentform_display_participants')]
#[CoversFunction('consentform_participantstable_headercolumn')]
#[CoversFunction('consentform_get_listusers')]
final class report_output_test extends advanced_testcase {
    /** @var int Fixed response time for all participants with a response. */
    private const RESPONSE_TIMESTAMP = 1735689600;

    /** @var stdClass Course containing the form. */
    private stdClass $course;

    /** @var stdClass Course module for the form under test. */
    private stdClass $cm;

    /**
     * Prepares the report as a teacher in the course.
     */
    protected function setUp(): void {
        global $PAGE;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $this->course->id]);
        $this->cm = get_coursemodule_from_id('consentform', $form->cmid, strictness: MUST_EXIST);

        $this->setUser($generator->create_and_enrol($this->course, 'editingteacher'));
        $PAGE->set_cm($this->cm, $this->course);
    }

    /**
     * An empty response tab shows the empty-state message even if the course has students.
     */
    public function test_empty_agreement_tab_shows_message(): void {
        $this->add_participant('Nora', null);
        $report = $this->render_report('lastname', 'ASC', CONSENTFORM_STATUS_AGREED);

        $this->assertSame(get_string('listempty', 'consentform'), $report->evaluate('string(//p)'));
        $this->assertSame(0.0, $report->evaluate('count(//table)'));
    }

    /**
     * Provides the responses and the string displayed for each.
     *
     * @return array
     */
    public static function response_provider(): array {
        return [
            'agreed' => [CONSENTFORM_STATUS_AGREED, 'agreed'],
            'refused' => [CONSENTFORM_STATUS_REFUSED, 'refused'],
            'revoked' => [CONSENTFORM_STATUS_REVOKED, 'revoked'],
            'awaiting response' => [null, 'noaction'],
        ];
    }

    /**
     * The report displays participant information, the response label and the appropriate date.
     *
     * @param int|null $status Recorded response or null when the participant has yet to respond.
     * @param string $labelkey Language string for the response label.
     */
    #[DataProvider('response_provider')]
    public function test_renders_participant_response(?int $status, string $labelkey): void {
        $student = $this->add_participant('Élodie', $status);
        $report = $this->render_report('lastname', 'ASC', CONSENTFORM_ALL);

        $this->assertSame(1.0, $report->evaluate('count(//tbody/tr)'));
        $this->assertSame('1', $report->evaluate('string(//tbody/tr/td[1])'));
        $this->assertSame($student->lastname, $report->evaluate('string(//tbody/tr/td[2])'));
        $this->assertSame($student->firstname, $report->evaluate('string(//tbody/tr/td[3])'));
        $this->assertSame($student->email, $report->evaluate('string(//tbody/tr/td[4])'));
        $date = $status === null ? CONSENTFORM_NOTIMESTAMP : userdate(self::RESPONSE_TIMESTAMP);
        $this->assertSame($date, $report->evaluate('string(//tbody/tr/td[5])'));
        $this->assertSame(get_string($labelkey, 'consentform'), $report->evaluate('string(//tbody/tr/td[6]/span)'));
    }

    /**
     * Provides each sort direction with the expected state sequence.
     *
     * @return array
     */
    public static function state_order_provider(): array {
        return [
            'ascending' => ['ASC', ['refused', 'revoked', 'agreed', 'noaction']],
            'descending' => ['DESC', ['noaction', 'agreed', 'revoked', 'refused']],
        ];
    }

    /**
     * The all-participants report keeps its selected status ordering when rendered.
     *
     * @param string $direction Sort direction.
     * @param array $labelkeys Response labels in the expected order.
     */
    #[DataProvider('state_order_provider')]
    public function test_renders_states_in_selected_order(string $direction, array $labelkeys): void {
        $this->add_participant('Doris', CONSENTFORM_STATUS_AGREED);
        $this->add_participant('Omar', null);
        $this->add_participant('Mina', CONSENTFORM_STATUS_REVOKED);
        $this->add_participant('Sam', CONSENTFORM_STATUS_REFUSED);
        $report = $this->render_report('state', $direction, CONSENTFORM_ALL);

        $actual = [];
        foreach ($report->query('//tbody/tr/td[6]/span') as $label) {
            $actual[] = $label->textContent;
        }
        $expected = array_map(static fn(string $key): string => get_string($key, 'consentform'), $labelkeys);
        $this->assertSame($expected, $actual);
    }

    /**
     * The active sort link reverses direction and all sort links keep the current report scope.
     */
    public function test_sort_links_keep_activity_and_tab(): void {
        $this->add_participant('Mina', CONSENTFORM_STATUS_REVOKED);
        $report = $this->render_report('email', 'ASC', CONSENTFORM_STATUS_REVOKED);

        $directions = [];
        foreach ($report->query('//thead//a') as $link) {
            $this->assertInstanceOf(DOMElement::class, $link);
            $url = new moodle_url($link->getAttribute('href'));
            $this->assertStringEndsWith('/mod/consentform/listusers.php', $url->get_path());
            $this->assertSame((string) $this->cm->id, $url->get_param('id'));
            $this->assertSame((string) CONSENTFORM_STATUS_REVOKED, $url->get_param('tab'));
            $this->assertSame(sesskey(), $url->get_param('sesskey'));
            $directions[$url->get_param('sortkey')] = $url->get_param('sortorder');
        }
        $this->assertSame([
            'lastname' => 'ASC',
            'firstname' => 'ASC',
            'email' => 'DESC',
            'timestamp' => 'ASC',
            'state' => 'ASC',
        ], $directions);
    }

    /**
     * Enrols a participant and optionally records a response with a fixed timestamp.
     *
     * @param string $firstname Participant's first name.
     * @param int|null $status Recorded response, if any.
     * @return stdClass Participant record.
     */
    private function add_participant(string $firstname, ?int $status): stdClass {
        global $DB;

        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student', [
            'firstname' => $firstname,
            'lastname' => 'García',
        ]);
        if ($status !== null) {
            $DB->insert_record('consentform_state', [
                'consentformcmid' => $this->cm->id,
                'userid' => $student->id,
                'state' => $status,
                'timestamp' => self::RESPONSE_TIMESTAMP,
            ]);
        }
        return $student;
    }

    /**
     * Renders the same report rows and table used by the participant page.
     *
     * @param string $sortkey Column to sort by.
     * @param string $direction Sort direction.
     * @param int $tab Response filter or all participants.
     * @return DOMXPath Parsed report output.
     */
    private function render_report(string $sortkey, string $direction, int $tab): DOMXPath {
        $context = context_course::instance($this->course->id);
        $rows = consentform_get_listusers($sortkey, $direction, $tab, $context, $this->cm);
        $html = consentform_display_participants($rows, $this->cm->id, $sortkey, $direction, $tab);
        $document = new DOMDocument();
        $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>');
        return new DOMXPath($document);
    }
}
