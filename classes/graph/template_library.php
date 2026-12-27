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

declare(strict_types=1);

namespace qtype_scenario\graph;

use qtype_scenario\local\modes;

/**
 * Ready-made scenarios that teachers can start from, one for each simulation mode.
 *
 * To add one, add it to MODES, write a method with its name that returns a definition, and add its language strings.
 * Students see the actions in the order of the definition, so the best one must not always have the same place. The page
 * source shows them the keys of the actions, so a key only repeats a word of the action.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class template_library {
    /** @var array<string, string> Simulation mode of each template. */
    public const MODES = [
        'server' => modes::DIAGNOSTIC,
        'spill' => modes::WORKFLOW,
        'patient' => modes::RESOURCE,
        'complaint' => modes::DIALOGUE,
    ];

    /**
     * Names of the templates.
     *
     * @return array<string, string>
     */
    public static function menu(): array {
        $menu = [];
        foreach (array_keys(self::MODES) as $name) {
            $menu[$name] = get_string('template_' . $name, 'qtype_scenario');
        }
        return $menu;
    }

    /**
     * A template.
     *
     * @param string $name One of the keys of MODES.
     * @return graph
     * @throws \coding_exception If the template does not exist or is broken.
     */
    public static function get(string $name): graph {
        $definition = match ($name) {
            'server' => null,
            'spill' => self::spill(),
            'patient' => self::patient(),
            'complaint' => self::complaint(),
            default => throw new \coding_exception('Unknown scenario template: ' . $name),
        };
        if ($definition === null) {
            return starter::graph();
        }
        $parser = new definition_parser(json_encode($definition, JSON_THROW_ON_ERROR));
        return $parser->get_graph() ?? throw new \coding_exception(implode(' ', $parser->get_errors()));
    }

    /**
     * Chemical spill: a protocol in which every choice moves forward.
     *
     * @return array
     */
    private static function spill(): array {
        return [
            'nodes' => [
                self::node('spill', 'start', node::TYPE_START, 40, 160),
                self::node('spill', 'cleared', node::TYPE_DECISION, 320, 60),
                self::node('spill', 'contained', node::TYPE_DECISION, 600, 60),
                self::node('spill', 'safe', node::TYPE_END_GOOD, 880, 60),
                self::node('spill', 'late', node::TYPE_END_PARTIAL, 880, 180),
                self::node('spill', 'injured', node::TYPE_END_FAIL, 320, 300),
            ],
            'edges' => [
                self::edge('spill', 'wipe', 'start', 'injured', ['type' => edge::TYPE_FATAL]),
                self::edge('spill', 'warn', 'start', 'cleared', ['type' => edge::TYPE_MILESTONE]),
                self::edge('spill', 'protect', 'cleared', 'contained', ['key' => 'gloves', 'type' => edge::TYPE_MILESTONE]),
                self::edge('spill', 'wait', 'cleared', 'late'),
                self::edge('spill', 'sink', 'contained', 'late', ['type' => edge::TYPE_HARM, 'penalty' => 0.2]),
                self::edge('spill', 'report', 'contained', 'safe', ['type' => edge::TYPE_MILESTONE]),
            ],
            'optimalpath' => ['warn', 'gloves', 'report'],
        ];
    }

    /**
     * Confused patient: every action costs time and stability. Each attempt gets its own patient.
     *
     * @return array
     */
    private static function patient(): array {
        $costs = static fn(int $time, int $stability): array => ['costs' => ['time' => $time, 'stability' => $stability]];
        return [
            'resources' => [
                [
                    'key' => 'time',
                    'label' => self::text('patient', 'time'),
                    'unit' => self::text('patient', 'minutes'),
                    'kind' => meter::KIND_COUNTER,
                    'limit' => 45,
                    'optimal' => 8,
                    'backtrackcost' => 2,
                ],
                [
                    'key' => 'stability',
                    'label' => self::text('patient', 'stability'),
                    'unit' => '%',
                    'kind' => meter::KIND_POOL,
                    'limit' => 100,
                    'optimal' => 15,
                ],
            ],
            'profiles' => [
                ['name' => 'A', 'values' => ['age' => '24', 'pulse' => '118', 'glucose' => '2.1']],
                ['name' => 'B', 'values' => ['age' => '57', 'pulse' => '109', 'glucose' => '1.8']],
                ['name' => 'C', 'values' => ['age' => '71', 'pulse' => '102', 'glucose' => '2.4']],
            ],
            'nodes' => [
                self::node('patient', 'start', node::TYPE_START, 40, 160),
                self::node('patient', 'low', node::TYPE_DECISION, 320, 60),
                self::node('patient', 'worse', node::TYPE_DECISION, 320, 300),
                self::node('patient', 'recovered', node::TYPE_END_GOOD, 600, 60),
                self::node('patient', 'delayed', node::TYPE_END_PARTIAL, 600, 180),
            ],
            'edges' => [
                self::edge('patient', 'history', 'start', 'start', $costs(5, 10)),
                self::edge('patient', 'scan', 'start', 'start', $costs(20, 30)),
                self::edge('patient', 'measure', 'start', 'low', ['type' => edge::TYPE_MILESTONE] + $costs(2, 5)),
                self::edge('patient', 'sedate', 'start', 'worse', [
                    'key' => 'sedative',
                    'type' => edge::TYPE_HARM,
                    'penalty' => 0.3,
                ] + $costs(2, 40)),
                self::edge('patient', 'remeasure', 'worse', 'low', ['key' => 'glucose2'] + $costs(2, 5)),
                self::edge('patient', 'observe', 'low', 'low', $costs(10, 40)),
                self::edge('patient', 'treat', 'low', 'recovered', [
                    'key' => 'glucose',
                    'type' => edge::TYPE_MILESTONE,
                ] + $costs(3, 5)),
                self::edge('patient', 'transfer', 'low', 'delayed', $costs(15, 30)),
            ],
            'optimalpath' => ['measure', 'glucose'],
        ];
    }

    /**
     * Angry customer: typed answers and a hidden trust variable.
     *
     * @return array
     */
    private static function complaint(): array {
        $trust = static fn(int $change): array => ['effects' => ['add' => ['trust' => $change]]];
        $apology = ['pattern' => self::text('complaint', 'apology_pattern')];
        return [
            'nodes' => [
                self::node('complaint', 'start', node::TYPE_START, 40, 160),
                self::node('complaint', 'angry', node::TYPE_DECISION, 320, 300),
                self::node('complaint', 'calm', node::TYPE_DECISION, 320, 60),
                self::node('complaint', 'facts', node::TYPE_DECISION, 600, 60),
                self::node('complaint', 'happy', node::TYPE_END_GOOD, 880, 60),
                self::node('complaint', 'settled', node::TYPE_END_PARTIAL, 880, 180),
                self::node('complaint', 'lost', node::TYPE_END_FAIL, 600, 300),
            ],
            'edges' => [
                self::edge('complaint', 'apologise', 'start', 'calm', ['type' => edge::TYPE_MILESTONE] + $apology + $trust(2)),
                self::edge('complaint', 'blame', 'start', 'angry', [
                    'key' => 'courier',
                    'type' => edge::TYPE_HARM,
                    'penalty' => 0.1,
                ] + $trust(-2)),
                self::edge('complaint', 'recover', 'angry', 'calm', ['key' => 'apologise2'] + $apology + $trust(1)),
                self::edge('complaint', 'insist', 'angry', 'lost', ['key' => 'repeat']),
                self::edge('complaint', 'refund', 'calm', 'settled'),
                self::edge('complaint', 'ask', 'calm', 'facts', ['type' => edge::TYPE_MILESTONE]),
                self::edge('complaint', 'offer', 'facts', 'happy', [
                    'key' => 'express',
                    'conditions' => [['var' => 'trust', 'op' => 'gte', 'value' => 2]],
                ]),
                self::edge('complaint', 'voucher', 'facts', 'settled'),
            ],
            'optimalpath' => ['apologise', 'ask', 'express'],
        ];
    }

    /**
     * Definition of a state.
     *
     * @param string $template Name of the template.
     * @param string $key Key of the state.
     * @param string $type Type.
     * @param int $x Horizontal position in the editor.
     * @param int $y Vertical position in the editor.
     * @return array
     */
    private static function node(string $template, string $key, string $type, int $x, int $y): array {
        return [
            'key' => $key,
            'type' => $type,
            'title' => self::text($template, $key),
            'content' => '<p>' . s(self::text($template, $key . '_content')) . '</p>',
            'x' => $x,
            'y' => $y,
        ];
    }

    /**
     * Definition of an action.
     *
     * @param string $template Name of the template.
     * @param string $key Name of the texts of the action, and its key unless $more has another one.
     * @param string $from State it starts from.
     * @param string $to State it leads to.
     * @param array $more More fields, or another key.
     * @return array
     */
    private static function edge(string $template, string $key, string $from, string $to, array $more = []): array {
        return $more + [
            'key' => $key,
            'from' => $from,
            'to' => $to,
            'label' => self::text($template, $key),
            'feedback' => '<p>' . s(self::text($template, $key . '_feedback')) . '</p>',
        ];
    }

    /**
     * A text of a template in the current language.
     *
     * @param string $template Name of the template.
     * @param string $name Name of the text.
     * @return string
     */
    private static function text(string $template, string $name): string {
        return get_string('template_' . $template . '_' . $name, 'qtype_scenario');
    }
}
