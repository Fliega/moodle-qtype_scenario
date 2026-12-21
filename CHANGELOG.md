# Changelog

All notable changes to this plugin are documented here.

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
