# Changelog

All notable changes to this plugin are documented here.

## 1.0.5

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.4

- When the connection was lost, students read "TypeError: Failed to fetch" with a list of program lines. They now read that
  the server did not answer and that the page keeps what they entered. The editor of the teacher says the same next to the
  map.
- An action whose answer was lost on the way can be pressed again. It is stored once. Before, the page loaded again and
  other answers on it that were not saved yet could be lost.
- A number key that was held down for too long took one action after the other, which cannot be undone in an exam.
- If the new state could not be drawn, the quiz refused the whole page as "out of sequence". It is accepted now.
- After a failed action, people who use the keyboard are back on the button they pressed, not at the top of the page.
- Editor: pressing a state while the key of another one was being changed did not select it.
- Editor: on a slow connection, the fields of an action could appear after another item had been selected, and changes went
  to the wrong one.
- Editor: holding the Delete key opened several questions, one above the other.
- Editor: after the session has ended, a tab in the background asks nothing any more. Such a request could end the new login
  in another tab.
- Import: a file with an unknown mode, or with a weight or penalty that is not between 0 and 1, is refused with the name of
  the setting. Before, the import stopped with a database error or stored the value.
- Restore: a backup edited by hand, with a state or an action that is there twice, no longer stops with a database error.

## 1.0.3

- The editing form was replaced by the login page, and everything typed into it was lost, as soon as the scenario was
  changed after the session had ended. The form now stays and shows a message next to the map. The same applies to a
  quiz page on which a student takes an action.
- A server that does not answer no longer blocks the actions of a scenario for ever. After a minute a message appears, and
  the action can be taken again.
- In a quiz with sequential navigation, a student could continue a scenario on an earlier page in a second window. This is
  refused now, as the quiz does for all other answers.
- When the check of a scenario fails, the reason appears next to the map. Before, a dialogue opened after every change.
- Regrading is refused, with an explanation, when the paths of the students could stop or end at another place in the new
  version: an action was removed or works differently, the scenario starts elsewhere, going back is more restricted, or
  resources can run out earlier. Before, the paths were cut and the students lost marks. The rules are listed in
  `docs/scenario-definition.md`. The other questions and attempts of the quiz are still regraded.
- In the starter scenario and in the templates, the best action was always the first one in the list. Its place is mixed
  now, and the help of the editor says that students see the actions in the order of the author.
- Students can see the keys of the actions in the page source. Some keys of the starter scenario and the templates said
  more than the action itself, such as `wipe` for "Reinstall the server". They are neutral now, and the editor says next
  to the field that keys are visible.
- Existing questions are not changed. If one was made from a template, or has keys such as `right`, please check the order
  and the keys of its actions. Once students have answered it, change only the order: a regrade is refused after a key has
  changed.
- On Moodle 4.5, the field with the scenario as text, which is shown when JavaScript is off, had no fixed-width font.

## 1.0.2

- Typed answers and labels may contain text such as "SpO2 <92 %". The step was refused before.
- A typed answer that fits no action shows a message and stays on the page. The page was reloaded before, and the text was lost.
- Layout: names of actions on the map of the author no longer disappear behind the boxes.

## 1.0.1

### Security

- The web service for steps no longer returns the type of the last action. It told students during the attempt whether an
  action was critical, harmful or fatal, although the page never showed it.
- The dialogue for deleting a state or an action shows its name as plain text.

## 1.0.0

First stable release.

- Review with a debrief: how the scenario ended, the grade by component with weights and penalties, and every action
  with a verdict (green for critical and optimal actions, amber for costly, unneeded and repeated ones, red for harmful
  and catastrophic ones), the resources it used and its feedback. Actions taken back are listed separately.
- Comparison with the reference solution: endings and resources side by side, the reference solution step by step with
  the actions the student did not take, and the critical actions missed.
- The debrief follows the review options of the quiz: it appears with "Specific feedback", its grades and scores only
  with "Marks", and the comparison only with "Right answer".
- Arrowheads on the scenario map keep the same size on thick lines.

## 0.5.0

- Visual scenario editor on the editing form: a map of the states and actions, with colours for the start, the endings
  and critical, harmful and fatal actions, and a thicker line for the optimal path. States can be added, dragged into
  place or moved with the arrow keys, and arranged automatically by their distance from the start.
- An inspector edits the selected state or action, including costs, typed answers, state changes and conditions, and
  the resources, case profiles and optimal path of the whole scenario. Renaming a key updates every reference to it.
- The checks run while the author works and link to the states and actions they name.
- Import and export the scenario as a JSON file. The JSON view edits the same definition as text and remains the way
  to edit scenarios without JavaScript.

## 0.4.0

- Students play scenarios in the quiz: the current state with the feedback on the last action, numbered action cards,
  a box for typed answers, going back where allowed, and a collapsible case log of the states found so far. Only the
  states reached are ever sent to the browser.
- Resource meters show what is left or used and warn in amber and red as a resource runs low.
- Number keys 1 to 9 take the matching action. New states, the end of the scenario and the meters are announced to
  screen readers, and focus moves to the new state.
- The page keeps the quiz's sequence check up to date, so saving or moving to another page works after actions.
- The step service also returns why the scenario ended and the meter texts and levels.

## 0.3.0

- Web service `qtype_scenario_submit_step` takes one action, a typed answer or a step back, and returns only the state
  reached, the actions now offered and the meters. Only the owner of a quiz attempt in progress, within its time and the
  quiz access rules, or of their own question preview can use it. Requests from an outdated page are refused.
- Actions are stored through the question engine, so quiz reports, regrading and review see them, and the events are
  triggered.
- Course backup, restore and duplication include the scenario, its media and the attempts. Restore recognises a
  scenario that already exists on the site.

## 0.2.0

- The editing form checks the design of a scenario: states and actions that nobody can reach, dead ends, loops without
  a way out, loops in sequential decision trees, a reference solution that does not work or is not perfect, and
  scenarios in which no path earns full marks. Problems must be confirmed before saving; "Check the scenario" shows
  them without saving.
- Four templates, one for each simulation mode, including one with case profiles.
- Going back with a penalty can also use up resources (`backtrackcost` of a resource), as an alternative to the score
  penalty.
- New questions start with the settings of the last new question when the site remembers question defaults.
- Events for actions taken, actions taken back and simulations that ended, for the step service of the next version.

## 0.1.0

- New question type for branching simulations with states, actions, resources, state variables and conditions.
- Four simulation modes (investigation, sequential decision tree, limited resources, dialogue) and three modes for going
  back (not allowed, with a penalty, free).
- Grading by outcome, critical actions, efficiency and harm, with an optional zero grade for catastrophic actions.
- Case profiles that give each attempt its own values.
- Editing form with a JSON scenario definition, checks and a working example. Media files open only once the student has
  reached the state that shows them.
- Moodle XML import and export, including media files.
