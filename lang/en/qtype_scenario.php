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
 * English language strings of the scenario question type.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['backtrack_free'] = 'Allowed without penalty (practice)';
$string['backtrack_penalized'] = 'Allowed with a penalty';
$string['backtrack_strict'] = 'Not allowed (exam)';
$string['backtrackmode'] = 'Going back';
$string['backtrackmode_help'] = 'Whether students can take back their last action. "Not allowed" makes every choice permanent. "Allowed with a penalty" deducts marks each time, until the simulation ends. "Allowed without penalty" is meant for practice and also works after an ending.';
$string['backtrackpenalty'] = 'Penalty for going back';
$string['backtrackpenalty_help'] = 'Deducted from the grade each time the student goes back, from 0 to 1. With 0.1, going back twice costs 20% of the mark.';
$string['casemedia'] = 'Case media';
$string['casemedia_help'] = 'Images, audio, video and PDF files used in the scenario. Refer to a file in the content of a state or in the feedback of an action as @@PLUGINFILE@@/filename. Students can only open files of the states they have reached.';
$string['errorchoice'] = '"{$a->key}": the value of "{$a->field}" is not one of the allowed values.';
$string['errorcondition'] = 'Action "{$a}": each condition needs a variable name, an operator (eq, neq, gt, gte, lt, lte) and a value.';
$string['errorduplicatekey'] = 'The key "{$a->key}" is used more than once in "{$a->list}".';
$string['erroredgefromending'] = 'Action "{$a}" starts from an ending. Endings cannot have actions.';
$string['erroredgenode'] = 'Action "{$a}" starts from or leads to a state that does not exist.';
$string['erroredgeresource'] = 'Action "{$a}" has a cost for a resource that does not exist.';
$string['erroreffect'] = 'Action "{$a}": effects need variable names made of letters, digits and underscores, and "add" needs numbers.';
$string['errorfraction'] = '"{$a->key}": "{$a->field}" must be from 0 to 1.';
$string['errorjson'] = 'The scenario is not valid JSON or is too large.';
$string['errorkey'] = 'Item {$a->number} in "{$a->list}" needs a key of up to 50 letters, digits, hyphens or underscores.';
$string['errorlabel'] = '"{$a->key}": "{$a->field}" must have 1 to 255 characters.';
$string['errorlist'] = '"{$a}" must be a list.';
$string['errornoending'] = 'The scenario needs at least one ending.';
$string['errornumber'] = '"{$a->key}": "{$a->field}" must be a number.';
$string['erroroptimalpath'] = 'The reference solution is not a connected path from the start. Check action "{$a}".';
$string['errorpattern'] = 'Action "{$a}": the typed answers can have up to 255 characters.';
$string['errorprofile'] = 'Case profile {$a} must fill in the same placeholders as the first profile, with names made of letters, digits and underscores.';
$string['errorrange'] = 'Enter a number from 0 to 1.';
$string['errorresourcelimit'] = 'Resource "{$a}" needs a limit above 0 and an optimal amount from 0 to the limit.';
$string['errorstartnode'] = 'The scenario needs exactly one start state.';
$string['errortoolarge'] = 'A scenario can have up to {$a->nodes} states and {$a->edges} actions.';
$string['errorweights'] = 'The three weights must add up to 1.';
$string['fatalzero'] = 'Catastrophic action sets the grade to 0';
$string['fatalzero_help'] = 'A catastrophic action always ends the simulation. If enabled, the grade is also 0, whatever the student did before.';
$string['gradingheader'] = 'Grading';
$string['mode_diagnostic'] = 'Investigation (hub and spoke)';
$string['mode_dialogue'] = 'Dialogue or negotiation';
$string['mode_resource'] = 'Limited resources';
$string['mode_workflow'] = 'Sequential decision tree';
$string['pleasefinish'] = 'You have not finished the scenario yet.';
$string['pluginname'] = 'Scenario';
$string['pluginname_help'] = 'Students work through a case step by step. Each decision reveals new information, uses up time or money and leads to different consequences. The grade depends on the outcome, on the critical actions taken and on efficiency.';
$string['pluginname_link'] = 'question/type/scenario';
$string['pluginnameadding'] = 'Adding a scenario question';
$string['pluginnameediting'] = 'Editing a scenario question';
$string['pluginnamesummary'] = 'A branching simulation for diagnosis, troubleshooting and decision making. Each decision unlocks new evidence, uses up resources and leads to its own consequences.';
$string['privacy:metadata'] = 'The scenario question type does not store any personal data itself. Answers are stored by the question engine.';
$string['repeatpenalty'] = 'Penalty for repeated actions';
$string['repeatpenalty_help'] = 'Deducted from the grade each time a student takes an action again, from 0 to 1.';
$string['scenario'] = 'Scenario definition';
$string['scenario_help'] = 'The scenario as JSON: resources, case profiles, nodes (states), edges (actions) and the optimal path. New questions start with a small working example that you can change.';
$string['scenarioheader'] = 'Scenario';
$string['scenariomode'] = 'Simulation mode';
$string['scenariomode_help'] = '* Investigation: students choose which tests or questions to run before they commit to a solution.
* Sequential decision tree: every choice moves forward and changes what comes next.
* Limited resources: the simulation ends when a resource such as time or budget runs out.
* Dialogue or negotiation: a conversation with chosen and typed answers.';
$string['settingbacktrackmode_desc'] = 'Default for new scenario questions.';
$string['settingscenariomode_desc'] = 'Default for new scenario questions.';
$string['starter_delayed'] = 'Service restored late';
$string['starter_delayed_content'] = 'The server is back, but the disk will fill up again and customers waited for 50 minutes.';
$string['starter_fixed'] = 'Service restored';
$string['starter_fixed_content'] = 'Old logs are archived, the disk has free space and the shop is online again.';
$string['starter_logs'] = 'Disk is full';
$string['starter_logs_content'] = 'The log shows "No space left on device". One log file has grown to 200 GB.';
$string['starter_lost'] = 'Data lost';
$string['starter_lost_content'] = 'The orders of the last week are gone.';
$string['starter_minutes'] = 'min';
$string['starter_readlogs'] = 'Read the system log';
$string['starter_readlogs_feedback'] = 'Good start: evidence first.';
$string['starter_reboot'] = 'Reboot the server';
$string['starter_reboot_feedback'] = 'A reboot hides the cause and takes time.';
$string['starter_rotate'] = 'Archive and rotate the log file';
$string['starter_rotate_feedback'] = 'This removes the cause.';
$string['starter_start'] = 'The web shop is down';
$string['starter_start_content'] = 'Customers report that the web shop shows an error page. You are on call. What do you do?';
$string['starter_time'] = 'Elapsed time';
$string['starter_wipe'] = 'Reinstall the server';
$string['starter_wipe_feedback'] = 'There was no recent backup.';
$string['weightefficiency'] = 'Weight of efficiency';
$string['weightefficiency_help'] = 'Share of the grade for using few resources. Full marks up to the optimal amount of each resource, none at its limit. Only a case with an outcome above 0 scores. Without resources in the scenario, the other weights are scaled up.';
$string['weightmilestones'] = 'Weight of critical actions';
$string['weightmilestones_help'] = 'Share of the grade for taking the critical actions of the scenario. Without critical actions in the scenario, the other weights are scaled up.';
$string['weightoutcome'] = 'Weight of the outcome';
$string['weightoutcome_help'] = 'Share of the grade for the ending the student reaches.';
