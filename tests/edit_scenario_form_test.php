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
     * @return \qtype_scenario_edit_form
     */
    private function form(): \qtype_scenario_edit_form {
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
        $form = new \qtype_scenario_edit_form(new \moodle_url('/'), $question, $category, $contexts);
        $form->set_data($question);
        return $form;
    }

    public function test_shows_saved_values(): void {
        $html = $this->form()->render();
        $this->assertStringContainsString(s(starter::graph()->to_json()), $html);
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
        $fields = ['scenario', 'weightoutcome', 'weightmilestones', 'weightefficiency', 'repeatpenalty', 'backtrackpenalty'];
        $check = static fn(array $changes): array => array_values(
            array_intersect($fields, array_keys($form->validation($changes + $data, [])))
        );
        $this->assertSame([], $check([]));
        $this->assertSame(['scenario'], $check(['scenario' => '{}']));
        $this->assertSame(['weightoutcome'], $check(['weightoutcome' => 0.4]));
        $this->assertSame(['repeatpenalty'], $check(['repeatpenalty' => 2]));
        $this->assertSame(['backtrackpenalty'], $check(['backtrackpenalty' => false]));
    }
}
