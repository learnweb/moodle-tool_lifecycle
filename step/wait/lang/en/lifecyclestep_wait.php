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
 * Lang strings for the waiting period step.
 *
 * @package    lifecyclestep_wait
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['duration'] = 'Waiting period';
$string['duration_help'] = 'How long a course waits in this step before it proceeds to the next step. The waiting period starts when the course enters the step. The end of the waiting period is stored for each course, so changing this setting does not affect courses which are already waiting.';
$string['error_duration'] = 'The waiting period must be greater than zero.';
$string['plugindescription'] = 'Holds a course for a waiting period before it proceeds to the next step.';
$string['pluginname'] = 'Waiting period';
$string['privacy:metadata'] = 'Does not store any personal data';
