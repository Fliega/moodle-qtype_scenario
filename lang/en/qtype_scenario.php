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

$string['acceptwarnings'] = 'Save although the check found problems';
$string['actionnotpossible'] = 'This action is not possible now. Reload the page to see the current state of the scenario.';
$string['announcestep'] = '{$a->action}: {$a->state}';
$string['announceundo'] = 'Went back to: {$a}';
$string['attemptclosed'] = 'This attempt is closed. You can no longer act in the scenario.';
$string['backtrack_free'] = 'Allowed without penalty (practice)';
$string['backtrack_penalized'] = 'Allowed with a penalty';
$string['backtrack_strict'] = 'Not allowed (exam)';
$string['backtrackmode'] = 'Going back';
$string['backtrackmode_help'] = 'Whether students can take back their last action. "Not allowed" makes every choice permanent. "Allowed with a penalty" deducts marks each time, until the simulation ends. "Allowed without penalty" is meant for practice and also works after an ending.';
$string['backtrackpenalty'] = 'Penalty for going back';
$string['backtrackpenalty_help'] = 'Deducted from the grade each time the student goes back, from 0 to 1. With 0.1, going back twice costs 20% of the mark. To charge time or budget instead, set this to 0 and give the resources a "backtrackcost" in the scenario definition.';
$string['busy'] = 'Your previous action is still being saved. Try again in a moment.';
$string['caselog'] = 'Case log';
$string['casemedia'] = 'Case media';
$string['casemedia_help'] = 'Images, audio, video and PDF files used in the scenario. Refer to a file in the content of a state or in the feedback of an action as @@PLUGINFILE@@/filename. Students can only open files of the states they have reached.';
$string['checkscenario'] = 'Check the scenario';
$string['chooseaction'] = 'What do you do next?';
$string['erroracceptwarnings'] = 'The check found problems in the scenario. Correct them, or confirm that you want to save it as it is.';
$string['errorbacktrackcost'] = 'Resource "{$a}": the cost of going back cannot be below 0.';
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
$string['eventsimulation_ended'] = 'Scenario ended';
$string['eventstep_taken'] = 'Scenario action taken';
$string['eventstep_undone'] = 'Scenario action taken back';
$string['fatalzero'] = 'Catastrophic action sets the grade to 0';
$string['fatalzero_help'] = 'A catastrophic action always ends the simulation. If enabled, the grade is also 0, whatever the student did before.';
$string['gradingheader'] = 'Grading';
$string['graphcheck'] = 'Check';
$string['graphcheckok'] = 'No problems found. Students can reach every state and earn full marks.';
$string['loadtemplate'] = 'Replace the scenario';
$string['meter_counter'] = '{$a->value} of {$a->limit} {$a->unit} used';
$string['meter_pool'] = '{$a->value} of {$a->limit} {$a->unit} left';
$string['meterlevel_danger'] = 'Almost used up';
$string['meterlevel_ok'] = 'Enough left';
$string['meterlevel_warning'] = 'Running low';
$string['meters'] = 'Resources';
$string['mode_diagnostic'] = 'Investigation (hub and spoke)';
$string['mode_dialogue'] = 'Dialogue or negotiation';
$string['mode_resource'] = 'Limited resources';
$string['mode_workflow'] = 'Sequential decision tree';
$string['noscript'] = 'JavaScript is needed to take actions in this scenario.';
$string['noticeunsure'] = 'The scenario is too large to check whether full marks are possible. Enter a reference solution to have it checked.';
$string['notyourattempt'] = 'This is not your attempt.';
$string['outofdate'] = 'The scenario changed in another window. Reload the page to continue.';
$string['pleasefinish'] = 'You have not finished the scenario yet.';
$string['pluginname'] = 'Scenario';
$string['pluginname_help'] = 'Students work through a case step by step. Each decision reveals new information, uses up time or money and leads to different consequences. The grade depends on the outcome, on the critical actions taken and on efficiency.';
$string['pluginname_link'] = 'question/type/scenario';
$string['pluginnameadding'] = 'Adding a scenario question';
$string['pluginnameediting'] = 'Editing a scenario question';
$string['pluginnamesummary'] = 'A branching simulation for diagnosis, troubleshooting and decision making. Each decision unlocks new evidence, uses up resources and leads to its own consequences.';
$string['privacy:preference:backtrackmode'] = 'Going back allowed in the last new scenario question.';
$string['privacy:preference:backtrackpenalty'] = 'Penalty for going back in the last new scenario question.';
$string['privacy:preference:defaultmark'] = 'Default mark of the last new scenario question.';
$string['privacy:preference:fatalzero'] = 'Whether a catastrophic action set the grade to 0 in the last new scenario question.';
$string['privacy:preference:penalty'] = 'Penalty for each incorrect try in the last new scenario question.';
$string['privacy:preference:repeatpenalty'] = 'Penalty for repeated actions in the last new scenario question.';
$string['privacy:preference:scenariomode'] = 'Simulation mode of the last new scenario question.';
$string['privacy:preference:weightefficiency'] = 'Weight of efficiency in the last new scenario question.';
$string['privacy:preference:weightmilestones'] = 'Weight of critical actions in the last new scenario question.';
$string['privacy:preference:weightoutcome'] = 'Weight of the outcome in the last new scenario question.';
$string['repeatpenalty'] = 'Penalty for repeated actions';
$string['repeatpenalty_help'] = 'Deducted from the grade each time a student takes an action again, from 0 to 1.';
$string['scenario'] = 'Scenario definition';
$string['scenario_help'] = 'The scenario as JSON: resources, case profiles, nodes (states), edges (actions) and the optimal path. New questions start with a small working example that you can change. "Check the scenario" shows what the checks find without saving.';
$string['scenarioheader'] = 'Scenario';
$string['scenariomode'] = 'Simulation mode';
$string['scenariomode_help'] = '* Investigation: students choose which tests or questions to run before they commit to a solution.
* Sequential decision tree: every choice moves forward and changes what comes next.
* Limited resources: the simulation ends when a resource such as time or budget runs out.
* Dialogue or negotiation: a conversation with chosen and typed answers.';
$string['send'] = 'Send';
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
$string['status_concluded'] = 'The scenario has ended.';
$string['status_exhausted'] = 'A resource has run out, so the scenario has ended.';
$string['status_fatal'] = 'This action ended the scenario.';
$string['status_stuck'] = 'No further actions are possible.';
$string['template'] = 'Template';
$string['template_complaint'] = 'Angry customer (dialogue)';
$string['template_complaint_angry'] = 'The customer gets louder';
$string['template_complaint_angry_content'] = '"So it is my fault now? I want to speak to your manager!"';
$string['template_complaint_apologise'] = 'Apologise in your own words';
$string['template_complaint_apologise_feedback'] = 'An honest apology lowers the tension.';
$string['template_complaint_apology_pattern'] = '*sorry*|*apologi*|*excuse*';
$string['template_complaint_ask'] = 'Ask for the order number and check the shipment';
$string['template_complaint_ask_feedback'] = 'Facts before promises.';
$string['template_complaint_blame'] = 'Explain that the courier is responsible';
$string['template_complaint_blame_feedback'] = 'True or not, it sounds like an excuse.';
$string['template_complaint_calm'] = 'The customer listens';
$string['template_complaint_calm_content'] = '"Fine. What are you going to do about it?"';
$string['template_complaint_facts'] = 'The parcel is stuck';
$string['template_complaint_facts_content'] = 'The tracking shows that the parcel has been in a depot for 18 days.';
$string['template_complaint_happy'] = 'Customer kept';
$string['template_complaint_happy_content'] = '"Thank you, that is all I wanted." The customer orders again the next month.';
$string['template_complaint_insist'] = 'Repeat that the courier is responsible';
$string['template_complaint_insist_feedback'] = 'Being right does not keep a customer.';
$string['template_complaint_lost'] = 'Customer lost';
$string['template_complaint_lost_content'] = 'The customer cancels the order and writes a bad review.';
$string['template_complaint_offer'] = 'Send a new parcel by express today';
$string['template_complaint_offer_feedback'] = 'Only a customer who trusts you accepts a second attempt.';
$string['template_complaint_recover'] = 'Apologise in your own words';
$string['template_complaint_recover_feedback'] = 'Better late than never.';
$string['template_complaint_refund'] = 'Refund the order straight away';
$string['template_complaint_refund_feedback'] = 'Fast, but you do not know yet what went wrong.';
$string['template_complaint_settled'] = 'Complaint settled';
$string['template_complaint_settled_content'] = 'The customer accepts, but will probably not order again.';
$string['template_complaint_start'] = 'A customer calls';
$string['template_complaint_start_content'] = '"My order is three weeks late and nobody answers my emails!" Type what you say or choose an action.';
$string['template_complaint_voucher'] = 'Offer a voucher for the next order';
$string['template_complaint_voucher_feedback'] = 'A voucher alone does not solve the problem.';
$string['template_help'] = 'Ready-made scenarios, one for each simulation mode. "Replace the scenario" overwrites the scenario definition and the simulation mode. Nothing is saved until you save the question.';
$string['template_patient'] = 'Confused patient (limited resources)';
$string['template_patient_delayed'] = 'Recovered after a delay';
$string['template_patient_delayed_content'] = 'The ward treats the low blood sugar an hour later. The patient recovers, but falls on the way.';
$string['template_patient_history'] = 'Ask the relatives about the history';
$string['template_patient_history_feedback'] = 'Useful, but it takes time while the patient gets worse.';
$string['template_patient_low'] = 'Blood sugar is low';
$string['template_patient_low_content'] = 'Blood glucose: {{glucose}} mmol/L.';
$string['template_patient_measure'] = 'Measure the blood glucose';
$string['template_patient_measure_feedback'] = 'Quick, cheap and decisive.';
$string['template_patient_minutes'] = 'min';
$string['template_patient_observe'] = 'Observe for ten minutes';
$string['template_patient_observe_feedback'] = 'Waiting lets the patient get worse.';
$string['template_patient_recovered'] = 'Patient recovered';
$string['template_patient_recovered_content'] = 'Ten minutes after the glucose, the patient is awake and talks normally.';
$string['template_patient_remeasure'] = 'Measure the blood glucose';
$string['template_patient_remeasure_feedback'] = 'The sedative made the check harder.';
$string['template_patient_scan'] = 'Order a CT scan of the head';
$string['template_patient_scan_feedback'] = 'Expensive and slow. Check the simple causes first.';
$string['template_patient_sedate'] = 'Give a sedative';
$string['template_patient_sedate_feedback'] = 'Sedating a confused patient hides the cause and can be dangerous.';
$string['template_patient_stability'] = 'Stability';
$string['template_patient_start'] = 'A confused patient';
$string['template_patient_start_content'] = 'A {{age}}-year-old is brought in confused and sweating. Pulse {{pulse}}. Each minute counts.';
$string['template_patient_time'] = 'Elapsed time';
$string['template_patient_transfer'] = 'Transfer the patient to the ward';
$string['template_patient_transfer_feedback'] = 'The ward has to start again from the beginning.';
$string['template_patient_treat'] = 'Give glucose';
$string['template_patient_treat_feedback'] = 'This treats the cause.';
$string['template_patient_worse'] = 'The patient is drowsy';
$string['template_patient_worse_content'] = 'The patient hardly reacts now.';
$string['template_server'] = 'Server down (investigation)';
$string['template_spill'] = 'Chemical spill (sequential decision tree)';
$string['template_spill_cleared'] = 'The area is clear';
$string['template_spill_cleared_content'] = 'Everyone has left the bench. The smell is strong.';
$string['template_spill_contained'] = 'The spill is contained';
$string['template_spill_contained_content'] = 'The spill kit has soaked up the acid. A bag of waste is left.';
$string['template_spill_injured'] = 'Someone is injured';
$string['template_spill_injured_content'] = 'The acid burns through the paper towel and your hands.';
$string['template_spill_late'] = 'Clean, but not safe';
$string['template_spill_late_content'] = 'The spill is gone, but the risk was handled poorly.';
$string['template_spill_protect'] = 'Put on gloves and goggles and use the spill kit';
$string['template_spill_protect_feedback'] = 'Protection first, then the kit made for this.';
$string['template_spill_report'] = 'Label the waste and report the incident';
$string['template_spill_report_feedback'] = 'A report helps prevent the next spill.';
$string['template_spill_safe'] = 'Handled safely';
$string['template_spill_safe_content'] = 'Nobody is hurt, the waste is labelled and the incident is reported.';
$string['template_spill_sink'] = 'Pour the waste down the sink';
$string['template_spill_sink_feedback'] = 'Chemical waste must never go down the drain.';
$string['template_spill_start'] = 'Acid on the floor';
$string['template_spill_start_content'] = 'A bottle of acid has fallen off a lab bench and broken. Students are standing close by.';
$string['template_spill_wait'] = 'Close the door and wait for the cleaning staff';
$string['template_spill_wait_feedback'] = 'Cleaning staff are not trained for chemical spills.';
$string['template_spill_warn'] = 'Warn everyone and clear the area';
$string['template_spill_warn_feedback'] = 'People first.';
$string['template_spill_wipe'] = 'Wipe it up with a paper towel';
$string['template_spill_wipe_feedback'] = 'Never touch an unknown chemical without protection.';
$string['typedanswer'] = 'Or type what you do or say';
$string['undo'] = 'Take back the last action';
$string['undopenalized'] = 'Take back the last action (with a penalty)';
$string['unsupportedusage'] = 'Scenario questions can only be played in quizzes and question previews.';
$string['warningcycle'] = 'Sequential decision trees move forward only, but these states are part of a loop: {$a}.';
$string['warningdeadend'] = 'These states have no actions and are not endings, so students get stuck: {$a}.';
$string['warningimpossible'] = 'The conditions of these actions can never hold, because no action changes the variables they check: {$a}.';
$string['warningnoexit'] = 'Students can go round in a loop without a way to an ending: {$a}.';
$string['warningorphan'] = 'No path leads to these states: {$a}.';
$string['warningreference'] = 'The reference solution does not reach an ending.';
$string['warningreferencegrade'] = 'The reference solution earns only {$a}%.';
$string['warningunwinnable'] = 'No path earns full marks with the current weights and penalties.';
$string['weightefficiency'] = 'Weight of efficiency';
$string['weightefficiency_help'] = 'Share of the grade for using few resources. Full marks up to the optimal amount of each resource, none at its limit. Only a case with an outcome above 0 scores. Without resources in the scenario, the other weights are scaled up.';
$string['weightmilestones'] = 'Weight of critical actions';
$string['weightmilestones_help'] = 'Share of the grade for taking the critical actions of the scenario. Without critical actions in the scenario, the other weights are scaled up.';
$string['weightoutcome'] = 'Weight of the outcome';
$string['weightoutcome_help'] = 'Share of the grade for the ending the student reaches.';
