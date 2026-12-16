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
 * Code to update if a course module is controlled by a consentform module or not in response to an ajax call.
 *
 * @package    mod_consentform
 * @author     Thomas Niedermaier
 * @copyright  2020, Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require_once(__DIR__ . '/../../config.php');
require_once(dirname(__FILE__) . '/locallib.php');

$cmidcontroller = required_param('cmid', PARAM_INT);
[$course, $controller] = get_course_and_cm_from_cmid($cmidcontroller, 'consentform');
require_login($course, false, $controller);
require_sesskey();

$context = $controller->context;
require_capability('mod/consentform:submit', $context);
if ($context->is_locked()) {
    throw new moodle_exception('nopermissions', 'error', '', get_string('modulelistlinktext', 'mod_consentform'));
}

// Accept individual changes from pages loaded before the batch controls were introduced.
$submittedchanges = optional_param('changes', '', PARAM_RAW);
$legacy = $submittedchanges === '';
if ($legacy) {
    $value = required_param('value', PARAM_INT);
    $changes = [$value => required_param('ischecked', PARAM_BOOL)];
} else {
    $changes = json_decode($submittedchanges, true);
    if (!is_array($changes)) {
        throw new invalid_parameter_exception('Expected course module IDs and their selected states');
    }
}

$modules = get_fast_modinfo($course)->get_cms();
foreach ($changes as $cmid => $selected) {
    if (
        !is_int($cmid) || !is_bool($selected) || !isset($modules[$cmid])
        || $modules[$cmid]->modname === 'consentform' || !$modules[$cmid]->uservisible
        || $modules[$cmid]->deletioninprogress || $modules[$cmid]->context->is_locked()
    ) {
        throw new invalid_parameter_exception('Invalid dependent course module');
    }
}

$lock = \core\lock\lock_config::get_lock_factory('mod_consentform')->get_lock('dependencies:' . $course->id, 10);
if (!$lock) {
    throw new moodle_exception('locktimeout');
}

$states = [];
$changed = false;
$result = 3;
try {
    $transaction = $DB->start_delegated_transaction();
    try {
        foreach ($changes as $cmid => $selected) {
            $state = consentform_find_entry_availability($cmid, $cmidcontroller);
            if ($selected && $state === 0) {
                consentform_make_entry_availability($course->id, $cmid, $cmidcontroller, false);
                $state = 1;
                $result = 1;
                $changed = true;
            } else if (!$selected && $state === 1) {
                consentform_delete_entry_availability($course->id, $cmid, $cmidcontroller, false);
                $state = 0;
                $result = 2;
                $changed = true;
            }
            $states[$cmid] = $state > 0;
        }
        $transaction->allow_commit();
    } catch (Throwable $exception) {
        $transaction->rollback($exception);
    }

    if ($changed) {
        rebuild_course_cache($course->id, false);
    }
} finally {
    $lock->release();
}

echo json_encode($legacy ? $result : ['states' => (object) $states]);
