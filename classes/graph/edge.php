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
 * An action that leads from one state to another.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class edge {
    /** @var string Ordinary action. */
    public const TYPE_NORMAL = 'normal';

    /** @var string Critical action that should be taken. */
    public const TYPE_MILESTONE = 'milestone';

    /** @var string Harmful action. */
    public const TYPE_HARM = 'harm';

    /** @var string Catastrophic action that ends the simulation. */
    public const TYPE_FATAL = 'fatal';

    /** @var string[] All action types. */
    public const TYPES = [self::TYPE_NORMAL, self::TYPE_MILESTONE, self::TYPE_HARM, self::TYPE_FATAL];

    /** @var string[] Comparison operators allowed in conditions. */
    public const OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte'];

    /**
     * Constructor.
     *
     * @param string $key Key, unique in the scenario. Attempts refer to it.
     * @param string $from Key of the node the action starts from.
     * @param string $to Key of the node the action leads to.
     * @param string $label Text of the action.
     * @param string $type One of the TYPE constants.
     * @param float[] $costs Cost per resource key.
     * @param array $effects State changes: 'set' and 'add', each a map from variable to value.
     * @param array[] $conditions Conditions that must all hold: lists of var, op and value.
     * @param float $penalty Penalty deducted from the grade, 0 to 1.
     * @param string $feedback HTML shown after the action.
     * @param string $pattern Typed answers that trigger the action; empty for an ordinary choice.
     */
    public function __construct(
        /** @var string Key, unique in the scenario. */
        public readonly string $key,
        /** @var string Key of the node the action starts from. */
        public readonly string $from,
        /** @var string Key of the node the action leads to. */
        public readonly string $to,
        /** @var string Text of the action. */
        public readonly string $label,
        /** @var string One of the TYPE constants. */
        public readonly string $type = self::TYPE_NORMAL,
        /** @var array<string, float> Cost per resource key. */
        public readonly array $costs = [],
        /** @var array State changes: 'set' and 'add'. */
        public readonly array $effects = [],
        /** @var array[] Conditions that must all hold. */
        public readonly array $conditions = [],
        /** @var float Penalty deducted from the grade, 0 to 1. */
        public readonly float $penalty = 0.0,
        /** @var string HTML shown after the action. */
        public readonly string $feedback = '',
        /** @var string Typed answers that trigger the action. */
        public readonly string $pattern = ''
    ) {
    }

    /**
     * Whether the student has to type a text to trigger the action.
     *
     * @return bool
     */
    public function is_typed(): bool {
        return $this->pattern !== '';
    }

    /**
     * Whether a typed text triggers the action.
     *
     * Alternatives are separated by |, * stands for any text; case and extra spaces are ignored.
     *
     * @param string $text Typed text.
     * @return bool
     */
    public function matches_text(string $text): bool {
        $text = self::normalise($text);
        if (!$this->is_typed() || $text === '') {
            return false;
        }
        foreach (explode('|', $this->pattern) as $alternative) {
            $parts = array_map(
                static fn(string $part): string => preg_quote($part, '/'),
                explode('*', self::normalise($alternative))
            );
            if ($parts !== [''] && preg_match('/^' . implode('.*', $parts) . '$/us', $text) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether all conditions hold for the given variables. A variable that was never set counts as 0.
     *
     * @param array $vars State variables.
     * @return bool
     */
    public function is_available(array $vars): bool {
        foreach ($this->conditions as $condition) {
            if (!self::compare($vars[$condition['var']] ?? 0, $condition['op'], $condition['value'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Whether the conditions can hold at some point. A variable that no action changes always counts as 0.
     *
     * @param array $changed Names of the variables that actions change, as array keys.
     * @return bool False if the action can never be taken.
     */
    public function is_possible(array $changed): bool {
        foreach ($this->conditions as $condition) {
            if (!isset($changed[$condition['var']]) && !self::compare(0, $condition['op'], $condition['value'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * A text that triggers the action, standing for what a student would write.
     *
     * @return string Empty for an ordinary choice.
     */
    public function sample_text(): string {
        foreach (explode('|', $this->pattern) as $alternative) {
            foreach (['', '...'] as $filler) {
                $text = trim(str_replace('*', $filler, $alternative));
                if ($this->matches_text($text)) {
                    return $text;
                }
            }
        }
        return '';
    }

    /**
     * Apply the state changes of the action.
     *
     * @param array $vars State variables.
     * @return array<string, int|float|string> New state variables.
     */
    public function apply_effects(array $vars): array {
        foreach ($this->effects['set'] ?? [] as $name => $value) {
            $vars[$name] = $value;
        }
        foreach ($this->effects['add'] ?? [] as $name => $value) {
            $current = $vars[$name] ?? 0;
            $vars[$name] = (is_numeric($current) ? $current + 0 : 0) + $value;
        }
        return $vars;
    }

    /**
     * The definition format of this action.
     *
     * @return array
     */
    public function to_array(): array {
        return [
            'key' => $this->key,
            'from' => $this->from,
            'to' => $this->to,
            'label' => $this->label,
            'type' => $this->type,
            'costs' => (object)$this->costs,
            'effects' => (object)array_map(static fn(array $changes): object => (object)$changes, $this->effects),
            'conditions' => $this->conditions,
            'penalty' => $this->penalty,
            'feedback' => $this->feedback,
            'pattern' => $this->pattern,
        ];
    }

    /**
     * Compare a variable with a value.
     *
     * @param int|float|string $left Value of the variable.
     * @param string $operator One of OPERATORS.
     * @param int|float|string $right Value to compare with.
     * @return bool
     */
    private static function compare(int|float|string $left, string $operator, int|float|string $right): bool {
        if (is_numeric($left) && is_numeric($right)) {
            $order = (float)$left <=> (float)$right;
        } else {
            $order = strcmp((string)$left, (string)$right);
        }
        return match ($operator) {
            'eq' => $order === 0,
            'neq' => $order !== 0,
            'gt' => $order > 0,
            'gte' => $order >= 0,
            'lt' => $order < 0,
            'lte' => $order <= 0,
            default => false,
        };
    }

    /**
     * Lower case text without surrounding or repeated spaces.
     *
     * @param string $text Text.
     * @return string
     */
    private static function normalise(string $text): string {
        return \core_text::strtolower(trim((string)preg_replace('/\s+/u', ' ', $text)));
    }
}
