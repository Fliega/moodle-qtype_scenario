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

namespace qtype_scenario\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\transform;
use core_privacy\local\request\writer;
use qtype_scenario\local\modes;

/**
 * Privacy provider. The plugin remembers the settings of the last new question as user preferences.
 *
 * Answers belong to the question engine, which exports and deletes them.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Preferences that hold a number from 0 to 1. */
    private const FRACTIONS = [
        'penalty',
        'backtrackpenalty',
        'repeatpenalty',
        'weightoutcome',
        'weightmilestones',
        'weightefficiency',
    ];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        foreach (['defaultmark', 'scenariomode', 'backtrackmode', 'fatalzero', ...self::FRACTIONS] as $name) {
            $collection->add_user_preference('qtype_scenario_' . $name, 'privacy:preference:' . $name);
        }
        return $collection;
    }

    #[\Override]
    public static function export_user_preferences(int $userid) {
        self::export($userid, 'defaultmark', static fn(string $value): string => $value);
        self::export($userid, 'scenariomode', static fn(string $value): string => modes::scenario_menu()[$value] ?? $value);
        self::export($userid, 'backtrackmode', static fn(string $value): string => modes::backtrack_menu()[$value] ?? $value);
        self::export($userid, 'fatalzero', transform::yesno(...));
        foreach (self::FRACTIONS as $name) {
            self::export($userid, $name, static fn(string $value): string => transform::percentage((float)$value));
        }
    }

    /**
     * Export one preference if the user has it.
     *
     * @param int $userid User id.
     * @param string $name Name without the plugin name.
     * @param callable $format Function that makes the stored value readable.
     */
    private static function export(int $userid, string $name, callable $format): void {
        $value = get_user_preferences('qtype_scenario_' . $name, null, $userid);
        if ($value !== null) {
            $description = get_string('privacy:preference:' . $name, 'qtype_scenario');
            writer::export_user_preference('qtype_scenario', $name, $format($value), $description);
        }
    }
}
