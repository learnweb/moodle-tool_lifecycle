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
 * Step subplugin for sending out emails to the teacher.
 * @package lifecyclestep_email
 * @copyright  2017 Tobias Reischmann WWU
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_lifecycle\step;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../emailbaselib.php');

define('EMAIL_PROCDATA_KEY_KEEP', 'keep');

/**
 * Step subplugin for sending out emails to the teacher, who can opt out (keep the course).
 * The shared email logic is implemented in {@see email_base}.
 * @package lifecyclestep_email
 * @copyright  2017 Tobias Reischmann WWU
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class email extends email_base {
    /**
     * The return value should be equivalent with the name of the subplugin folder.
     * @return string technical name of the subplugin
     */
    public function get_subpluginname() {
        return 'email';
    }

    /**
     * The email step waits for the response of the teachers.
     * @return bool
     */
    protected function has_optout(): bool {
        return true;
    }

    /**
     * Teachers with this capability receive the email and can keep the course.
     * @return string capability name
     */
    protected function get_receive_capability(): string {
        return 'lifecyclestep/email:preventdeletion';
    }
}
