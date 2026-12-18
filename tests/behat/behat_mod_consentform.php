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
 * Behat steps for Consentform workflows.
 *
 * @package    mod_consentform
 * @category   test
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation {@link https://academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use availability_completion\condition as completion_condition;
use availability_date\condition as date_condition;
use Behat\Gherkin\Node\TableNode;
use Behat\Mink\Exception\ExpectationException;
use core_availability\tree;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;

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
     * Sets up a normal Moodle availability restriction for a test activity.
     *
     * @Given the :activitytype :activity has a :kind restriction from the consent form :form
     * @param string $activitytype Activity module type.
     * @param string $activity Activity name.
     * @param string $kind Restriction type.
     * @param string $form Consentform activity name.
     */
    public function set_test_restriction(string $activitytype, string $activity, string $kind, string $form): void {
        global $CFG, $DB;

        require_once($CFG->libdir . '/completionlib.php');

        $target = $this->get_cm_by_activity_name($activitytype, $activity);
        $consent = $this->get_cm_by_activity_name('consentform', $form);
        $condition = completion_condition::get_json($consent->id, COMPLETION_COMPLETE);
        $availability = match ($kind) {
            'agreement' => tree::get_root_json([$condition]),
            'alternative' => tree::get_root_json(
                [$condition, date_condition::get_json(date_condition::DIRECTION_FROM, 1700000000)],
                tree::OP_OR,
            ),
            'negated' => tree::get_root_json([$condition], tree::OP_NOT_AND),
            default => throw new coding_exception('Unknown Consentform restriction fixture: ' . $kind),
        };
        $DB->set_field('course_modules', 'availability', json_encode($availability, JSON_THROW_ON_ERROR), ['id' => $target->id]);
        rebuild_course_cache($target->course, false);
    }

    /**
     * Checks the state of a specific page's dependency on the form.
     *
     * @Then the page :page has Consentform dependency status :status for :form
     * @param string $page Page activity name.
     * @param string $status Expected dependency status.
     * @param string $form Consentform activity name.
     */
    public function check_dependency_status(string $page, string $status, string $form): void {
        global $CFG;

        require_once($CFG->dirroot . '/mod/consentform/locallib.php');
        $target = $this->get_cm_by_activity_name('page', $page);
        $consent = $this->get_cm_by_activity_name('consentform', $form);
        $expected = ['unlinked' => 0, 'linked' => 1, 'alternative' => 2, 'negated' => -1][$status];
        if (consentform_find_entry_availability($target->id, $consent->id) !== $expected) {
            throw new ExpectationException("Expected a $status Consentform dependency for $page.", $this->getSession());
        }
    }

    /**
     * Locks the module, course or category containing a test form.
     *
     * @Given the :level context of the consent form :form is locked
     * @param string $level Level to lock.
     * @param string $form Consentform activity name.
     */
    public function lock_form_context(string $level, string $form): void {
        $cm = $this->get_cm_by_activity_name('consentform', $form);
        $context = match ($level) {
            'activity' => $cm->context,
            'course' => context_course::instance($cm->course),
            'category' => context_coursecat::instance($cm->get_course()->category),
            default => throw new coding_exception('Unknown Consentform lock fixture: ' . $level),
        };
        $context->set_locked(true);
    }

    /**
     * Clicks an actual submit button inside the course page's confirmation iframe.
     *
     * @When I press :label in the inline confirmation for :form
     * @param string $label Button label.
     * @param string $form Consentform activity name.
     */
    public function press_inline_button(string $label, string $form): void {
        $this->with_inline_confirmation($form, function () use ($label): void {
            $this->getSession()->getPage()->pressButton($label);
        });
    }

    /**
     * Verifies the terms are visible without any response actions inside the iframe.
     *
     * @Then the inline confirmation for :form is read-only and shows :terms
     * @param string $form Consentform activity name.
     * @param string $terms Visible confirmation text.
     */
    public function check_inline_confirmation_is_read_only(string $form, string $terms): void {
        $this->with_inline_confirmation($form, function () use ($terms): void {
            $page = $this->getSession()->getPage();
            if (!str_contains($page->getText(), $terms) || $page->find('css', 'input[type="submit"], button[type="submit"]')) {
                throw new ExpectationException(
                    'Expected the inline confirmation to show the terms without response buttons.',
                    $this->getSession(),
                );
            }
        });
    }

    /**
     * Checks that the locked completion label and explanation wrap inside their columns.
     *
     * @Then /^the completion warning fits its form columns$/
     */
    public function check_completion_warning_fits_columns(): void {
        $session = $this->getSession();
        $fits = $session->evaluateScript(<<<'JS'
            (() => {
                const warning = document.querySelector('#fitem_id_completedwarning');
                const containsText = (column, selector) => {
                    const element = column?.querySelector(selector);
                    if (!element) {
                        return false;
                    }
                    const bounds = column.getBoundingClientRect();
                    const range = document.createRange();
                    range.selectNodeContents(element);
                    const rectangles = Array.from(range.getClientRects());
                    return rectangles.length > 0 && rectangles.every(rectangle =>
                        rectangle.left >= bounds.left - 1 && rectangle.right <= bounds.right + 1
                    );
                };
                return containsText(warning?.querySelector('.col-form-label'), 'span')
                    && containsText(warning?.querySelector('.felement'), '[data-name="completedwarning"]');
            })()
            JS);
        if (!$fits) {
            throw new ExpectationException('The completion warning text does not fit its form columns.', $session);
        }
    }

    /**
     * Runs a check in the named iframe and returns to the course page before the next Behat step.
     *
     * @param string $form Consentform activity name.
     * @param callable $check Action or check against the loaded frame.
     */
    private function with_inline_confirmation(string $form, callable $check): void {
        $cm = $this->get_cm_by_activity_name('consentform', $form);
        $frame = 'consentformiframe' . $cm->instance;
        $session = $this->getSession();
        $session->switchToIFrame($frame);
        try {
            // The popup page renders the form without a Moodle footer, so wait for its form rather than PAGE_READY_JS.
            $this->spin(
                static fn() => $session->getPage()->find('css', 'form.mform'),
                exception: new ExpectationException('The inline confirmation form did not load.', $session),
            );
            $check();
        } finally {
            $session->switchToIFrame();
        }
    }

    /**
     * Asserts that exactly one record holds the student's latest response.
     *
     * @Then the consent form :form has one :state response for :username
     * @param string $form Consentform activity name.
     * @param string $state Expected response label.
     * @param string $username Respondent username.
     */
    public function check_unique_response(string $form, string $state, string $username): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/consentform/lib.php');

        $cm = $this->get_cm_by_activity_name('consentform', $form);
        $userid = $DB->get_field('user', 'id', ['username' => $username], MUST_EXIST);
        $records = $DB->get_records('consentform_state', ['consentformcmid' => $cm->id, 'userid' => $userid]);
        $expected = ['agreed' => CONSENTFORM_STATUS_AGREED, 'revoked' => CONSENTFORM_STATUS_REVOKED][$state];
        if (count($records) !== 1 || (int) reset($records)->state !== $expected) {
            throw new ExpectationException("Expected one $state response for $username in $form.", $this->getSession());
        }
    }

    /**
     * Opens a management page linked from the Consentform activity.
     *
     * @When I visit the :page management page for the consent form :form
     * @param string $page Management page label.
     * @param string $form Consentform activity name.
     */
    public function visit_management_page(string $page, string $form): void {
        $cm = $this->get_cm_by_activity_name('consentform', $form);
        $script = match ($page) {
            'participant report' => 'listusers.php',
            'activity dependencies' => 'modulelist.php',
            default => throw new coding_exception('Unknown Consentform management page: ' . $page),
        };
        $url = new moodle_url('/mod/consentform/' . $script, ['id' => $cm->id]);
        $this->getSession()->visit($url->out(false));
    }

    /**
     * Adds a nested attachment with a known text payload to the confirmation text.
     *
     * @Given the consent form :form has a nested confirmation attachment
     * @param string $form Consentform activity name.
     */
    public function add_nested_confirmation_attachment(string $form): void {
        global $DB;

        $cm = $this->get_cm_by_activity_name('consentform', $form);
        get_file_storage()->create_file_from_string([
            'contextid' => $cm->context->id,
            'component' => 'mod_consentform',
            'filearea' => 'consentform',
            'itemid' => 0,
            'filepath' => '/policies/',
            'filename' => 'terms.txt',
        ], 'These are the restored consent terms.');
        $DB->set_field(
            'consentform',
            'confirmationtext',
            '<p><a href="@@PLUGINFILE@@/policies/terms.txt">Read the terms file</a></p>',
            ['id' => $cm->instance],
        );
    }

    /**
     * Compares the actual downloaded CSV with the expected headers, fields and row order.
     *
     * @Then the :link download contains these Consentform CSV rows:
     * @param string $link Export link text.
     * @param TableNode $table Expected rows without the header.
     */
    public function check_csv_rows(string $link, TableNode $table): void {
        $this->assert_csv_rows($link, $table->getRows());
    }

    /**
     * Checks that the export preserves every displayed participant row in order.
     *
     * @Then the :link download matches the Consentform report table
     * @param string $link Export link text.
     */
    public function check_csv_matches_report(string $link): void {
        $table = $this->find('css_element', '#region-main table.generaltable');
        $expected = [];
        foreach ($table->findAll('css', 'tbody > tr') as $row) {
            $cells = $row->findAll('css', 'td');
            // The first table cell numbers the rows and is excluded from the export.
            $expected[] = array_map(static fn($cell) => trim($cell->getText()), array_slice($cells, 1));
        }
        $this->assert_csv_rows($link, $expected);
    }

    /**
     * Checks the headers and contents of a downloaded participant report.
     *
     * @param string $link Export link text.
     * @param array $expected Expected CSV rows without the header.
     */
    private function assert_csv_rows(string $link, array $expected): void {
        $session = $this->getSession();
        $href = $this->find_link($link)->getAttribute('href');
        if (!$href) {
            throw new ExpectationException('The Consentform export link has no URL.', $session);
        }
        $url = UriResolver::resolve(new Uri($session->getCurrentUrl()), new Uri($href));
        $content = download_file_content((string) $url, ['Cookie' => 'MoodleSession=' . $session->getCookie('MoodleSession')]);
        if ($content === false) {
            throw new ExpectationException('The Consentform CSV could not be downloaded.', $session);
        }
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $content);
        rewind($stream);
        $headers = [
            get_string('lastname'),
            get_string('firstname'),
            get_string('email'),
            get_string('timestamp', 'mod_consentform'),
            get_string('status'),
        ];
        $actual = [];
        try {
            if (fgetcsv($stream, separator: ';', escape: '') !== $headers) {
                throw new ExpectationException('The downloaded Consentform CSV has unexpected headers.', $this->getSession());
            }
            while (($row = fgetcsv($stream, separator: ';', escape: '')) !== false) {
                $actual[] = $row;
            }
        } finally {
            fclose($stream);
        }
        if ($actual !== $expected) {
            throw new ExpectationException(
                'The downloaded Consentform CSV rows differ from the selected report. Received: ' . json_encode($actual),
                $this->getSession(),
            );
        }
    }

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
