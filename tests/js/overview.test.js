import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createOverview } from '../../resources/js/overview.js';

// Just enough DOM for createOverview: every element keeps its style, innerHTML and listeners, one stand-in child per selector.
const element = () => {
    const children = {}, listeners = {};
    return {
        style: {}, innerHTML: '', textContent: '', clientWidth: 800, clientHeight: 600, listeners,
        classList: { add() {}, remove() {}, toggle() {} },
        querySelector: (sel) => (children[sel] ??= element()), querySelectorAll: () => [],
        addEventListener: (type, fn) => { listeners[type] = fn; },
        getBoundingClientRect: () => ({ left: 0, top: 0 }),
    };
};
globalThis.document = { createElement: element };
// a fresh browser storage per test unless a test keeps it on purpose (defineProperty: newer Node has a built-in getter)
const store = new Map();
Object.defineProperty(globalThis, 'localStorage', {
    configurable: true,
    value: { getItem: (k) => store.get(k) ?? null, setItem: (k, v) => store.set(k, String(v)) },
});

/**
 * Kind (root) and Schwester from Vater + Mutter; Vater also has Halb1 with Zweitfrau, whose parents are known.
 * Schwester married Schwager, whose father and grandfather are known; their daughter is Nichte.
 * Schwager was married before to Ulla, without children: she sits beside him.
 */
function family() {
    return build([[1, 'Kind'], [3, 'Vater'], [5, 'Mutter'], [7, 'Schwester'], [8, 'Zweitfrau'], [9, 'Halb1'],
        [16, 'Schwager'], [17, 'SVater'], [19, 'SOpa'], [21, 'Nichte'], [22, 'ZVater'], [25, 'Ulla']],
    [[11, 3, 5, [1, 7]], [12, 3, 8, [9]], [20, 22, null, [8]], [22, 17, null, [16]], [23, 19, null, [17]], [24, 16, 7, [21]], [25, 16, 25, []]]);
}

/** Kind married Ehefrau (lower id, no known parents), Vater later married Witwe; neither marriage has children. */
function childless() {
    return build([[2, 'Ehefrau'], [10, 'Kind'], [11, 'Vater'], [12, 'Mutter'], [13, 'Witwe']],
        [[1, 11, 12, [10]], [2, 10, 2, []], [3, 11, 13, []]]);
}

function build(rows, fams) {
    const people = Object.fromEntries(rows.map(([id, given_name, birth_date]) => [id, { id, given_name, birth_date, parent_family_id: null }]));
    const families = Object.fromEntries(fams.map(([id, p1, p2, children]) => [id, { id, p1, p2, children }]));
    Object.values(families).forEach((f) => f.children.forEach((c) => { people[c].parent_family_id = f.id; }));
    return { people, families };
}

function overview({ people, families } = family(), { keepStorage = false } = {}) {
    if (!keepStorage) store.clear();
    const ov = createOverview({ people, families, card: (p) => `<button class="card" data-id="${p.id}"></button>` });
    const world = ov.el.querySelector('.world');
    const drawn = () => [...world.innerHTML.matchAll(/data-id="(\d+)"/g)].map((m) => people[m[1]].given_name).sort();
    /** Whether a line joins these two people (as partners, or parent and child). */
    const joined = (a, b) => [...world.innerHTML.matchAll(/<path class="([^"]*)"/g)]
        .some((m) => [a, b].every((id) => new RegExp(`\\b[pc]${id}\\b`).test(m[1])));
    return { ov, world, drawn, joined };
}

test('an in-law ancestor unfolds only the path to them', () => {
    const { ov, drawn, joined } = overview();
    ov.show(19, { center: false });
    assert.deepEqual(drawn(), ['Halb1', 'Kind', 'Mutter', 'Nichte', 'SOpa', 'SVater', 'Schwager', 'Schwester', 'Ulla', 'Vater', 'Zweitfrau']);
    assert.ok(joined(16, 25), 'Ulla beside Schwager');
});

test('a half-sibling opens their line parent\'s family', () => {
    const { ov, drawn } = overview();
    ov.show(9, { center: false });
    assert.ok(drawn().includes('Halb1') && drawn().includes('Zweitfrau'));
    assert.ok(!drawn().includes('ZVater'), 'the second partner\'s ancestors start folded');
});

test('focusing someone already on screen does not move the view', () => {
    const { ov, world } = overview();
    ov.show(9, { center: false });
    const before = world.style.transform;
    ['Schwester', 'Vater', 'Schwager'].forEach((name) => {
        ov.show(Object.values(family().people).find((p) => p.given_name === name).id, { center: false });
        assert.equal(world.style.transform, before, name);
    });
});

test('childless partners sit beside their spouse instead of founding their own tree', () => {
    const { ov, world, drawn, joined } = overview(childless());
    ov.show(13, { center: false });
    assert.deepEqual(drawn(), ['Ehefrau', 'Kind', 'Mutter', 'Vater', 'Witwe']);
    assert.ok(joined(10, 2), 'Kind – Ehefrau');
    assert.ok(joined(11, 13), 'Vater – Witwe');
    assert.ok(!/class="edge inlaw[^"]*\bc10\b/.test(world.innerHTML), 'Kind\'s parents stay the direct line');
});

/** Kind's grandfathers GV (father's side) and MV (mother's side) are brothers: their parents A + B come in twice. C is their sister. */
function collapse() {
    return build([[1, 'Kind'], [3, 'Vater'], [5, 'Mutter'], [6, 'GV'], [7, 'GM'], [8, 'MV'], [9, 'MM'], [10, 'A'], [11, 'B'], [12, 'AV'], [13, 'C']],
        [[1, 3, 5, [1]], [2, 6, 7, [3]], [3, 8, 9, [5]], [4, 10, 11, [6, 8, 13]], [5, 12, null, [10]]]);
}

test('an ancestor reached over two lines is drawn once, the second time as a reference without ancestors', () => {
    const { ov, world, drawn } = overview(collapse());
    ov.show(12, { center: false });
    assert.deepEqual(drawn().filter((n) => ['A', 'B', 'AV'].includes(n)), ['A', 'A', 'AV', 'B', 'B']);
    assert.equal(world.innerHTML.match(/data-ref[^>]*data-id="10"|data-id="10"[^>]*data-ref/g)?.length, 1, 'one of the two A cards is the reference');
});

test('the siblings of a collapsed couple\'s children are drawn once, with one toggle', () => {
    const { ov, world, drawn } = overview(collapse());
    ov.show(12, { center: false }); // AV: both lines up to A + B open
    ov.show(13, { center: false });
    assert.deepEqual(drawn().filter((n) => ['A', 'C'].includes(n)), ['A', 'A', 'C']);
    assert.equal(world.innerHTML.match(/data-fam="4"/g)?.length, 1);
});

test('the fold state survives a rebuild (reload, or turning the tree with o)', () => {
    const first = overview();
    first.ov.show(19, { center: false });
    const unfolded = first.drawn();
    const again = overview(family(), { keepStorage: true });
    again.ov.show(1, { center: false }); // Kind is always on screen: show() itself unfolds nothing
    assert.deepEqual(again.drawn(), unfolded);
});

test('the wheel zooms or pans as chosen; the choice is kept', () => {
    const { ov, world } = overview();
    ov.show(1, { center: false });
    const scale = () => world.style.transform.match(/scale\(([\d.]+)\)/)[1];
    const wheel = (deltaX, deltaY) => ov.el.listeners.wheel({ deltaMode: 0, deltaX, deltaY, ctrlKey: false, clientX: 400, clientY: 300, preventDefault() {} });
    const choose = () => ov.el.listeners.click({ target: { closest: (sel) => (sel === '[data-zoom]' ? { dataset: { zoom: 'wheel' } } : null) } });
    const label = () => ov.el.querySelector('.wheel-mode').textContent;

    let before = scale();
    wheel(0, 100); // looks like a mouse wheel
    assert.notEqual(scale(), before, 'auto: a mouse wheel zooms');
    assert.equal(label(), 'Rad: auto');

    choose();
    assert.equal(label(), 'Rad: Zoom');
    before = scale();
    wheel(3, 12.5); // looks like a trackpad
    assert.notEqual(scale(), before, 'zoom: even a trackpad zooms');

    choose();
    assert.equal(label(), 'Rad: Schieben');
    before = scale();
    wheel(0, 100);
    assert.equal(scale(), before, 'pan: even a mouse wheel pans');

    const again = overview(family(), { keepStorage: true });
    assert.equal(again.ov.el.querySelector('.wheel-mode').textContent, 'Rad: Schieben');
});

test('a wheel that counts in lines (Firefox) moves as far as one that counts in pixels', () => {
    const lines = (o) => o.ov.el.listeners.wheel({ deltaMode: 1, deltaX: 0, deltaY: 3, ctrlKey: false, clientX: 0, clientY: 0, preventDefault() {} });
    const view = (o) => o.world.style.transform.match(/translate\(([-\d.]+)px, ([-\d.]+)px\) scale\(([\d.]+)\)/).slice(1).map(Number);

    const zooming = overview(); // auto: line mode counts as a mouse wheel
    zooming.ov.show(1, { center: false });
    const k = view(zooming)[2];
    lines(zooming);
    assert.ok(Math.abs(view(zooming)[2] / k - Math.exp(-48 * 0.0015)) < 1e-9, 'three lines zoom like 48 px');

    localStorage.setItem('ahnen.wheel', 'pan');
    const panning = overview(family(), { keepStorage: true });
    panning.ov.show(1, { center: false });
    const y = view(panning)[1];
    lines(panning);
    assert.equal(y - view(panning)[1], 48, 'three lines pan 48 px');
});

test('a tree not connected to the first one stands in the generation of its era, not in the first one\'s', () => {
    const { ov, world } = overview(build(
        [[1, 'Kind', '1990'], [2, 'Vater', '1960'], [3, 'Mutter', '1962'], [4, 'Opa', '1930'],
            [10, 'Fremd', '1933'], [11, 'Ohne'], [12, 'Jung', '1935'], [13, 'Eltern', '1905']],
        [[1, 2, 3, [1]], [2, 4, null, [2]], [3, 13, null, [12]]],
    ));
    const place = () => Object.fromEntries([...world.innerHTML.matchAll(/<button [^>]*left:([\d.]+)px;top:([\d.]+)px[^>]*data-id="(\d+)"/g)]
        .map((m) => [m[3], { left: m[1], top: Number(m[2]) }]));
    ov.show(1, { center: false }); // everything folded: only Kind in the first tree
    const folded = place();
    [10, 11, 12].forEach((id) => assert.ok(folded[id].top > folded[1].top, `${id} beside Kind's tree, not in its column`));

    ov.show(4, { center: false }); // Opa on screen
    const column = Object.fromEntries(Object.entries(place()).map(([id, p]) => [id, p.left]));
    assert.equal(column[10], column[4], 'Fremd (1933) beside Opa (1930)');
    assert.equal(column[12], column[4], 'Jung (1935, parent 1905) beside Opa');
    assert.equal(column[11], column[1], 'no year: stays in the first row');
});
