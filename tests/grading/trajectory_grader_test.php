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

namespace qtype_scenario\grading;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_scenario\graph\edge;
use qtype_scenario\graph\graph;
use qtype_scenario\graph\node;
use qtype_scenario\graph\meter;
use qtype_scenario\graph\starter;
use qtype_scenario\local\modes;
use qtype_scenario\local\simulation;

#[CoversClass(trajectory_grader::class)]
#[CoversClass(meter::class)]
/**
 * Tests for the path grader.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\grading\trajectory_grader
 * @covers     \qtype_scenario\graph\meter
 */
final class trajectory_grader_test extends \basic_testcase {
    /** @var array Weights used in the tests. */
    private const WEIGHTS = ['outcome' => 0.5, 'milestones' => 0.3, 'efficiency' => 0.2];

    /**
     * Paths through a scenario with a loop, a milestone and harm.
     *
     * @return array[]
     */
    public static function path_provider(): array {
        return [
            // Outcome 1, milestone taken, 20 of 20 minutes.
            'optimal' => [['check', 'fix'], 1.0],
            // Efficiency (60 - 40) / (60 - 20) = 0.5.
            'slow' => [['check', 'test', 'fix'], 0.9],
            // Efficiency 0, one repeated action.
            'repeated' => [['check', 'test', 'test', 'fix'], 0.75],
            'milestone missed' => [['fix'], 0.7],
            // Harm 0.25 deducted.
            'harm' => [['check', 'hurt', 'fix'], 0.75],
            'not finished' => [['check'], 0.3],
            'nothing done' => [[], 0.0],
            // Milestone 0.3 minus penalty 0.1.
            'fatal' => [['check', 'kill'], 0.2],
            'fatal sets zero' => [['check', 'kill'], 0.0, true],
            'never below zero' => [['hurt', 'hurt'], 0.0],
        ];
    }

    /**
     * The grade of a path.
     *
     * @dataProvider path_provider
     * @param string[] $path Actions.
     * @param float $expected Expected grade.
     * @param bool $fatalzero Whether a catastrophic action sets the grade to 0.
     */
    #[DataProvider('path_provider')]
    public function test_grade(array $path, float $expected, bool $fatalzero = false): void {
        $graph = new graph(
            [
                new node('hub', node::TYPE_START, 'Hub'),
                new node('good', node::TYPE_END_GOOD, 'Good', outcome: 1.0),
                new node('dead', node::TYPE_END_FAIL, 'Dead'),
            ],
            [
                new edge('check', 'hub', 'hub', 'Check', edge::TYPE_MILESTONE, ['time' => 10.0]),
                new edge('test', 'hub', 'hub', 'Test', costs: ['time' => 20.0]),
                new edge('hurt', 'hub', 'hub', 'Hurt', edge::TYPE_HARM, penalty: 0.25),
                new edge('kill', 'hub', 'dead', 'Kill', edge::TYPE_FATAL, penalty: 0.1),
                new edge('fix', 'hub', 'good', 'Fix', costs: ['time' => 10.0]),
            ],
            [new meter('time', 'Time', 'min', meter::KIND_COUNTER, 60.0, 20.0)]
        );
        $simulation = new simulation($graph, modes::DIAGNOSTIC, modes::BACKTRACK_STRICT);
        foreach ($path as $key) {
            $this->assertTrue($simulation->take($key));
        }
        $grader = new trajectory_grader(self::WEIGHTS, 0.05, 0.0, $fatalzero);
        $this->assertEqualsWithDelta($expected, $grader->grade($simulation)->fraction, 0.00001);
    }

    public function test_components_that_do_not_apply_are_left_out(): void {
        $graph = new graph(
            [new node('a', node::TYPE_START, 'A'), new node('b', node::TYPE_END_PARTIAL, 'B', outcome: 0.6)],
            [new edge('go', 'a', 'b', 'Go')]
        );
        $simulation = new simulation($graph, modes::WORKFLOW, modes::BACKTRACK_STRICT);
        $simulation->take('go');
        $result = (new trajectory_grader(self::WEIGHTS))->grade($simulation);
        $this->assertNull($result->milestones);
        $this->assertNull($result->efficiency);
        $this->assertEqualsWithDelta(0.6, $result->fraction, 0.00001);
    }

    public function test_going_back_costs_marks(): void {
        $simulation = new simulation(starter::graph(), modes::DIAGNOSTIC, modes::BACKTRACK_PENALIZED);
        $simulation->take('readlogs');
        $simulation->undo();
        $simulation->take('readlogs');
        $simulation->take('rotate');
        $result = (new trajectory_grader(self::WEIGHTS, 0.5, 0.1))->grade($simulation);
        $this->assertEqualsWithDelta(0.9, $result->fraction, 0.00001);
        $this->assertSame(0.0, $result->harm);
    }
}
