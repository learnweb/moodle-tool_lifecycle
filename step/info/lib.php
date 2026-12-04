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
 * Step subplugin for sending out information emails to the teacher (without opt-out).
 * @package lifecyclestep_info
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_lifecycle\step;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../emailbaselib.php');

/**
 * Step subplugin for sending out information emails to the teacher.
 * The step does not offer an opt-out and proceeds immediately.
 * The shared email logic is implemented in {@see email_base}.
 * @package lifecyclestep_info
 * @copyright  2026 Mahmoud Chehada, ssystems GmbH <mchehada@ssystems.de>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class info extends email_base {
    /**
     * The return value should be equivalent with the name of the subplugin folder.
     * @return string technical name of the subplugin
     */
    public function get_subpluginname() {
        return 'info';
    }

    /**
     * The info step only informs and never waits.
     * @return bool
     */
    protected function has_optout(): bool {
        return false;
    }

    /**
     * Users with this capability receive the email.
     * @return string capability name
     */
    protected function get_receive_capability(): string {
        return 'lifecyclestep/info:receiveemail';
    }
}
