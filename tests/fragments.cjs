/* SPDX-License-Identifier: GPL-2.0-only */
// Run after integration.php has exported its real heading/TOC fixture:
// node tests/fragments.cjs /path/to/headings.json
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const fixture = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const script = fs.readFileSync(path.join(__dirname, '..', 'script.js'), 'utf8');

// Minimal DOM contract used by script.js. IDs and TOC destinations come from
// DokuWiki's actual parser/renderers, not hard-coded copies of its slug logic.
function initialize(hash = '', readyState = 'complete') {
    const elements = new Map();
    const windowEvents = new Map();
    const documentEvents = new Map();
    const bodies = fixture.bodies.map(data => {
        const descendants = data.headings.map(id => {
            const node = { id };
            elements.set(id, node);
            return node;
        });
        const body = { id: data.id, hidden: false, contains: node => descendants.includes(node) };
        elements.set(body.id, body);
        return body;
    });
    const toggles = bodies.map(body => {
        const attrs = new Map([['href', '#' + body.id]]);
        const events = new Map();
        return {
            attrs, events,
            hasAttribute: key => attrs.has(key),
            getAttribute: key => attrs.get(key) ?? null,
            setAttribute: (key, value) => attrs.set(key, value),
            addEventListener: (name, callback) => {
                assert.ok(!events.has(name), 'Repeated initialization must not duplicate listeners');
                events.set(name, callback);
            },
            click() { events.get('click')({ preventDefault() {} }); }
        };
    });
    const window = { location: { hash }, addEventListener: (name, callback) => windowEvents.set(name, callback) };
    const document = {
        readyState,
        querySelectorAll(selector) {
            assert.ok(['.dokuwiki a.foldedsection-toggle', '.dokuwiki a.foldedsection-toggle[aria-controls]'].includes(selector));
            return toggles;
        },
        getElementById: id => elements.get(id) ?? null,
        addEventListener: (name, callback) => documentEvents.set(name, callback)
    };
    vm.runInNewContext(script, { window, document });
    return {
        bodies, toggles, documentEvents,
        navigate(hash) { window.location.hash = hash; windowEvents.get('hashchange')(); }
    };
}

function assertExpanded(state, index, expanded) {
    assert.equal(state.bodies[index].hidden, !expanded);
    assert.equal(state.toggles[index].getAttribute('aria-expanded'), String(expanded));
}

test('TOC links to headings reveal their containing fold on initial load', () => {
    assert.equal(fixture.toc.length, 2);
    fixture.toc.forEach((href, index) => {
        assert.equal(href, '#' + fixture.bodies[index].headings[0]);
        const state = initialize(href);
        state.bodies.forEach((body, bodyIndex) => assertExpanded(state, bodyIndex, bodyIndex === index));
    });
});

test('TOC navigation after initialization reveals the right fold', () => {
    const state = initialize();
    assertExpanded(state, 0, false);
    assertExpanded(state, 1, false);
    state.navigate(fixture.toc[1]);
    assertExpanded(state, 0, false);
    assertExpanded(state, 1, true);
    state.navigate(fixture.toc[0]);
    assertExpanded(state, 0, true);
    assertExpanded(state, 1, true);
});

test('a previously collapsed fold reopens when its heading is targeted', () => {
    const state = initialize(fixture.toc[0]);
    state.toggles[0].click();
    assertExpanded(state, 0, false);
    state.navigate(fixture.toc[0]);
    assertExpanded(state, 0, true);
    assert.equal(state.toggles[0].getAttribute('aria-controls'), state.bodies[0].id);
});

test('direct fold links and encoded heading fragments work', () => {
    const state = initialize('#' + fixture.bodies[0].id);
    assertExpanded(state, 0, true);
    state.navigate('#%72' + fixture.bodies[1].headings[0].slice(1));
    assertExpanded(state, 1, true);
});

test('unknown and malformed fragments do not open unrelated folds', () => {
    const state = initialize('#%invalid');
    state.navigate('#does-not-exist');
    state.bodies.forEach((_, index) => assertExpanded(state, index, false));
});

test('DOMContentLoaded initializes once and keeps keyboard controls working', () => {
    const state = initialize(fixture.toc[0], 'loading');
    assert.equal(state.bodies[0].hidden, false, 'Content remains visible before initialization');
    state.documentEvents.get('DOMContentLoaded')();
    state.documentEvents.get('DOMContentLoaded')();
    assertExpanded(state, 0, true);
    let prevented = false;
    state.toggles[0].events.get('keydown')({ key: ' ', preventDefault() { prevented = true; } });
    assert.ok(prevented);
    assertExpanded(state, 0, false);
});
