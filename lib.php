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
 * Library of interface functions and constants for module consentform
 *
 * All the core Moodle functions, neeeded to allow the module to work
 * integrated in Moodle should be placed here.
 *
 * All the consentform specific functions, needed to implement all the module
 * logic, should go to locallib.php. This will help to save some memory when
 * Moodle is performing actions across all modules.
 *
 * @package    mod_consentform
 * @author     Thomas Niedermaier
 * @copyright  2020, Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('EXPECTEDCOMPLETIONVALUE', 1);
define('GRADEVALUETOWRITE', 1);
define('CONSENTFORM_STATUS_AGREED', 1);
define('CONSENTFORM_STATUS_REVOKED', 0);
define('CONSENTFORM_STATUS_REFUSED', -1);
define('CONSENTFORM_STATUS_NOACTION', 2);
define('CONSENTFORM_ALL', 99);
define('CONSENTFORM_NOTIMESTAMP', '-');
define('CONSENTFORM_DEFAULTCSSCLASS', 'consentform_confirmationtext');
define('CONSENTFORM_DEFAULTCSSCLASS_INLINE', 'consentform_confirmationtext_incourseoverview');
define('CONSENTFORM_BUTTON_LABEL_MAXLENGTH', 255);

/* Moodle core API */

/**
 * Builds the iframe used when agreement is shown directly in the course overview.
 *
 * @param int $consentformid Consentform instance id.
 * @return string
 */
function consentform_get_courseoverview_iframe(int $consentformid): string {
    $url = new moodle_url('/mod/consentform/confirmation.php', ['id' => $consentformid]);
    $iframeparams = [
        'src' => $url->out(false),
        'scrolling' => 'auto',
        'frameborder' => '0',
        'class' => 'w-100',
        'name' => 'consentformiframe' . $consentformid,
    ];
    $js = "this.contentWindow.document.getElementById('page').style.marginTop='0px';";
    $js .= "this.contentWindow.document.getElementById('page').style.marginBottom='0px';";
    $js .= "this.contentWindow.document.getElementById('page-content').classList.remove('pb-3');";
    $js .= "this.style.height=this.contentWindow.document.documentElement.scrollHeight + 'px';";
    $iframeparams['onload'] = $js;

    return html_writer::tag('iframe', null, $iframeparams);
}

/**
 * Returns the information on whether the module supports a feature
 *
 * See plugin_supports() for more info.
 *
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed true if the feature is supported, null if unknown
 */
function consentform_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return false;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GROUPS:
            return false;
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ADMINISTRATION;
        default:
            return null;
    }
}

/**
 * Saves a new instance of the consentform into the database
 *
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will create a new instance and return the id number
 * of the new instance.
 *
 * @param stdClass $consentform Submitted data from the form in mod_form.php
 * @param mod_consentform_mod_form|null $mform The form instance itself (if needed)
 * @return int The id of the newly inserted consentform record
 */
function consentform_add_instance(stdClass $consentform, mod_consentform_mod_form|null $mform = null) {
    global $DB;

    $cmid = $consentform->coursemodule;

    $consentform->timecreated = time();
    $consentform->completionresponded = empty($consentform->completionresponded) ? 0 : 1;
    $consentform->completionagree = property_exists($consentform, 'completionagree')
        ? (empty($consentform->completionagree) ? 0 : 1)
        : 1;
    $consentform->completionagree = $consentform->completionresponded ? 0 : $consentform->completionagree;
    if ($mform) {
        $consentform->confirmationtext = $consentform->confirmationtext_editor['text'];
    }

    $consentform->id = $DB->insert_record('consentform', $consentform);

    if ($consentform->confirmincourseoverview) {
        $consentform->intro = consentform_get_courseoverview_iframe((int) $consentform->id);
    }

    if ($consentform->usegrade) {
        consentform_grade_item_update($consentform);
    }

    // We need to use context now, so we need to make sure all needed info is already in db.
    $DB->set_field('course_modules', 'instance', $consentform->id, ['id' => $cmid]);
    $context = context_module::instance($cmid);

    if ($mform && !empty($consentform->confirmationtext_editor['itemid'])) {
        $draftitemid = $consentform->confirmationtext_editor['itemid'];
        $consentform->confirmationtext = file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'mod_consentform',
            'consentform',
            0,
            consentform_get_editor_options($context),
            $consentform->confirmationtext
        );
    }

    $DB->update_record('consentform', $consentform);

    return $consentform->id;
}

/**
 * Updates an instance of the consentform in the database
 *
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will update an existing instance with new data.
 *
 * @param stdClass $consentform An object from the form in mod_form.php
 * @param mod_consentform_mod_form|null $mform The form instance itself (if needed)
 * @return boolean Success/Fail
 */
function consentform_update_instance(stdClass $consentform, mod_consentform_mod_form|null $mform = null) {
    global $DB;

    $consentform->timemodified = time();
    $consentform->id = $consentform->instance;
    if (property_exists($consentform, 'completionagree')) {
        $consentform->completionagree = empty($consentform->completionagree) ? 0 : 1;
    }
    if (property_exists($consentform, 'completionresponded')) {
        $consentform->completionresponded = empty($consentform->completionresponded) ? 0 : 1;
        if ($consentform->completionresponded) {
            $consentform->completionagree = 0;
        }
    }

    $consentformdb = $DB->get_record('consentform', ['id' => $consentform->id], '*', MUST_EXIST);
    $consentform->usegrade = $consentform->usegrade ?? $consentformdb->usegrade;

    $consentform->confirmationtext = $consentform->confirmationtext_editor['text'];

    $draftitemid = $consentform->confirmationtext_editor['itemid'];
    if ($draftitemid) {
        $context = context_module::instance($consentform->coursemodule);
        $consentform->confirmationtext = file_save_draft_area_files(
            $draftitemid,
            $context->id,
            'mod_consentform',
            'consentform',
            0,
            consentform_get_editor_options($context),
            $consentform->confirmationtext_editor['text']
        );
    }

    $confirmincourseoverview = $consentform->confirmincourseoverview ?? $consentformdb->confirmincourseoverview;
    if ($confirmincourseoverview) {
        $consentform->intro = consentform_get_courseoverview_iframe((int) $consentform->id);
    } else if ($consentformdb->confirmincourseoverview) {
        $consentform->intro = '';
    }

    $result = $DB->update_record('consentform', $consentform);
    if ($result) {
        if (!empty($consentform->usegrade) && empty($consentformdb->usegrade)) {
            consentform_update_grades($consentform);
        } else {
            consentform_grade_item_update($consentform);
        }
    }

    return $result;
}

/**
 * Removes an instance of the consentform from the database
 *
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param int $id Id of the module instance
 * @return boolean Success/Failure
 * @throws dml_exception
 * @throws coding_exception
 */
function consentform_delete_instance($id) {
    global $DB;

    // Get cm and consentform.
    $cm = get_coursemodule_from_instance('consentform', $id);
    if (!$consentform = $DB->get_record('consentform', ['id' => $id])) {
        return false;
    }

    // Delete dataset in consentform and dependent entries in consentform_state.
    $DB->delete_records('consentform', ['id' => $consentform->id]);
    $DB->delete_records('consentform_state', ['consentformcmid' => $cm->id]);

    consentform_grade_item_delete($consentform);

    rebuild_course_cache($consentform->course, false);

    return true;
}

/**
 * Provide course module info with custom completion rules populated.
 *
 * @param cm_info|stdClass $coursemodule Course module object
 * @return cached_cm_info|false
 */
function consentform_get_coursemodule_info($coursemodule) {
    global $DB;

    if (
        !$consentform = $DB->get_record(
            'consentform',
            ['id' => $coursemodule->instance],
            'id, name, intro, introformat, completionagree, completionresponded'
        )
    ) {
        return false;
    }

    $info = new cached_cm_info();
    $info->name = $consentform->name;

    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('consentform', $consentform, $coursemodule->id, false);
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionagree'] = (int) $consentform->completionagree;
        $info->customdata['customcompletionrules']['completionresponded'] = (int) $consentform->completionresponded;
    }

    return $info;
}

/**
 * Return descriptions of active custom completion rules.
 *
 * @param cm_info|stdClass $cm object with fields ->completion and ->customdata['customcompletionrules']
 * @return array
 */
function mod_consentform_get_completion_active_rule_descriptions($cm) {
    if (
        empty($cm->customdata['customcompletionrules'])
        || $cm->completion != COMPLETION_TRACKING_AUTOMATIC
    ) {
        return [];
    }

    $descriptions = [];
    if (!empty($cm->customdata['customcompletionrules']['completionagree'])) {
        $descriptions[] = get_string('completionagree', 'consentform');
    }
    if (!empty($cm->customdata['customcompletionrules']['completionresponded'])) {
        $descriptions[] = get_string('completionresponded', 'consentform');
    }

    return $descriptions;
}

/* Gradebook API */

/**
 * Creates or updates grade item for the given consentform instance
 *
 * Needed by grade_update_mod_grades().
 *
 * @param stdClass $consentform instance object with extra cmidnumber and modname property
 * @param array|string|null $grades Grades to write or 'reset' to clear the grades
 * @return int Grade update result
 */
function consentform_grade_item_update(stdClass $consentform, $grades = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    if (empty($consentform->usegrade)) {
        return consentform_grade_item_delete($consentform);
    }

    $item = [];
    $item['itemname'] = clean_param($consentform->name, PARAM_NOTAGS);
    $item['gradetype'] = GRADE_TYPE_VALUE;
    $item['grademax'] = 1;
    $item['grademin'] = 0;

    if ($grades === 'reset') {
        $item['reset'] = true;
        $grades = null;
    }

    return grade_update(
        'mod/consentform',
        $consentform->course,
        'mod',
        'consentform',
        $consentform->id,
        0,
        $grades,
        $item
    );
}

/**
 * Delete grade item for given consentform instance
 *
 * @param stdClass $consentform instance object
 * @return int Grade update result
 */
function consentform_grade_item_delete($consentform) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    return grade_update(
        'mod/consentform',
        $consentform->course,
        'mod',
        'consentform',
        $consentform->id,
        0,
        null,
        ['deleted' => 1]
    );
}

/**
 * Update consentform grades in the gradebook
 *
 * Needed by grade_update_mod_grades().
 *
 * @param stdClass $consentform instance object with extra cmidnumber and modname property
 * @param int $userid update grade of specific user only, 0 means all participants
 * @throws coding_exception
 */
function consentform_update_grades(stdClass $consentform, $userid = 0): void {
    global $DB;

    if (empty($consentform->usegrade)) {
        return;
    }

    $cm = get_coursemodule_from_instance('consentform', $consentform->id, $consentform->course, false, MUST_EXIST);
    $conditions = ['consentformcmid' => $cm->id];
    if ($userid) {
        $conditions['userid'] = $userid;
    }
    $grades = [];
    $responses = $DB->get_records('consentform_state', $conditions, '', 'id, userid, state, timestamp');
    foreach ($responses as $response) {
        $grades[$response->userid] = [
            'userid' => $response->userid,
            'rawgrade' => (int) $response->state === CONSENTFORM_STATUS_AGREED ? GRADEVALUETOWRITE : 0,
            'datesubmitted' => $response->timestamp,
            'dategraded' => $response->timestamp,
        ];
    }
    if ($userid && !$grades) {
        $grades[$userid] = ['userid' => $userid, 'rawgrade' => null];
    }

    consentform_grade_item_update($consentform, $grades);
}

/**
 * Called by course/reset.php
 *
 * @param \moodle_form $mform
 * @throws coding_exception
 */
function consentform_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'consentformheader', get_string('modulenameplural', 'consentform'));
    $mform->addElement('checkbox', 'reset_consentform', get_string('resetconsentform', 'consentform'));
}

/**
 * Reset consentform state userdata
 *
 * @param object $data
 * @return array
 * @throws coding_exception
 * @throws dml_exception
 */
function consentform_reset_userdata($data) {
    global $CFG, $DB;

    $componentstr = get_string('modulenameplural', 'consentform');
    $status = [];

    if (!empty($data->reset_consentform)) {
        require_once($CFG->libdir . '/completionlib.php');

        $course = get_course($data->courseid);
        $completion = new completion_info($course);
        $modinfo = get_fast_modinfo($course);
        foreach ($modinfo->get_instances_of('consentform') as $cm) {
            $DB->delete_records('consentform_state', ['consentformcmid' => $cm->id]);
            $consentform = $cm->get_instance_record();
            consentform_grade_item_update($consentform, 'reset');
            if ($completion->is_enabled($cm)) {
                $completion->reset_all_state($cm);
            }
        }
        $status[] = ['component' => $componentstr, 'item' => get_string('resetok', 'consentform'), 'error' => false];
    }
    return $status;
}

/**
 * Reset consentform instance
 *
 * @param object $course
 * @return int[]
 */
function consentform_reset_course_form_defaults($course) {
    return ['reset_consentform' => 1];
}

/**
 * Adds module specific settings to the settings block
 *
 * @param settings_navigation $settingsnav The settings navigation object
 * @param navigation_node $consentformnode The node to add module settings to
 * @throws coding_exception
 * @throws moodle_exception
 */
function consentform_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $consentformnode) {
    global $DB;

    if (empty($settingsnav->get_page()->cm->context)) {
        $settingsnav->get_page()->cm->context = context_module::instance($settingsnav->get_page()->cm->instance);
    }
    if (!(has_capability('mod/consentform:submit', $settingsnav->get_page()->context) || is_siteadmin())) {
        return;
    }

    // Find appropriate key where our link should come. Probably won't work, but at least try.
    $keys = [
        'contextlocking' => navigation_node::TYPE_SETTING,
    ];
    $beforekey = null;
    foreach ($keys as $key => $type) {
        if ($consentformnode->find($key, $type)) {
            $beforekey = $key;
            break;
        }
    }

    $instanceid = $settingsnav->get_page()->cm->instance;
    if (!$DB->get_field('consentform', 'nocoursemoduleslist', ['id' => $instanceid])) {
        $url = new moodle_url('/mod/consentform/modulelist.php', ['id' => $settingsnav->get_page()->cm->id]);
        $title = get_string('dependencies', 'mod_consentform');
        $childnode = navigation_node::create(
            $title,
            $url,
            navigation_node::TYPE_SETTING,
            'dependencies',
            'modulelist'
        );
        $consentformnode->add_node($childnode, $beforekey);
    }

    $url = new moodle_url('/mod/consentform/listusers.php', ['id' => $settingsnav->get_page()->cm->id]);
    $title = get_string('listusers', 'consentform');
    $childnode = navigation_node::create(
        $title,
        $url,
        navigation_node::TYPE_SETTING,
        'agreements',
        'listusers'
    );

    $consentformnode->add_node($childnode, $beforekey);
}

/**
 * Prints out editor files
 * @param object $course
 * @param object $cm
 * @param object $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return false|void
 * @throws coding_exception
 */
function consentform_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $CFG;
    require_once("$CFG->libdir/resourcelib.php");

    if ($context->contextlevel != CONTEXT_MODULE) {
        return false;
    }

    require_course_login($course, true, $cm);
    if (!has_capability('mod/consentform:view', $context)) {
        return false;
    }

    if ($filearea !== 'consentform') {
        // Intro is handled automatically in pluginfile.php.
        return false;
    }

    $fs = get_file_storage();
    $relativepath = implode('/', $args);
    $fullpath = "/$context->id/mod_consentform/$filearea/$relativepath";
    $file = $fs->get_file_by_hash(sha1($fullpath));

    // Finally send the file.
    send_stored_file($file, null, 0, $forcedownload, $options);
}
