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

declare(strict_types=1);

namespace qtype_scenario\event;

/**
 * A student took an action in a scenario.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class step_taken extends simulation_event {
    #[\Override]
    public static function get_name() {
        return get_string('eventstep_taken', 'qtype_scenario');
    }

    #[\Override]
    public function get_description() {
        return "The user with id '{$this->userid}' took the action '{$this->other['action']}'"
            . " and reached the state '{$this->other['state']}'"
            . " in the scenario question with id '{$this->objectid}'.";
    }
}
