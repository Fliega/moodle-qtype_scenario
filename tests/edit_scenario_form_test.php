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
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/scenario/edit_scenario_form.php');

#[CoversClass(\qtype_scenario_edit_form::class)]
/**
 * Tests for the editing form.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario_edit_form
 */
final class edit_scenario_form_test extends \advanced_testcase {
    /**
     * The form filled with a saved question.
     *
     * @param array $submitted Values posted to the form, if any.
     * @return \qtype_scenario_edit_form
     */
    private function form(array $submitted = []): \qtype_scenario_edit_form {
        global $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_url('/');
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $record = $generator->create_question('scenario', 'server', [
            'category' => $category->id,
            'backtrackmode' => 'penalized',
            'weightoutcome' => 0.6,
            'weightmilestones' => 0.2,
        ]);
        $question = \question_bank::load_question_data($record->id);
        $question->beingcopied = false;
        $question->formoptions = (object)['canedit' => true, 'canmove' => true, 'cansaveasnew' => true, 'repeatelements' => true];
        $contexts = new \core_question\local\bank\question_edit_contexts(\context::instance_by_id((int)$category->contextid));
        if ($submitted) {
            \qtype_scenario_edit_form::mock_submit($submitted);
        }
        $form = new \qtype_scenario_edit_form(new \moodle_url('/'), $question, $category, $contexts);
        $form->set_data($question);
        return $form;
    }

    public function test_template_replaces_the_scenario(): void {
        $html = $this->form([
            'template' => 'complaint',
            'loadtemplate' => 'x',
            'scenario' => '{}',
            'scenariomode' => 'diagnostic',
        ])->render();
        $this->assertStringContainsString(get_string('template_complaint_start', 'qtype_scenario'), $html);
        $this->assertMatchesRegularExpression('/<option value="dialogue"\s+selected/', $html);
        $this->assertStringContainsString(get_string('graphcheckok', 'qtype_scenario'), $html);
    }

    public function test_check_result_is_shown(): void {
        $data = json_decode(starter::graph()->to_json(), true);
        $data['nodes'][] = ['key' => 'island', 'type' => 'decision', 'title' => 'Island'];
        $html = $this->form(['checkscenario' => 'x', 'scenario' => json_encode($data)])->render();
        $this->assertStringContainsString(get_string('warningorphan', 'qtype_scenario', '"island"'), $html);
        $this->assertStringContainsString('name="acceptwarnings"', $html);

        $html = $this->form(['checkscenario' => 'x', 'scenario' => '[]'])->render();
        $this->assertStringContainsString(get_string('errorstartnode', 'qtype_scenario'), $html);
        $this->assertStringNotContainsString('name="acceptwarnings"', $html);
    }

    public function test_remembered_defaults(): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->questiondefaultssave = 1;
        $qtype = new \qtype_scenario();
        $qtype->save_defaults_for_new_questions((object)[
            'defaultmark' => 2,
            'scenariomode' => 'workflow',
            'weightoutcome' => 0.7,
            'fatalzero' => 1,
        ]);
        $this->assertSame('workflow', get_user_preferences('qtype_scenario_scenariomode'));

        $PAGE->set_url('/');
        $category = $this->getDataGenerator()->get_plugin_generator('core_question')->create_question_category();
        $question = (object)[
            'qtype' => 'scenario',
            'createdby' => get_admin()->id,
            'category' => $category->id,
            'contextid' => $category->contextid,
            'formoptions' => (object)[
                'canedit' => true,
                'canmove' => true,
                'cansaveasnew' => false,
                'repeatelements' => true,
            ],
        ];
        $contexts = new \core_question\local\bank\question_edit_contexts(\context::instance_by_id((int)$category->contextid));
        $html = (new \qtype_scenario_edit_form(new \moodle_url('/'), $question, $category, $contexts))->render();
        $this->assertMatchesRegularExpression('/<option value="workflow"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/name="weightoutcome"[^>]*value="0\.7"/s', $html);
    }

    public function test_shows_saved_values(): void {
        $html = $this->form()->render();
        $this->assertStringContainsString(s(starter::graph()->to_json()), $html);
        $this->assertStringContainsString('data-qscn-author', $html);
        $this->assertMatchesRegularExpression('/<option value="penalized"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/name="weightoutcome"[^>]*value="0\.6"/s', $html);
    }

    public function test_validation(): void {
        $form = $this->form();
        $data = [
            'name' => 'Server down',
            'category' => '1,1',
            'questiontext' => ['text' => 'Text', 'format' => FORMAT_HTML],
            'defaultmark' => 1,
            'penalty' => 0,
            'scenario' => starter::graph()->to_json(),
            'weightoutcome' => 0.5,
            'weightmilestones' => 0.3,
            'weightefficiency' => 0.2,
            'repeatpenalty' => 0,
            'backtrackpenalty' => 0.1,
        ];
        $fields = [
            'scenario',
            'acceptwarnings',
            'weightoutcome',
            'weightmilestones',
            'weightefficiency',
            'repeatpenalty',
            'backtrackpenalty',
        ];
        $check = static fn(array $changes): array => array_values(
            array_intersect($fields, array_keys($form->validation($changes + $data, [])))
        );
        $this->assertSame([], $check([]));
        $this->assertSame(['scenario'], $check(['scenario' => '{}']));
        $this->assertSame(['weightoutcome'], $check(['weightoutcome' => 0.4]));
        $this->assertSame(['repeatpenalty'], $check(['repeatpenalty' => 2]));
        $this->assertSame(['backtrackpenalty'], $check(['backtrackpenalty' => false]));

        // Problems in the design must be confirmed.
        $definition = json_decode(starter::graph()->to_json(), true);
        $definition['optimalpath'] = ['readlogs'];
        $this->assertSame(['acceptwarnings'], $check(['scenario' => json_encode($definition)]));
        $this->assertSame([], $check(['scenario' => json_encode($definition), 'acceptwarnings' => 1]));
    }
}
