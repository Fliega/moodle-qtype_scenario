<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

use qtype_scenario\graph\template_library;
use qtype_scenario\local\simulation;

/**
 * Questions, answers and expected marks for the test plan.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_scenario_sample_data {
    /** Actions and mark of each kind of answer. "<" takes the last action back, "=..." is a typed answer. */
    private const ANSWERS = [
        1 => [
            'right' => [['readlogs', 'rotate'], 1.0],
            'partly' => [['readlogs', 'reboot'], 0.65],
            'wrong' => [['reinstall'], 0.0],
        ],
        2 => [
            'right' => [['warn', 'gloves', 'report'], 1.0],
            'partly' => [['warn', 'gloves', 'sink'], 0.425],
            'wrong' => [['wipe'], 0.0],
        ],
        3 => [
            'right' => [['measure', 'glucose'], 1.0],
            'partly' => [['scan', '<', 'history', 'history', 'measure', 'glucose'], 0.8080286],
            'wrong' => [['scan', 'scan', 'scan'], 0.0],
        ],
        4 => [
            'right' => [['=I am so sorry & <b>ashamed</b>, it took <3 weeks!', 'ask', 'express'], 1.0],
            'partly' => [['courier', '=Please excuse me', 'refund'], 0.275],
            'wrong' => [['courier', 'repeat'], 0.0],
        ],
        5 => [
            'right' => [['toarchive', 'takekey', 'back', 'open', 'finish'], 1.0],
            'partly' => [['toarchive', 'back', 'toarchive', 'takekey', 'back', 'leave'], 0.1125],
            'wrong' => [['leave'], 0.125],
        ],
        6 => [
            'right' => [['10', '12'], 1.0],
            'partly' => [['10', '13', '12'], 0.9166667],
            'wrong' => [['10', '13', '13'], 0.0],
        ],
        7 => [
            'right' => [['check', 'switch'], 1.0],
            'partly' => [['check', 'touch'], 0.0875],
            'wrong' => [['walkaway'], 0.0],
        ],
        8 => [
            'right' => [['check', 'switch'], 1.0],
            'partly' => [['check', 'touch'], 0.0],
            'wrong' => [['walkaway'], 0.0],
        ],
    ];

    /**
     * Form data of the questions.
     *
     * @return stdClass[]
     */
    public function forms(): array {
        $template = static fn(string $name): string => template_library::get($name)->to_json();
        $penalized = ['backtrackmode' => 'penalized', 'backtrackpenalty' => 0.1, 'repeatpenalty' => 0.05];
        return [
            $this->form('Case 1: server down', 'diagnostic', $template('server')),
            $this->form('Case 2: chemical spill', 'workflow', $template('spill')),
            $this->form('Case 3: confused patient', 'resource', $template('patient'), $penalized),
            $this->form('Case 4: angry customer', 'dialogue', $template('complaint'), ['backtrackmode' => 'free']),
            $this->form('Case 5: loops and a key', 'diagnostic', $this->loop(), ['repeatpenalty' => 0.1]),
            $this->form('Case 6: numbers as keys', 'resource', $this->budget()),
            $this->form('Case 7: catastrophe, partial marks', 'diagnostic', $this->cable()),
            $this->form('Case 8: catastrophe, zero', 'diagnostic', $this->cable(), ['fatalzero' => 1]),
            $this->form('Case 9: largest scenario', 'diagnostic', $this->large(), ['backtrackmode' => 'free']),
        ];
    }

    /**
     * Actions of an answer.
     *
     * @param int $slot Number of the question.
     * @param string $kind right, partly, wrong or empty.
     * @return string[]
     */
    public function actions(int $slot, string $kind): array {
        if ($kind === 'empty') {
            return [];
        }
        if ($slot < 9) {
            return self::ANSWERS[$slot][$kind][0];
        }
        return match ($kind) {
            'right' => [...array_map(static fn(int $i): string => 'skip' . 2 * $i, range(0, 98))],
            'partly' => [...array_map(static fn(int $i): string => 'next' . $i, range(0, 9)), 'leave10'],
            default => ['next0', 'back1', 'stay0'],
        };
    }

    /**
     * Mark between 0 and 1, calculated by hand.
     *
     * @param int $slot Number of the question.
     * @param string $kind right, partly, wrong or empty.
     * @return float
     */
    public function mark(int $slot, string $kind): float {
        if ($kind === 'empty') {
            return 0.0;
        }
        return $slot < 9 ? self::ANSWERS[$slot][$kind][1] : ['right' => 1.0, 'partly' => 0.6, 'wrong' => 0.0][$kind];
    }

    /**
     * Take an action.
     *
     * @param simulation $simulation
     * @param string $action
     */
    public function play(simulation $simulation, string $action): void {
        $done = match (true) {
            $action === '<' => $simulation->undo(),
            $action[0] === '=' => $simulation->take_text(substr($action, 1)),
            default => $simulation->take($action),
        };
        if (!$done) {
            throw new coding_exception('Action not possible: ' . $action);
        }
    }

    /**
     * Form data of a question.
     *
     * @param string $name
     * @param string $mode
     * @param string $scenario
     * @param array $more
     * @return stdClass
     */
    private function form(string $name, string $mode, string $scenario, array $more = []): stdClass {
        return (object)($more + [
            'name' => $name,
            'questiontext' => ['text' => '<p>' . s($name) . ': find the best way.</p>', 'format' => FORMAT_HTML],
            'generalfeedback' => ['text' => '<p>Compare your path with the reference.</p>', 'format' => FORMAT_HTML],
            'defaultmark' => 1,
            'penalty' => 0,
            'length' => 1,
            'status' => \core_question\local\bank\question_version_status::QUESTION_STATUS_READY,
            'scenariomode' => $mode,
            'backtrackmode' => 'strict',
            'backtrackpenalty' => 0.1,
            'repeatpenalty' => 0,
            'fatalzero' => 0,
            'weightoutcome' => 0.5,
            'weightmilestones' => 0.3,
            'weightefficiency' => 0.2,
            'scenario' => $scenario,
        ]);
    }

    /**
     * A scenario with a loop, a condition and a state that needs a key.
     *
     * @return string
     */
    private function loop(): string {
        return json_encode([
            'nodes' => [
                $this->node('hall', 'start', 'Hall & stairs', 40, 160),
                $this->node('archive', 'decision', 'Archive "A"', 320, 60),
                $this->node('vault', 'decision', 'Vault, n<30 files', 320, 260),
                $this->node('out', 'end_good', 'File found', 600, 260),
                ['outcome' => 0.2] + $this->node('trapped', 'end_fail', 'Left without the file', 40, 360),
            ],
            'edges' => [
                $this->edge('toarchive', 'hall', 'archive', 'Go to the archive', ['type' => 'milestone']),
                $this->edge('back', 'archive', 'hall', 'Go back to the hall'),
                $this->edge('takekey', 'archive', 'archive', 'Take the key', ['effects' => ['set' => ['key' => 1]]]),
                $this->edge('open', 'hall', 'vault', 'Open the vault', [
                    'type' => 'milestone',
                    'conditions' => [['var' => 'key', 'op' => 'eq', 'value' => 1]],
                ]),
                $this->edge('leave', 'hall', 'trapped', 'Leave the building'),
                $this->edge('finish', 'vault', 'out', 'Take the file'),
            ],
            'optimalpath' => ['toarchive', 'takekey', 'back', 'open', 'finish'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * A scenario with numbers as keys, a refund and awkward characters.
     *
     * @return string
     */
    private function budget(): string {
        return json_encode([
            'resources' => [
                ['key' => '0', 'label' => 'Money & <i>grants</i>', 'unit' => '€', 'limit' => 100, 'optimal' => 40],
                ['key' => '7', 'label' => 'Letters', 'kind' => 'counter', 'limit' => 5, 'optimal' => 1],
            ],
            'nodes' => [
                $this->node('1', 'start', 'Budget of {{year}}', 40, 160),
                $this->node('2', 'decision', 'Study with p<0.05', 320, 160),
                $this->node('3', 'end_good', 'Paper & data published', 600, 160),
            ],
            'edges' => [
                $this->edge('10', '1', '2', 'Pay <b>30</b> € & wait', ['costs' => ['0' => 30]]),
                $this->edge('11', '1', '1', 'Ask for money', ['costs' => ['0' => -20, '7' => 1]]),
                $this->edge('12', '2', '3', 'Publish if p<0.05', ['type' => 'milestone', 'costs' => ['0' => 10]]),
                $this->edge('13', '2', '2', 'Repeat the study', ['costs' => ['0' => 50]]),
            ],
            'profiles' => [
                ['name' => 'Year <1>', 'values' => ['year' => '2026 & "later"']],
                ['name' => 'Year 2', 'values' => ['year' => '<i>2027</i>']],
            ],
            'optimalpath' => ['10', '12'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * A scenario with a catastrophic action after a critical one.
     *
     * @return string
     */
    private function cable(): string {
        return json_encode([
            'nodes' => [
                $this->node('start', 'start', 'A cable on the floor', 40, 160),
                $this->node('live', 'decision', 'The cable is live', 320, 160),
                $this->node('safe', 'end_good', 'Power is off', 600, 60),
                $this->node('shock', 'end_fail', 'Electric shock', 600, 260),
                $this->node('open', 'end_fail', 'Danger not reported', 320, 360),
            ],
            'edges' => [
                $this->edge('check', 'start', 'live', 'Test the cable', ['type' => 'milestone']),
                $this->edge('walkaway', 'start', 'open', 'Walk away'),
                $this->edge('switch', 'live', 'safe', 'Switch off the power', ['type' => 'milestone']),
                $this->edge('touch', 'live', 'shock', 'Pick it up', ['type' => 'fatal', 'penalty' => 0.1]),
            ],
            'optimalpath' => ['check', 'switch'],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * A scenario with the highest number of states and actions.
     *
     * @return string
     */
    private function large(): string {
        $nodes = [
            $this->node('exit', 'end_good', 'Exit', 1300, 2600),
            $this->node('half', 'end_partial', 'Emergency exit', 0, 2600),
        ];
        $edges = [];
        for ($i = 0; $i < 198; $i++) {
            $x = ($i % 15) * 260;
            $nodes[] = $this->node('n' . $i, $i ? 'decision' : 'start', 'Room ' . $i, $x, intdiv($i, 15) * 180);
            $next = $i < 197 ? 'n' . ($i + 1) : 'exit';
            $edges[] = $this->edge('next' . $i, 'n' . $i, $next, 'Next room');
            $edges[] = $this->edge('skip' . $i, 'n' . $i, $i < 196 ? 'n' . ($i + 2) : 'exit', 'Through the window');
            $edges[] = $this->edge('back' . $i, 'n' . $i, 'n' . max(0, $i - 1), 'Previous room');
            $edges[] = $this->edge('stay' . $i, 'n' . $i, 'n' . $i, 'Wait');
            $edges[] = $this->edge('leave' . $i, 'n' . $i, 'half', 'Emergency exit');
        }
        return json_encode(['nodes' => $nodes, 'edges' => $edges], JSON_THROW_ON_ERROR);
    }

    /**
     * A state.
     *
     * @param string $key
     * @param string $type
     * @param string $title
     * @param int $x
     * @param int $y
     * @return array
     */
    private function node(string $key, string $type, string $title, int $x, int $y): array {
        $content = '<p>You are here: ' . s($title) . '</p>';
        return ['key' => $key, 'type' => $type, 'title' => $title, 'content' => $content, 'x' => $x, 'y' => $y];
    }

    /**
     * An action.
     *
     * @param string $key
     * @param string $from
     * @param string $to
     * @param string $label
     * @param array $more
     * @return array
     */
    private function edge(string $key, string $from, string $to, string $label, array $more = []): array {
        $feedback = '<p>Done: ' . s($label) . '</p>';
        return $more + ['key' => $key, 'from' => $from, 'to' => $to, 'label' => $label, 'feedback' => $feedback];
    }
}
