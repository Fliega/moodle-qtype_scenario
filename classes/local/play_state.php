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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_scenario\graph\meter;
use qtype_scenario\graph\node;

/**
 * What the student sees of a scenario after an action: the current state, the actions offered and the meters.
 *
 * Holds nothing the student has not reached. Typed actions are not listed, because their labels could give the answer away,
 * and the last action comes without its type, because that would tell whether it was right.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class play_state {
    /**
     * Constructor.
     *
     * @param \question_attempt $qa Question attempt.
     * @param simulation $simulation Simulation in its current state.
     */
    public function __construct(
        /** @var \question_attempt Question attempt. */
        private readonly \question_attempt $qa,
        /** @var simulation Simulation in its current state. */
        private readonly simulation $simulation
    ) {
    }

    /**
     * Data for the web service and the templates.
     *
     * @return array
     */
    public function export(): array {
        /** @var \qtype_scenario_question $question */
        $question = $this->qa->get_question();
        $node = $this->simulation->get_node();
        $steps = $this->simulation->get_steps();
        $last = $steps ? end($steps) : null;

        $actions = [];
        $typed = false;
        foreach ($this->simulation->get_available_edges() as $edge) {
            if ($edge->is_typed()) {
                $typed = true;
                continue;
            }
            $actions[] = ['key' => $edge->key, 'label' => $question->fill_in($edge->label)];
        }

        $status = $this->simulation->get_status();
        return [
            'sequencecheck' => $this->qa->get_sequence_check_count(),
            'status' => $status,
            'message' => $status === simulation::STATUS_RUNNING ? '' : get_string('status_' . $status, 'qtype_scenario'),
            'stepcount' => count($steps),
            'canundo' => $this->simulation->can_undo(),
            'state' => [
                'key' => $node->key,
                'title' => $question->fill_in($node->title),
                'content' => $this->format($node->content),
            ],
            'lastaction' => [
                'label' => $last ? $question->fill_in($last->edge->label) : '',
                'text' => $last ? $last->text : '',
                'feedback' => $last ? $this->format($last->edge->feedback) : '',
            ],
            'actions' => $actions,
            'acceptstext' => $typed,
            'meters' => $this->meters(),
        ];
    }

    /**
     * Every state reached so far, from the start to the current state, each with the action that led to it.
     *
     * The keys match what the browser builds from {@see export()} after an action, so both use the same template.
     *
     * @return array[]
     */
    public function entries(): array {
        $entries = [$this->entry(0, '', '', '', $this->simulation->graph->start)];
        foreach ($this->simulation->get_steps() as $number => $step) {
            $entries[] = $this->entry($number + 1, $step->edge->label, $step->text, $step->edge->feedback, $step->node);
        }
        return $entries;
    }

    /**
     * The meters with the text shown and a warning level.
     *
     * @return array[]
     */
    private function meters(): array {
        /** @var \qtype_scenario_question $question */
        $question = $this->qa->get_question();
        $meters = [];
        $spent = $this->simulation->get_spent();
        foreach ($this->simulation->graph->resources as $key => $meter) {
            $value = $meter->displayed($spent[$key] ?? 0.0);
            $unit = $question->fill_in($meter->unit);
            $share = $meter->limit > 0 ? min(1.0, max(0.0, $value / $meter->limit)) : 0.0;
            $level = self::level($meter->kind, $share);
            $meters[] = [
                'key' => $key,
                'label' => $question->fill_in($meter->label),
                'unit' => $unit,
                'kind' => $meter->kind,
                'value' => $value,
                'limit' => $meter->limit,
                'text' => get_string('meter_' . $meter->kind, 'qtype_scenario', [
                    'value' => format_float($value, 2, true, true),
                    'limit' => format_float($meter->limit, 2, true, true),
                    'unit' => $unit,
                ]),
                'percent' => (int)round($share * 100),
                'level' => $level,
                'leveltext' => get_string('meterlevel_' . $level, 'qtype_scenario'),
            ];
        }
        return $meters;
    }

    /**
     * How close a resource is to running out.
     *
     * @param string $kind Kind of the resource.
     * @param float $share Value shown as a share of the limit, from 0 to 1.
     * @return string ok, warning or danger.
     */
    private static function level(string $kind, float $share): string {
        $left = $kind === meter::KIND_POOL ? $share : 1.0 - $share;
        if ($left <= 0.2) {
            return 'danger';
        }
        return $left <= 0.5 ? 'warning' : 'ok';
    }

    /**
     * One state reached and the action that led to it.
     *
     * @param int $number Number of the action, 0 for the start.
     * @param string $label Label of the action.
     * @param string $text Text the student typed.
     * @param string $feedback Feedback of the action.
     * @param node $node State reached.
     * @return array
     */
    private function entry(int $number, string $label, string $text, string $feedback, node $node): array {
        /** @var \qtype_scenario_question $question */
        $question = $this->qa->get_question();
        return [
            'number' => $number,
            'hasaction' => $number > 0,
            'actionlabel' => $question->fill_in($label),
            'text' => $text,
            'feedback' => $feedback === '' ? '' : $this->format($feedback),
            'title' => $question->fill_in($node->title),
            'content' => $this->format($node->content),
        ];
    }

    /**
     * Description of {@see export()} for the web service.
     *
     * Labels, titles and units are plain text, escaped by the templates. PARAM_TEXT would refuse one such as "SpO2 <92 %".
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'sequencecheck' => new external_value(PARAM_INT, 'Sequence check to send with the next action'),
            'status' => new external_value(PARAM_ALPHA, 'running, concluded, exhausted, fatal or stuck'),
            'message' => new external_value(PARAM_TEXT, 'Why the scenario ended, empty while it runs'),
            'stepcount' => new external_value(PARAM_INT, 'Number of actions that count'),
            'canundo' => new external_value(PARAM_BOOL, 'Whether the last action can be taken back'),
            'state' => new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the current state'),
                'title' => new external_value(PARAM_RAW, 'Title'),
                'content' => new external_value(PARAM_RAW, 'Formatted HTML'),
            ]),
            'lastaction' => new external_single_structure([
                'label' => new external_value(PARAM_RAW, 'Label of the last action, empty at the start'),
                'text' => new external_value(PARAM_RAW, 'Text the student typed for it'),
                'feedback' => new external_value(PARAM_RAW, 'Formatted HTML'),
            ]),
            'actions' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the action'),
                'label' => new external_value(PARAM_RAW, 'Label'),
            ])),
            'acceptstext' => new external_value(PARAM_BOOL, 'Whether a typed answer can trigger an action'),
            'meters' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the resource'),
                'label' => new external_value(PARAM_RAW, 'Label'),
                'unit' => new external_value(PARAM_RAW, 'Unit'),
                'kind' => new external_value(PARAM_ALPHA, 'pool or counter'),
                'value' => new external_value(PARAM_FLOAT, 'Value shown'),
                'limit' => new external_value(PARAM_FLOAT, 'Limit'),
                'text' => new external_value(PARAM_RAW, 'Value, limit and unit as shown'),
                'percent' => new external_value(PARAM_INT, 'Value shown as a percentage of the limit'),
                'level' => new external_value(PARAM_ALPHA, 'ok, warning or danger'),
                'leveltext' => new external_value(PARAM_TEXT, 'The level in words, for screen readers'),
            ])),
        ]);
    }

    /**
     * Format HTML written by the teacher, with the profile filled in and working media links.
     *
     * @param string $html HTML.
     * @return string
     */
    private function format(string $html): string {
        /** @var \qtype_scenario_question $question */
        $question = $this->qa->get_question();
        return $question->format_text(
            $question->fill_in_html($html),
            FORMAT_HTML,
            $this->qa,
            'qtype_scenario',
            'casemedia',
            $question->id
        );
    }
}
