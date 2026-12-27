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
 * Definition class of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\graph\edge;
use qtype_scenario\graph\graph;
use qtype_scenario\grading\result;
use qtype_scenario\grading\trajectory_grader;
use qtype_scenario\local\modes;
use qtype_scenario\local\simulation;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/questionbase.php');

/**
 * A scenario question in use.
 *
 * The response is one variable, path: the log of the student's actions. Only the server writes it. It is not in the
 * expected data, so a form post cannot contain it, and it is replayed through the state machine whenever it is read.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_question extends question_graded_automatically {
    /** @var graph Scenario. */
    public graph $graph;

    /** @var string Simulation mode. */
    public string $scenariomode = modes::DIAGNOSTIC;

    /** @var string Backtracking mode. */
    public string $backtrackmode = modes::BACKTRACK_STRICT;

    /** @var float Penalty each time the student goes back. */
    public float $backtrackpenalty = 0.0;

    /** @var float Penalty each time an action is repeated. */
    public float $repeatpenalty = 0.0;

    /** @var bool Whether a catastrophic action sets the grade to 0. */
    public bool $fatalzero = false;

    /** @var array Grading weights with the keys outcome, milestones and efficiency. */
    public array $weights = [];

    /** @var array<string, string> Placeholder values of the case profile of this attempt. */
    protected array $profile = [];

    #[\Override]
    public function make_behaviour(question_attempt $qa, $preferredbehaviour) {
        // Other behaviours read the response from the posted form or add steps without a path.
        return question_engine::make_behaviour('deferredfeedback', $qa, 'deferredfeedback');
    }

    #[\Override]
    public function get_num_variants() {
        return max(1, count($this->graph->profiles));
    }

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $this->profile = $this->graph->profiles[$variant - 1]['values'] ?? [];
        $step->set_qt_var('_profile', json_encode($this->profile, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT));
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $profile = json_decode((string)$step->get_qt_var('_profile'), true);
        $this->profile = is_array($profile) ? $profile : [];
    }

    /**
     * Whether an attempt at this version can be regraded with another one.
     *
     * The path of the attempt is played again in the other version. It must not stop or end at another place there.
     *
     * @param question_definition $otherversion Version to regrade with.
     * @return string|null Reason why not.
     */
    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $reason = parent::validate_can_regrade_with_other_version($otherversion);
        if ($reason !== null) {
            return $reason;
        }
        if ($this->graph->start->key !== $otherversion->graph->start->key) {
            return get_string('regradestart', 'qtype_scenario');
        }
        $changed = $this->find_changed_action($otherversion->graph);
        if ($changed !== null) {
            // Quiz shows the reason as HTML.
            return get_string('regradeaction', 'qtype_scenario', s($changed->label));
        }
        $freedom = array_flip([modes::BACKTRACK_STRICT, modes::BACKTRACK_PENALIZED, modes::BACKTRACK_FREE]);
        if ($freedom[$otherversion->backtrackmode] < $freedom[$this->backtrackmode]) {
            return get_string('regradebacktracking', 'qtype_scenario');
        }
        if ($this->runs_out_earlier($otherversion)) {
            return get_string('regraderesources', 'qtype_scenario');
        }
        // The attempt keeps the values of its case, so new names would stay empty.
        $names = static fn(graph $graph): array => $graph->profiles ? array_keys($graph->profiles[0]['values']) : [];
        if (array_diff($names($otherversion->graph), $names($this->graph))) {
            return get_string('regradeprofiles', 'qtype_scenario');
        }
        return null;
    }

    #[\Override]
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        // The parent method asks the new version about the old one. The answer depends on the direction.
        $reason = $oldquestion->validate_can_regrade_with_other_version($this);
        if ($reason !== null) {
            throw new coding_exception($reason);
        }
        return $oldstep->get_qt_data();
    }

    /**
     * The first action of this version that cannot be taken in the same way in another version.
     *
     * @param graph $other Graph of the other version.
     * @return edge|null
     */
    private function find_changed_action(graph $other): ?edge {
        $typed = static fn(graph $graph, string $node): array => array_keys(
            array_filter($graph->edges_from($node), static fn(edge $edge): bool => $edge->is_typed())
        );
        $ends = static fn(graph $graph, edge $edge): array =>
            [$edge->type === edge::TYPE_FATAL, $graph->nodes[$edge->to]->is_terminal()];
        foreach ($this->graph->edges as $key => $edge) {
            $new = $other->edges[$key] ?? null;
            if (
                $new === null
                || [$new->from, $new->to, $new->pattern] !== [$edge->from, $edge->to, $edge->pattern]
                || $new->conditions != $edge->conditions
                || $new->effects != $edge->effects
                || $ends($other, $new) !== $ends($this->graph, $edge)
            ) {
                return $edge;
            }
            // A new typed action in front would catch the texts of this one.
            $before = $typed($this->graph, $edge->from);
            if ($edge->is_typed() && array_slice($typed($other, $edge->from), 0, count($before)) !== $before) {
                return $edge;
            }
        }
        return null;
    }

    /**
     * Whether a resource can run out earlier in another version, which would end a path before its last action.
     *
     * @param self $other Other version.
     * @return bool
     */
    private function runs_out_earlier(self $other): bool {
        if ($other->scenariomode !== modes::RESOURCE) {
            return false;
        }
        foreach ($other->graph->resources as $key => $new) {
            $old = $this->graph->resources[$key] ?? null;
            if ($old === null || $this->scenariomode !== modes::RESOURCE || $new->limit < $old->limit) {
                return true;
            }
            if (
                $this->backtrackmode === modes::BACKTRACK_PENALIZED
                && $other->backtrackmode === modes::BACKTRACK_PENALIZED
                && $new->backtrackcost > $old->backtrackcost
            ) {
                return true;
            }
            foreach ($this->graph->edges as $edgekey => $edge) {
                if (($other->graph->edges[$edgekey]->costs[$key] ?? 0) > ($edge->costs[$key] ?? 0)) {
                    return true;
                }
            }
        }
        return false;
    }

    #[\Override]
    public function get_expected_data() {
        return [];
    }

    #[\Override]
    public function get_correct_response() {
        $simulation = $this->get_optimal_simulation();
        return $simulation === null ? null : ['path' => $simulation->get_log()];
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        return (bool)$this->get_simulation($response)->get_steps();
    }

    #[\Override]
    public function is_complete_response(array $response) {
        return $this->get_simulation($response)->get_status() !== simulation::STATUS_RUNNING;
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        // Saving the quiz page sends no path. That must not count as a new, empty response.
        return !array_key_exists('path', $newresponse)
            || question_utils::arrays_same_at_key($prevresponse, $newresponse, 'path');
    }

    #[\Override]
    public function get_validation_error(array $response) {
        return $this->is_complete_response($response) ? '' : get_string('pleasefinish', 'qtype_scenario');
    }

    #[\Override]
    public function summarise_response(array $response) {
        $simulation = $this->get_simulation($response);
        $labels = [];
        foreach ($simulation->get_steps() as $step) {
            $label = $this->fill_in($step->edge->label);
            $labels[] = $step->text === '' ? $label : $label . ' "' . $step->text . '"';
        }
        if (!$labels) {
            return null;
        }
        return implode(' > ', $labels) . ' [' . $this->fill_in($simulation->get_node()->title) . ']';
    }

    #[\Override]
    public function classify_response(array $response) {
        $simulation = $this->get_simulation($response);
        if ($simulation->get_status() !== simulation::STATUS_CONCLUDED) {
            return [$this->id => question_classified_response::no_response()];
        }
        $node = $simulation->get_node();
        return [$this->id => new question_classified_response($node->key, $node->title, $node->outcome)];
    }

    #[\Override]
    public function grade_response(array $response) {
        $fraction = $this->grade_details($response)->fraction;
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if ($component !== 'qtype_scenario') {
            return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
        }
        return $filearea === 'casemedia'
            && count($args) === 2
            && (int)$args[0] === (int)$this->id
            && $this->is_file_unlocked($qa, $options, $args[1]);
    }

    /**
     * The simulation in the state a response describes.
     *
     * @param array $response Response.
     * @return simulation
     */
    public function get_simulation(array $response): simulation {
        $simulation = new simulation($this->graph, $this->scenariomode, $this->backtrackmode);
        return $simulation->replay($response['path'] ?? null);
    }

    /**
     * The simulation after the teacher's reference solution.
     *
     * @return simulation|null Null if there is no reference solution or it does not reach an ending.
     */
    public function get_optimal_simulation(): ?simulation {
        $simulation = new simulation($this->graph, $this->scenariomode, $this->backtrackmode);
        return $simulation->take_reference() ? $simulation : null;
    }

    /**
     * Grade of a response with all components.
     *
     * @param array $response Response.
     * @return result
     */
    public function grade_details(array $response): result {
        $grader = new trajectory_grader(
            $this->weights,
            $this->repeatpenalty,
            $this->backtrackmode === modes::BACKTRACK_PENALIZED ? $this->backtrackpenalty : 0.0,
            $this->fatalzero
        );
        return $grader->grade($this->get_simulation($response));
    }

    /**
     * Fill in the values of the case profile in plain text.
     *
     * @param string $text Text with placeholders such as {{pulse}}.
     * @return string
     */
    public function fill_in(string $text): string {
        return $this->replace_placeholders($text, $this->profile);
    }

    /**
     * Fill in the values of the case profile in HTML.
     *
     * @param string $html HTML with placeholders such as {{pulse}}.
     * @return string
     */
    public function fill_in_html(string $html): string {
        return $this->replace_placeholders($html, array_map(static fn($value): string => s($value), $this->profile));
    }

    /**
     * Replace placeholders.
     *
     * @param string $text Text.
     * @param string[] $values Values by placeholder name.
     * @return string
     */
    private function replace_placeholders(string $text, array $values): string {
        $pairs = [];
        foreach ($values as $name => $value) {
            $pairs['{{' . $name . '}}'] = $value;
        }
        return $pairs ? strtr($text, $pairs) : $text;
    }

    /**
     * Whether a media file belongs to something the student has already seen.
     *
     * @param question_attempt $qa Question attempt.
     * @param question_display_options $options Display options.
     * @param string $filename File name.
     * @return bool
     */
    private function is_file_unlocked(question_attempt $qa, question_display_options $options, string $filename): bool {
        $seen = [$this->get_simulation(['path' => $qa->get_last_qt_var('path')])];
        if ($options->rightanswer && $qa->get_state()->is_finished()) {
            $seen[] = $this->get_optimal_simulation();
        }
        $html = $this->graph->start->content;
        if (count($seen) > 1) {
            // The review explains every critical action, on the reference path or not.
            foreach ($this->graph->milestones() as $edge) {
                $html .= ' ' . $edge->feedback;
            }
        }
        foreach (array_filter($seen) as $simulation) {
            foreach ($simulation->get_steps() as $step) {
                $html .= ' ' . $step->edge->feedback . ' ' . $step->node->content;
            }
        }
        $html = $this->fill_in_html($html);
        preg_match_all('~@@PLUGINFILE@@/([^"\'<>\s?#]+)~', $html, $matches);
        $names = array_map(static fn(string $name): string => rawurldecode(html_entity_decode($name)), $matches[1]);
        return in_array($filename, $names, true);
    }
}
