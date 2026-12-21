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
use qtype_scenario\graph\starter;

#[CoversClass(scenario_check::class)]
/**
 * Tests for the checks shared by the form and the editor.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\local\scenario_check
 */
final class scenario_check_test extends \advanced_testcase {
    /** @var array<string, float> Default grading weights. */
    private const WEIGHTS = ['outcome' => 0.5, 'milestones' => 0.3, 'efficiency' => 0.2];

    public function test_starter_passes(): void {
        $check = new scenario_check(starter::graph()->to_json(), modes::DIAGNOSTIC, self::WEIGHTS, 0.0);
        $this->assertTrue($check->is_valid());
        $this->assertSame([], $check->warnings);
    }

    public function test_errors_skip_the_design_checks(): void {
        $check = new scenario_check('not json', modes::DIAGNOSTIC, self::WEIGHTS, 0.0);
        $this->assertFalse($check->is_valid());
        $this->assertSame([get_string('errorjson', 'qtype_scenario')], $check->errors);
        $this->assertSame([], $check->warnings);
        $this->assertSame([], $check->notices);
    }

    public function test_from_form_reads_localised_numbers(): void {
        $data = json_decode(starter::graph()->to_json(), true);
        $data['nodes'][] = ['key' => 'island', 'type' => 'decision', 'title' => 'Island'];
        $check = scenario_check::from_form([
            'scenario' => json_encode($data),
            'scenariomode' => modes::WORKFLOW,
            'weightoutcome' => '0.5',
            'weightmilestones' => 0.3,
            'weightefficiency' => '0.2',
        ], array_keys(self::WEIGHTS));
        $this->assertTrue($check->is_valid());
        $this->assertContains(get_string('warningorphan', 'qtype_scenario', '"island"'), $check->warnings);
    }
}
