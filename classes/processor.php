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
 * Offers functionality to trigger, process and finish lifecycle processes.
 *
 * @package tool_lifecycle
 * @copyright  2025 Thomas Niedermaier University Münster
 * @copyright  2017 Tobias Reischmann WWU
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.NamingConventions.ValidVariableName.VariableNameLowerCase

namespace tool_lifecycle;

use core_date;
use tool_lifecycle\event\process_rollback;
use tool_lifecycle\local\entity\trigger_subplugin;
use tool_lifecycle\event\process_triggered;
use tool_lifecycle\local\entity\workflow;
use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\manager\step_manager;
use tool_lifecycle\local\manager\trigger_manager;
use tool_lifecycle\local\manager\lib_manager;
use tool_lifecycle\local\manager\workflow_manager;
use tool_lifecycle\local\manager\delayed_courses_manager;
use tool_lifecycle\local\response\step_interactive_response;
use tool_lifecycle\local\response\step_response;
use tool_lifecycle\local\response\trigger_response;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../locallib.php');

/**
 * Offers functionality to trigger, process and finish lifecycle processes.
 *
 * @package tool_lifecycle
 * @copyright  2017 Tobias Reischmann WWU
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class processor {
    /**
     * Processes the trigger plugins for all relevant courses.
     * @param int $wfid Id of the current workflow
     */
    public function call_trigger($wfid = null) {
        global $FULLSCRIPT, $USER;

        $automatictest = (defined('PHPUNIT_TEST') && PHPUNIT_TEST) ||
            defined('BEHAT_SITE_RUNNING');

        $eol = "\n";
        // HTML end of line if called by run-command of workflowoverview.
        if ($run = str_contains($FULLSCRIPT ?? '', 'run.php')) {
            $eol = "<br>";
        }

        // Only active workflows that are not manual workflows.
        $activeworkflows = workflow_manager::get_active_automatic_workflows();

        // Print debug message if this is not a behat test.
        if (!$automatictest) {
            if (!$wfid) {
                mtrace(get_string('active_automatic_workflows_heading', 'tool_lifecycle') .
                    ": " . count($activeworkflows), $eol);
            }
        }

        // Walk through the active workflows.
        foreach ($activeworkflows as $workflow) {
            if ($wfid && $wfid != $workflow->id) {
                continue;
            }

            $countcourses = 0;
            $counttriggered = 0;
            $countexcluded = 0;
            $exclude = [];

            // Print debug message if this is not a behat test.
            if (!$automatictest) {
                mtrace(
                    'Calling triggers for workflow "' . $workflow->title . '" ' .
                    userdate(time(), get_string('strftimedatetimeaccurate'), core_date::get_user_timezone($USER)),
                    $eol
                );
            }

            // Get workflow triggers and settings.
            $triggers = trigger_manager::get_triggers_for_workflow($workflow->id);
            foreach ($triggers as $trigger) {
                // Check if plugin dependencies are met.
                if ($trigger->subpluginname == 'customfieldsemester') {
                    if (lifecycle_is_plugin_installed('semester', 'customfield') === false) {
                        if ($run) {
                            $a = new \stdClass();
                            $a->lifecyclesubplugin = $trigger->subpluginname;
                            $a->plugin = "customfieldsemester";
                            mtrace(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                                get_string('plugindependencynotmet', 'tool_lifecycle', $a), $eol);
                        }
                        continue 2;
                    }
                } else if ($trigger->subpluginname == 'semindependent') {
                    $nosemester =
                        settings_manager::get_settings($trigger->id, settings_type::TRIGGER)['nosemester'] ?? false;
                    if ($nosemester) {
                        if (lifecycle_is_plugin_installed('semester', 'customfield') === false) {
                            if ($run) {
                                $a = new \stdClass();
                                $a->lifecyclesubplugin = $trigger->subpluginname;
                                $a->plugin = "customfieldsemester";
                                mtrace(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                                    get_string('plugindependencynotmet', 'tool_lifecycle', $a), $eol);
                            }
                            continue 2;
                        }
                    }
                }
            }

            // Get recordset of triggered courses.
            $recordset = $this->get_course_recordset($triggers);
            foreach ($triggers as $trigger) {
                lib_manager::get_automatic_trigger_lib($trigger->subpluginname)->after_cron_selection($trigger->id);
            }
            // Compute max number of courses to be processed by this cron run.
            $maxprocesses = PHP_INT_MAX;
            if ($workflow->triggeredpercron) {
                $maxprocesses = $workflow->triggeredpercron;
            }
            if ($workflow->triggeredperday) {
                $processestoday = process_manager::count_processes_by_workflow_created_today($workflow->id);
                $maxprocesses = min($workflow->triggeredperday - $processestoday, $maxprocesses);
            }
            // Walk through the course list.
            while ($recordset->valid() && ($maxprocesses > $counttriggered)) {
                $course = $recordset->current();
                $countcourses++;
                // Check trigger by trigger if the course is to be triggered or not.
                foreach ($triggers as $trigger) {
                    $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
                    $response = $lib->check_course($course, $trigger->id);
                    if ($response == trigger_response::next()) {
                        if ($run) {
                            mtrace("Course next: $course->id", $eol);
                        }
                        $recordset->next();
                        continue 2;
                    }
                    if ($response == trigger_response::exclude()) {
                        array_push($exclude, $course->id);
                        $countexcluded++;
                        if ($run) {
                            mtrace("Course exclude: $course->id", $eol);
                        }
                        $recordset->next();
                        continue 2;
                    }
                }
                // If all trigger instances agree that they want to trigger a process we do so.
                $process = process_manager::create_process($course->id, $workflow->id);
                process_triggered::event_from_process($process)->trigger();
                $counttriggered++;
                if ($run) {
                    mtrace("Course triggered: $course->id", $eol);
                }
                $recordset->next();
            }
            // Final debug messages if this is not a behat test.
            if (!$automatictest) {
                mtrace("   $countcourses courses processed.", $eol);
                mtrace("   $counttriggered courses triggered.", $eol);
                mtrace("   $countexcluded courses excluded.", $eol);
            }
        }
    }

    /**
     * Calls the process_course() method of each step submodule currently responsible for a given course.
     * @param int $wfid Id of the current workflow
     */
    public function process_courses($wfid = null) {
        global $FULLSCRIPT, $CFG;

        /* Fix 'delete & backup (other) course aftwerwards' error, which is created by moodle core issue
           MDL-65228 (https://tracker.moodle.org/browse/MDL-65228) */
        if (
            is_object($CFG) && property_exists($CFG, "forced_plugin_settings")
            && is_array($CFG->forced_plugin_settings) && array_key_exists("backup", $CFG->forced_plugin_settings)
            && !is_array($CFG->forced_plugin_settings["backup"])
        ) {
            $CFG->forced_plugin_settings["backup"] = [];
        }

        $eol = "\n";
        // HTML end of line if called by run-command of workflowoverview.
        if ($run = str_contains($FULLSCRIPT ?? '', 'run.php')) {
            $eol = "<br>";
        }
        $automatictest = (defined('PHPUNIT_TEST') && PHPUNIT_TEST) ||
            defined('BEHAT_SITE_RUNNING');

        if (!$automatictest) {
            if ($wfid) {
                $workflow = workflow_manager::get_workflow($wfid);
                $a = $workflow->title;
                mtrace(get_string('lifecycle_task_wf', 'tool_lifecycle', $a), $eol);
            } else {
                mtrace(get_string('lifecycle_task_all', 'tool_lifecycle'), $eol);
            }
        }
        $coursesprocessed = 0;
        $coursesprocesserrors = 0;

        foreach (process_manager::get_processes($wfid) as $process) {
            while (true) {
                $course = get_course($process->courseid);

                if ($process->stepindex == 0) {
                    if (!process_manager::proceed_process($process)) {
                        // Happens for a workflow with no step.
                        delayed_courses_manager::set_course_delayed_for_workflow(
                            $course->id,
                            false,
                            $process->workflowid
                        );
                        break;
                    }
                }

                $step = step_manager::get_step_instance_by_workflow_index($process->workflowid, $process->stepindex);
                if ($lib = lib_manager::get_step_lib($step->subpluginname)) {
                    if ($lib->is_stoppable()) {
                        $stepsettings = settings_manager::get_settings($step->id, settings_type::STEP);
                        if (isset($stepsettings['status']) && $stepsettings['status'] == $lib::STEPSTOPPED) {
                            mtrace("Course $course->id not processed because step stopped: $step->instancename", $eol);
                            break;
                        }
                    }
                }
                try {
                    if ($process->waiting) {
                        $result = $lib->process_waiting_course($process->id, $step->id, $course);
                    } else {
                        $result = $lib->process_course($process->id, $step->id, $course);
                    }
                    $coursesprocessed++;
                } catch (\Exception $e) {
                    try {
                        process_manager::insert_process_error($process, $e);
                    } catch (\Exception $e) {
                        mtrace($e->getMessage(), $e);
                    }
                    $coursesprocesserrors++;
                    break;
                }
                if ($result == step_response::waiting()) {
                    process_manager::set_process_waiting($process);
                    if ($run) {
                        mtrace("Course processed: $course->id - Result: Waiting", $eol);
                    }
                    break;
                } else if ($result == step_response::proceed()) {
                    if (!process_manager::proceed_process($process)) {
                        delayed_courses_manager::set_course_delayed_for_workflow(
                            $course->id,
                            false,
                            $process->workflowid
                        );
                    }
                    if ($run) {
                        mtrace("Course processed: $course->id - Result: Proceed", $eol);
                    }
                    break;
                } else if ($result == step_response::rollback()) {
                    delayed_courses_manager::set_course_delayed_for_workflow(
                        $course->id,
                        true,
                        $process->workflowid
                    );
                    process_manager::rollback_process($process);
                    if ($run) {
                        mtrace("Course processed: $course->id - Result: Rollback", $eol);
                    }
                    break;
                } else {
                    throw new \moodle_exception('Return code \'' . var_dump($result) . '\' is not allowed!');
                }
            }
        }
        if (!$automatictest) {
            mtrace("   $coursesprocessed courses processed.", $eol);
            mtrace("   $coursesprocesserrors " . get_string('errors', 'search') . ".", $eol);
        }
    }

    /**
     * In case we are in an interactive environment, the user is lead through the interactive interfaces
     * of multiple steps, this function cares for a redirection and processing through these steps until we reach a
     * no longer interactive state of the workflow.
     *
     * @param int $processid ID of the process
     * @return boolean if true, interaction finished.
     *      If false, the current step is still processing and cares for displaying the view.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function process_course_interactive($processid) {
        $process = process_manager::get_process_by_id($processid);
        if ($step = step_manager::get_step_instance_by_workflow_index($process->workflowid, $process->stepindex)) {
            $lib = lib_manager::get_step_lib($step->subpluginname);
            if ($lib->is_stoppable()) {
                $stepsettings = settings_manager::get_settings($step->id, settings_type::STEP);
                if (isset($stepsettings['status']) && $stepsettings['status'] == $lib::STEPSTOPPED) {
                    return true;
                }
            }
        }
        $nextstep = step_manager::get_step_instance_by_workflow_index($process->workflowid, $process->stepindex + 1);
        // If there is no next step, then proceed, which will delete/finish the process.
        if (!$nextstep) {
            delayed_courses_manager::set_course_delayed_for_workflow($process->courseid, false, $process->workflowid);
            process_manager::proceed_process($process);
            return true;
        }
        if ($interactionlib = lib_manager::get_step_interactionlib($nextstep->subpluginname)) {
            // Actually proceed to the next step.
            process_manager::proceed_process($process);
            $response = $interactionlib->handle_interaction($process, $nextstep);
            switch ($response) {
                case step_interactive_response::still_processing():
                    return false;
                case step_interactive_response::no_action():
                    break;
                case step_interactive_response::proceed():
                    // In case of proceed, call recursively.
                    return $this->process_course_interactive($processid);
                case step_interactive_response::rollback():
                    delayed_courses_manager::set_course_delayed_for_workflow($process->courseid, true, $process->workflowid);
                    process_manager::rollback_process($process);
                    break;
            }
            return true;
        }
        return true;
    }

    /**
     * Returns a record set with all relevant courses for a list of automatic triggers.
     * Relevant means that there is currently no lifecycle process running for this course.
     * @param trigger_subplugin[] $triggers List of triggers, which will be asked for additional where requirements.
     * @param bool $nositecourse is the site course to be excluded or not.
     * @param bool $forcounting
     * @return \moodle_recordset with relevant courses.
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_course_recordset($triggers, $nositecourse = true, $forcounting = false) {
        global $DB, $SESSION;

        $where = " TRUE ";
        $whereparams = [];
        $workflow = false;
        foreach ($triggers as $trigger) {
            if (!$workflow) {
                $workflow = workflow_manager::get_workflow($trigger->workflowid);
                $andor = ($workflow->andor ?? 0) == 0 ? 'AND' : 'OR';
                $where = $andor == 'AND' ? 'true ' : 'false ';
            }
            $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
            // Exclude specificdate trigger when counting.
            if (!($forcounting && $lib->default_response() == trigger_response::triggertime())) {
                [$sql, $params] = $lib->get_course_recordset_where($trigger->id);
                $sql = preg_replace("/{course}/", "c", $sql, 1);
                if (!empty($sql)) {
                    $where .= " $andor " . $sql;
                    $whereparams = array_merge($whereparams, $params);
                }
            }
        }

        if ($forcounting) {
            // We include delayed courses here anyway, so we only take the site course into account.
            if ($nositecourse) {
                $where = "($where) AND c.id <> 1 ";
            }
            // Get course hasprocess and delay with the sql.
            $sql = "SELECT c.id,
                    COALESCE(p.courseid, pe.courseid, 0) as hasprocess,
                    COALESCE(po.workflowid, peo.workflowid, 0) as hasotherwfprocess,
                    CASE
                        WHEN COALESCE(d.delayeduntil, 0) > COALESCE(dw.delayeduntil, 0) THEN d.delayeduntil
                        WHEN COALESCE(d.delayeduntil, 0) < COALESCE(dw.delayeduntil, 0) THEN dw.delayeduntil
                        ELSE 0
                    END as delaycourse
                    FROM {course} c
                    LEFT JOIN {tool_lifecycle_process} p ON c.id = p.courseid AND p.workflowid = $workflow->id
                    LEFT JOIN {tool_lifecycle_proc_error} pe ON c.id = pe.courseid AND pe.workflowid = $workflow->id
                    LEFT JOIN {tool_lifecycle_process} po ON c.id = po.courseid AND po.workflowid <> $workflow->id
                    LEFT JOIN {tool_lifecycle_proc_error} peo ON c.id = peo.courseid AND peo.workflowid <> $workflow->id
                    LEFT JOIN {tool_lifecycle_delayed} d ON c.id = d.courseid
                    LEFT JOIN {tool_lifecycle_delayed_workf} dw ON
                        c.id = dw.courseid AND dw.workflowid = $workflow->id";
            $sql .= " WHERE $where ";
        } else {
            if ($workflow) {
                if (!$workflow->includesitecourse) {
                    $where = "($where) AND c.id <> 1 ";
                }
                if (!$workflow->includedelayedcourses) {
                    $where = "($where) AND NOT c.id in (select courseid FROM {tool_lifecycle_delayed_workf}
                WHERE delayeduntil > :time1 AND workflowid = :workflowid)
                AND NOT c.id in (select courseid FROM {tool_lifecycle_delayed} WHERE delayeduntil > :time2) ";
                    $inparams = ['time1' => time(), 'time2' => time(), 'workflowid' => $workflow->id];
                    $whereparams = array_merge($whereparams, $inparams);
                }
            }
            // Get only courses which are not part of an existing process.
            $sql = "SELECT c.id from {course} c
                    LEFT JOIN {tool_lifecycle_process} p ON c.id = p.courseid
                    LEFT JOIN {tool_lifecycle_proc_error} pe ON c.id = pe.courseid
                    WHERE p.courseid is null AND pe.courseid IS NULL AND " . $where;
        }
        $debugsql = $sql;
        foreach ($whereparams as $key => $value) {
            $debugsql = str_replace(":" . $key, $value, $debugsql);
        }
        $SESSION->debugprocesssql = $debugsql;

        return $DB->get_recordset_sql($sql, $whereparams);
    }

    /**
     * Returns the number of courses for a trigger for counting.
     * Relevant means that there is currently no lifecycle process running for this course.
     * Triggered courses: Courses triggered by the SQL regarding the delayed courses configuration of workflow
     * New courses: The number of triggered courses that are not already part of the workflow process
     * Delayed courses: Triggered courses which are in a delay (for workflow or at system level)
     * @param object $trigger trigger, which will be asked for additional where requirements.
     * @return array[$triggered, $new, $delayed] number of triggered, new, delayed courses
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_triggercourses_forcounting($trigger) {
        global $DB;

        $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
        // Get SQL for this trigger.
        [$where, $whereparams] = $lib->get_course_recordset_where($trigger->id);
        $where = str_replace("{course}", "c", $where);

        // TODO: Find a better way to distinguish between an exclude-option-SQL and the NOT clause in an include-SQL!
        $exclude = settings_manager::get_settings($trigger->id, settings_type::TRIGGER)['exclude'] ?? false;
        // If exclude option active: We just want the triggered courses here, no matter of including or excluding.
        if ($exclude) {
            $where = str_replace(" <> ", " = ", str_replace(" NOT ", " ", $where));
        }

        // Now get all the courses triggered by this trigger.
        $sql = 'SELECT c.id from {course} c WHERE ' . $where;
        $triggercoursesall = $DB->get_fieldset_sql($sql, $whereparams);

        // Get number of delayed courses which would be triggered by this trigger.
        $workflow = workflow_manager::get_workflow($trigger->workflowid);
        if ($workflow->includedelayedcourses) {
            $delayed = [];
        } else {
            $delayed = array_merge(
                delayed_courses_manager::get_delayed_courses_for_workflow($workflow->id),
                delayed_courses_manager::get_globally_delayed_courses()
            );
        }
        $delayedcourses = count(array_intersect($triggercoursesall, $delayed));

        // Exclude delayed courses and site-course according to the workflow settings.
        if (!$workflow->includesitecourse) {
            $where .= " AND c.id <> 1 ";
        }
        if (!$workflow->includedelayedcourses) {
            $where .= " AND NOT c.id in (select courseid FROM {tool_lifecycle_delayed_workf}
            WHERE delayeduntil > :time1 AND workflowid = :workflowid_)
            AND NOT c.id in (select courseid FROM {tool_lifecycle_delayed} WHERE delayeduntil > :time2) ";
            $inparams = ['time1' => time(), 'workflowid_' => $workflow->id, 'time2' => time()];
            $whereparams = array_merge($whereparams, $inparams);
        }

        $sql = 'SELECT count(c.id) from {course} c WHERE ' . $where;
        try {
            $triggercourses = $DB->count_records_sql($sql, $whereparams);
        } catch (\Exception $e) {
            echo \html_writer::div($sql);
            echo \html_writer::div(var_dump($whereparams));
            die();
        }

        // Only get courses which are not part of this workflow yet. Exclude processes and proc_errors of this wf.
        $sql .= " AND c.id NOT IN (
                    SELECT {course}.id from {course}
                    LEFT JOIN {tool_lifecycle_process} p ON {course}.id = p.courseid
                    LEFT JOIN {tool_lifecycle_proc_error} pe ON {course}.id = pe.courseid
                    WHERE (p.courseid IS NOT NULL AND p.workflowid = :workflowid1) OR
                    (pe.courseid IS NOT NULL AND pe.workflowid = :workflowid2)
                )";
        $inparams = ['workflowid1' => $workflow->id, 'workflowid2' => $workflow->id];
        $whereparams = array_merge($whereparams, $inparams);
        $newcourses = $DB->count_records_sql($sql, $whereparams);

        return [$triggercourses, $newcourses, $delayedcourses];
    }


    /**
     * Returns the number of courses triggered by a trigger for counting. BUT the trigger lib function check_courses
     * is used to select a course for triggering/excluding.
     * Triggered courses: Which courses are triggered by the SQL regarding the delayed courses configuration of workflow
     * New courses: The number of triggered courses that are not already part of the workflow process
     * Delayed courses: Triggered courses which are in a delay (for workflow or at system level)
     * @param object $trigger trigger, which will be asked for additional where requirements.
     * @return array[$triggered, $new, $delayed] number of triggered, new, delayed courses
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_triggercourses_forcounting_check_course($trigger) {
        global $DB;

        $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
        $delayedcourses = [];
        $workflow = workflow_manager::get_workflow($trigger->workflowid);
        // Exclude delayed courses and sitecourse according to the workflow settings.
        $excludesitecourse = $workflow->includesitecourse ? [] : [1];
        if (!$workflow->includedelayedcourses) {
            $delayedcourses = array_merge(
                delayed_courses_manager::get_delayed_courses_for_workflow($workflow->id),
                delayed_courses_manager::get_globally_delayed_courses()
            );
        }
        $excludedcourses = array_merge($excludesitecourse, $delayedcourses);

        $triggercoursesall = [];
        $recordset = $this->get_course_recordset([$trigger], !$workflow->includesitecourse, true);
        while ($recordset->valid()) {
            $course = $recordset->current();
            $response = $lib->check_course($course, $trigger->id);
            if ($response !== trigger_response::next()) {
                $triggercoursesall[] = $course->id;
            }
            $recordset->next();
        }

        // Get delayed courses which would be triggered by this trigger.
        $delayedcourses = array_intersect($triggercoursesall, $delayedcourses);

        $triggercourses = array_diff($triggercoursesall, $excludedcourses);

        // Only get courses which are not part of this workflow yet. Exclude processes and proc_errors of this wf.
        $sql = "SELECT {course}.id from {course}
                    LEFT JOIN {tool_lifecycle_process} p ON {course}.id = p.courseid
                    LEFT JOIN {tool_lifecycle_proc_error} pe ON {course}.id = pe.courseid
                    WHERE (p.courseid IS NOT NULL AND p.workflowid = $trigger->workflowid)
                    OR (pe.courseid IS NOT NULL AND pe.workflowid = $trigger->workflowid)";
        $stepcourses = $DB->get_fieldset_sql($sql, []);
        $newcourses = array_diff($triggercourses, $stepcourses);

        return [count($triggercourses), count($newcourses), count($delayedcourses)];
    }

    /**
     * Calculates triggered and excluded courses for every trigger of a workflow, and in total.
     * @param object $workflow
     * @return array
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function get_count_of_courses_to_trigger_for_workflow($workflow) {
        global $USER;

        $triggers = trigger_manager::get_triggers_for_workflow($workflow->id);
        $amounts = [];
        $autotriggers = [];
        $nextrun = 0;
        // If at least one trigger demands the function check_course() it will be applied for every trigger.
        $checkcoursecode = false;
        foreach ($triggers as $trigger) {
            $trigger = (object)(array) $trigger; // Cast to a std object to be able to set dynamic properties.
            $settings = settings_manager::get_settings($trigger->id, settings_type::TRIGGER);
            $trigger->exclude = $settings['exclude'] ?? false;
            $obj = new \stdClass();
            $lib = lib_manager::get_trigger_lib($trigger->subpluginname);
            if ($lib->is_manual_trigger()) {
                $obj->automatic = false;
            } else {
                if (!$checkcoursecode) {
                    $checkcoursecode = $lib->check_course_code();
                }
                $obj->automatic = true;
                $obj->triggered = 0;
                $obj->excluded = false;
                // Only use triggers with true sql to display the real amounts for the others (instead of always 0).
                $obj->sql = trigger_manager::get_trigger_sqlresult($trigger);
                // We only need the trigger response here.
                $obj->response = $lib->default_response();
                if ($obj->sql != "false") {
                    // Get courses amounts.
                    // Triggercourses: Courses in current selection without defined excluded courses.
                    // Newcourses: Triggercourses which are not already in workflow (process or process error).
                    // Delayed: Courses in current selection, which are delayed.
                    if ($lib->check_course_code()) {
                        [$triggercourses, $newcourses, $delayed] = $this->get_triggercourses_forcounting_check_course(
                            $trigger
                        );
                    } else {
                        [$triggercourses, $newcourses, $delayed] = $this->get_triggercourses_forcounting($trigger);
                    }
                    if ($obj->response == trigger_response::exclude()) {
                        $obj->excluded = $newcourses;
                        $obj->delayed = $delayed;
                        $obj->alreadyin = 0;
                    } else if ($obj->response == trigger_response::trigger()) {
                        if ($trigger->exclude) {
                            $obj->excluded = $newcourses;
                            $obj->delayed = $delayed;
                            $obj->alreadyin = 0;
                        } else {
                            $obj->triggered = $newcourses;
                            $obj->delayed = $delayed;
                            $obj->alreadyin = $triggercourses - $newcourses;
                        }
                    }
                    $autotriggers[] = $trigger;
                } else if ($obj->response == trigger_response::triggertime()) {
                    if ($nextrun = $lib->get_next_run_time($trigger->id)) {
                        $obj->nextrun = userdate(
                            $nextrun,
                            get_string('strftimedatetimeshort', 'langconfig'),
                            core_date::get_user_timezone($USER)
                        );
                    }
                    if ($lastrun = $settings['timelastrun'] ?? 0) {
                        $obj->lastrun = userdate(
                            $lastrun,
                            get_string('strftimedatetimeshort', 'langconfig'),
                            core_date::get_user_timezone($USER)
                        );
                    }
                    $obj->sql = "---";
                    $autotriggers[] = $trigger;
                }
            }
            $amounts[$trigger->sortindex] = $obj;
        }

        // Walk through the courses and apply all involved trigger's logic.
        $recordset = false;
        if ($autotriggers) {
            $recordset = $this->get_course_recordset($autotriggers, !$workflow->includesitecourse, true);
        }
        $coursestriggered = 0;
        $coursesdelayed = 0; // Only delayed courses of selected courses are of interest here.
        $hasprocess = 0;  // Number of courses that already have a process in this workflow.
        $hasotherwfprocess = 0;  // Number of courses that have a process in another workflow.
        if ($recordset) {
            while ($recordset->valid()) {
                $course = $recordset->current();
                // With individual check_course code.
                if ($checkcoursecode) {
                    $excludecourse = false;
                    // Apply all involved trigger's logic by walking through them each by each.
                    foreach ($autotriggers as $trigger) {
                        $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
                        $response = $lib->check_course($course, $trigger->id);
                        if ($response == trigger_response::exclude()) {
                            $excludecourse = true;
                            break;
                        }
                    }
                    if (!$excludecourse) {
                        if ($course->hasprocess) {
                            $hasprocess++;
                            if ($course->delaycourse && $course->delaycourse > time()) {
                                if (!$workflow->includedelayedcourses) {
                                    $coursesdelayed++;
                                } else {
                                    $coursestriggered++;
                                }
                            }
                        } else if ($course->hasotherwfprocess) {
                            $hasotherwfprocess++;
                            if ($course->delaycourse && $course->delaycourse > time()) {
                                if (!$workflow->includedelayedcourses) {
                                    $coursesdelayed++;
                                } else {
                                    $coursestriggered++;
                                }
                            }
                        } else if ($course->delaycourse && $course->delaycourse > time()) {
                            if (!$workflow->includedelayedcourses) {
                                $coursesdelayed++;
                            } else {
                                $coursestriggered++;
                            }
                        } else {
                            $coursestriggered++;
                        }
                    }
                } else {
                    // With no special check_course code. All trigger logic is already in the recordset.
                    if ($course->hasprocess) {
                        $hasprocess++;
                    } else if ($course->hasotherwfprocess) {
                        $hasotherwfprocess++;
                        if ($course->delaycourse && $course->delaycourse > time()) {
                            if (!$workflow->includedelayedcourses) {
                                $coursesdelayed++;
                            } else {
                                $coursestriggered++;
                            }
                        }
                    } else if ($course->delaycourse && $course->delaycourse > time()) {
                        if (!$workflow->includedelayedcourses) {
                            $coursesdelayed++;
                        } else {
                            $coursestriggered++;
                        }
                    } else {
                        $coursestriggered++;
                    }
                }
                $recordset->next();
            }
        }

        $all = new \stdClass();
        $all->coursestriggered = $coursestriggered;
        $all->delayedcourses = $coursesdelayed; // Delayed courses for workflow and globally. Excluded per default.
        $all->used = $hasprocess;
        $all->hasotherwf = $hasotherwfprocess;
        $all->nextrun = $nextrun;
        $amounts['all'] = $all;
        return $amounts;
    }
}
