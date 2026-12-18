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
 * Behat data generator for Consentform responses.
 *
 * @package    mod_consentform
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_consentform_generator extends behat_generator_base {
    /**
     * Defines the Consentform fixtures available to Behat.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'responses' => [
                'singular' => 'response',
                'datagenerator' => 'response',
                'required' => ['consentform', 'user', 'response'],
                'switchids' => ['consentform' => 'cmid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Looks up a course module ID by activity ID number or name.
     *
     * @param string $identifier Activity ID number or name.
     * @return int
     */
    protected function get_consentform_id(string $identifier): int {
        return $this->get_cm_by_activity_name('consentform', $identifier)->id;
    }

    /**
     * Records the participant's response through the plugin's workflow.
     *
     * @param array $data Response details.
     */
    protected function process_response(array $data): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/consentform/locallib.php');

        $status = match ($data['response']) {
            'agreed' => CONSENTFORM_STATUS_AGREED,
            'refused' => CONSENTFORM_STATUS_REFUSED,
            'revoked' => CONSENTFORM_STATUS_REVOKED,
            default => throw new coding_exception('Unknown Consentform response: ' . $data['response']),
        };
        consentform_save_agreement($status, $data['userid'], $data['cmid']);
    }
}
