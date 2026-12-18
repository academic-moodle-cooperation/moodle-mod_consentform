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
 * Test data generator for Consentform.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Creates a Consentform through Moodle's activity creation API.
 */
class mod_consentform_generator extends testing_module_generator {
    /**
     * Creates a Consentform instance with default text and button labels.
     *
     * @param array|stdClass|null $record Instance settings.
     * @param array|null $options Course module options.
     * @return stdClass Created instance with its course module ID.
     */
    public function create_instance($record = null, ?array $options = null): stdClass {
        $record = (array) $record + [
            'confirmationtext' => '<p>Please confirm.</p>',
            'textagreementbutton' => 'Agree',
            'textrefusalbutton' => 'Refuse',
            'textrevocationbutton' => 'Revoke',
            'optionrefuse' => 0,
            'optionrevoke' => 0,
            'usegrade' => 0,
            'confirmincourseoverview' => 0,
        ];
        return parent::create_instance($record, $options);
    }
}
