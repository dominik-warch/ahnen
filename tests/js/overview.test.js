import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createOverview } from '../../resources/js/overview.js';

// Just enough DOM for createOverview: every element keeps its style and innerHTML, one stand-in child per selector.
const element = () => {
    const children = {};
    return {
        style: {}, innerHTML: '', textContent: '', clientWidth: 800, clientHeight: 600,
        classList: { add() {}, remove() {}, toggle() {} },
        querySelector: (sel) => (children[sel] ??= element()), querySelectorAll: () => [], addEventListener() {},
    };
};
globalThis.document = { createElement: element };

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
    const people = Object.fromEntries(rows.map(([id, given_name]) => [id, { id, given_name, parent_family_id: null }]));
    const families = Object.fromEntries(fams.map(([id, p1, p2, children]) => [id, { id, p1, p2, children }]));
    Object.values(families).forEach((f) => f.children.forEach((c) => { people[c].parent_family_id = f.id; }));
    return { people, families };
}

function overview({ people, families } = family()) {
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
