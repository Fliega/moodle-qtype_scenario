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

namespace qtype_scenario\backup;

use mod_quiz\quiz_attempt;
use mod_quiz\quiz_settings;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/type/scenario/backup/moodle2/backup_qtype_scenario_plugin.class.php');
require_once($CFG->dirroot . '/question/type/scenario/backup/moodle2/restore_qtype_scenario_plugin.class.php');

#[CoversClass(\backup_qtype_scenario_plugin::class)]
#[CoversClass(\restore_qtype_scenario_plugin::class)]
/**
 * Tests for backup and restore of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_qtype_scenario_plugin
 * @covers     \restore_qtype_scenario_plugin
 */
final class backup_test extends \advanced_testcase {
    public function test_course_copy_keeps_scenario_media_and_attempts(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $question, $attemptid] = $this->make_course();
        $original = \question_bank::load_question($question->id);

        $newcourseid = $this->backup_and_restore((int)$course->id);

        $newquiz = $DB->get_record('quiz', ['course' => $newcourseid], '*', MUST_EXIST);
        $newquestionid = (int)$DB->get_field_sql(
            "SELECT MAX(id) FROM {question} WHERE qtype = ?",
            ['scenario']
        );
        $this->assertNotEquals((int)$question->id, $newquestionid);
        $restored = \question_bank::load_question($newquestionid);
        $this->assertSame($original->graph->to_json(), $restored->graph->to_json());
        $this->assertSame($original->weights, $restored->weights);
        $options = $DB->get_record('qtype_scenario_options', ['questionid' => $newquestionid], '*', MUST_EXIST);
        $this->assertSame('start', $DB->get_field('qtype_scenario_nodes', 'nodekey', ['id' => $options->startnodeid]));
        $this->assertSame(0, $DB->count_records_select(
            'qtype_scenario_edges',
            'questionid = ? AND (fromnodeid NOT IN (SELECT id FROM {qtype_scenario_nodes} WHERE questionid = ?)
                OR tonodeid NOT IN (SELECT id FROM {qtype_scenario_nodes} WHERE questionid = ?))',
            [$newquestionid, $newquestionid, $newquestionid]
        ));

        $newcontext = \context::instance_by_id((int)$DB->get_field_sql(
            "SELECT qc.contextid
               FROM {question_versions} qv
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
              WHERE qv.questionid = ?",
            [$newquestionid]
        ));
        $files = get_file_storage()->get_area_files($newcontext->id, 'qtype_scenario', 'casemedia', $newquestionid, '', false);
        $this->assertSame(['ecg.png'], array_values(array_map(static fn($file): string => $file->get_filename(), $files)));

        $oldattempt = quiz_attempt::create($attemptid);
        $newattemptid = (int)$DB->get_field('quiz_attempts', 'id', ['quiz' => $newquiz->id], MUST_EXIST);
        $newattempt = quiz_attempt::create($newattemptid);
        $slot = $oldattempt->get_slots()[0];
        $this->assertSame(
            $oldattempt->get_question_attempt($slot)->get_last_qt_var('path'),
            $newattempt->get_question_attempt($slot)->get_last_qt_var('path')
        );
        $this->assertSame('[{"e":"readlogs"}]', $newattempt->get_question_attempt($slot)->get_last_qt_var('path'));

        // A regrade plays the restored path again and comes to the same mark.
        $quba = \question_engine::load_questions_usage_by_activity($newattempt->get_uniqueid());
        $quba->finish_all_questions();
        $mark = $quba->get_question_mark($slot);
        $this->assertGreaterThan(0, $mark);
        $quba->regrade_all_questions(true);
        $this->assertSame($mark, $quba->get_question_mark($slot));
    }

    /**
     * Somebody has edited the backup file by hand. The restore goes on with what can be used.
     */
    public function test_edited_backup(): void {
        global $CFG, $DB;
        $this->resetAfterTest();
        [$course] = $this->make_course();
        $folder = $this->backup((int)$course->id, true);
        $file = $CFG->tempdir . '/backup/' . $folder . '/questions.xml';
        $xml = file_get_contents($file);
        // The first state and the first action are there twice, and another action leads to a state that does not exist.
        $xml = preg_replace_callback('~<(scenarionode|scenarioedge) id="\d+">.*?</\1>~s', static function (array $match): string {
            static $seen = [];
            $number = $seen[$match[1]] = ($seen[$match[1]] ?? 0) + 1;
            if ($number === 1) {
                return $match[0] . str_replace(' id="', ' id="99', $match[0]);
            }
            return $number === 2 && $match[1] === 'scenarioedge'
                ? preg_replace('~<tonodeid>\d+<~', '<tonodeid>999999<', $match[0]) : $match[0];
        }, $xml);
        file_put_contents($file, $xml);

        $before = (int)$DB->get_field_sql('SELECT MAX(id) FROM {question}');
        $this->restore($folder, $course);
        $newid = (int)$DB->get_field_sql("SELECT MAX(id) FROM {question} WHERE qtype = 'scenario'");
        $this->assertGreaterThan($before, $newid);
        $question = \question_bank::load_question($newid);
        $starter = \qtype_scenario\graph\starter::graph();
        $this->assertSame(array_keys($starter->nodes), array_keys($question->graph->nodes));
        $this->assertCount(count($starter->edges) - 1, $question->graph->edges);
        $this->assertSame('start', $question->graph->start->key);
    }

    public function test_identity_hash_matches_the_database(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $question] = $this->make_course();

        $tags = $this->question_tags_from_backup((int)$course->id);
        $frombackup = \restore_questions_parser_processor::generate_question_identity_hash(
            \restore_qtype_scenario_plugin::convert_backup_to_questiondata($tags)
        );

        $record = $DB->get_record('question', ['id' => $question->id], '*', MUST_EXIST);
        $record->export_process = true;
        get_question_options($record);
        unset($record->export_process, $record->categoryobject, $record->questioncategoryid);
        $this->assertSame($frombackup, \restore_questions_parser_processor::generate_question_identity_hash($record));

        // A question whose actions lead elsewhere is a different question.
        $DB->set_field('qtype_scenario_edges', 'tonodeid', $DB->get_field(
            'qtype_scenario_nodes',
            'id',
            ['questionid' => $question->id, 'nodekey' => 'delayed']
        ), ['questionid' => $question->id, 'edgekey' => 'rotate']);
        $record = $DB->get_record('question', ['id' => $question->id], '*', MUST_EXIST);
        $record->export_process = true;
        get_question_options($record);
        unset($record->export_process, $record->categoryobject, $record->questioncategoryid);
        $this->assertNotSame($frombackup, \restore_questions_parser_processor::generate_question_identity_hash($record));
    }

    /**
     * A course with a quiz holding a scenario with media, and an attempt in which the student took one action.
     *
     * @return array Course, question record and attempt id.
     */
    private function make_course(): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $quiz = $generator->create_module('quiz', ['course' => $course->id, 'preferredbehaviour' => 'deferredfeedback']);
        $context = \context_module::instance($quiz->cmid);
        $questiongenerator = $generator->get_plugin_generator('core_question');
        $category = $questiongenerator->create_question_category(['contextid' => $context->id]);
        $question = $questiongenerator->create_question('scenario', 'server', ['category' => $category->id]);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'qtype_scenario',
            'filearea' => 'casemedia',
            'itemid' => $question->id,
            'filepath' => '/',
            'filename' => 'ecg.png',
        ], 'image');
        quiz_add_quiz_question($question->id, $quiz);

        $quizobj = quiz_settings::create((int)$quiz->id, (int)$student->id);
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour('deferredfeedback');
        $attempt = quiz_create_attempt($quizobj, 1, false, time(), false, $student->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, time());
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $slot = $quba->get_slots()[0];
        $quba->process_action($slot, ['path' => '[{"e":"readlogs"}]']);
        \question_engine::save_questions_usage_by_activity($quba);
        return [$course, $question, (int)$attempt->id];
    }

    /**
     * Back up a course with its users and restore it into a new course.
     *
     * @param int $courseid Course id.
     * @return int Id of the new course.
     */
    private function backup_and_restore(int $courseid): int {
        return $this->restore($this->backup($courseid, true), get_course($courseid));
    }

    /**
     * Restore an unpacked backup into a new course.
     *
     * @param string $folder Name of the folder in the backup temp folder.
     * @param \stdClass $course Course the backup was made of.
     * @return int Id of the new course.
     */
    private function restore(string $folder, \stdClass $course): int {
        global $USER;
        $newcourseid = \restore_dbops::create_new_course(
            $course->fullname . ' copy',
            $course->shortname . '_copy',
            (int)$course->category
        );
        $rc = new \restore_controller(
            $folder,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            (int)$USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return (int)$newcourseid;
    }

    /**
     * The tags of the scenario question in the questions file of a course backup, as restore reads them.
     *
     * @param int $courseid Course id.
     * @return array
     */
    private function question_tags_from_backup(int $courseid): array {
        global $CFG;
        $folder = $this->backup($courseid, false);
        $processor = new class ('none') extends \restore_questions_parser_processor {
            /** @var array Tags of the scenario questions found. */
            public array $found = [];

            #[\Override]
            protected function dispatch_chunk($data) {
                if (($data['tags']['qtype'] ?? '') === 'scenario') {
                    $this->found[] = $data['tags'];
                }
            }
        };
        $parser = new \progressive_parser();
        $parser->set_file($CFG->tempdir . '/backup/' . $folder . '/questions.xml');
        $parser->set_processor($processor);
        $parser->process();
        $this->assertCount(1, $processor->found);
        return $processor->found[0];
    }

    /**
     * Back up a course into an unpacked backup folder.
     *
     * @param int $courseid Course id.
     * @param bool $users Whether to include users and their attempts.
     * @return string Name of the folder in the backup temp folder.
     */
    private function backup(int $courseid, bool $users): string {
        global $CFG, $USER;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $courseid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            (int)$USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $folder = 'qtype_scenario_' . random_string(8);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $CFG->tempdir . '/backup/' . $folder);
        $bc->destroy();
        return $folder;
    }
}
