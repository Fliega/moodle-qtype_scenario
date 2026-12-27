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

use qtype_scenario\graph\starter;
use qtype_scenario\graph\storage;
use qtype_scenario\graph\template_library;
use qtype_scenario\local\modes;
use qtype_scenario\local\scenario_check;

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
        $mform->setDefault(
            'scenariomode',
            $this->get_default_value('scenariomode', $config->scenariomode ?? modes::DIAGNOSTIC)
        );

        $mform->addGroup([
            $mform->createElement('select', 'template', get_string('template', 'qtype_scenario'), template_library::menu()),
            $mform->createElement('submit', 'loadtemplate', get_string('loadtemplate', 'qtype_scenario')),
        ], 'templategroup', get_string('template', 'qtype_scenario'), ' ', false);
        $mform->addHelpButton('templategroup', 'template', 'qtype_scenario');
        $mform->registerNoSubmitButton('loadtemplate');

        $this->add_editor($mform);
        $mform->addElement(
            'textarea',
            'scenario',
            get_string('scenario', 'qtype_scenario'),
            ['rows' => 24, 'cols' => 100, 'class' => 'qscn-definition font-monospace', 'spellcheck' => 'false']
        );
        $mform->setType('scenario', PARAM_RAW);
        $mform->addHelpButton('scenario', 'scenario', 'qtype_scenario');
        $mform->setDefault('scenario', starter::graph()->to_json());

        $mform->addElement('static', 'graphcheck', get_string('graphcheck', 'qtype_scenario'), '');
        $mform->addElement('advcheckbox', 'acceptwarnings', '', get_string('acceptwarnings', 'qtype_scenario'));
        $mform->addElement('submit', 'checkscenario', get_string('checkscenario', 'qtype_scenario'));
        $mform->registerNoSubmitButton('checkscenario');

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
     * The visual editor. It works on the JSON field, which stays the fallback without JavaScript.
     *
     * @param MoodleQuickForm $mform Form.
     */
    private function add_editor(MoodleQuickForm $mform): void {
        global $OUTPUT, $PAGE;
        $id = html_writer::random_id('qscn-author');
        $mform->addElement('html', $OUTPUT->render_from_template('qtype_scenario/author', ['id' => $id]));
        $PAGE->requires->js_call_amd('qtype_scenario/author_scenario', 'init', [$id, 'id_scenario', $this->context->id]);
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
        $mform->setDefault(
            'backtrackmode',
            $this->get_default_value('backtrackmode', $config->backtrackmode ?? modes::BACKTRACK_STRICT)
        );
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
        $mform->setDefault('fatalzero', $this->get_default_value('fatalzero', 0));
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
        $mform->setDefault($name, $this->get_default_value($name, $default));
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
    public function definition_after_data() {
        parent::definition_after_data();
        $mform = $this->_form;
        $template = $this->optional_param('template', '', PARAM_ALPHA);
        if ($this->optional_param('loadtemplate', '', PARAM_RAW) !== '' && isset(template_library::MODES[$template])) {
            $mform->getElement('scenario')->setValue(template_library::get($template)->to_json());
            $mform->getElement('scenariomode')->setValue(template_library::MODES[$template]);
        }

        $values = [];
        foreach (['scenario', 'scenariomode', ...self::grading_fields()] as $field) {
            $value = $mform->getElementValue($field);
            $values[$field] = is_array($value) ? reset($value) : $value;
        }
        $check = scenario_check::from_form($values, array_keys(qtype_scenario::DEFAULT_WEIGHTS));
        if (!$check->warnings) {
            $mform->removeElement('acceptwarnings');
        }
        $mform->getElement('graphcheck')->setText($this->check_result($check));
    }

    /**
     * What the checks found, for the form.
     *
     * @param scenario_check $check Result of the checks.
     * @return string HTML.
     */
    private function check_result(scenario_check $check): string {
        $output = '';
        $groups = ['danger' => $check->errors, 'warning' => $check->warnings, 'info' => $check->notices];
        foreach ($groups as $style => $messages) {
            if ($messages) {
                $output .= html_writer::div(html_writer::alist($messages, ['class' => 'mb-0']), 'alert alert-' . $style);
            }
        }
        $output = $output ?: html_writer::div(get_string('graphcheckok', 'qtype_scenario'), 'alert alert-success');
        return html_writer::div($output, '', ['data-qscn-region' => 'formcheck']);
    }

    /**
     * Fields that decide which grades are possible.
     *
     * @return string[]
     */
    private static function grading_fields(): array {
        return ['weightoutcome', 'weightmilestones', 'weightefficiency', 'repeatpenalty'];
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $check = scenario_check::from_form($data, array_keys(qtype_scenario::DEFAULT_WEIGHTS));
        if ($check->errors) {
            $errors['scenario'] = implode('<br>', $check->errors);
        } else if (empty($data['acceptwarnings']) && $check->warnings) {
            $errors['acceptwarnings'] = get_string('erroracceptwarnings', 'qtype_scenario');
        }

        $sum = 0.0;
        foreach (array_keys(qtype_scenario::DEFAULT_WEIGHTS) as $name) {
            $sum += (float)$data['weight' . $name];
        }
        if (abs($sum - 1) > 0.001) {
            $errors['weightoutcome'] = get_string('errorweights', 'qtype_scenario');
        }
        foreach ([...self::grading_fields(), 'backtrackpenalty'] as $field) {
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
