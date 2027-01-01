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
 * Visual editor of scenario questions: a map of states and actions, an inspector and a live check.
 *
 * The JSON field of the form stays the only thing that is saved. The editor reads it, works on the decoded definition
 * and writes it back after every change, so entries it does not know are kept. Without JavaScript, or in the JSON view,
 * authors edit the field directly; the server checks the definition on save either way.
 *
 * @module     qtype_scenario/author_scenario
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {markFormChangedFromNode} from 'core_form/changechecker';
import Notification from 'core/notification';
import Pending from 'core/pending';
import Prefetch from 'core/prefetch';
import Templates from 'core/templates';
import {getString, getStrings} from 'core/str';
import {request as callService} from 'qtype_scenario/request';

/** Size of a state on the map, in pixels. */
const NODE_WIDTH = 176;
const NODE_HEIGHT = 64;

/** Space around the map and between columns and rows of the automatic layout. */
const MARGIN = 24;
const COLUMN = 240;
const ROW = 104;

/** Pixels a state moves per arrow key, and with Shift. */
const STEP = 16;
const BIGSTEP = 64;

/** Milliseconds to wait after the last change before the check runs. */
const CHECK_DELAY = 600;

/** Error codes of an ended session. */
const SESSION_ERRORS = ['servicerequireslogin', 'invalidsesskey', 'requireloginerror'];

/** Same rule as the server for keys. */
const KEY_PATTERN = /^[A-Za-z0-9_-]{1,50}$/;

const ENDINGS = ['end_good', 'end_partial', 'end_fail'];
const NODE_TYPES = ['start', 'decision', ...ENDINGS];
const EDGE_TYPES = ['normal', 'milestone', 'harm', 'fatal'];

/** Entries of the definition that are lists; other JSON fields are maps. */
const LISTS = ['conditions', 'resources', 'profiles'];
const SVG = 'http://www.w3.org/2000/svg';

const region = (root, name) => root.querySelector(`[data-qscn-region="${name}"]`);
const list = (value) => (Array.isArray(value) ? value : []);

/**
 * Text as HTML, for dialogues that show their message as markup.
 *
 * @param {string} text Plain text.
 * @returns {string}
 */
const escapeText = (text) => {
    const holder = document.createElement('div');
    holder.textContent = text;
    return holder.innerHTML;
};

const isTerminal = (node) => ENDINGS.includes(node?.type);

/**
 * One editor on the page.
 */
class Editor {
    /**
     * Constructor.
     *
     * @param {HTMLElement} root Root of the editor.
     * @param {HTMLTextAreaElement} field JSON field of the form.
     * @param {number} contextId Context of the question bank.
     * @param {Object} strings Texts used outside templates.
     */
    constructor(root, field, contextId, strings) {
        this.root = root;
        this.field = field;
        this.contextId = contextId;
        this.strings = strings;
        this.data = null;
        this.selection = null;
        this.drag = null;
        this.dragged = false;
        this.checkTimer = null;
        this.checkPending = null;
        this.checkRequest = 0;
        this.loggedout = false;
        this.sleeping = false;
        this.inspectorRequest = 0;
        this.asking = false;
        this.fieldRow = field.closest('.fitem') || field.closest('.form-group') || field.parentElement;
    }

    /** Nodes of the definition. */
    get nodes() {
        return list(this.data?.nodes);
    }

    /** Actions of the definition. */
    get edges() {
        return list(this.data?.edges);
    }

    /**
     * The selected state or action.
     *
     * @returns {Object|null}
     */
    selected() {
        if (!this.selection) {
            return null;
        }
        const items = this.selection.kind === 'node' ? this.nodes : this.edges;
        return items.find((item) => item?.key === this.selection.key) || null;
    }

    /**
     * Start: read the field and show the map, or the JSON view if the field cannot be read.
     */
    start() {
        this.root.hidden = false;
        this.root.addEventListener('click', (event) => this.onClick(event));
        this.root.addEventListener('input', (event) => this.onInput(event));
        this.root.addEventListener('change', (event) => this.onChange(event));
        this.root.addEventListener('keydown', (event) => this.onKeyDown(event));
        region(this.root, 'nodes').addEventListener('pointerdown', (event) => this.onPointerDown(event));
        region(this.root, 'import').addEventListener('change', (event) => this.importFile(event.target));
        ['id_scenariomode', 'id_weightoutcome', 'id_weightmilestones', 'id_weightefficiency', 'id_repeatpenalty']
            .forEach((id) => document.getElementById(id)?.addEventListener('change', () => this.scheduleCheck()));
        this.field.addEventListener('input', () => this.scheduleCheck());
        document.addEventListener('visibilitychange', () => {
            if (this.sleeping && !document.hidden) {
                this.sleeping = false;
                this.scheduleCheck();
            }
        });

        if (this.readField()) {
            this.setView('visual');
        } else {
            this.setView('json');
        }
        this.scheduleCheck(0);
    }

    /**
     * Decode the JSON field.
     *
     * @returns {boolean} Whether it could be read.
     */
    readField() {
        try {
            const data = JSON.parse(this.field.value);
            if (data === null || typeof data !== 'object' || Array.isArray(data)) {
                return false;
            }
            this.data = data;
            this.data.nodes = list(data.nodes);
            this.data.edges = list(data.edges);
            if (this.selection && !this.selected()) {
                this.selection = null;
            }
            return true;
        } catch (error) {
            return false;
        }
    }

    /**
     * Write the definition back to the JSON field.
     */
    writeField() {
        this.field.value = JSON.stringify(this.data, null, 4);
        markFormChangedFromNode(this.field);
        this.scheduleCheck();
    }

    /**
     * Switch between the map and the JSON field.
     *
     * @param {string} view visual or json.
     */
    async setView(view) {
        const message = region(this.root, 'message');
        if (view === 'visual' && !this.readField()) {
            message.textContent = this.strings.jsonunreadable;
            message.hidden = false;
            view = 'json';
        } else {
            message.hidden = true;
        }
        const visual = view === 'visual';
        this.root.querySelectorAll('[data-qscn-view]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.qscnView === view));
            button.classList.toggle('active', button.dataset.qscnView === view);
        });
        region(this.root, 'visual').hidden = !visual;
        region(this.root, 'tools').hidden = !visual;
        if (this.fieldRow) {
            this.fieldRow.hidden = visual;
        }
        if (visual) {
            if (this.nodes.length && this.nodes.every((node) => !Number(node.x) && !Number(node.y))) {
                this.arrange(false);
            }
            this.drawMap();
            await this.drawInspector();
        }
    }

    /**
     * Draw all states and actions.
     */
    drawMap() {
        const container = region(this.root, 'nodes');
        const focused = document.activeElement?.dataset?.qscnNode;
        container.replaceChildren(...this.nodes.filter((node) => node && typeof node === 'object').map((node) => {
            const item = document.createElement('div');
            item.setAttribute('role', 'listitem');
            item.append(this.nodeButton(node));
            return item;
        }));
        if (focused !== undefined) {
            container.querySelector(`[data-qscn-node="${CSS.escape(focused)}"]`)?.focus();
        }
        this.drawEdges();
    }

    /**
     * The button that stands for a state on the map.
     *
     * @param {Object} node State.
     * @returns {HTMLButtonElement}
     */
    nodeButton(node) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `qscn-node qscn-node-${NODE_TYPES.includes(node.type) ? node.type : 'decision'}`;
        button.dataset.qscnNode = String(node.key ?? '');
        button.style.left = `${Math.max(0, Number(node.x) || 0)}px`;
        button.style.top = `${Math.max(0, Number(node.y) || 0)}px`;
        const isSelected = this.selection?.kind === 'node' && this.selection.key === node.key;
        button.setAttribute('aria-pressed', String(isSelected));
        const title = document.createElement('span');
        title.className = 'qscn-node-title';
        title.textContent = String(node.title ?? '') || String(node.key ?? '');
        const type = document.createElement('span');
        type.className = 'qscn-node-type';
        type.textContent = `${this.strings.nodetypes[node.type] ?? String(node.type ?? '')} · ${String(node.key ?? '')}`;
        button.append(title, type);
        return button;
    }

    /**
     * Draw the actions as arrows between the states, and size the map to fit.
     */
    drawEdges() {
        const svg = region(this.root, 'edges');
        const boxes = new Map();
        let width = 0;
        let height = 0;
        region(this.root, 'nodes').querySelectorAll('[data-qscn-node]').forEach((button) => {
            const box = {x: button.offsetLeft, y: button.offsetTop, w: button.offsetWidth || NODE_WIDTH,
                h: button.offsetHeight || NODE_HEIGHT};
            boxes.set(button.dataset.qscnNode, box);
            width = Math.max(width, box.x + box.w);
            height = Math.max(height, box.y + box.h);
        });
        const inner = region(this.root, 'inner');
        inner.style.width = `${width + COLUMN}px`;
        inner.style.height = `${height + ROW * 2}px`;
        svg.setAttribute('width', String(width + COLUMN));
        svg.setAttribute('height', String(height + ROW * 2));

        const optimal = new Set(list(this.data.optimalpath).map(String));
        const shapes = [this.markers()];
        const pairs = new Map();
        this.edges.forEach((edge) => {
            const from = boxes.get(String(edge?.from));
            const to = boxes.get(String(edge?.to));
            if (!from || !to) {
                return;
            }
            const pair = [String(edge.from), String(edge.to)].sort().join('\u0000');
            const index = pairs.get(pair) || 0;
            pairs.set(pair, index + 1);
            shapes.push(this.edgeShape(edge, from, to, index, optimal.has(String(edge.key))));
        });
        svg.replaceChildren(...shapes);
        clearLabels(svg, [...boxes.values()]);
    }

    /**
     * Arrow heads, one per action type so they take the colour of the line.
     *
     * @returns {SVGDefsElement}
     */
    markers() {
        const defs = document.createElementNS(SVG, 'defs');
        EDGE_TYPES.forEach((type) => {
            const marker = document.createElementNS(SVG, 'marker');
            marker.id = `${this.root.id}-arrow-${type}`;
            marker.setAttribute('viewBox', '0 0 10 10');
            marker.setAttribute('refX', '9');
            marker.setAttribute('refY', '5');
            // Fixed size, so that thick lines do not get huge heads.
            marker.setAttribute('markerUnits', 'userSpaceOnUse');
            marker.setAttribute('markerWidth', '14');
            marker.setAttribute('markerHeight', '14');
            marker.setAttribute('orient', 'auto-start-reverse');
            const head = document.createElementNS(SVG, 'path');
            head.setAttribute('d', 'M 0 0 L 10 5 L 0 10 z');
            head.setAttribute('class', `qscn-arrow qscn-edge-${type}`);
            marker.append(head);
            defs.append(marker);
        });
        return defs;
    }

    /**
     * The arrow of one action.
     *
     * @param {Object} edge Action.
     * @param {Object} from Box of the state it starts from.
     * @param {Object} to Box of the state it leads to.
     * @param {number} index How many actions between the same two states were drawn before.
     * @param {boolean} optimal Whether the action is part of the optimal path.
     * @returns {SVGGElement}
     */
    edgeShape(edge, from, to, index, optimal) {
        const type = EDGE_TYPES.includes(edge.type) ? edge.type : 'normal';
        const {d, labelX, labelY} = from === to ? loopPath(from, index) : arrowPath(edge, from, to, index);
        const group = document.createElementNS(SVG, 'g');
        group.setAttribute('class', 'qscn-edge');
        group.dataset.qscnEdge = String(edge.key ?? '');
        const isSelected = this.selection?.kind === 'edge' && this.selection.key === edge.key;
        const hit = document.createElementNS(SVG, 'path');
        hit.setAttribute('d', d);
        hit.setAttribute('class', 'qscn-edge-hit');
        const line = document.createElementNS(SVG, 'path');
        line.setAttribute('d', d);
        const classes = ['qscn-edge-line', `qscn-edge-${type}`];
        if (optimal) {
            classes.push('qscn-edge-optimal');
        }
        if (isSelected) {
            classes.push('qscn-edge-selected');
        }
        line.setAttribute('class', classes.join(' '));
        line.setAttribute('marker-end', `url(#${this.root.id}-arrow-${type})`);
        const label = document.createElementNS(SVG, 'text');
        label.setAttribute('x', String(labelX));
        label.setAttribute('y', String(labelY));
        label.setAttribute('class', 'qscn-edge-label');
        const text = String(edge.label ?? edge.key ?? '');
        label.textContent = text.length > 28 ? `${text.slice(0, 27)}…` : text;
        group.append(hit, line, label);
        return group;
    }

    /**
     * Show the fields of the selected item, or of the whole scenario.
     */
    async drawInspector() {
        const item = this.selected();
        const id = `${this.root.id}-field`;
        let template = 'qtype_scenario/author_scenario';
        let context = {id, nodecount: this.nodes.length, edgecount: this.edges.length};
        if (item && this.selection.kind === 'node') {
            template = 'qtype_scenario/author_node';
            const titles = new Map(this.nodes.map((node) => [node?.key, String(node?.title ?? node?.key)]));
            context = {id, terminal: isTerminal(item), actions: this.edges.filter((edge) => edge?.from === item.key)
                .map((edge) => ({key: edge.key, label: String(edge.label ?? edge.key), target: titles.get(edge.to) ?? ''}))};
        } else if (item) {
            template = 'qtype_scenario/author_edge';
            context = {
                id,
                nodes: this.nodes.map((node) => ({key: node?.key, title: `${String(node?.title ?? '')} (${node?.key})`})),
                resources: list(this.data.resources).map((r) => ({key: r?.key, label: String(r?.label ?? r?.key)})),
                optimal: list(this.data.optimalpath).includes(item.key),
            };
        }
        const request = ++this.inspectorRequest;
        const pending = new Pending('qtype_scenario/author_scenario:inspector');
        const {html, js} = await Templates.renderForPromise(template, context);
        if (request !== this.inspectorRequest) {
            // Something else was selected meanwhile. These fields would change the wrong item.
            pending.resolve();
            return;
        }
        const inspector = region(this.root, 'inspector');
        Templates.replaceNodeContents(inspector, html, js);
        inspector.querySelectorAll('[data-qscn-field]').forEach((input) => {
            const path = input.dataset.qscnField;
            input.value = fieldText(read(item || this.data, path), input.dataset.qscnFormat, path);
        });
        pending.resolve();
    }

    /**
     * Apply what the author typed in the inspector.
     *
     * @param {HTMLInputElement} input Field.
     * @returns {boolean} Whether the value was applied.
     */
    applyField(input) {
        const format = input.dataset.qscnFormat;
        const path = input.dataset.qscnField;
        const target = this.selected() || this.data;
        const value = parseField(input.value, format);
        let valid = value !== undefined;
        if (valid && format === 'key') {
            valid = this.rename(target, value);
        } else if (valid) {
            write(target, path, value);
        }
        input.setAttribute('aria-invalid', String(!valid));
        if (valid) {
            this.writeField();
        }
        return valid;
    }

    /**
     * Give the selected item a new key and update everything that refers to it.
     *
     * @param {Object} item State or action.
     * @param {string} key New key.
     * @returns {boolean} Whether the key could be used.
     */
    rename(item, key) {
        const old = item.key;
        if (key === old) {
            return true;
        }
        const items = this.selection.kind === 'node' ? this.nodes : this.edges;
        if (!KEY_PATTERN.test(key) || items.some((other) => other?.key === key)) {
            return false;
        }
        item.key = key;
        if (this.selection.kind === 'node') {
            this.edges.forEach((edge) => {
                edge.from = edge.from === old ? key : edge.from;
                edge.to = edge.to === old ? key : edge.to;
            });
        } else if (Array.isArray(this.data.optimalpath)) {
            this.data.optimalpath = this.data.optimalpath.map((entry) => (entry === old ? key : entry));
        }
        this.selection.key = key;
        return true;
    }

    /**
     * Typing in the inspector updates the definition and the map.
     *
     * @param {Event} event Input event.
     */
    onInput(event) {
        const input = event.target.closest('[data-qscn-field]');
        if (!input || input.dataset.qscnFormat === 'key' || input.tagName === 'SELECT') {
            return;
        }
        if (this.applyField(input)) {
            this.drawMap();
        }
    }

    /**
     * Keys, choices and imports apply when the field is left.
     *
     * @param {Event} event Change event.
     */
    onChange(event) {
        const input = event.target.closest('[data-qscn-field]');
        if (!input || (input.dataset.qscnFormat !== 'key' && input.tagName !== 'SELECT')) {
            return;
        }
        if (this.applyField(input)) {
            this.drawMap();
            if (input.dataset.qscnField === 'type' || input.dataset.qscnFormat === 'key') {
                this.drawInspector();
            }
        }
    }

    /**
     * Buttons of the toolbar, the map and the inspector.
     *
     * @param {MouseEvent} event Click.
     */
    onClick(event) {
        const view = event.target.closest('[data-qscn-view]');
        const command = event.target.closest('[data-qscn-command]');
        const edge = event.target.closest('[data-qscn-edge], [data-qscn-select="edge"]');
        const message = event.target.closest('[data-qscn-show]');
        const node = event.target.closest('[data-qscn-node]');
        if (node) {
            // A drag ends with a click on the state; only a press without movement selects it.
            if (!this.dragged) {
                this.select('node', node.dataset.qscnNode);
            }
            this.dragged = false;
        } else if (view) {
            this.setView(view.dataset.qscnView);
        } else if (command) {
            this.run(command.dataset.qscnCommand);
        } else if (message) {
            this.select(message.dataset.qscnShow, message.dataset.qscnKey);
        } else if (edge) {
            this.select('edge', edge.dataset.qscnEdge ?? edge.dataset.qscnKey);
        } else if (['canvas', 'inner', 'edges'].some((name) => event.target === region(this.root, name))) {
            this.select(null);
        }
    }

    /**
     * Run a command.
     *
     * @param {string} command Name of the command.
     */
    run(command) {
        const commands = {
            addstate: () => this.addNode('decision'),
            addending: () => this.addNode('end_good'),
            addaction: () => this.addEdge(),
            arrange: () => this.arrange(true),
            'export': () => this.exportFile(),
            'delete': () => this.deleteSelected(),
        };
        commands[command]?.();
    }

    /**
     * Select a state or an action, or nothing.
     *
     * @param {string|null} kind node, edge or null.
     * @param {string} key Key of the item.
     */
    select(kind, key = '') {
        this.selection = kind ? {kind, key} : null;
        this.drawMap();
        this.drawInspector();
    }

    /**
     * A key that is not used yet.
     *
     * @param {Object[]} items Items that have keys.
     * @param {string} prefix Start of the key.
     * @returns {string}
     */
    static freeKey(items, prefix) {
        const used = new Set(items.map((item) => item?.key));
        let number = items.length + 1;
        while (used.has(`${prefix}${number}`)) {
            number++;
        }
        return `${prefix}${number}`;
    }

    /**
     * Add a state where the author is looking.
     *
     * @param {string} type Node type.
     */
    addNode(type) {
        const canvas = region(this.root, 'canvas');
        const node = {
            key: Editor.freeKey(this.nodes, type === 'decision' ? 'state' : 'ending'),
            type,
            title: type === 'decision' ? this.strings.newstate : this.strings.newending,
            content: '',
            x: canvas.scrollLeft + MARGIN + (this.nodes.length % 4) * STEP,
            y: canvas.scrollTop + MARGIN + (this.nodes.length % 4) * STEP,
        };
        if (isTerminal(node)) {
            node.outcome = 1;
        }
        this.nodes.push(node);
        this.writeField();
        this.select('node', node.key);
        this.announce(this.strings.added, node.title);
    }

    /**
     * Add an action from the selected state, or from the start.
     */
    addEdge() {
        const item = this.selected();
        const source = this.selection?.kind === 'node' && !isTerminal(item)
            ? item : this.nodes.find((node) => node?.type === 'start');
        const target = this.nodes.find((node) => isTerminal(node)) || source;
        if (!source) {
            return;
        }
        const edge = {
            key: Editor.freeKey(this.edges, 'action'),
            from: source.key,
            to: target.key,
            label: this.strings.newaction,
            type: 'normal',
            costs: {},
            effects: {},
            conditions: [],
            penalty: 0,
            feedback: '',
            pattern: '',
        };
        this.edges.push(edge);
        this.writeField();
        this.select('edge', edge.key);
        this.announce(this.strings.added, edge.label);
    }

    /**
     * Delete the selected state with its actions, or the selected action, after asking.
     */
    async deleteSelected() {
        const item = this.selected();
        if (!item || this.asking) {
            return;
        }
        const isNode = this.selection.kind === 'node';
        const name = String((isNode ? item.title : item.label) ?? item.key);
        // A key that is held down, or a second click, must not open one window above the other.
        this.asking = true;
        try {
            // Not deleteCancelPromise(): closed with Escape, it never ends.
            await Notification.deleteCancel(
                await getString(isNode ? 'deletestate' : 'deleteaction', 'qtype_scenario'),
                await getString('deleteconfirm', 'qtype_scenario', escapeText(name)),
                await getString('delete', 'core'),
                () => this.remove(item, isNode, name),
                () => null,
            );
        } finally {
            this.asking = false;
        }
    }

    /**
     * Remove a state with its actions, or an action.
     *
     * @param {Object} item State or action.
     * @param {boolean} isNode Whether it is a state.
     * @param {string} name Name for the message.
     */
    remove(item, isNode, name) {
        if (isNode) {
            const removed = new Set(this.edges.filter((edge) => edge?.from === item.key || edge?.to === item.key)
                .map((edge) => edge.key));
            this.data.nodes = this.nodes.filter((node) => node !== item);
            this.data.edges = this.edges.filter((edge) => !removed.has(edge?.key));
            this.trimOptimalPath(removed);
        } else {
            this.data.edges = this.edges.filter((edge) => edge !== item);
            this.trimOptimalPath(new Set([item.key]));
        }
        this.writeField();
        this.select(null);
        this.announce(this.strings.deleted, name);
        region(this.root, 'canvas').focus();
    }

    /**
     * Cut the optimal path before the first action that no longer exists.
     *
     * @param {Set} removed Keys of deleted actions.
     */
    trimOptimalPath(removed) {
        const path = list(this.data.optimalpath);
        const cut = path.findIndex((key) => removed.has(key));
        if (cut >= 0) {
            this.data.optimalpath = path.slice(0, cut);
        }
    }

    /**
     * Place the states in columns by their distance from the start.
     *
     * @param {boolean} save Whether to write the field and redraw.
     */
    arrange(save) {
        const start = this.nodes.find((node) => node?.type === 'start') || this.nodes[0];
        const depth = new Map(start ? [[start.key, 0]] : []);
        const queue = start ? [start.key] : [];
        while (queue.length) {
            const key = queue.shift();
            this.edges.filter((edge) => edge?.from === key && !depth.has(edge.to)).forEach((edge) => {
                depth.set(edge.to, depth.get(key) + 1);
                queue.push(edge.to);
            });
        }
        const last = Math.max(0, ...depth.values()) + 1;
        const rows = new Map();
        this.nodes.forEach((node) => {
            const column = depth.get(node?.key) ?? last;
            const row = rows.get(column) || 0;
            rows.set(column, row + 1);
            node.x = MARGIN + column * COLUMN;
            node.y = MARGIN + row * ROW;
        });
        if (save) {
            this.writeField();
            this.drawMap();
        }
    }

    /**
     * Download the definition as a file.
     */
    exportFile() {
        const blob = new Blob([JSON.stringify(this.data, null, 4)], {type: 'application/json'});
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'scenario.json';
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    }

    /**
     * Replace the definition with a file the author chose.
     *
     * @param {HTMLInputElement} input File field.
     */
    async importFile(input) {
        const file = input.files?.[0];
        input.value = '';
        if (!file) {
            return;
        }
        const text = await file.text();
        const before = this.field.value;
        this.field.value = text;
        if (!this.readField()) {
            this.field.value = before;
            this.readField();
            Notification.alert(this.strings.importjson, this.strings.jsonunreadable);
            return;
        }
        this.selection = null;
        markFormChangedFromNode(this.field);
        await this.setView('visual');
        this.scheduleCheck(0);
        this.announce(this.strings.imported, file.name);
    }

    /**
     * Keyboard on the map: arrows move the selected state, Delete removes the selection, Escape clears it.
     *
     * @param {KeyboardEvent} event Key event.
     */
    onKeyDown(event) {
        const node = event.target.closest('[data-qscn-node]');
        if (event.key === 'Escape' && this.selection) {
            event.preventDefault();
            this.select(null);
            return;
        }
        if (!node) {
            return;
        }
        if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            this.selection = {kind: 'node', key: node.dataset.qscnNode};
            this.deleteSelected();
            return;
        }
        const moves = {ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1]};
        const move = moves[event.key];
        if (!move || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }
        event.preventDefault();
        const item = this.nodes.find((entry) => entry?.key === node.dataset.qscnNode);
        const step = event.shiftKey ? BIGSTEP : STEP;
        item.x = Math.max(0, (Number(item.x) || 0) + move[0] * step);
        item.y = Math.max(0, (Number(item.y) || 0) + move[1] * step);
        this.writeField();
        this.drawMap();
    }

    /**
     * Start dragging a state. A press without movement selects it.
     *
     * @param {PointerEvent} event Pointer event.
     */
    onPointerDown(event) {
        const pressed = event.target.closest('[data-qscn-node]');
        if (!pressed || event.button !== 0) {
            return;
        }
        const item = this.nodes.find((node) => node?.key === pressed.dataset.qscnNode);
        if (!item) {
            return;
        }
        event.preventDefault();
        pressed.focus();
        let button = pressed;
        if (!pressed.isConnected) {
            // Leaving the field for the key has applied it and drawn the map again, so no click will follow.
            this.select('node', item.key);
            button = region(this.root, 'nodes').querySelector(`[data-qscn-node="${CSS.escape(String(item.key))}"]`);
            button.focus();
        }
        button.setPointerCapture(event.pointerId);
        this.drag = {item, button, startX: event.clientX, startY: event.clientY,
            x: Number(item.x) || 0, y: Number(item.y) || 0, moved: false};
        const move = (moveEvent) => this.onPointerMove(moveEvent);
        const end = () => {
            button.removeEventListener('pointermove', move);
            button.removeEventListener('pointerup', end);
            button.removeEventListener('pointercancel', end);
            this.endDrag();
        };
        button.addEventListener('pointermove', move);
        button.addEventListener('pointerup', end);
        button.addEventListener('pointercancel', end);
    }

    /**
     * Move the dragged state.
     *
     * @param {PointerEvent} event Pointer event.
     */
    onPointerMove(event) {
        const drag = this.drag;
        const dx = event.clientX - drag.startX;
        const dy = event.clientY - drag.startY;
        if (!drag.moved && Math.abs(dx) + Math.abs(dy) < 4) {
            return;
        }
        drag.moved = true;
        drag.item.x = Math.max(0, Math.round(drag.x + dx));
        drag.item.y = Math.max(0, Math.round(drag.y + dy));
        drag.button.style.left = `${drag.item.x}px`;
        drag.button.style.top = `${drag.item.y}px`;
        if (!drag.frame) {
            drag.frame = requestAnimationFrame(() => {
                drag.frame = 0;
                this.drawEdges();
            });
        }
    }

    /**
     * Finish dragging and save the position.
     */
    endDrag() {
        const drag = this.drag;
        this.drag = null;
        if (!drag) {
            return;
        }
        this.dragged = drag.moved;
        if (drag.moved) {
            this.writeField();
            this.drawMap();
        }
    }

    /**
     * Run the check after the author has stopped typing.
     *
     * @param {number} delay Milliseconds to wait.
     */
    scheduleCheck(delay = CHECK_DELAY) {
        clearTimeout(this.checkTimer);
        // Behat waits for this, so it never reads the result of an outdated check.
        this.checkPending ??= new Pending('qtype_scenario/author_scenario:schedule');
        this.checkTimer = setTimeout(async() => {
            const pending = this.checkPending;
            this.checkPending = null;
            if (this.loggedout && document.hidden) {
                // A request would meet the login that is going on in another tab, and the empty session Moodle then
                // starts would end it.
                this.sleeping = true;
            } else {
                await this.check();
            }
            pending.resolve();
        }, delay);
    }

    /**
     * Ask the server what is wrong with the scenario and show it.
     */
    async check() {
        const request = ++this.checkRequest;
        const pending = new Pending('qtype_scenario/author_scenario:check');
        const number = (id, fallback) => {
            const value = Number.parseFloat(String(document.getElementById(id)?.value ?? '').replace(',', '.'));
            return Number.isFinite(value) ? value : fallback;
        };
        try {
            const result = await callService('qtype_scenario_check_scenario', {
                contextid: this.contextId,
                scenario: this.field.value,
                scenariomode: document.getElementById('id_scenariomode')?.value || 'diagnostic',
                weightoutcome: number('id_weightoutcome', 0.5),
                weightmilestones: number('id_weightmilestones', 0.3),
                weightefficiency: number('id_weightefficiency', 0.2),
                repeatpenalty: number('id_repeatpenalty', 0),
            });
            this.loggedout = false;
            if (request === this.checkRequest) {
                await this.showCheck(result);
            }
        } catch (error) {
            this.loggedout ||= SESSION_ERRORS.includes(error?.errorcode);
            // The check runs after every change, so a dialogue would interrupt the author again and again.
            if (request === this.checkRequest) {
                const message = this.strings.checkfailed.replace('{$a}', () => escapeText(error?.message ?? ''));
                await this.showCheck({errors: [message], warnings: [], notices: []});
            }
        } finally {
            pending.resolve();
        }
    }

    /**
     * Show the result of the check, with buttons that select the items it names.
     *
     * @param {Object} result Errors, warnings and notices.
     */
    async showCheck(result) {
        const groups = [['danger', result.errors], ['warning', result.warnings], ['info', result.notices]]
            .filter(([, messages]) => messages.length)
            .map(([style, messages]) => ({style, messages}));
        const {html, js} = await Templates.renderForPromise('qtype_scenario/author_lint', {groups, ok: !groups.length});
        const lint = region(this.root, 'lint');
        Templates.replaceNodeContents(lint, html, js);
        const nodes = new Set(this.nodes.map((node) => node?.key));
        const edges = new Set(this.edges.map((edge) => edge?.key));
        lint.querySelectorAll('[data-qscn-message]').forEach((item) => {
            const keys = new Set([...item.textContent.matchAll(/"([A-Za-z0-9_-]{1,50})"/g)].map((match) => match[1]));
            keys.forEach((key) => {
                if (nodes.has(key)) {
                    item.append(' ', this.showButton('node', key));
                } else if (edges.has(key)) {
                    item.append(' ', this.showButton('edge', key));
                }
            });
        });
        const formcheck = document.querySelector('[data-qscn-region="formcheck"]');
        if (formcheck) {
            formcheck.hidden = true;
        }
    }

    /**
     * A button that selects an item named in a message.
     *
     * @param {string} kind node or edge.
     * @param {string} key Key of the item.
     * @returns {HTMLButtonElement}
     */
    showButton(kind, key) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-link btn-sm p-0 align-baseline';
        button.dataset.qscnShow = kind;
        button.dataset.qscnKey = key;
        button.textContent = this.strings.show.replace('{$a}', key);
        return button;
    }

    /**
     * Tell screen reader users what happened.
     *
     * @param {string} template Text with {$a}.
     * @param {string} name Name to fill in.
     */
    announce(template, name) {
        region(this.root, 'live').textContent = template.replace('{$a}', () => name);
    }
}

/**
 * Path of an arrow from one state to another. Several arrows between the same two states bend apart.
 *
 * @param {Object} edge Action.
 * @param {Object} from Box of the start state.
 * @param {Object} to Box of the target state.
 * @param {number} index Number of arrows between the two drawn before.
 * @returns {Object} d, labelX, labelY.
 */
const arrowPath = (edge, from, to, index) => {
    const ax = from.x + from.w / 2;
    const ay = from.y + from.h / 2;
    const bx = to.x + to.w / 2;
    const by = to.y + to.h / 2;
    // Bend relative to a fixed order of the two states, so arrows in both directions do not overlap.
    const sign = String(edge.from) < String(edge.to) ? 1 : -1;
    const length = Math.hypot(bx - ax, by - ay) || 1;
    const offset = (index === 0 ? 0.0001 : (index % 2 ? 1 : -1) * Math.ceil(index / 2) * 36) * sign;
    const cx = (ax + bx) / 2 - ((by - ay) / length) * (offset + 18 * sign);
    const cy = (ay + by) / 2 + ((bx - ax) / length) * (offset + 18 * sign);
    const [sx, sy] = border(from, cx, cy);
    const [ex, ey] = border(to, cx, cy);
    return {
        d: `M ${sx} ${sy} Q ${cx} ${cy} ${ex} ${ey}`,
        labelX: (sx + 2 * cx + ex) / 4,
        labelY: (sy + 2 * cy + ey) / 4 - 4,
    };
};

/**
 * Move the names of actions that would disappear behind a state to the free space above or below it.
 *
 * @param {SVGSVGElement} svg Arrows with their labels.
 * @param {Array<Object>} boxes Boxes of the states.
 */
const clearLabels = (svg, boxes) => {
    const placed = [];
    svg.querySelectorAll('.qscn-edge-label').forEach((label) => {
        const {x, y, width, height} = label.getBBox();
        const covers = (box, top) => x + 4 < box.x + box.w && x + width - 4 > box.x &&
            top < box.y + box.h && top + height > box.y;
        const behind = boxes.filter((box) => covers(box, y));
        let top = y;
        if (behind.length) {
            const above = Math.min(...behind.map((box) => box.y)) - height - 2;
            const below = Math.max(...behind.map((box) => box.y + box.h)) + 2;
            const others = [...boxes, ...placed];
            top = [above, below, above - height, below + height]
                .find((place) => place >= 0 && !others.some((box) => covers(box, place))) ?? y;
            label.setAttribute('y', String(Number(label.getAttribute('y')) + top - y));
        }
        placed.push({x, y: top, w: width, h: height});
    });
};

/**
 * Path of an action that leads back to the state it starts from.
 *
 * @param {Object} box Box of the state.
 * @param {number} index Number of such loops drawn before.
 * @returns {Object} d, labelX, labelY.
 */
const loopPath = (box, index) => {
    const size = 36 + index * 18;
    const x = box.x + box.w - 24;
    const y = box.y;
    return {
        d: `M ${x} ${y} C ${x + size} ${y - size} ${x + size * 1.6} ${y + 8} ${box.x + box.w} ${y + 16}`,
        labelX: x + size * 0.6,
        labelY: y - size * 0.6,
    };
};

/**
 * Where a line from the centre of a box towards a point leaves the box.
 *
 * @param {Object} box Box.
 * @param {number} px Point x.
 * @param {number} py Point y.
 * @returns {number[]}
 */
const border = (box, px, py) => {
    const cx = box.x + box.w / 2;
    const cy = box.y + box.h / 2;
    const dx = px - cx;
    const dy = py - cy;
    const scale = Math.min(dx ? (box.w / 2) / Math.abs(dx) : Infinity, dy ? (box.h / 2) / Math.abs(dy) : Infinity, 1);
    return [Math.round(cx + dx * scale), Math.round(cy + dy * scale)];
};

/**
 * Read a value by a dotted path such as costs.time.
 *
 * @param {Object} target Object.
 * @param {string} path Path.
 * @returns {*}
 */
const read = (target, path) => path.split('.').reduce(
    (value, part) => (value && typeof value === 'object' ? value[part] : undefined),
    target
);

/**
 * Write a value by a dotted path. Undefined removes the entry.
 *
 * @param {Object} target Object.
 * @param {string} path Path.
 * @param {*} value Value.
 */
const write = (target, path, value) => {
    const parts = path.split('.');
    const last = parts.pop();
    const parent = parts.reduce((object, part) => {
        if (!object[part] || typeof object[part] !== 'object' || Array.isArray(object[part])) {
            object[part] = {};
        }
        return object[part];
    }, target);
    if (value === null) {
        delete parent[last];
    } else {
        parent[last] = value;
    }
};

/**
 * Text to show in a field.
 *
 * @param {*} value Value from the definition.
 * @param {string} format Format of the field.
 * @param {string} path Path of the field.
 * @returns {string}
 */
const fieldText = (value, format, path) => {
    if (format === 'json') {
        return JSON.stringify(value ?? (LISTS.includes(path) ? [] : {}), null, 2);
    }
    if (format === 'list') {
        return list(value).join(', ');
    }
    return value === undefined || value === null ? '' : String(value);
};

/**
 * Value to store for what was typed in a field.
 *
 * @param {string} text Typed text.
 * @param {string} format Format of the field.
 * @returns {*} Undefined if the text is not valid, null to remove the entry.
 */
const parseField = (text, format) => {
    if (format === 'json') {
        try {
            return JSON.parse(text.trim() === '' ? 'null' : text);
        } catch (error) {
            return undefined;
        }
    }
    if (format === 'list') {
        return text.split(/[\s,]+/).filter((key) => key !== '');
    }
    if (format === 'number' || format === 'fraction') {
        if (text.trim() === '') {
            return null;
        }
        const value = Number(text);
        const valid = Number.isFinite(value) && (format === 'number' || (value >= 0 && value <= 1));
        return valid ? value : undefined;
    }
    return format === 'key' ? text.trim() : text;
};

/**
 * Start the editor.
 *
 * @param {string} rootId Id of the editor.
 * @param {string} fieldId Id of the JSON field.
 * @param {number} contextId Context of the question bank.
 */
export const init = async(rootId, fieldId, contextId) => {
    const root = document.getElementById(rootId);
    const field = document.getElementById(fieldId);
    if (!root || !field || root.dataset.qscnReady === '1') {
        return;
    }
    root.dataset.qscnReady = '1';
    const pending = new Pending('qtype_scenario/author_scenario:init');
    Prefetch.prefetchTemplates(['author_node', 'author_edge', 'author_scenario', 'author_lint']
        .map((name) => `qtype_scenario/${name}`));
    const keys = ['jsonunreadable', 'newstate', 'newending', 'newaction', 'added', 'deleted', 'imported', 'importjson',
        'showitem', 'checkfailed', 'nodetype_start', 'nodetype_decision', 'nodetype_end_good', 'nodetype_end_partial',
        'nodetype_end_fail'];
    const texts = await getStrings(keys.map((key) => ({key, component: 'qtype_scenario', param: '{$a}'})));
    const strings = Object.fromEntries(keys.map((key, index) => [key, texts[index]]));
    strings.show = strings.showitem;
    strings.nodetypes = Object.fromEntries(NODE_TYPES.map((type) => [type, strings[`nodetype_${type}`]]));
    const editor = new Editor(root, field, contextId, strings);
    editor.start();
    pending.resolve();
};
