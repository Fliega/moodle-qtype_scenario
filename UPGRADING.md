# Upgrading

Notes for developers and site administrators moving between versions of Scenario.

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
