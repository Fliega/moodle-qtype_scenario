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

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_scenario\graph\edge;
use qtype_scenario\graph\graph;
use qtype_scenario\graph\node;
use qtype_scenario\graph\meter;
use qtype_scenario\graph\starter;

#[CoversClass(simulation::class)]
#[CoversClass(edge::class)]
/**
 * Tests for the state machine.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\local\simulation
 * @covers     \qtype_scenario\graph\edge
 */
final class simulation_test extends \advanced_testcase {
    /**
     * A conversation with a loop, a condition and typed answers.
     *
     * @return graph
     */
    private function dialogue(): graph {
        return new graph(
            [
                new node('hub', node::TYPE_START, 'Hub'),
                new node('deal', node::TYPE_END_GOOD, 'Deal', outcome: 1.0),
            ],
            [
                new edge('listen', 'hub', 'hub', 'Listen', costs: ['time' => 10.0], effects: ['add' => ['trust' => 1]]),
                new edge('sorry', 'hub', 'hub', 'Say', effects: ['set' => ['calm' => 1]], pattern: '*sorry*|I apologi?e'),
                new edge('offer', 'hub', 'deal', 'Offer', conditions: [
                    ['var' => 'trust', 'op' => 'gte', 'value' => 2],
                    ['var' => 'calm', 'op' => 'eq', 'value' => 1],
                ]),
            ],
            [new meter('time', 'Time', 'min', meter::KIND_POOL, 30.0, 20.0)]
        );
    }

    public function test_only_possible_actions_are_taken(): void {
        $simulation = new simulation(starter::graph(), modes::DIAGNOSTIC, modes::BACKTRACK_STRICT);
        $this->assertSame(['reinstall', 'readlogs'], array_keys($simulation->get_available_edges()));
        $this->assertFalse($simulation->take('rotate'));
        $this->assertTrue($simulation->take('readlogs'));
        $this->assertFalse($simulation->undo());
        $this->assertTrue($simulation->take('rotate'));
        $this->assertSame(simulation::STATUS_CONCLUDED, $simulation->get_status());
        $this->assertSame(['time' => 20.0], $simulation->get_spent());
        $this->assertSame([], $simulation->get_available_edges());
    }

    public function test_conditions_and_typed_answers(): void {
        $simulation = new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_STRICT);
        $this->assertFalse($simulation->take('offer'));
        $this->assertFalse($simulation->take_text('Whatever'));
        $this->assertFalse($simulation->take('sorry', 'Whatever'));
        $this->assertTrue($simulation->take_text("I am  SORRY\nabout this"));
        $simulation->take('listen');
        $this->assertFalse($simulation->take('offer'));
        $simulation->take('listen');
        $this->assertSame(['calm' => 1, 'trust' => 2], $simulation->get_vars());
        $this->assertTrue($simulation->take('offer'));
    }

    public function test_question_mark_in_pattern_is_literal(): void {
        $edge = new edge('a', 'b', 'c', 'Say', pattern: 'why?|no.*');
        $this->assertTrue($edge->matches_text('Why?'));
        $this->assertFalse($edge->matches_text('wh'));
        $this->assertTrue($edge->matches_text('no. Never'));
        $this->assertFalse($edge->matches_text('nothing'));
        $this->assertFalse($edge->matches_text(''));
    }

    public function test_running_out_ends_only_resource_scenarios(): void {
        $expected = [modes::RESOURCE => simulation::STATUS_EXHAUSTED, modes::DIALOGUE => simulation::STATUS_RUNNING];
        foreach ($expected as $mode => $status) {
            $simulation = new simulation($this->dialogue(), $mode, modes::BACKTRACK_STRICT);
            for ($i = 0; $i < 3; $i++) {
                $this->assertTrue($simulation->take('listen'));
            }
            $this->assertSame($status, $simulation->get_status());
        }
    }

    public function test_going_back_restores_the_state(): void {
        $simulation = new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_PENALIZED);
        $this->assertFalse($simulation->undo());
        $simulation->take('listen');
        $this->assertTrue($simulation->undo());
        $this->assertSame([], $simulation->get_vars());
        $this->assertSame(['time' => 0.0], $simulation->get_spent());
        $this->assertSame(1, $simulation->get_undo_count());
    }

    public function test_going_back_uses_up_resources(): void {
        $data = json_decode(starter::graph()->to_json(), true);
        $data['resources'][0]['backtrackcost'] = 15;
        $graph = (new \qtype_scenario\graph\definition_parser(json_encode($data)))->get_graph();
        foreach ([modes::BACKTRACK_PENALIZED => 25.0, modes::BACKTRACK_FREE => 10.0] as $mode => $expected) {
            $simulation = new simulation($graph, modes::RESOURCE, $mode);
            $simulation->take('readlogs');
            $simulation->undo();
            $simulation->take('readlogs');
            $this->assertSame(['time' => $expected], $simulation->get_spent());
            $steps = $simulation->get_steps();
            $this->assertSame(['time' => 10.0], end($steps)->spent);
        }
        // In a resource-constrained scenario, going back can use up the rest.
        $simulation = new simulation($graph, modes::RESOURCE, modes::BACKTRACK_PENALIZED);
        for ($i = 0; $i < 4; $i++) {
            $simulation->take('readlogs');
            $simulation->undo();
        }
        $this->assertSame(simulation::STATUS_EXHAUSTED, $simulation->get_status());
    }

    public function test_sample_text_triggers_the_action(): void {
        foreach (['sorry * late', '*', '|thanks', 'why?|no.*', '*thank*'] as $pattern) {
            $edge = new edge('a', 'b', 'c', 'Say', pattern: $pattern);
            $this->assertTrue($edge->matches_text($edge->sample_text()), $pattern);
        }
        $this->assertSame('', (new edge('a', 'b', 'c', 'Go'))->sample_text());
    }

    public function test_going_back_after_the_end(): void {
        foreach ([modes::BACKTRACK_FREE => true, modes::BACKTRACK_PENALIZED => false] as $mode => $expected) {
            $simulation = new simulation(starter::graph(), modes::DIAGNOSTIC, $mode);
            $simulation->take('reinstall');
            $this->assertSame(simulation::STATUS_FATAL, $simulation->get_status());
            $this->assertSame($expected, $simulation->undo());
        }
    }

    public function test_replay(): void {
        $simulation = new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_FREE);
        $simulation->take('listen');
        $simulation->undo();
        $simulation->take_text('Sorry "äöü"');
        $copy = (new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_FREE))->replay($simulation->get_log());
        $this->assertSame($simulation->get_log(), $copy->get_log());
        $this->assertSame($simulation->get_vars(), $copy->get_vars());
        $this->assertSame(1, $copy->get_undo_count());
    }

    public function test_replay_stops_at_impossible_entries(): void {
        foreach (['x', '5', '[5]', '[{"e":[]}]', '[{"e":"offer"},{"e":"listen"}]', '[{"u":1}]', null] as $log) {
            $simulation = new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_STRICT);
            $this->assertSame([], $simulation->replay($log)->get_steps());
        }
    }

    public function test_log_length_is_limited(): void {
        $simulation = new simulation($this->dialogue(), modes::DIALOGUE, modes::BACKTRACK_STRICT);
        for ($i = 0; $i < simulation::MAX_LOG; $i++) {
            $simulation->take('listen');
        }
        $this->assertFalse($simulation->take('listen'));
        $this->assertSame(simulation::STATUS_STUCK, $simulation->get_status());
    }
}
