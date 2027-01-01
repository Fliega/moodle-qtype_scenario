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
 * Plays a scenario question: sends each action to the step service and shows only what the server returns.
 *
 * The page never holds states the student has not reached. After an action the current state moves to the case log and
 * the new state, the meters and the controls are drawn with the same templates the server used. The sequence check of
 * the question is kept in step, so the quiz accepts the page when it is submitted.
 *
 * @module     qtype_scenario/student_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import Prefetch from 'core/prefetch';
import Templates from 'core/templates';
import {getString} from 'core/str';
import {request, showError} from 'qtype_scenario/request';

/** Errors after which only a reload shows the true state. */
const RELOAD_ERRORS = ['outofdate', 'actionnotpossible', 'attemptclosed'];

/** Templates drawn after an action. */
const TEMPLATES = ['qtype_scenario/entry', 'qtype_scenario/controls', 'qtype_scenario/meters'];

/** Highest number key that takes an action. */
const HOTKEYS = 9;

const region = (root, name) => root.querySelector(`[data-qscn-region="${name}"]`);

/**
 * The hidden sequence check field of the question.
 *
 * @param {HTMLElement} root Root element of the scenario.
 * @returns {HTMLInputElement|null}
 */
const sequenceField = (root) => {
    const name = root.dataset.qscnSequencefield;
    return document.querySelector(`input[name="${CSS.escape(name)}"]`);
};

/**
 * Data of the entry template for the state the step service returned.
 *
 * @param {Object} state Result of the step service.
 * @returns {Object}
 */
const entryContext = (state) => ({
    number: state.stepcount,
    hasaction: state.stepcount > 0,
    actionlabel: state.lastaction.label,
    text: state.lastaction.text,
    feedback: state.lastaction.feedback,
    title: state.state.title,
    content: state.state.content,
    current: true,
});

/**
 * Data of the controls template, as qtype_scenario\output\player::controls() builds it on the server.
 *
 * @param {HTMLElement} root Root element of the scenario.
 * @param {Object} state Result of the step service.
 * @returns {Object}
 */
const controlsContext = (root, state) => {
    const running = state.status === 'running';
    return {
        uniqid: root.id,
        interactive: true,
        actions: running ? state.actions.map((action, index) => ({
            key: action.key,
            label: action.label,
            number: index + 1,
            hotkey: index < HOTKEYS,
        })) : [],
        acceptstext: running && state.acceptstext,
        canundo: state.canundo,
        penalized: root.dataset.qscnPenalized === '1',
        ended: !running,
        message: state.message,
    };
};

/**
 * Replace the content of a region with a rendered template.
 *
 * @param {HTMLElement} target Region.
 * @param {string} template Template name.
 * @param {Object} context Template data.
 * @returns {Promise}
 */
const draw = async(target, template, context) => {
    const {html, js} = await Templates.renderForPromise(template, context);
    Templates.replaceNodeContents(target, html, js);
};

/**
 * Show the state the step service returned.
 *
 * @param {HTMLElement} root Root element of the scenario.
 * @param {string} action take, text or undo.
 * @param {Object} state Result of the step service.
 */
const show = async(root, action, state) => {
    const log = region(root, 'log');
    const current = region(root, 'current');
    const previous = current.querySelector('.qscn-entry');

    if (action === 'undo') {
        log.lastElementChild?.remove();
    } else if (previous) {
        previous.classList.remove('qscn-entry-current');
        const item = document.createElement('li');
        item.append(previous);
        log.append(item);
    }
    region(root, 'logcount').textContent = String(log.children.length);

    await draw(current, 'qtype_scenario/entry', entryContext(state));
    await draw(region(root, 'controls'), 'qtype_scenario/controls', controlsContext(root, state));
    const meters = region(root, 'meters');
    if (meters) {
        await draw(meters, 'qtype_scenario/meters', {meters: state.meters});
    }

    const announcement = action === 'undo'
        ? await getString('announceundo', 'qtype_scenario', state.state.title)
        : await getString('announcestep', 'qtype_scenario', {action: state.lastaction.label, state: state.state.title});
    region(root, 'live').textContent = [announcement, state.message, ...state.meters.map((m) => `${m.label}: ${m.text}`)]
        .filter((part) => part !== '')
        .join(' ');
    current.querySelector('.qscn-entry-title')?.focus();
};

/**
 * Send an action to the step service.
 *
 * @param {HTMLElement} root Root element of the scenario.
 * @param {string} action take, text or undo.
 * @param {Object} extra edgekey or text.
 */
const act = async(root, action, extra = {}) => {
    if (root.getAttribute('aria-busy') === 'true') {
        return;
    }
    const field = sequenceField(root);
    if (!field) {
        return;
    }
    const pending = new Pending('qtype_scenario/student_scenario:act');
    // A disabled button loses the focus. After a failure it gets it back.
    const focused = root.contains(document.activeElement) ? document.activeElement : null;
    root.setAttribute('aria-busy', 'true');
    root.querySelectorAll('[data-qscn-action]').forEach((button) => {
        button.disabled = true;
    });
    try {
        const state = await request('qtype_scenario_submit_step', {
            qubaid: Number(root.dataset.qscnQubaid),
            slot: Number(root.dataset.qscnSlot),
            sequencecheck: Number(field.value),
            action,
            ...extra,
        });
        // The action is stored. Without this number the quiz would refuse the whole page, so it must not wait for the drawing.
        field.value = String(state.sequencecheck);
        await show(root, action, state);
    } catch (error) {
        if (RELOAD_ERRORS.includes(error?.errorcode)) {
            window.location.reload();
            return;
        }
        root.querySelectorAll('[data-qscn-action]').forEach((button) => {
            button.disabled = false;
        });
        if (focused?.isConnected) {
            focused.focus();
        }
        await showError(error);
    } finally {
        root.removeAttribute('aria-busy');
        pending.resolve();
    }
};

/**
 * Send the typed answer, if there is one.
 *
 * @param {HTMLElement} root Root element of the scenario.
 */
const sendTyped = (root) => {
    const input = region(root, 'typed');
    const text = input ? input.value.trim() : '';
    if (text === '') {
        input?.focus();
        return;
    }
    act(root, 'text', {text});
};

/**
 * Number keys take the action with that number, unless the student is typing.
 *
 * @param {HTMLElement} root Root element of the scenario.
 * @param {KeyboardEvent} event Key event.
 */
const onKeyDown = (root, event) => {
    const typing = event.target.closest('input, textarea, select, [contenteditable="true"]');
    if (typing) {
        // Enter in the answer box would submit the whole quiz page.
        if (event.key === 'Enter' && event.target === region(root, 'typed')) {
            event.preventDefault();
            sendTyped(root);
        }
        return;
    }
    // A key that is held down repeats itself. Only the press counts, else it would take one action after the other.
    if (event.repeat || event.altKey || event.ctrlKey || event.metaKey || !/^[1-9]$/.test(event.key)) {
        return;
    }
    const button = root.querySelectorAll('[data-qscn-action="take"]')[Number(event.key) - 1];
    if (button && !button.disabled) {
        event.preventDefault();
        button.click();
    }
};

/**
 * Start playing a scenario.
 *
 * @param {string} rootId Id of the root element of the scenario.
 */
export const init = (rootId) => {
    const root = document.getElementById(rootId);
    if (!root || root.dataset.qscnReady === '1' || root.dataset.qscnInteractive !== '1') {
        return;
    }
    root.dataset.qscnReady = '1';
    Prefetch.prefetchTemplates(TEMPLATES);
    Prefetch.prefetchStrings('qtype_scenario', ['announcestep', 'announceundo']);

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-qscn-action]');
        if (!button || !root.contains(button) || button.disabled) {
            return;
        }
        event.preventDefault();
        const action = button.dataset.qscnAction;
        if (action === 'take') {
            act(root, 'take', {edgekey: button.dataset.qscnEdge});
        } else if (action === 'text') {
            sendTyped(root);
        } else if (action === 'undo') {
            act(root, 'undo');
        }
    });
    root.addEventListener('keydown', (event) => onKeyDown(root, event));
};
