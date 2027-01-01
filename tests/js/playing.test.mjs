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
 * Playing a scenario on the page of a quiz: what a student presses, what is sent and what appears.
 *
 * @module     qtype_scenario/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {key, load, page, refusal, seen, server, settle, stub, template, texts, type} from './kit/moodle.mjs';

const METER = {key: 'time', label: 'Time & effort', text: '0 of 60 min used', percent: 0, level: 'ok', leveltext: 'Plenty left'};
const SERVICE = 'qtype_scenario_submit_step';

/** What the step service returns after an action, with the values a test cares about. */
const state = (more = {}) => ({
    sequencecheck: 2, status: 'running', message: '', stepcount: 1, canundo: true,
    state: {key: 'logs', title: 'Disk is full', content: '<p>The log fills the disk.</p>'},
    lastaction: {label: 'Read the system log', text: '', feedback: '<p>Evidence first.</p>'},
    actions: [{key: 'rotate', label: 'Archive the log'}, {key: 'reboot', label: 'Reboot the server'}],
    acceptstext: false, meters: [{...METER, text: '10 of 60 min used', percent: 17}], ...more,
});

/**
 * Opens a quiz page with scenarios in their first state and an essay below them.
 *
 * @param {Object} [options]
 * @returns {Promise<Object>}
 */
const play = async({slots = [1], typed = false, interactive = true, before = () => undefined} = {}) => {
    page(`<form id="responseform">${slots.map((slot) => `<div class="que">
        <input type="hidden" name="q7:${slot}_:sequencecheck" value="1">
        ${template('player', {
            uniqid: 'qscn-' + slot, qubaid: 7, slot, sequencefield: `q7:${slot}_:sequencecheck`, interactive, hasmeters: true,
            meters: [METER], log: [], logcount: 0,
            current: {number: 0, hasaction: false, title: 'The web shop is down', content: '<p>Customers call.</p>', current: true},
            controls: {interactive, canundo: false, acceptstext: typed, ended: false, actions: [
                {key: 'readlogs', label: 'Read the system log', number: 1, hotkey: true},
                {key: 'reboot', label: 'Reboot & hope', number: 2, hotkey: true},
            ]},
        }).replaceAll('uniq1', 'qscn-' + slot)}</div>`).join('')}<textarea id="essay"></textarea></form>`);
    server.answers({[SERVICE]: state()});
    before();
    const {init} = await load('student_scenario');
    slots.forEach((slot) => init('qscn-' + slot));
    await settle();
    const root = (slot = 1) => document.getElementById('qscn-' + slot);
    return {
        root,
        button: (label, slot = 1) => [...root(slot).querySelectorAll('button')].find((one) => one.textContent.includes(label)),
        buttons: (slot = 1) => [...root(slot).querySelectorAll('[data-qscn-action="take"]')].map((one) => one.dataset.qscnEdge),
        title: (slot = 1) => root(slot).querySelector('[data-qscn-region="current"] .qscn-entry-title').textContent,
        log: (slot = 1) => [...root(slot).querySelectorAll('[data-qscn-region="log"] .qscn-entry-title')].map((one) => one.textContent),
        check: (slot = 1) => document.querySelector(`[name="q7:${slot}_:sequencecheck"]`).value,
        sent: () => server.named(SERVICE).map((one) => one.args),
    };
};

test('An action moves the old state to the case log and shows the new one', async() => {
    const game = await play();
    game.button('Read the system log').click();
    await settle();
    assert.deepEqual(game.sent(), [{qubaid: 7, slot: 1, sequencecheck: 1, action: 'take', edgekey: 'readlogs'}]);
    assert.equal(game.title(), 'Disk is full');
    assert.deepEqual(game.log(), ['The web shop is down']);
    assert.deepEqual(game.buttons(), ['rotate', 'reboot']);
    assert.equal(game.check(), '2');
    assert.match(game.root().querySelector('[data-qscn-region="meters"]').textContent, /10 of 60 min used/);
    assert.match(game.root().querySelector('[data-qscn-region="live"]').textContent, /Disk is full.*Time & effort: 10 of 60/);
    assert.ok(document.activeElement === game.root().querySelector('.qscn-entry-current .qscn-entry-title'));
});

test('Three quick clicks, also on another action, take one action', async() => {
    const game = await play();
    const first = game.button('Read the system log');
    const second = game.button('Reboot');
    first.click();
    first.click();
    second.click();
    await settle();
    assert.equal(game.sent().length, 1);
});

test('A number key takes its action once, however long it is held', async() => {
    const game = await play();
    const title = () => game.root().querySelector('.qscn-entry-title');
    key(title(), '2');
    await settle();
    assert.equal(game.sent()[0].edgekey, 'reboot');
    // The key is still down when the next state has appeared.
    key(title(), '2', {repeat: true});
    key(title(), '2', {repeat: true});
    await settle();
    assert.equal(game.sent().length, 1);
    key(title(), '2');
    await settle();
    assert.equal(game.sent().length, 2);
});

test('Number keys do nothing with Ctrl, without such an action, and while somebody types', async() => {
    const game = await play({typed: true});
    const title = game.root().querySelector('.qscn-entry-title');
    key(title, '1', {ctrlKey: true});
    key(title, '7');
    key(game.root().querySelector('input[type="text"]'), '1');
    key(document.getElementById('essay'), '1');
    await settle();
    assert.equal(game.sent().length, 0);
});

test('Enter sends the typed answer and not the page of the quiz', async() => {
    const game = await play({typed: true});
    const field = game.root().querySelector('input[type="text"]');
    type(field, '  p<0.05 & sorry ');
    assert.equal(key(field, 'Enter'), false);
    await settle();
    assert.deepEqual(game.sent().map(({action, text}) => [action, text]), [['text', 'p<0.05 & sorry']]);
});

test('An empty answer is not sent, the cursor goes to the field', async() => {
    const game = await play({typed: true});
    type(game.root().querySelector('input[type="text"]'), '   ');
    game.button(texts.send).click();
    await settle();
    assert.equal(game.sent().length, 0);
    assert.ok(document.activeElement === game.root().querySelector('input[type="text"]'));
});

test('A typed answer that leads nowhere stays in the field', async() => {
    const game = await play({typed: true});
    server.answers({[SERVICE]: refusal('textnotunderstood', texts.textnotunderstood)});
    const field = game.root().querySelector('input[type="text"]');
    type(field, 'What do you want?');
    key(field, 'Enter');
    await settle();
    assert.equal(seen.alerts[0].message, texts.textnotunderstood);
    assert.equal(field.value, 'What do you want?');
    assert.ok(document.activeElement === field);
    assert.deepEqual(seen.went, []);
});

test('What people typed and named is shown as text', async() => {
    const game = await play({typed: true});
    const bad = '<img src=x onerror=alert(1)>';
    server.answers({[SERVICE]: state({
        state: {key: 'logs', title: 'SpO2 <92 % & falling', content: '<p>Fine</p>'}, lastaction: {label: bad, text: bad, feedback: ''},
        actions: [{key: 'a', label: bad}], meters: [{...METER, label: bad}],
    })});
    type(game.root().querySelector('input[type="text"]'), bad);
    game.button(texts.send).click();
    await settle();
    assert.equal(game.title(), 'SpO2 <92 % & falling');
    assert.equal(game.root().querySelector('.qscn-entry-text').textContent, bad);
    assert.equal(game.root().querySelectorAll('img').length, 0);
});

for (const way of ['refused', 'down', 'garbage']) {
    test(`Without a proper answer (${way}) the student reads plain words and can try again`, async() => {
        const game = await play();
        const button = game.button('Read the system log');
        server.state = way;
        button.focus();
        button.click();
        await settle();
        assert.deepEqual(seen.exceptions, []);
        assert.deepEqual(seen.alerts.map((one) => one.message), [texts.noanswer]);
        assert.equal(button.disabled, false);
        assert.ok(document.activeElement === button);
        assert.equal(game.title(), 'The web shop is down');
        server.state = 'ok';
        button.click();
        await settle();
        assert.equal(game.title(), 'Disk is full');
        // The same number as before, so that the server can tell that it is the same action.
        assert.deepEqual(game.sent().map((one) => one.sequencecheck), [1, 1]);
    });
}

test('A server that never answers gives the page back after a minute', async(t) => {
    const game = await play();
    const limits = [];
    t.mock.method(AbortSignal, 'timeout', (time) => {
        const stop = new AbortController();
        limits.push({time, end: () => stop.abort(new DOMException('Too late', 'TimeoutError'))});
        return stop.signal;
    });
    server.state = 'hanging';
    game.button('Read the system log').click();
    await settle();
    assert.equal(game.root().getAttribute('aria-busy'), 'true');
    assert.equal(limits[0].time, 60000);
    limits[0].end();
    await settle();
    assert.equal(seen.alerts[0].message, texts.noanswer);
    assert.equal(game.root().hasAttribute('aria-busy'), false);
    assert.equal(game.button('Read the system log').disabled, false);
});

test('An ended session is named, and the page with all other answers stays', async() => {
    const game = await play();
    type(document.getElementById('essay'), 'A long essay');
    server.state = 'loggedout';
    game.button('Read the system log').click();
    await settle();
    assert.match(seen.alerts[0].message, /logged out/);
    assert.deepEqual([seen.signin, seen.went], [[], []]);
    assert.equal(document.getElementById('essay').value, 'A long essay');
});

test('The quiz accepts the page even if the new state could not be drawn', async() => {
    const game = await play({before: () => stub('core/templates', {renderForPromise: async() => {
        throw new Error('No connection');
    }})});
    game.button('Read the system log').click();
    await settle();
    assert.equal(game.check(), '2');
});

for (const code of ['outofdate', 'actionnotpossible', 'attemptclosed']) {
    test(`A page that is behind the server loads again (${code})`, async() => {
        const game = await play();
        server.answers({[SERVICE]: refusal(code)});
        game.button('Read the system log').click();
        await settle();
        assert.deepEqual(seen.went, ['reload']);
    });
}

test('Going back takes the last state out of the case log', async() => {
    const game = await play();
    game.button('Read the system log').click();
    await settle();
    server.answers({[SERVICE]: state({sequencecheck: 3, stepcount: 0, canundo: false, lastaction: {label: '', text: '', feedback: ''},
        state: {key: 'start', title: 'The web shop is down', content: ''}})});
    game.button(texts.undo).click();
    await settle();
    assert.deepEqual(game.sent().at(-1), {qubaid: 7, slot: 1, sequencecheck: 2, action: 'undo'});
    assert.deepEqual(game.log(), []);
    assert.equal(game.title(), 'The web shop is down');
    assert.equal(game.root().querySelector('[data-qscn-region="logcount"]').textContent, '0');
});

test('The end takes the actions away and says why', async() => {
    const game = await play();
    server.answers({[SERVICE]: state({status: 'exhausted', message: texts.status_exhausted, actions: [], canundo: false, acceptstext: true})});
    game.button('Reboot').click();
    await settle();
    assert.equal(game.root().querySelectorAll('button, input').length, 0);
    assert.match(game.root().querySelector('[role="status"]').textContent, new RegExp(texts.status_exhausted));
});

test('Two scenarios on one page do not mix their actions', async() => {
    const game = await play({slots: [1, 2]});
    key(game.root(2).querySelector('.qscn-entry-title'), '1');
    await settle();
    assert.deepEqual(game.sent().map((one) => one.slot), [2]);
    assert.deepEqual([game.title(1), game.title(2)], ['The web shop is down', 'Disk is full']);
    assert.deepEqual([game.check(1), game.check(2)], ['1', '2']);
});

test('A finished question does not react', async() => {
    const game = await play({interactive: false});
    key(game.root().querySelector('.qscn-entry-title'), '1');
    await settle();
    assert.equal(game.root().querySelectorAll('button').length, 0);
    assert.equal(game.sent().length, 0);
});
