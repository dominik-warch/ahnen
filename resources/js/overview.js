const W = 200, H = 74, M = 80; // keep in sync with .world .card in app.css
const MIN_K = 0.08, MAX_K = 2.5;

/**
 * Whole-family canvas laid out as a pedigree: every person's parents sit as a couple on the
 * ancestor side (right, or on top when vertical), subtrees packed tightly against each other.
 * Every branch can be folded. Free pan/zoom via one CSS transform.
 */
export function createOverview({ people, families, card, vertical = false }) {
    const SPAN = vertical ? W : H; // card size along the sibling axis
    const STEP = vertical ? H + 64 : W + 56; // distance between generations
    const GAP = vertical ? 14 : 10; // between the two partners of a couple
    const FAR = vertical ? 44 : 30; // between unrelated branches

    const parentsOf = (id) => {
        const f = families[people[id]?.parent_family_id];
        return f ? [f.p1, f.p2].filter((p) => people[p]) : [];
    };
    const ancestorsOf = (id, seen = new Set()) => {
        parentsOf(id).filter((p) => !seen.has(p)).forEach((p) => ancestorsOf(p, seen.add(p)));
        return seen;
    };
    const withChildren = new Set(Object.values(families).filter((f) => f.children.length).flatMap((f) => [f.p1, f.p2]));
    // shortcut: siblings of a line (all but the first child) are left off the canvas, they show in the panel; draw them once people add many
    const roots = Object.values(people)
        .filter((p) => !withChildren.has(p.id) && (families[p.parent_family_id]?.children[0] ?? p.id) === p.id)
        .map((p) => p.id);

    const foldable = Object.keys(people).map(Number).filter((id) => parentsOf(id).length);
    const collapsed = new Set(foldable); // start folded, the focused person's line gets unfolded in show()

    /** Places contours side by side as close as they fit; returns each one's offset and the merged contour. */
    function pack(contours, gap, far) {
        const offsets = [], merged = [];
        contours.forEach((c) => {
            const dx = offsets.length
                ? Math.max(...c.slice(0, merged.length).map((r, d) => merged[d].hi - r.lo + (d ? far : gap)))
                : 0;
            offsets.push(dx);
            c.forEach((r, d) => {
                merged[d] = merged[d]
                    ? { lo: Math.min(merged[d].lo, r.lo + dx), hi: Math.max(merged[d].hi, r.hi + dx) }
                    : { lo: r.lo + dx, hi: r.hi + dx };
            });
        });
        return { offsets, contour: merged };
    }

    function build(id, path) {
        const parents = collapsed.has(id) ? [] : parentsOf(id).filter((p) => !path.has(p)); // path guards bad data loops
        const subs = parents.map((p) => build(p, new Set(path).add(id)));
        const { offsets, contour } = pack(subs.map((s) => s.contour), GAP, FAR);
        const mid = subs.length ? (offsets[0] + offsets[offsets.length - 1]) / 2 : 0;
        return {
            id,
            kids: subs.map((s, i) => ({ node: s, dx: offsets[i] - mid })),
            contour: [{ lo: -SPAN / 2, hi: SPAN / 2 }, ...contour.map((r) => ({ lo: r.lo - mid, hi: r.hi - mid }))],
        };
    }

    let spots = [], gw = 0, gh = 0;
    function layout() {
        const trees = roots.map((id) => build(id, new Set()));
        const { offsets } = pack(trees.map((t) => t.contour), FAR * 2, FAR * 2);
        const raw = [];
        const place = (node, b, depth, child) => {
            const spot = { id: node.id, b, depth, child };
            raw.push(spot);
            node.kids.forEach((k) => place(k.node, b + k.dx, depth + 1, spot));
        };
        trees.forEach((t, i) => place(t, offsets[i], 0, null));
        const minB = Math.min(...raw.map((s) => s.b)) - SPAN / 2;
        const maxDepth = Math.max(...raw.map((s) => s.depth));
        raw.forEach((s) => {
            s.x = vertical ? s.b - minB + M : s.depth * STEP + W / 2 + M;
            s.y = vertical ? (maxDepth - s.depth) * STEP + H / 2 + M : s.b - minB + M;
        });
        spots = raw;
        gw = Math.max(...raw.map((s) => s.x)) + W / 2 + M;
        gh = Math.max(...raw.map((s) => s.y)) + H / 2 + M;
    }

    /** Elbow connector: child → bar between the generations → each parent. */
    function elbow(child, parents) {
        const cls = `edge c${child.id} ${parents.map((p) => `p${p.id}`).join(' ')}`;
        if (vertical) {
            const from = child.y - H / 2, to = parents[0].y + H / 2, mid = (from + to) / 2;
            const xs = [child.x, ...parents.map((p) => p.x)];
            return `<path class="${cls}" d="M${child.x},${from}V${mid}M${Math.min(...xs)},${mid}H${Math.max(...xs)}${parents.map((p) => `M${p.x},${mid}V${to}`).join('')}"/>`;
        }
        const from = child.x + W / 2, to = parents[0].x - W / 2, mid = (from + to) / 2;
        const ys = [child.y, ...parents.map((p) => p.y)];
        return `<path class="${cls}" d="M${from},${child.y}H${mid}M${mid},${Math.min(...ys)}V${Math.max(...ys)}${parents.map((p) => `M${mid},${p.y}H${to}`).join('')}"/>`;
    }

    function twig(s) {
        if (!parentsOf(s.id).length) return '';
        const shut = collapsed.has(s.id);
        const [x, y] = vertical ? [s.x, s.y - H / 2 - 14] : [s.x + W / 2 + 18, s.y]; // just outside the card, on the line to the parents
        const verb = shut ? 'aufklappen' : 'zuklappen';
        return `<button class="twig ${shut ? 'shut' : ''}" data-toggle="${s.id}" style="left:${x}px;top:${y}px"
            aria-label="Vorfahren ${verb}" title="Vorfahren ${verb}">${shut ? `+${ancestorsOf(s.id).size}` : '−'}</button>`;
    }

    const el = document.createElement('div');
    el.className = 'overview';
    el.innerHTML = `<div class="world"></div>
        <div class="zoom-ctl">
            <button data-zoom="in" aria-label="Hineinzoomen">+</button>
            <button data-zoom="out" aria-label="Herauszoomen">−</button>
            <button data-zoom="fit">Alles</button>
            <button data-zoom="fold" class="fold-all"></button>
        </div>`;
    const world = el.querySelector('.world');
    const view = { x: 0, y: 0, k: 1 };
    let fitted = false, focus = null;

    function draw() {
        layout();
        const byChild = new Map();
        spots.filter((s) => s.child).forEach((s) => byChild.set(s.child, [...(byChild.get(s.child) ?? []), s]));
        const edges = [...byChild].map(([child, parents]) => elbow(child, parents)).join('');
        const cards = spots.map((s) => card(people[s.id], 1)
            .replace('<button ', `<button style="left:${s.x - W / 2}px;top:${s.y - H / 2}px" `)).join('');
        world.style.width = `${gw}px`;
        world.style.height = `${gh}px`;
        el.querySelector('.fold-all').textContent = collapsed.size ? 'Alle ausklappen' : 'Alle einklappen';
        world.innerHTML = `<svg width="${gw}" height="${gh}" aria-hidden="true">${edges}</svg>${cards}${spots.map(twig).join('')}`;
        highlight();
    }
    function highlight() {
        if (focus === null) return;
        world.querySelectorAll(`.card[data-id="${focus}"]`).forEach((n) => n.classList.add('is-focus'));
        world.querySelectorAll(`.c${focus}, .p${focus}`).forEach((n) => n.classList.add('hot'));
    }
    const spotOf = (id) => spots.find((s) => s.id === id);

    function toggle(id) {
        const before = spotOf(id);
        collapsed.has(id) ? collapsed.delete(id) : collapsed.add(id);
        draw();
        const after = spotOf(id); // keep the clicked card still on screen while the tree reflows
        view.x -= (after.x - before.x) * view.k;
        view.y -= (after.y - before.y) * view.k;
        apply();
    }

    function apply(animate = false) {
        world.style.transition = animate ? 'transform .35s cubic-bezier(.2,.7,.2,1)' : 'none';
        world.style.transform = `translate(${view.x}px, ${view.y}px) scale(${view.k})`;
        world.classList.toggle('far', view.k < 0.5);
    }
    function zoomAt(cx, cy, factor, animate = false) {
        const k = Math.min(MAX_K, Math.max(MIN_K, view.k * factor));
        view.x = cx - (cx - view.x) * (k / view.k);
        view.y = cy - (cy - view.y) * (k / view.k);
        view.k = k;
        apply(animate);
    }
    function fit(animate = true) {
        const cw = el.clientWidth, ch = el.clientHeight;
        view.k = Math.min(cw / gw, ch / gh, 1);
        view.x = (cw - gw * view.k) / 2;
        view.y = (ch - gh * view.k) / 2;
        apply(animate);
    }
    function centerOn(id) {
        const s = spotOf(id);
        if (!s) return; // e.g. a sibling, which is not on the canvas
        view.k = Math.max(view.k, 0.7);
        view.x = el.clientWidth / 2 - s.x * view.k;
        view.y = el.clientHeight / 2 - s.y * view.k;
        apply(true);
    }

    // ---------- wheel: mouse wheel / pinch zooms, trackpad two-finger scroll pans ----------
    el.addEventListener('wheel', (e) => {
        e.preventDefault();
        const r = el.getBoundingClientRect();
        // shortcut: integer deltaY without deltaX ≈ mouse wheel; misreads some trackpads, add a setting if that bothers
        const isMouseWheel = e.deltaMode !== 0 || (e.deltaX === 0 && Number.isInteger(e.deltaY) && Math.abs(e.deltaY) >= 40);
        if (e.ctrlKey || isMouseWheel) {
            zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * (e.ctrlKey ? 0.01 : 0.0015)));
        } else {
            view.x -= e.deltaX;
            view.y -= e.deltaY;
            apply();
        }
    }, { passive: false });

    // ---------- drag to pan, two fingers to pinch ----------
    const pointers = new Map();
    let dragging = false, suppressClick = false, last = null;
    const mid = () => {
        const [a, b] = [...pointers.values()];
        return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.hypot(a.x - b.x, a.y - b.y) };
    };
    el.addEventListener('pointerdown', (e) => {
        if (e.target.closest('.zoom-ctl') || e.button !== 0) return;
        pointers.set(e.pointerId, { x: e.clientX, y: e.clientY, x0: e.clientX, y0: e.clientY });
        last = pointers.size === 2 ? mid() : null;
    });
    el.addEventListener('pointermove', (e) => {
        const p = pointers.get(e.pointerId);
        if (!p) return;
        if (!dragging && Math.hypot(e.clientX - p.x0, e.clientY - p.y0) > 4) {
            dragging = true;
            el.setPointerCapture(e.pointerId); // only once it is a drag, so plain clicks still reach the cards
            el.classList.add('dragging');
        }
        const dx = e.clientX - p.x, dy = e.clientY - p.y;
        p.x = e.clientX;
        p.y = e.clientY;
        if (!dragging) return;
        if (pointers.size === 2 && last) {
            const m = mid(), r = el.getBoundingClientRect();
            view.x += m.x - last.x;
            view.y += m.y - last.y;
            zoomAt(m.x - r.left, m.y - r.top, m.d / last.d);
            last = m;
        } else if (pointers.size === 1) {
            view.x += dx;
            view.y += dy;
            apply();
        }
    });
    const up = (e) => {
        pointers.delete(e.pointerId);
        last = pointers.size === 2 ? mid() : null;
        if (pointers.size === 0 && dragging) {
            dragging = false;
            suppressClick = true; // swallow the click a drag may end with, but only that one
            setTimeout(() => { suppressClick = false; });
            el.classList.remove('dragging');
        }
    };
    el.addEventListener('pointerup', up);
    el.addEventListener('pointercancel', up);
    el.addEventListener('click', (e) => {
        if (suppressClick) {
            suppressClick = false;
            e.stopPropagation();
            return;
        }
        const t = e.target.closest('[data-toggle]');
        if (t) {
            e.stopPropagation();
            toggle(Number(t.dataset.toggle));
            return;
        }
        const z = e.target.closest('[data-zoom]')?.dataset.zoom;
        if (z === 'fold') {
            const foldAll = !collapsed.size;
            collapsed.clear();
            if (foldAll) foldable.forEach((id) => collapsed.add(id));
            draw();
            fit();
        } else if (z === 'fit') fit();
        else if (z) zoomBy(z === 'in' ? 1.4 : 1 / 1.4);
    }, true);

    function zoomBy(factor) {
        zoomAt(el.clientWidth / 2, el.clientHeight / 2, factor, true);
    }

    return {
        el,
        /** Called after el is in the DOM. Unfolds any branch that hides the focused person. */
        show(focusId, { center }) {
            focus = focusId;
            const hiding = [...collapsed].filter((id) => ancestorsOf(id).has(focusId));
            hiding.forEach((id) => collapsed.delete(id));
            if (!spots.length || hiding.length) {
                draw();
            } else {
                world.querySelectorAll('.is-focus, .hot').forEach((n) => n.classList.remove('is-focus', 'hot'));
                highlight();
            }
            if (!fitted) {
                fitted = true;
                fit(false);
            } else if (center || hiding.length) {
                centerOn(focusId);
            }
        },
        fit,
        zoomBy,
    };
}
