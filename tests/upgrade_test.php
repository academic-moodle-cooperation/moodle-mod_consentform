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
 * Tests for the Consentform database upgrade.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversFunction;
use xmldb_field;
use xmldb_table;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/upgradelib.php');
require_once($CFG->dirroot . '/mod/consentform/db/upgrade.php');
require_once($CFG->dirroot . '/mod/consentform/lib.php');

/**
 * Checks the upgrade that introduced the two completion rules.
 */
#[CoversFunction('xmldb_consentform_upgrade')]
final class upgrade_test extends advanced_testcase {
    /**
     * The pre-completion-rule schema upgrades without changing stored labels or participant responses.
     */
    public function test_upgrade_adds_completion_rules_and_preserves_existing_data(): void {
        global $DB;

        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $labels = [
            'textagreementbutton' => 'Återkoppla: jag godkänner',
            'textrefusalbutton' => 'Je refuse de consentir',
            'textrevocationbutton' => 'Einwilligung zurückziehen',
        ];
        $form = $generator->create_module('consentform', ['course' => $course->id] + $labels);
        $student = $generator->create_and_enrol($course);
        $responseid = $DB->insert_record('consentform_state', [
            'consentformcmid' => $form->cmid,
            'userid' => $student->id,
            'state' => CONSENTFORM_STATUS_REFUSED,
            'timestamp' => 1700000000,
        ]);
        $response = $DB->get_record('consentform_state', ['id' => $responseid], '*', MUST_EXIST);

        $dbman = $DB->get_manager();
        $table = new xmldb_table('consentform');
        $dbman->drop_field($table, new xmldb_field('completionagree', XMLDB_TYPE_INTEGER, '2', null, null, null, '1'));
        $dbman->drop_field($table, new xmldb_field('completionresponded', XMLDB_TYPE_INTEGER, '2', null, null, null, '0'));
        foreach (array_keys($labels) as $fieldname) {
            $dbman->change_field_precision($table, new xmldb_field($fieldname, XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL));
        }
        set_config('version', 2025050700, 'mod_consentform');

        $this->assertTrue(xmldb_consentform_upgrade(2025050700));

        $upgraded = $DB->get_record('consentform', ['id' => $form->id], '*', MUST_EXIST);
        $this->assertEquals(1, $upgraded->completionagree);
        $this->assertEquals(0, $upgraded->completionresponded);
        $columns = $DB->get_columns('consentform');
        foreach ($labels as $fieldname => $label) {
            $this->assertSame($label, $upgraded->{$fieldname});
            $this->assertEquals(255, $columns[$fieldname]->max_length);
        }
        $this->assertEquals($response, $DB->get_record('consentform_state', ['id' => $responseid], '*', MUST_EXIST));
    }
}
