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
 * Table listing all courses triggered by a trigger.
 *
 * @package tool_lifecycle
 * @copyright  2025 Thomas Niedermaier Universität Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_lifecycle\local\table;

use core\exception\moodle_exception;
use stdClass;
use tool_lifecycle\local\entity\trigger_subplugin;
use tool_lifecycle\local\manager\lib_manager;
use tool_lifecycle\local\manager\settings_manager;
use tool_lifecycle\local\manager\trigger_manager;
use tool_lifecycle\local\manager\workflow_manager;
use tool_lifecycle\local\response\trigger_response;
use tool_lifecycle\settings_type;
use tool_lifecycle\urls;

defined('MOODLE_INTERNAL') || die;

require_once($CFG->libdir . '/tablelib.php');

/**
 * Table listing all courses triggered by a trigger.
 *
 * @package tool_lifecycle
 * @copyright  2025 Thomas Niedermaier Universität Münster
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class triggered_courses_table_trigger extends \table_sql {
    /** @var string $type of the courses list: triggerid or delayed */
    private $type;

    /** @var int $triggerid Id of the trigger */
    private $triggerid;

    /** @var int $workflowid Id of the trigger's workflow */
    private $workflowid;

    /** @var int $triggerexclude if a trigger has setting exclude activated */
    private $triggerexclude;

    /** @var bool $coursecheckcode use course_check function to trigger courses */
    private $checkcoursecode = false;

    /** @var int $otherwf to count the number of courses in another workflow on this page*/
    public $otherwf = 0;

    /** @var int $delayed to count the number of courses that are delayed on this page */
    public $delayed = 0;

    /** @var int $triggered to count the number of courses that are triggered on this page */
    public $triggered = 0;

    /** @var int $tablerows number of table rows effectively written on this page */
    public $tablerows = 0;

    /** @var int $excludedbycheckcourse number of courses excluded by function check_course on this page */
    public $excludedbycheckcourse = 0;

    /**
     * Builds a table of courses.
     * @param trigger_subplugin $trigger of which the courses are listed
     * @param string $type of list: triggered or excluded
     * @param string $filterdata optional, term to filter the table by course id or course name
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public function __construct($trigger, $type, $filterdata = '') {
        parent::__construct('tool_lifecycle-courses-in-trigger');
        global $PAGE, $SESSION;

        $workflow = workflow_manager::get_workflow($trigger->workflowid);

        $this->triggerid = $trigger->id;
        $this->workflowid = $workflow->id;
        $this->type = $type;

        $settings = settings_manager::get_settings($trigger->id, settings_type::TRIGGER);
        $this->triggerexclude = $settings['exclude'] ?? false;

        $this->define_baseurl($PAGE->url);
        $a = new \stdClass();
        $a->title = $trigger->instancename;
        if ($type == 'triggerid') {
            $this->caption = get_string('coursestriggered', 'tool_lifecycle', $a);
        } else if ($type == 'excluded') {
            $this->caption = get_string('coursesexcluded', 'tool_lifecycle', $a);
        }
        $this->captionattributes = ['class' => 'ml-3'];

        $columns = ['courseid', 'coursefullname', 'coursecategory', 'status'];
        $this->define_columns($columns);
        $headers = [
            get_string('courseid', 'tool_lifecycle'),
            get_string('coursename', 'tool_lifecycle'),
            get_string('coursecategory', 'moodle'),
            get_string('status', 'moodle'),
        ];
        $this->define_headers($headers);

        $lib = lib_manager::get_trigger_lib($trigger->subpluginname);
        [$where, $whereparams] = $lib->get_course_recordset_where($trigger->id);
        $where = str_replace("{course}", "c", $where);
        // TODO: Find a better way to distinguish between an exclude-option-SQL and the NOT clause in an include-SQL!
        // If exclude option active: We just want the triggered courses here, no matter of including or excluding.
        if ($this->triggerexclude) {
            $where = str_replace(" <> ", "=", str_replace(" NOT ", " ", $where));
        }

        $fields = " c.id as courseid,
                    c.fullname as coursefullname,
                    c.shortname as courseshortname,
                    cc.name as coursecategory,
                    COALESCE(p.courseid, pe.courseid, 0) as hasprocess,
                    COALESCE(po.workflowid, peo.workflowid, 0) as hasotherwfprocess,
                    CASE
                        WHEN COALESCE(d.delayeduntil, 0) > COALESCE(dw.delayeduntil, 0) THEN d.delayeduntil
                        WHEN COALESCE(d.delayeduntil, 0) < COALESCE(dw.delayeduntil, 0) THEN dw.delayeduntil
                        ELSE 0
                    END as delaycourse ";
        $from = " {course} c LEFT JOIN {course_categories} cc ON c.category = cc.id
                    LEFT JOIN {tool_lifecycle_process} p ON c.id = p.courseid AND p.workflowid = $workflow->id
                    LEFT JOIN {tool_lifecycle_proc_error} pe ON c.id = pe.courseid AND pe.workflowid = $workflow->id
                    LEFT JOIN {tool_lifecycle_process} po ON c.id = po.courseid AND po.workflowid <> $workflow->id
                    LEFT JOIN {tool_lifecycle_proc_error} peo ON c.id = peo.courseid AND peo.workflowid <> $workflow->id
                    LEFT JOIN {tool_lifecycle_delayed} d ON c.id = d.courseid
                    LEFT JOIN {tool_lifecycle_delayed_workf} dw ON c.id = dw.courseid AND dw.workflowid=$workflow->id ";

        $where .= " AND p.courseid IS NULL AND pe.courseid IS NULL ";
        if (!$workflow->includesitecourse) {
            $where .= " AND c.id <> 1 ";
        }

        if ($filterdata) {
            if (is_numeric($filterdata)) {
                $where .= " AND c.id = $filterdata ";
            } else {
                $where .= " AND ( c.fullname LIKE '%$filterdata%' OR c.shortname LIKE '%$filterdata%')";
            }
        }

        $debugsql = "SELECT " . $fields . " FROM " . $from . " WHERE " . $where;
        foreach ($whereparams as $key => $value) {
            $debugsql = str_replace(":" . $key, $value, $debugsql);
        }
        $SESSION->debugtablesql = $debugsql;

        $this->set_sql($fields, $from, $where, $whereparams);
    }

    /**
     * Build the table from the fetched data.
     *
     * Take the data returned from the db_query and go through all the rows
     * processing each col using either col_{columnname} method or other_cols
     * method or if other_cols returns NULL then put the data straight into the
     * table.
     *
     * After calling this function, remember to call close_recordset.
     * @throws \dml_exception
     */
    public function build_table() {

        if (!$this->rawdata) {
            return;
        }

        $trigger = trigger_manager::get_instance($this->triggerid);
        $lib = lib_manager::get_automatic_trigger_lib($trigger->subpluginname);
        $response = $lib->default_response();
        $course = new stdClass();
        foreach ($this->rawdata as $row) {
            // If trigger uses individual check course code get the response for the course.
            if ($lib->check_course_code()) {
                $this->checkcoursecode = true;
                $course->id = $row->courseid;
                $response = $lib->check_course($course, $this->triggerid);
            }
            if (!$row->hasprocess ?? false) {
                // Do not pick courses already part of the workflow process.
                // Add course to the list according to the trigger type and the response.
                if (
                    $this->type == 'triggerid' && $response == trigger_response::trigger() ||
                    $this->type == 'excluded' && $response == trigger_response::exclude() ||
                    $this->type == 'excluded' && $response == trigger_response::trigger() && $this->triggerexclude
                ) {
                    $row->status = $response;
                    $formattedrow = $this->format_row($row);
                    $this->add_data_keyed($formattedrow, $this->get_row_class($row));
                    $this->tablerows++;
                }
            }
        }
    }

    /**
     * Render coursefullname column.
     * @param object $row Row data.
     * @return string course link
     */
    public function col_coursefullname($row) {
        $courselink = \html_writer::link(
            course_get_url($row->courseid),
            format_string($row->coursefullname),
            ['target' => '_blank']
        );
        return $courselink . '<br><span class="secondary-info">' . format_string($row->courseshortname) . '</span>';
    }

    /**
     * Render trigger status of the course (triggered, already in process, another process, delayed).
     * @param object $row Row data.
     * @return string status
     * @throws \coding_exception
     */
    public function col_status($row) {
        $out = "";
        if ($row->hasotherwfprocess) {
            $this->otherwf++;
            $out .= \html_writer::div(
                get_string('alreadyinprocessotherworkflow', 'tool_lifecycle'),
                'text-warning'
            );
        }
        if ($row->delaycourse && $row->delaycourse > time() && !$this->triggerexclude) {
            $this->delayed++;
            $out .= \html_writer::div(get_string('delayed', 'tool_lifecycle'), 'text-info');
        }
        if ($row->status && !($row->status == trigger_response::trigger())) {
            $this->excludedbycheckcourse++;
            $out .= \html_writer::div(
                get_string('excludedbycoursecode', 'tool_lifecycle'),
                'text-warning'
            );
        }
        if ($out == "") {
            $this->triggered++;
            $out .= \html_writer::div(get_string('ok'), 'text-success');
        }
        return $out;
    }

    /**
     * Hook that can be overridden in child classes to wrap a table in a form
     * for example. Called only when there is data to display and not
     * downloading.
     */
    public function wrap_html_finish() {
        $a = new \stdClass();
        $a->otherwf = $this->otherwf;
        $a->delayed = $this->delayed;
        $a->triggered = $this->triggered;
        $a->tablerows = $this->tablerows;
        $cont = get_string('numbersotherwfordelayed', 'tool_lifecycle', $a);
        if ($this->checkcoursecode) {
            $cont .= " / " . $this->excludedbycheckcourse . " " .
                get_string('excludedbycoursecode', 'tool_lifecycle');
        }
        echo \html_writer::div($cont, 'm-3');
        echo \html_writer::div("&nbsp;&nbsp;&nbsp;" . \html_writer::link(
            new \moodle_url(
                urls::WORKFLOW_DETAILS,
                ["wf" => $this->workflowid, "showtablesql" => "1", "showdetails" => "1"]
            ),
            "&nbsp;&nbsp;&nbsp;",
            ["class" => "text-muted fs-6 text-decoration-none"]
        ));
    }

    /**
     * Prints a customized "nothing to display" message.
     */
    public function print_nothing_to_display() {
        global $OUTPUT;
        echo \html_writer::div(
            $OUTPUT->notification(get_string('nothingtodisplay', 'moodle'), 'info'),
            'm-3'
        );
        echo \html_writer::div("&nbsp;&nbsp;&nbsp;" . \html_writer::link(
            new \moodle_url(
                urls::WORKFLOW_DETAILS,
                ["wf" => $this->workflowid, "showtablesql" => "1", "showdetails" => "1"]
            ),
            "&nbsp;&nbsp;&nbsp;",
            ["class" => "text-muted fs-6 text-decoration-none"]
        ));
    }
}
