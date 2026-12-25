# Listing for the Moodle plugins directory

## Name

Scenario: branching simulation and case study question type

## Short summary

Branching scenario question type for the Moodle quiz (4.5 to 5.3): decision trees, patient cases, troubleshooting and dialogues in which each choice has consequences. The path taken is marked automatically.

## Description

### A case is more than its last answer

A trainee nurse, a network technician and a customer adviser have something in common: they decide with incomplete information, and every decision changes what they see next. If a quiz asks only for the final diagnosis, a lucky guess and careful reasoning get the same mark.

Scenario puts the whole case into one quiz question. A student reads the situation, takes an action, sees what happens and goes on until the case ends. There can be several endings, good and bad ones.

### Four kinds of cases

- Investigation: collect evidence in any sensible order before deciding
- Sequential decision tree: one decision leads to the next
- Limited resources: time, money or another budget runs down with each action
- Dialogue: a conversation with replies to choose and replies to type

Each kind has a template. Case profiles can give every attempt its own values, for example different symptoms or error codes.

### During the attempt

Students see the current state, the feedback on their last action and a log of what they have found so far. Meters show time, money or whatever else you defined. You decide whether going back is forbidden, costs something or is free. Only the states a student has reached are sent to the browser, so the page source does not give away the rest of the case.

### What the mark is made of

Moodle calculates the mark from the path. You set the weights.

- Outcome: the value of the ending that was reached
- Critical actions: the share of necessary steps that were taken
- Efficiency: how sparingly the resources were used

Harmful actions, repeated actions and going back can cost marks. A catastrophic action ends the case and can set the mark to zero.

### Talking about it afterwards

The review can show a verdict on every decision, the parts of the mark, and the student's path next to your reference solution. Each of these follows the review options of the quiz, so you control when it appears. That makes the question type useful for debriefing as well as for exams.

### Building a case on a map

1. Install the plugin under Site administration > Plugins > Install plugins and complete the upgrade.
2. In a question bank, create a question of the type Scenario. It opens with a small working example.
3. Pick a template or edit the example. States and actions are drawn as a map; select one to edit its text, costs and consequences.
4. Choose Check the scenario. It reports states nobody can reach, dead ends, loops and cases in which full marks are impossible.
5. Preview the question and add it to a quiz.

Scenarios can be saved as JSON files and passed on to colleagues.

### Roles and personal data

The plugin adds no permissions of its own. People who may add or edit questions can write scenarios, and students need the right to attempt the quiz.

Attempts are kept by Moodle with the other quiz answers, and its privacy tools export and delete them there. Actions taken and simulations ended are also entries in the Moodle log. The plugin stores the last settings of a question author as preferences, which the Privacy API exports. It has no connection to other servers.

### Limits you should plan for

- The question always gives its results after the attempt is submitted, whatever question behaviour the quiz uses. The feedback on single actions appears during the case.
- Typed replies are compared with patterns that you define. There is no language analysis.
- Taking actions needs JavaScript.
- There is no class report of the paths yet.
- To uninstall the plugin, delete its questions first.

## Tags

question type, branching scenario, simulation, decision tree, case study, clinical reasoning, troubleshooting, quiz

## Links

- Source code: https://github.com/Fliega/moodle-qtype_scenario
- Documentation: https://github.com/Fliega/moodle-qtype_scenario#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_scenario/issues
