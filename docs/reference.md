# Scenario: reference

## Features

### Simulation

- Four modes: investigation, sequential decision tree, limited resources, and dialogue with chosen and typed answers
- Current state with the feedback on the last action, a log of everything found so far, and meters for resources such as
  time or money
- Going back not allowed, allowed with a penalty, or allowed without penalty for practice
- Case profiles that give each attempt its own values, such as symptoms or error codes
- The browser receives only the states a student has reached. Media files of other states stay locked.

### Review

- Verdict on every decision, the grade by component, and a comparison with the reference solution of the teacher

### Authoring

- Visual map of states and actions with an inspector for their fields
- Checks for unreachable states, dead ends, loops and scenarios in which no path earns full marks
- Four templates, one for each mode, and import and export of scenarios as JSON files

## Compatibility

| | |
| --- | --- |
| Component | `qtype_scenario` |
| Install path | `question/type/scenario` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.5 (stable) |
| Dependencies | None |

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_scenario/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `question/type/scenario` (`public/question/type/scenario` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

Before the plugin can be uninstalled, all scenario questions have to be deleted.

## Configuration

*Site administration > Plugins > Question types > Scenario*

| Setting | Default | Purpose |
| --- | --- | --- |
| Simulation mode | Investigation | Default for new questions |
| Going back | Not allowed | Default for new questions |

## Quick start

1. Add a question of type *Scenario* in a question bank. New questions start with a small working example, which can be
   replaced by a template.
2. Edit the states, actions and endings on the map, and set the resources and the reference solution.
3. Resolve or confirm the problems listed by the checks, and save.
4. Try the question in the preview and add it to a quiz.

The fields of a scenario and the checks are described in [Scenario definition](scenario-definition.md).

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

## Review options

| Review option of the quiz | Shows |
| --- | --- |
| Specific feedback | How the scenario ended, a verdict on each action with the resources it used and its feedback, and the actions taken back |
| Marks (with specific feedback) | The grade by component with weights and penalties, and the scores of the endings |
| Right answer | The comparison with the reference solution and the critical actions missed |

Verdicts are green for critical and optimal actions, amber for costly, unneeded and repeated ones, and red for harmful
and catastrophic ones. Without a reference solution, actions that are neither critical nor harmful get no colour.

## Web services

| Function | Access | Purpose |
| --- | --- | --- |
| `qtype_scenario_submit_step` | Owner of a quiz attempt in progress, within the time limit and access rules, or of a question preview | Take an action, or take the last one back. Returns only what the student has reached. |
| `qtype_scenario_check_scenario` | Authors who can add or edit questions | Check a scenario while it is being edited. Stores nothing. |

## Security and privacy

The plugin defines no capabilities of its own; the question bank and quiz permissions of Moodle apply. It contacts no
other server. Attempts are stored by the question engine, which also exports and deletes them for privacy requests. The
settings of the last new scenario question are kept as user preferences, which the Privacy API exports.

## Backup and restore

Questions are included in course and question bank backups, and can be exported and imported as Moodle XML.

## Accessibility

The keys 1 to 9 take the matching action, and changes are announced to screen readers. On the map, states can be moved
with the arrow keys. Automated accessibility checks are part of the tests.

## Known limitations

- Attempts always use deferred feedback, whatever behaviour the quiz sets.
- Files are matched by name, so each media file of a question needs its own name.
- Scenarios can be played in quizzes and question previews only.
- Taking actions needs JavaScript. If another window changed the attempt, the page reloads to show the current state.
- With "Each attempt builds on the last", a new attempt goes on where the last one stopped. A scenario that has ended stays
  at its end, unless going back is free.
- Very large scenarios may not be checked for full marks. A reference solution is then checked instead.

## Roadmap

- Class report of the paths students took
- Media picker in the scenario editor
