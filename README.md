# Scenario (qtype_scenario)

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL v3 or later](https://img.shields.io/badge/license-GPL%20v3%2B-blue)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-qtype_scenario/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_scenario/actions/workflows/ci.yml)

A Moodle question type for branching simulations. Students work through a case step by step: each decision reveals new
evidence, uses up time or money and leads to its own consequences. The path is graded on the server.

![Review of a finished scenario: the grade by component and a verdict on each decision](docs/screenshots/debrief.png)

## What it does

- **Four simulation modes:** investigation (hub and spoke), sequential decision tree, limited resources, and dialogue
  with chosen and typed answers.
- **No spoilers:** the browser only receives the states a student has reached. Media files of other states stay locked.
- **Step by step play:** the current state with the feedback on the last action, action cards, a box for typed answers
  where the scenario accepts them, a collapsible case log of everything found so far, and resource meters that turn amber
  and red as a resource runs low. Number keys 1 to 9 take the matching action; changes are announced to screen readers.
- **Going back:** not allowed, allowed with a penalty, or free for practice.
- **Case profiles:** each attempt can get its own values, such as symptoms or error codes, in the same scenario.
- **Debrief:** on review, students see a verdict on every decision, how the grade was worked out and what the teacher's
  reference solution would have done differently.

## Screenshots

| Light | Dark |
| --- | --- |
| ![A state with the feedback on the last action, two action cards, the time used and the case log](docs/screenshots/play.png) | ![The same state in dark mode](docs/screenshots/play-dark.png) |
| ![The student's path next to the reference solution, with the action the student did not take](docs/screenshots/comparison.png) | ![The comparison in dark mode](docs/screenshots/comparison-dark.png) |
| ![The scenario map with states and coloured actions, and the fields of the selected state](docs/screenshots/editor.png) | ![The scenario map in dark mode](docs/screenshots/editor-dark.png) |

## Grading

The grade is the weighted sum of three scores, minus penalties, from 0 to 1. The weights add up to 1.

| Score | Meaning |
| --- | --- |
| Outcome | Score of the ending reached; 0 without an ending or after a catastrophic action |
| Critical actions | Share of the critical actions taken |
| Efficiency | 1 up to the optimal amount of a resource, falling to 0 at its limit; mean over all resources; 0 if the outcome is 0 |

Penalties come from single actions, from repeating actions and from going back. If a scenario has no critical actions or
no resources, the other weights are scaled up. A catastrophic action always ends the simulation and can also set the
grade to 0.

## Review

The review options of the quiz decide what students see after the attempt:

| Review option | Shows |
| --- | --- |
| Specific feedback | How the scenario ended, a verdict on each action with the resources it used and its feedback, and the actions taken back |
| Marks (with specific feedback) | The grade by component with weights and penalties, and the scores of the endings |
| Right answer | The comparison with the reference solution (`optimalpath`) and the critical actions missed |

Verdicts are green for critical and optimal actions, amber for costly, unneeded and repeated ones, and red for harmful
and catastrophic ones. Without a reference solution, actions that are neither critical nor harmful get no colour.

## Scenario definition

Scenarios are built on a map: add states and endings, drag them into place (or move them with the arrow keys), and
connect them with actions. Selecting a state or an arrow opens its fields beside the map; with nothing selected, the
same panel edits the resources, case profiles and optimal path. The checks run as you work and link to the states and
actions they mention. The JSON view shows the same scenario as text, and scenarios can be imported and exported as JSON
files. Without JavaScript the JSON field is edited directly.

New questions start with a small working example, and four templates (one for each simulation mode) can replace it.

Before saving, the form checks the design and lists what it finds: states and actions nobody can reach, dead ends, loops
without a way out, loops in sequential decision trees, a reference solution that does not work or is not perfect, and
scenarios in which no path earns full marks. Problems must be confirmed before the question is saved. Very large
scenarios may be too large to check for full marks; a reference solution is then checked instead.

| List | Fields |
| --- | --- |
| `resources` | `key`, `label`, `unit`, `kind` (`pool` or `counter`), `limit`, `optimal`, `backtrackcost` (used each time the student goes back with a penalty) |
| `profiles` | `name`, `values`; use a value in any text as `{{name}}` |
| `nodes` | `key`, `type` (`start`, `decision`, `end_good`, `end_partial`, `end_fail`), `title`, `content`, `outcome`, `x`, `y` |
| `edges` | `key`, `from`, `to`, `label`, `type` (`normal`, `milestone`, `harm`, `fatal`), `costs`, `effects` (`set`, `add`), `conditions` (`var`, `op`, `value`), `penalty`, `feedback`, `pattern` |
| `optimalpath` | Keys of the actions of the reference solution |

An action with a `pattern` is triggered by typing: `|` separates alternatives and `*` stands for any text.

## Requirements

- Moodle 4.5 LTS to 5.3
- PHP 8.1 or later (as required by your Moodle version)

## Installation

1. Copy the plugin to `question/type/scenario` in your Moodle code (Moodle 5.1 and later:
   `public/question/type/scenario`).
2. Visit *Site administration > Notifications* to finish the installation.
3. Optionally set the defaults for new questions under *Site administration > Plugins > Question types > Scenario*.

To uninstall, delete all scenario questions, then uninstall the plugin under *Site administration > Plugins > Plugins
overview*.

## Capabilities, services and privacy

The plugin adds no capabilities and contacts no other server. Its web service `qtype_scenario_submit_step` takes an
action in a scenario. It accepts requests only from the owner of a quiz attempt in progress (within the time limit and the
quiz access rules) or of their own question preview, and it returns only what the student has reached. Attempts are stored by the question
engine, which also exports and deletes them for privacy requests. The read-only service
`qtype_scenario_check_scenario` checks a scenario for authors who can add or edit questions; it stores nothing. When the site remembers question defaults, the settings
of the last new scenario question are kept as user preferences, which the privacy provider exports.

## Limitations

- Attempts always use deferred feedback, whatever behaviour the quiz sets.
- Files are matched by name, so give each media file of a question its own name.
- Scenarios can be played in quizzes and question previews only.
- Taking actions needs JavaScript. If another window changed the attempt, the page reloads to show the current state.

## Roadmap

- Class report of the paths students took
- Media picker in the scenario editor

## License

GNU GPL v3 or later. Copyright 2026 [Fliega](https://github.com/Fliega). Use at your own risk.
