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
 * Unit tests for the lifecyclestep_info.
 *
 * @package    lifecyclestep_info
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace lifecyclestep_info;

use tool_lifecycle\local\manager\interaction_manager;
use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\manager\workflow_manager;
use tool_lifecycle\local\response\step_response;
use tool_lifecycle\settings_type;
use tool_lifecycle\step\info;
use tool_lifecycle\task\lifecycle_task;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/admin/tool/lifecycle/tests/generator/lib.php');
require_once($CFG->dirroot . '/admin/tool/lifecycle/step/info/lib.php');

/**
 * Unit tests for the lifecyclestep_info lib.php.
 *
 * @package    lifecyclestep_info
 * @category   test
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lib_test extends \advanced_testcase {
    /** @var \tool_lifecycle\local\entity\trigger_subplugin manual trigger of the test workflow */
    private $trigger;

    /** @var \tool_lifecycle\local\entity\step_subplugin info step of the test workflow */
    private $step;

    /**
     * Creates a manually triggered workflow which only consists of an info step.
     */
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $generator = $this->getDataGenerator()->get_plugin_generator('tool_lifecycle');
        $workflow = $generator->create_workflow([], []);
        $this->trigger = $generator->create_trigger('manual', 'manual', $workflow->id);
        $this->step = $generator->create_step('info', 'info', $workflow->id);
        settings_manager::save_settings($this->step->id, settings_type::STEP, 'info', [
            'status' => info::STEPACTIVE,
            'subject' => 'Info for ##firstname##: ##shortcourses##',
            'content' => "Hello ##firstname## ##lastname##\n##courses##\nLink: ##link##",
            'contenthtml' => '<p>Hello ##firstname##</p><p>##courses-html##</p><p>##link-html##</p>',
        ]);
        workflow_manager::activate_workflow($workflow->id);
    }

    /**
     * Starts the workflow for the given courses and runs the lifecycle task.
     *
     * @param \stdClass[] $courses courses to start the workflow for.
     * @return \core\message\message[]|\stdClass[] sent emails
     */
    private function run_workflow(array $courses): array {
        foreach ($courses as $course) {
            process_manager::manually_trigger_process($course->id, $this->trigger->id);
        }
        $sink = $this->redirectEmails();
        ob_start();
        (new lifecycle_task())->execute();
        ob_end_clean();
        $messages = $sink->get_messages();
        $sink->close();
        return $messages;
    }

    /**
     * Tests that the info step queues the teachers only and proceeds immediately.
     *
     * @covers \tool_lifecycle\step\email_base::process_course
     */
    public function test_process_course_proceeds_without_waiting(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->getDataGenerator()->create_and_enrol($course, 'student');

        $result = (new info())->process_course(1, $this->step->id, $course);

        $this->assertEquals(step_response::proceed(), $result);
        $queue = $DB->get_records('lifecyclestep_info', ['instanceid' => $this->step->id]);
        $this->assertCount(1, $queue);
        $this->assertEquals($teacher->id, reset($queue)->touser);
        $this->assertFalse(interaction_manager::interaction_available('info'));
    }

    /**
     * Tests that the email is sent to the teacher, but not to the student, and that the workflow ends.
     *
     * @covers \tool_lifecycle\step\email_base::post_processing_bulk_operation
     * @covers \tool_lifecycle\step\email_base::replace_placeholders
     */
    public function test_email_is_sent_to_users_with_capability(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Course One', 'shortname' => 'C1']);
        $teacher = $this->getDataGenerator()->create_and_enrol(
            $course,
            'editingteacher',
            ['firstname' => 'Jane', 'lastname' => 'Doe']
        );
        $this->getDataGenerator()->create_and_enrol($course, 'student');

        $messages = $this->run_workflow([$course]);

        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertEquals($teacher->email, $message->to);
        $this->assertEquals('Info for Jane: C1', $message->subject);
        $this->assertStringContainsString('Hello Jane Doe', $message->body);
        $this->assertStringContainsString('Course One', $message->body);
        // The info step has no interaction page, so the link placeholder is not replaced.
        $this->assertStringContainsString('##link##', $message->body);
        $this->assertStringNotContainsString('admin/tool/lifecycle/view.php', $message->body);

        // The queue is empty and the process has finished, since the info step never waits.
        $this->assertEquals(0, $DB->count_records('lifecyclestep_info'));
        $this->assertEquals(0, $DB->count_records('tool_lifecycle_process', ['courseid' => $course->id]));
    }

    /**
     * Tests that a teacher of several courses receives only one email listing all courses.
     *
     * @covers \tool_lifecycle\step\email_base::post_processing_bulk_operation
     */
    public function test_one_email_per_user_for_several_courses(): void {
        $course1 = $this->getDataGenerator()->create_course(['shortname' => 'C1']);
        $course2 = $this->getDataGenerator()->create_course(['shortname' => 'C2']);
        $teacher = $this->getDataGenerator()->create_and_enrol($course1, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $course2->id, 'editingteacher');

        $messages = $this->run_workflow([$course1, $course2]);

        $this->assertCount(1, $messages);
        $message = reset($messages);
        $this->assertStringContainsString('C1', $message->subject);
        $this->assertStringContainsString('C2', $message->subject);
    }

    /**
     * Tests that no email is sent if nobody in the course has the capability, and the workflow still ends.
     *
     * @covers \tool_lifecycle\step\email_base::process_course
     * @covers \tool_lifecycle\step\email_base::post_processing_bulk_operation
     */
    public function test_no_email_without_capability(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'student');

        $messages = $this->run_workflow([$course]);

        $this->assertCount(0, $messages);
        $this->assertEquals(0, $DB->count_records('tool_lifecycle_process', ['courseid' => $course->id]));
    }

    /**
     * Tests that sent emails are logged in the notified table if logging is enabled.
     *
     * @covers \tool_lifecycle\step\email_base::post_processing_bulk_operation
     */
    public function test_sent_email_is_logged(): void {
        global $DB;
        set_config('logreceivedmails', 1, 'tool_lifecycle');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->run_workflow([$course]);

        $this->assertTrue($DB->record_exists(
            'lifecyclestep_info_notified',
            ['userid' => $teacher->id, 'courseid' => $course->id]
        ));
        $this->assertEquals(0, $DB->count_records('lifecyclestep_email_notified'));
    }

    /**
     * Tests that nothing is logged if logging is disabled.
     *
     * @covers \tool_lifecycle\step\email_base::post_processing_bulk_operation
     */
    public function test_sent_email_is_not_logged_by_default(): void {
        global $DB;
        set_config('logreceivedmails', 0, 'tool_lifecycle');
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->run_workflow([$course]);

        $this->assertEquals(0, $DB->count_records('lifecyclestep_info_notified'));
    }

    /**
     * Tests the placeholders and that the link placeholders are not replaced.
     *
     * @covers \tool_lifecycle\step\email_base::replace_placeholders
     */
    public function test_replace_placeholders(): void {
        $user = $this->getDataGenerator()->create_user(['firstname' => 'Jane', 'lastname' => 'Doe']);
        $course1 = $this->getDataGenerator()->create_course(['fullname' => 'Course 1', 'shortname' => 'C1']);
        $course2 = $this->getDataGenerator()->create_course(['fullname' => 'Course 2', 'shortname' => 'C2']);

        $response = (new info())->replace_placeholders(
            [
                "##firstname##\n##lastname##\n##courses##\n##shortcourses##\n##link##",
                "##courses-html##<br>##shortcourses-html##<br>##link-html##",
            ],
            $user,
            [(object) ['courseid' => $course1->id], (object) ['courseid' => $course2->id]]
        );

        $this->assertEquals([
            "Jane\nDoe\nCourse 1\r\nCourse 2\nC1\r\nC2\n##link##",
            "Course 1<br>Course 2<br>C1<br>C2<br>##link-html##",
        ], $response);
    }

    /**
     * Tests that the info step has no response timeout setting.
     *
     * @covers \tool_lifecycle\step\email_base::instance_settings
     */
    public function test_instance_settings_without_responsetimeout(): void {
        $names = array_map(fn($setting) => $setting->name, (new info())->instance_settings());
        $this->assertEquals(['status', 'subject', 'content', 'contenthtml'], $names);
    }
}
