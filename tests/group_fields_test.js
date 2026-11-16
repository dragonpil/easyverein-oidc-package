/* Standalone Node.js tests for the actual scripts extracted from the PHP fields.
 * This intentionally implements only the DOM and fetch features used by the fields.
 */
const claimScript = process.argv[2];
const mapScript = process.argv[3];
let assertions = 0;

function check(condition, message) {
    assertions++;
    if (!condition) throw new Error('FAIL: ' + message);
    console.log('PASS: ' + message);
}

function equal(actual, expected, message) {
    check(JSON.stringify(actual) === JSON.stringify(expected),
        message + ' (actual: ' + JSON.stringify(actual) + ')');
}

class TestEvent {
    constructor(type, options = {}) {
        this.type = type;
        this.bubbles = !!options.bubbles;
    }
}

class Element {
    constructor(tag = 'div') {
        this.tagName = tag.toUpperCase();
        this.children = [];
        this.listeners = Object.create(null);
        this.attributes = Object.create(null);
        this.value = '';
        this.name = '';
        this.type = '';
        this.disabled = false;
        this.hidden = false;
        this.textContent = '';
        this.parent = null;
    }
    appendChild(child) { child.parent = this; this.children.push(child); return child; }
    append(...children) { children.forEach(child => this.appendChild(child)); }
    replaceChildren(...children) {
        this.children.forEach(child => { child.parent = null; });
        this.children = [];
        this.append(...children);
    }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(type, handler) { (this.listeners[type] ||= []).push(handler); }
    dispatchEvent(event) {
        (this.listeners[event.type] || []).forEach(handler => handler.call(this, event));
        if (event.bubbles && this.parent) this.parent.dispatchEvent(event);
        return true;
    }
    querySelector(selector) {
        const match = child => {
            if (selector === 'input[type="hidden"]') return child.tagName === 'INPUT' && child.type === 'hidden';
            if (selector.startsWith('[data-role="')) return child.attributes['data-role'] === selector.slice(12, -2);
            return child.tagName.toLowerCase() === selector;
        };
        for (const child of this.children) {
            if (match(child)) return child;
            const found = child.querySelector(selector);
            if (found) return found;
        }
        return null;
    }
    focus() { this.focused = true; }
    get lastElementChild() { return this.children[this.children.length - 1] || null; }
}

globalThis.Event = TestEvent;
const labels = Object.fromEntries([
    'SELECT', 'SAVED', 'REMOVE', 'LOADING', 'LOADED', 'NO_CLAIMS', 'ERROR',
    'REMOTE', 'JOOMLA', 'UNKNOWN', 'DELETE'
].map(key => [key, key]));

function createField(kind, form, value) {
    const root = new Element();
    const roles = Object.create(null);
    const roleNames = kind === 'paths'
        ? ['fallback', 'builder', 'refresh', 'status', 'empty', 'paths', 'add']
        : ['fallback', 'invalid', 'retry', 'builder', 'refresh', 'status', 'group-error', 'suggestions', 'rows', 'add'];
    roleNames.forEach(name => {
        const el = roles[name] = new Element();
        el.setAttribute('data-role', name);
        root.appendChild(el);
    });
    const raw = new Element('textarea');
    raw.name = kind === 'paths' ? 'jform[groups_claim_paths]' : 'jform[group_map_json]';
    raw.value = value;
    raw.form = form;
    roles.fallback.appendChild(raw);
    const hidden = new Element('input');
    hidden.type = 'hidden';
    hidden.name = raw.name;
    hidden.value = value;
    hidden.disabled = true;
    root.appendChild(hidden);
    roles.builder.hidden = true;
    if (kind === 'map') { roles.invalid.hidden = true; roles.retry.hidden = true; }
    form.appendChild(root);
    form.elements.push(raw, hidden);
    return {root, roles, raw, hidden};
}

function fixture(pathValue, mapValue, claims) {
    const form = new Element('form');
    form.elements = [];
    const paths = createField('paths', form, pathValue);
    const map = createField('map', form, mapValue);
    const responses = [];
    const requests = [];
    globalThis.document = {
        getElementById(id) { return id === 'paths' ? paths.root : id === 'map' ? map.root : null; },
        createElement(tag) { return new Element(tag); }
    };
    globalThis.fetch = (url, options) => {
        requests.push({url, options});
        const response = responses.length ? responses.shift() : {ok: true, claims};
        if (response instanceof Error) return Promise.reject(response);
        if (response.httpError) return Promise.resolve({ok: false, status: response.httpError});
        return Promise.resolve({ok: true, json: () => Promise.resolve(response)});
    };
    return {form, paths, map, responses, requests};
}

function launch(script, config) {
    check(script.split('__CONFIG__').length === 2, 'extracted script has exactly one config placeholder');
    // Direct eval gives the embedded IIFE its real configuration object without modifying PHP.
    eval(script.replace('__CONFIG__', 'config'));
}

function config(id, value) {
    return {containerId: id, value, labels, claimsUrl: '/cached-claims', groupError: false,
        groups: [{id: '2', title: 'Registered'}, {id: '42', title: 'Staff'}]};
}

function click(element) { element.dispatchEvent(new Event('click', {bubbles: true})); }
function change(element, value, type = 'change') {
    element.value = value;
    element.dispatchEvent(new Event(type, {bubbles: true}));
}
function options(select) { return select.children.map(option => option.value); }
function submission(form, name) {
    return form.elements.filter(element => element.name === name && !element.disabled).map(element => element.value);
}
function settle() { return new Promise(resolve => setImmediate(resolve)); }

const claims = [
    {path: 'groups.0', value: ' Alpha '},
    {path: 'groups.1.name', value: 'Beta'},
    {path: 'groups.1.title', value: 'Ignored title'},
    {path: 'groups.1.id', value: '99'},
    {path: 'groups.2.title', value: 'Delta'},
    {path: 'groups.3.name', value: 'Alpha'},
    {path: 'other.0', value: 'Gamma'},
    {path: 'nested.0.children.0.name', value: 'Nested'},
    {path: 'profile.name', value: 'Leaf'},
    {path: 'profile.id', value: '123'},
    {path: 'scalar', value: 'Plain'},
    {path: 'bad,path.0', value: 'Invalid path'},
    {path: ' spaced.0', value: 'Invalid path'}
];

async function main() {
// Test both fields together, including the bubbled hidden-control change event.
{
    const original = 'saved.missing\r\ngroups';
    const f = fixture(original, '{"Alpha":2,"Beta":"Staff","empty":[]}', claims);
    launch(claimScript, config('paths', original));
    launch(mapScript, config('map'));
    await settle();

    check(f.paths.raw.disabled && !f.paths.hidden.disabled, 'paths builder enables only its hidden control');
    equal(submission(f.form, f.paths.raw.name), [original], 'original selected paths are submitted unchanged on activation');
    const firstSelect = f.paths.roles.paths.children[0].children[0];
    const choices = options(firstSelect);
    equal(f.paths.roles.paths.children.map(row => row.children[0].value), ['saved.missing', 'groups'],
        'saved and discovered selections remain selected');
    check(firstSelect.children.find(option => option.value === 'saved.missing').textContent.includes('SAVED'),
        'undiscovered saved path is identified and preserved');
    equal(choices, ['', 'saved.missing', 'groups', 'other', 'nested', 'nested.0.children'],
        'numeric children discover array parents, including nested arrays, but not leaves or invalid paths');
    check(!choices.includes('groups.1.name') && !choices.includes('profile.name') && !choices.includes('scalar'),
        'leaf claims are not selectable as discovered arrays');
    check(f.requests.every(request => request.options.credentials === 'same-origin' && request.options.cache === 'no-store'),
        'claims requests use same-origin credentials and no-store');

    equal(submission(f.form, f.map.raw.name), ['{"Alpha":[2],"Beta":["Staff"],"empty":[]}'],
        'scalar map targets normalize to arrays immediately on activation');
    equal(f.map.roles.suggestions.children.map(option => option.value), ['Alpha', 'Beta', 'Delta'],
        'suggestions use selected array values, name before title, trim, deduplicate and sort');

    change(firstSelect, 'other');
    equal(submission(f.form, f.paths.raw.name), ['other\ngroups'], 'path selection updates the submitted value');
    equal(f.map.roles.suggestions.children.map(option => option.value), ['Alpha', 'Beta', 'Delta', 'Gamma'],
        'changing the paths field immediately updates suggestions');
    click(f.paths.roles.paths.children[1].children[1]);
    equal(submission(f.form, f.paths.raw.name), ['other'], 'removing a path updates the submitted value');
    equal(f.map.roles.suggestions.children.map(option => option.value), ['Gamma'],
        'removing a path immediately filters suggestions');
    click(f.paths.roles.add);
    const newSelect = f.paths.roles.paths.lastElementChild.children[0];
    change(newSelect, 'groups');
    equal(submission(f.form, f.paths.raw.name), ['other\ngroups'], 'added path selection is submitted');

    const before = f.map.hidden.value;
    click(f.map.roles.add);
    equal(f.map.hidden.value, before, 'adding an untouched draft row does not change the map');
    const row = f.map.roles.rows.lastElementChild;
    check(row.children[0].children[0].focused, 'new mapping row focuses its remote name');
    change(row.children[1].children[0], 'g1');
    equal(JSON.parse(f.map.hidden.value), JSON.parse(before), 'target-only row is excluded from submitted map');
    change(row.children[0].children[0], 'New remote', 'input');
    equal(JSON.parse(f.map.hidden.value)['New remote'], [42], 'completed row is included with selected target');
    change(row.children[0].children[0], '   ', 'input');
    check(!Object.prototype.hasOwnProperty.call(JSON.parse(f.map.hidden.value), '   '),
        'whitespace-only remote name is also excluded');
}

// Invalid data must remain editable and be the only submitted value until retry succeeds.
{
    const invalid = '{ malformed';
    const f = fixture('groups', invalid, claims);
    launch(mapScript, config('map'));
    check(!f.map.raw.disabled && f.map.hidden.disabled && !f.map.roles.invalid.hidden && !f.map.roles.retry.hidden,
        'invalid JSON stays in visible editable fallback with retry');
    equal(submission(f.form, f.map.raw.name), [invalid], 'invalid JSON is retained in form submission');
    equal(f.requests.length, 0, 'invalid activation does not fetch claims');
    change(f.map.raw, '{"x":[null]}', 'input');
    click(f.map.roles.retry);
    equal(submission(f.form, f.map.raw.name), ['{"x":[null]}'], 'retry preserves unsupported target types');
    change(f.map.raw, '{"x":9007199254740993}', 'input');
    click(f.map.roles.retry);
    equal(submission(f.form, f.map.raw.name), ['{"x":9007199254740993}'], 'retry preserves unsafe integer JSON without rounding');
    change(f.map.raw, '{"x":"Staff"}', 'input');
    click(f.map.roles.retry);
    await settle();
    check(f.map.raw.disabled && !f.map.hidden.disabled && f.map.roles.fallback.hidden && !f.map.roles.builder.hidden,
        'retry activates builder after correction');
    equal(submission(f.form, f.map.raw.name), ['{"x":["Staff"]}'], 'successful retry submits normalized corrected map');
    equal(f.requests.length, 1, 'successful retry loads claims');
}

// Failed loads can be retried, and the suggestions use the actual enabled path control.
{
    const f = fixture('groups', '{}', claims);
    f.responses.push({httpError: 503});
    launch(mapScript, config('map'));
    await settle();
    check(f.map.roles.status.textContent.includes('503') && !f.map.roles.refresh.disabled,
        'failed claims load reports the error and re-enables refresh');
    equal(f.map.roles.suggestions.children.length, 0, 'failed load clears suggestions');
    click(f.map.roles.refresh);
    await settle();
    equal(f.map.roles.suggestions.children.map(option => option.value), ['Alpha', 'Beta', 'Delta'],
        'refresh retries and uses the enabled fallback path control');
    equal(f.requests.length, 2, 'refresh made a second request');
}

console.log('All ' + assertions + ' assertions passed.');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});