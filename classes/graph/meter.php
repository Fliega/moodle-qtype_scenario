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
 * A resource that actions use up, such as a budget or the time.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class meter {
    /** @var string Shown as the amount that is left. */
    public const KIND_POOL = 'pool';

    /** @var string Shown as the amount used so far. */
    public const KIND_COUNTER = 'counter';

    /** @var string[] All kinds. */
    public const KINDS = [self::KIND_POOL, self::KIND_COUNTER];

    /**
     * Constructor.
     *
     * @param string $key Key, unique in the scenario.
     * @param string $label Name shown to students.
     * @param string $unit Unit, such as $ or min.
     * @param string $kind One of the KIND constants.
     * @param float $limit Amount available.
     * @param float $optimal Amount an efficient solution needs.
     * @param float $backtrackcost Amount used each time the student goes back with a penalty.
     */
    public function __construct(
        /** @var string Key, unique in the scenario. */
        public readonly string $key,
        /** @var string Name shown to students. */
        public readonly string $label,
        /** @var string Unit. */
        public readonly string $unit,
        /** @var string One of the KIND constants. */
        public readonly string $kind,
        /** @var float Amount available. */
        public readonly float $limit,
        /** @var float Amount an efficient solution needs. */
        public readonly float $optimal,
        /** @var float Amount used each time the student goes back with a penalty. */
        public readonly float $backtrackcost = 0.0
    ) {
    }

    /**
     * Efficiency for an amount used: 1 up to the optimal amount, falling to 0 at the limit.
     *
     * @param float $spent Amount used.
     * @return float From 0 to 1.
     */
    public function efficiency(float $spent): float {
        if ($spent <= $this->optimal) {
            return 1.0;
        }
        if ($spent >= $this->limit) {
            return 0.0;
        }
        return ($this->limit - $spent) / ($this->limit - $this->optimal);
    }

    /**
     * The value shown on the meter.
     *
     * @param float $spent Amount used.
     * @return float
     */
    public function displayed(float $spent): float {
        return $this->kind === self::KIND_POOL ? max(0.0, $this->limit - $spent) : $spent;
    }

    /**
     * The definition format of this resource.
     *
     * @return array
     */
    public function to_array(): array {
        return get_object_vars($this);
    }
}
