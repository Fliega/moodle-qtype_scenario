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

namespace qtype_scenario\local;

use qtype_scenario\graph\edge;
use qtype_scenario\graph\node;

/**
 * One action on the student's path and the state it led to.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class step {
    /**
     * Constructor.
     *
     * @param edge $edge Action taken.
     * @param node $node State reached.
     * @param array $vars State variables after the action.
     * @param float[] $spent Amount used per resource after the action, without the cost of going back.
     * @param string $text Text typed by the student, if any.
     */
    public function __construct(
        /** @var edge Action taken. */
        public readonly edge $edge,
        /** @var node State reached. */
        public readonly node $node,
        /** @var array<string, int|float|string> State variables after the action. */
        public readonly array $vars,
        /** @var array<string, float> Amount used per resource after the action, without going back. */
        public readonly array $spent,
        /** @var string Text typed by the student, if any. */
        public readonly string $text = ''
    ) {
    }
}
