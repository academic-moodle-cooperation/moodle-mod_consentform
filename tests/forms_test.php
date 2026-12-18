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
 * Tests for Consentform participant and activity settings forms.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use DOMDocument;
use DOMXPath;
use mod_consentform_mod_form;
use moodle_url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/consentform/mod_form.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/filelib.php');

/**
 * Tests participant actions and the activity settings submitted to Moodle.
 */
#[CoversClass(consentform_agreement_form::class)]
#[CoversClass(mod_consentform_mod_form::class)]
final class forms_test extends advanced_testcase {
    /** @var stdClass Course with completion tracking enabled. */
    private stdClass $course;

    /**
     * Creates a course with completion tracking enabled.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => COMPLETION_ENABLED]);
    }

    /**
     * The settings and response forms have English labels, help text and feedback.
     */
    public function test_english_form_and_response_strings_are_defined(): void {
        $keys = [
            'confirmationtext',
            'optionrefuse',
            'optionrefuse_help',
            'optionrefusedesc',
            'optionrevoke',
            'optionrevoke_help',
            'optionrevokedesc',
            'confirmincourseoverview',
            'confirmincourseoverview_help',
            'confirmincourseoverviewdesc',
            'nocoursemoduleslist',
            'nocoursemoduleslist_help',
            'nocoursemoduleslistdesc',
            'textagreementbutton',
            'textagreementbuttondesc',
            'textrefusalbutton',
            'textrefusalbuttondesc',
            'textrevocationbutton',
            'textrevocationbuttondesc',
            'msgagreed',
            'msgrefused',
            'msgrevoked',
        ];
        $manager = get_string_manager();
        foreach ($keys as $key) {
            $text = $manager->get_string($key, 'mod_consentform', null, 'en');
            $this->assertNotSame('', trim($text), $key);
            $this->assertNotSame("[[$key]]", $text, $key);
        }
    }

    /**
     * Provides response states, refusal and revocation settings, and the expected actions.
     *
     * @return array
     */
    public static function participant_actions_provider(): array {
        return [
            'unanswered with refusal enabled' => [null, true, true, false, ['agreement', 'refusal']],
            'unanswered with refusal disabled' => [null, false, true, false, ['agreement']],
            'already refused' => [CONSENTFORM_STATUS_REFUSED, true, true, false, ['agreement']],
            'agreement can be revoked' => [CONSENTFORM_STATUS_AGREED, true, true, false, ['revocation']],
            'agreement cannot be revoked' => [CONSENTFORM_STATUS_AGREED, true, false, false, []],
            'revoked with refusal enabled' => [CONSENTFORM_STATUS_REVOKED, true, true, false, ['agreement', 'refusal']],
            'revoked with refusal disabled' => [CONSENTFORM_STATUS_REVOKED, false, true, false, ['agreement']],
            'locked before answering' => [null, true, true, true, []],
            'locked after agreement' => [CONSENTFORM_STATUS_AGREED, true, true, true, []],
            'locked after refusal' => [CONSENTFORM_STATUS_REFUSED, true, true, true, []],
            'locked after revocation' => [CONSENTFORM_STATUS_REVOKED, true, true, true, []],
        ];
    }

    /**
     * The participant sees only the actions available for the current response and form settings.
     *
     * @param int|null $state Existing response, if any.
     * @param bool $optionrefuse Whether the participant can refuse an agreement.
     * @param bool $optionrevoke Whether the participant can revoke an agreement.
     * @param bool $locked Whether the form is read-only.
     * @param array $expectedactions Available response action names.
     */
    #[DataProvider('participant_actions_provider')]
    public function test_participant_actions(
        ?int $state,
        bool $optionrefuse,
        bool $optionrevoke,
        bool $locked,
        array $expectedactions,
    ): void {
        global $DB, $PAGE;

        $generator = $this->getDataGenerator();
        $activity = $generator->create_module('consentform', [
            'course' => $this->course->id,
            'confirmationtext' => '<p>Read these terms before answering.</p>',
            'optionrefuse' => (int) $optionrefuse,
            'optionrevoke' => (int) $optionrevoke,
        ]);
        $student = $generator->create_and_enrol($this->course);
        $this->setUser($student);
        if ($state !== null) {
            consentform_save_agreement($state, $student->id, $activity->cmid);
        }

        $cm = get_fast_modinfo($this->course)->get_cm($activity->cmid);
        $url = new moodle_url('/mod/consentform/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $this->course);
        $PAGE->set_url($url);
        $form = new consentform_agreement_form($url, [
            'id' => $activity->id,
            'cmid' => $cm->id,
            'userid' => $student->id,
            'consentform' => $activity,
            'confirmationtextclass' => CONSENTFORM_DEFAULTCSSCLASS,
            'locked' => $locked,
            'context' => $cm->context,
            'contextid' => $cm->context->id,
        ]);

        $html = $form->render();
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($document);
        $actions = [];
        foreach ($xpath->query('//form//*[self::input or self::button][@type="submit"]/@name') as $name) {
            $actions[] = $name->nodeValue;
        }

        $this->assertSame($expectedactions, $actions);
        $this->assertStringContainsString('Read these terms before answering.', $html);
        if ($state !== null) {
            $message = match ($state) {
                CONSENTFORM_STATUS_AGREED => 'agreementlogentry',
                CONSENTFORM_STATUS_REFUSED => 'refuselogentry',
                CONSENTFORM_STATUS_REVOKED => 'revokelogentry',
            };
            $timestamp = $DB->get_field('consentform_state', 'timestamp', [
                'consentformcmid' => $activity->cmid,
                'userid' => $student->id,
            ], MUST_EXIST);
            $this->assertStringContainsString(get_string($message, 'consentform', userdate($timestamp)), $html);
        }
    }

    /**
     * Labels at the storage limit are preserved even when each character needs multiple bytes.
     */
    public function test_button_labels_accept_255_multibyte_characters(): void {
        $labels = [
            'textagreementbutton' => str_repeat('ä', 255),
            'textrefusalbutton' => str_repeat('ö', 255),
            'textrevocationbutton' => str_repeat('ü', 255),
        ];
        $form = $this->create_settings_form($labels + ['completion' => COMPLETION_TRACKING_MANUAL]);
        $data = $form->get_data();

        $this->assertNotNull($data);
        foreach ($labels as $field => $label) {
            $this->assertSame($label, $data->{$field});
        }
    }

    /**
     * Supplies each independently editable button label.
     *
     * @return array
     */
    public static function button_label_provider(): array {
        return [
            'agreement' => ['textagreementbutton'],
            'refusal' => ['textrefusalbutton'],
            'revocation' => ['textrevocationbutton'],
        ];
    }

    /**
     * One character beyond the limit must fail validation before the activity is saved.
     *
     * @param string $field Name of the label being edited.
     */
    #[DataProvider('button_label_provider')]
    public function test_button_label_rejects_256_characters(string $field): void {
        $form = $this->create_settings_form([
            'completion' => COMPLETION_TRACKING_MANUAL,
            $field => str_repeat('ä', 256),
        ]);

        $this->assertTrue($form->is_submitted());
        $this->assertNull($form->get_data());
        $document = new DOMDocument();
        $this->assertTrue($document->loadHTML($form->render(), LIBXML_NOERROR | LIBXML_NOWARNING));
        $error = $document->getElementById('id_error_' . $field);
        $this->assertNotNull($error);
        $this->assertSame(get_string('maximumchars', '', 255), trim($error->textContent));
    }

    /**
     * The validator rejects disabled tracking when the value reaches the validation callback.
     */
    public function test_disabled_completion_validation(): void {
        $form = $this->create_settings_form(['completion' => COMPLETION_TRACKING_MANUAL]);
        $submission = (array) $form->get_submitted_data();
        $submission['completion'] = COMPLETION_TRACKING_NONE;

        $errors = $form->validation($submission, []);
        $this->assertSame(get_string('completionrequired', 'mod_consentform'), $errors['completion']);
    }

    /**
     * Automatic completion requires at least one condition before the settings can be saved.
     */
    public function test_automatic_completion_requires_a_condition(): void {
        $form = $this->create_settings_form([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionagree' => 0,
            'completionresponded' => 0,
        ]);

        $this->assertTrue($form->is_submitted());
        $this->assertNull($form->get_data());
        $errors = $form->validation((array) $form->get_submitted_data(), []);
        $this->assertSame(get_string('badautocompletion', 'completion'), $errors['completion']);
    }

    /**
     * Manual completion clears previously selected automatic rules when saving the form.
     */
    public function test_manual_completion_clears_automatic_rules(): void {
        $form = $this->create_settings_form(['completion' => COMPLETION_TRACKING_MANUAL]);
        $data = $form->get_data();

        $this->assertNotNull($data);
        $this->assertEquals(COMPLETION_TRACKING_MANUAL, $data->completion);
        $this->assertSame(0, $data->completionagree);
        $this->assertSame(0, $data->completionresponded);
        $this->assertEquals(0, $data->showdescription);
    }

    /**
     * Requiring a response takes priority over agreement and inline confirmation enables the description.
     */
    public function test_response_completion_and_inline_confirmation(): void {
        $form = $this->create_settings_form([
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'confirmincourseoverview' => 1,
        ]);
        $data = $form->get_data();

        $this->assertNotNull($data);
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $data->completion);
        $this->assertSame(0, $data->completionagree);
        $this->assertSame(1, $data->completionresponded);
        $this->assertSame(1, $data->showdescription);
    }

    /**
     * Prepares the real activity settings form with a simulated add request.
     *
     * @param array $settings Submitted settings that override the defaults.
     * @return mod_consentform_mod_form Settings form for the simulated request.
     */
    private function create_settings_form(array $settings): mod_consentform_mod_form {
        global $PAGE;

        $PAGE->set_course($this->course);
        $PAGE->set_url('/course/modedit.php', ['add' => 'consentform', 'course' => $this->course->id, 'section' => 0]);
        [, , $section, $cm, $current] = prepare_new_moduleinfo_data($this->course, 'consentform', 0);
        $current->add = 'consentform';
        $current->return = 0;
        mod_consentform_mod_form::mock_submit($settings + [
            'name' => 'Test consent form',
            'confirmationtext_editor' => ['text' => '<p>Read the terms.</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'textagreementbutton' => 'Accept',
            'textrefusalbutton' => 'Decline',
            'textrevocationbutton' => 'Withdraw',
            'availabilityconditionsjson' => '',
            'cmidnumber' => '',
            'completionunlocked' => 1,
            'completionagree' => 1,
            'completionresponded' => 1,
            'confirmincourseoverview' => 0,
            'showdescription' => 0,
        ] + (array) $current);

        $form = new mod_consentform_mod_form($current, $section->section, $cm, $this->course);
        $form->set_data($current);
        return $form;
    }
}
