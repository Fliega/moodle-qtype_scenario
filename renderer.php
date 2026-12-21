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

use qtype_scenario\graph\node;

/**
 * Shows the states a student has reached so far. States not reached yet are never sent to the browser.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_renderer extends qtype_renderer {
    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_scenario_question $question */
        $question = $qa->get_question();
        $simulation = $question->get_simulation(['path' => $qa->get_last_qt_var('path')]);

        $output = html_writer::div($question->format_questiontext($qa), 'qtext');
        $output .= $this->node($qa, $simulation->graph->start);
        foreach ($simulation->get_steps() as $step) {
            $output .= html_writer::tag('p', s($question->fill_in($step->edge->label)), ['class' => 'fw-bold']);
            $output .= $this->html($qa, $step->edge->feedback);
            $output .= $this->node($qa, $step->node);
        }
        return $output;
    }

    /**
     * A state with its title and content.
     *
     * @param question_attempt $qa Question attempt.
     * @param node $node State.
     * @return string HTML.
     */
    private function node(question_attempt $qa, node $node): string {
        $title = html_writer::tag('h4', s($qa->get_question()->fill_in($node->title)), ['class' => 'h5']);
        return html_writer::div($title . $this->html($qa, $node->content), 'qscn-node');
    }

    /**
     * Formatted HTML of the scenario with working media links.
     *
     * @param question_attempt $qa Question attempt.
     * @param string $html HTML written by the teacher.
     * @return string HTML.
     */
    private function html(question_attempt $qa, string $html): string {
        $question = $qa->get_question();
        return $question->format_text(
            $question->fill_in_html($html),
            FORMAT_HTML,
            $qa,
            'qtype_scenario',
            'casemedia',
            $question->id
        );
    }
}
