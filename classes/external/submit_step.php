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
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_scenario\event\simulation_ended;
use qtype_scenario\event\step_taken;
use qtype_scenario\event\step_undone;
use qtype_scenario\local\attempt_access;
use qtype_scenario\local\play_state;
use qtype_scenario\local\simulation;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');

/**
 * Takes one action in a scenario, or takes the last one back, and returns only what the student has now reached.
 *
 * The state machine decides whether the action is possible. The new path is stored through the question engine like any
 * other response, so the quiz, its reports and regrading see it. A sequence check refuses requests from an outdated page,
 * except for the last action sent once more.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class submit_step extends external_api {
    /** @var string Take an action offered as a choice. */
    public const ACTION_TAKE = 'take';

    /** @var string Type an answer that triggers an action. */
    public const ACTION_TEXT = 'text';

    /** @var string Take the last action back. */
    public const ACTION_UNDO = 'undo';

    /** @var int Seconds to wait for another request on the same question to finish. */
    private const LOCK_TIMEOUT = 5;

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'qubaid' => new external_value(PARAM_INT, 'Question usage id'),
            'slot' => new external_value(PARAM_INT, 'Slot of the question in the usage'),
            'sequencecheck' => new external_value(PARAM_INT, 'Sequence check of the page the student acted on'),
            'action' => new external_value(PARAM_ALPHA, 'take, text or undo'),
            'edgekey' => new external_value(PARAM_ALPHANUMEXT, 'Key of the action to take', VALUE_DEFAULT, ''),
            'text' => new external_value(PARAM_RAW, 'Typed answer as plain text', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Take the action.
     *
     * @param int $qubaid Question usage id.
     * @param int $slot Slot.
     * @param int $sequencecheck Sequence check of the page.
     * @param string $action One of the ACTION constants.
     * @param string $edgekey Key of the action, for take.
     * @param string $text Typed answer, for text.
     * @return array See {@see play_state::export()}.
     */
    public static function execute(
        int $qubaid,
        int $slot,
        int $sequencecheck,
        string $action,
        string $edgekey = '',
        string $text = ''
    ): array {
        [
            'qubaid' => $qubaid,
            'slot' => $slot,
            'sequencecheck' => $sequencecheck,
            'action' => $action,
            'edgekey' => $edgekey,
            'text' => $text,
        ] = self::validate_parameters(self::execute_parameters(), [
            'qubaid' => $qubaid,
            'slot' => $slot,
            'sequencecheck' => $sequencecheck,
            'action' => $action,
            'edgekey' => $edgekey,
            'text' => $text,
        ]);
        if (!in_array($action, [self::ACTION_TAKE, self::ACTION_TEXT, self::ACTION_UNDO], true)) {
            throw new \invalid_parameter_exception('Unknown action ' . $action);
        }

        $lock = \core\lock\lock_config::get_lock_factory('qtype_scenario_step')
            ->get_lock($qubaid . '-' . $slot, self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('busy', 'qtype_scenario');
        }
        try {
            return self::act($qubaid, $slot, $sequencecheck, $action, $edgekey, trim($text));
        } finally {
            $lock->release();
        }
    }

    /**
     * Take the action while holding the lock.
     *
     * @param int $qubaid Question usage id.
     * @param int $slot Slot.
     * @param int $sequencecheck Sequence check of the page.
     * @param string $action One of the ACTION constants.
     * @param string $edgekey Key of the action.
     * @param string $text Typed answer.
     * @return array
     */
    private static function act(int $qubaid, int $slot, int $sequencecheck, string $action, string $edgekey, string $text): array {
        global $DB;
        $access = new attempt_access(\question_engine::load_questions_usage_by_activity($qubaid));
        $context = $access->get_context();
        self::validate_context($context);
        $qa = $access->require_can_act($slot);

        /** @var \qtype_scenario_question $question */
        $question = $qa->get_question();
        $simulation = $question->get_simulation(['path' => $qa->get_last_qt_var('path')]);
        $count = $qa->get_sequence_check_count();
        if ($count === $sequencecheck + 1 && $simulation->ends_with($action, $edgekey, $text)) {
            // The answer to this request was lost on its way, and the student tried again. The action counts once.
            return (new play_state($qa, $simulation))->export();
        }
        if ($count !== $sequencecheck) {
            throw new \moodle_exception('outofdate', 'qtype_scenario');
        }
        $wasrunning = $simulation->get_status() === simulation::STATUS_RUNNING;
        $done = match ($action) {
            self::ACTION_TAKE => $edgekey !== '' && $simulation->take($edgekey),
            self::ACTION_TEXT => $text !== '' && $simulation->take_text($text),
            self::ACTION_UNDO => $simulation->undo(),
        };
        if (!$done && $wasrunning && $action === self::ACTION_TEXT) {
            // The page is up to date, so it must not be reloaded: that would lose the text and other unsaved answers.
            throw new \moodle_exception('textnotunderstood', 'qtype_scenario');
        }
        if (!$done) {
            throw new \moodle_exception('actionnotpossible', 'qtype_scenario');
        }

        $transaction = $DB->start_delegated_transaction();
        $access->quba->process_action($slot, ['path' => $simulation->get_log()]);
        \question_engine::save_questions_usage_by_activity($access->quba);
        $transaction->allow_commit();

        $qa = $access->quba->get_question_attempt($slot);
        $event = $action === self::ACTION_UNDO ? step_undone::class : step_taken::class;
        $event::create_from_simulation($qa, $context, $simulation)->trigger();
        if ($wasrunning && $simulation->get_status() !== simulation::STATUS_RUNNING) {
            simulation_ended::create_from_simulation($qa, $context, $simulation)->trigger();
        }
        return (new play_state($qa, $simulation))->export();
    }

    /**
     * Return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return play_state::structure();
    }
}
