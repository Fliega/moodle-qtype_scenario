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
 * Question type class of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\graph\definition_parser;
use qtype_scenario\graph\graph;
use qtype_scenario\graph\storage;
use qtype_scenario\local\modes;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * Loads, saves, imports and exports scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario extends question_type {
    /** @var array<string, string|int|float> Simple settings of a question and the values used when one is missing. */
    public const OPTION_FIELDS = [
        'scenariomode' => 'diagnostic',
        'backtrackmode' => 'strict',
        'backtrackpenalty' => 0.1,
        'repeatpenalty' => 0,
        'fatalzero' => 0,
    ];

    /** @var array<string, float> Default grading weights. */
    public const DEFAULT_WEIGHTS = ['outcome' => 0.5, 'milestones' => 0.3, 'efficiency' => 0.2];

    #[\Override]
    public function get_question_options($question) {
        global $DB;
        parent::get_question_options($question);
        $options = $DB->get_record('qtype_scenario_options', ['questionid' => $question->id]);
        if (!$options) {
            return false;
        }
        $filter = ['questionid' => $question->id];
        foreach ((array)$options as $name => $value) {
            $question->options->$name = $value;
        }
        $question->options->nodes = $DB->get_records('qtype_scenario_nodes', $filter, 'sortorder, id');
        $question->options->edges = $DB->get_records('qtype_scenario_edges', $filter, 'sortorder, id');
        storage::add_node_keys($question->options->nodes, $question->options->edges);
        return true;
    }

    #[\Override]
    public function save_defaults_for_new_questions(stdClass $fromform): void {
        parent::save_defaults_for_new_questions($fromform);
        $fields = array_keys(self::OPTION_FIELDS);
        foreach (array_keys(self::DEFAULT_WEIGHTS) as $name) {
            $fields[] = 'weight' . $name;
        }
        foreach ($fields as $field) {
            if (isset($fromform->$field)) {
                $this->set_default_value($field, (string)$fromform->$field);
            }
        }
    }

    #[\Override]
    public function save_question_options($question) {
        global $DB;
        $parser = new definition_parser((string)$question->scenario);
        $graph = $parser->get_graph();
        if ($graph === null) {
            return (object)['error' => implode(' ', $parser->get_errors())];
        }
        $error = $this->find_invalid_setting($question);
        if ($error !== null) {
            return (object)['error' => $error];
        }

        $record = (object)['questionid' => $question->id];
        foreach (self::OPTION_FIELDS as $field => $default) {
            $record->$field = $question->$field ?? $default;
        }
        $weights = [];
        foreach (self::DEFAULT_WEIGHTS as $name => $default) {
            $weights[$name] = (float)($question->{'weight' . $name} ?? $default);
        }
        $definition = $graph->to_array();
        $record->startnodeid = storage::save((int)$question->id, $graph);
        $record->gradingweights = storage::encode($weights);
        $record->resourceconfig = storage::encode($definition['resources']);
        $record->profiles = storage::encode($definition['profiles']);
        $record->optimalpath = storage::encode($definition['optimalpath']);

        $record->id = $DB->get_field('qtype_scenario_options', 'id', ['questionid' => $question->id]);
        if ($record->id) {
            $DB->update_record('qtype_scenario_options', $record);
        } else {
            unset($record->id);
            $DB->insert_record('qtype_scenario_options', $record);
        }

        if (isset($question->casemedia)) {
            file_save_draft_area_files(
                $question->casemedia,
                $question->context->id,
                'qtype_scenario',
                'casemedia',
                $question->id,
                self::file_options()
            );
        }
        return true;
    }

    /**
     * Look for a setting the editing form would not accept. An imported file can contain anything.
     *
     * @param stdClass $question Question data from the form or from an import.
     * @return string|null The problem, ready to show, or null if there is none.
     */
    private function find_invalid_setting(stdClass $question): ?string {
        $choices = ['scenariomode' => modes::SCENARIO_MODES, 'backtrackmode' => modes::BACKTRACK_MODES];
        foreach ($choices as $field => $allowed) {
            if (!in_array($question->$field ?? self::OPTION_FIELDS[$field], $allowed, true)) {
                return get_string('errorchoice', 'qtype_scenario', ['key' => s($question->name ?? ''), 'field' => $field]);
            }
        }
        $fractions = ['backtrackpenalty', 'repeatpenalty', 'fatalzero'];
        foreach (array_keys(self::DEFAULT_WEIGHTS) as $name) {
            $fractions[] = 'weight' . $name;
        }
        foreach ($fractions as $field) {
            $value = $question->$field ?? 0;
            if (!is_numeric($value) || $value < 0 || $value > 1) {
                return get_string('errorfraction', 'qtype_scenario', ['key' => s($question->name ?? ''), 'field' => $field]);
            }
        }
        return null;
    }

    #[\Override]
    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);
        $options = $questiondata->options;
        $question->graph = self::load_graph($options);
        $question->scenariomode = $options->scenariomode;
        $question->backtrackmode = $options->backtrackmode;
        $question->backtrackpenalty = (float)$options->backtrackpenalty;
        $question->repeatpenalty = (float)$options->repeatpenalty;
        $question->fatalzero = (bool)$options->fatalzero;
        $question->weights = storage::decode($options->gradingweights);
    }

    #[\Override]
    public function delete_question($questionid, $contextid) {
        global $DB;
        storage::delete((int)$questionid);
        $DB->delete_records('qtype_scenario_options', ['questionid' => $questionid]);
        parent::delete_question($questionid, $contextid);
    }

    #[\Override]
    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        get_file_storage()->move_area_files_to_new_context(
            $oldcontextid,
            $newcontextid,
            'qtype_scenario',
            'casemedia',
            $questionid
        );
    }

    #[\Override]
    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        get_file_storage()->delete_area_files($contextid, 'qtype_scenario', 'casemedia', $questionid);
    }

    #[\Override]
    public function get_random_guess_score($questiondata) {
        // The chance of guessing a path depends on the scenario and is not known.
        return null;
    }

    #[\Override]
    public function get_possible_responses($questiondata) {
        $responses = [];
        foreach (self::load_graph($questiondata->options)->nodes as $node) {
            if ($node->is_terminal()) {
                $responses[$node->key] = new question_possible_response($node->title, $node->outcome);
            }
        }
        $responses[null] = question_possible_response::no_response();
        return [$questiondata->id => $responses];
    }

    #[\Override]
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (($data['@']['type'] ?? '') !== 'scenario') {
            return false;
        }
        $question = $format->import_headers($data);
        $question->qtype = 'scenario';
        foreach (self::OPTION_FIELDS as $field => $default) {
            $question->$field = $format->getpath($data, ['#', $field, 0, '#'], $default);
        }
        foreach (self::DEFAULT_WEIGHTS as $name => $default) {
            $question->{'weight' . $name} = $format->getpath($data, ['#', 'weight' . $name, 0, '#'], $default);
        }
        $question->scenario = $format->getpath($data, ['#', 'scenario', 0, '#'], '');
        $question->casemedia = $format->import_files_as_draft($format->getpath($data, ['#', 'casemedia', 0, '#', 'file'], []));
        return $question;
    }

    #[\Override]
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $output = '';
        foreach (array_keys(self::OPTION_FIELDS) as $field) {
            $output .= "    <{$field}>" . $format->xml_escape((string)$question->options->$field) . "</{$field}>\n";
        }
        $weights = storage::decode($question->options->gradingweights);
        foreach (self::DEFAULT_WEIGHTS as $name => $default) {
            $output .= "    <weight{$name}>" . ($weights[$name] ?? $default) . "</weight{$name}>\n";
        }
        $json = self::load_graph($question->options)->to_json();
        $output .= '    <scenario>' . $format->xml_escape($json) . "</scenario>\n";
        $files = get_file_storage()->get_area_files($question->contextid, 'qtype_scenario', 'casemedia', $question->id);
        $output .= '    <casemedia>' . $format->write_files($files) . "</casemedia>\n";
        return $output;
    }

    /**
     * The scenario of a question loaded by {@see get_question_options()}.
     *
     * @param stdClass $options Question options.
     * @return graph
     */
    public static function load_graph(stdClass $options): graph {
        return storage::build($options, $options->nodes, $options->edges);
    }

    /**
     * Options of the media file area.
     *
     * @return array
     */
    public static function file_options(): array {
        return ['subdirs' => 0, 'maxfiles' => 100, 'accepted_types' => ['image', 'audio', 'video', '.pdf']];
    }
}
