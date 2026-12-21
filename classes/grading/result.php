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

namespace qtype_scenario\grading;

/**
 * Grade of a path with its components. A component that does not apply to the scenario is null.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class result {
    /**
     * Constructor.
     *
     * @param float $fraction Final grade from 0 to 1.
     * @param float $outcome Outcome score.
     * @param float|null $milestones Share of critical actions taken.
     * @param float|null $efficiency Resource efficiency.
     * @param float $harm Penalties for harmful and repeated actions.
     * @param float $backtracking Penalties for going back.
     */
    public function __construct(
        /** @var float Final grade from 0 to 1. */
        public readonly float $fraction,
        /** @var float Outcome score. */
        public readonly float $outcome,
        /** @var float|null Share of critical actions taken. */
        public readonly ?float $milestones,
        /** @var float|null Resource efficiency. */
        public readonly ?float $efficiency,
        /** @var float Penalties for harmful and repeated actions. */
        public readonly float $harm,
        /** @var float Penalties for going back. */
        public readonly float $backtracking
    ) {
    }
}
