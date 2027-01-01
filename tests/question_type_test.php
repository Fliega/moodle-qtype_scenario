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
use PHPUnit\Framework\Attributes\DataProvider;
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
 * @copyright  2026 Fliega {@link http://fliega.com}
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

    /**
     * Import a file with questions into a new category, as the import page does.
     *
     * @param string $xml Questions, without the element around them.
     * @return array Whether it worked, what was shown, and the id of the category.
     */
    private function import(string $xml): array {
        global $CFG;
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $context = \context_module::instance($generator->create_module('quiz', ['course' => $course->id])->cmid);
        $category = $generator->get_plugin_generator('core_question')->create_question_category(['contextid' => $context->id]);
        $file = make_request_directory() . '/questions.xml';
        file_put_contents($file, '<?xml version="1.0" encoding="UTF-8"?><quiz>' . $xml . '</quiz>');
        $format = new \qformat_xml();
        $format->setCategory($category);
        $format->setContexts([$context]);
        $format->setCourse($course);
        $format->setFilename($file);
        $format->setMatchgrades('error');
        $format->setCatfromfile(false);
        $format->setContextfromfile(false);
        $format->setStoponerror(true);
        ob_start();
        $done = $format->importpreprocess() && $format->importprocess();
        return [$done, ob_get_clean(), (int)$category->id];
    }

    /**
     * Signs, pictures and every setting arrive in another course, and a second export is the same file.
     */
    public function test_import_into_another_course(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance(get_admin()->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/', 'filename' => 'ecg & "p<0.05".png',
        ], 'picture');
        $scenario = json_decode(starter::graph()->to_json(), true);
        $scenario['nodes'][0]['title'] = 'p<0.05 & "sure" ]]> 李';
        $scenario['nodes'][0]['content'] = '<p>A &amp; B, n&lt;30</p><img src="@@PLUGINFILE@@/ecg.png" alt="">';
        $scenario['edges'][0]['label'] = '<b>Ask</b> A & B';
        $scenario['profiles'] = [['name' => 'One', 'values' => ['pulse' => '<60']]];
        $record = $this->create_question([
            'name' => 'Case A & B', 'casemedia' => $draftid, 'scenario' => json_encode($scenario),
            'scenariomode' => 'resource', 'backtrackmode' => 'penalized', 'backtrackpenalty' => 0.25, 'repeatpenalty' => 0.05,
            'fatalzero' => 1, 'weightoutcome' => 0.2, 'weightmilestones' => 0.3,
        ]);
        $xml = (new \qformat_xml())->writequestion(\question_bank::load_question_data($record->id));

        [$done, $output, $categoryid] = $this->import($xml);
        $this->assertTrue($done, $output);
        $newid = $DB->get_field_sql('SELECT MAX(id) FROM {question}');
        $data = \question_bank::load_question_data($newid);
        $this->assertEquals($categoryid, $data->category);
        $question = \question_bank::load_question($newid);
        $this->assertSame('p<0.05 & "sure" ]]> 李', $question->graph->start->title);
        $this->assertSame(['outcome' => 0.2, 'milestones' => 0.3, 'efficiency' => 0.2], $question->weights);
        $files = get_file_storage()->get_area_files($data->contextid, 'qtype_scenario', 'casemedia', $newid, 'id', false);
        $this->assertSame('picture', reset($files)->get_content());
        $strip = static fn(string $text): string => preg_replace('~<!-- question: \d+ +-->~', '', $text);
        $this->assertSame($strip($xml), $strip((new \qformat_xml())->writequestion($data)));
    }

    /**
     * A file with a setting that does not exist is refused with a reason, and leaves nothing behind.
     *
     * @dataProvider invalid_settings
     * @param string $field Setting.
     * @param string $value Value in the file.
     */
    #[DataProvider('invalid_settings')]
    public function test_import_of_invalid_settings(string $field, string $value): void {
        global $DB;
        $this->resetAfterTest();
        // The import rolls its own work back.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $record = $this->create_question(['name' => 'Case A']);
        $xml = (new \qformat_xml())->writequestion(\question_bank::load_question_data($record->id));
        $xml = preg_replace("~<{$field}>.*?</{$field}>~", "<{$field}>{$value}</{$field}>", $xml, 1, $count);
        $this->assertSame(1, $count);

        [$done, $output] = $this->import($xml);
        $this->assertFalse($done);
        $this->assertStringContainsString($field, $output);
        $this->assertStringContainsString('"Case A"', $output);
        $this->assertSame(1, $DB->count_records('question', ['qtype' => 'scenario']));
        $this->assertSame(1, $DB->count_records('qtype_scenario_options'));
    }

    /**
     * Settings that only an edited file can have.
     *
     * @return array[]
     */
    public static function invalid_settings(): array {
        return [
            'unknown mode' => ['scenariomode', 'adventure'],
            'name too long for the table' => ['backtrackmode', 'penalized_for_everybody'],
            'empty' => ['backtrackmode', ''],
            'no number' => ['backtrackpenalty', 'ten'],
            'reward for repeating' => ['repeatpenalty', '-0.5'],
            'weight above one' => ['weightoutcome', '5'],
        ];
    }
}
