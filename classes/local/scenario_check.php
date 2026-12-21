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

namespace qtype_scenario\local;

use qtype_scenario\graph\definition_parser;
use qtype_scenario\graph\graph_validator;
use qtype_scenario\grading\trajectory_grader;

/**
 * Runs every check on a scenario definition with the settings of the question, for the form and the editor.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scenario_check {
    /** @var string[] Structural errors; the scenario cannot be saved while there are any. */
    public readonly array $errors;

    /** @var string[] Design problems that the author has to confirm. */
    public readonly array $warnings;

    /** @var string[] Remarks that are not problems. */
    public readonly array $notices;

    /**
     * Constructor.
     *
     * @param string $json Scenario definition.
     * @param string $scenariomode Simulation mode, see {@see modes}.
     * @param float[] $weights Grading weights by component name.
     * @param float $repeatpenalty Penalty for repeating an action.
     */
    public function __construct(string $json, string $scenariomode, array $weights, float $repeatpenalty) {
        $parser = new definition_parser($json);
        $graph = $parser->get_graph();
        $this->errors = $parser->get_errors();
        if ($graph === null) {
            $this->warnings = [];
            $this->notices = [];
            return;
        }
        if (!in_array($scenariomode, modes::SCENARIO_MODES, true)) {
            $scenariomode = modes::DIAGNOSTIC;
        }
        $validator = new graph_validator($graph, $scenariomode, new trajectory_grader($weights, $repeatpenalty));
        $this->warnings = $validator->get_warnings();
        $this->notices = $validator->get_notices();
    }

    /**
     * The check for the values of the editing form.
     *
     * @param array $values Form values: scenario, scenariomode, the weights and repeatpenalty, as posted.
     * @param string[] $weightnames Names of the grading components.
     * @return self
     */
    public static function from_form(array $values, array $weightnames): self {
        $weights = [];
        foreach ($weightnames as $name) {
            $weights[$name] = (float)unformat_float($values['weight' . $name] ?? 0);
        }
        return new self(
            (string)($values['scenario'] ?? ''),
            (string)($values['scenariomode'] ?? modes::DIAGNOSTIC),
            $weights,
            (float)unformat_float($values['repeatpenalty'] ?? 0)
        );
    }

    /**
     * Whether the definition can be read.
     *
     * @return bool
     */
    public function is_valid(): bool {
        return !$this->errors;
    }
}
