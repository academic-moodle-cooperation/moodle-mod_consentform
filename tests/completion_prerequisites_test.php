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
 * Tests for Consentform completion prerequisites and guidance.
 *
 * @package    mod_consentform
 * @author     Clemens Marx
 * @copyright  2026 Academic Moodle Cooperation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_consentform;

use advanced_testcase;
use context_module;
use moodle_url;
use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->dirroot . '/mod/consentform/locallib.php');

/**
 * Covers the completion warnings used when adding or viewing a form.
 */
#[CoversFunction('consentform_checkcompletion')]
final class completion_prerequisites_test extends advanced_testcase {
    /**
     * Supplies completion settings and the warnings expected for those settings.
     *
     * @return array
     */
    public static function completion_settings_provider(): array {
        return [
            'automatic completion enabled' => [true, true, COMPLETION_TRACKING_AUTOMATIC, []],
            'manual completion enabled' => [true, true, COMPLETION_TRACKING_MANUAL, []],
            'site completion disabled' => [false, true, COMPLETION_TRACKING_AUTOMATIC, ['nocompletion']],
            'course completion disabled' => [true, false, COMPLETION_TRACKING_AUTOMATIC, ['nocompletioncourse']],
            'activity completion disabled' => [true, true, COMPLETION_TRACKING_NONE, ['nocompletionmodule']],
            'site and course completion disabled' => [
                false,
                false,
                COMPLETION_TRACKING_AUTOMATIC,
                ['nocompletion', 'nocompletioncourse'],
            ],
        ];
    }

    /**
     * Both roles see the relevant warnings and teaching staff see links to resolve them.
     *
     * @param bool $sitecompletion Whether site completion is enabled.
     * @param bool $coursecompletion Whether course completion is enabled.
     * @param int $activitycompletion Selected activity completion mode.
     * @param string[] $expectedwarnings Language keys of the expected warnings.
     */
    #[DataProvider('completion_settings_provider')]
    public function test_completion_guidance(
        bool $sitecompletion,
        bool $coursecompletion,
        int $activitycompletion,
        array $expectedwarnings,
    ): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->enablecompletion = true;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['enablecompletion' => COMPLETION_ENABLED]);
        $activity = $generator->create_module('consentform', ['course' => $course->id]);
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $learner = $generator->create_and_enrol($course, 'student');
        $context = context_module::instance($activity->cmid);

        $CFG->enablecompletion = $sitecompletion;
        $course->enablecompletion = (int) $coursecompletion;

        $this->setUser($teacher);
        $teacherguidance = consentform_checkcompletion($activity->cmid, $context, $course, $activitycompletion);
        $this->setUser($learner);
        $learnerguidance = consentform_checkcompletion($activity->cmid, $context, $course, $activitycompletion);

        $this->assertSame(empty($expectedwarnings), $teacherguidance === '');
        $this->assertSame(empty($expectedwarnings), $learnerguidance === '');
        $links = [
            'nocompletion' => 'https://docs.moodle.org/en/Activity_completion_settings#Required_site_settings',
            'nocompletioncourse' => (new moodle_url('/course/edit.php', ['id' => $course->id]))->out(),
            'nocompletionmodule' => (new moodle_url('/course/modedit.php', ['update' => $activity->cmid]))->out(),
        ];
        foreach ($links as $warning => $link) {
            $expected = in_array($warning, $expectedwarnings, true);
            $message = get_string($warning, 'mod_consentform');
            $this->assertSame($expected, str_contains($teacherguidance, $message), $warning);
            $this->assertSame($expected, str_contains($learnerguidance, $message), $warning);
            $this->assertSame($expected, str_contains($teacherguidance, 'href="' . $link . '"'), $warning);
        }
        $this->assertStringNotContainsString('<a ', $learnerguidance);
    }
}
