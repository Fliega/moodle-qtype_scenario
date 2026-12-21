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

namespace qtype_scenario\graph;

use qtype_scenario\grading\trajectory_grader;
use qtype_scenario\local\modes;
use qtype_scenario\local\simulation;

/**
 * Searches for a path that earns full marks.
 *
 * Runs the real state machine and the real grader, so its answer always agrees with what students get.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class solver {
    /** @var int Largest number of actions to try, so that a large scenario cannot block the editing form. */
    public const MAX_TRIES = 5000;

    /** @var float Grades from here on count as full marks, because grades are rounded. */
    public const FULL_MARKS = 0.999999;

    /** @var bool Whether an action can give back resources. */
    private readonly bool $refunds;

    /** @var bool Whether the amounts used make a difference. */
    private readonly bool $spentmatters;

    /** @var bool Whether using more than the optimal amount costs marks. */
    private readonly bool $efficiencymatters;

    /**
     * Constructor.
     *
     * @param graph $graph Scenario.
     * @param string $scenariomode Simulation mode, see {@see modes}.
     * @param trajectory_grader $grader Grader with the settings of the question.
     */
    public function __construct(
        /** @var graph Scenario. */
        private readonly graph $graph,
        /** @var string Simulation mode. */
        private readonly string $scenariomode,
        /** @var trajectory_grader Grader with the settings of the question. */
        private readonly trajectory_grader $grader
    ) {
        $this->refunds = (bool)array_filter(
            $graph->edges,
            static fn(edge $edge): bool => $edge->costs && min($edge->costs) < 0
        );
        $this->efficiencymatters = $graph->resources && ($grader->weights['efficiency'] ?? 0) > 0;
        $this->spentmatters = $this->efficiencymatters || $scenariomode === modes::RESOURCE;
    }

    /**
     * Whether some path earns full marks.
     *
     * @return bool|null Null if the scenario is too large to be sure.
     */
    public function can_reach_full_marks(): ?bool {
        $stack = [new simulation($this->graph, $this->scenariomode, modes::BACKTRACK_STRICT)];
        $seen = [];
        $tries = 0;
        $complete = true;
        while ($stack) {
            $simulation = array_pop($stack);
            if ($this->grader->grade($simulation)->fraction >= self::FULL_MARKS) {
                return true;
            }
            foreach ($this->promising_edges($simulation) as $edge) {
                if (++$tries > self::MAX_TRIES) {
                    return null;
                }
                $next = clone $simulation;
                if (!$next->take($edge->key, $edge->sample_text())) {
                    // Another typed action catches the sample text, but not necessarily every text.
                    $complete = false;
                    continue;
                }
                $state = $this->fingerprint($next);
                if (!isset($seen[$state]) && !$this->is_wasteful($next)) {
                    $seen[$state] = true;
                    $stack[] = $next;
                }
            }
        }
        return $complete ? false : null;
    }

    /**
     * Actions that can be part of a path with full marks.
     *
     * @param simulation $simulation Simulation.
     * @return edge[]
     */
    private function promising_edges(simulation $simulation): array {
        $taken = $this->grader->repeatpenalty > 0 ? $this->taken($simulation) : [];
        return array_filter(
            $simulation->get_available_edges(),
            fn(edge $edge): bool => $edge->penalty <= 0 && !isset($taken[$edge->key]) && !$this->is_idle($edge)
        );
    }

    /**
     * Whether an action changes nothing that could help.
     *
     * @param edge $edge Action.
     * @return bool
     */
    private function is_idle(edge $edge): bool {
        return $edge->from === $edge->to
            && $edge->type === edge::TYPE_NORMAL
            && !$edge->effects
            && !($edge->costs && min($edge->costs) < 0);
    }

    /**
     * Whether so much was used that full marks are out of reach.
     *
     * @param simulation $simulation Simulation.
     * @return bool
     */
    private function is_wasteful(simulation $simulation): bool {
        if ($this->refunds || !$this->efficiencymatters) {
            return false;
        }
        foreach ($simulation->get_spent() as $key => $spent) {
            if ($this->graph->resources[$key]->efficiency($spent) < 1.0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Everything that decides what can still happen. Two simulations with the same fingerprint have the same future.
     *
     * @param simulation $simulation Simulation.
     * @return string
     */
    private function fingerprint(simulation $simulation): string {
        $taken = $this->taken($simulation);
        if ($this->grader->repeatpenalty <= 0) {
            $taken = array_intersect_key($taken, $this->graph->milestones());
        }
        $vars = $simulation->get_vars();
        ksort($taken);
        ksort($vars);
        return serialize([
            $simulation->get_node()->key,
            $simulation->get_status(),
            $vars,
            array_keys($taken),
            $this->spentmatters ? $simulation->get_spent() : [],
        ]);
    }

    /**
     * Actions taken so far.
     *
     * @param simulation $simulation Simulation.
     * @return array<string, bool> Keys of the actions as array keys.
     */
    private function taken(simulation $simulation): array {
        $taken = [];
        foreach ($simulation->get_steps() as $step) {
            $taken[$step->edge->key] = true;
        }
        return $taken;
    }
}
