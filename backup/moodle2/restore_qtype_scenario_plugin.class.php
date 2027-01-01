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

/**
 * Restore of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Restores the settings, states and actions of a scenario.
 *
 * Attempts refer to actions by key, not by id, so their responses need no recoding.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_qtype_scenario_plugin extends restore_qtype_plugin {
    /**
     * Paths of the scenario data in the backup.
     *
     * @return restore_path_element[]
     */
    protected function define_question_plugin_structure() {
        return [
            new restore_path_element('scenarionode', $this->get_pathfor('/scenarionodes/scenarionode')),
            new restore_path_element('scenarioedge', $this->get_pathfor('/scenarioedges/scenarioedge')),
            new restore_path_element('scenario', $this->get_pathfor('/scenario')),
        ];
    }

    /**
     * Restore a state.
     *
     * @param array $data Data from the backup.
     */
    public function process_scenarionode($data): void {
        global $DB;
        $data = (object)$data;
        if (!$this->is_question_created()) {
            return;
        }
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('question');
        if ($DB->record_exists('qtype_scenario_nodes', ['questionid' => $data->questionid, 'nodekey' => $data->nodekey])) {
            // Only an edited backup has a key twice. The first one counts.
            return;
        }
        $this->set_mapping('qtype_scenario_nodes', $oldid, $DB->insert_record('qtype_scenario_nodes', $data));
    }

    /**
     * Restore an action.
     *
     * @param array $data Data from the backup.
     */
    public function process_scenarioedge($data): void {
        global $DB;
        $data = (object)$data;
        if (!$this->is_question_created()) {
            return;
        }
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('question');
        $data->fromnodeid = $this->get_mappingid('qtype_scenario_nodes', $data->fromnodeid);
        $data->tonodeid = $this->get_mappingid('qtype_scenario_nodes', $data->tonodeid);
        $exists = $DB->record_exists('qtype_scenario_edges', ['questionid' => $data->questionid, 'edgekey' => $data->edgekey]);
        if ($exists || !$data->fromnodeid || !$data->tonodeid) {
            // An action of an edited backup that is there twice, or leads to a state that is not in the backup.
            return;
        }
        $this->set_mapping('qtype_scenario_edges', $oldid, $DB->insert_record('qtype_scenario_edges', $data));
    }

    /**
     * Restore the settings.
     *
     * @param array $data Data from the backup.
     */
    public function process_scenario($data): void {
        global $DB;
        $data = (object)$data;
        if (!$this->is_question_created()) {
            return;
        }
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('question');
        $data->startnodeid = $this->get_mappingid('qtype_scenario_nodes', $data->startnodeid);
        if (!$DB->record_exists('qtype_scenario_options', ['questionid' => $data->questionid])) {
            $this->set_mapping('qtype_scenario_options', $oldid, $DB->insert_record('qtype_scenario_options', $data));
        }
    }

    /**
     * Texts that can contain links to decode.
     *
     * @return restore_decode_content[]
     */
    public static function define_decode_contents() {
        return [
            new restore_decode_content('qtype_scenario_nodes', ['content'], 'qtype_scenario_nodes'),
            new restore_decode_content('qtype_scenario_edges', ['feedback'], 'qtype_scenario_edges'),
        ];
    }

    #[\Override]
    public static function convert_backup_to_questiondata(array $backupdata): \stdClass {
        $questiondata = parent::convert_backup_to_questiondata($backupdata);
        $data = $backupdata['plugin_qtype_scenario_question'] ?? [];
        $questiondata->options = (object)($data['scenario'][0] ?? []);
        $questiondata->options->nodes = array_map(
            static fn(array $node): \stdClass => (object)$node,
            $data['scenarionodes']['scenarionode'] ?? []
        );
        $questiondata->options->edges = array_map(
            static fn(array $edge): \stdClass => (object)$edge,
            $data['scenarioedges']['scenarioedge'] ?? []
        );
        \qtype_scenario\graph\storage::add_node_keys($questiondata->options->nodes, $questiondata->options->edges);
        return $questiondata;
    }

    #[\Override]
    protected function define_excluded_identity_hash_fields(): array {
        return [
            '/options/startnodeid',
            '/options/nodes/id',
            '/options/nodes/questionid',
            '/options/edges/id',
            '/options/edges/questionid',
            '/options/edges/fromnodeid',
            '/options/edges/tonodeid',
        ];
    }

    /**
     * Whether this restore creates the current question, rather than mapping it to one that exists.
     *
     * @return bool
     */
    private function is_question_created(): bool {
        return (bool)$this->get_mappingid('question_created', $this->get_old_parentid('question'));
    }
}
