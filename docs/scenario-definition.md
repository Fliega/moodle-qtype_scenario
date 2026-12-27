# Scenario definition

How scenarios are edited, checked and stored. An overview of the plugin is in the [README](../README.md).

## Editing on the map

Scenarios are built on a map. Add states and endings, drag them into place or move them with the arrow keys, and connect
them with actions. Selecting a state or an arrow opens its fields next to the map. With nothing selected, the same panel
edits the resources, the case profiles and the optimal path.

The JSON view shows the same scenario as text, and scenarios can be imported and exported as JSON files. Without
JavaScript, the JSON field is edited directly.

New questions start with a small working example. Four templates, one for each simulation mode, can replace it.

## Checks

The checks run while the scenario is edited and link to the states and actions they mention. Before saving, the form
lists:

- states and actions that nobody can reach
- dead ends
- loops without a way out
- loops in sequential decision trees
- a reference solution that does not work or does not earn full marks
- scenarios in which no path earns full marks

Problems have to be confirmed before the question is saved. Very large scenarios may be too large to check for full
marks; a reference solution is then checked instead.

## Fields

| List | Fields |
| --- | --- |
| `resources` | `key`, `label`, `unit`, `kind` (`pool` or `counter`), `limit`, `optimal`, `backtrackcost` (used each time the student goes back with a penalty) |
| `profiles` | `name`, `values`; a value is used in any text as `{{name}}` |
| `nodes` | `key`, `type` (`start`, `decision`, `end_good`, `end_partial`, `end_fail`), `title`, `content`, `outcome`, `x`, `y` |
| `edges` | `key`, `from`, `to`, `label`, `type` (`normal`, `milestone`, `harm`, `fatal`), `costs`, `effects` (`set`, `add`), `conditions` (`var`, `op`, `value`), `penalty`, `feedback`, `pattern` |
| `optimalpath` | Keys of the actions of the reference solution |

An action with a `pattern` is triggered by typing: `|` separates alternatives and `*` stands for any text.

A scenario can have up to 200 states and 1000 actions, and its definition can be up to 2 MB in size.

## Changing a question that has attempts

Regrading plays the recorded actions of each student again in the new version. Texts, outcomes, costs, penalties, the type
of an action and the optimal path can be changed, and actions and states can be added.

Moodle refuses the regrade when an action was removed or leads to another state, when its conditions, effects or pattern
changed, when a new typed action comes before an existing one in the same state, when going back is more restricted than
before, or when the case profiles have new values. The attempts then keep the version they were made with.
