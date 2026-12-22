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

/**
 * Renderer of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\local\debrief as debrief_service;
use qtype_scenario\output\debrief;
use qtype_scenario\output\player;

/**
 * Shows the states a student has reached so far. States not reached yet are never sent to the browser.
 *
 * On review, the feedback audits each decision and the right answer compares the path with the reference solution.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_renderer extends qtype_renderer {
    /** @var bool Whether the review may show marks, and with them the grade by component. */
    private bool $showmarks = false;

    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_scenario_question $question */
        $question = $qa->get_question();
        $simulation = $question->get_simulation(['path' => $qa->get_last_qt_var('path')]);
        $interactive = !$options->readonly && !$qa->get_state()->is_finished();
        $player = new player($qa, $simulation, $interactive);
        $data = $player->export_for_template($this);

        if ($interactive) {
            $this->page->requires->js_call_amd('qtype_scenario/student_scenario', 'init', [$data['uniqid']]);
        }
        return html_writer::div($question->format_questiontext($qa), 'qtext')
            . $this->render_from_template('qtype_scenario/player', $data);
    }

    #[\Override]
    public function feedback(question_attempt $qa, question_display_options $options) {
        $this->showmarks = $options->marks >= question_display_options::MARK_AND_MAX;
        return parent::feedback($qa, $options);
    }

    #[\Override]
    public function specific_feedback(question_attempt $qa) {
        $data = $this->debrief($qa)->export_audit();
        return $this->render_from_template('qtype_scenario/debrief', $data);
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        $data = $this->debrief($qa)->export_comparison();
        return $this->render_from_template('qtype_scenario/comparison', $data);
    }

    /**
     * The debrief of the student's last path.
     *
     * @param question_attempt $qa Question attempt.
     * @return debrief
     */
    private function debrief(question_attempt $qa): debrief {
        /** @var qtype_scenario_question $question */
        $question = $qa->get_question();
        $response = ['path' => $qa->get_last_qt_var('path')];
        $service = new debrief_service($question->get_simulation($response), $question->get_optimal_simulation());
        return new debrief($qa, $service, $question->grade_details($response), $this->showmarks);
    }
}
