# Listing for the Moodle Marketplace

## Name

Scenario: branching simulation and case study question type

## Short summary

Branching scenario question type for the Moodle quiz: patient cases, troubleshooting, decision trees and dialogues in which every choice has consequences. The whole path is marked automatically. For Moodle 4.5 to 5.3.

## Description

"I have been dizzy since Monday, so I stopped taking the tablets."

What do you say now? A nursing student can explain why, tell the patient off, or ask what happened before Monday. Each reply takes time, and each leads to a different conversation. An ordinary multiple choice question stops after the first reply. A Scenario question goes on.

It is a question type for the Moodle quiz that holds a whole case: a situation, actions to choose from, and several endings. Besides health care, it suits technical support, customer service, management and every other job in which you have to decide before you know everything.

**A web shop is down**

Here is a case from beginning to end. The student may look at the log, restart the server, call a colleague and so on. Each action uses up minutes. They get the shop running, but only after 50 minutes. What is that worth?

The ending they reached is not the best one. You gave it 60 percent. There was one critical action, reading the log, and they did it: 100 percent. For the time you wanted 20 minutes at best and nothing from 60 on, so 50 minutes give 25 percent.

If the ending counts for half, the critical actions for 30 percent and the time for 20, the total is 65. You choose these weights. Harmful actions can cost extra, and a catastrophic one ends the case.

**Can they look ahead?**

No. The browser gets only what the student has reached. There are two leaks that you have to close yourself. Actions appear in the order you gave them, so do not always put the best one first. And their short internal names can be read in the page source, so do not name one "mistake".

**Drawing a case**

A new question opens with a small case that already works. There are templates for an investigation, a decision tree, a case with limited time or money, and a dialogue. You edit them on a map: boxes for the situations, arrows for the actions. Before saving, the plugin looks for dead ends, for places nobody can reach, and for cases in which full marks are impossible.

Start small. Six or seven situations are enough for a good discussion, and writing the texts takes longer than drawing the map. Finished cases can be saved as a file and given to a colleague.

**The conversation afterwards**

The review can show a verdict on every decision and put the student's path next to yours. When this appears depends on the review options of the quiz. If you use the case for teaching, show it straight away. In an exam, wait until everybody is finished.

**If you change a case that has been played**

Texts and weights can still be changed, and new situations added. If you redirect an arrow, old paths would no longer make sense, and Moodle refuses to regrade that question and gives the reason.

**What to expect, and what not**

- The marks come after submission, whatever behaviour the quiz has. Feedback on an action can appear during the case.
- Typed replies are compared with patterns you write. The plugin does not understand language.
- There is no report on the paths of a whole class.
- It needs JavaScript and does not run in the Moodle app.
- Firefox, Safari and screen readers have not been tested.

**Getting it onto your site**

One plugin, no dependencies, no new permissions. After the upgrade, Scenario is in the list when somebody adds a question. Two defaults, the kind of case and whether going back is allowed, are under Site administration > Plugins > Question types > Scenario.

**Records of an attempt**

Every action belongs to the quiz attempt and leaves an entry in the Moodle log. For export and deletion, Moodle treats the attempt like any other. Authors have their last settings remembered. The plugin has no connection to other servers.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Scenario, a Moodle question type. A patient says: I have been dizzy since Monday, so I stopped taking the tablets. Of three replies the student chooses the question what happened before, a critical action that takes 2 minutes, and the patient tells more.
2. A decision case in a quiz: the web shop is down, the log shows a full disk, and the learner chooses the next step. 10 of 60 minutes are used.
3. The debrief after the case: how the grade came about, and each decision with its consequence and the time it cost.
4. The own path beside the reference solution, with the steps that were taken and those that were not.
5. The editor for teachers: the case as a map of situations and actions, with a check that every situation can be reached.

## Tags

question type, branching scenario, simulation, decision tree, case study, clinical reasoning, troubleshooting, quiz

## Links

- Source code: https://github.com/Fliega/moodle-qtype_scenario
- Documentation: https://github.com/Fliega/moodle-qtype_scenario#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_scenario/issues
