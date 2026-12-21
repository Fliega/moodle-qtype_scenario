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

#[CoversClass(template_library::class)]
/**
 * Tests for the scenario templates.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\graph\template_library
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

    public function test_unknown_template(): void {
        $this->expectException(\coding_exception::class);
        template_library::get('nothing');
    }
}
