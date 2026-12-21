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
use qtype_scenario\graph\edge;

/**
 * What the student sees of a scenario after an action: the current state, the actions offered and the meters.
 *
 * Holds nothing the student has not reached. Typed actions are not listed, because their labels could give the answer away.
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

        $meters = [];
        $spent = $this->simulation->get_spent();
        foreach ($this->simulation->graph->resources as $key => $meter) {
            $meters[] = [
                'key' => $key,
                'label' => $question->fill_in($meter->label),
                'unit' => $question->fill_in($meter->unit),
                'kind' => $meter->kind,
                'value' => $meter->displayed($spent[$key] ?? 0.0),
                'limit' => $meter->limit,
            ];
        }

        return [
            'sequencecheck' => $this->qa->get_sequence_check_count(),
            'status' => $this->simulation->get_status(),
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
                'type' => $last ? $last->edge->type : edge::TYPE_NORMAL,
                'feedback' => $last ? $this->format($last->edge->feedback) : '',
            ],
            'actions' => $actions,
            'acceptstext' => $typed,
            'meters' => $meters,
        ];
    }

    /**
     * Description of {@see export()} for the web service.
     *
     * @return external_single_structure
     */
    public static function structure(): external_single_structure {
        return new external_single_structure([
            'sequencecheck' => new external_value(PARAM_INT, 'Sequence check to send with the next action'),
            'status' => new external_value(PARAM_ALPHA, 'running, concluded, exhausted, fatal or stuck'),
            'stepcount' => new external_value(PARAM_INT, 'Number of actions that count'),
            'canundo' => new external_value(PARAM_BOOL, 'Whether the last action can be taken back'),
            'state' => new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the current state'),
                'title' => new external_value(PARAM_TEXT, 'Title'),
                'content' => new external_value(PARAM_RAW, 'Formatted HTML'),
            ]),
            'lastaction' => new external_single_structure([
                'label' => new external_value(PARAM_TEXT, 'Label of the last action, empty at the start'),
                'text' => new external_value(PARAM_TEXT, 'Text the student typed for it'),
                'type' => new external_value(PARAM_ALPHA, 'normal, milestone, harm or fatal'),
                'feedback' => new external_value(PARAM_RAW, 'Formatted HTML'),
            ]),
            'actions' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the action'),
                'label' => new external_value(PARAM_TEXT, 'Label'),
            ])),
            'acceptstext' => new external_value(PARAM_BOOL, 'Whether a typed answer can trigger an action'),
            'meters' => new external_multiple_structure(new external_single_structure([
                'key' => new external_value(PARAM_ALPHANUMEXT, 'Key of the resource'),
                'label' => new external_value(PARAM_TEXT, 'Label'),
                'unit' => new external_value(PARAM_TEXT, 'Unit'),
                'kind' => new external_value(PARAM_ALPHA, 'pool or counter'),
                'value' => new external_value(PARAM_FLOAT, 'Value shown'),
                'limit' => new external_value(PARAM_FLOAT, 'Limit'),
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
