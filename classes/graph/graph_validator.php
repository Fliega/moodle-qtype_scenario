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
 * Looks for mistakes in the design of a scenario that is technically correct.
 *
 * Finds states and actions students can never reach, dead ends, loops without a way out and scenarios in which nobody can
 * earn full marks. {@see definition_parser} checks the structure before.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph_validator {
    /** @var int Largest number of keys listed in one message. */
    private const MAX_LISTED = 10;

    /** @var string[] Problems, ready to show. */
    private array $warnings = [];

    /** @var string[] Remarks that are not problems, ready to show. */
    private array $notices = [];

    /** @var array<string, edge> Actions whose conditions can hold. */
    private array $edges;

    /** @var array<string, edge> Actions after which the simulation goes on. */
    private array $links;

    /** @var array<string, bool> States in which a student can be while the simulation is running, as array keys. */
    private array $active;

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
        $this->check_conditions();
        $this->links = array_filter($this->edges, static fn(edge $edge): bool => $edge->type !== edge::TYPE_FATAL);
        $this->active = self::walk(self::targets($this->links), [$graph->start->key]);
        $this->check_orphans();
        $this->check_dead_ends();
        $this->check_loops();
        $this->check_full_marks();
    }

    /**
     * Problems, ready to show.
     *
     * @return string[]
     */
    public function get_warnings(): array {
        return $this->warnings;
    }

    /**
     * Remarks that are not problems, ready to show.
     *
     * @return string[]
     */
    public function get_notices(): array {
        return $this->notices;
    }

    /**
     * Find actions whose conditions can never hold, for example because of a misspelt variable.
     */
    private function check_conditions(): void {
        $changed = [];
        foreach ($this->graph->edges as $edge) {
            $changed += ($edge->effects['set'] ?? []) + ($edge->effects['add'] ?? []);
        }
        $changed = array_fill_keys(array_keys($changed), true);
        $this->edges = array_filter($this->graph->edges, static fn(edge $edge): bool => $edge->is_possible($changed));
        $this->warn('warningimpossible', array_diff_key($this->graph->edges, $this->edges));
    }

    /**
     * Find states that no path leads to.
     */
    private function check_orphans(): void {
        $reached = $this->active;
        foreach ($this->edges as $edge) {
            if (isset($this->active[$edge->from])) {
                $reached[$edge->to] = true;
            }
        }
        $this->warn('warningorphan', array_diff_key($this->graph->nodes, $reached));
    }

    /**
     * Find states without any action that are not endings.
     */
    private function check_dead_ends(): void {
        $sources = array_flip(array_column($this->edges, 'from'));
        $this->warn('warningdeadend', array_filter(
            array_diff_key($this->active, $sources),
            fn(string $key): bool => !$this->graph->nodes[$key]->is_terminal(),
            ARRAY_FILTER_USE_KEY
        ));
    }

    /**
     * Find loops that no path leaves and, in a sequential decision tree, any loop.
     */
    private function check_loops(): void {
        $links = array_filter($this->links, fn(edge $edge): bool => isset($this->active[$edge->from]));
        if ($this->scenariomode === modes::WORKFLOW) {
            $this->warn('warningcycle', self::on_cycle($links));
        }

        $exits = array_keys(array_filter($this->graph->nodes, static fn(node $node): bool => $node->is_terminal()));
        foreach (array_diff_key($this->edges, $this->links) as $fatal) {
            $exits[] = $fatal->from;
        }
        $backwards = [];
        foreach ($links as $edge) {
            $backwards[$edge->to][] = $edge->from;
        }
        $free = self::walk($backwards, $exits);
        $this->warn('warningnoexit', self::on_cycle(array_filter(
            $links,
            fn(edge $edge): bool => !isset($free[$edge->from]) && !$this->uses_up_resources($edge)
        )));
    }

    /**
     * Check that the reference solution works and that full marks are possible.
     */
    private function check_full_marks(): void {
        if ($this->graph->optimalpath) {
            $simulation = new simulation($this->graph, $this->scenariomode, modes::BACKTRACK_STRICT);
            if (!$simulation->take_reference()) {
                $this->warnings[] = get_string('warningreference', 'qtype_scenario');
            } else {
                $fraction = $this->grader->grade($simulation)->fraction;
                if ($fraction >= solver::FULL_MARKS) {
                    return;
                }
                $percent = format_float($fraction * 100, 2, true, true);
                $this->warnings[] = get_string('warningreferencegrade', 'qtype_scenario', $percent);
            }
        }
        $possible = (new solver($this->graph, $this->scenariomode, $this->grader))->can_reach_full_marks();
        if ($possible === false) {
            $this->warnings[] = get_string('warningunwinnable', 'qtype_scenario');
        } else if ($possible === null) {
            $this->notices[] = get_string('noticeunsure', 'qtype_scenario');
        }
    }

    /**
     * Whether repeating an action ends the simulation at some point because a resource runs out.
     *
     * @param edge $edge Action.
     * @return bool
     */
    private function uses_up_resources(edge $edge): bool {
        return $this->scenariomode === modes::RESOURCE && $edge->costs && max($edge->costs) > 0;
    }

    /**
     * Record a problem if there are items that have it.
     *
     * @param string $identifier Language string.
     * @param array $items Items by key.
     */
    private function warn(string $identifier, array $items): void {
        if (!$items) {
            return;
        }
        $keys = array_map(static fn($key): string => '"' . s((string)$key) . '"', array_keys($items));
        $list = implode(', ', array_slice($keys, 0, self::MAX_LISTED));
        if (count($keys) > self::MAX_LISTED) {
            $list .= ', ...';
        }
        $this->warnings[] = get_string($identifier, 'qtype_scenario', $list);
    }

    /**
     * Neighbours of each state.
     *
     * @param edge[] $edges Actions.
     * @return array<string, string[]>
     */
    private static function targets(array $edges): array {
        $targets = [];
        foreach ($edges as $edge) {
            $targets[$edge->from][] = $edge->to;
        }
        return $targets;
    }

    /**
     * All states that can be reached from some states, including these.
     *
     * @param array[] $neighbours Lists of neighbours by state key.
     * @param string[] $queue States to start from.
     * @return array<string, bool> Keys of the states as array keys.
     */
    private static function walk(array $neighbours, array $queue): array {
        $seen = array_fill_keys($queue, true);
        while ($queue) {
            foreach ($neighbours[array_pop($queue)] ?? [] as $key) {
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $queue[] = $key;
                }
            }
        }
        return $seen;
    }

    /**
     * States from which a path leads back to the same state.
     *
     * @param edge[] $edges Actions to consider.
     * @return array<string, bool> Keys of the states as array keys.
     */
    private static function on_cycle(array $edges): array {
        $targets = self::targets($edges);
        $found = [];
        foreach ($targets as $key => $next) {
            if (isset(self::walk($targets, $next)[$key])) {
                $found[$key] = true;
            }
        }
        return $found;
    }
}
