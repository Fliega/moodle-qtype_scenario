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
 * Backup of scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the settings, states and actions of a scenario to question backups.
 *
 * States come before the settings and the actions, so that a restore can map the start state and the ends of each
 * action as soon as it reads them.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_qtype_scenario_plugin extends backup_qtype_plugin {
    /** @var string[] Columns of the states table in the backup, in table order. */
    public const NODE_FIELDS = ['nodekey', 'nodetype', 'title', 'content', 'outcomefraction', 'posx', 'posy', 'sortorder'];

    /** @var string[] Columns of the actions table in the backup, in table order. */
    public const EDGE_FIELDS = [
        'edgekey', 'fromnodeid', 'tonodeid', 'actionlabel', 'edgetype', 'resourcecost', 'stateeffects', 'conditions',
        'answerpattern', 'penalty', 'feedback', 'sortorder',
    ];

    /** @var string[] Columns of the settings table in the backup, in table order. */
    public const OPTION_FIELDS = [
        'scenariomode', 'backtrackmode', 'backtrackpenalty', 'repeatpenalty', 'fatalzero', 'startnodeid', 'resourceconfig',
        'gradingweights', 'profiles', 'optimalpath',
    ];

    /**
     * Structure of the scenario data in the backup.
     *
     * @return backup_plugin_element
     */
    protected function define_question_plugin_structure() {
        $plugin = $this->get_plugin_element(null, '../../qtype', 'scenario');
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        $nodes = new backup_nested_element('scenarionodes');
        $node = new backup_nested_element('scenarionode', ['id'], self::NODE_FIELDS);
        $edges = new backup_nested_element('scenarioedges');
        $edge = new backup_nested_element('scenarioedge', ['id'], self::EDGE_FIELDS);
        $options = new backup_nested_element('scenario', ['id'], self::OPTION_FIELDS);

        $wrapper->add_child($nodes);
        $nodes->add_child($node);
        $wrapper->add_child($edges);
        $edges->add_child($edge);
        $wrapper->add_child($options);

        $node->set_source_table('qtype_scenario_nodes', ['questionid' => backup::VAR_PARENTID], 'sortorder ASC, id ASC');
        $edge->set_source_table('qtype_scenario_edges', ['questionid' => backup::VAR_PARENTID], 'sortorder ASC, id ASC');
        $options->set_source_table('qtype_scenario_options', ['questionid' => backup::VAR_PARENTID]);

        return $plugin;
    }

    /**
     * File areas of the question type and the mapping their item ids use.
     *
     * @return array
     */
    public static function get_qtype_fileareas() {
        return ['casemedia' => 'question_created'];
    }
}
