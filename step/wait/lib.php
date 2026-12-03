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
 * Step subplugin which holds a course for a waiting period before it proceeds to the next step.
 *
 * @package    lifecyclestep_wait
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_lifecycle\step;

use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\response\step_response;
use tool_lifecycle\settings_type;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Step subplugin which holds a course for a waiting period before it proceeds to the next step.
 *
 * Like the email step, the step uses the waiting mechanism of the processor. The point in time until which
 * a course waits is calculated once, when the course enters the step, and is stored per course and step
 * instance in the table lifecyclestep_wait. Changing the step settings later on therefore only affects
 * courses which enter the step afterwards. Since the row is not bound to the process id, it also survives
 * a process being moved to the error table and back.
 *
 * @package    lifecyclestep_wait
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class wait extends libbase {
    /** @var string Table storing the end of the waiting period per course and step instance. */
    public const TABLE = 'lifecyclestep_wait';

    /** @var int Default waiting period (one week). */
    public const DEFAULT_DURATION = WEEKSECS;

    /**
     * Calculates the end of the waiting period, stores it and holds the course.
     *
     * The waiting period starts when the course entered the step, so courses which enter the step
     * while it is stopped are treated like courses which are already waiting.
     *
     * @param int $processid of the respective process.
     * @param int $instanceid of the step instance.
     * @param \stdClass $course to be processed.
     * @return step_response
     */
    public function process_course($processid, $instanceid, $course) {
        $process = process_manager::get_process_by_id($processid);
        $waituntil = $this->calculate_wait_until($instanceid, (int) $process->timestepchanged);
        $this->set_wait_until($course->id, $instanceid, $waituntil);
        $this->trace("Course {$course->id} waits until " . userdate($waituntil) . " in step instance {$instanceid}");
        return $this->get_response($course->id, $instanceid, $waituntil);
    }

    /**
     * Proceeds when the stored end of the waiting period is reached.
     *
     * @param int $processid of the respective process.
     * @param int $instanceid of the step instance.
     * @param \stdClass $course to be processed.
     * @return step_response
     */
    public function process_waiting_course($processid, $instanceid, $course) {
        $waituntil = $this->get_wait_until($course->id, $instanceid);
        if ($waituntil === null) {
            // Only happens if the row was removed manually: start the waiting period from the time the course
            // entered the step, as process_course() does.
            $process = process_manager::get_process_by_id($processid);
            $waituntil = $this->calculate_wait_until($instanceid, (int) $process->timestepchanged);
            $this->set_wait_until($course->id, $instanceid, $waituntil);
        }
        return $this->get_response($course->id, $instanceid, $waituntil);
    }

    /**
     * Removes the stored end of the waiting period when the course is rolled back.
     *
     * @param int $processid of the respective process.
     * @param int $instanceid of the step instance.
     * @param \stdClass $course to be rolled back.
     */
    public function rollback_course($processid, $instanceid, $course) {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $course->id, 'instanceid' => $instanceid]);
    }

    /**
     * Removes the stored end of the waiting period when the process is aborted.
     *
     * @param \tool_lifecycle\local\entity\process $process the process that was aborted.
     */
    public function abort_course($process) {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $process->courseid]);
    }

    /**
     * Removes the stored end of the waiting period of courses which were deleted in the meantime
     * and of step instances which were removed together with their workflow.
     */
    public function pre_processing_bulk_operation() {
        global $DB;
        $DB->delete_records_select(
            self::TABLE,
            'courseid NOT IN (SELECT id FROM {course}) OR instanceid NOT IN (SELECT id FROM {tool_lifecycle_step})'
        );
    }

    /**
     * The return value should be equivalent with the name of the subplugin folder.
     *
     * @return string technical name of the subplugin
     */
    public function get_subpluginname() {
        return 'wait';
    }

    /**
     * Defines which settings each instance of the subplugin offers for the user to define.
     *
     * The waiting period is editable on active workflows, since the end of the waiting period of a waiting course
     * is stored when it enters the step and is not affected by later changes.
     *
     * @return instance_setting[] containing settings keys and PARAM_TYPES
     */
    public function instance_settings() {
        return [
            new instance_setting('status', PARAM_INT, true),
            new instance_setting('duration', PARAM_INT, true),
        ];
    }

    /**
     * Adds the settings of the step to the step instance form.
     *
     * @param \MoodleQuickForm $mform
     */
    public function extend_add_instance_form_definition($mform) {
        $elementname = 'status';
        $options = [
            self::STEPACTIVE => get_string('active', 'tool_lifecycle'),
            self::STEPSTOPPED => get_string('stopped', 'tool_lifecycle'),
        ];
        $mform->addElement('select', $elementname, get_string('status', 'tool_lifecycle'), $options);
        $mform->addHelpButton($elementname, 'stopped', 'tool_lifecycle');
        $mform->setType($elementname, PARAM_INT);
        $mform->setDefault($elementname, self::STEPACTIVE);

        $elementname = 'duration';
        $mform->addElement('duration', $elementname, get_string('duration', 'lifecyclestep_wait'));
        $mform->addHelpButton($elementname, 'duration', 'lifecyclestep_wait');
        $mform->setType($elementname, PARAM_INT);
        $mform->setDefault($elementname, self::DEFAULT_DURATION);
    }

    /**
     * Validates the step settings.
     *
     * @param array $error Array containing all errors.
     * @param array $data Data passed from the moodle form to be validated
     */
    public function extend_add_instance_form_validation(&$error, $data) {
        if ((int) ($data['duration'] ?? 0) <= 0) {
            $error['duration'] = get_string('error_duration', 'lifecyclestep_wait');
        }
    }

    /**
     * Ensure the validity of settings upon backup restoration.
     *
     * @param array $settings
     * @return array List of errors with settings. If empty, the given settings are valid.
     */
    public function ensure_validity(array $settings): array {
        if ((int) ($settings['duration'] ?? 0) <= 0) {
            return [get_string('error_duration', 'lifecyclestep_wait')];
        }
        return [];
    }

    /**
     * Returns the string of the specific icon for this step.
     *
     * @return string icon string
     */
    public function get_icon() {
        return 'i/scheduled';
    }

    /**
     * Returns if this step type is stoppable.
     *
     * @return bool
     */
    public function is_stoppable() {
        return true;
    }

    /**
     * Returns the stored end of the waiting period of a course in a step instance.
     *
     * @param int $courseid
     * @param int $instanceid
     * @return int|null timestamp or null if none is stored.
     */
    public function get_wait_until($courseid, $instanceid): ?int {
        global $DB;
        $waituntil = $DB->get_field(self::TABLE, 'waituntil', ['courseid' => $courseid, 'instanceid' => $instanceid]);
        return $waituntil === false ? null : (int) $waituntil;
    }

    /**
     * Stores the end of the waiting period of a course in a step instance.
     *
     * @param int $courseid
     * @param int $instanceid
     * @param int $waituntil timestamp
     */
    private function set_wait_until($courseid, $instanceid, int $waituntil): void {
        global $DB;
        $params = ['courseid' => $courseid, 'instanceid' => $instanceid];
        if ($id = $DB->get_field(self::TABLE, 'id', $params)) {
            $DB->set_field(self::TABLE, 'waituntil', $waituntil, ['id' => $id]);
        } else {
            $DB->insert_record(self::TABLE, (object) ($params + ['waituntil' => $waituntil]));
        }
    }

    /**
     * Calculates the end of the waiting period of a course which entered the step at the given time.
     *
     * @param int $instanceid of the step instance.
     * @param int $entered timestamp at which the course entered the step.
     * @return int timestamp
     */
    private function calculate_wait_until($instanceid, int $entered): int {
        $settings = settings_manager::get_settings($instanceid, settings_type::STEP);
        return $entered + (int) ($settings['duration'] ?? self::DEFAULT_DURATION);
    }

    /**
     * Returns proceed if the end of the waiting period is reached, waiting otherwise.
     *
     * The stored end is removed when the course proceeds.
     *
     * @param int $courseid
     * @param int $instanceid
     * @param int $waituntil end of the waiting period.
     * @return step_response
     */
    private function get_response($courseid, $instanceid, int $waituntil) {
        global $DB;
        if ($waituntil > time()) {
            return step_response::waiting();
        }
        $DB->delete_records(self::TABLE, ['courseid' => $courseid, 'instanceid' => $instanceid]);
        $this->trace("Course {$courseid} finished its waiting period in step instance {$instanceid}");
        return step_response::proceed();
    }

    /**
     * Writes a line to the output of the lifecycle task, like the processor does, but not during automated tests.
     *
     * @param string $message
     */
    private function trace(string $message): void {
        if ((defined('PHPUNIT_TEST') && PHPUNIT_TEST) || defined('BEHAT_SITE_RUNNING')) {
            return;
        }
        mtrace('   ' . $message);
    }
}
