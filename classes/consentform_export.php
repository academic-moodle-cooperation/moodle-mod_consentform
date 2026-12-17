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
 * Adapter to fill in the data from the moodleform into the exportclass
 *
 * @package    mod_consentform
 * @author     Thomas Niedermaier
 * @copyright  2021, Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

/**
 * Class for exporting reaction lists as files.
 *
 * @package    mod_consentform
 * @author     Thomas Niedermaier
 * @copyright  2020, Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class consentform_export {
    /** @var string export file format */
    private $exportformat;
    /** @var array rows to export in file */
    private $contentrows;
    /** @var string name of export file */
    private $filename;

    /**
     * Init export class
     *
     * @param string $exportformat ... of export file like csv or pdf
     * @param array $contentrows  ... rows to write in file
     * @param string $filename ... filename for download file
     * @throws \coding_exception
     */
    public function init($exportformat, $contentrows, $filename) {
        $this->exportformat = $exportformat;
        $this->contentrows = $contentrows;
        $this->filename = $filename;
    }

    /**
     * Build the participant CSV using Moodle's field and spreadsheet escaping.
     *
     * @return \csv_export_writer The CSV ready to download
     */
    public function get_csv_writer(): \csv_export_writer {
        global $CFG;
        require_once($CFG->libdir . '/csvlib.class.php');

        $writer = new \csv_export_writer('semicolon', '"', 'text/csv');
        $writer->filename = clean_filename($this->filename . '.csv');
        $writer->add_data([
            get_string('lastname'),
            get_string('firstname'),
            get_string('email'),
            get_string('timestamp', 'consentform'),
            get_string('status'),
        ]);
        foreach ($this->contentrows as $row) {
            $writer->add_data($row);
        }
        return $writer;
    }

    /**
     * Send the CSV as a download.
     */
    public function print_file() {
        $this->get_csv_writer()->download_file();
    }
}
