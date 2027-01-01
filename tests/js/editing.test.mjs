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
 * The map of the author: what is changed on it, and what then stands in the field that is saved.
 *
 * @module     qtype_scenario/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {test} from 'node:test';
import {choose, key, load, page, seen, send, server, settle, stub, template, texts, type} from './kit/moodle.mjs';

const CHECK = 'qtype_scenario_check_scenario';
const CLEAN = {errors: [], warnings: [], notices: []};

/** A case with two ways to its end. */
const ward = () => ({
    nodes: [
        {key: 'start', type: 'start', title: 'Mr & Mrs Lee wait', content: '', x: 24, y: 24},
        {key: 'ward', type: 'decision', title: 'SpO2 <92 %', content: '', x: 264, y: 24},
        {key: 'home', type: 'end_good', title: 'Home', content: '', outcome: 1, x: 504, y: 24},
    ],
    edges: [
        {key: 'admit', from: 'start', to: 'ward', label: 'Admit', type: 'normal'},
        {key: 'treat', from: 'ward', to: 'home', label: 'Give oxygen', type: 'milestone', costs: {time: 5}},
        {key: 'send', from: 'start', to: 'home', label: 'Send home', type: 'harm'},
    ],
    resources: [{key: 'time', label: 'Time', unit: 'min', kind: 'counter', limit: 60, optimal: 20}],
    optimalpath: ['admit', 'treat'], note: 'kept',
});

/** Timers of the pages so far. A check that waits on an old page would be counted on the next one. */
const waiting = new Set();
const {setTimeout: start, clearTimeout: stop} = globalThis;
globalThis.setTimeout = (...args) => {
    const timer = start(...args);
    waiting.add(timer);
    return timer;
};

/**
 * Opens the editing form with the map.
 *
 * @param {Object} [options]
 * @returns {Promise<Object>}
 */
const edit = async({data = ward(), before = () => undefined} = {}) => {
    // A test with a clock of its own has replaced clearTimeout by now.
    waiting.forEach((timer) => stop(timer));
    waiting.clear();
    page(`<form id="mform">${template('author', {id: 'map'})}
        <div class="fitem"><textarea id="id_scenario"></textarea></div><input id="id_weightoutcome" value="0,4">
        <select id="id_scenariomode"><option value="resource" selected></option></select>
        <div data-qscn-region="formcheck">Old result</div></form>`);
    // Labels of arrows are measured, which a page without a screen cannot do.
    window.Element.prototype.getBBox = () => ({x: 0, y: 0, width: 50, height: 12});
    const field = document.getElementById('id_scenario');
    field.value = typeof data === 'string' ? data : JSON.stringify(data);
    server.answers({[CHECK]: CLEAN});
    before();
    const {init} = await load('author_scenario');
    await init('map', 'id_scenario', 12);
    await settle();
    const root = document.getElementById('map');
    const region = (name) => root.querySelector(`[data-qscn-region="${name}"]`);
    return {
        root, region, field,
        saved: () => JSON.parse(field.value),
        state: (name) => region('nodes').querySelector(`[data-qscn-node="${name}"]`),
        input: (name) => region('inspector').querySelector(`[data-qscn-field="${name}"]`),
        command: async(name) => {
            root.querySelector(`[data-qscn-command="${name}"]`).click();
            await settle();
        },
        arrow: async(name) => {
            send(region('edges').querySelector(`[data-qscn-edge="${name}"]`), 'click');
            await settle();
        },
        checks: () => server.named(CHECK).map((one) => one.args),
    };
};

test('Opening and looking around changes nothing', async() => {
    const map = await edit();
    const before = map.field.value;
    map.state('ward').click();
    await map.arrow('treat');
    key(map.state('ward'), 'Escape');
    await settle();
    assert.equal(map.field.value, before);
    assert.deepEqual(seen.changed, []);
    assert.equal(map.state('ward').querySelector('.qscn-node-title').textContent, 'SpO2 <92 %');
});

test('A new name of a state changes only this entry', async() => {
    const map = await edit();
    map.state('ward').click();
    await settle();
    assert.equal(map.input('title').value, 'SpO2 <92 %');
    type(map.input('title'), 'p<0.05 & "sure"');
    const expected = ward();
    expected.nodes[1].title = 'p<0.05 & "sure"';
    assert.deepEqual(map.saved(), expected);
    assert.equal(map.state('ward').querySelector('.qscn-node-title').textContent, 'p<0.05 & "sure"');
    assert.equal(seen.changed.length, 1);
});

test('A new key is followed by the actions and the reference solution', async() => {
    const map = await edit();
    map.state('ward').click();
    await settle();
    choose(map.input('key'), 'station');
    await settle();
    await map.arrow('treat');
    choose(map.input('key'), 'oxygen');
    assert.deepEqual(map.saved().edges.map(({key: name, from, to}) => [name, from, to]),
        [['admit', 'start', 'station'], ['oxygen', 'station', 'home'], ['send', 'start', 'home']]);
    assert.deepEqual(map.saved().optimalpath, ['admit', 'oxygen']);
});

for (const bad of ['home', 'two words', '', 'ä']) {
    test(`The key "${bad}" is refused and nothing is written`, async() => {
        const map = await edit();
        map.state('ward').click();
        await settle();
        choose(map.input('key'), bad);
        assert.equal(map.input('key').getAttribute('aria-invalid'), 'true');
        assert.deepEqual(map.saved(), ward());
    });
}

test('Pressing another state while the key is being edited selects it', async() => {
    const map = await edit();
    map.state('ward').click();
    await settle();
    const field = map.input('key');
    field.focus();
    field.value = 'station';
    // A browser sends "change" when the field loses the focus.
    field.addEventListener('blur', () => send(field, 'change'), {once: true});
    send(map.state('home'), 'pointerdown', {button: 0, pointerId: 1});
    send(map.state('home'), 'pointerup', {button: 0, pointerId: 1});
    await settle();
    assert.equal(map.saved().nodes[1].key, 'station');
    assert.equal(map.input('key').value, 'home');
    assert.ok(document.activeElement === map.state('home'));
});

test('Fields that arrive late never belong to another item', async() => {
    let open;
    const map = await edit({before: () => stub('core/templates', {
        renderForPromise: async(name, context) => {
            if (name.endsWith('author_edge')) {
                await new Promise((resolve) => {
                    open = resolve;
                });
            }
            return {html: template(name, context), js: ''};
        },
        replaceNodeContents: (place, html) => {
            place.innerHTML = html;
        },
    })});
    await map.arrow('treat');
    map.state('home').click();
    await settle();
    open();
    await settle();
    assert.equal(map.input('key').value, 'home');
    assert.equal(map.input('label'), null);
});

test('Values that are not valid are marked and not saved', async() => {
    const map = await edit();
    await map.arrow('treat');
    type(map.input('penalty'), '1.5');
    assert.equal(map.input('penalty').getAttribute('aria-invalid'), 'true');
    type(map.input('conditions'), '[{"var":');
    assert.equal(map.input('conditions').getAttribute('aria-invalid'), 'true');
    assert.deepEqual(map.saved(), ward());
    type(map.input('penalty'), '0.25');
    type(map.input('costs.time'), '');
    assert.equal(map.input('penalty').getAttribute('aria-invalid'), 'false');
    assert.equal(map.saved().edges[1].penalty, 0.25);
    assert.deepEqual(map.saved().edges[1].costs, {});
});

test('A new state and a new action get keys that are free', async() => {
    const data = ward();
    data.nodes[1].key = 'state4';
    data.edges.forEach((edge) => {
        edge.from = edge.from === 'ward' ? 'state4' : edge.from;
        edge.to = edge.to === 'ward' ? 'state4' : edge.to;
    });
    data.edges[2].key = 'action4';
    const map = await edit({data});
    await map.command('addstate');
    await map.command('addaction');
    const {nodes, edges} = map.saved();
    assert.equal(nodes[3].key, 'state5');
    assert.equal(edges[3].key, 'action5');
    assert.deepEqual([edges[3].from, edges[3].to], ['state5', 'home']);
    assert.equal(map.input('label').value, texts.newaction);
});

test('A state is deleted with its actions, and the reference solution ends before them', async() => {
    const map = await edit();
    map.state('ward').click();
    await settle();
    key(map.state('ward'), 'Delete');
    await settle();
    assert.equal(seen.questions.length, 1);
    assert.match(seen.questions[0].question, /SpO2 &lt;92 %/);
    assert.deepEqual(map.saved(), ward());
    seen.questions[0].answer(true);
    await settle();
    assert.deepEqual(map.saved().nodes.map((one) => one.key), ['start', 'home']);
    assert.deepEqual(map.saved().edges.map((one) => one.key), ['send']);
    assert.deepEqual(map.saved().optimalpath, []);
    assert.equal(map.saved().note, 'kept');
});

test('Holding Delete asks once, and after a closed question the map goes on working', async() => {
    const map = await edit();
    const state = map.state('ward');
    key(state, 'Delete');
    key(state, 'Delete', {repeat: true});
    key(state, 'Delete', {repeat: true});
    await settle();
    assert.equal(seen.questions.length, 1);
    // Closed with Escape: Moodle tells nobody. The next question has to appear all the same.
    key(map.state('home'), 'Delete');
    await settle();
    assert.equal(seen.questions.length, 2);
    assert.deepEqual(map.saved(), ward());
});

test('Arrow keys move a state, but not out of the map', async() => {
    const map = await edit();
    map.state('start').focus();
    key(map.state('start'), 'ArrowDown');
    key(map.state('start'), 'ArrowRight', {shiftKey: true});
    key(map.state('start'), 'ArrowUp', {shiftKey: true});
    const {x, y} = map.saved().nodes[0];
    assert.deepEqual([x, y], [88, 0]);
    assert.ok(document.activeElement === map.state('start'));
});

test('Dragging moves a state without selecting it, a press selects it', async() => {
    const map = await edit();
    const state = map.state('home');
    send(state, 'pointerdown', {button: 0, pointerId: 1, clientX: 10, clientY: 10});
    send(state, 'pointermove', {pointerId: 1, clientX: 60, clientY: 40});
    send(state, 'pointerup', {pointerId: 1, clientX: 60, clientY: 40});
    await settle();
    assert.deepEqual([map.saved().nodes[2].x, map.saved().nodes[2].y], [554, 54]);
    assert.equal(map.state('home').getAttribute('aria-pressed'), 'false');
    send(map.state('home'), 'pointerdown', {button: 0, pointerId: 1, clientX: 60, clientY: 40});
    send(map.state('home'), 'pointerup', {pointerId: 1, clientX: 60, clientY: 40});
    map.state('home').click();
    await settle();
    assert.equal(map.state('home').getAttribute('aria-pressed'), 'true');
});

test('Names with markup stay text on the map, in the lists and in the messages', async() => {
    const bad = '<img src=x onerror=alert(1)>';
    const data = ward();
    data.nodes[1].title = bad;
    data.edges[1].label = bad;
    data.resources[0].label = bad;
    const map = await edit({data});
    map.state('ward').click();
    await settle();
    await map.arrow('treat');
    await map.command('delete');
    assert.equal(map.root.querySelectorAll('img').length, 0);
    assert.doesNotMatch(seen.questions[0].question, /<img/);
});

test('A file that is no scenario changes nothing', async() => {
    const map = await edit();
    const before = map.field.value;
    const input = map.region('import');
    for (const text of ['no json', '[1, 2]', 'null']) {
        input.files = [{name: 'case.json', text: async() => text}];
        send(input, 'change');
        await settle();
    }
    assert.equal(seen.alerts.length, 3);
    assert.equal(map.field.value, before);
    assert.equal(map.root.querySelectorAll('[data-qscn-node]').length, 3);
});

test('An imported file replaces the scenario and is announced with its own name', async() => {
    const map = await edit();
    const input = map.region('import');
    input.files = [{name: 'A$&B.json', text: async() => JSON.stringify({...ward(), nodes: ward().nodes.slice(0, 1), edges: []})}];
    send(input, 'change');
    await settle();
    assert.equal(map.root.querySelectorAll('[data-qscn-node]').length, 1);
    assert.match(map.region('live').textContent, /A\$&B\.json/);
    assert.equal(seen.changed.length, 1);
});

test('Text that cannot be read stays in the JSON view', async() => {
    const map = await edit({data: '{not json'});
    assert.equal(map.region('visual').hidden, true);
    map.root.querySelector('[data-qscn-view="visual"]').click();
    await settle();
    assert.equal(map.region('visual').hidden, true);
    assert.equal(map.region('message').textContent, texts.jsonunreadable);
    assert.equal(map.field.value, '{not json');
});

test('The check runs once after a pause, with numbers as people write them', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const map = await edit();
    t.mock.timers.tick(0);
    await settle();
    assert.equal(map.checks().length, 1);
    assert.equal(map.checks()[0].weightoutcome, 0.4);
    assert.equal(map.checks()[0].scenariomode, 'resource');
    map.state('ward').click();
    await settle();
    type(map.input('title'), 'A');
    t.mock.timers.tick(300);
    type(map.input('title'), 'AB');
    t.mock.timers.tick(599);
    await settle();
    assert.equal(map.checks().length, 1);
    t.mock.timers.tick(1);
    await settle();
    assert.equal(map.checks().length, 2);
    assert.equal(JSON.parse(map.checks()[1].scenario).nodes[1].title, 'AB');
});

test('A message leads to the item it names, and an older check never replaces a newer one', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const waiting = [];
    const map = await edit();
    server.answers({[CHECK]: () => new Promise((resolve) => {
        waiting.push(resolve);
    })});
    t.mock.timers.tick(0);
    await settle();
    key(map.state('ward'), 'ArrowDown');
    t.mock.timers.tick(600);
    await settle();
    waiting[1]({...CLEAN, warnings: ['Nothing leads on from &quot;ward&quot;.']});
    await settle();
    waiting[0]({...CLEAN, errors: ['Old']});
    await settle();
    assert.doesNotMatch(map.region('lint').textContent, /Old/);
    assert.equal(document.querySelector('[data-qscn-region="formcheck"]').hidden, true);
    map.region('lint').querySelector('[data-qscn-show]').click();
    await settle();
    assert.equal(map.input('key').value, 'ward');
});

for (const way of ['refused', 'down', 'garbage', 'loggedout']) {
    test(`When the check fails (${way}), the form stays and the reason stands next to the map`, async(t) => {
        t.mock.timers.enable({apis: ['setTimeout']});
        const map = await edit({before: () => {
            server.state = way;
        }});
        t.mock.timers.tick(0);
        await settle();
        const message = map.region('lint').textContent;
        assert.match(message, /could not be checked/);
        assert.match(message, way === 'loggedout' ? /logged out/ : /did not answer/);
        assert.doesNotMatch(message, /fetch|HTTP|JSON/);
        assert.deepEqual([seen.signin, seen.exceptions, seen.alerts], [[], [], []]);
        assert.deepEqual(map.saved(), ward());
    });
}

test('After the login has ended, a page in the background asks nothing until somebody looks at it', async(t) => {
    t.mock.timers.enable({apis: ['setTimeout']});
    const map = await edit({before: () => {
        server.state = 'loggedout';
    }});
    t.mock.timers.tick(0);
    await settle();
    assert.equal(map.checks().length, 1);
    key(map.state('ward'), 'ArrowDown');
    document.visibilityState = 'hidden';
    t.mock.timers.tick(5000);
    await settle();
    assert.equal(map.checks().length, 1);
    server.state = 'ok';
    document.visibilityState = 'visible';
    document.dispatchEvent(new window.Event('visibilitychange'));
    t.mock.timers.tick(600);
    await settle();
    assert.equal(map.checks().length, 2);
    assert.doesNotMatch(map.region('lint').textContent, /logged out/);
});
