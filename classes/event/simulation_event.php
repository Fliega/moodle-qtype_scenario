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

namespace qtype_scenario\event;

use qtype_scenario\local\simulation;

/**
 * Base of the events about a student working through a scenario.
 *
 * Holds keys only. Texts typed by students stay in the question engine.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class simulation_event extends \core\event\base {
    #[\Override]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'question';
    }

    /**
     * Create the event for a simulation in the state after the change.
     *
     * @param \question_attempt $qa Question attempt.
     * @param \context $context Context of the question usage, such as the quiz.
     * @param simulation $simulation Simulation.
     * @return static
     */
    public static function create_from_simulation(
        \question_attempt $qa,
        \context $context,
        simulation $simulation
    ): static {
        $steps = $simulation->get_steps();
        return static::create([
            'context' => $context,
            'objectid' => $qa->get_question_id(),
            'other' => [
                'qubaid' => $qa->get_usage_id(),
                'slot' => $qa->get_slot(),
                'action' => $steps ? end($steps)->edge->key : '',
                'state' => $simulation->get_node()->key,
                'status' => $simulation->get_status(),
            ],
        ]);
    }

    #[\Override]
    public function get_url() {
        $context = \context::instance_by_id($this->contextid, IGNORE_MISSING);
        return $context ? $context->get_url() : null;
    }

    #[\Override]
    protected function validate_data() {
        parent::validate_data();
        foreach (['qubaid', 'slot', 'action', 'state', 'status'] as $name) {
            if (!isset($this->other[$name])) {
                throw new \coding_exception("The '{$name}' value must be set in other.");
            }
        }
    }

    #[\Override]
    public static function get_objectid_mapping() {
        return ['db' => 'question', 'restore' => 'question'];
    }

    #[\Override]
    public static function get_other_mapping() {
        return ['qubaid' => ['db' => 'question_usages', 'restore' => 'question_usage']];
    }
}
