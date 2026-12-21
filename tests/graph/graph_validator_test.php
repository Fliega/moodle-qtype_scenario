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

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_scenario\grading\trajectory_grader;
use qtype_scenario\local\modes;

#[CoversClass(graph_validator::class)]
#[CoversClass(solver::class)]
/**
 * Tests for the checks of the scenario design.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\graph\graph_validator
 * @covers     \qtype_scenario\graph\solver
 */
final class graph_validator_test extends \advanced_testcase {
    /** @var array Weights used in the tests. */
    private const WEIGHTS = ['outcome' => 0.5, 'milestones' => 0.3, 'efficiency' => 0.2];

    /**
     * Warnings and notices for a scenario.
     *
     * @param graph $graph Scenario.
     * @param string $mode Simulation mode.
     * @param float $repeatpenalty Penalty for repeated actions.
     * @return graph_validator
     */
    private function check(graph $graph, string $mode = modes::DIAGNOSTIC, float $repeatpenalty = 0.0): graph_validator {
        return new graph_validator($graph, $mode, new trajectory_grader(self::WEIGHTS, $repeatpenalty));
    }

    /**
     * A message with a list of keys.
     *
     * @param string $identifier Language string.
     * @param string ...$keys Keys.
     * @return string
     */
    private function message(string $identifier, string ...$keys): string {
        return get_string($identifier, 'qtype_scenario', '"' . implode('", "', $keys) . '"');
    }

    public function test_templates_have_no_problems(): void {
        foreach (template_library::MODES as $name => $mode) {
            $validator = $this->check(template_library::get($name), $mode);
            $this->assertSame([], $validator->get_warnings(), $name);
            $this->assertSame([], $validator->get_notices(), $name);
        }
    }

    public function test_structure(): void {
        $graph = new graph(
            [
                new node('start', node::TYPE_START, 'Start'),
                new node('loop', node::TYPE_DECISION, 'Loop'),
                new node('stuck', node::TYPE_DECISION, 'Stuck'),
                new node('island', node::TYPE_DECISION, 'Island'),
                new node('end', node::TYPE_END_GOOD, 'End', outcome: 1.0),
                new node('locked', node::TYPE_END_GOOD, 'Locked', outcome: 1.0),
            ],
            [
                new edge('finish', 'start', 'end', 'Finish'),
                new edge('enter', 'start', 'loop', 'Enter'),
                new edge('round', 'loop', 'loop', 'Round', costs: ['time' => 1.0]),
                new edge('stop', 'start', 'stuck', 'Stop'),
                new edge('leave', 'island', 'end', 'Leave'),
                new edge('typo', 'start', 'locked', 'Typo', conditions: [['var' => 'trsut', 'op' => 'gt', 'value' => 0]]),
            ],
            [new meter('time', 'Time', 'min', meter::KIND_POOL, 10.0, 5.0)]
        );
        $warnings = $this->check($graph, modes::WORKFLOW)->get_warnings();
        $this->assertSame([
            $this->message('warningimpossible', 'typo'),
            $this->message('warningorphan', 'island', 'locked'),
            $this->message('warningdeadend', 'stuck'),
            $this->message('warningcycle', 'loop'),
            $this->message('warningnoexit', 'loop'),
        ], $warnings);

        // A loop that uses up a resource ends when it runs out.
        $warnings = $this->check($graph, modes::RESOURCE)->get_warnings();
        $this->assertNotContains($this->message('warningnoexit', 'loop'), $warnings);
        $this->assertNotContains($this->message('warningcycle', 'loop'), $warnings);
    }

    public function test_full_marks(): void {
        $nodes = [
            new node('hub', node::TYPE_START, 'Hub'),
            new node('good', node::TYPE_END_GOOD, 'Good', outcome: 1.0),
            new node('meh', node::TYPE_END_PARTIAL, 'Meh', outcome: 0.6),
        ];
        $check = new edge('check', 'hub', 'hub', 'Check', edge::TYPE_MILESTONE, ['time' => 5.0]);
        $fix = new edge('fix', 'hub', 'good', 'Fix', costs: ['time' => 5.0], conditions: [
            ['var' => 'checked', 'op' => 'eq', 'value' => 1],
        ]);
        $mark = new edge('mark', 'hub', 'hub', 'Mark', effects: ['set' => ['checked' => 1]], penalty: 0.1);
        $settle = new edge('settle', 'hub', 'meh', 'Settle');
        $time = new meter('time', 'Time', 'min', meter::KIND_COUNTER, 60.0, 10.0);

        // Full marks need the action with a penalty.
        $validator = $this->check(new graph($nodes, [$check, $fix, $mark, $settle], [$time]));
        $this->assertSame([get_string('warningunwinnable', 'qtype_scenario')], $validator->get_warnings());

        // A reference solution that is not perfect is reported with its grade.
        $graph = new graph($nodes, [$check, $fix, $mark, $settle], [$time], [], ['check', 'settle']);
        $this->assertContains(
            get_string('warningreferencegrade', 'qtype_scenario', format_float(80, 2, true, true)),
            $this->check($graph)->get_warnings()
        );

        // Without the penalty the solver finds the way, also when the reference solution is missing.
        $free = new edge('mark', 'hub', 'hub', 'Mark', effects: ['set' => ['checked' => 1]]);
        $this->assertSame([], $this->check(new graph($nodes, [$check, $fix, $free, $settle], [$time]))->get_warnings());

        // Checking twice costs too much time.
        $slow = new meter('time', 'Time', 'min', meter::KIND_COUNTER, 60.0, 5.0);
        $validator = $this->check(new graph($nodes, [$check, $fix, $free, $settle], [$slow]));
        $this->assertSame([get_string('warningunwinnable', 'qtype_scenario')], $validator->get_warnings());
    }

    public function test_broken_reference_solution(): void {
        $data = json_decode(starter::graph()->to_json(), true);
        $data['optimalpath'] = ['readlogs'];
        $graph = (new definition_parser(json_encode($data)))->get_graph();
        $this->assertSame([get_string('warningreference', 'qtype_scenario')], $this->check($graph)->get_warnings());
    }

    public function test_typed_actions_are_explored(): void {
        $graph = new graph(
            [new node('a', node::TYPE_START, 'A'), new node('b', node::TYPE_END_GOOD, 'B', outcome: 1.0)],
            [new edge('say', 'a', 'b', 'Say', pattern: '*thank * much*|thanks')]
        );
        $this->assertSame([], $this->check($graph, modes::DIALOGUE)->get_warnings());
    }

    public function test_large_scenarios_are_not_judged(): void {
        // 14 independent critical actions with a repeat penalty make too many paths to try.
        $nodes = [new node('hub', node::TYPE_START, 'Hub'), new node('end', node::TYPE_END_GOOD, 'End', outcome: 1.0)];
        $edges = [new edge('close', 'hub', 'end', 'Close', conditions: [['var' => 'n', 'op' => 'gte', 'value' => 99]])];
        for ($i = 0; $i < 14; $i++) {
            $edges[] = new edge('m' . $i, 'hub', 'hub', 'M', edge::TYPE_MILESTONE, effects: ['add' => ['n' => 1]]);
        }
        $validator = $this->check(new graph($nodes, $edges), modes::DIAGNOSTIC, 0.1);
        $this->assertSame([get_string('noticeunsure', 'qtype_scenario')], $validator->get_notices());
        $this->assertSame([], $validator->get_warnings());
    }

    public function test_messages_escape_html(): void {
        $graph = new graph(
            [
                new node('start', node::TYPE_START, 'Start'),
                new node('end', node::TYPE_END_GOOD, 'End', outcome: 1.0),
                new node('<b>', node::TYPE_DECISION, 'Bold'),
            ],
            [new edge('go', 'start', 'end', 'Go')]
        );
        $this->assertStringContainsString('&lt;b&gt;', implode('', $this->check($graph)->get_warnings()));
    }
}
