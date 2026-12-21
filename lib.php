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
 * Serves the files of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Serve the media files of a scenario.
 *
 * The question engine decides about access and asks {@see qtype_scenario_question::check_file_access()}.
 *
 * @param stdClass $course Course record.
 * @param stdClass|null $cm Course module record.
 * @param context $context Context of the file.
 * @param string $filearea File area.
 * @param array $args Remaining path arguments.
 * @param bool $forcedownload Whether to force a download.
 * @param array $options Additional options affecting the file serving.
 * @return void The file is sent and the script ends, or a not found error is shown.
 */
function qtype_scenario_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []): void {
    global $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    question_pluginfile($course, $context, 'qtype_scenario', $filearea, $args, $forcedownload, $options);
}
