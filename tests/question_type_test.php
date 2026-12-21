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
use qtype_scenario\graph\storage;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/scenario/questiontype.php');
require_once($CFG->dirroot . '/question/type/scenario/question.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');

#[CoversClass(\qtype_scenario::class)]
#[CoversClass(storage::class)]
/**
 * Tests for saving, loading, export and import.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \qtype_scenario
 * @covers     \qtype_scenario\graph\storage
 */
final class question_type_test extends \advanced_testcase {
    /**
     * Create a question in a new category.
     *
     * @param array $overrides Form data to change.
     * @return \stdClass Question record.
     */
    private function create_question(array $overrides = []): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        return $generator->create_question('scenario', 'server', ['category' => $category->id] + $overrides);
    }

    public function test_save_and_load(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $record = $this->create_question();
        $question = \question_bank::load_question($record->id);

        $this->assertInstanceOf(\qtype_scenario_question::class, $question);
        $this->assertSame(starter::graph()->to_json(), $question->graph->to_json());
        $this->assertSame(0.5, $question->weights['outcome']);
        $this->assertSame(0.1, $question->backtrackpenalty);
        $start = $DB->get_field('qtype_scenario_options', 'startnodeid', ['questionid' => $record->id]);
        $this->assertEquals('start', $DB->get_field('qtype_scenario_nodes', 'nodekey', ['id' => $start]));

        $data = \question_bank::load_question_data($record->id);
        $responses = (new \qtype_scenario())->get_possible_responses($data);
        $this->assertSame(['fixed', 'delayed', 'lost', ''], array_keys($responses[$record->id]));
    }

    public function test_editing_makes_a_separate_version(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $record = $this->create_question();
        $data = json_decode(starter::graph()->to_json(), true);
        $data['nodes'][0]['title'] = 'Changed';
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $new = $generator->update_question($record, 'server', ['scenario' => json_encode($data)]);

        $this->assertNotEquals($record->id, $new->id);
        $this->assertSame('Changed', \question_bank::load_question($new->id)->graph->start->title);
        $this->assertNotSame('Changed', \question_bank::load_question($record->id)->graph->start->title);
        $this->assertEquals(2, $DB->count_records('qtype_scenario_options'));
    }

    public function test_invalid_scenario_is_not_saved(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectException(\moodle_exception::class);
        $this->create_question(['scenario' => '{}']);
    }

    public function test_delete(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $record = $this->create_question();
        question_delete_question($record->id);
        foreach (['options', 'nodes', 'edges'] as $table) {
            $this->assertSame(0, $DB->count_records('qtype_scenario_' . $table));
        }
    }

    public function test_xml_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance(get_admin()->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftid,
            'filepath' => '/',
            'filename' => 'protocol.pdf',
        ], 'content');
        $record = $this->create_question(['casemedia' => $draftid, 'backtrackmode' => 'free', 'weightoutcome' => 0.5]);
        $data = \question_bank::load_question_data($record->id);
        $format = new \qformat_xml();
        $xml = $format->writequestion($data);

        $imported = $format->readquestions(['<?xml version="1.0" encoding="UTF-8"?><quiz>' . $xml . '</quiz>'])[0];
        $this->assertSame('free', $imported->backtrackmode);
        $this->assertEquals(0.5, $imported->weightoutcome);
        $this->assertSame(starter::graph()->to_json(), $imported->scenario);
        $files = file_get_drafarea_files($imported->casemedia)->list;
        $this->assertSame('protocol.pdf', $files[0]->filename);
    }
}
