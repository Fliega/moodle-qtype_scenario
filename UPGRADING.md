# Upgrading

Notes for developers and site administrators moving between versions of Scenario.

## 1.0.0

No database changes.

- The review uses the templates `qtype_scenario/debrief` and `qtype_scenario/comparison`, filled by
  `\qtype_scenario\output\debrief`. The verdicts come from `\qtype_scenario\local\debrief`, which has no output code.
- `simulation::get_undone_steps()` returns the actions the student took back.
- Media in the feedback of critical actions opens on review when the right answer is shown.

## 0.5.0

No database changes.

- New web service `qtype_scenario_check_scenario` (AJAX, read only) runs the form's checks on a definition. It needs
  `moodle/question:add`, `editmine` or `editall` in the given context and stores nothing.
- `\qtype_scenario\local\scenario_check` holds the checks shared by the form and the service.
- The editor uses the templates `qtype_scenario/author`, `author_node`, `author_edge`, `author_scenario` and
  `author_lint`, and the AMD module `qtype_scenario/author_scenario`. The JSON field remains the only saved value.

## 0.4.0

No database changes.

- `qtype_scenario_submit_step` returns more data: `message` (why the scenario ended, empty while it runs) and, for each
  meter, `text`, `percent`, `level` (`ok`, `warning` or `danger`) and `leveltext`.
- The renderer uses the templates `qtype_scenario/player`, `entry`, `meters` and `controls`. Themes can override them;
  keep the `data-qscn-*` attributes, which the AMD module `qtype_scenario/student_scenario` relies on.

## 0.3.0

No database changes.

- New web service `qtype_scenario_submit_step` (AJAX). It returns a new `sequencecheck`; a page that also submits the
  quiz form must copy it into the question's `:sequencecheck` field, or the quiz refuses the next page as out of
  sequence.
- `get_question_options()` adds `fromnodekey` and `tonodekey` to each action record (`storage::add_node_keys()`).
- New backup and restore plugins. Attempt responses refer to actions by key and need no recoding.

## 0.2.0

No database changes.

- Resources accept `backtrackcost`. Scenarios without it behave as before.
- `\qtype_scenario\graph\graph_validator` and `solver` check scenarios with the real state machine and grader.
- `simulation::get_spent()` includes the cost of going back. `step::$spent` does not.
- New events `\qtype_scenario\event\step_taken`, `step_undone` and `simulation_ended`. Nothing triggers them yet.
- The privacy provider now reports the remembered question defaults (user preferences `qtype_scenario_*`).

## 0.1.0

First release. No upgrade steps.

- A response is one variable, `path`: a JSON log of `{"e": "<action key>"}`, `{"e": "<action key>", "t": "<typed text>"}`
  and `{"u": 1}` for going back. Only server code writes it, with `question_usage_by_activity::process_action()`.
- `\qtype_scenario\local\simulation` is the only place that decides whether an action is possible.
- Attempts refer to actions by key. Changing the key of an action in a later version of a question ends the replay of
  older attempts at that action when they are regraded with the new version.
