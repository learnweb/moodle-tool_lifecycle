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

namespace tool_lifecycle\local\table;

use tool_lifecycle\local\manager\process_manager;
use tool_lifecycle\urls;

/**
 * Tests for active_processes_table.
 *
 * @package    tool_lifecycle
 * @copyright  2026 ISB Bayern
 * @author     Philipp Memmel
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(active_processes_table::class)]
final class active_processes_table_test extends \advanced_testcase {
    /**
     * Data provider for test_query_db.
     *
     * @return array Datasets with filter data and expected course shortnames.
     */
    public static function query_db_provider(): array {
        return [
            'no_filter' => [
                'filterdata' => null,
                'expected' => ['course1', 'course2'],
            ],
            'empty_filter' => [
                'filterdata' => ['courseid' => null, 'shortname' => null, 'fullname' => null],
                'expected' => ['course1', 'course2'],
            ],
            'shortname_filter' => [
                'filterdata' => ['courseid' => null, 'shortname' => 'course2', 'fullname' => null],
                'expected' => ['course2'],
            ],
        ];
    }

    /**
     * Test that the table query works with and without filter.
     *
     * @param array|null $filterdata Filter data passed to the table.
     * @param array $expected Expected course shortnames.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('query_db_provider')]
    public function test_query_db(?array $filterdata, array $expected): void {
        global $PAGE;
        $this->resetAfterTest();

        /** @var \tool_lifecycle_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('tool_lifecycle');
        $workflow = $generator->create_workflow();
        foreach (['course1', 'course2'] as $shortname) {
            $course = $this->getDataGenerator()->create_course(['shortname' => $shortname, 'fullname' => $shortname]);
            $process = $generator->create_process($course->id, $workflow->id);
            process_manager::proceed_process($process);
        }

        $PAGE->set_url(new \moodle_url(urls::ACTIVE_PROCESSES));
        $table = new active_processes_table('tool_lifecycle_active_processes', $filterdata ? (object) $filterdata : null);
        $table->setup();
        $table->query_db(0, false);

        $shortnames = array_column($table->rawdata, 'courseshortname');
        sort($shortnames);
        $this->assertSame($expected, $shortnames);
    }
}
