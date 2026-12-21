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
 * Test helper for the scenario question type.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\graph\starter;

/**
 * Test helper for the scenario question type.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_test_helper extends question_test_helper {
    #[\Override]
    public function get_test_questions() {
        return ['server'];
    }

    /**
     * Form data of the server scenario.
     *
     * @return stdClass
     */
    public function get_scenario_question_form_data_server(): stdClass {
        return (object)[
            'name' => 'Server down',
            'questiontext' => ['text' => 'Restore the web shop.', 'format' => FORMAT_HTML],
            'generalfeedback' => ['text' => 'Look for evidence first.', 'format' => FORMAT_HTML],
            'defaultmark' => 1,
            'penalty' => 0,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'scenariomode' => 'diagnostic',
            'backtrackmode' => 'strict',
            'backtrackpenalty' => 0.1,
            'repeatpenalty' => 0,
            'fatalzero' => 0,
            'weightoutcome' => 0.5,
            'weightmilestones' => 0.3,
            'weightefficiency' => 0.2,
            'scenario' => starter::graph()->to_json(),
        ];
    }
}
