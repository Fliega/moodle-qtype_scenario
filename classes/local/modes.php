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

/**
 * Simulation and backtracking modes.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class modes {
    /** @var string Investigate a central case, then commit to a solution. */
    public const DIAGNOSTIC = 'diagnostic';

    /** @var string Sequential decision tree. */
    public const WORKFLOW = 'workflow';

    /** @var string Running out of a resource ends the simulation. */
    public const RESOURCE = 'resource';

    /** @var string Conversation with typed and chosen answers. */
    public const DIALOGUE = 'dialogue';

    /** @var string Choices are permanent. */
    public const BACKTRACK_STRICT = 'strict';

    /** @var string Going back costs marks. */
    public const BACKTRACK_PENALIZED = 'penalized';

    /** @var string Going back is free. */
    public const BACKTRACK_FREE = 'free';

    /** @var string[] All simulation modes. */
    public const SCENARIO_MODES = [self::DIAGNOSTIC, self::WORKFLOW, self::RESOURCE, self::DIALOGUE];

    /** @var string[] All backtracking modes. */
    public const BACKTRACK_MODES = [self::BACKTRACK_STRICT, self::BACKTRACK_PENALIZED, self::BACKTRACK_FREE];

    /**
     * Names of the simulation modes.
     *
     * @return array<string, string>
     */
    public static function scenario_menu(): array {
        return self::menu('mode_', self::SCENARIO_MODES);
    }

    /**
     * Names of the backtracking modes.
     *
     * @return array<string, string>
     */
    public static function backtrack_menu(): array {
        return self::menu('backtrack_', self::BACKTRACK_MODES);
    }

    /**
     * Names by value.
     *
     * @param string $prefix Start of the language string names.
     * @param string[] $values Values.
     * @return array<string, string>
     */
    private static function menu(string $prefix, array $values): array {
        $menu = [];
        foreach ($values as $value) {
            $menu[$value] = get_string($prefix . $value, 'qtype_scenario');
        }
        return $menu;
    }
}
