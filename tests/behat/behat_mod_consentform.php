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
 * Behat steps for testing consentform.
 *
 * @package    mod_consentform
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation {@link https://academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState -- Behat loads contexts before config.php.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps for testing consentform.
 *
 * @package    mod_consentform
 * @category   test
 * @copyright  2026 Academic Moodle Cooperation {@link https://academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_consentform extends behat_base {
    /**
     * Click both controls without waiting for the first save.
     *
     * @When I change all consentform dependencies to selected and immediately clear them
     */
    public function select_then_clear_all_dependencies(): void {
        $this->getSession()->executeScript(<<<'JS'
            const table = document.querySelector('#consentform_activitytable');
            const checkboxes = Array.from(table.querySelectorAll('.selectcoursemodule:not(:disabled)'));
            table.querySelector('.co_all').click();
            if (!checkboxes.length || checkboxes.some(checkbox => !checkbox.checked)) {
                throw new Error('The editable dependencies were not selected.');
            }
            table.querySelector('.co_none').click();
            JS);
    }

    /**
     * Check the live checkbox state after a request.
     *
     * @Then no consentform dependency checkbox should be selected
     */
    public function check_no_dependency_is_selected(): void {
        if ($this->getSession()->evaluateScript("!!document.querySelector('#consentform_activitytable :checked')")) {
            throw new \Behat\Mink\Exception\ExpectationException(
                'A consentform dependency checkbox is still selected.',
                $this->getSession()->getDriver(),
            );
        }
    }
}
