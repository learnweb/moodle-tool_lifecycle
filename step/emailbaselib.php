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
 * Base class for step subplugins sending out emails to the teacher.
 * @package tool_lifecycle
 * @copyright  2017 Tobias Reischmann WWU
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_lifecycle\step;

use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\response\step_response;
use tool_lifecycle\local\manager\step_manager;
use tool_lifecycle\settings_type;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/lib.php');

/**
 * Base class for step subplugins sending out emails to the teacher.
 *
 * The mail queue table is named like the component of the subplugin (e.g. lifecyclestep_email),
 * the log of sent mails is the same table name with the suffix _notified.
 * @package tool_lifecycle
 * @copyright  2017 Tobias Reischmann WWU
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class email_base extends libbase {
    /**
     * Returns whether the step offers an opt-out to the recipients.
     * With opt-out, the step waits for the response timeout and the mail templates may contain a link
     * to the interaction page. Without opt-out, the step proceeds immediately.
     * @return bool
     */
    abstract protected function has_optout(): bool;

    /**
     * Returns the capability a user needs in the course to receive the email.
     * @return string capability name
     */
    abstract protected function get_receive_capability(): string;

    /**
     * Returns the component of the subplugin, which is also the name of the mail queue table.
     * @return string
     */
    protected function get_component(): string {
        return 'lifecyclestep_' . $this->get_subpluginname();
    }

    /**
     * Processes the course and returns a response.
     * The response tells either
     *  - that the subplugin is finished processing.
     *  - that the subplugin is not yet finished processing.
     *  - that a rollback for this course is necessary.
     * @param int $processid of the respective process.
     * @param int $instanceid of the step instance.
     * @param object $course to be processed.
     * @return step_response
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function process_course($processid, $instanceid, $course) {
        global $DB;
        $coursecontext = \context_course::instance($course->id);
        $userstobeinformed = get_enrolled_users(
            $coursecontext,
            $this->get_receive_capability(),
            0,
            'u.id',
            null,
            null,
            null,
            true
        );
        foreach ($userstobeinformed as $user) {
            $record = new \stdClass();
            $record->touser = $user->id;
            $record->courseid = $course->id;
            $record->instanceid = $instanceid;
            $DB->insert_record($this->get_component(), $record);
        }
        if (!$this->has_optout()) {
            // Without opt-out there is nothing to wait for.
            return step_response::proceed();
        }
        return step_response::waiting();
    }

    /**
     * Processes the course in status waiting and returns a response.
     * The response tells either
     *  - that the subplugin is finished processing.
     *  - that the subplugin is not yet finished processing.
     *  - that a rollback for this course is necessary.
     * @param int $processid of the respective process.
     * @param int $instanceid of the step instance.
     * @param object $course to be processed.
     * @return step_response
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function process_waiting_course($processid, $instanceid, $course) {
        // When time runs up and no one wants to keep the course, then proceed.
        $process = process_manager::get_process_by_id($processid);
        if (
            null !== $process && $process->timestepchanged < time() - settings_manager::get_settings(
                $instanceid,
                settings_type::STEP
            )['responsetimeout']
        ) {
            return step_response::proceed();
        }
        return step_response::waiting();
    }

    /**
     * Send emails to all teachers, but only one mail per teacher.
     */
    public function post_processing_bulk_operation() {
        global $DB, $PAGE;
        $queuetable = $this->get_component();
        /* Sending emails for deleted courses has never worked. We therefore fix this bug by removing entries for
           deleted courses from the step email table. */
        $DB->delete_records_select(
            $queuetable,
            'courseid NOT IN (SELECT id FROM {course})'
        );
        $stepinstances = step_manager::get_step_instances_by_subpluginname($this->get_subpluginname());
        foreach ($stepinstances as $step) {
            $settings = settings_manager::get_settings($step->id, settings_type::STEP);
            // Set system context, since format_text needs a context.
            $PAGE->set_context(\context_system::instance());
            // Format the raw string in the DB to FORMAT_HTML.
            $settings['contenthtml'] = format_text($settings['contenthtml'], FORMAT_HTML);

            $userstobeinformed = $DB->get_records(
                $queuetable,
                ['instanceid' => $step->id],
                '',
                'distinct touser'
            );
            foreach ($userstobeinformed as $userrecord) {
                $user = \core_user::get_user($userrecord->touser);
                $transaction = $DB->start_delegated_transaction();
                $mailentries = $DB->get_records(
                    $queuetable,
                    ['instanceid' => $step->id,
                    'touser' => $user->id,
                    ]
                );
                $parsedsettings = $this->replace_placeholders($settings, $user, $mailentries);
                $subject = $parsedsettings['subject'];
                $content = $parsedsettings['content'];
                $contenthtml = $parsedsettings['contenthtml'];
                $success = email_to_user($user, \core_user::get_noreply_user(), $subject, $content, $contenthtml);
                if (!$success) {
                    mtrace("E-mail to user {$user->id} failed.");
                }
                $dblogging = get_config('tool_lifecycle', 'logreceivedmails');
                if ($dblogging && $success) {
                    // Insert user id and course id in table tool_lifecycle_user_notified.
                    $record = new \stdClass();
                    $record->userid = $user->id;
                    $record->timemailsent = time();
                    foreach ($mailentries as $entry) {
                        $record->courseid = $entry->courseid;
                        $DB->insert_record($queuetable . '_notified', $record);
                    }
                }
                $DB->delete_records(
                    $queuetable,
                    ['instanceid' => $step->id, 'touser' => $user->id]
                );
                $transaction->allow_commit();
            }
        }
    }

    /**
     * Replaces certain placeholders within the mail template.
     * @param string[] $strings array of mail templates.
     * @param \stdClass $user User object.
     * @param array[] $mailentries Array consisting of course entries from the database.
     * @return string[] array of mail text.
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public function replace_placeholders($strings, $user, $mailentries) {
        global $CFG;

        $patterns = [];
        $replacements = [];

        // Replaces firstname of the user.
        $patterns[] = '##firstname##';
        $replacements[] = $user->firstname;

        // Replaces lastname of the user.
        $patterns[] = '##lastname##';
        $replacements[] = $user->lastname;

        // Replace link to interaction page (only steps with opt-out have an interaction page).
        if ($this->has_optout()) {
            $interactionlink = new \moodle_url('admin/tool/lifecycle/view.php');
            $url = $CFG->wwwroot . '/' . $interactionlink->out();
            $patterns[] = '##link##';
            $replacements[] = $url;

            // Replace html link to interaction page.
            $patterns[] = '##link-html##';
            $replacements[] = \html_writer::link($url, $url);
        }

        $courses = [];
        foreach ($mailentries as $entry) {
            $courses[] = get_course($entry->courseid);
        }

        // Replace courses list.
        $coursesstrings = [];
        $coursesstringshtml = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            $coursesstrings[] = $course->fullname;
            $coursesstringshtml[] = format_string($course->fullname, true, ['context' => $context]);
        }
        $patterns[] = '##courses##';
        $replacements[] = join("\r\n", $coursesstrings);
        $patterns[] = '##courses-html##';
        $replacements[] = join("<br>", $coursesstringshtml);

        // Replace courses table (same columns as the first three of the table on view.php).
        $patterns[] = '##courses-table##';
        $replacements[] = (new \lifecyclestep_email\courses_table())->render(array_column($courses, 'id'));

        // Replace short courses list.
        $coursesstrings = [];
        $coursesstringshtml = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            $coursesstrings[] = $course->shortname;
            $coursesstringshtml[] = format_string($course->shortname, true, ['context' => $context]);
        }
        $patterns[] = '##shortcourses##';
        $replacements[] = join("\r\n", $coursesstrings);
        $patterns[] = '##shortcourses-html##';
        $replacements[] = join("<br>", $coursesstringshtml);

        return str_ireplace($patterns, $replacements, $strings);
    }

    /**
     * Defines which settings each instance of the subplugin offers for the user to define.
     * @return instance_setting[] containing settings keys and PARAM_TYPES
     */
    public function instance_settings() {
        $settings = [
            new instance_setting('status', PARAM_INT, true),
        ];
        if ($this->has_optout()) {
            $settings[] = new instance_setting('responsetimeout', PARAM_INT, false);
        }
        $settings[] = new instance_setting('subject', PARAM_TEXT, true);
        $settings[] = new instance_setting('content', PARAM_RAW, true);
        $settings[] = new instance_setting('contenthtml', PARAM_RAW, true);
        return $settings;
    }

    /**
     * This method can be overriden, to add form elements to the form_step_instance.
     * It is called in definition().
     * @param \MoodleQuickForm $mform
     * @throws \coding_exception
     */
    public function extend_add_instance_form_definition($mform) {
        $component = $this->get_component();
        $elementname = 'status';
        $options = [
            self::STEPACTIVE => get_string('active', 'tool_lifecycle'),
            self::STEPSTOPPED => get_string('stopped', 'tool_lifecycle'),
        ];
        $mform->addElement('select', $elementname, get_string('status', 'tool_lifecycle'), $options);
        $mform->addHelpButton($elementname, 'stopped', 'tool_lifecycle');
        $mform->setType($elementname, PARAM_INT);
        $mform->setDefault($elementname, self::STEPACTIVE);
        if ($this->has_optout()) {
            $elementname = 'responsetimeout';
            $mform->addElement('duration', $elementname, get_string('email_responsetimeout', $component));
            $mform->setType($elementname, PARAM_INT);
        }
        $elementname = 'subject';
        $mform->addElement('text', $elementname, get_string('email_subject', $component), ['size' => '80']);
        $mform->addHelpButton($elementname, 'email_subject', $component);
        $mform->setType($elementname, PARAM_TEXT);

        $elementname = 'content';
        $mform->addElement('textarea', $elementname, get_string('email_content', $component));
        $mform->addHelpButton($elementname, 'email_content', $component);
        $mform->setType($elementname, PARAM_TEXT);

        $elementname = 'contenthtml';
        $mform->addElement('editor', $elementname, get_string('email_content_html', $component));
        $mform->addHelpButton($elementname, 'email_content_html', $component);
        $mform->setType($elementname, PARAM_RAW);
    }

    /**
     * This method can be overriden, to set default values to the form_step_instance.
     * It is called in definition_after_data().
     * @param \MoodleQuickForm $mform
     * @param array $settings array containing the settings from the db.
     */
    public function extend_add_instance_form_definition_after_data($mform, $settings) {
        $mform->setDefault(
            'contenthtml',
            ['text' => isset($settings['contenthtml']) ? $settings['contenthtml'] : '', 'format' => FORMAT_HTML]
        );
    }

    /**
     * Returns the string of the specific icon for this trigger.
     * @return string icon string
     */
    public function get_icon() {
        return 'i/email';
    }

    /**
     * Returns if this step type is stoppable.
     * @return bool
     */
    public function is_stoppable() {
        return true;
    }
}
