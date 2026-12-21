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

namespace qtype_scenario\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_scenario\local\modes;
use qtype_scenario\local\scenario_check;

/**
 * Checks a scenario definition while it is being edited, so the editor can show problems without a page reload.
 *
 * Nothing is stored. The caller must be able to add or edit questions in the given context.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class check_scenario extends external_api {
    /** @var string[] Any of these lets a user run the check. */
    private const CAPABILITIES = ['moodle/question:add', 'moodle/question:editmine', 'moodle/question:editall'];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question bank'),
            'scenario' => new external_value(PARAM_RAW, 'Scenario definition as JSON'),
            'scenariomode' => new external_value(PARAM_ALPHA, 'Simulation mode', VALUE_DEFAULT, modes::DIAGNOSTIC),
            'weightoutcome' => new external_value(PARAM_FLOAT, 'Weight of the outcome', VALUE_DEFAULT, 0.5),
            'weightmilestones' => new external_value(PARAM_FLOAT, 'Weight of the critical actions', VALUE_DEFAULT, 0.3),
            'weightefficiency' => new external_value(PARAM_FLOAT, 'Weight of the efficiency', VALUE_DEFAULT, 0.2),
            'repeatpenalty' => new external_value(PARAM_FLOAT, 'Penalty for repeating an action', VALUE_DEFAULT, 0.0),
        ]);
    }

    /**
     * Run the checks.
     *
     * @param int $contextid Context of the question bank.
     * @param string $scenario Definition.
     * @param string $scenariomode Simulation mode.
     * @param float $weightoutcome Weight of the outcome.
     * @param float $weightmilestones Weight of the critical actions.
     * @param float $weightefficiency Weight of the efficiency.
     * @param float $repeatpenalty Penalty for repeating an action.
     * @return array Errors, warnings and notices.
     */
    public static function execute(
        int $contextid,
        string $scenario,
        string $scenariomode = modes::DIAGNOSTIC,
        float $weightoutcome = 0.5,
        float $weightmilestones = 0.3,
        float $weightefficiency = 0.2,
        float $repeatpenalty = 0.0
    ): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'scenario' => $scenario,
            'scenariomode' => $scenariomode,
            'weightoutcome' => $weightoutcome,
            'weightmilestones' => $weightmilestones,
            'weightefficiency' => $weightefficiency,
            'repeatpenalty' => $repeatpenalty,
        ]);
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        if (!has_any_capability(self::CAPABILITIES, $context)) {
            throw new \required_capability_exception($context, self::CAPABILITIES[0], 'nopermissions', '');
        }

        $check = new scenario_check(
            $params['scenario'],
            $params['scenariomode'],
            [
                'outcome' => self::fraction($params['weightoutcome']),
                'milestones' => self::fraction($params['weightmilestones']),
                'efficiency' => self::fraction($params['weightefficiency']),
            ],
            self::fraction($params['repeatpenalty'])
        );
        return ['errors' => $check->errors, 'warnings' => $check->warnings, 'notices' => $check->notices];
    }

    /**
     * A number limited to the range from 0 to 1.
     *
     * @param float $value Number.
     * @return float
     */
    private static function fraction(float $value): float {
        return max(0.0, min(1.0, $value));
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $messages = static fn(string $what): external_multiple_structure => new external_multiple_structure(
            new external_value(PARAM_RAW, 'Message, ready to show'),
            $what
        );
        return new external_single_structure([
            'errors' => $messages('Errors that prevent saving'),
            'warnings' => $messages('Design problems the author has to confirm'),
            'notices' => $messages('Remarks that are not problems'),
        ]);
    }
}
