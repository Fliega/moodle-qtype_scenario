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

namespace qtype_scenario\grading;

use qtype_scenario\local\simulation;

/**
 * Grades the path of a student by outcome, critical actions, efficiency and harm.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class trajectory_grader {
    /**
     * Constructor.
     *
     * @param array $weights Weights with the keys outcome, milestones and efficiency.
     * @param float $repeatpenalty Penalty each time an action is repeated.
     * @param float $backtrackpenalty Penalty each time the student goes back.
     * @param bool $fatalzero Whether a catastrophic action sets the grade to 0.
     */
    public function __construct(
        /** @var array Weights with the keys outcome, milestones and efficiency. */
        private readonly array $weights,
        /** @var float Penalty each time an action is repeated. */
        private readonly float $repeatpenalty = 0.0,
        /** @var float Penalty each time the student goes back. */
        private readonly float $backtrackpenalty = 0.0,
        /** @var bool Whether a catastrophic action sets the grade to 0. */
        private readonly bool $fatalzero = false
    ) {
    }

    /**
     * Grade a simulation.
     *
     * @param simulation $simulation Simulation in its final state.
     * @return result
     */
    public function grade(simulation $simulation): result {
        $status = $simulation->get_status();
        $outcome = $status === simulation::STATUS_CONCLUDED ? $simulation->get_node()->outcome : 0.0;
        $milestones = $this->milestones($simulation);
        $efficiency = $this->efficiency($simulation, $outcome);
        $harm = $this->harm($simulation);
        $backtracking = $simulation->get_undo_count() * $this->backtrackpenalty;

        $fraction = $this->weighted(['outcome' => $outcome, 'milestones' => $milestones, 'efficiency' => $efficiency]);
        $fraction = min(1.0, max(0.0, $fraction - $harm - $backtracking));
        if ($this->fatalzero && $status === simulation::STATUS_FATAL) {
            $fraction = 0.0;
        }
        return new result(round($fraction, 7), $outcome, $milestones, $efficiency, $harm, $backtracking);
    }

    /**
     * Weighted mean of the components that apply, so that a scenario without resources can still reach 100%.
     *
     * @param array $components Scores by name.
     * @return float
     */
    private function weighted(array $components): float {
        $sum = 0.0;
        $total = 0.0;
        foreach ($components as $name => $score) {
            if ($score !== null) {
                $weight = (float)($this->weights[$name] ?? 0);
                $sum += $weight * $score;
                $total += $weight;
            }
        }
        return $total > 0 ? $sum / $total : 0.0;
    }

    /**
     * Share of the critical actions taken.
     *
     * @param simulation $simulation Simulation.
     * @return float|null Null if the scenario has no critical actions.
     */
    private function milestones(simulation $simulation): ?float {
        $milestones = $simulation->graph->milestones();
        if (!$milestones) {
            return null;
        }
        $taken = [];
        foreach ($simulation->get_steps() as $step) {
            $taken[$step->edge->key] = true;
        }
        return count(array_intersect_key($milestones, $taken)) / count($milestones);
    }

    /**
     * Mean efficiency over all resources. Doing nothing is not efficient, so only a solved case scores.
     *
     * @param simulation $simulation Simulation.
     * @param float $outcome Outcome score.
     * @return float|null Null if the scenario has no resources.
     */
    private function efficiency(simulation $simulation, float $outcome): ?float {
        $resources = $simulation->graph->resources;
        if (!$resources) {
            return null;
        }
        if ($outcome <= 0) {
            return 0.0;
        }
        $sum = 0.0;
        foreach ($simulation->get_spent() as $key => $spent) {
            $sum += $resources[$key]->efficiency($spent);
        }
        return $sum / count($resources);
    }

    /**
     * Penalties of the actions taken, plus the penalty for repeating actions.
     *
     * @param simulation $simulation Simulation.
     * @return float
     */
    private function harm(simulation $simulation): float {
        $harm = 0.0;
        $seen = [];
        foreach ($simulation->get_steps() as $step) {
            $harm += $step->edge->penalty;
            if (isset($seen[$step->edge->key])) {
                $harm += $this->repeatpenalty;
            }
            $seen[$step->edge->key] = true;
        }
        return $harm;
    }
}
