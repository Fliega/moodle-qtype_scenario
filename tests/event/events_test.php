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

use PHPUnit\Framework\Attributes\CoversClass;
use qtype_scenario\graph\starter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');

#[CoversClass(simulation_event::class)]
#[CoversClass(step_taken::class)]
#[CoversClass(step_undone::class)]
#[CoversClass(simulation_ended::class)]
/**
 * Tests for the events.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\event\simulation_event
 * @covers     \qtype_scenario\event\step_taken
 * @covers     \qtype_scenario\event\step_undone
 * @covers     \qtype_scenario\event\simulation_ended
 */
final class events_test extends \advanced_testcase {
    public function test_events(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $record = $generator->create_question('scenario', 'server', ['category' => $category->id]);
        $context = \context_system::instance();
        $quba = \question_engine::make_questions_usage_by_activity('core_question_preview', $context);
        $quba->set_preferred_behaviour('deferredfeedback');
        $slot = $quba->add_question(\question_bank::load_question($record->id));
        $quba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);
        $qa = $quba->get_question_attempt($slot);
        $simulation = $qa->get_question()->get_simulation([]);

        $sink = $this->redirectEvents();
        $simulation->take('readlogs');
        step_taken::create_from_simulation($qa, $context, $simulation)->trigger();
        $simulation->take('rotate');
        simulation_ended::create_from_simulation($qa, $context, $simulation)->trigger();
        $events = $sink->get_events();

        $this->assertInstanceOf(step_taken::class, $events[0]);
        $this->assertSame((int)$record->id, (int)$events[0]->objectid);
        $this->assertSame('readlogs', $events[0]->other['action']);
        $this->assertSame('logs', $events[0]->other['state']);
        $this->assertEquals($quba->get_id(), $events[0]->other['qubaid']);
        $this->assertStringContainsString("'readlogs'", $events[0]->get_description());
        $this->assertSame('concluded', $events[1]->other['status']);
        $this->assertEventContextNotUsed($events[1]);
        $this->assertNotEmpty(step_undone::get_name());
    }

    public function test_other_must_be_complete(): void {
        $this->expectException(\coding_exception::class);
        step_taken::create(['context' => \context_system::instance(), 'objectid' => 1, 'other' => ['slot' => 1]]);
    }
}
