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
use qtype_scenario\grading\trajectory_grader;
use qtype_scenario\local\modes;
use qtype_scenario\local\simulation;

#[CoversClass(template_library::class)]
#[CoversClass(starter::class)]
/**
 * Tests for the scenario templates.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\graph\template_library
 * @covers     \qtype_scenario\graph\starter
 */
final class template_library_test extends \advanced_testcase {
    public function test_templates_are_valid(): void {
        $this->assertSame(array_keys(template_library::MODES), array_keys(template_library::menu()));
        foreach (array_keys(template_library::MODES) as $name) {
            $json = template_library::get($name)->to_json();
            $this->assertSame([], (new definition_parser($json))->get_errors(), $name);
        }
        $this->assertSame(starter::graph()->to_json(), template_library::get('server')->to_json());
        $this->assertCount(3, template_library::get('patient')->profiles);
    }

    /**
     * Every template with every place in the list of actions.
     *
     * @return array[]
     */
    public static function place_provider(): array {
        $cases = [];
        foreach (array_keys(template_library::MODES) as $name) {
            foreach (['first', 'second', 'third', 'fourth'] as $place => $label) {
                $cases[$name . ', ' . $label] = [$name, $place];
            }
        }
        return $cases;
    }

    /**
     * Students see the actions in the order of the definition. Always choosing the same place must not be the solution.
     *
     * @dataProvider place_provider
     * @param string $name Template.
     * @param int $place Place in the list, from 0. The last action is taken where there are fewer.
     */
    #[DataProvider('place_provider')]
    public function test_the_place_of_an_action_does_not_give_the_solution_away(string $name, int $place): void {
        $simulation = new simulation(template_library::get($name), template_library::MODES[$name], modes::BACKTRACK_STRICT);
        while ($actions = array_values($simulation->get_available_edges())) {
            $action = $actions[min($place, count($actions) - 1)];
            $this->assertTrue($simulation->take($action->key, $action->sample_text()));
        }
        $grader = new trajectory_grader(['outcome' => 0.5, 'milestones' => 0.3, 'efficiency' => 0.2]);
        $this->assertLessThan(0.9, $grader->grade($simulation)->fraction);
    }

    /**
     * The page source shows students the keys of the actions. In the templates a key consists of words of the action, and
     * thus says no more than the action itself.
     */
    public function test_keys_do_not_give_the_solution_away(): void {
        foreach (array_keys(template_library::MODES) as $name) {
            foreach (template_library::get($name)->edges as $edge) {
                $words = array_filter(
                    preg_split('/[^a-z]+/', strtolower($edge->label)),
                    static fn(string $word): bool => strlen($word) > 2
                );
                $this->assertMatchesRegularExpression('/^(' . implode('|', $words) . ')+[s2]?$/', $edge->key, $name);
            }
        }
    }

    public function test_unknown_template(): void {
        $this->expectException(\coding_exception::class);
        template_library::get('nothing');
    }
}
