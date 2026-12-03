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

namespace lifecyclestep_wait;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../../tests/generator/lib.php');
require_once(__DIR__ . '/../lib.php');

use tool_lifecycle\action;
use tool_lifecycle\local\entity\process;
use tool_lifecycle\local\entity\step_subplugin;
use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\manager\workflow_manager;
use tool_lifecycle\processor;
use tool_lifecycle\settings_type;
use tool_lifecycle\step\wait;

/**
 * Tests the waiting period step.
 *
 * @package    lifecyclestep_wait
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class wait_test extends \advanced_testcase {
    /** @var step_subplugin the waiting period step. */
    private $step;

    /** @var \tool_lifecycle\local\entity\trigger_subplugin manual trigger of the workflow. */
    private $trigger;

    /**
     * Setup the testcase.
     */
    public function setUp(): void {
        global $USER;
        parent::setUp();
        $this->resetAfterTest(true);
        // We do not need a sesskey check in theses tests.
        $USER->ignoresesskey = true;
    }

    /**
     * Creates an active workflow: manual trigger -> wait -> makeinvisible.
     *
     * @param int $duration waiting period of the wait step in seconds.
     */
    private function create_workflow(int $duration): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_lifecycle');
        $workflow = $generator->create_workflow([], []);
        $this->trigger = $generator->create_trigger('manual', 'manual', $workflow->id);
        $this->step = $generator->create_step('wait', 'wait', $workflow->id);
        settings_manager::save_settings($this->step->id, settings_type::STEP, 'wait', ['duration' => $duration]);
        $generator->create_step('makeinvisible', 'makeinvisible', $workflow->id);
        workflow_manager::handle_action(action::WORKFLOW_ACTIVATE, $workflow->id);
    }

    /**
     * Returns the stored end of the waiting period of a course in the wait step.
     *
     * @param process $process
     * @return int|null
     */
    private function get_wait_until(process $process): ?int {
        return (new wait())->get_wait_until($process->courseid, $this->step->id);
    }

    /**
     * Sets the stored end of the waiting period of a course in the wait step.
     *
     * @param process $process
     * @param int $timestamp
     */
    private function set_wait_until(process $process, int $timestamp): void {
        global $DB;
        $DB->set_field(wait::TABLE, 'waituntil', $timestamp, ['courseid' => $process->courseid, 'instanceid' => $this->step->id]);
    }

    /**
     * Runs the lifecycle processor.
     */
    private function run_processor(): void {
        (new processor())->process_courses();
    }

    /**
     * A course waits for the configured period and proceeds afterwards.
     *
     * @covers \tool_lifecycle\step\wait::process_course
     * @covers \tool_lifecycle\step\wait::process_waiting_course
     */
    public function test_waiting_and_proceeding(): void {
        $this->create_workflow(DAYSECS);
        $course = $this->getDataGenerator()->create_course();
        $process = process_manager::manually_trigger_process($course->id, $this->trigger->id);

        $before = time();
        $this->run_processor();
        $after = time();

        // The course waits in the step and the end of the waiting period is stored for the process.
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(1, $process->stepindex);
        $this->assertTrue((bool) $process->waiting);
        $waituntil = $this->get_wait_until($process);
        $this->assertGreaterThanOrEqual($before + DAYSECS, $waituntil);
        $this->assertLessThanOrEqual($after + DAYSECS, $waituntil);

        // Still waiting during the next run.
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(1, $process->stepindex);
        $this->assertTrue((bool) $process->waiting);

        // The waiting period is over: the course proceeds to the next step, which hides it in the next run.
        $this->set_wait_until($process, time() - 1);
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(2, $process->stepindex);
        $this->assertNull($this->get_wait_until($process));
        $this->run_processor();
        $this->assertFalse((bool) get_course($course->id)->visible);
    }

    /**
     * Changing the settings does not shift the end of the waiting period of courses which are already waiting.
     *
     * @covers \tool_lifecycle\step\wait::process_course
     * @covers \tool_lifecycle\step\wait::process_waiting_course
     */
    public function test_settings_change_does_not_affect_waiting_courses(): void {
        $this->create_workflow(DAYSECS);
        $course1 = $this->getDataGenerator()->create_course();
        $process1 = process_manager::manually_trigger_process($course1->id, $this->trigger->id);
        $this->run_processor();
        $process1 = process_manager::get_process_by_id($process1->id);
        $waituntil = $this->get_wait_until($process1);

        settings_manager::save_settings($this->step->id, settings_type::STEP, 'wait', ['duration' => 1]);
        $this->waitForSecond();
        $this->run_processor();

        // The course still waits until the end which was calculated when it entered the step.
        $process1 = process_manager::get_process_by_id($process1->id);
        $this->assertEquals(1, $process1->stepindex);
        $this->assertTrue((bool) $process1->waiting);
        $this->assertEquals($waituntil, $this->get_wait_until($process1));

        // A course entering the step afterwards uses the new setting.
        $course2 = $this->getDataGenerator()->create_course();
        $process2 = process_manager::manually_trigger_process($course2->id, $this->trigger->id);
        $now = time();
        $this->run_processor();
        $process2 = process_manager::get_process_by_id($process2->id);
        $this->assertGreaterThanOrEqual($now + 1, $this->get_wait_until($process2));
        $this->assertLessThanOrEqual(time() + 1, $this->get_wait_until($process2));
    }

    /**
     * If no end of the waiting period is stored, it is calculated from the time the course entered the step.
     *
     * @covers \tool_lifecycle\step\wait::process_waiting_course
     */
    public function test_missing_wait_until_falls_back_to_timestepchanged(): void {
        global $DB;
        $this->create_workflow(HOURSECS);
        $course = $this->getDataGenerator()->create_course();
        $process = process_manager::manually_trigger_process($course->id, $this->trigger->id);
        $this->run_processor();

        $process = process_manager::get_process_by_id($process->id);
        $DB->delete_records(wait::TABLE, ['courseid' => $course->id]);
        $DB->set_field('tool_lifecycle_process', 'timestepchanged', time() - 2 * HOURSECS, ['id' => $process->id]);

        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(2, $process->stepindex);
    }

    /**
     * The stored end of the waiting period survives a process being moved to the error table and back,
     * so shortening the waiting period in the meantime does not let the course proceed early.
     *
     * @covers \tool_lifecycle\step\wait::process_waiting_course
     */
    public function test_wait_until_survives_error_round_trip(): void {
        global $DB;
        $this->create_workflow(DAYSECS);
        $course = $this->getDataGenerator()->create_course();
        $process = process_manager::manually_trigger_process($course->id, $this->trigger->id);
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $waituntil = $this->get_wait_until($process);

        process_manager::insert_process_error($process, new \moodle_exception('error'));
        settings_manager::save_settings($this->step->id, settings_type::STEP, 'wait', ['duration' => 1]);
        $errorid = $DB->get_field('tool_lifecycle_proc_error', 'id', ['courseid' => $course->id], MUST_EXIST);
        process_manager::return_to_processtable_after_error($errorid);
        $process = process_manager::get_process_by_course_id($course->id);

        $this->assertEquals($waituntil, $this->get_wait_until($process));
        $this->waitForSecond();
        $this->run_processor();
        $process = process_manager::get_process_by_course_id($course->id);
        $this->assertEquals(1, $process->stepindex);
        $this->assertTrue((bool) $process->waiting);
        $this->assertEquals($waituntil, $this->get_wait_until($process));
    }

    /**
     * The waiting period starts when the course enters the step, even if the step is stopped at that time.
     *
     * @covers \tool_lifecycle\step\wait::process_course
     */
    public function test_waiting_period_starts_when_entering_stopped_step(): void {
        global $DB;
        $this->create_workflow(HOURSECS);
        $settings = ['status' => wait::STEPSTOPPED, 'duration' => HOURSECS];
        settings_manager::save_settings($this->step->id, settings_type::STEP, 'wait', $settings);
        $course = $this->getDataGenerator()->create_course();
        $process = process_manager::manually_trigger_process($course->id, $this->trigger->id);

        // The course enters the stopped step but is not processed.
        $this->expectOutputRegex('/not processed because step stopped/');
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(1, $process->stepindex);
        $this->assertNull($this->get_wait_until($process));

        // The step is reactivated after the waiting period has passed: the course proceeds at once.
        $DB->set_field('tool_lifecycle_process', 'timestepchanged', time() - 2 * HOURSECS, ['id' => $process->id]);
        $settings = ['status' => wait::STEPACTIVE, 'duration' => HOURSECS];
        settings_manager::save_settings($this->step->id, settings_type::STEP, 'wait', $settings);
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(2, $process->stepindex);
    }

    /**
     * Each instance of the step stores its own end of the waiting period.
     *
     * @covers \tool_lifecycle\step\wait::process_course
     */
    public function test_wait_until_is_stored_per_instance(): void {
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_lifecycle');
        $workflow = $generator->create_workflow([], []);
        $this->trigger = $generator->create_trigger('manual', 'manual', $workflow->id);
        $step1 = $generator->create_step('wait1', 'wait', $workflow->id);
        settings_manager::save_settings($step1->id, settings_type::STEP, 'wait', ['duration' => HOURSECS]);
        $step2 = $generator->create_step('wait2', 'wait', $workflow->id);
        settings_manager::save_settings($step2->id, settings_type::STEP, 'wait', ['duration' => DAYSECS]);
        workflow_manager::handle_action(action::WORKFLOW_ACTIVATE, $workflow->id);
        $course = $this->getDataGenerator()->create_course();
        $process = process_manager::manually_trigger_process($course->id, $this->trigger->id);
        $lib = new wait();

        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(1, $process->stepindex);
        $this->assertEquals($process->timestepchanged + HOURSECS, $lib->get_wait_until($course->id, $step1->id));
        $this->assertNull($lib->get_wait_until($course->id, $step2->id));

        // Waiting period of the first step is over: the course moves on and waits in the second step.
        $this->step = $step1;
        $this->set_wait_until($process, time() - 1);
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(2, $process->stepindex);
        $this->assertNull($lib->get_wait_until($course->id, $step1->id));
        $this->run_processor();
        $process = process_manager::get_process_by_id($process->id);
        $this->assertEquals(2, $process->stepindex);
        $this->assertEquals($process->timestepchanged + DAYSECS, $lib->get_wait_until($course->id, $step2->id));
    }

    /**
     * Rolling back or aborting a process removes the stored end of the waiting period.
     *
     * @covers \tool_lifecycle\step\wait::rollback_course
     * @covers \tool_lifecycle\step\wait::abort_course
     */
    public function test_rollback_and_abort_remove_wait_until(): void {
        $this->create_workflow(DAYSECS);
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        $process1 = process_manager::manually_trigger_process($course1->id, $this->trigger->id);
        $process2 = process_manager::manually_trigger_process($course2->id, $this->trigger->id);
        $this->run_processor();
        $process1 = process_manager::get_process_by_id($process1->id);
        $process2 = process_manager::get_process_by_id($process2->id);
        $this->assertNotNull($this->get_wait_until($process1));
        $this->assertNotNull($this->get_wait_until($process2));

        process_manager::rollback_process($process1);
        $this->assertNull($this->get_wait_until($process1));
        process_manager::abort_process($process2);
        $this->assertNull($this->get_wait_until($process2));
    }

    /**
     * Stored ends of deleted courses and removed step instances are cleaned up before processing.
     *
     * @covers \tool_lifecycle\step\wait::pre_processing_bulk_operation
     */
    public function test_pre_processing_removes_orphaned_rows(): void {
        global $DB;
        $this->create_workflow(DAYSECS);
        $course1 = $this->getDataGenerator()->create_course();
        $course2 = $this->getDataGenerator()->create_course();
        process_manager::manually_trigger_process($course1->id, $this->trigger->id);
        process_manager::manually_trigger_process($course2->id, $this->trigger->id);
        $this->run_processor();
        $this->assertEquals(2, $DB->count_records(wait::TABLE));

        // Orphaned rows: one of a deleted course, one of a step instance which no longer exists.
        $DB->insert_record(wait::TABLE, (object) ['courseid' => $course1->id, 'instanceid' => -1, 'waituntil' => time()]);
        delete_course($course2, false);

        (new wait())->pre_processing_bulk_operation();
        $this->assertEquals(1, $DB->count_records(wait::TABLE));
        $this->assertNotNull((new wait())->get_wait_until($course1->id, $this->step->id));
    }

    /**
     * Tests the validation of the settings form.
     *
     * @covers \tool_lifecycle\step\wait::extend_add_instance_form_validation
     */
    public function test_form_validation(): void {
        $lib = new wait();
        $error = [];
        $lib->extend_add_instance_form_validation($error, ['duration' => HOURSECS]);
        $this->assertEmpty($error);
        $lib->extend_add_instance_form_validation($error, ['duration' => 0]);
        $this->assertArrayHasKey('duration', $error);
    }

    /**
     * Tests the validation of settings on backup restore.
     *
     * @covers \tool_lifecycle\step\wait::ensure_validity
     */
    public function test_ensure_validity(): void {
        $lib = new wait();
        $this->assertEmpty($lib->ensure_validity(['duration' => 60]));
        $this->assertNotEmpty($lib->ensure_validity(['duration' => 0]));
        $this->assertNotEmpty($lib->ensure_validity([]));
    }
}
