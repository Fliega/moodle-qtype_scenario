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

use qtype_scenario\local\modes;
use qtype_scenario\local\play_state;
use qtype_scenario\local\simulation;

/**
 * The scenario as the student plays it: meters, case log, current state and the actions offered.
 *
 * The page and the step service build the same data with {@see play_state}, so the browser can redraw any part with the
 * same templates after an action.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class player implements \renderable, \templatable {
    /** @var int Actions that get a number key. */
    public const HOTKEYS = 9;

    /**
     * Constructor.
     *
     * @param \question_attempt $qa Question attempt.
     * @param simulation $simulation Simulation in its current state.
     * @param bool $interactive Whether the student can still act.
     */
    public function __construct(
        /** @var \question_attempt Question attempt. */
        private readonly \question_attempt $qa,
        /** @var simulation Simulation in its current state. */
        private readonly simulation $simulation,
        /** @var bool Whether the student can still act. */
        private readonly bool $interactive
    ) {
    }

    /**
     * Template data.
     *
     * @param \renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        $playstate = new play_state($this->qa, $this->simulation);
        $state = $playstate->export();
        $entries = $playstate->entries();
        $current = array_pop($entries);
        $current['current'] = true;
        /** @var \qtype_scenario_question $question */
        $question = $this->qa->get_question();
        $penalized = $question->backtrackmode === modes::BACKTRACK_PENALIZED;

        $uniqid = 'qscn-' . $this->qa->get_usage_id() . '-' . $this->qa->get_slot();
        return [
            'uniqid' => $uniqid,
            'qubaid' => $this->qa->get_usage_id(),
            'slot' => $this->qa->get_slot(),
            'sequencefield' => $this->qa->get_control_field_name('sequencecheck'),
            'interactive' => $this->interactive,
            'hasmeters' => !empty($state['meters']),
            'meters' => $state['meters'],
            'log' => $entries,
            'logcount' => count($entries),
            'current' => $current,
            'controls' => self::controls($uniqid, $state, $this->interactive, $penalized),
        ];
    }

    /**
     * Data of the controls template. The browser builds the same from the step service result.
     *
     * @param string $uniqid Id of the root element.
     * @param array $state See {@see play_state::export()}.
     * @param bool $interactive Whether the student can still act.
     * @param bool $penalized Whether going back has a penalty.
     * @return array
     */
    public static function controls(string $uniqid, array $state, bool $interactive, bool $penalized): array {
        $actions = [];
        foreach (array_values($state['actions']) as $index => $action) {
            $number = $index + 1;
            $actions[] = $action + ['number' => $number, 'hotkey' => $number <= self::HOTKEYS];
        }
        $running = $state['status'] === simulation::STATUS_RUNNING;
        return [
            'uniqid' => $uniqid,
            'interactive' => $interactive,
            'actions' => $interactive && $running ? $actions : [],
            'acceptstext' => $interactive && $running && $state['acceptstext'],
            'canundo' => $interactive && $state['canundo'],
            'penalized' => $penalized,
            'ended' => !$running,
            'message' => $state['message'],
        ];
    }
}
