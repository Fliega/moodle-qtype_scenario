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

namespace qtype_scenario;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use qtype_scenario\graph\starter;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/scenario/question.php');
require_once($CFG->dirroot . '/question/type/scenario/renderer.php');

#[CoversClass(\qtype_scenario_question::class)]
#[CoversClass(\qtype_scenario_renderer::class)]
#[CoversClass(\qtype_scenario\output\debrief::class)]
#[CoversClass(\qtype_scenario\output\player::class)]
/**
 * Tests that run whole attempts through the question engine.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario_question
 * @covers     \qtype_scenario_renderer
 * @covers     \qtype_scenario\output\debrief
 * @covers     \qtype_scenario\output\player
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
    /** @var \stdClass Question of the running attempt, as made by the generator. */
    private \stdClass $record;

    /**
     * Start an attempt.
     *
     * @param array $scenario Parts of the starter scenario to replace.
     * @param int $variant Variant.
     * @param array $options Question settings to replace.
     * @return \qtype_scenario_question
     */
    private function start(array $scenario = [], int $variant = 1, array $options = []): \qtype_scenario_question {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $definition = array_replace_recursive(json_decode(starter::graph()->to_json(), true), $scenario);
        $record = $generator->create_question('scenario', 'server', [
            'category' => $category->id,
            'scenario' => json_encode($definition),
        ] + $options);
        $this->record = $record;
        $question = \question_bank::load_question($record->id);
        // The preferred behaviour is replaced by deferred feedback.
        $this->start_attempt_at_question($question, 'immediatefeedback', 10, $variant);
        return $question;
    }

    /**
     * Take actions on the server.
     *
     * @param string[] $keys Actions.
     */
    private function act(array $keys): void {
        $question = $this->quba->get_question($this->slot);
        $path = $this->quba->get_question_attempt($this->slot)->get_last_qt_var('path');
        $simulation = $question->get_simulation(['path' => $path]);
        foreach ($keys as $key) {
            $this->assertTrue($simulation->take($key));
            $this->quba->process_action($this->slot, ['path' => $simulation->get_log()]);
        }
    }

    public function test_attempt_from_start_to_regrade(): void {
        $this->start();
        $this->assertSame('deferredfeedback', $this->quba->get_question_attempt($this->slot)->get_behaviour_name());
        $this->check_current_state(\question_state::$todo);

        $this->act(['readlogs']);
        $this->check_current_state(\question_state::$invalid);

        // Saving the quiz page sends no path and must not lose the progress.
        $this->process_submission([]);
        $this->act(['rotate']);
        $this->check_current_state(\question_state::$complete);
        $this->process_submission([]);

        $this->finish();
        $this->check_current_state(\question_state::$gradedright);
        $this->check_current_mark(10);
        $this->assertStringContainsString(
            get_string('starter_fixed', 'qtype_scenario'),
            $this->quba->get_response_summary($this->slot)
        );

        $this->quba->regrade_all_questions(true);
        $this->check_current_mark(10);
    }

    /**
     * Another version of the question in the running attempt.
     *
     * @param callable|null $change Changes the definition of the scenario.
     * @param array $options Question settings to replace.
     * @return \qtype_scenario_question
     */
    private function other_version(?callable $change, array $options = []): \qtype_scenario_question {
        $question = $this->quba->get_question($this->slot);
        $definition = json_decode($question->graph->to_json(), true);
        if ($change) {
            $change($definition);
        }
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $record = $generator->update_question(clone $this->record, 'server', $options + [
            'scenariomode' => $question->scenariomode,
            'backtrackmode' => $question->backtrackmode,
            'scenario' => json_encode($definition),
        ]);
        return \question_bank::load_question($record->id);
    }

    /**
     * Ask the question engine about a regrade, and regrade when it agrees.
     *
     * @param \qtype_scenario_question $other Version to regrade with.
     * @return string|null Reason why the regrade is refused.
     */
    private function regrade_with(\qtype_scenario_question $other): ?string {
        $path = $this->quba->get_question_attempt($this->slot)->get_last_qt_var('path');
        $reason = $this->quba->validate_can_regrade_with_other_version($this->slot, $other);
        if ($reason !== null) {
            // A caller that does not ask first must not damage the attempt.
            try {
                $this->quba->regrade_question($this->slot, true, null, $other);
                $this->fail('The regrade has to be refused.');
            } catch (\coding_exception $e) {
                $this->assertStringContainsString($reason, $e->getMessage());
            }
            return $reason;
        }
        $this->quba->regrade_question($this->slot, true, null, $other);
        // Every action is possible in the new version, too.
        $this->assertSame($path ?? '[]', $other->get_simulation(['path' => $path])->get_log());
        return null;
    }

    /**
     * Edits that let every path go on as before. The marks follow the new version.
     *
     * @dataProvider harmless_edits
     * @param callable|null $change Changes the definition of the scenario.
     * @param array $options Question settings of the new version.
     * @param float $mark Mark out of 10 after the regrade.
     * @param array $before Question settings of the first version.
     */
    #[DataProvider('harmless_edits')]
    public function test_regrade_after_harmless_edit(?callable $change, array $options, float $mark, array $before = []): void {
        $profiles = [['name' => 'A', 'values' => ['age' => '20']], ['name' => 'B', 'values' => ['age' => '30']]];
        $this->start(['profiles' => $profiles], 2, $before + ['backtrackmode' => 'penalized']);
        $this->act(['readlogs', 'reboot']);
        $this->finish();
        $this->check_current_mark(6.5);
        $this->assertNull($this->regrade_with($this->other_version($change, $options)));
        $this->check_current_mark($mark);
    }

    /**
     * Edits for {@see test_regrade_after_harmless_edit()}.
     *
     * @return array[]
     */
    public static function harmless_edits(): array {
        $resource = ['scenariomode' => 'resource'];
        return [
            'nothing' => [null, [], 6.5],
            'texts' => [function (array &$data): void {
                $data['nodes'][3]['title'] = 'Shop is back';
                $data['edges'][3]['label'] = 'Restart <n';
                $data['edges'][3]['feedback'] = 'Slow.';
            }, [], 6.5],
            'outcome' => [fn(array &$data) => $data['nodes'][3]['outcome'] = 0.8, [], 7.5],
            'penalty' => [fn(array &$data) => $data['edges'][3]['penalty'] = 0.2, [], 4.5],
            'new action, state and profile' => [function (array &$data): void {
                $data['nodes'][] = ['key' => 'pause', 'type' => 'decision', 'title' => 'Pause'];
                $data['edges'][] = ['key' => 'wait', 'from' => 'logs', 'to' => 'pause', 'label' => 'Wait'];
                $data['edges'][] = ['key' => 'goon', 'from' => 'pause', 'to' => 'logs', 'label' => 'Go on'];
                $data['profiles'][] = ['name' => 'C', 'values' => ['age' => '40']];
            }, [], 6.5],
            'profile removed' => [fn(array &$data) => array_pop($data['profiles']), [], 6.5],
            'actions in another order' => [fn(array &$data) => $data['edges'] = array_reverse($data['edges']), [], 6.5],
            'more freedom' => [null, ['backtrackmode' => 'free'], 6.5],
            'costs that end nothing' => [fn(array &$data) => $data['edges'][3]['costs']['time'] = 500, [], 6.0],
            'no longer limited' => [
                fn(array &$data) => $data['resources'][0]['limit'] = 55, ['scenariomode' => 'diagnostic'], 6.285714, $resource,
            ],
            'cheaper with a higher limit' => [function (array &$data): void {
                $data['resources'][0]['limit'] = 80;
                $data['edges'][3]['costs']['time'] = 20;
            }, $resource, 7.666667, $resource],
        ];
    }

    /**
     * Edits that would stop paths or end them somewhere else.
     *
     * @dataProvider harmful_edits
     * @param string $string Language string of the reason.
     * @param string|null $label Text of the action in the reason.
     * @param callable|null $change Changes the definition of the scenario.
     * @param array $options Question settings of the new version.
     * @param array $before Question settings of the first version.
     */
    #[DataProvider('harmful_edits')]
    public function test_regrade_after_harmful_edit(
        string $string,
        ?string $label,
        ?callable $change,
        array $options = [],
        array $before = []
    ): void {
        $this->start([
            'profiles' => [['name' => 'A', 'values' => ['age' => '20']]],
            'edges' => [3 => ['label' => 'Restart <b>'], 2 => ['label' => 'Rotate']],
        ], 1, $before + ['backtrackmode' => 'penalized']);
        $this->act(['readlogs', 'rotate']);
        $this->finish();
        $this->check_current_mark(10);
        $reason = $this->regrade_with($this->other_version($change, $options));
        $this->assertSame(get_string($string, 'qtype_scenario', $label), $reason);
        $this->check_current_mark(10);
    }

    /**
     * Edits for {@see test_regrade_after_harmful_edit()}.
     *
     * @return array[]
     */
    public static function harmful_edits(): array {
        $resource = ['scenariomode' => 'resource'];
        return [
            // The label is shown in HTML.
            'action removed' => ['regradeaction', 'Restart &lt;b&gt;', function (array &$data): void {
                unset($data['edges'][3]);
            }],
            'other target' => ['regradeaction', 'Rotate', fn(array &$data) => $data['edges'][2]['to'] = 'delayed'],
            'other key' => ['regradeaction', 'Rotate', function (array &$data): void {
                $data['edges'][2]['key'] = 'rotate2';
                $data['optimalpath'] = ['readlogs', 'rotate2'];
            }],
            'now typed' => ['regradeaction', 'Rotate', fn(array &$data) => $data['edges'][2]['pattern'] = 'rotate*'],
            'new condition' => ['regradeaction', 'Rotate',
                fn(array &$data) => $data['edges'][2]['conditions'] = [['var' => 'key', 'op' => 'eq', 'value' => 1]]],
            'new effect' => ['regradeaction', 'Rotate', fn(array &$data) => $data['edges'][2]['effects'] = ['add' => ['x' => 1]]],
            'now catastrophic' => ['regradeaction', 'Rotate', fn(array &$data) => $data['edges'][2]['type'] = 'fatal'],
            'no longer catastrophic' => [
                'regradeaction', get_string('starter_wipe', 'qtype_scenario'),
                fn(array &$data) => $data['edges'][0]['type'] = 'harm',
            ],
            'state is no ending now' => ['regradeaction', 'Rotate', function (array &$data): void {
                $data['nodes'][2]['type'] = 'decision';
                $data['edges'][] = ['key' => 'back', 'from' => 'fixed', 'to' => 'delayed', 'label' => 'Back'];
            }],
            'other start' => ['regradestart', null, function (array &$data): void {
                $data['nodes'][] = ['key' => 'intro', 'type' => 'start', 'title' => 'Intro'];
                $data['nodes'][0]['type'] = 'decision';
                $data['edges'][] = ['key' => 'begin', 'from' => 'intro', 'to' => 'start', 'label' => 'Begin'];
                $data['optimalpath'] = ['begin', 'readlogs', 'rotate'];
            }],
            'less freedom' => ['regradebacktracking', null, null, ['backtrackmode' => 'strict']],
            'now limited' => ['regraderesources', null, null, $resource],
            'lower limit' => [
                'regraderesources', null, fn(array &$data) => $data['resources'][0]['limit'] = 20, $resource, $resource,
            ],
            'higher cost' => [
                'regraderesources', null, fn(array &$data) => $data['edges'][1]['costs']['time'] = 60, $resource, $resource,
            ],
            'going back costs more' => [
                'regraderesources', null, fn(array &$data) => $data['resources'][0]['backtrackcost'] = 60, $resource, $resource,
            ],
            'new resource' => ['regraderesources', null, function (array &$data): void {
                $data['resources'][] = ['key' => 'money', 'label' => 'Money', 'unit' => '', 'kind' => 'pool', 'limit' => 5,
                    'optimal' => 1];
            }, $resource, $resource],
            'new value in the profiles' => ['regradeprofiles', null,
                fn(array &$data) => $data['profiles'][0]['values']['pulse'] = '90'],
        ];
    }

    public function test_regrade_keeps_the_order_of_typed_actions(): void {
        $first = ['key' => 'polite', 'from' => 'logs', 'to' => 'logs', 'label' => 'Ask', 'pattern' => '*please*'];
        $second = ['key' => 'greedy', 'from' => 'logs', 'to' => 'logs', 'label' => 'Shout', 'pattern' => '*'];
        $edges = starter::graph()->to_array()['edges'];
        $this->start(['edges' => [...$edges, $first]]);
        $this->finish();
        $this->assertSame(
            get_string('regradeaction', 'qtype_scenario', 'Ask'),
            $this->regrade_with($this->other_version(fn(array &$data) => array_splice($data['edges'], 4, 0, [$second])))
        );
        $this->assertNull($this->regrade_with($this->other_version(fn(array &$data) => $data['edges'][] = $second)));
    }

    /**
     * A regrade of a quiz leaves out the attempts whose path is not possible any more, and goes on with the others.
     */
    public function test_regrade_of_a_quiz(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        require_once($CFG->dirroot . '/mod/quiz/report/reportlib.php');
        require_once($CFG->dirroot . '/mod/quiz/report/overview/report.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $questions = $this->getDataGenerator()->get_plugin_generator('core_question');
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'sumgrades' => 10, 'grade' => 10]);
        $category = $questions->create_question_category(['contextid' => \context_module::instance($quiz->cmid)->id]);
        $definition = json_decode(starter::graph()->to_json(), true);
        $question = $questions->create_question('scenario', 'server', [
            'category' => $category->id, 'scenario' => json_encode($definition),
        ]);
        quiz_add_quiz_question($question->id, $quiz, 0, 10);

        // The second version has no action "reboot", the third one gives the solution fewer marks.
        $attempts = [$this->finished_attempt($quiz, ['readlogs', 'rotate'])];
        array_pop($definition['edges']);
        $question = $questions->update_question($question, 'server', ['scenario' => json_encode($definition)]);
        $attempts[] = $this->finished_attempt($quiz, ['readlogs', 'rotate']);
        $definition['nodes'][2]['outcome'] = 0.6;
        $question = $questions->update_question($question, 'server', ['scenario' => json_encode($definition)]);
        $attempts[] = $this->finished_attempt($quiz, ['readlogs', 'rotate']);

        $report = new \quiz_overview_report();
        $report->init('overview', 'quiz_overview_settings_form', $quiz, get_coursemodule_from_id('quiz', $quiz->cmid), $course);
        $messages = array_map(
            fn(int $id): array => $report->regrade_attempt($DB->get_record('quiz_attempts', ['id' => $id])),
            $attempts
        );
        $reboot = get_string('regradeaction', 'qtype_scenario', get_string('starter_reboot', 'qtype_scenario'));
        $this->assertSame([[1 => $reboot], [], []], $messages);
        $marks = array_map(
            fn(int $id): float => \mod_quiz\quiz_attempt::create($id)->get_question_usage()->get_total_mark(),
            $attempts
        );
        $this->assertEqualsWithDelta([10, 8, 8], $marks, 0.00001);
    }

    /**
     * Finished attempt of a new student at the first question of a quiz.
     *
     * @param \stdClass $quiz Quiz.
     * @param string[] $keys Actions.
     * @return int Attempt id.
     */
    private function finished_attempt(\stdClass $quiz, array $keys): int {
        global $DB;
        $user = $this->getDataGenerator()->create_and_enrol((object)['id' => $quiz->course]);
        $this->setUser($user);
        $attempt = $this->getDataGenerator()->get_plugin_generator('mod_quiz')->create_attempt($quiz->id, $user->id);
        $this->setAdminUser();
        $this->quba = \question_engine::load_questions_usage_by_activity($attempt->uniqueid);
        $this->slot = 1;
        $this->act($keys);
        $this->quba->finish_all_questions();
        \question_engine::save_questions_usage_by_activity($this->quba);
        $DB->update_record('quiz_attempts', ['id' => $attempt->id, 'state' => 'finished', 'timefinish' => time(),
            'sumgrades' => $this->quba->get_total_mark()]);
        return (int)$attempt->id;
    }

    /**
     * "Each attempt builds on the last": the new attempt goes on where the old one stopped, with the same case.
     */
    public function test_next_attempt_goes_on(): void {
        $profiles = [['name' => 'a', 'values' => ['who' => 'Ann']], ['name' => 'b', 'values' => ['who' => 'Bo & Co']]];
        $question = $this->start(['profiles' => $profiles, 'nodes' => [1 => ['title' => 'Disk of {{who}}']]], 2);
        $this->act(['readlogs']);
        $this->finish();

        $next = \question_engine::make_questions_usage_by_activity('unit_test', \context_system::instance());
        $next->set_preferred_behaviour('deferredfeedback');
        $slot = $next->add_question($question, 10);
        $next->start_question_based_on($slot, $this->quba->get_question_attempt($this->slot));
        $this->quba = $next;
        $this->slot = $slot;
        $this->render();
        $this->assertStringContainsString('Disk of Bo &amp; Co', $this->currentoutput);

        $this->act(['rotate']);
        $this->finish();
        $this->check_current_mark(10);
        $this->assertSame('[{"e":"readlogs"},{"e":"rotate"}]', $next->get_question_attempt($slot)->get_last_qt_var('path'));
        $next->regrade_all_questions(true);
        $this->check_current_mark(10);
    }

    public function test_unfinished_and_unanswered(): void {
        $this->start();
        $this->act(['readlogs']);
        $this->finish();
        // Only the critical action counts.
        $this->check_current_mark(3);

        $this->start();
        $this->finish();
        $this->check_current_state(\question_state::$gaveup);
    }

    public function test_posted_path_is_ignored(): void {
        $this->start();
        $prefix = $this->quba->get_field_prefix($this->slot);
        $this->quba->process_all_actions(time(), [
            'slots' => $this->slot,
            $prefix . ':sequencecheck' => $this->quba->get_question_attempt($this->slot)->get_sequence_check_count(),
            $prefix . 'path' => '[{"e":"readlogs"},{"e":"rotate"}]',
        ]);
        $this->assertNull($this->quba->get_question_attempt($this->slot)->get_last_qt_var('path'));
    }

    public function test_correct_response_gets_full_marks(): void {
        $question = $this->start();
        $this->quba->process_action($this->slot, $question->get_correct_response());
        $this->finish();
        $this->check_current_mark(10);
    }

    public function test_states_not_reached_are_not_sent(): void {
        $this->start();
        $this->render();
        $this->assertStringContainsString(get_string('starter_start', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString(get_string('starter_logs', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString(get_string('starter_lost', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString(get_string('starter_wipe_feedback', 'qtype_scenario'), $this->currentoutput);
        $this->act(['readlogs']);
        $this->render();
        $this->assertStringContainsString(get_string('starter_logs', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString(get_string('starter_fixed', 'qtype_scenario') . '<', $this->currentoutput);
    }

    public function test_review_shows_debrief_and_reference(): void {
        $this->start();
        $this->act(['readlogs']);
        $this->render();
        // Nothing of the debrief before the attempt is finished.
        $this->assertStringNotContainsString('qscn-debrief', $this->currentoutput);
        $this->assertStringNotContainsString(get_string('comparison', 'qtype_scenario'), $this->currentoutput);

        $this->act(['reboot']);
        $this->finish();
        $this->render();
        $str = static fn(string $name): string => get_string($name, 'qtype_scenario');
        $this->assertStringContainsString($str('decisionaudit'), $this->currentoutput);
        $this->assertStringContainsString('data-qscn-verdict="milestone"', $this->currentoutput);
        $this->assertStringContainsString('data-qscn-verdict="costly"', $this->currentoutput);
        $this->assertStringContainsString($str('starter_time') . ' +40 ' . $str('starter_minutes'), $this->currentoutput);
        $this->assertStringContainsString($str('comparison'), $this->currentoutput);
        $this->assertStringContainsString($str('starter_rotate'), $this->currentoutput);
        $this->assertStringContainsString($str('youskippedthis'), $this->currentoutput);
        $this->assertStringContainsString($str('component_efficiency'), $this->currentoutput);

        $this->displayoptions->rightanswer = \question_display_options::HIDDEN;
        $this->render();
        $this->assertStringContainsString($str('decisionaudit'), $this->currentoutput);
        $this->assertStringNotContainsString($str('starter_rotate'), $this->currentoutput);
    }

    public function test_debrief_hides_scores_with_the_marks(): void {
        $this->start();
        $this->act(['readlogs', 'reboot']);
        $this->finish();
        $this->displayoptions->marks = \question_display_options::MAX_ONLY;
        $this->render();
        $this->assertStringContainsString(get_string('decisionaudit', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringContainsString(get_string('comparison', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString(get_string('gradebreakdown', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString('60%', $this->currentoutput);
        $this->assertStringNotContainsString('100%', $this->currentoutput);
    }

    public function test_debrief_explains_zero_grade_and_missed_actions(): void {
        $this->start([], 1, ['fatalzero' => 1]);
        $this->act(['reinstall']);
        $this->finish();
        $this->check_current_mark(0);
        $this->render();
        foreach (['fatalzeroapplied', 'missedmilestones', 'penalty_harm', 'debriefstatus_fatal', 'verdict_fatal'] as $name) {
            $this->assertStringContainsString(get_string($name, 'qtype_scenario'), $this->currentoutput);
        }
    }

    public function test_debrief_lists_actions_taken_back(): void {
        $question = $this->start([], 1, ['backtrackmode' => 'penalized']);
        $simulation = $question->get_simulation([]);
        $this->assertTrue($simulation->take('readlogs') && $simulation->undo() && $simulation->take('readlogs'));
        $this->quba->process_action($this->slot, ['path' => $simulation->get_log()]);
        $this->finish();
        $this->render();
        foreach (['debriefundone', 'penalty_backtracking', 'debriefstatus_running'] as $name) {
            $this->assertStringContainsString(get_string($name, 'qtype_scenario'), $this->currentoutput);
        }
    }

    public function test_media_of_missed_critical_actions_opens_on_review(): void {
        // The critical action is not on the reference path, so only the list of missed actions shows its feedback.
        $question = $this->start(['edges' => [
            2 => ['type' => 'normal'],
            3 => ['type' => 'milestone', 'feedback' => '<img src="@@PLUGINFILE@@/advice.png" alt="">'],
        ]]);
        $this->act(['readlogs', 'rotate']);
        $options = new \question_display_options();
        $options->rightanswer = \question_display_options::VISIBLE;
        $access = fn(): bool => $this->quba->get_question_attempt($this->slot)->check_file_access(
            $options,
            'qtype_scenario',
            'casemedia',
            [$question->id, 'advice.png'],
            false
        );
        $this->assertFalse($access());
        $this->finish();
        // Checking a running attempt hides the right answer in these options.
        $options->rightanswer = \question_display_options::VISIBLE;
        $this->assertTrue($access());
        $options->rightanswer = \question_display_options::HIDDEN;
        $this->assertFalse($access());
    }

    public function test_case_profiles(): void {
        $scenario = [
            'profiles' => [
                ['name' => 'A', 'values' => ['size' => '200 GB']],
                ['name' => 'B', 'values' => ['size' => '<9 TB']],
            ],
            'nodes' => [['content' => '<p>Size: {{size}}</p>']],
        ];
        $question = $this->start($scenario, 2);
        $this->assertSame(2, $question->get_num_variants());
        $this->render();
        $this->assertStringContainsString('Size: &lt;9 TB', $this->currentoutput);
        $this->assertStringNotContainsString('200 GB', $this->currentoutput);
    }

    public function test_media_unlocks_with_the_state(): void {
        $question = $this->start(['nodes' => [
            0 => ['content' => '<img src="@@PLUGINFILE@@/first%20look.png" alt="">'],
            1 => ['content' => '<img src="@@PLUGINFILE@@/log.png" alt="">'],
            2 => ['content' => '<img src="@@PLUGINFILE@@/fixed.png" alt="">'],
        ]]);
        $options = new \question_display_options();
        $options->rightanswer = \question_display_options::HIDDEN;
        $access = fn(string $file): bool => $this->quba->get_question_attempt($this->slot)->check_file_access(
            $options,
            'qtype_scenario',
            'casemedia',
            [$question->id, $file],
            false
        );
        $this->assertTrue($access('first look.png'));
        $this->assertFalse($access('log.png'));
        $this->act(['readlogs']);
        $this->assertTrue($access('log.png'));
        $this->finish();
        $this->assertFalse($access('fixed.png'));
        $options->rightanswer = \question_display_options::VISIBLE;
        $this->assertTrue($access('fixed.png'));
    }

    public function test_player_offers_actions_while_running(): void {
        $this->start();
        $this->render();
        $this->assertStringContainsString('data-qscn-edge="readlogs"', $this->currentoutput);
        $this->assertStringContainsString('data-qscn-edge="reinstall"', $this->currentoutput);
        $this->assertStringContainsString('aria-keyshortcuts="2"', $this->currentoutput);
        $this->assertStringNotContainsString('data-qscn-action="undo"', $this->currentoutput);
        $this->assertStringNotContainsString('data-qscn-region="typed"', $this->currentoutput);
        $this->assertStringContainsString('aria-live="polite"', $this->currentoutput);
        $minutes = get_string('starter_minutes', 'qtype_scenario');
        $used = get_string('meter_counter', 'qtype_scenario', ['value' => '0', 'limit' => '60', 'unit' => $minutes]);
        $this->assertStringContainsString(s($used), $this->currentoutput);
        $this->assertStringContainsString('qscn-level-ok', $this->currentoutput);

        // The current state is the one reached; the start moves to the case log.
        $this->act(['readlogs']);
        $this->render();
        $this->assertStringContainsString('data-qscn-edge="rotate"', $this->currentoutput);
        $this->assertStringNotContainsString('data-qscn-edge="readlogs"', $this->currentoutput);
        $this->assertStringContainsString('data-qscn-entry="0"', $this->currentoutput);
        $this->assertStringContainsString('qscn-entry qscn-entry-current" data-qscn-entry="1"', $this->currentoutput);
        $this->assertStringContainsString(get_string('starter_readlogs_feedback', 'qtype_scenario'), $this->currentoutput);
    }

    public function test_player_ends_and_review_has_no_controls(): void {
        $this->start([], 1, ['backtrackmode' => 'free']);
        $this->act(['readlogs', 'reboot']);
        $this->render();
        $this->assertStringContainsString(get_string('status_concluded', 'qtype_scenario'), $this->currentoutput);
        $this->assertStringNotContainsString('data-qscn-action="take"', $this->currentoutput);
        $this->assertStringContainsString('data-qscn-action="undo"', $this->currentoutput);
        // Going on would use up 50 of 60 minutes.
        $this->assertStringContainsString('qscn-level-danger', $this->currentoutput);

        $this->finish();
        $this->render();
        $this->assertStringNotContainsString('data-qscn-action', $this->currentoutput);
        $this->assertStringContainsString('data-qscn-interactive="0"', $this->currentoutput);
        $this->assertStringContainsString(get_string('starter_delayed', 'qtype_scenario'), $this->currentoutput);
    }
}
