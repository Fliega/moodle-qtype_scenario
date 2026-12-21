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
 * A complete scenario: states, actions, resources and case profiles. Immutable.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class graph {
    /** @var array<string, node> Nodes by key. */
    public readonly array $nodes;

    /** @var array<string, edge> Actions by key, in the order they are offered. */
    public readonly array $edges;

    /** @var array<string, meter> Resources by key. */
    public readonly array $resources;

    /** @var node The state every attempt starts in. */
    public readonly node $start;

    /**
     * Constructor.
     *
     * @param node[] $nodes Nodes, exactly one of type start.
     * @param edge[] $edges Actions.
     * @param meter[] $resources Resources.
     * @param array[] $profiles Case profiles: lists of name and values.
     * @param string[] $optimalpath Keys of the actions of the reference solution.
     * @throws \coding_exception If there is no start node.
     */
    public function __construct(
        array $nodes,
        array $edges,
        array $resources = [],
        /** @var array[] Case profiles: lists of name and values. */
        public readonly array $profiles = [],
        /** @var string[] Keys of the actions of the reference solution. */
        public readonly array $optimalpath = []
    ) {
        $this->nodes = array_column($nodes, null, 'key');
        $this->edges = array_column($edges, null, 'key');
        $this->resources = array_column($resources, null, 'key');
        foreach ($nodes as $node) {
            if ($node->type === node::TYPE_START) {
                $this->start = $node;
                return;
            }
        }
        throw new \coding_exception('A scenario needs a start node.');
    }

    /**
     * Actions that start from a node.
     *
     * @param string $nodekey Node key.
     * @return array<string, edge>
     */
    public function edges_from(string $nodekey): array {
        return array_filter($this->edges, static fn(edge $edge): bool => $edge->from === $nodekey);
    }

    /**
     * All critical actions.
     *
     * @return array<string, edge>
     */
    public function milestones(): array {
        return array_filter($this->edges, static fn(edge $edge): bool => $edge->type === edge::TYPE_MILESTONE);
    }

    /**
     * The definition format of the scenario, as read by {@see definition_parser}.
     *
     * @return array
     */
    public function to_array(): array {
        $export = static fn(node|edge|meter $item): array => $item->to_array();
        return [
            'resources' => array_values(array_map($export, $this->resources)),
            'profiles' => array_map(
                static fn(array $profile): array => ['name' => $profile['name'], 'values' => (object)$profile['values']],
                $this->profiles
            ),
            'nodes' => array_values(array_map($export, $this->nodes)),
            'edges' => array_values(array_map($export, $this->edges)),
            'optimalpath' => $this->optimalpath,
        ];
    }

    /**
     * The definition as JSON.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode(
            $this->to_array(),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }
}
