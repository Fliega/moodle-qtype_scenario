# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3 with PHP 8.1 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/scenario` (from Moodle 5.1 on `public/question/type/scenario`) and installed under *Site
  administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The script
  below needs both.
- Chrome or Firefox, and the phone view of the browser with 390 pixels width

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/scenario/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about two minutes. It prints how many marks differ from the expected ones, the address of the quiz and the
names of the people. Delete the course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Course | "Trial A & B (scenario)", six separate groups, among them `Lab "B" & <i>co</i>` |
| Students | 300, names such as `<b>Ann</b>`, D'Arcy, 李 and Мария; every fiftieth is in no group |
| `...teacher` | teacher, sees all groups |
| `...tutor` | non-editing teacher, only in `Lab "B" & <i>co</i>` |
| `...nogroup` | non-editing teacher without a group |
| Quiz "Scenario: all modes" | 9 questions on three pages, one finished attempt per student |
| Answers | right, partly right, wrong and not started for each question |

| Question | Setting | Partly right path | Mark |
|---|---|---|---|
| Case 1 | investigation, time is counted | read the log, reboot: 50 of 60 minutes | 0.65 |
| Case 2 | sequential decision tree, no resources | warn, protect, wash into the sink (penalty 0.2) | 0.425 |
| Case 3 | limited resources, three case profiles, going back costs 0.1 and 2 minutes, repeating 0.05 | scan, back, history twice, measure, treat | 0.8080 |
| Case 4 | dialogue with typed answers, going back is free | blame, "Please excuse me", refund | 0.275 |
| Case 5 | a loop, a door that needs a key, repeating costs 0.1 | go twice to the archive, leave without the file | 0.1125 |
| Case 6 | numbers as keys, a refund, names with `<` and `&` | pay, repeat the study, publish: 90 of 100 € | 0.9167 |
| Case 7 | catastrophe, partial marks stay | test the cable, then pick it up | 0.0875 |
| Case 8 | the same, a catastrophe sets the grade to 0 | test the cable, then pick it up | 0 |
| Case 9 | 200 states, 990 actions | ten rooms, then the emergency exit | 0.60 |

All paths are in `tests/real/sample_data.php`.

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_scenario_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_regrade_of_a_quiz` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_scenario` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the plugin, with Node 22.15 or newer | `fail 0` |
| One file of them | `node --test tests/js/playing.test.mjs` | `fail 0` |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/scenario` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by one of these tests. Try them by hand after changes to the page.

## Short round

- [ ] TP-01 Add a question of type *Scenario*. The form opens with a small working example and "No problems found".
- [ ] TP-02 Preview Case 1, press *Read the system log*. The new state, the feedback, "10 of 60 min used" and "Case log (1)"
  appear without loading the page. (automatic)
- [ ] TP-03 Press the key 1. The first action is taken and the scenario ends. (automatic)
- [ ] TP-04 Preview Case 3, take an action and take it back. The meters show the cost of going back.
- [ ] TP-05 Preview Case 4, type "I am sorry" and press Enter. The customer listens, the page is not submitted.
- [ ] TP-06 Submit a preview. The debrief shows the ending, the parts of the grade and a verdict on each action. (automatic)
- [ ] TP-07 Edit Case 1, add a state on the map. The check says that no path leads to it. (automatic)
- [ ] TP-08 Replace the scenario with each of the four templates and save. (automatic)
- [ ] TP-09 Export the category as Moodle XML and import it elsewhere. The preview works. (automatic)
- [ ] TP-10 Open an attempt, a review and the form with 390 pixels width. Nothing is cut off, the map scrolls.
- [ ] TP-11 The same pages in the dark theme, with a look at the browser console. No errors of the plugin.
- [ ] TP-73 On Moodle 4.5, switch JavaScript off and open the form. The scenario is shown as text in a fixed-width font.
  Switch it on again: the attempt, the review and the map look the same as on Moodle 5.3.

## Playing, as a student

- [ ] TP-20 Case 1: click an action three times quickly. It is taken once.
- [ ] TP-21 Case 4: type "What do you want?". A message says that this leads nowhere, and the text stays in the box.
- [ ] TP-22 Case 4: type `I am sorry & <b>ashamed</b>, n<3 "weeks"`. It appears exactly like this in the case log and in
  the review.
- [ ] TP-23 Case 5: the vault cannot be opened without the key. After *Take the key* and going back to the hall it can.
- [ ] TP-24 Case 3: order the scan three times. The time runs out and the scenario ends. (automatic)
- [ ] TP-25 Case 6: names show `<b>30</b>` and `p<0.05` as text. *Ask for money* at the start does not raise the budget
  above 100 €.
- [ ] TP-26 Case 7: pick up the cable. The scenario ends and cannot be continued. (automatic)
- [ ] TP-27 Case 9: walk through 30 rooms. Each step takes less than a second, and the case log grows.
- [ ] TP-28 Take two actions, press *Next page*, come back. The scenario continues where it was. (automatic)
- [ ] TP-29 Finish the quiz in the middle of a scenario. The ending counts 0, the critical actions taken still count.
  (automatic)

- [ ] TP-74 Case 5: press the key 1 and keep it down for three seconds. One action is taken, not one after the other.
  (automatic)
- [ ] TP-75 Put Case 1 and Case 4 on one page. Click into the first one and press 1: nothing happens in the second one.
  (automatic)
- [ ] TP-76 Set "Each attempt builds on the last" to *Yes*. Stop Case 3 after two actions and finish. The next attempt goes
  on there, with the same case profile and the same meters. Case 7 after the catastrophe stays ended. (automatic)

## Two windows, outages

- [ ] TP-30 Open the attempt in two tabs and finish Case 1 in the second. An action in the first tab is not taken; the page
  loads again and shows the end.
- [ ] TP-31 Switch off the network and take an action. A message appears, the buttons work again when the network is back.
- [ ] TP-32 Slow the network down to several seconds. The buttons are locked until the answer arrives, a second click does
  nothing.
- [ ] TP-33 End the session in another tab, then take an action. A message says that the session has ended, the page stays
  with its texts. After the login, the attempt has all actions taken before. (automatic)
- [ ] TP-34 Let the time limit of the quiz pass in the middle of a scenario. No further action is accepted.
- [ ] TP-35 Set the navigation of the quiz to sequential. Open the attempt in two tabs, go to the second page in one of
  them, then take an action in the other one. Refused, the current page opens. (automatic)

- [ ] TP-77 Put Case 1 and an essay on one page and write a few lines. Slow the network down, press *Read the system log*
  and cut the network before the answer arrives. The message says that the server did not answer, and the focus is on the
  button again. Connect and press the button once more: the action is in the case log once, the clock shows 10 minutes, and
  the page with the essay can be submitted. (automatic)
- [ ] TP-78 Take an action while the site is in maintenance mode, and in a network that answers every request with a login
  page. The message is the same as without a network and names no technical details. (automatic)
- [ ] TP-79 Hide the quiz, or suspend the enrolment, while a student is in the middle of Case 3. The next action is refused
  and not stored. (automatic)

## What students may see

- [ ] TP-40 Look into the page source at the start of Case 1. There is no text of another state, no type of an action and no
  reference solution. (automatic)
- [ ] TP-41 Add an image to the text of a later state. Its address is refused until the state is reached. (automatic)
- [ ] TP-42 Hide the marks in the review options. The debrief shows the verdicts without scores and weights. (automatic)
- [ ] TP-43 Hide "Right answer". The comparison with the reference is gone.
- [ ] TP-44 Hide "Specific feedback". The debrief is gone.
- [ ] TP-45 Call `qtype_scenario_submit_step` for the attempt of somebody else, as student, tutor and teacher. Refused.
  (automatic)
- [ ] TP-46 Call it for an action of another state, for an action whose condition is not met, and after the end of the
  attempt. Refused. (automatic)

## Authoring, as a teacher

- [ ] TP-50 On the map: add a state, connect it, drag it, move it with the arrow keys, rename its key, delete it. The
  references follow. (automatic)
- [ ] TP-51 Make a loop without a way out, a dead end and a condition that is never met. The checks name each of them.
  (automatic)
- [ ] TP-52 Set an optimal path that does not earn full marks. The check says how much it earns. (automatic)
- [ ] TP-53 Save with an open problem. The form asks for a confirmation. (automatic)
- [ ] TP-54 Export the scenario as a JSON file and import it into a new question. Import a file that is not JSON: a message
  appears and the scenario stays.
- [ ] TP-55 Log out in a second tab, then change the scenario. The form stays with all texts, and a message next to the map
  says why it could not be checked. (automatic)
- [ ] TP-56 Give a profile a value and use it as `{{name}}` in a title, an action and a feedback. Two attempts show the
  values of two profiles. (automatic)
- [ ] TP-59 Preview Cases 1 to 4 and always take the first action offered, then always the last one. Neither earns full marks.
  In Case 4, type "I am sorry" first. (automatic)
- [ ] TP-72 Start Case 1 and look for `data-qscn-edge` in the page source. The keys say no more than the actions. In the
  editor, select an action: the text below the key says that students can see it. (automatic for the keys)
- [ ] TP-57 Save every question without a change and compare the XML export before and after. No difference.
- [ ] TP-58 Open the form as `...tutor` and as a student. Both are refused.

- [ ] TP-80 Select a state and change its key. Without leaving the field, press another state on the map: the new key is
  used, and the fields of the other state appear. (automatic)
- [ ] TP-81 Select a state, press the Delete key for two seconds. One question appears. Close it with Escape and delete the
  state again: the question comes back. (automatic)
- [ ] TP-82 Slow the network down, click an action and at once a state. In the end the fields belong to the state.
  (automatic)
- [ ] TP-83 In an XML export, change `<scenariomode>` to `adventure`, `<repeatpenalty>` to `-0.5` and `<weightoutcome>` to
  `5`, one after the other. Each import is refused and names the setting, and no question is left behind. (automatic)
- [ ] TP-84 Export a question with the title `p<0.05 & "sure" ]]>`, a profile and a picture, import it into another course
  and export it again. Both files are the same, apart from the number of the question. (automatic)

## Reports, regrading and copies, as a teacher

- [ ] TP-60 Open Grades, Responses and Statistics. 300 attempts; the statistics count the endings.
- [ ] TP-61 As `...tutor`, the reports list only the own group. As `...nogroup`, they show no students.
- [ ] TP-62 Rename an action, change an outcome, add an action, then regrade. Only the marks for this outcome change.
  (automatic)
- [ ] TP-63 Remove an action, let it lead elsewhere or make it catastrophic, then regrade. The regrade is refused and names
  the action, also when nobody took it. (automatic)
- [ ] TP-64 Change "Going back" from allowed to not allowed and regrade. Refused. (automatic)
- [ ] TP-69 Lower the limit of a resource in Case 3 and regrade. Refused. Raise it and regrade. The marks for efficiency
  follow the new limit. (automatic)
- [ ] TP-70 Make one attempt, then remove an action, make a second attempt, change an outcome and regrade all. The first
  attempt keeps its mark and is listed with the reason, the second one follows the new outcome. (automatic)
- [ ] TP-71 Give an action the text `Restart <b>now`, make an attempt, remove the action and regrade. The message shows the
  text with its signs. (automatic)
- [ ] TP-65 Duplicate the quiz. The copy has 9 questions and no attempts.
- [ ] TP-66 Back up the course with users and restore it twice. Attempts, marks and paths are the same. (automatic)
- [ ] TP-85 Unpack a course backup, write a state and an action twice into `questions.xml` and let an action lead to a state
  that does not exist. The restore finishes, and the question works without that action. (automatic)
- [ ] TP-86 Edit a scenario, log out in a second tab and move a state, so that the note about the session appears. Move it
  again and change to the second tab within half a second. Log in there: the login holds. Back on the form, the check
  works again. (automatic)
- [ ] TP-67 Reset the course with "Remove all quiz attempts". The questions still work.
- [ ] TP-68 Export and delete the data of one student under *Data requests*. The paths are in the export, afterwards the
  attempts of this student are gone.

## Real test

300 students, 9 scenarios, one finished attempt each.

1. Run the script. It reports "0 marks not as expected".
2. Play all scenarios yourself, once with the mouse, once with the keyboard only, once on a phone.
3. Open every report as teacher, tutor and the teacher without a group.
4. Regrade everything without a change. No mark may differ.
5. Let 60 students take their first action at the same moment, then the next ones. Every action counts once.
6. Send each action twice at the same moment. It is stored once, and both answers show the same state.
7. Install the previous release, make attempts, then update. Marks and texts are the same as before.

| Measured with version 1.0.3 | Result | Limit |
|---|---|---|
| Review of 9 questions | 0.2 s, 76 database reads | 1.5 s |
| Editing form | 0.2 s, 149 database reads | 2 s |
| Responses report with 300 rows | 0.4 s | 3 s |
| Check of a scenario with 200 states and 1,000 actions | 1.0 s | 5 s |
| Playing back a path of 500 actions in the largest scenario | 0.02 s | 0.5 s |
| 60 students act at the same moment | median 0.7 to 0.8 s; the first time after an update 2.5 s | 3 s |
| Regrading of 2,700 answers | 53 s | 3 minutes |
| Backup, and each restore, with 373 attempts | 21 s, 48 s | 3 minutes |

Moodle 5.3, PHP 8.3, PostgreSQL, December 2026, one computer for server, database and browser.

## Tracing a problem

- The path of a student is in the table `question_attempt_step_data`, name `path`: a list of `{"e": key}` for an action, with
  `t` for a typed text, and `{"u": 1}` for going back. The values of the case profile are in the first step, name
  `_profile`.
- States and actions are in `qtype_scenario_nodes` and `qtype_scenario_edges`, everything else in `qtype_scenario_options`.
- A mark looks wrong: open the review as a teacher. The debrief shows each part of the grade with its weight. A part without
  critical actions or resources gives its weight to the others.
- The page loads again by itself: the attempt was changed in another window, or its time is over.
- The logs of the course contain an event for every action, for going back and for the end of a scenario.
- An action does not appear: look at its conditions. A value that was never set counts as 0.
- A report needs the version of the plugin, Moodle, PHP and the browser, the scenario as a JSON file, the path of the attempt,
  and the messages of the browser console.
