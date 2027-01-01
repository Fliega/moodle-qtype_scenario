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
 * Requests of the player and the editing form.
 *
 * The module core/ajax leads to the login page when the session has ended, and everything typed on the page is lost. It also
 * waits for ever for a server that does not answer. Here the request fails with a message, and the page stays open.
 *
 * @module     qtype_scenario/request
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Config from 'core/config';
import Notification from 'core/notification';
import Prefetch from 'core/prefetch';
import {getString} from 'core/str';

/** Longest wait for a reply, in milliseconds. A busy server may need some seconds for the check of a large scenario. */
const TIMEOUT = 60000;

/** @type {Promise<string>} Loaded with the page: when the text is needed, there may be no connection. */
const noanswer = getString('noanswer', 'qtype_scenario').catch(() => '');

/** @type {Promise<string>} Title of the message, loaded with the page too. */
const title = getString('error', 'moodle').catch(() => '');

Prefetch.prefetchTemplate('core/local/modal/alert');

/**
 * Call a web service.
 *
 * @param {string} methodname
 * @param {Object} args
 * @returns {Promise<Object>} fails with the reason the server gave, or with a plain message if there was no proper reply
 */
export const request = async(methodname, args) => {
    let result = null;
    try {
        const response = await fetch(Config.wwwroot + '/lib/ajax/service.php?sesskey=' + Config.sesskey + '&info=' + methodname, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify([{index: 0, methodname, args}]),
            signal: AbortSignal.timeout(TIMEOUT),
        });
        const reply = response.ok ? await response.json() : null;
        result = Array.isArray(reply) ? reply[0] : reply;
    } catch (e) {
        // No connection, no reply in time, or an error page: the same advice for all of them.
        result = null;
    }
    if (!result) {
        throw new Error(await noanswer);
    }
    if (result.error) {
        throw result.exception ?? (result.errorcode ? result : new Error(await noanswer));
    }
    return result.data;
};

/**
 * Show why a request failed, in words for a reader and without a stack trace.
 *
 * @param {Error|Object} error
 * @returns {Promise}
 */
export const showError = async(error) => Notification.alert(await title, error?.message || await noanswer);
