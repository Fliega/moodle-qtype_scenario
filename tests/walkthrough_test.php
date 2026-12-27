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
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario_question
 * @covers     \qtype_scenario_renderer
 * @covers     \qtype_scenario\output\debrief
 * @covers     \qtype_scenario\output\player
 */
final class walkthrough_test extends \qbehaviour_walkthrough_test_base {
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

    public function test_regrade_with_another_version(): void {
        $profiles = [['name' => 'A', 'values' => ['age' => '20']]];
        $question = $this->start(['profiles' => $profiles], 1, ['backtrackmode' => 'penalized']);
        $definition = $question->graph->to_array();
        $other = function (callable $change, array $options = []) use ($definition): \qtype_scenario_question {
            $definition = json_decode(json_encode($definition), true);
            $change($definition);
            $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
            return \question_bank::load_question($generator->create_question('scenario', 'server', $options + [
                'category' => $generator->create_question_category()->id,
                'backtrackmode' => 'penalized',
                'scenario' => json_encode($definition),
            ])->id);
        };
        $check = fn(callable $change, array $options = []): ?string =>
            $other($change, $options)->validate_can_regrade_with_other_version($question);

        // Texts, scores, costs and further actions do not disturb the path.
        $this->assertNull($check(function (array &$data): void {
            $data['nodes'][2]['title'] = 'Shop is back';
            $data['nodes'][3]['outcome'] = 0.4;
            $data['edges'][3]['costs']['time'] = 30;
            $data['edges'][3]['label'] = 'Restart';
            $data['edges'][] = ['key' => 'wait', 'from' => 'logs', 'to' => 'logs', 'label' => 'Wait'];
            $data['profiles'][] = ['name' => 'B', 'values' => ['age' => '30']];
        }, ['weightoutcome' => 0.7, 'weightefficiency' => 0, 'backtrackmode' => 'free']));

        $reboot = get_string('regradeaction', 'qtype_scenario', get_string('starter_reboot', 'qtype_scenario'));
        $rotate = get_string('regradeaction', 'qtype_scenario', get_string('starter_rotate', 'qtype_scenario'));
        $this->assertSame($reboot, $check(function (array &$data): void {
            unset($data['edges'][3]);
        }));
        $this->assertSame($reboot, $check(fn(array &$data) => $data['edges'][3]['to'] = 'fixed'));
        $this->assertSame($rotate, $check(fn(array &$data) => $data['edges'][2]['pattern'] = 'rotate*'));
        $this->assertSame($rotate, $check(
            fn(array &$data) => $data['edges'][2]['conditions'] = [['var' => 'key', 'op' => 'eq', 'value' => 1]]
        ));
        $this->assertSame(
            get_string('regradebacktracking', 'qtype_scenario'),
            $check(fn(array &$data) => $data, ['backtrackmode' => 'strict'])
        );
        $this->assertSame(
            get_string('regradeprofiles', 'qtype_scenario'),
            $check(fn(array &$data) => $data['profiles'] = [['name' => 'A', 'values' => ['age' => '20', 'pulse' => '90']]])
        );
    }

    public function test_regrade_keeps_the_order_of_typed_actions(): void {
        $first = ['key' => 'polite', 'from' => 'logs', 'to' => 'logs', 'label' => 'Ask', 'pattern' => '*please*'];
        $second = ['key' => 'greedy', 'from' => 'logs', 'to' => 'logs', 'label' => 'Shout', 'pattern' => '*'];
        $edges = starter::graph()->to_array()['edges'];
        $old = $this->start(['edges' => [...$edges, $first]]);
        $this->assertNull($this->start(['edges' => [...$edges, $first, $second]])->validate_can_regrade_with_other_version($old));
        $this->assertSame(
            get_string('regradeaction', 'qtype_scenario', 'Ask'),
            $this->start(['edges' => [...$edges, $second, $first]])->validate_can_regrade_with_other_version($old)
        );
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
        $this->act(['wipe']);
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
        $this->assertStringContainsString('data-qscn-edge="wipe"', $this->currentoutput);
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
