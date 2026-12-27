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
use qtype_scenario\graph\starter;

#[CoversClass(debrief::class)]
/**
 * Tests of the verdicts on a finished path.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\local\debrief
 */
final class debrief_test extends \advanced_testcase {
    /**
     * Debrief of a path through a scenario.
     *
     * @param string[] $keys Actions taken.
     * @param graph|null $graph Scenario, the starter scenario by default.
     * @param string $backtrackmode Backtracking mode.
     * @return debrief
     */
    private function debrief(array $keys, ?graph $graph = null, string $backtrackmode = modes::BACKTRACK_STRICT): debrief {
        $graph ??= starter::graph();
        $simulation = new simulation($graph, modes::DIAGNOSTIC, $backtrackmode);
        foreach ($keys as $key) {
            if ($key === 'undo') {
                $this->assertTrue($simulation->undo());
            } else {
                $this->assertTrue($simulation->take($key));
            }
        }
        $optimal = new simulation($graph, modes::DIAGNOSTIC, $backtrackmode);
        return new debrief($simulation, $optimal->take_reference() ? $optimal : null);
    }

    /**
     * Verdicts of the audit, in order.
     *
     * @param debrief $debrief Debrief.
     * @return string[]
     */
    private static function verdicts(debrief $debrief): array {
        return array_column($debrief->audit(), 'verdict');
    }

    public function test_reference_path_is_optimal(): void {
        $this->resetAfterTest();
        $debrief = $this->debrief(['readlogs', 'rotate']);
        $this->assertSame([debrief::VERDICT_MILESTONE, debrief::VERDICT_OPTIMAL], self::verdicts($debrief));
        $this->assertSame(['success', 'success'], array_column($debrief->audit(), 'level'));
        $this->assertTrue($debrief->is_optimal());
        $this->assertSame([], $debrief->missed_milestones());
        $this->assertSame([true, true], array_column($debrief->comparison(), 'taken'));
    }

    public function test_costly_detour_and_resource_deltas(): void {
        $this->resetAfterTest();
        $debrief = $this->debrief(['readlogs', 'reboot']);
        $audit = $debrief->audit();
        $this->assertSame([debrief::VERDICT_MILESTONE, debrief::VERDICT_COSTLY], array_column($audit, 'verdict'));
        $this->assertSame('warning', $audit[1]['level']);
        $this->assertSame(['time' => 10.0], $audit[0]['deltas']);
        $this->assertSame(['time' => 40.0], $audit[1]['deltas']);
        $this->assertFalse($debrief->is_optimal());
        $this->assertSame([true, false], array_column($debrief->comparison(), 'taken'));
    }

    public function test_fatal_action_and_missed_milestone(): void {
        $this->resetAfterTest();
        $debrief = $this->debrief(['reinstall']);
        $this->assertSame([debrief::VERDICT_FATAL], self::verdicts($debrief));
        $this->assertSame('danger', $debrief->audit()[0]['level']);
        $missed = $debrief->missed_milestones();
        $this->assertCount(1, $missed);
        $this->assertSame('readlogs', $missed[0]->key);
    }

    public function test_actions_taken_back_are_not_audited(): void {
        $this->resetAfterTest();
        $debrief = $this->debrief(['readlogs', 'reboot', 'undo', 'rotate'], null, modes::BACKTRACK_FREE);
        $this->assertSame([debrief::VERDICT_MILESTONE, debrief::VERDICT_OPTIMAL], self::verdicts($debrief));
        $this->assertTrue($debrief->is_optimal());
    }

    public function test_without_reference_solution(): void {
        $this->resetAfterTest();
        $starter = starter::graph();
        $graph = new graph(array_values($starter->nodes), array_values($starter->edges), array_values($starter->resources));
        $debrief = $this->debrief(['readlogs', 'reboot'], $graph);
        $this->assertNull($debrief->optimal);
        $this->assertSame([debrief::VERDICT_MILESTONE, debrief::VERDICT_NEUTRAL], self::verdicts($debrief));
        $this->assertSame([], $debrief->comparison());
        $this->assertFalse($debrief->is_optimal());
    }

    public function test_repeated_harmful_and_free_detour(): void {
        $this->resetAfterTest();
        $graph = new graph(
            [
                new node('start', node::TYPE_START, 'Start', '', 0.0, 0, 0),
                new node('end', node::TYPE_END_GOOD, 'End', '', 1.0, 0, 0),
            ],
            [
                new edge(key: 'look', from: 'start', to: 'start', label: 'Look around'),
                new edge(key: 'shout', from: 'start', to: 'start', label: 'Shout', type: edge::TYPE_HARM),
                new edge(key: 'leave', from: 'start', to: 'end', label: 'Leave'),
            ],
            [],
            [],
            ['leave']
        );
        $debrief = $this->debrief(['look', 'look', 'shout', 'leave'], $graph);
        $this->assertSame([
            debrief::VERDICT_DETOUR,
            debrief::VERDICT_REPEATED,
            debrief::VERDICT_HARM,
            debrief::VERDICT_OPTIMAL,
        ], self::verdicts($debrief));
    }
}
