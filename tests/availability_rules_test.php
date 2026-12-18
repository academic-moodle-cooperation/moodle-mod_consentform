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
 * Tests for Consentform availability rule detection and editing.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use availability_completion\condition as completion_condition;
use availability_date\condition as date_condition;
use context_course;
use core_availability\info_module;
use core_availability\tree;
use DOMDocument;
use DOMElement;
use html_table_row;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Tests the availability structures encountered when linking and unlinking a consent form.
 */
#[CoversFunction('consentform_find_entry_availability')]
#[CoversFunction('consentform_find_entry_availability_anywhere')]
#[CoversFunction('consentform_remove_availability_condition')]
#[CoversFunction('consentform_make_entry_availability')]
#[CoversFunction('consentform_delete_entry_availability')]
#[CoversFunction('consentform_generate_coursemodulestable_content')]
final class availability_rules_test extends advanced_testcase {
    /** @var stdClass Course containing the activities. */
    private stdClass $course;

    /**
     * Creates a course with both activity completion and availability enabled.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enableavailability = true;
        $CFG->enablecompletion = true;
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => COMPLETION_ENABLED]);
    }

    /**
     * An empty availability tree is replaced by a single completion condition.
     */
    public function test_link_replaces_empty_availability_tree(): void {
        $consent = $this->create_consent_condition();
        $target = $this->create_target(tree::get_root_json([]));
        $this->assertSame(0, consentform_find_entry_availability($target->cmid, $consent->cm));

        $this->assertTrue(consentform_make_entry_availability($this->course->id, $target->cmid, $consent->cm));

        $this->assertEquals(tree::get_root_json([$consent]), $this->get_availability($target->cmid));
        $this->assertSame(1, consentform_find_entry_availability($target->cmid, $consent->cm));
    }

    /**
     * Unlinking a different form leaves the activity's existing form restriction intact.
     */
    public function test_unlink_keeps_rule_for_different_form(): void {
        $consent = $this->create_consent_condition();
        $otherconsent = $this->create_consent_condition();
        $availability = tree::get_root_json([$otherconsent], tree::OP_AND, false);
        $target = $this->create_target($availability);

        $this->assertFalse(consentform_delete_entry_availability($this->course->id, $target->cmid, $consent->cm));
        $this->assertEquals($availability, $this->get_availability($target->cmid));
        $this->assertSame(1, consentform_find_entry_availability($target->cmid, $otherconsent->cm));
    }

    /**
     * A manually negated completion restriction is identified for display in the activity list.
     */
    public function test_find_identifies_negated_rule(): void {
        $consent = $this->create_consent_condition();
        $target = $this->create_target(tree::get_root_json([$consent], tree::OP_NOT_AND, false));

        $this->assertSame(-1, consentform_find_entry_availability($target->cmid, $consent->cm));
    }

    /**
     * A nested Consentform rule inside an OR group stays protected.
     */
    public function test_find_identifies_nested_rule_with_non_consent_prerequisite(): void {
        $consent = $this->create_consent_condition();
        $prerequisite = $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_MANUAL,
        ]);
        $nested = tree::get_nested_json([
            completion_condition::get_json($prerequisite->cmid, COMPLETION_COMPLETE),
            tree::get_nested_json([$consent]),
        ], tree::OP_OR);
        $target = $this->create_target(tree::get_root_json([$nested]));

        $this->assertSame(2, consentform_find_entry_availability($target->cmid, $consent->cm));
    }

    /**
     * Supplies root visibility options for availability groups promoted after unlinking.
     *
     * @return array
     */
    public static function promoted_group_provider(): array {
        return [
            'conjunction with nested defaults' => [tree::OP_AND, null, true],
            'disjunction with nested defaults' => [tree::OP_OR, null, true],
            'hidden disjunction remains hidden' => [tree::OP_OR, false, false],
        ];
    }

    /**
     * Unlinking a form promotes a surviving group and gives it valid root visibility options.
     *
     * @param string $operator Operator of the surviving group.
     * @param bool|null $originalshow Visibility option on an originally top-level group.
     * @param bool $expectedshow Expected visibility option after promotion.
     */
    #[DataProvider('promoted_group_provider')]
    public function test_unlink_promotes_surviving_group(string $operator, ?bool $originalshow, bool $expectedshow): void {
        $consent = $this->create_consent_condition();
        $dates = [
            date_condition::get_json(date_condition::DIRECTION_FROM, 1700000000),
            date_condition::get_json(date_condition::DIRECTION_UNTIL, 1900000000),
        ];
        $surviving = $originalshow === null
            ? tree::get_nested_json($dates, $operator)
            : tree::get_root_json($dates, $operator, $originalshow);
        $target = $this->create_target(tree::get_root_json([$consent, $surviving]));

        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $target->cmid, $consent->cm));

        $expected = tree::get_root_json($dates, $operator, $expectedshow);
        $this->assertEquals($expected, $this->get_availability($target->cmid));
        $cm = get_fast_modinfo($this->course)->get_cm($target->cmid);
        $this->assertInstanceOf(tree::class, (new info_module($cm))->get_availability_tree());
    }

    /**
     * A single remaining condition is retained as a valid availability tree.
     */
    public function test_unlink_keeps_single_flat_condition(): void {
        $consent = $this->create_consent_condition();
        $date = date_condition::get_json(date_condition::DIRECTION_FROM, 1700000000);
        $target = $this->create_target(tree::get_root_json([$consent, $date]));

        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $target->cmid, $consent->cm));

        $this->assertEquals(tree::get_root_json([$date]), $this->get_availability($target->cmid));
    }

    /**
     * Unlinking a form from several flat conditions preserves visibility choices for each surviving condition.
     */
    public function test_unlink_keeps_sibling_visibility_in_flat_tree(): void {
        $consent = $this->create_consent_condition();
        $from = date_condition::get_json(date_condition::DIRECTION_FROM, 1700000000);
        $until = date_condition::get_json(date_condition::DIRECTION_UNTIL, 1900000000);
        $target = $this->create_target(tree::get_root_json([$consent, $from, $until], tree::OP_AND, [true, false, true]));

        $this->assertTrue(consentform_delete_entry_availability($this->course->id, $target->cmid, $consent->cm));

        $this->assertEquals(
            tree::get_root_json([$from, $until], tree::OP_AND, [false, true]),
            $this->get_availability($target->cmid)
        );
    }

    /**
     * Supplies the checkbox states for editable and protected availability rules.
     *
     * @return array
     */
    public static function activity_checkbox_provider(): array {
        return [
            'unlinked activity' => ['unlinked', false, false, false],
            'linked activity' => ['linked', false, true, false],
            'alternative restriction' => ['alternative', false, true, true],
            'negated restriction' => ['negated', false, false, true],
            'locked form' => ['linked', true, true, true],
        ];
    }

    /**
     * The activity list displays each link state and protects rules that cannot be edited there.
     *
     * @param string $restriction How the page depends on the form.
     * @param bool $locked Whether the form's restrictions are locked.
     * @param bool $checked Expected checkbox state.
     * @param bool $disabled Expected edit protection.
     */
    #[DataProvider('activity_checkbox_provider')]
    public function test_activity_list_checkbox_respects_rule_and_lock(
        string $restriction,
        bool $locked,
        bool $checked,
        bool $disabled,
    ): void {
        global $PAGE;

        $consent = $this->create_consent_condition();
        $availability = match ($restriction) {
            'unlinked' => null,
            'linked' => tree::get_root_json([$consent]),
            'alternative' => tree::get_root_json(
                [$consent, date_condition::get_json(date_condition::DIRECTION_FROM, 1700000000)],
                tree::OP_OR,
            ),
            'negated' => tree::get_root_json([$consent], tree::OP_NOT_AND),
        };
        $target = $this->create_target($availability);
        $PAGE->set_context(context_course::instance($this->course->id));
        $PAGE->set_url('/mod/consentform/modulelist.php', ['id' => $consent->cm]);

        $rows = consentform_generate_coursemodulestable_content($this->course, $consent->cm, $locked);
        $activities = array_filter($rows, static fn(html_table_row $row) =>
            $row->attributes['class'] === 'consentform_activitytable_activityrow');
        $this->assertCount(1, $activities);
        $activity = reset($activities);
        $document = new DOMDocument();
        $document->loadHTML($activity->cells[0]->text);
        $checkbox = $document->getElementsByTagName('input')->item(0);
        $this->assertInstanceOf(DOMElement::class, $checkbox);
        $this->assertSame((string) $target->cmid, $checkbox->getAttribute('value'));
        $this->assertSame($checked, $checkbox->hasAttribute('checked'));
        $this->assertSame($disabled, $checkbox->hasAttribute('disabled'));
    }

    /**
     * Creates a form and returns a Moodle completion restriction referring to it.
     *
     * @return stdClass Completion condition.
     */
    private function create_consent_condition(): stdClass {
        $form = $this->getDataGenerator()->create_module('consentform', [
            'course' => $this->course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);
        return completion_condition::get_json($form->cmid, COMPLETION_COMPLETE);
    }

    /**
     * Creates a dependent course activity with the specified availability tree.
     *
     * @param stdClass|null $availability Initial availability tree.
     * @return stdClass Dependent activity.
     */
    private function create_target(?stdClass $availability): stdClass {
        return $this->getDataGenerator()->create_module('page', [
            'course' => $this->course->id,
            'availability' => $availability === null ? null : json_encode($availability, JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * Reads the persisted availability tree for a course module.
     *
     * @param int $cmid Course module ID.
     * @return stdClass|null Availability tree when a restriction exists.
     */
    private function get_availability(int $cmid): ?stdClass {
        global $DB;

        $json = $DB->get_field('course_modules', 'availability', ['id' => $cmid], MUST_EXIST);
        return json_decode($json ?? 'null', flags: JSON_THROW_ON_ERROR);
    }
}
