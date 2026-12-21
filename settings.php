<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Site defaults for new scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\local\modes;

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configselect(
        'qtype_scenario/scenariomode',
        new lang_string('scenariomode', 'qtype_scenario'),
        new lang_string('settingscenariomode_desc', 'qtype_scenario'),
        modes::DIAGNOSTIC,
        modes::scenario_menu()
    ));
    $settings->add(new admin_setting_configselect(
        'qtype_scenario/backtrackmode',
        new lang_string('backtrackmode', 'qtype_scenario'),
        new lang_string('settingbacktrackmode_desc', 'qtype_scenario'),
        modes::BACKTRACK_STRICT,
        modes::backtrack_menu()
    ));
}
