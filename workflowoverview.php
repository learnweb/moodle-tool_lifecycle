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
 * Displays a workflow in a nice visual form.
 *
 * @package tool_lifecycle
 * @copyright  2025 Thomas Niedermaier University Münster
 * @copyright  2021 Nina Herrmann and Justus Dieckmann, WWU
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/locallib.php');

require_admin();

define('PAGESIZE', 10);

use core\output\notification;
use tool_lifecycle\action;
use tool_lifecycle\event\process_triggered;
use tool_lifecycle\local\manager\delayed_courses_manager;
use tool_lifecycle\local\manager\lib_manager;
use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\manager\step_manager;
use tool_lifecycle\local\manager\trigger_manager;
use tool_lifecycle\local\manager\workflow_manager;
use tool_lifecycle\local\response\trigger_response;
use tool_lifecycle\local\table\course_backups_deletionlog_table;
use tool_lifecycle\local\table\courses_in_process_table;
use tool_lifecycle\local\table\courses_in_step_table;
use tool_lifecycle\local\table\triggered_courses_table_trigger;
use tool_lifecycle\local\table\triggered_courses_table_workflow;
use tool_lifecycle\processor;
use tool_lifecycle\settings_type;
use tool_lifecycle\tabs;
use tool_lifecycle\urls;

require_login();

$workflowid = required_param('wf', PARAM_INT);
$stepid = optional_param('step', null, PARAM_INT);
$triggerid = optional_param('trigger', null, PARAM_INT);
$triggered = optional_param('triggered', null, PARAM_INT);
$excluded = optional_param('excluded', null, PARAM_INT);
$delayed = optional_param('delayed', null, PARAM_INT);
$processes = optional_param('processes', null, PARAM_INT);
$used = optional_param('used', null, PARAM_INT);
$backupdeletionlog = optional_param('backupdeletionlog', 0, PARAM_INT);
$search = optional_param('search', null, PARAM_RAW);
$showdetails = optional_param('showdetails', 0, PARAM_INT);
$showprocesssql = optional_param('showprocesssql', 0, PARAM_INT);
$showtablesql = optional_param('showtablesql', 0, PARAM_INT);

$debugprocesssql = "";
$debugtablesql = "";
if ($showdetails == 0) {
    if (isset($SESSION->showdetails)) {
        if ($SESSION->showdetails == $workflowid) {
            $showdetails = $workflowid;
        }
    }
} else if ($showdetails == -1) {
    $SESSION->showdetails = $showdetails = 0;
    $SESSION->debugprocesssql = $debugprocesssql = '';
    $SESSION->debugtablesql = $debugtablesql = '';
} else {
    $SESSION->showdetails = $workflowid;
    if ($showtablesql && isset($SESSION->debugtablesql)) {
        $debugtablesql = $SESSION->debugtablesql;
    } else if ($showprocesssql && isset($SESSION->debugprocesssql)) {
        $debugprocesssql = $SESSION->debugprocesssql;
    }
}

$workflow = workflow_manager::get_workflow($workflowid);
$iseditable = workflow_manager::is_editable($workflow->id);
$isactive = workflow_manager::is_active($workflow->id);
$isdeactivated = workflow_manager::is_deactivated($workflow->id);

$params = ['wf' => $workflow->id];
if ($stepid) {
    $params['step'] = $stepid;
} else if ($triggerid) {
    $params['trigger'] = $triggerid;
} else if ($triggered) {
    $params['triggered'] = $triggered;
} else if ($delayed) {
    $params['delayed'] = $delayed;
} else if ($excluded) {
    $params['excluded'] = $excluded;
} else if ($processes) {
    $params['processes'] = $processes;
}
if ($search) {
    $params['search'] = $search;
}

$syscontext = context_system::instance();
$PAGE->set_url(new \moodle_url(urls::WORKFLOW_DETAILS, $params));
$PAGE->set_context($syscontext);
$PAGE->set_title($workflow->title);

// Link to open the popup with the course list.
$popuplink = new moodle_url(urls::WORKFLOW_DETAILS, ['wf' => $workflow->id]);
// Link for loading the page with no popupwindow.
$nosteplink = new moodle_url(urls::WORKFLOW_DETAILS, ['wf' => $workflowid]);
// Link for changing the extended details view mode.
$showdetailslink = new moodle_url(urls::WORKFLOW_DETAILS, $params);

$action = optional_param('action', null, PARAM_TEXT);
$msg = "";
if ($action) {
    require_sesskey();
    if ($action == 'select') {
        $cid = required_param('cid', PARAM_INT);
        $process = process_manager::create_process($cid, $workflow->id);
        process_triggered::event_from_process($process)->trigger();
        process_manager::proceed_process($process);
        delayed_courses_manager::set_course_delayed_for_workflow($process->courseid, false, $workflow);
        $msg = get_string('courseselected', 'tool_lifecycle');
    } else if ($action == 'deletedelay') {
        $cid = required_param('cid', PARAM_INT);
        $DB->delete_records('tool_lifecycle_delayed_workf', ['courseid' => $cid, 'workflowid' => $workflow->id]);
        delayed_courses_manager::remove_delay_entry($cid);
        $msg = get_string('delaydeleted', 'tool_lifecycle');
    } else {
        if ($actionstep = optional_param('actionstep', null, PARAM_INT)) {
            step_manager::handle_action($action, $actionstep, $workflow->id);
        }
        if ($actiontrigger = optional_param('actiontrigger', null, PARAM_INT)) {
            trigger_manager::handle_action($action, $actiontrigger, $workflow->id);
        }
        $processid = optional_param('processid', null, PARAM_INT);
        if ($processid) {
            $process = process_manager::get_process_by_id($processid);
            if ($action === 'rollback') {
                process_manager::rollback_process($process);
                delayed_courses_manager::set_course_delayed_for_workflow($process->courseid, true, $workflow);
                $msg = get_string('courserolledback', 'tool_lifecycle');
            } else if ($action === 'proceed') {
                process_manager::proceed_process($process);
                delayed_courses_manager::set_course_delayed_for_workflow($process->courseid, false, $workflow);
                $msg = get_string('courseproceeded', 'tool_lifecycle');
            } else {
                throw new coding_exception('processid was specified but action was neither "rollback" nor "proceed"!');
            }
        }
    }
    redirect($PAGE->url, $msg, null, notification::NOTIFY_SUCCESS);
}

$PAGE->set_pagetype('admin-setting-' . 'tool_lifecycle');
$PAGE->set_pagelayout('admin');

$renderer = $PAGE->get_renderer('tool_lifecycle');

$heading = get_string('pluginname', 'tool_lifecycle') . " / " .
    get_string('workflowoverview', 'tool_lifecycle') . ": " . $workflow->title;
$PAGE->set_heading($SITE->fullname);
echo $renderer->header($heading);

$tabparams = new stdClass();
if ($isactive) {
    // Active workflow.
    $tabid = 'activeworkflows';
    $tabparams->activelink = true;
    $classdetails = "bg-primary text-white";
} else {
    if ($isdeactivated) {
        // Deactivated workflow.
        $tabid = 'deactivatedworkflows';
        $tabparams->deactivatedlink = true;
        $classdetails = "bg-secondary";
    } else {
        // Draft.
        $tabid = 'workflowdrafts';
        $tabparams->draftlink = true;
        $classdetails = "bg-light";
    }
}
$tabrow = tabs::get_tabrow($tabparams);
$renderer->tabs($tabrow, $tabid);

lifecycle_select_change_workflow($workflowid);

$steps = step_manager::get_step_instances($workflow->id);
$triggers = trigger_manager::get_triggers_for_workflow($workflow->id);

// Triggers: Check if plugin dependencies are met.
foreach ($triggers as $trigger) {
    if ($trigger->subpluginname == 'customfieldsemester') {
        if (lifecycle_is_plugin_installed('semester', 'customfield') === false) {
            $a = new \stdClass();
            $a->lifecyclesubplugin = $trigger->subpluginname;
            $a->plugin = "customfieldsemester";
            echo $OUTPUT->notification(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                get_string('plugindependencynotmet', 'tool_lifecycle', $a), 'error');
            echo $renderer->footer();
            die();
        }
    } else if ($trigger->subpluginname == 'semindependent') {
        $nosemester = settings_manager::get_settings($trigger->id, settings_type::TRIGGER)['nosemester'] ?? false;
        if ($nosemester) {
            if (lifecycle_is_plugin_installed('semester', 'customfield') === false) {
                $a = new \stdClass();
                $a->lifecyclesubplugin = $trigger->subpluginname;
                $a->plugin = "semindependent";
                echo $OUTPUT->notification(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                    get_string('plugindependencynotmet', 'tool_lifecycle', $a), 'error');
                echo $renderer->footer();
                die();
            }
        }
    } else if ($trigger->subpluginname == 'opencast') {
        if (lifecycle_is_plugin_installed('opencast', 'tool') === false) {
            $a = new \stdClass();
            $a->lifecyclesubplugin = get_string('trigger', 'tool_lifecycle') . ' ' . 'opencast';
            $a->plugin = "tool_opencast";
            echo $OUTPUT->notification(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                get_string('plugindependencynotmet', 'tool_lifecycle', $a), 'error');
            echo $renderer->footer();
            die();
        }
    }
}

// Steps: Check if plugin dependencies are met.
foreach ($steps as $step) {
    if ($step->subpluginname == 'opencast') {
        if (lifecycle_is_plugin_installed('opencast', 'tool') === false) {
            $a = new \stdClass();
            $a->lifecyclesubplugin = get_string('step', 'tool_lifecycle') . ' ' . 'opencast';
            $a->plugin = "tool_opencast";
            echo $OUTPUT->notification(get_string('workflownotvalid', 'tool_lifecycle') . " " .
                get_string('plugindependencynotmet', 'tool_lifecycle', $a), 'error');
            echo $renderer->footer();
            die();
        }
    }
}

$str = [
    'edit' => get_string('edit'),
    'delete' => get_string('delete'),
    'move_up' => get_string('move_up', 'tool_lifecycle'),
    'move_down' => get_string('move_down', 'tool_lifecycle'),
];

$coursestriggered = 0;
$coursesdelayed = 0;
$hasotherwf = 0;
$displaytotaltriggered = false;
if ($showdetails) {
    /*
     * Preview of what courses would be triggered if the course selection ran now.
     * For each trigger, the amount of the select statement without the courses already in this process will be counted.
     * The number of courses already in the process is shown as well.
    */
    $amounts = (new processor())->get_count_of_courses_to_trigger_for_workflow($workflow);
    $coursestriggered = $amounts['all']->coursestriggered ?? 0;
    $coursesdelayed = $amounts['all']->delayedcourses ?? 0;
    $hasotherwf = $amounts['all']->hasotherwf ?? 0;
    $displaytotaltriggered = !empty($triggers);
}

$nomanualtriggerinvolved = true;
$displaytriggers = [];
$displaytimetriggers = [];
foreach ($triggers as $trigger) {
    // The array from the DB Function uses ids as keys.
    // Mustache cannot handle arrays which have other keys. Therefore, a new array is build.
    $trigger = (object)(array) $trigger; // Cast to a normal object to be able to set dynamic properties.
    $editlink = new moodle_url(urls::EDIT_ELEMENT, ['type' => settings_type::TRIGGER, 'elementid' => $trigger->id]);
    $trigger->editlink = $editlink->out();
    $actionmenu = new action_menu([
        new action_menu_link_secondary(
            $editlink,
            new pix_icon('i/edit', $str['edit']),
            $str['edit']
        ),
    ]);
    if ($iseditable) {
        $actionmenu->add(new action_menu_link_secondary(
            new moodle_url(
                $PAGE->url,
                ['action' => action::TRIGGER_INSTANCE_DELETE, 'sesskey' => sesskey(), 'actiontrigger' => $trigger->id]
            ),
            new pix_icon('t/delete', $str['delete']),
            $str['delete']
        ));
    }
    $trigger->actionmenu = $OUTPUT->render($actionmenu);
    $response = null;
    $lib = lib_manager::get_trigger_lib($trigger->subpluginname);
    $trigger->pix = $OUTPUT->render(new pix_icon($lib->get_icon(), $trigger->subpluginname));
    if ($trigger->automatic = !$lib->is_manual_trigger()) {
        // We need the response type only.
        $response = $lib->default_response();
    }
    $nomanualtriggerinvolved &= $trigger->automatic;
    if ($showdetails) {
        // Define only trigger's tooltip and border color here!
        if ($trigger->automatic) {
            // Not a manual trigger.
            $sqlresult = trigger_manager::get_trigger_sqlresult($trigger);
            if ($sqlresult == "false") {
                // Specific date trigger but not today.
                $trigger->classfires = "border-danger";
            } else {
                $settings = settings_manager::get_settings($trigger->id, settings_type::TRIGGER);
                $trigger->exclude = $settings['exclude'] ?? false;
                // Not a time-trigger => course selection trigger.
                if ($response != trigger_response::triggertime()) {
                    $trigger->tooltip = "";
                    // Trigger excludes courses.
                    if ($amounts[$trigger->sortindex]->excluded !== false) {
                        $trigger->classfires = "border-danger";
                        $trigger->excludedcourses = $amounts[$trigger->sortindex]->excluded ?? 0;
                        $trigger->tooltip = get_string(
                            'courses_will_be_excluded',
                            'tool_lifecycle',
                            $trigger->excludedcourses
                        );
                    } else {
                        // Trigger includes courses.
                        $trigger->classfires = "border-success";
                        // How many triggered courses.
                        $trigger->triggeredcourses = $amounts[$trigger->sortindex]->triggered;
                        $trigger->tooltip = get_string(
                            'courses_will_be_triggered',
                            'tool_lifecycle',
                            $trigger->triggeredcourses
                        );
                        // How many delayed courses.
                        if ($trigger->delayedcourses = $amounts[$trigger->sortindex]->delayed) {
                            $trigger->tooltip .= get_string(
                                'courses_candidates_delayed',
                                'tool_lifecycle',
                                $trigger->delayedcourses
                            );
                        }
                        // How many courses already in process.
                        if ($trigger->alreadyin = $amounts[$trigger->sortindex]->alreadyin) {
                            $trigger->tooltip .= get_string(
                                'courses_candidates_alreadyin',
                                'tool_lifecycle',
                                $trigger->alreadyin
                            );
                        }
                    }
                }
            }
        }
        $displaytotaltriggered &= $trigger->automatic;
    }
    if ($response == trigger_response::triggertime()) {
        $displaytimetriggers[] = $trigger;
    } else {
        $displaytriggers[] = $trigger;
    }
}

$displaysteps = [];
foreach ($steps as $step) {
    $step = (object)(array) $step; // Cast to normal object to be able to set dynamic properties.
    $ncourses = $DB->count_records(
        'tool_lifecycle_process',
        ['stepindex' => $step->sortindex, 'workflowid' => $workflowid]
    );
    $step->numberofcourses = $ncourses;
    if ($step->id == $stepid) {
        $step->selected = true;
    }
    if ($step->subpluginname == 'deletebackup') {
        $sql = "SELECT SUM(files) as filesdeleted FROM {tool_lifecycle_deletebackup_log} WHERE stepid = :stepid";
        $step->backupdeletions = $DB->get_field_sql($sql, ['stepid' => $step->id]);
        if ($step->id == $backupdeletionlog) {
            $step->selected = true;
        }
    }
    $editlink = new moodle_url(urls::EDIT_ELEMENT, ['type' => settings_type::STEP, 'elementid' => $step->id]);
    $step->editlink = $editlink->out();
    $actionmenu = new action_menu([
        new action_menu_link_secondary(
            $editlink,
            new pix_icon('i/edit', $str['edit']),
            $str['edit']
        ),
    ]);
    $lib = lib_manager::get_step_lib($step->subpluginname);
    if ($lib->is_stoppable()) {
        $step->stoppable = true;
        $step->stopped = settings_manager::get_settings($step->id, settings_type::STEP)['status'] ?? false;
    }
    if ($iseditable) {
        $actionmenu->add(new action_menu_link_secondary(
            new moodle_url(
                $PAGE->url,
                ['action' => action::STEP_INSTANCE_DELETE, 'sesskey' => sesskey(), 'actionstep' => $step->id]
            ),
            new pix_icon('t/delete', $str['delete']),
            $str['delete']
        ));
        if ($step->sortindex > 1) {
            $actionmenu->add(new action_menu_link_secondary(
                new moodle_url(
                    $PAGE->url,
                    ['action' => action::UP_STEP, 'sesskey' => sesskey(), 'actionstep' => $step->id]
                ),
                new pix_icon('t/up', $str['move_up']),
                $str['move_up']
            ));
        }
        if ($step->sortindex < count($steps)) {
            $actionmenu->add(new action_menu_link_secondary(
                new moodle_url(
                    $PAGE->url,
                    ['action' => action::DOWN_STEP, 'sesskey' => sesskey(), 'actionstep' => $step->id]
                ),
                new pix_icon('t/down', $str['move_down']),
                $str['move_down']
            ));
        }
    }
    $step->actionmenu = $OUTPUT->render($actionmenu);
    if ($step->rollbacktosortindex) {
        $steptorollback = step_manager::get_step_instance_by_workflow_index($workflowid, $step->rollbacktosortindex);
        $step->rollbacktosortindexname = $steptorollback->instancename;
    }
    $displaysteps[] = $step;
}

// Popup courses list.
$out = null;
$tablecoursesamount = 0;
$hiddenfieldssearch = [];
$hiddenfieldssearch[] = ['name' => 'wf', 'value' => $workflowid];
$hiddenfieldssearch[] = ['name' => 'showdetails', 'value' => $showdetails];
if ($stepid) {
    // Display courses table with courses of this step.
    $step = step_manager::get_step_instance($stepid);
    $courseids = $DB->count_records(
        'tool_lifecycle_process',
        ['stepindex' => $step->sortindex, 'workflowid' => $workflowid]
    );
    $table = new courses_in_step_table(
        $step,
        optional_param('courseid', null, PARAM_INT),
        $courseids,
        $search
    );
    ob_start();
    $table->out(PAGESIZE, false);
    $out = ob_get_contents();
    ob_end_clean();
    $hiddenfieldssearch[] = ['name' => 'step', 'value' => $stepid];
    $tablecoursesamount = $courseids;
} else if ($triggerid) {
    // Display courses table with triggered courses of this trigger.
    $trigger = trigger_manager::get_instance($triggerid);
    if ($amounts[$trigger->sortindex]->triggered ?? false) {
        $table = new triggered_courses_table_trigger($trigger, 'triggerid', $search);
        ob_start();
        $table->out(PAGESIZE, false);
        $out = ob_get_contents();
        ob_end_clean();
        $hiddenfieldssearch[] = ['name' => 'trigger', 'value' => $triggerid];
        $tablecoursesamount = $amounts[$trigger->sortindex]->triggered;
        $out .= \html_writer::div(\html_writer::link(
            new \moodle_url(
                urls::WORKFLOW_DETAILS,
                [
                    "wf" => $workflowid,
                    "showsql" => "1",
                    "showtablesql" => "1",
                    "showdetails" => "1",
                ]
            ),
            "&nbsp;&nbsp;&nbsp;",
            ["class" => "text-muted fs-6 text-decoration-none"]
        ));
    }
} else if ($excluded) {
    // Display courses table with excluded courses of this trigger.
    $trigger = trigger_manager::get_instance($excluded);
    if ($amounts[$trigger->sortindex]->excluded ?? false) {
        $table = new triggered_courses_table_trigger($trigger, 'excluded', $search);
        ob_start();
        $table->out(PAGESIZE, false);
        $out = ob_get_contents();
        ob_end_clean();
        $hiddenfieldssearch[] = ['name' => 'excluded', 'value' => $excluded];
        $tablecoursesamount = $amounts[$trigger->sortindex]->excluded;
    }
} else if ($triggered) {
    // Display courses table with triggered courses of this workflow.
    $triggeredcourses = $coursestriggered;
    $triggeredcourses += $coursesdelayed;
    $triggeredcourses += $hasotherwf;
    if ($triggeredcourses) {
        $table = new triggered_courses_table_workflow($workflow, $search);
        ob_start();
        $table->out(PAGESIZE, false);
        $out = ob_get_contents();
        ob_end_clean();
        $hiddenfieldssearch[] = ['name' => 'triggered', 'value' => $triggered];
        $tablecoursesamount = $triggeredcourses;
    }
} else if ($processes) {
    // Display courses table with courses in a process or in state process error for this workflow.
    $coursesinprocess = process_manager::count_processes_by_workflow($workflow->id) +
        process_manager::count_process_errors_by_workflow($workflow->id);
    if ($coursesinprocess) {
        $table = new courses_in_process_table($workflow, $search);
        ob_start();
        $table->out(PAGESIZE, false);
        $out = ob_get_contents();
        ob_end_clean();
        $hiddenfieldssearch[] = ['name' => 'processes', 'value' => $processes];
        $tablecoursesamount = $coursesinprocess;
    }
} else if ($backupdeletionlog) {
    // Display a step's entries in the backup deletions log.
        $table = new course_backups_deletionlog_table($backupdeletionlog);
        ob_start();
        $table->out(PAGESIZE, false);
        $out = ob_get_contents();
        ob_end_clean();
} else if ($showprocesssql && $debugprocesssql) {
    // Display the trigger SQL statement stored in session.
    $out = \html_writer::div(
        str_replace("}", "", str_replace("{", $CFG->prefix, $debugprocesssql)),
        "p-3"
    );
} else if ($showtablesql && $debugtablesql) {
    // Display the table SQL statement stored in session.
    $out .= \html_writer::div(
        str_replace("}", "", str_replace("{", $CFG->prefix, $debugtablesql)),
        "p-3"
    );
}

// Search box for the course list.
$searchhtml = '';
if ($tablecoursesamount > PAGESIZE) {
    $searchhtml = $renderer->render_from_template('tool_lifecycle/search_input', [
        'action' => (new moodle_url(urls::WORKFLOW_DETAILS))->out(false),
        'uniqid' => 'tool_lifecycle-search-courses',
        'inputname' => 'search',
        'extraclasses' => 'ml-3 mt-3',
        'inform' => false,
        'searchstring' => get_string('searchcourses', 'tool_lifecycle'),
        'query' => $search,
        'hiddenfields' => $hiddenfieldssearch,
    ]);
}
$disableworkflowlink = "";
$abortdisableworkflowlink = "";
$workflowprocesseslink = "";
if ($isactive) {
    // Disable workflow link.
    $alt = get_string('disableworkflow', 'tool_lifecycle');
    $icon = 't/disable';
    $url = new \moodle_url(
        urls::DEACTIVATED_WORKFLOWS,
        ['workflowid' => $workflow->id, 'action' => action::WORKFLOW_DISABLE, 'sesskey' => sesskey()]
    );
    $confirmaction = new \confirm_action(get_string('disableworkflow_confirm', 'tool_lifecycle'));
    $disableworkflowlink = $OUTPUT->action_icon(
        $url,
        new \pix_icon($icon, $alt, 'tool_lifecycle', ['title' => $alt, 'class' => 'text-white']),
        $confirmaction,
        ['title' => $alt]
    );
    $disableworkflowlink = "<br>" . $disableworkflowlink;
    // Abort workflow link.
    $alt = get_string('abortdisableworkflow', 'tool_lifecycle');
    $icon = 't/stop';
    $url = new \moodle_url(
        urls::DEACTIVATED_WORKFLOWS,
        ['workflowid' => $workflow->id, 'action' => action::WORKFLOW_ABORTDISABLE, 'sesskey' => sesskey()]
    );
    $confirmaction = new \confirm_action(get_string('abortdisableworkflow_confirm', 'tool_lifecycle'));
    $abortdisableworkflowlink = $OUTPUT->action_icon(
        $url,
        new \pix_icon($icon, $alt, 'moodle', ['title' => $alt, 'class' => 'text-white']),
        $confirmaction,
        ['title' => $alt]
    );
    $abortdisableworkflowlink = "<br>" . $abortdisableworkflowlink;
    // Workflow processes and process errors link.
    if (
        $coursesinprocess = process_manager::count_processes_by_workflow($workflow->id) +
        process_manager::count_process_errors_by_workflow($workflow->id)
    ) {
        $ldata = new \stdClass();
        $ldata->alt = get_string('workflow_processesanderrors', 'tool_lifecycle');
        $ldata->url = new moodle_url($popuplink, ['processes' => $workflowid, 'showdetails' => $showdetails]);
        $ldata->processes = process_manager::count_processes_by_workflow($workflow->id) +
            process_manager::count_process_errors_by_workflow($workflow->id);
        $workflowprocesseslink = $OUTPUT->render_from_template('tool_lifecycle/overview_processeslink', $ldata);
        ;
        $workflowprocesseslink = "<br>" . $workflowprocesseslink;
    }
}

[$lastrun, $nextrun] = workflow_manager::get_lastrun_nextrun($workflow->id);

$data = [
    'editsettingslink' => (new moodle_url(urls::EDIT_WORKFLOW, ['wf' => $workflow->id]))->out(false),
    'title' => $workflow->title,
    'triggeredpercron' => $workflow->triggeredpercron,
    'triggeredperday' => $workflow->triggeredperday,
    'triggeredper' => $workflow->triggeredpercron || $workflow->triggeredperday,
    'rollbackdelay' => format_time($workflow->rollbackdelay),
    'finishdelay' => format_time($workflow->finishdelay),
    'delayglobally' => $workflow->delayforallworkflows,
    'trigger' => $displaytriggers,
    'timetrigger' => $displaytimetriggers,
    'counttriggers' => count($displaytriggers),
    'counttimetriggers' => count($displaytimetriggers),
    'showcoursecounts' => $showdetails,
    'steps' => $displaysteps,
    'popuplink' => $popuplink,
    'nosteplink' => $nosteplink,
    'table' => $out,
    'workflowid' => $workflowid,
    'search' => $searchhtml,
    'classdetails' => $classdetails,
    'includedelayedcourses' => $workflow->includedelayedcourses,
    'includesitecourse' => $workflow->includesitecourse,
    'showdetails' => $showdetails,
    'showdetailslink' => $showdetailslink,
    'showdetailsicon' => $showdetails == 0,
    'isactive' => $isactive || $isdeactivated,
    'nextrun' => $nextrun,
    'lastrun' => $lastrun,
    'nomanualtriggerinvolved' => $nomanualtriggerinvolved,
    'disableworkflowlink' => $disableworkflowlink,
    'abortdisableworkflowlink' => $abortdisableworkflowlink,
    'workflowprocesseslink'  => $workflowprocesseslink,
    'runnable' => $isactive,
    'runlink' => new \moodle_url(urls::RUN, ['wf' => $workflow->id, 'sesskey' => sesskey()]),
];

if ($showdetails) {
    // The triggers total box.
    $data['displaytotaltriggered'] = $displaytotaltriggered;
    $triggered = $amounts['all']->coursestriggered ?? 0;
    $triggeredhtml = $triggered > 0 ? html_writer::span($triggered, 'text-success font-weight-bold') : 0;
    $data['coursestriggered'] = $triggeredhtml;
    $data['coursestriggeredcount'] = $triggered;
    // Count delayed total, displayed in mustache only if there are any.
    $delayed = $amounts['all']->delayedcourses ?? 0;  // Matters only if delayed courses are not included in workflow.
    $delayedlink = new moodle_url($popuplink, ['triggered' => $workflowid]);
    $delayedhtml = $delayed > 0 ? html_writer::link(
        $delayedlink,
        $delayed,
        ['class' => 'btn btn-outline-secondary mt-1']
    ) : 0;
    $data['coursesdelayed'] = $delayedhtml;
    // Count in other processes used courses total, displayed in mustache only if there are any.
    $used = $amounts['all']->hasotherwf ?? 0;
    $usedlink = new moodle_url($popuplink, ['triggered' => "1"]);
    $usedhtml = $used > 0 ? html_writer::link(
        $usedlink,
        $used,
        ['class' => 'btn btn-outline-secondary mt-1']
    ) : 0;
    $data['coursesused'] = $usedhtml;
}

$addtriggerselect = "";
$addstepselect = "";
$activate = "";
$newworkflow = false;
// Box to add triggers or steps to workflow by use of select fields.
if (workflow_manager::is_editable($workflow->id)) {
    // Add trigger select field.
    $triggertypes = trigger_manager::get_chooseable_trigger_types();
    $selectabletriggers = [];
    foreach ($triggertypes as $triggertype => $triggername) {
        if ($triggers) {
            foreach ($triggers as $workflowtrigger) {
                if ($triggertype == $workflowtrigger->subpluginname) {
                    $lib = lib_manager::get_trigger_lib($triggertype);
                    if (!trigger_manager::trigger_multipleuse($workflowtrigger->subpluginname)) {
                        continue 2;
                    }
                }
            }
        } else {
            // After workflow creation only provide course selection (and manual) triggers for the adding a trigger selection field.
            $lib = lib_manager::get_trigger_lib($triggertype);
            if (!$lib->is_manual_trigger()) {
                // Function check_course: We need the response type only.
                if ($lib->default_response() == trigger_response::triggertime()) {
                    continue;
                }
            }
            $newworkflow = true;
        }
        $selectabletriggers[$triggertype] = $triggername;
    }
    $addtriggerselect = $OUTPUT->single_select(
        new \moodle_url(
            urls::EDIT_ELEMENT,
            ['type' => settings_type::TRIGGER, 'wf' => $workflow->id]
        ),
        'subplugin',
        $selectabletriggers,
        '',
        ['' => get_string('add_new_trigger_instance', 'tool_lifecycle')],
        null,
        ['id' => 'tool_lifecycle-choose-trigger']
    );
    // Add step selection field.
    if (!$newworkflow) {
        // At first select a course selection trigger, than you can select the first step.
        if ($steptypes = step_manager::get_chooseable_step_types()) {
            $addstepselect = $OUTPUT->single_select(
                new \moodle_url(
                    urls::EDIT_ELEMENT,
                    ['type' => settings_type::STEP, 'wf' => $workflow->id]
                ),
                'subplugin',
                $steptypes,
                '',
                ['' => get_string('add_new_step_instance', 'tool_lifecycle')],
                null,
                ['id' => 'tool_lifecycle-choose-step']
            );
        }
        if ($tabid == 'workflowdrafts') {
            // At least one trigger and one step is necessary to activate the draft workflow.
            if (workflow_manager::is_valid($workflow->id)) {
                $activate = $OUTPUT->single_button(
                    new \moodle_url(
                        urls::ACTIVE_WORKFLOWS,
                        [
                        'action' => action::WORKFLOW_ACTIVATE,
                        'sesskey' => sesskey(),
                        'workflowid' => $workflow->id,
                        'backtooverview' => '1',
                        ]
                    ),
                    get_string('activateworkflow', 'tool_lifecycle')
                );
            } else {
                $activate = get_string('invalid_workflow', 'tool_lifecycle') . html_writer::link(
                    "#",
                    $OUTPUT->pix_icon('i/circleinfo', get_string('invalid_workflow_details', 'tool_lifecycle'))
                );
            }
        }
    }
    $data['addtriggerselect'] = $addtriggerselect;
    $data['addstepselect'] = $addstepselect;
    $data['activate'] = $activate;
    $data['newworkflow'] = $newworkflow;
    $data['activatebutton'] = "";
} else if ($isdeactivated) {
    $activate = new \single_button(
        new \moodle_url(
            urls::ACTIVE_WORKFLOWS,
            [
            'action' => action::WORKFLOW_ACTIVATE,
            'sesskey' => sesskey(),
            'workflowid' => $workflow->id,
            'backtooverview' => '1',
            ]
        ),
        get_string('activateworkflow', 'tool_lifecycle'),
        'post',
        single_button::BUTTON_PRIMARY
    );
    $data['activatebutton'] = $OUTPUT->render($activate);
}

echo $OUTPUT->render_from_template('tool_lifecycle/workflowoverview', $data);

echo $renderer->footer();
