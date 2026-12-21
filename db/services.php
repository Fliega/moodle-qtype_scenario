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
 * Web services of the scenario question type.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'qtype_scenario_check_scenario' => [
        'classname' => \qtype_scenario\external\check_scenario::class,
        'description' => 'Check a scenario definition while it is being edited.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'qtype_scenario_submit_step' => [
        'classname' => \qtype_scenario\external\submit_step::class,
        'description' => 'Take an action in a scenario question, or take the last one back.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
