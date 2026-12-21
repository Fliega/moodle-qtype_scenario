# Upgrading

Notes for developers and site administrators moving between versions of Scenario.

## 0.1.0

First release. No upgrade steps.

- A response is one variable, `path`: a JSON log of `{"e": "<action key>"}`, `{"e": "<action key>", "t": "<typed text>"}`
  and `{"u": 1}` for going back. Only server code writes it, with `question_usage_by_activity::process_action()`.
- `\qtype_scenario\local\simulation` is the only place that decides whether an action is possible.
- Attempts refer to actions by key. Changing the key of an action in a later version of a question ends the replay of
  older attempts at that action when they are regraded with the new version.
