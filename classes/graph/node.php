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
 * One state of a scenario: the briefing, a decision point or an ending.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class node {
    /** @var string The state every attempt starts in. */
    public const TYPE_START = 'start';

    /** @var string A state with actions to choose from. */
    public const TYPE_DECISION = 'decision';

    /** @var string Best ending. */
    public const TYPE_END_GOOD = 'end_good';

    /** @var string Acceptable ending. */
    public const TYPE_END_PARTIAL = 'end_partial';

    /** @var string Failed ending. */
    public const TYPE_END_FAIL = 'end_fail';

    /** @var string[] All node types. */
    public const TYPES = [
        self::TYPE_START,
        self::TYPE_DECISION,
        self::TYPE_END_GOOD,
        self::TYPE_END_PARTIAL,
        self::TYPE_END_FAIL,
    ];

    /** @var array<string, float> Outcome score of an ending when the author gives none. */
    public const DEFAULT_OUTCOMES = [
        self::TYPE_END_GOOD => 1.0,
        self::TYPE_END_PARTIAL => 0.6,
        self::TYPE_END_FAIL => 0.0,
    ];

    /**
     * Constructor.
     *
     * @param string $key Key, unique in the scenario.
     * @param string $type One of the TYPE constants.
     * @param string $title Short title.
     * @param string $content HTML shown when the state is reached.
     * @param float $outcome Outcome score from 0 to 1, used for endings.
     * @param int $x Horizontal position in the editor.
     * @param int $y Vertical position in the editor.
     */
    public function __construct(
        /** @var string Key, unique in the scenario. */
        public readonly string $key,
        /** @var string One of the TYPE constants. */
        public readonly string $type,
        /** @var string Short title. */
        public readonly string $title,
        /** @var string HTML shown when the state is reached. */
        public readonly string $content = '',
        /** @var float Outcome score from 0 to 1, used for endings. */
        public readonly float $outcome = 0.0,
        /** @var int Horizontal position in the editor. */
        public readonly int $x = 0,
        /** @var int Vertical position in the editor. */
        public readonly int $y = 0
    ) {
    }

    /**
     * Whether the simulation ends here.
     *
     * @return bool
     */
    public function is_terminal(): bool {
        return isset(self::DEFAULT_OUTCOMES[$this->type]);
    }

    /**
     * The definition format of this node.
     *
     * @return array
     */
    public function to_array(): array {
        $data = ['key' => $this->key, 'type' => $this->type, 'title' => $this->title, 'content' => $this->content];
        if ($this->is_terminal()) {
            $data['outcome'] = $this->outcome;
        }
        return $data + ['x' => $this->x, 'y' => $this->y];
    }
}
