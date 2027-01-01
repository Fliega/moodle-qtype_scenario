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

use qtype_scenario\graph\edge;
use qtype_scenario\graph\graph;
use qtype_scenario\graph\node;

/**
 * State machine that runs a scenario.
 *
 * The state always comes from replaying a log of actions, and an action that is not possible in the current state is
 * refused. A log therefore can never describe a path the scenario does not allow.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class simulation {
    /** @var string The student can still act. */
    public const STATUS_RUNNING = 'running';

    /** @var string An ending was reached. */
    public const STATUS_CONCLUDED = 'concluded';

    /** @var string A resource ran out. */
    public const STATUS_EXHAUSTED = 'exhausted';

    /** @var string A catastrophic action was taken. */
    public const STATUS_FATAL = 'fatal';

    /** @var string No action is possible in the current state. */
    public const STATUS_STUCK = 'stuck';

    /** @var int Largest number of log entries, so that endless loops cannot fill the database. */
    public const MAX_LOG = 500;

    /** @var int Largest length of a typed text. */
    public const MAX_TEXT = 1000;

    /** @var step[] Actions that count, without the ones taken back. */
    private array $steps = [];

    /** @var array[] Everything the student did, including going back. */
    private array $log = [];

    /** @var step[] Actions the student took back, in the order of going back. */
    private array $undone = [];

    /**
     * Constructor.
     *
     * @param graph $graph Scenario.
     * @param string $scenariomode Simulation mode, see {@see modes}.
     * @param string $backtrackmode Backtracking mode, see {@see modes}.
     */
    public function __construct(
        /** @var graph Scenario. */
        public readonly graph $graph,
        /** @var string Simulation mode. */
        private readonly string $scenariomode,
        /** @var string Backtracking mode. */
        private readonly string $backtrackmode
    ) {
    }

    /**
     * Replay a stored log. Replay stops at the first entry that is not possible.
     *
     * @param string|null $log Log written by {@see get_log()}.
     * @return self This simulation.
     */
    public function replay(?string $log): self {
        $entries = json_decode((string)$log, true);
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (!is_array($entry) || !$this->replay_entry($entry)) {
                break;
            }
        }
        return $this;
    }

    /**
     * Take an action.
     *
     * @param string $edgekey Key of the action.
     * @param string $text Text typed by the student, for typed actions.
     * @return bool False if the action is not possible now.
     */
    public function take(string $edgekey, string $text = ''): bool {
        $edge = $this->get_available_edges()[$edgekey] ?? null;
        if ($edge === null || \core_text::strlen($text) > self::MAX_TEXT) {
            return false;
        }
        if ($edge->is_typed() && $this->find_typed($text) !== $edge) {
            return false;
        }

        $spent = $this->get_path_spent();
        foreach ($edge->costs as $resource => $cost) {
            $spent[$resource] = max(0.0, $spent[$resource] + $cost);
        }
        $entry = ['e' => $edge->key];
        if ($edge->is_typed()) {
            $entry['t'] = $text;
        }
        $this->steps[] = new step(
            $edge,
            $this->graph->nodes[$edge->to],
            $edge->apply_effects($this->get_vars()),
            $spent,
            $entry['t'] ?? ''
        );
        $this->log[] = $entry;
        return true;
    }

    /**
     * Take the action that a typed text triggers.
     *
     * @param string $text Text typed by the student.
     * @return bool False if the text triggers no action.
     */
    public function take_text(string $text): bool {
        $edge = $this->find_typed($text);
        return $edge !== null && $this->take($edge->key, $text);
    }

    /**
     * Take the actions of the reference solution.
     *
     * @return bool Whether all of them were possible and led to an ending.
     */
    public function take_reference(): bool {
        foreach ($this->graph->optimalpath as $key) {
            if (!$this->take($key, $this->graph->edges[$key]->sample_text())) {
                return false;
            }
        }
        return $this->get_status() === self::STATUS_CONCLUDED;
    }

    /**
     * Take back the last action. The action no longer counts, but going back with a penalty can use up resources.
     *
     * @return bool False if going back is not allowed now.
     */
    public function undo(): bool {
        if (!$this->can_undo()) {
            return false;
        }
        $this->undone[] = array_pop($this->steps);
        $this->log[] = ['u' => 1];
        return true;
    }

    /**
     * Whether the last action can be taken back. Once the simulation ended, only free backtracking allows it.
     *
     * @return bool
     */
    public function can_undo(): bool {
        if (!$this->steps || count($this->log) >= self::MAX_LOG) {
            return false;
        }
        return match ($this->backtrackmode) {
            modes::BACKTRACK_FREE => true,
            modes::BACKTRACK_PENALIZED => in_array($this->get_status(), [self::STATUS_RUNNING, self::STATUS_STUCK], true),
            default => false,
        };
    }

    /**
     * Actions the student can take now, typed ones included.
     *
     * @return array<string, edge>
     */
    public function get_available_edges(): array {
        if ($this->is_halted() || count($this->log) >= self::MAX_LOG) {
            return [];
        }
        $vars = $this->get_vars();
        return array_filter(
            $this->graph->edges_from($this->get_node()->key),
            static fn(edge $edge): bool => $edge->is_available($vars)
        );
    }

    /**
     * One of the STATUS constants.
     *
     * @return string
     */
    public function get_status(): string {
        return match (true) {
            $this->is_fatal() => self::STATUS_FATAL,
            $this->get_node()->is_terminal() => self::STATUS_CONCLUDED,
            $this->is_exhausted() => self::STATUS_EXHAUSTED,
            !$this->get_available_edges() => self::STATUS_STUCK,
            default => self::STATUS_RUNNING,
        };
    }

    /**
     * The current state.
     *
     * @return node
     */
    public function get_node(): node {
        return $this->steps ? end($this->steps)->node : $this->graph->start;
    }

    /**
     * The actions that count, in order.
     *
     * @return step[]
     */
    public function get_steps(): array {
        return $this->steps;
    }

    /**
     * Current state variables.
     *
     * @return array<string, int|float|string>
     */
    public function get_vars(): array {
        return $this->steps ? end($this->steps)->vars : [];
    }

    /**
     * Amount used per resource by the actions that count and by going back.
     *
     * @return array<string, float>
     */
    public function get_spent(): array {
        $spent = $this->get_path_spent();
        if ($this->backtrackmode === modes::BACKTRACK_PENALIZED) {
            foreach ($this->graph->resources as $key => $resource) {
                $spent[$key] += $this->get_undo_count() * $resource->backtrackcost;
            }
        }
        return $spent;
    }

    /**
     * How often the student went back.
     *
     * @return int
     */
    public function get_undo_count(): int {
        return count($this->undone);
    }

    /**
     * The actions the student took back, in the order of going back.
     *
     * @return step[]
     */
    public function get_undone_steps(): array {
        return $this->undone;
    }

    /**
     * Whether the last thing the student did is the given one.
     *
     * @param string $action take, text or undo, as in the step service.
     * @param string $edgekey Key of the action, for take.
     * @param string $text Typed text, for text.
     * @return bool
     */
    public function ends_with(string $action, string $edgekey, string $text): bool {
        $last = $this->log ? end($this->log) : [];
        return match ($action) {
            'undo' => isset($last['u']),
            'text' => $text !== '' && ($last['t'] ?? null) === $text,
            default => ($last['e'] ?? null) === $edgekey && !isset($last['t']),
        };
    }

    /**
     * The log to store with the attempt.
     *
     * @return string JSON.
     */
    public function get_log(): string {
        return json_encode($this->log, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * Amount used per resource by the actions that count.
     *
     * @return array<string, float>
     */
    private function get_path_spent(): array {
        return $this->steps ? end($this->steps)->spent : array_map(static fn(): float => 0.0, $this->graph->resources);
    }

    /**
     * Repeat one entry of a log.
     *
     * @param array $entry Entry.
     * @return bool False if it is not possible.
     */
    private function replay_entry(array $entry): bool {
        if (isset($entry['u'])) {
            return $this->undo();
        }
        $key = $entry['e'] ?? '';
        $text = $entry['t'] ?? '';
        return is_scalar($key) && is_scalar($text) && $this->take((string)$key, (string)$text);
    }

    /**
     * The first typed action that a text triggers.
     *
     * @param string $text Typed text.
     * @return edge|null
     */
    private function find_typed(string $text): ?edge {
        foreach ($this->get_available_edges() as $edge) {
            if ($edge->matches_text($text)) {
                return $edge;
            }
        }
        return null;
    }

    /**
     * Whether the simulation ended.
     *
     * @return bool
     */
    private function is_halted(): bool {
        return $this->is_fatal() || $this->get_node()->is_terminal() || $this->is_exhausted();
    }

    /**
     * Whether the last action was catastrophic.
     *
     * @return bool
     */
    private function is_fatal(): bool {
        return $this->steps && end($this->steps)->edge->type === edge::TYPE_FATAL;
    }

    /**
     * Whether a resource ran out. Only resource-constrained scenarios end because of it.
     *
     * @return bool
     */
    private function is_exhausted(): bool {
        if ($this->scenariomode !== modes::RESOURCE) {
            return false;
        }
        foreach ($this->get_spent() as $key => $spent) {
            if ($spent >= $this->graph->resources[$key]->limit) {
                return true;
            }
        }
        return false;
    }
}
