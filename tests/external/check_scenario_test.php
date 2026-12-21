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

namespace qtype_scenario\external;

use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use qtype_scenario\graph\starter;

#[CoversClass(check_scenario::class)]
/**
 * Tests for the check web service of the editor.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\external\check_scenario
 */
final class check_scenario_test extends \advanced_testcase {
    /**
     * Call the service and clean the result as the web service layer does.
     *
     * @param int $contextid Context.
     * @param string $json Definition.
     * @param array $settings Other parameters.
     * @return array
     */
    private function call(int $contextid, string $json, array $settings = []): array {
        $settings += [
            'scenariomode' => 'diagnostic',
            'weightoutcome' => 0.5,
            'weightmilestones' => 0.3,
            'weightefficiency' => 0.2,
            'repeatpenalty' => 0.0,
        ];
        $result = check_scenario::execute(
            $contextid,
            $json,
            $settings['scenariomode'],
            $settings['weightoutcome'],
            $settings['weightmilestones'],
            $settings['weightefficiency'],
            $settings['repeatpenalty']
        );
        return external_api::clean_returnvalue(check_scenario::execute_returns(), $result);
    }

    public function test_reports_errors_warnings_and_nothing(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $contextid = \context_system::instance()->id;

        $result = $this->call($contextid, starter::graph()->to_json());
        $this->assertSame([], $result['errors']);
        $this->assertSame([], $result['warnings']);

        $result = $this->call($contextid, '{"nodes": []}');
        $this->assertContains(get_string('errorstartnode', 'qtype_scenario'), $result['errors']);
        $this->assertSame([], $result['warnings']);

        $data = json_decode(starter::graph()->to_json(), true);
        $data['nodes'][] = ['key' => 'island', 'type' => 'decision', 'title' => 'Island'];
        $result = $this->call($contextid, json_encode($data), ['scenariomode' => 'nonsense', 'weightoutcome' => 7.0]);
        $this->assertSame([], $result['errors']);
        $this->assertContains(get_string('warningorphan', 'qtype_scenario', '"island"'), $result['warnings']);
    }

    public function test_needs_a_question_editing_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        $this->call(\context_course::instance($course->id)->id, '{}');
    }

    public function test_teacher_can_check(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);
        $result = $this->call(\context_course::instance($course->id)->id, '[]');
        $this->assertNotEmpty($result['errors']);
    }
}
