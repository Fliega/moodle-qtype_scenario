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
 * Reads and writes the nodes and actions of a question.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class storage {
    /**
     * Replace the nodes and actions of a question.
     *
     * @param int $questionid Question id.
     * @param graph $graph Scenario.
     * @return int Id of the start node.
     */
    public static function save(int $questionid, graph $graph): int {
        global $DB;
        self::delete($questionid);

        $ids = [];
        foreach (array_values($graph->nodes) as $order => $node) {
            $ids[$node->key] = $DB->insert_record('qtype_scenario_nodes', (object)[
                'questionid' => $questionid,
                'nodekey' => $node->key,
                'nodetype' => $node->type,
                'title' => $node->title,
                'content' => $node->content,
                'outcomefraction' => $node->outcome,
                'posx' => $node->x,
                'posy' => $node->y,
                'sortorder' => $order,
            ]);
        }
        foreach (array_values($graph->edges) as $order => $edge) {
            $DB->insert_record('qtype_scenario_edges', (object)[
                'questionid' => $questionid,
                'edgekey' => $edge->key,
                'fromnodeid' => $ids[$edge->from],
                'tonodeid' => $ids[$edge->to],
                'actionlabel' => $edge->label,
                'edgetype' => $edge->type,
                'resourcecost' => self::encode($edge->costs),
                'stateeffects' => self::encode($edge->effects),
                'conditions' => self::encode($edge->conditions),
                'answerpattern' => $edge->pattern,
                'penalty' => $edge->penalty,
                'feedback' => $edge->feedback,
                'sortorder' => $order,
            ]);
        }
        return $ids[$graph->start->key];
    }

    /**
     * Delete the nodes and actions of a question.
     *
     * @param int $questionid Question id.
     */
    public static function delete(int $questionid): void {
        global $DB;
        $DB->delete_records('qtype_scenario_edges', ['questionid' => $questionid]);
        $DB->delete_records('qtype_scenario_nodes', ['questionid' => $questionid]);
    }

    /**
     * Build the graph from database records.
     *
     * @param \stdClass $options Record of the options table.
     * @param \stdClass[] $noderecords Records of the nodes table.
     * @param \stdClass[] $edgerecords Records of the edges table.
     * @return graph
     */
    public static function build(\stdClass $options, array $noderecords, array $edgerecords): graph {
        $nodes = [];
        $keys = [];
        foreach ($noderecords as $record) {
            $keys[$record->id] = $record->nodekey;
            $nodes[] = new node(
                $record->nodekey,
                $record->nodetype,
                $record->title,
                (string)$record->content,
                (float)$record->outcomefraction,
                (int)$record->posx,
                (int)$record->posy
            );
        }
        $edges = [];
        foreach ($edgerecords as $record) {
            $edges[] = new edge(
                $record->edgekey,
                $keys[$record->fromnodeid],
                $keys[$record->tonodeid],
                $record->actionlabel,
                $record->edgetype,
                array_map('floatval', self::decode($record->resourcecost)),
                self::decode($record->stateeffects),
                self::decode($record->conditions),
                (float)$record->penalty,
                (string)$record->feedback,
                (string)$record->answerpattern
            );
        }
        $resources = array_map(static fn(array $row): meter => new meter(
            $row['key'],
            $row['label'],
            $row['unit'],
            $row['kind'],
            (float)$row['limit'],
            (float)$row['optimal'],
            (float)($row['backtrackcost'] ?? 0)
        ), self::decode($options->resourceconfig));
        return new graph($nodes, $edges, $resources, self::decode($options->profiles), self::decode($options->optimalpath));
    }

    /**
     * Add the keys of the states each action leads from and to. Restore compares questions by them, because ids differ.
     *
     * @param \stdClass[] $nodes Records of the states.
     * @param \stdClass[] $edges Records of the actions, changed in place.
     */
    public static function add_node_keys(array $nodes, array $edges): void {
        $keys = [];
        foreach ($nodes as $node) {
            $keys[$node->id] = $node->nodekey;
        }
        foreach ($edges as $edge) {
            $edge->fromnodekey = $keys[$edge->fromnodeid] ?? '';
            $edge->tonodekey = $keys[$edge->tonodeid] ?? '';
        }
    }

    /**
     * Encode data for a text field.
     *
     * @param array $data Data.
     * @return string
     */
    public static function encode(array $data): string {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * Decode a text field.
     *
     * @param string|null $json Stored text.
     * @return array
     */
    public static function decode(?string $json): array {
        $data = json_decode((string)$json, true);
        return is_array($data) ? $data : [];
    }
}
