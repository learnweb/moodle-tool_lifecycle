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

$string['duration'] = 'Wartezeit';
$string['duration_help'] = 'Wie lange ein Kurs in diesem Schritt wartet, bevor er zum nächsten Schritt weitergeht. Die Wartezeit beginnt, wenn der Kurs den Schritt erreicht. Das Ende der Wartezeit wird für jeden Kurs gespeichert, Änderungen dieser Einstellung betreffen daher keine Kurse, die bereits warten.';
$string['error_duration'] = 'Die Wartezeit muss größer als null sein.';
$string['plugindescription'] = 'Hält einen Kurs für eine Wartezeit an, bevor er zum nächsten Schritt weitergeht.';
$string['pluginname'] = 'Wartezeit';
$string['privacy:metadata'] = 'Speichert keine personenbezogenen Daten';
