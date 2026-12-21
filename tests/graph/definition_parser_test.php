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
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(definition_parser::class)]
#[CoversClass(graph::class)]
#[CoversClass(starter::class)]
/**
 * Tests for the scenario definition parser.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\graph\definition_parser
 * @covers     \qtype_scenario\graph\graph
 * @covers     \qtype_scenario\graph\starter
 */
final class definition_parser_test extends \advanced_testcase {
    public function test_starter_is_valid(): void {
        $json = starter::graph()->to_json();
        $parser = new definition_parser($json);
        $this->assertSame([], $parser->get_errors());
        $this->assertSame($json, $parser->get_graph()->to_json());
    }

    /**
     * Broken definitions.
     *
     * @return array[]
     */
    public static function broken_provider(): array {
        return [
            'unknown target' => [['edges', 0, 'to'], 'nowhere', 'erroredgenode', 'readlogs'],
            'from an ending' => [['edges', 2, 'from'], 'lost', 'erroredgefromending', 'rotate'],
            'unknown resource' => [['edges', 0, 'costs'], ['money' => 5], 'erroredgeresource', 'readlogs'],
            'no start' => [['nodes', 0, 'type'], 'decision', 'errorstartnode', null],
            'optimal amount above limit' => [['resources', 0, 'optimal'], 99, 'errorresourcelimit', 'time'],
            'disconnected solution' => [['optimalpath'], ['rotate'], 'erroroptimalpath', 'rotate'],
            'bad condition' => [['edges', 0, 'conditions'], [['var' => 'a', 'op' => '~']], 'errorcondition', 'readlogs'],
            'bad effect' => [['edges', 0, 'effects'], ['add' => ['trust' => 'x']], 'erroreffect', 'readlogs'],
            'list expected' => [['optimalpath'], 'rotate', 'errorlist', 'optimalpath'],
            'different profiles' => [
                ['profiles'],
                [['name' => 'A', 'values' => ['bp' => 1]], ['name' => 'B', 'values' => ['hr' => 1]]],
                'errorprofile',
                2,
            ],
        ];
    }

    /**
     * Each problem is reported.
     *
     * @dataProvider broken_provider
     * @param array $path Where to change the starter scenario.
     * @param mixed $value New value.
     * @param string $error Expected language string.
     * @param mixed $a Data of the language string.
     */
    #[DataProvider('broken_provider')]
    public function test_problems_are_reported(array $path, mixed $value, string $error, mixed $a): void {
        $data = json_decode(starter::graph()->to_json(), true);
        $target = &$data;
        foreach ($path as $key) {
            $target = &$target[$key];
        }
        $target = $value;
        unset($target);
        $parser = new definition_parser(json_encode($data));
        $this->assertContains(get_string($error, 'qtype_scenario', $a), $parser->get_errors());
        $this->assertNull($parser->get_graph());
    }

    public function test_rejects_other_text(): void {
        $this->assertSame([get_string('errorjson', 'qtype_scenario')], (new definition_parser('nonsense'))->get_errors());
        $this->assertNotEmpty((new definition_parser('{"nodes": ["x", 5], "edges": [null]}'))->get_errors());
    }

    public function test_messages_escape_html(): void {
        $parser = new definition_parser('{"optimalpath": ["<script>"]}');
        $this->assertStringNotContainsString('<script>', implode('', $parser->get_errors()));
    }
}
