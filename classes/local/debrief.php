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

/**
 * Judges each action of a finished path, and compares the path with the teacher's reference solution.
 *
 * Holds no output code, so the verdicts can be tested without a page.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class debrief {
    /** @var string The action ended the simulation with a catastrophe. */
    public const VERDICT_FATAL = 'fatal';

    /** @var string The action was harmful or carries a penalty. */
    public const VERDICT_HARM = 'harm';

    /** @var string The action had been taken before. */
    public const VERDICT_REPEATED = 'repeated';

    /** @var string A critical action. */
    public const VERDICT_MILESTONE = 'milestone';

    /** @var string Part of the reference solution. */
    public const VERDICT_OPTIMAL = 'optimal';

    /** @var string Not part of the reference solution, and it used resources. */
    public const VERDICT_COSTLY = 'costly';

    /** @var string Not part of the reference solution. */
    public const VERDICT_DETOUR = 'detour';

    /** @var string Nothing to say: there is no reference solution and the action did no harm. */
    public const VERDICT_NEUTRAL = 'neutral';

    /** @var array<string, string> Colour level of each verdict. */
    public const LEVELS = [
        self::VERDICT_FATAL => 'danger',
        self::VERDICT_HARM => 'danger',
        self::VERDICT_REPEATED => 'warning',
        self::VERDICT_MILESTONE => 'success',
        self::VERDICT_OPTIMAL => 'success',
        self::VERDICT_COSTLY => 'warning',
        self::VERDICT_DETOUR => 'warning',
        self::VERDICT_NEUTRAL => 'neutral',
    ];

    /** @var array<string, bool> Keys of the actions of the reference solution. */
    private array $reference = [];

    /**
     * Constructor.
     *
     * @param simulation $simulation The student's simulation in its final state.
     * @param simulation|null $optimal The simulation after the reference solution, null if there is none.
     */
    public function __construct(
        /** @var simulation The student's simulation in its final state. */
        public readonly simulation $simulation,
        /** @var simulation|null The simulation after the reference solution. */
        public readonly ?simulation $optimal
    ) {
        foreach ($optimal ? $optimal->get_steps() : [] as $step) {
            $this->reference[$step->edge->key] = true;
        }
    }

    /**
     * The student's actions with a verdict and the resources each one used.
     *
     * @return array[] Each with the keys number, step, verdict, level and deltas (amount used per resource).
     */
    public function audit(): array {
        $rows = [];
        $seen = [];
        $before = array_map(static fn(): float => 0.0, $this->simulation->graph->resources);
        foreach ($this->simulation->get_steps() as $index => $step) {
            $deltas = [];
            foreach ($step->spent as $key => $spent) {
                $deltas[$key] = round($spent - ($before[$key] ?? 0.0), 7);
            }
            $verdict = $this->verdict($step->edge, isset($seen[$step->edge->key]), $deltas);
            $rows[] = [
                'number' => $index + 1,
                'step' => $step,
                'verdict' => $verdict,
                'level' => self::LEVELS[$verdict],
                'deltas' => $deltas,
            ];
            $seen[$step->edge->key] = true;
            $before = $step->spent;
        }
        return $rows;
    }

    /**
     * The actions of the reference solution, each marked if the student took it too.
     *
     * @return array[] Each with the keys number, step and taken.
     */
    public function comparison(): array {
        $taken = $this->taken();
        $rows = [];
        foreach ($this->optimal ? $this->optimal->get_steps() : [] as $index => $step) {
            $rows[] = ['number' => $index + 1, 'step' => $step, 'taken' => isset($taken[$step->edge->key])];
        }
        return $rows;
    }

    /**
     * The critical actions the student did not take.
     *
     * @return edge[]
     */
    public function missed_milestones(): array {
        return array_values(array_diff_key($this->simulation->graph->milestones(), $this->taken()));
    }

    /**
     * Whether the student followed the reference solution exactly.
     *
     * @return bool
     */
    public function is_optimal(): bool {
        if (!$this->optimal) {
            return false;
        }
        $keys = static fn(simulation $simulation): array => array_map(
            static fn(step $step): string => $step->edge->key,
            $simulation->get_steps()
        );
        return $keys($this->simulation) === $keys($this->optimal);
    }

    /**
     * Verdict on one action.
     *
     * @param edge $edge Action.
     * @param bool $repeated Whether it had been taken before.
     * @param float[] $deltas Amount used per resource.
     * @return string One of the VERDICT constants.
     */
    private function verdict(edge $edge, bool $repeated, array $deltas): string {
        if ($edge->type === edge::TYPE_FATAL) {
            return self::VERDICT_FATAL;
        }
        if ($edge->type === edge::TYPE_HARM || $edge->penalty > 0) {
            return self::VERDICT_HARM;
        }
        if ($repeated) {
            return self::VERDICT_REPEATED;
        }
        if ($edge->type === edge::TYPE_MILESTONE) {
            return self::VERDICT_MILESTONE;
        }
        if (!$this->optimal) {
            return self::VERDICT_NEUTRAL;
        }
        if (isset($this->reference[$edge->key])) {
            return self::VERDICT_OPTIMAL;
        }
        return max([0.0, ...array_values($deltas)]) > 0 ? self::VERDICT_COSTLY : self::VERDICT_DETOUR;
    }

    /**
     * Keys of the actions the student took.
     *
     * @return array<string, bool>
     */
    private function taken(): array {
        $taken = [];
        foreach ($this->simulation->get_steps() as $step) {
            $taken[$step->edge->key] = true;
        }
        return $taken;
    }
}
