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

use mod_quiz\quiz_attempt;

/**
 * Decides whether the current user may act in a scenario of a question usage.
 *
 * Only the owner of an open attempt may act: a quiz attempt in progress that is still within its time, or the user's own
 * question preview. Usages of other components are refused until their rules are added here.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_access {
    /**
     * Constructor.
     *
     * @param \question_usage_by_activity $quba Question usage.
     */
    public function __construct(
        /** @var \question_usage_by_activity Question usage. */
        public readonly \question_usage_by_activity $quba
    ) {
    }

    /**
     * The context the request must be validated in.
     *
     * @return \context
     */
    public function get_context(): \context {
        return $this->quba->get_owning_context();
    }

    /**
     * Check that the current user may act in a slot now. Call after validating the context.
     *
     * @param int $slot Slot of the question.
     * @return \question_attempt The question attempt of the slot.
     * @throws \moodle_exception If the user may not act.
     */
    public function require_can_act(int $slot): \question_attempt {
        if (!in_array($slot, $this->quba->get_slots(), true)) {
            throw new \invalid_parameter_exception('Unknown slot ' . $slot);
        }
        $qa = $this->quba->get_question_attempt($slot);
        if (!$qa->get_question(false) instanceof \qtype_scenario_question) {
            throw new \invalid_parameter_exception('The question in slot ' . $slot . ' is not a scenario.');
        }

        match ($this->quba->get_owning_component()) {
            'mod_quiz' => $this->require_quiz_attempt_open($slot),
            'core_question_preview' => $this->require_own_preview($qa),
            default => throw new \moodle_exception('unsupportedusage', 'qtype_scenario'),
        };

        if ($qa->get_state()->is_finished()) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }
        return $qa;
    }

    /**
     * The quiz attempt must belong to the user, be in progress, be within its time and pass the quiz access rules.
     *
     * @param int $slot Slot of the scenario.
     * @throws \moodle_exception
     */
    private function require_quiz_attempt_open(int $slot): void {
        global $USER;
        $attemptobj = quiz_attempt::create_from_usage_id($this->quba->get_id());
        if ((int)$attemptobj->get_userid() !== (int)$USER->id) {
            throw new \moodle_exception('notyourattempt', 'qtype_scenario');
        }
        $attemptobj->require_capability($attemptobj->is_preview() ? 'mod/quiz:preview' : 'mod/quiz:attempt');
        if ($attemptobj->get_state() !== quiz_attempt::IN_PROGRESS) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }

        // With sequential navigation, the pages before and after the current one are closed.
        if (!$attemptobj->check_page_access((int)$attemptobj->get_question_page($slot), false)) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }

        $timenow = time();
        $accessmanager = $attemptobj->get_access_manager($timenow);
        $endtime = $accessmanager->get_end_time($attemptobj->get_attempt());
        if ($endtime !== false && $timenow > $endtime) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }
        if ($accessmanager->is_preflight_check_required((int)$attemptobj->get_attemptid())) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }
        $reasons = $accessmanager->prevent_access();
        if ($reasons && !$attemptobj->is_preview()) {
            throw new \moodle_exception('attemptclosed', 'qtype_scenario');
        }
    }

    /**
     * A preview must belong to the user, who must still be allowed to use the question.
     *
     * @param \question_attempt $qa Question attempt.
     * @throws \moodle_exception
     */
    private function require_own_preview(\question_attempt $qa): void {
        global $USER;
        $context = $this->get_context();
        if ($context->contextlevel !== CONTEXT_USER || (int)$context->instanceid !== (int)$USER->id) {
            throw new \moodle_exception('notyourattempt', 'qtype_scenario');
        }
        question_require_capability_on($qa->get_question_id(), 'use');
    }
}
