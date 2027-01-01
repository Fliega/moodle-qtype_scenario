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
use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_scenario\event\simulation_ended;
use qtype_scenario\event\step_taken;
use qtype_scenario\event\step_undone;
use qtype_scenario\local\attempt_access;
use qtype_scenario\local\play_state;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');

#[CoversClass(submit_step::class)]
#[CoversClass(attempt_access::class)]
#[CoversClass(play_state::class)]
/**
 * Tests for the step web service.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario\external\submit_step
 * @covers     \qtype_scenario\local\attempt_access
 * @covers     \qtype_scenario\local\play_state
 */
final class submit_step_test extends \advanced_testcase {
    public function test_preview_take_undo_and_finish(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview(['backtrackmode' => 'free']);
        $qa = $quba->get_question_attempt(1);

        $sink = $this->redirectEvents();
        $result = $this->call($quba, $qa->get_sequence_check_count(), 'take', 'readlogs');
        $this->assertSame('running', $result['status']);
        $this->assertSame('logs', $result['state']['key']);
        $this->assertSame(['rotate', 'reboot'], array_column($result['actions'], 'key'));
        // Whether the action was right is not said during the attempt, only the feedback the author wrote.
        $this->assertSame(['label', 'text', 'feedback'], array_keys($result['lastaction']));
        $this->assertStringNotContainsString('milestone', json_encode($result));
        $this->assertNotSame('', $result['lastaction']['feedback']);
        $this->assertFalse($result['acceptstext']);
        $this->assertEquals(10.0, $result['meters'][0]['value']);
        $this->assertSame(17, $result['meters'][0]['percent']);
        $this->assertSame('ok', $result['meters'][0]['level']);
        $this->assertStringContainsString('10', $result['meters'][0]['text']);
        $this->assertSame('', $result['message']);
        $this->assertTrue($result['canundo']);

        $result = $this->call($quba, $result['sequencecheck'], 'undo');
        $this->assertSame('start', $result['state']['key']);
        $this->assertSame(0, $result['stepcount']);
        $this->assertSame('', $result['lastaction']['label']);

        $result = $this->call($quba, $result['sequencecheck'], 'take', 'readlogs');
        $result = $this->call($quba, $result['sequencecheck'], 'take', 'rotate');
        $this->assertSame('concluded', $result['status']);
        $this->assertSame([], $result['actions']);
        $this->assertSame(get_string('status_concluded', 'qtype_scenario'), $result['message']);

        $events = $sink->get_events();
        $classes = array_map(static fn($event): string => get_class($event), $events);
        $this->assertSame(
            [step_taken::class, step_undone::class, step_taken::class, step_taken::class, simulation_ended::class],
            $classes
        );
        $this->assertSame('fixed', end($events)->other['state']);

        $quba = \question_engine::load_questions_usage_by_activity($quba->get_id());
        $qa = $quba->get_question_attempt(1);
        $this->assertSame(\question_state::$complete, $qa->get_state());
        $this->assertSame('[{"e":"readlogs"},{"u":1},{"e":"readlogs"},{"e":"rotate"}]', $qa->get_last_qt_var('path'));
        $quba->finish_all_questions();
        $this->assertEquals(1.0, $quba->get_question_fraction(1));
    }

    public function test_impossible_actions_are_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview();
        $sequencecheck = $quba->get_question_attempt(1)->get_sequence_check_count();

        foreach ([['take', 'rotate'], ['take', ''], ['undo', '']] as $request) {
            try {
                $this->call($quba, $sequencecheck, ...$request);
                $this->fail('Refused action ' . implode(' ', $request) . ' was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('actionnotpossible', $e->errorcode);
            }
        }
        // A typed answer without a match has its own message, because the page does not have to be loaded again.
        try {
            $this->call($quba, $sequencecheck, 'text', '', 'anything');
            $this->fail('A typed answer without a match was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('textnotunderstood', $e->errorcode);
        }
        $this->assertNull(\question_engine::load_questions_usage_by_activity($quba->get_id())
            ->get_question_attempt(1)->get_last_qt_var('path'));
    }

    public function test_outdated_page_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview();
        $sequencecheck = $quba->get_question_attempt(1)->get_sequence_check_count();
        $this->call($quba, $sequencecheck, 'take', 'readlogs');

        $this->expectExceptionMessage(get_string('outofdate', 'qtype_scenario'));
        $this->call($quba, $sequencecheck, 'take', 'rotate');
    }

    /**
     * The server took the action, but its answer never arrived. The student presses the same button again.
     */
    public function test_action_sent_again_counts_once(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $graph = json_decode(\qtype_scenario\graph\starter::graph()->to_json(), true);
        $keys = array_flip(array_column($graph['edges'], 'key'));
        $graph['edges'][$keys['rotate']]['pattern'] = '*archive*';
        $quba = $this->make_preview(['scenario' => json_encode($graph), 'backtrackmode' => 'free']);

        $expected = [];
        $check = $quba->get_question_attempt(1)->get_sequence_check_count();
        $requests = [['take', 'readlogs', ''], ['text', '', 'Archive p<0.05'], ['undo', '', '']];
        foreach ($requests as $request) {
            $first = $this->call($quba, $check, ...$request);
            $sink = $this->redirectEvents();
            $this->assertEquals($first, $this->call($quba, $check, ...$request));
            $this->assertSame(0, $sink->count());
            $sink->close();
            $check = $first['sequencecheck'];
            $expected[] = $first['state']['key'];
        }
        $this->assertSame(['logs', 'fixed', 'logs'], $expected);
        $path = \question_engine::load_questions_usage_by_activity($quba->get_id())->get_question_attempt(1)
            ->get_last_qt_var('path');
        $this->assertSame('[{"e":"readlogs"},{"e":"rotate","t":"Archive p<0.05"},{"u":1}]', $path);

        // Two steps behind, or another text, is an old page.
        foreach ([[$check - 2, 'undo', '', ''], [$check - 1, 'text', '', 'Archive it']] as $request) {
            try {
                $this->call($quba, ...$request);
                $this->fail('An old page was accepted.');
            } catch (\moodle_exception $e) {
                $this->assertSame('outofdate', $e->errorcode);
            }
        }
    }

    public function test_plain_text_with_html_signs(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $graph = json_decode(\qtype_scenario\graph\starter::graph()->to_json(), true);
        $graph['resources'][0]['label'] = 'Time <60';
        $graph['nodes'][1]['title'] = 'SpO2 <92 %';
        $keys = array_flip(array_column($graph['edges'], 'key'));
        $graph['edges'][$keys['readlogs']]['label'] = 'Flow <4 l & more';
        $graph['edges'][$keys['readlogs']]['pattern'] = '*n<30*';
        $graph['edges'][$keys['rotate']]['label'] = 'Give <b>oxygen</b>';
        $quba = $this->make_preview(['scenario' => json_encode($graph)]);

        $text = 'n<30 & <b>größer</b> "光"';
        $result = $this->call($quba, $quba->get_question_attempt(1)->get_sequence_check_count(), 'text', '', $text);
        $this->assertSame('logs', $result['state']['key']);
        $this->assertSame('SpO2 <92 %', $result['state']['title']);
        $this->assertSame($text, $result['lastaction']['text']);
        $this->assertSame('Flow <4 l & more', $result['lastaction']['label']);
        $this->assertContains('Give <b>oxygen</b>', array_column($result['actions'], 'label'));
        $this->assertSame('Time <60', $result['meters'][0]['label']);
    }

    public function test_unknown_action_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview();
        $this->expectException(\invalid_parameter_exception::class);
        $this->call($quba, 1, 'jump', 'rotate');
    }

    public function test_preview_of_another_user_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectExceptionMessage(get_string('notyourattempt', 'qtype_scenario'));
        $this->call($quba, 1, 'take', 'readlogs');
    }

    public function test_other_usages_are_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview([], 'core_question_bank', \context_system::instance());

        $this->expectExceptionMessage(get_string('unsupportedusage', 'qtype_scenario'));
        $this->call($quba, 1, 'take', 'readlogs');
    }

    public function test_unknown_slot_is_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $quba = $this->make_preview();
        $this->expectException(\invalid_parameter_exception::class);
        submit_step::execute((int)$quba->get_id(), 2, 1, 'take', 'readlogs');
    }

    public function test_quiz_attempt(): void {
        global $DB;
        $this->resetAfterTest();
        [$student, $attemptobj] = $this->make_quiz_attempt();
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $slot = $attemptobj->get_slots()[0];

        $this->setUser($student);
        $sink = $this->redirectEvents();
        $result = $this->call($quba, $quba->get_question_attempt($slot)->get_sequence_check_count(), 'take', 'readlogs', $slot);
        $this->assertSame('logs', $result['state']['key']);
        $event = $sink->get_events()[0];
        $this->assertInstanceOf(step_taken::class, $event);
        $this->assertSame((int)$attemptobj->get_context()->id, (int)$event->contextid);
        $this->assertSame((int)$student->id, (int)$event->userid);

        // Going back is not allowed in an exam.
        try {
            $this->call($quba, $result['sequencecheck'], 'undo', '', $slot);
            $this->fail('Going back was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('actionnotpossible', $e->errorcode);
        }

        // Another student may not act in the attempt.
        $this->setUser($this->getDataGenerator()->create_and_enrol($attemptobj->get_course(), 'student'));
        try {
            $this->call($quba, $result['sequencecheck'], 'take', 'rotate', $slot);
            $this->fail('Another student could act.');
        } catch (\moodle_exception $e) {
            $this->assertSame('notyourattempt', $e->errorcode);
        }

        // With sequential navigation, the page before the current one is closed.
        $this->setUser($student);
        $DB->set_field('quiz', 'navmethod', QUIZ_NAVMETHOD_SEQ, ['id' => $attemptobj->get_quizid()]);
        $DB->set_field('quiz_attempts', 'currentpage', 1, ['id' => $attemptobj->get_attemptid()]);
        try {
            $this->call($quba, $result['sequencecheck'], 'take', 'rotate', $slot);
            $this->fail('A student could act on a page that is closed.');
        } catch (\moodle_exception $e) {
            $this->assertSame('attemptclosed', $e->errorcode);
        }
        $DB->set_field('quiz_attempts', 'currentpage', 0, ['id' => $attemptobj->get_attemptid()]);

        // The time is up.
        $this->setUser($student);
        $DB->set_field('quiz', 'timelimit', 60, ['id' => $attemptobj->get_quizid()]);
        $DB->set_field('quiz_attempts', 'timestart', time() - 600, ['id' => $attemptobj->get_attemptid()]);
        try {
            $this->call($quba, $result['sequencecheck'], 'take', 'rotate', $slot);
            $this->fail('A student could act after the time was up.');
        } catch (\moodle_exception $e) {
            $this->assertSame('attemptclosed', $e->errorcode);
        }

        // The attempt was submitted.
        $DB->set_field('quiz', 'timelimit', 0, ['id' => $attemptobj->get_quizid()]);
        $DB->set_field('quiz_attempts', 'state', quiz_attempt::FINISHED, ['id' => $attemptobj->get_attemptid()]);
        $this->expectExceptionMessage(get_string('attemptclosed', 'qtype_scenario'));
        $this->call($quba, $result['sequencecheck'], 'take', 'rotate', $slot);
    }

    /**
     * What a person loses in the middle of the attempt, also ends the scenario that is open on the screen.
     *
     * @dataProvider lost_access
     * @param string $change What a teacher does meanwhile.
     */
    #[DataProvider('lost_access')]
    public function test_access_lost_during_the_attempt(string $change): void {
        global $DB;
        $this->resetAfterTest();
        [$student, $attemptobj] = $this->make_quiz_attempt();
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $slot = $attemptobj->get_slots()[0];
        $check = $quba->get_question_attempt($slot)->get_sequence_check_count();
        $courseid = (int)$attemptobj->get_courseid();
        if ($change === 'suspended') {
            $DB->set_field('user_enrolments', 'status', ENROL_USER_SUSPENDED, ['userid' => $student->id]);
        } else {
            set_coursemodule_visible($attemptobj->get_cmid(), 0);
        }
        rebuild_course_cache($courseid, true);

        $this->setUser($student);
        try {
            $this->call($quba, $check, 'take', 'readlogs', $slot);
            $this->fail('The student could still act.');
        } catch (\moodle_exception $e) {
            $this->assertSame('requireloginerror', $e->errorcode);
        }
        $this->assertNull(\question_engine::load_questions_usage_by_activity($quba->get_id())
            ->get_question_attempt($slot)->get_last_qt_var('path'));
    }

    /**
     * Ways to lose the access.
     *
     * @return array[]
     */
    public static function lost_access(): array {
        return ['enrolment suspended' => ['suspended'], 'quiz hidden' => ['hidden']];
    }

    public function test_quiz_page_can_be_saved_after_a_step(): void {
        $this->resetAfterTest();
        [$student, $attemptobj] = $this->make_quiz_attempt();
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $slot = $attemptobj->get_slots()[0];
        $this->setUser($student);
        $result = $this->call($quba, $quba->get_question_attempt($slot)->get_sequence_check_count(), 'take', 'readlogs', $slot);

        // The page sends the sequence check the service returned, and saving the page keeps the path.
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $quba->process_all_actions(time(), [
            $quba->get_field_prefix($slot) . ':sequencecheck' => $result['sequencecheck'],
            'slots' => (string)$slot,
        ]);
        \question_engine::save_questions_usage_by_activity($quba);
        $quba = \question_engine::load_questions_usage_by_activity($attemptobj->get_uniqueid());
        $this->assertSame('[{"e":"readlogs"}]', $quba->get_question_attempt($slot)->get_last_qt_var('path'));
    }

    /**
     * Call the web service as the external layer would.
     *
     * @param \question_usage_by_activity $quba Question usage.
     * @param int $sequencecheck Sequence check.
     * @param string $action Action.
     * @param string $edgekey Key of the action.
     * @param string $text Typed answer.
     * @param int $slot Slot.
     * @return array Cleaned return value.
     */
    private function call(
        \question_usage_by_activity $quba,
        int $sequencecheck,
        string $action,
        string $edgekey = '',
        string $text = '',
        int $slot = 1
    ): array {
        $result = submit_step::execute((int)$quba->get_id(), $slot, $sequencecheck, $action, $edgekey, $text);
        return external_api::clean_returnvalue(submit_step::execute_returns(), $result);
    }

    /**
     * A started preview of the server scenario.
     *
     * @param array $overrides Question settings to change.
     * @param string $component Component that owns the usage.
     * @param \context|null $context Context of the usage, the user's own by default.
     * @return \question_usage_by_activity
     */
    private function make_preview(
        array $overrides = [],
        string $component = 'core_question_preview',
        ?\context $context = null
    ): \question_usage_by_activity {
        global $USER;
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $record = $generator->create_question('scenario', 'server', ['category' => $category->id] + $overrides);
        $quba = \question_engine::make_questions_usage_by_activity(
            $component,
            $context ?? \context_user::instance($USER->id)
        );
        $quba->set_preferred_behaviour('deferredfeedback');
        $quba->add_question(\question_bank::load_question($record->id));
        $quba->start_all_questions();
        \question_engine::save_questions_usage_by_activity($quba);
        return $quba;
    }

    /**
     * A student with a quiz attempt in progress on the server scenario.
     *
     * @return array The student and the attempt.
     */
    private function make_quiz_attempt(): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'preferredbehaviour' => 'deferredfeedback']);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $question = $questiongenerator->create_question('scenario', 'server', ['category' => $category->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $quizobj = quiz_settings::create((int)$quiz->id, (int)$student->id);
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $timenow = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $timenow, false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $timenow);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        return [$student, quiz_attempt::create($attempt->id)];
    }
}
