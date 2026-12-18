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
 * Tests Consentform settings, response data and files in backup and editing workflows.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use backup;
use backup_consentform_activity_structure_step;
use backup_controller;
use backup_setting;
use context_module;
use context_user;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;
use restore_consentform_activity_structure_step;
use restore_controller;
use restore_dbops;
use SimpleXMLElement;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Tests configuration persistence, user data exclusion and editor file updates.
 */
#[CoversClass(backup_consentform_activity_structure_step::class)]
#[CoversClass(restore_consentform_activity_structure_step::class)]
#[CoversFunction('consentform_update_instance')]
final class backup_data_test extends advanced_testcase {
    /**
     * Enables completion tracking and starts each test as an administrator.
     */
    protected function setUp(): void {
        global $CFG;

        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
    }

    /**
     * A restored activity retains its confirmation text, actions and completion rule.
     */
    public function test_restore_preserves_confirmation_settings(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => COMPLETION_ENABLED]);
        $settings = [
            'confirmationtext' => '<p>Read the <strong>terms &amp; conditions</strong>.</p>',
            'optionrefuse' => 1,
            'optionrevoke' => 1,
            'textagreementbutton' => 'Accept the terms',
            'textrefusalbutton' => 'Decline the terms',
            'textrevocationbutton' => 'Withdraw my consent',
            'completionresponded' => 1,
            'completionagree' => 0,
            'nocoursemoduleslist' => 1,
            'cssclassesstring' => 'notice compact',
        ];
        $generator->create_module('consentform', $settings + [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);

        $restored = $this->restore_course($course, $this->backup_course($course->id));

        foreach ($settings as $field => $expected) {
            $this->assertEquals($expected, $restored->{$field}, $field);
        }
    }

    /**
     * A backup without user data omits responses and leaves the source responses intact.
     */
    public function test_backup_excludes_responses_without_user_data(): void {
        global $DB;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id, 'optionrefuse' => 1]);
        $student = $generator->create_and_enrol($course, 'student');
        $this->setUser($student);
        consentform_save_agreement(CONSENTFORM_STATUS_REFUSED, $student->id, $form->cmid);
        $this->setAdminUser();

        $backupid = $this->backup_course($course->id);
        $activity = simplexml_load_file($this->activity_xml_path($backupid, $form->cmid));
        $this->assertInstanceOf(SimpleXMLElement::class, $activity);
        $this->assertTrue(isset($activity->consentform));
        $this->assertFalse(isset($activity->consentform->consentformstates));

        $restored = $this->restore_course($course, $backupid);
        $cm = get_coursemodule_from_instance('consentform', $restored->id, $restored->course, false, MUST_EXIST);

        $this->assertFalse($DB->record_exists('consentform_state', ['consentformcmid' => $cm->id]));
        $this->assertTrue($DB->record_exists('consentform_state', [
            'consentformcmid' => $form->cmid,
            'userid' => $student->id,
            'state' => CONSENTFORM_STATUS_REFUSED,
        ]));
    }

    /**
     * Supplies legacy completion settings and the corresponding modern rules.
     *
     * @return array
     */
    public static function legacy_completion_provider(): array {
        return [
            'no legacy submission rule' => [false, 1, 0],
            'legacy submission rule enabled' => [true, 0, 1],
        ];
    }

    /**
     * Restore derives the modern completion conditions when the backup predates them.
     *
     * @param bool $legacysubmit Whether the backup includes the legacy submission rule.
     * @param int $expectedagree Expected agreement rule.
     * @param int $expectedresponded Expected response rule.
     */
    #[DataProvider('legacy_completion_provider')]
    public function test_restore_legacy_completion_rules(bool $legacysubmit, int $expectedagree, int $expectedresponded): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => COMPLETION_ENABLED]);
        $form = $generator->create_module('consentform', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
        ]);
        $backupid = $this->backup_course($course->id);
        $xmlpath = $this->activity_xml_path($backupid, $form->cmid);
        $activity = simplexml_load_file($xmlpath);
        $this->assertInstanceOf(SimpleXMLElement::class, $activity);
        $this->assertTrue(isset($activity->consentform->completionagree, $activity->consentform->completionresponded));
        unset($activity->consentform->completionagree, $activity->consentform->completionresponded);
        if ($legacysubmit) {
            $activity->consentform->addChild('completionsubmit', '1');
        }
        $this->assertTrue($activity->asXML($xmlpath));

        $restored = $this->restore_course($course, $backupid);

        $this->assertEquals($expectedagree, $restored->completionagree);
        $this->assertEquals($expectedresponded, $restored->completionresponded);
    }

    /**
     * Replacing an editor attachment updates the permanent file area and its link.
     */
    public function test_update_replaces_confirmation_attachment(): void {
        global $CFG, $DB, $USER;

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $form = $generator->create_module('consentform', ['course' => $course->id]);
        $context = context_module::instance($form->cmid);
        $usercontext = context_user::instance($USER->id);
        $storage = get_file_storage();
        $storage->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_consentform',
            'filearea' => 'consentform',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'old-terms.txt',
        ], 'Old terms');

        $draftid = file_get_unused_draft_itemid();
        $storage->create_file_from_string([
            'contextid' => $usercontext->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/policies/',
            'filename' => 'terms.txt',
            'userid' => $USER->id,
        ], 'Updated terms');
        $drafturl = "$CFG->wwwroot/draftfile.php/$usercontext->id/user/draft/$draftid/policies/terms.txt";
        $form->instance = $form->id;
        $form->coursemodule = $form->cmid;
        $form->confirmationtext_editor = [
            'itemid' => $draftid,
            'text' => '<a href="' . $drafturl . '">Updated terms</a>',
        ];

        $this->assertTrue(consentform_update_instance($form));

        $file = $storage->get_file($context->id, 'mod_consentform', 'consentform', 0, '/policies/', 'terms.txt');
        $this->assertNotFalse($file);
        $this->assertSame('Updated terms', $file->get_content());
        $this->assertFalse($storage->file_exists($context->id, 'mod_consentform', 'consentform', 0, '/', 'old-terms.txt'));
        $text = $DB->get_field('consentform', 'confirmationtext', ['id' => $form->id], MUST_EXIST);
        $this->assertSame('<a href="@@PLUGINFILE@@/policies/terms.txt">Updated terms</a>', $text);
    }

    /**
     * Creates an unpacked course backup without user data.
     *
     * @param int $courseid Source course ID.
     * @return string Backup ID.
     */
    private function backup_course(int $courseid): string {
        global $USER;

        $controller = new backup_controller(
            backup::TYPE_1COURSE,
            $courseid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id,
        );
        try {
            $controller->get_plan()->get_setting('users')->set_status(backup_setting::NOT_LOCKED);
            $controller->get_plan()->get_setting('users')->set_value(false);
            $backupid = $controller->get_backupid();
            $controller->execute_plan();
            return $backupid;
        } finally {
            $controller->destroy();
        }
    }

    /**
     * Restores the backup and returns the restored Consentform instance.
     *
     * @param stdClass $course Source course record.
     * @param string $backupid Backup ID.
     * @return stdClass Restored Consentform record.
     */
    private function restore_course(stdClass $course, string $backupid): stdClass {
        global $DB, $USER;

        $newcourseid = restore_dbops::create_new_course($course->fullname, $course->shortname . '_restored', $course->category);
        $controller = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $USER->id,
            backup::TARGET_NEW_COURSE,
        );
        try {
            $this->assertTrue($controller->execute_precheck());
            $controller->execute_plan();
        } finally {
            $controller->destroy();
        }

        return $DB->get_record('consentform', ['course' => $newcourseid], '*', MUST_EXIST);
    }

    /**
     * Gets the activity structure XML path for an unpacked backup.
     *
     * @param string $backupid Backup ID.
     * @param int $cmid Original course module ID.
     * @return string Activity XML path.
     */
    private function activity_xml_path(string $backupid, int $cmid): string {
        return get_backup_temp_directory($backupid) . "/activities/consentform_$cmid/consentform.xml";
    }
}
