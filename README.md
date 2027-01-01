<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Scenario, a Moodle question type. A patient says: I have been dizzy since Monday, so I stopped taking the tablets. Of three replies the student chooses the question what happened before, a critical action that takes 2 minutes, and the patient tells more."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_scenario/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/scenario-definition.md"><img src="docs/images/button-write.svg" width="166" alt="Write a scenario"></a>
</p>

Every reply costs time and leads somewhere else. That is how a consultation goes, or a search for a fault in a network, and a
single multiple choice question cannot ask it. Here the whole path is one question of the quiz.

<table>
<tr>
<td width="56%" valign="top">
<img src="docs/screenshots/debrief.png" alt="Review of a finished scenario: outcome 60%, critical actions 100%, efficiency 25%, grade 65%, with a verdict on each decision">
</td>
<td width="44%" valign="top">

### Why 65%?

A web shop was down. This student got it running, but late.

**Outcome, 60%.** What this ending is worth.

**Critical actions, 100%.** The one that mattered, reading the log, was done.

**Efficiency, 25%.** It took 50 minutes. Up to 20 would have earned everything, 60 nothing.

With weights of 50, 30 and 20 that makes 65%. You set the weights.

</td>
</tr>
</table>

Nobody can read ahead: the browser never receives a state the student has not reached. What they learn afterwards depends on
the review options of the quiz.

**Four kinds of cases:** an investigation, a decision tree, limited time or money, and a dialogue with replies to choose or to
type. Each has a template, and you change it on a map of states and arrows. The checks find dead ends, loops and cases in which
nobody can earn full marks. Case profiles give each attempt other symptoms or error codes.

<details>
<summary><b>Two traps for authors</b>: the order of the actions, and their keys</summary>

<br>

Actions appear in your order and are not shuffled, so do not always put the best one first. Their keys are visible in the page
source, so do not call one `right` or `mistake`.

</details>

<details>
<summary><b>Changing a case that students have already played</b>: texts yes, arrows no</summary>

<br>

Texts, weights and outcomes can change, and new states can be added. Moodle refuses a regrade when a path could now stop or end
somewhere else, and says why. The [guide](docs/scenario-definition.md#changing-a-question-that-has-attempts) lists the rules.

</details>

<details>
<summary><b>Limits</b>: 200 states, 1000 actions, quizzes and previews only</summary>

<br>

Taking an action needs JavaScript. Attempts always use deferred feedback, whatever the quiz sets. Media files are matched by
name, so each file of a question needs its own name.

</details>

## Quality

<details>
<summary>156 unit tests, and 18,780 actions of 300 students. Not tried on Firefox or Safari.</summary>

<br>

| What | How much (version 1.0.4; rows marked * are from 1.0.3) |
|---|---|
| Unit tests | 156 tests with 748 checks, Moodle 4.5 and 5.3, each on PostgreSQL and MariaDB |
| Browser tests | 9 scenarios with 197 steps in Chrome on 4.5 and 5.3, with accessibility checks |
| JavaScript tests | 50 tests in Node.js 22, among them lost answers and keys that are held down |
| Grading * | 12,726 states of 3,000 random scenarios compared with a separate calculation |
| Regrading * | 10,174 random changes, six paths each: no path was cut or ended elsewhere |
| Trial * | 300 students, 9 scenarios, the largest with 200 states; 2,700 marks compared with marks calculated by hand |
| Load * | 60 students take an action at the same moment: median 0.8 seconds |
| Outages * | server refusing, slow or silent, ended session, second window, repeated clicks |

Not tested: Firefox and Safari, screen readers, and more than 60 students who act at the same moment. Play it through on your
own site first; the [test plan](docs/TEST_PLAN.md) has the cases.

</details>

**Install** on Moodle 4.5 to 5.3: upload the ZIP under *Site administration > Plugins > Install plugins*, or copy it to
`question/type/scenario` (from Moodle 5.1 `public/question/type/scenario`). New questions start with a small case that works.

---

[Reference](docs/reference.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
