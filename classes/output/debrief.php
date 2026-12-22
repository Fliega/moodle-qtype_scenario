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

namespace qtype_scenario\output;

use qtype_scenario\grading\result;
use qtype_scenario\graph\edge;
use qtype_scenario\graph\meter;
use qtype_scenario\local\debrief as debrief_service;
use qtype_scenario\local\simulation;
use qtype_scenario\local\step;

/**
 * Template data of the review: the decision audit with the grade, and the comparison with the reference solution.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class debrief {
    /** @var \qtype_scenario_question Question. */
    private \qtype_scenario_question $question;

    /**
     * Constructor.
     *
     * @param \question_attempt $qa Question attempt.
     * @param debrief_service $debrief Verdicts on the path.
     * @param result $result Grade of the path.
     * @param bool $showmarks Whether to show the grade and the scores of the endings.
     */
    public function __construct(
        /** @var \question_attempt Question attempt. */
        private readonly \question_attempt $qa,
        /** @var debrief_service Verdicts on the path. */
        private readonly debrief_service $debrief,
        /** @var result Grade of the path. */
        private readonly result $result,
        /** @var bool Whether to show the grade and the scores of the endings. */
        private readonly bool $showmarks
    ) {
        $this->question = $qa->get_question();
    }

    /**
     * Data of the decision audit template.
     *
     * @return array
     */
    public function export_audit(): array {
        $simulation = $this->debrief->simulation;
        $rows = [];
        foreach ($this->debrief->audit() as $row) {
            /** @var step $step */
            $step = $row['step'];
            $rows[] = [
                'number' => $row['number'],
                'label' => $this->question->fill_in($step->edge->label),
                'text' => $step->text,
                'verdict' => $row['verdict'],
                'verdicttext' => get_string('verdict_' . $row['verdict'], 'qtype_scenario'),
                'level' => $row['level'],
                'deltas' => $this->deltas($row['deltas']),
                'leadsto' => get_string('leadsto', 'qtype_scenario', $this->question->fill_in($step->node->title)),
                'feedback' => $step->edge->feedback === '' ? '' : $this->format($step->edge->feedback),
            ];
        }
        $undone = array_map(
            fn(step $step): string => $this->question->fill_in($step->edge->label),
            $simulation->get_undone_steps()
        );
        return [
            'uniqid' => $this->uniqid(),
            'ending' => $this->ending($simulation),
            'steps' => $rows,
            'hassteps' => !empty($rows),
            'undone' => $undone,
            'hasundone' => !empty($undone),
            'hasgrade' => $this->showmarks,
            'grade' => $this->showmarks ? $this->grade() : null,
        ];
    }

    /**
     * Data of the comparison template.
     *
     * @return array
     */
    public function export_comparison(): array {
        $optimal = $this->debrief->optimal;
        $rows = [];
        foreach ($this->debrief->comparison() as $row) {
            /** @var step $step */
            $step = $row['step'];
            $rows[] = [
                'number' => $row['number'],
                'label' => $this->question->fill_in($step->edge->label),
                'text' => $step->text,
                'milestone' => $step->edge->type === edge::TYPE_MILESTONE,
                'taken' => $row['taken'],
                'leadsto' => get_string('leadsto', 'qtype_scenario', $this->question->fill_in($step->node->title)),
                'feedback' => $step->edge->feedback === '' ? '' : $this->format($step->edge->feedback),
            ];
        }
        $missed = [];
        foreach ($this->debrief->missed_milestones() as $edge) {
            $missed[] = [
                'label' => $this->question->fill_in($edge->label),
                'feedback' => $edge->feedback === '' ? '' : $this->format($edge->feedback),
            ];
        }
        return [
            'uniqid' => $this->uniqid(),
            'hasreference' => $optimal !== null,
            'followed' => $this->debrief->is_optimal(),
            'steps' => $rows,
            'yours' => $this->ending($this->debrief->simulation),
            'reference' => $optimal ? $this->ending($optimal) : null,
            'resources' => $optimal ? $this->resources($optimal) : [],
            'hasresources' => $optimal !== null && !empty($this->debrief->simulation->graph->resources),
            'missed' => $missed,
            'hasmissed' => !empty($missed),
        ];
    }

    /**
     * How a simulation ended.
     *
     * @param simulation $simulation Simulation.
     * @return array
     */
    private function ending(simulation $simulation): array {
        $status = $simulation->get_status();
        $concluded = $status === simulation::STATUS_CONCLUDED;
        $node = $simulation->get_node();
        $ending = [
            'title' => $this->question->fill_in($node->title),
            'concluded' => $concluded,
            'outcome' => $concluded && $this->showmarks ? self::percent($node->outcome) : '',
            'message' => get_string('debriefstatus_' . $status, 'qtype_scenario'),
        ];
        $string = $this->showmarks ? 'debriefending' : 'debriefendingtitle';
        $ending['summary'] = $concluded ? get_string($string, 'qtype_scenario', $ending) : $ending['message'];
        return $ending;
    }

    /**
     * The grade with each component that applies.
     *
     * @return array
     */
    private function grade(): array {
        $scores = [
            'outcome' => $this->result->outcome,
            'milestones' => $this->result->milestones,
            'efficiency' => $this->result->efficiency,
        ];
        $scores = array_filter($scores, static fn(?float $score): bool => $score !== null);
        $total = 0.0;
        foreach (array_keys($scores) as $name) {
            $total += (float)($this->question->weights[$name] ?? 0);
        }
        $components = [];
        foreach ($scores as $name => $score) {
            $weight = $total > 0 ? (float)($this->question->weights[$name] ?? 0) / $total : 0.0;
            $components[] = [
                'name' => get_string('component_' . $name, 'qtype_scenario'),
                'score' => self::percent($score),
                'weight' => self::percent($weight),
            ];
        }
        $penalties = [];
        foreach (['harm' => $this->result->harm, 'backtracking' => $this->result->backtracking] as $name => $penalty) {
            if ($penalty > 0) {
                $penalties[] = ['name' => get_string('penalty_' . $name, 'qtype_scenario'), 'value' => self::percent($penalty)];
            }
        }
        return [
            'components' => $components,
            'penalties' => $penalties,
            'haspenalties' => !empty($penalties),
            'fraction' => self::percent($this->result->fraction),
            'fatalzero' => $this->question->fatalzero
                && $this->debrief->simulation->get_status() === simulation::STATUS_FATAL,
        ];
    }

    /**
     * What each resource shows at the end, for the student and for the reference solution.
     *
     * @param simulation $optimal Simulation after the reference solution.
     * @return array[]
     */
    private function resources(simulation $optimal): array {
        $yours = $this->debrief->simulation->get_spent();
        $reference = $optimal->get_spent();
        $rows = [];
        foreach ($this->debrief->simulation->graph->resources as $key => $meter) {
            $text = fn(float $spent): string => get_string('meter_' . $meter->kind, 'qtype_scenario', [
                'value' => format_float($meter->displayed($spent), 2, true, true),
                'limit' => format_float($meter->limit, 2, true, true),
                'unit' => $this->question->fill_in($meter->unit),
            ]);
            $rows[] = [
                'label' => $this->question->fill_in($meter->label),
                'yours' => $text($yours[$key] ?? 0.0),
                'reference' => $text($reference[$key] ?? 0.0),
            ];
        }
        return $rows;
    }

    /**
     * The resources one action used, as shown on the meters: a pool goes down, a counter goes up.
     *
     * @param float[] $deltas Amount used per resource.
     * @return string[]
     */
    private function deltas(array $deltas): array {
        $texts = [];
        foreach ($this->debrief->simulation->graph->resources as $key => $meter) {
            $delta = $deltas[$key] ?? 0.0;
            if ($delta == 0) {
                continue;
            }
            $shown = $meter->kind === meter::KIND_POOL ? -$delta : $delta;
            $texts[] = get_string('delta', 'qtype_scenario', [
                'label' => $this->question->fill_in($meter->label),
                'amount' => ($shown > 0 ? '+' : '−') . format_float(abs($shown), 2, true, true),
                'unit' => $this->question->fill_in($meter->unit),
            ]);
        }
        return $texts;
    }

    /**
     * Format HTML written by the teacher, with the profile filled in and working media links.
     *
     * @param string $html HTML.
     * @return string
     */
    private function format(string $html): string {
        return $this->question->format_text(
            $this->question->fill_in_html($html),
            FORMAT_HTML,
            $this->qa,
            'qtype_scenario',
            'casemedia',
            $this->question->id
        );
    }

    /**
     * Id prefix of the review elements, unique on the page.
     *
     * @return string
     */
    private function uniqid(): string {
        return 'qscn-' . $this->qa->get_usage_id() . '-' . $this->qa->get_slot();
    }

    /**
     * A share as a percentage.
     *
     * @param float $share Share from 0 to 1.
     * @return string
     */
    private static function percent(float $share): string {
        return get_string('percent', 'qtype_scenario', format_float($share * 100, 1, true, true));
    }
}
