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
 * Editing form of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use qtype_scenario\graph\definition_parser;
use qtype_scenario\graph\starter;
use qtype_scenario\graph\storage;
use qtype_scenario\local\modes;

/**
 * Editing form of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_edit_form extends question_edit_form {
    #[\Override]
    protected function definition_inner($mform) {
        $config = get_config('qtype_scenario');

        $mform->addElement('header', 'scenarioheader', get_string('scenarioheader', 'qtype_scenario'));
        $mform->setExpanded('scenarioheader');
        $mform->addElement('select', 'scenariomode', get_string('scenariomode', 'qtype_scenario'), modes::scenario_menu());
        $mform->addHelpButton('scenariomode', 'scenariomode', 'qtype_scenario');
        $mform->setDefault('scenariomode', $config->scenariomode ?? modes::DIAGNOSTIC);

        $mform->addElement(
            'textarea',
            'scenario',
            get_string('scenario', 'qtype_scenario'),
            ['rows' => 24, 'cols' => 100, 'class' => 'font-monospace', 'spellcheck' => 'false']
        );
        $mform->setType('scenario', PARAM_RAW);
        $mform->addHelpButton('scenario', 'scenario', 'qtype_scenario');
        $mform->setDefault('scenario', starter::graph()->to_json());

        $mform->addElement(
            'filemanager',
            'casemedia',
            get_string('casemedia', 'qtype_scenario'),
            null,
            qtype_scenario::file_options()
        );
        $mform->addHelpButton('casemedia', 'casemedia', 'qtype_scenario');

        $this->add_backtracking_fields($mform, $config);
        $this->add_grading_fields($mform);
    }

    /**
     * Fields for going back.
     *
     * @param MoodleQuickForm $mform Form.
     * @param stdClass $config Site defaults.
     */
    private function add_backtracking_fields(MoodleQuickForm $mform, stdClass $config): void {
        $mform->addElement('select', 'backtrackmode', get_string('backtrackmode', 'qtype_scenario'), modes::backtrack_menu());
        $mform->addHelpButton('backtrackmode', 'backtrackmode', 'qtype_scenario');
        $mform->setDefault('backtrackmode', $config->backtrackmode ?? modes::BACKTRACK_STRICT);
        $this->add_fraction($mform, 'backtrackpenalty', qtype_scenario::OPTION_FIELDS['backtrackpenalty']);
        $mform->hideIf('backtrackpenalty', 'backtrackmode', 'neq', modes::BACKTRACK_PENALIZED);
    }

    /**
     * Fields for grading.
     *
     * @param MoodleQuickForm $mform Form.
     */
    private function add_grading_fields(MoodleQuickForm $mform): void {
        $mform->addElement('header', 'gradingheader', get_string('gradingheader', 'qtype_scenario'));
        foreach (qtype_scenario::DEFAULT_WEIGHTS as $name => $default) {
            $this->add_fraction($mform, 'weight' . $name, $default);
        }
        $this->add_fraction($mform, 'repeatpenalty', qtype_scenario::OPTION_FIELDS['repeatpenalty']);
        $mform->addElement('selectyesno', 'fatalzero', get_string('fatalzero', 'qtype_scenario'));
        $mform->addHelpButton('fatalzero', 'fatalzero', 'qtype_scenario');
        $mform->setDefault('fatalzero', 0);
    }

    /**
     * Add a field for a number from 0 to 1.
     *
     * @param MoodleQuickForm $mform Form.
     * @param string $name Field name, also the language string.
     * @param float $default Default value.
     */
    private function add_fraction(MoodleQuickForm $mform, string $name, float $default): void {
        $mform->addElement('float', $name, get_string($name, 'qtype_scenario'), ['size' => 5]);
        $mform->addHelpButton($name, $name, 'qtype_scenario');
        $mform->setDefault($name, $default);
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        if (empty($question->options->nodes)) {
            return $question;
        }
        foreach (array_keys(qtype_scenario::OPTION_FIELDS) as $field) {
            $question->$field = $question->options->$field;
        }
        foreach (storage::decode($question->options->gradingweights) as $name => $weight) {
            $question->{'weight' . $name} = $weight;
        }
        $question->scenario = qtype_scenario::load_graph($question->options)->to_json();

        $draftid = file_get_submitted_draft_itemid('casemedia');
        file_prepare_draft_area(
            $draftid,
            $this->context->id,
            'qtype_scenario',
            'casemedia',
            empty($question->id) ? null : (int)$question->id,
            qtype_scenario::file_options()
        );
        $question->casemedia = $draftid;
        return $question;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $problems = (new definition_parser((string)$data['scenario']))->get_errors();
        if ($problems) {
            $errors['scenario'] = implode('<br>', $problems);
        }

        $sum = 0.0;
        foreach (array_keys(qtype_scenario::DEFAULT_WEIGHTS) as $name) {
            $sum += (float)$data['weight' . $name];
        }
        if (abs($sum - 1) > 0.001) {
            $errors['weightoutcome'] = get_string('errorweights', 'qtype_scenario');
        }
        foreach (['weightoutcome', 'weightmilestones', 'weightefficiency', 'repeatpenalty', 'backtrackpenalty'] as $field) {
            $value = $data[$field] ?? 0;
            if ($value === false || $value < 0 || $value > 1) {
                $errors[$field] = get_string('errorrange', 'qtype_scenario');
            }
        }
        return $errors;
    }

    #[\Override]
    public function qtype() {
        return 'scenario';
    }
}
