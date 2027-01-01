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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

/**
 * Steps for scenario questions.
 *
 * @package    qtype_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_qtype_scenario extends behat_base {
    /**
     * End the session of the person, as a timeout does, while the page stays open.
     *
     * @When the session behind the scenario ends
     * @return void
     */
    public function the_session_behind_the_scenario_ends(): void {
        global $CFG;
        $this->getSession()->setCookie('MoodleSession' . $CFG->sessioncookie, null);
    }

    /**
     * The next request reaches the server, but its answer gets lost, as when a phone changes the network.
     *
     * @Given the answer to the next action in the scenario gets lost
     * @return void
     */
    public function the_answer_to_the_next_action_gets_lost(): void {
        $this->execute_script("
            const send = window.fetch;
            window.fetch = async(address, options) => {
                if (!String(address).includes('qtype_scenario_submit_step')) {
                    return send(address, options);
                }
                window.fetch = send;
                await send(address, options);
                throw new TypeError('Failed to fetch');
            };
        ");
    }
}
