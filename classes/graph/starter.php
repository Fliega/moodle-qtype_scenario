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

/**
 * A small working scenario that new questions start from.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class starter {
    /**
     * The starter scenario.
     *
     * @return graph
     */
    public static function graph(): graph {
        $text = static fn(string $name): string => get_string('starter_' . $name, 'qtype_scenario');
        $html = static fn(string $name): string => '<p>' . s($text($name)) . '</p>';
        return new graph(
            [
                new node('start', node::TYPE_START, $text('start'), $html('start_content'), 0.0, 40, 160),
                new node('logs', node::TYPE_DECISION, $text('logs'), $html('logs_content'), 0.0, 320, 60),
                new node('fixed', node::TYPE_END_GOOD, $text('fixed'), $html('fixed_content'), 1.0, 600, 60),
                new node('delayed', node::TYPE_END_PARTIAL, $text('delayed'), $html('delayed_content'), 0.6, 600, 180),
                new node('lost', node::TYPE_END_FAIL, $text('lost'), $html('lost_content'), 0.0, 320, 300),
            ],
            [
                new edge(
                    key: 'reinstall',
                    from: 'start',
                    to: 'lost',
                    label: $text('wipe'),
                    type: edge::TYPE_FATAL,
                    costs: ['time' => 5.0],
                    penalty: 0.5,
                    feedback: $html('wipe_feedback')
                ),
                new edge(
                    key: 'readlogs',
                    from: 'start',
                    to: 'logs',
                    label: $text('readlogs'),
                    type: edge::TYPE_MILESTONE,
                    costs: ['time' => 10.0],
                    feedback: $html('readlogs_feedback')
                ),
                new edge(
                    key: 'rotate',
                    from: 'logs',
                    to: 'fixed',
                    label: $text('rotate'),
                    costs: ['time' => 10.0],
                    feedback: $html('rotate_feedback')
                ),
                new edge(
                    key: 'reboot',
                    from: 'logs',
                    to: 'delayed',
                    label: $text('reboot'),
                    costs: ['time' => 40.0],
                    feedback: $html('reboot_feedback')
                ),
            ],
            [new meter('time', $text('time'), $text('minutes'), meter::KIND_COUNTER, 60.0, 20.0)],
            [],
            ['readlogs', 'rotate']
        );
    }
}
