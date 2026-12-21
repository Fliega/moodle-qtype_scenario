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
 * Turns a scenario definition (JSON) into a graph and reports what is wrong with it.
 *
 * Checks the structure only: types, keys, ranges and references.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class definition_parser {
    /** @var int Largest number of nodes. */
    public const MAX_NODES = 200;

    /** @var int Largest number of actions. */
    public const MAX_EDGES = 1000;

    /** @var int Largest size of a definition in bytes. */
    public const MAX_BYTES = 2097152;

    /** @var string[] Problems found, ready to show. */
    private array $errors = [];

    /** @var graph|null The graph, if there are no problems. */
    private ?graph $graph = null;

    /**
     * Constructor.
     *
     * @param string $json Scenario definition.
     */
    public function __construct(string $json) {
        $data = strlen($json) > self::MAX_BYTES ? null : json_decode($json, true, 32);
        if (!is_array($data)) {
            $this->add_error('errorjson');
            return;
        }
        $this->read($data);
    }

    /**
     * Problems found, ready to show.
     *
     * @return string[]
     */
    public function get_errors(): array {
        return $this->errors;
    }

    /**
     * The graph.
     *
     * @return graph|null Null if there are problems.
     */
    public function get_graph(): ?graph {
        return $this->graph;
    }

    /**
     * Read the whole definition.
     *
     * @param array $data Decoded definition.
     */
    private function read(array $data): void {
        $resources = $this->read_list($data, 'resources', $this->read_resource(...));
        $nodes = $this->read_list($data, 'nodes', $this->read_node(...));
        $edges = $this->read_list($data, 'edges', $this->read_edge(...));
        $profiles = $this->read_profiles($data);
        $optimalpath = array_map(self::text(...), array_values($this->sublist($data, 'optimalpath')));

        if (count($nodes) > self::MAX_NODES || count($edges) > self::MAX_EDGES) {
            $this->add_error('errortoolarge', (object)['nodes' => self::MAX_NODES, 'edges' => self::MAX_EDGES]);
        }
        $starts = array_filter($nodes, static fn(node $node): bool => $node->type === node::TYPE_START);
        if (count($starts) !== 1) {
            $this->add_error('errorstartnode');
        }
        if (!array_filter($nodes, static fn(node $node): bool => $node->is_terminal())) {
            $this->add_error('errornoending');
        }
        $this->check_references($nodes, $edges, $resources);
        $this->check_optimal_path($edges, $optimalpath, $starts ? reset($starts)->key : '');

        if (!$this->errors) {
            $this->graph = new graph($nodes, $edges, $resources, $profiles, $optimalpath);
        }
    }

    /**
     * Read a list of items that have unique keys.
     *
     * @param array $data Decoded definition.
     * @param string $name Name of the list.
     * @param callable $reader Function that turns an array and its key into an object.
     * @return array Objects by key.
     */
    private function read_list(array $data, string $name, callable $reader): array {
        $items = [];
        foreach (array_values($this->sublist($data, $name)) as $index => $row) {
            $key = is_array($row) ? self::text($row['key'] ?? '') : '';
            if (!preg_match('/^[A-Za-z0-9_-]{1,50}$/', $key)) {
                $this->add_error('errorkey', (object)['list' => $name, 'number' => $index + 1]);
                continue;
            }
            if (isset($items[$key])) {
                $this->add_error('errorduplicatekey', (object)['list' => $name, 'key' => $key]);
                continue;
            }
            $items[$key] = $reader($row, $key);
        }
        return $items;
    }

    /**
     * Read a resource.
     *
     * @param array $row Decoded resource.
     * @param string $key Its key.
     * @return meter
     */
    private function read_resource(array $row, string $key): meter {
        $limit = $this->number($row, 'limit', 0, $key);
        $optimal = $this->number($row, 'optimal', 0, $key);
        if ($limit <= 0 || $optimal < 0 || $optimal > $limit) {
            $this->add_error('errorresourcelimit', $key);
        }
        $backtrackcost = $this->number($row, 'backtrackcost', 0, $key);
        if ($backtrackcost < 0) {
            $this->add_error('errorbacktrackcost', $key);
        }
        return new meter(
            $key,
            $this->label($row, 'label', $key),
            \core_text::substr(self::text($row['unit'] ?? ''), 0, 20),
            $this->choice($row, 'kind', meter::KINDS, meter::KIND_POOL, $key),
            $limit,
            $optimal,
            $backtrackcost
        );
    }

    /**
     * Read a node.
     *
     * @param array $row Decoded node.
     * @param string $key Its key.
     * @return node
     */
    private function read_node(array $row, string $key): node {
        $type = $this->choice($row, 'type', node::TYPES, node::TYPE_DECISION, $key);
        return new node(
            $key,
            $type,
            $this->label($row, 'title', $key),
            self::text($row['content'] ?? ''),
            $this->fraction($row, 'outcome', node::DEFAULT_OUTCOMES[$type] ?? 0.0, $key),
            (int)$this->number($row, 'x', 0, $key),
            (int)$this->number($row, 'y', 0, $key)
        );
    }

    /**
     * Read an action.
     *
     * @param array $row Decoded action.
     * @param string $key Its key.
     * @return edge
     */
    private function read_edge(array $row, string $key): edge {
        $costs = [];
        $costrow = $this->sublist($row, 'costs');
        foreach (array_keys($costrow) as $resource) {
            $costs[(string)$resource] = $this->number($costrow, $resource, 0, $key);
        }
        $pattern = trim(self::text($row['pattern'] ?? ''));
        if (\core_text::strlen($pattern) > 255) {
            $this->add_error('errorpattern', $key);
        }
        return new edge(
            $key,
            self::text($row['from'] ?? ''),
            self::text($row['to'] ?? ''),
            $this->label($row, 'label', $key),
            $this->choice($row, 'type', edge::TYPES, edge::TYPE_NORMAL, $key),
            $costs,
            $this->read_effects($row, $key),
            $this->read_conditions($row, $key),
            $this->fraction($row, 'penalty', 0.0, $key),
            self::text($row['feedback'] ?? ''),
            $pattern
        );
    }

    /**
     * Read the state changes of an action.
     *
     * @param array $row Decoded action.
     * @param string $key Key of the action.
     * @return array
     */
    private function read_effects(array $row, string $key): array {
        $effects = [];
        $source = $this->sublist($row, 'effects');
        foreach ($this->sublist($source, 'set') as $name => $value) {
            if (!self::is_variable((string)$name) || !is_scalar($value)) {
                $this->add_error('erroreffect', $key);
                continue;
            }
            $effects['set'][$name] = self::value($value);
        }
        foreach ($this->sublist($source, 'add') as $name => $value) {
            if (!self::is_variable((string)$name) || !is_numeric($value)) {
                $this->add_error('erroreffect', $key);
                continue;
            }
            $effects['add'][$name] = $value + 0;
        }
        return $effects;
    }

    /**
     * Read the conditions of an action.
     *
     * @param array $row Decoded action.
     * @param string $key Key of the action.
     * @return array[]
     */
    private function read_conditions(array $row, string $key): array {
        $conditions = [];
        foreach (array_values($this->sublist($row, 'conditions')) as $condition) {
            $valid = is_array($condition)
                && self::is_variable(self::text($condition['var'] ?? ''))
                && in_array($condition['op'] ?? '', edge::OPERATORS, true)
                && is_scalar($condition['value'] ?? null);
            if (!$valid) {
                $this->add_error('errorcondition', $key);
                continue;
            }
            $conditions[] = [
                'var' => $condition['var'],
                'op' => $condition['op'],
                'value' => self::value($condition['value']),
            ];
        }
        return $conditions;
    }

    /**
     * Read the case profiles. Every profile must fill in the same placeholders.
     *
     * @param array $data Decoded definition.
     * @return array[]
     */
    private function read_profiles(array $data): array {
        $profiles = [];
        $names = null;
        foreach (array_values($this->sublist($data, 'profiles')) as $index => $row) {
            $row = is_array($row) ? $row : [];
            $values = $this->sublist($row, 'values');
            $found = array_map('strval', array_keys($values));
            sort($found);
            $names ??= $found;
            $valid = $found === $names
                && array_filter($found, self::is_variable(...)) === $found
                && array_filter($values, 'is_scalar') === $values;
            if (!$valid) {
                $this->add_error('errorprofile', $index + 1);
                continue;
            }
            $profiles[] = [
                'name' => self::text($row['name'] ?? '') ?: (string)($index + 1),
                'values' => array_map(self::text(...), $values),
            ];
        }
        return $profiles;
    }

    /**
     * Check that actions refer to existing nodes and resources.
     *
     * @param node[] $nodes Nodes.
     * @param edge[] $edges Actions.
     * @param meter[] $resources Resources.
     */
    private function check_references(array $nodes, array $edges, array $resources): void {
        foreach ($edges as $edge) {
            if (!isset($nodes[$edge->from], $nodes[$edge->to])) {
                $this->add_error('erroredgenode', $edge->key);
            } else if ($nodes[$edge->from]->is_terminal()) {
                $this->add_error('erroredgefromending', $edge->key);
            }
            if (array_diff_key($edge->costs, $resources)) {
                $this->add_error('erroredgeresource', $edge->key);
            }
        }
    }

    /**
     * Check that the reference solution is a connected path from the start.
     *
     * @param edge[] $edges Actions.
     * @param string[] $path Keys of the actions.
     * @param string $position Key of the start node.
     */
    private function check_optimal_path(array $edges, array $path, string $position): void {
        foreach ($path as $key) {
            if (!isset($edges[$key]) || $edges[$key]->from !== $position) {
                $this->add_error('erroroptimalpath', $key);
                return;
            }
            $position = $edges[$key]->to;
        }
    }

    /**
     * A nested list or map; anything else counts as a problem.
     *
     * @param array $data Data to read from.
     * @param string $name Name of the entry.
     * @return array
     */
    private function sublist(array $data, string $name): array {
        $value = $data[$name] ?? [];
        if (!is_array($value)) {
            $this->add_error('errorlist', $name);
            return [];
        }
        return $value;
    }

    /**
     * A required short text of up to 255 characters.
     *
     * @param array $row Data to read from.
     * @param string $name Name of the entry.
     * @param string $key Key of the item, for the message.
     * @return string
     */
    private function label(array $row, string $name, string $key): string {
        $text = trim(self::text($row[$name] ?? ''));
        if ($text === '' || \core_text::strlen($text) > 255) {
            $this->add_error('errorlabel', (object)['key' => $key, 'field' => $name]);
        }
        return $text;
    }

    /**
     * A finite number.
     *
     * @param array $row Data to read from.
     * @param string|int $name Name of the entry.
     * @param float|int $default Value when missing.
     * @param string $key Key of the item, for the message.
     * @return float
     */
    private function number(array $row, string|int $name, float|int $default, string $key): float {
        $value = $row[$name] ?? $default;
        if (!is_numeric($value) || abs((float)$value) > 1.0e9) {
            $this->add_error('errornumber', (object)['key' => $key, 'field' => $name]);
            return (float)$default;
        }
        return (float)$value;
    }

    /**
     * A number from 0 to 1.
     *
     * @param array $row Data to read from.
     * @param string $name Name of the entry.
     * @param float $default Value when missing.
     * @param string $key Key of the item, for the message.
     * @return float
     */
    private function fraction(array $row, string $name, float $default, string $key): float {
        $value = $this->number($row, $name, $default, $key);
        if ($value < 0 || $value > 1) {
            $this->add_error('errorfraction', (object)['key' => $key, 'field' => $name]);
        }
        return $value;
    }

    /**
     * One of a list of allowed values.
     *
     * @param array $row Data to read from.
     * @param string $name Name of the entry.
     * @param string[] $allowed Allowed values.
     * @param string $default Value when missing.
     * @param string $key Key of the item, for the message.
     * @return string
     */
    private function choice(array $row, string $name, array $allowed, string $default, string $key): string {
        $value = $row[$name] ?? $default;
        if (!in_array($value, $allowed, true)) {
            $this->add_error('errorchoice', (object)['key' => $key, 'field' => $name]);
            return $default;
        }
        return $value;
    }

    /**
     * Record a problem.
     *
     * @param string $identifier Language string.
     * @param mixed $a Data for the language string.
     */
    private function add_error(string $identifier, mixed $a = null): void {
        if (is_object($a)) {
            $a = (object)array_map(static fn($value): string => s((string)$value), (array)$a);
        } else if ($a !== null) {
            $a = s((string)$a);
        }
        $this->errors[] = get_string($identifier, 'qtype_scenario', $a);
    }

    /**
     * Text of a scalar, empty for anything else.
     *
     * @param mixed $value Value.
     * @return string
     */
    private static function text(mixed $value): string {
        return is_scalar($value) ? (string)$value : '';
    }

    /**
     * Value of a state variable. Booleans become 1 and 0.
     *
     * @param bool|int|float|string $value Value.
     * @return int|float|string
     */
    private static function value(bool|int|float|string $value): int|float|string {
        return is_bool($value) ? (int)$value : $value;
    }

    /**
     * Whether a text can be the name of a variable or placeholder.
     *
     * @param string $name Name.
     * @return bool
     */
    private static function is_variable(string $name): bool {
        return preg_match('/^[A-Za-z][A-Za-z0-9_]{0,49}$/', $name) === 1;
    }
}
