import dagre from '@dagrejs/dagre';

const W = 200, H = 62;
const MIN_K = 0.08, MAX_K = 2.5;

/**
 * Whole-family canvas: dagre lays out every person and every family (as a small union dot),
 * ancestors to the right (or on top when vertical) like the Ahnentafel. Free pan/zoom via one CSS transform.
 */
export function createOverview({ people, families, card, vertical = false }) {
    const g = new dagre.graphlib.Graph();
    g.setGraph({ rankdir: vertical ? 'TB' : 'RL', nodesep: 14, ranksep: 34, marginx: 60, marginy: 60 });
    g.setDefaultEdgeLabel(() => ({}));
    Object.values(people).forEach((p) => g.setNode(`p${p.id}`, { width: W, height: H }));
    Object.values(families).forEach((f) => {
        g.setNode(`f${f.id}`, { width: 8, height: 8 });
        [f.p1, f.p2].filter((id) => people[id]).forEach((id) => g.setEdge(`p${id}`, `f${f.id}`, { f: f.id }));
        f.children.forEach((id) => g.setEdge(`f${f.id}`, `p${id}`, { f: f.id }));
    });
    dagre.layout(g);
    const { width: gw, height: gh } = g.graph();

    const edges = g.edges().map((e) => {
        const pts = g.edge(e).points, a = pts[0], b = pts[pts.length - 1], mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2;
        const c = vertical ? `${a.x},${my} ${b.x},${my}` : `${mx},${a.y} ${mx},${b.y}`;
        return `<path class="edge e-f${g.edge(e).f}" d="M${a.x},${a.y} C${c} ${b.x},${b.y}"/>`;
    }).join('');
    const dots = Object.values(families).map((f) => {
        const n = g.node(`f${f.id}`);
        return `<circle class="union-dot e-f${f.id}" cx="${n.x}" cy="${n.y}" r="3.5"/>`;
    }).join('');
    const cards = Object.values(people).map((p) => {
        const n = g.node(`p${p.id}`);
        return card(p, 1).replace('<button ', `<button style="left:${n.x - W / 2}px;top:${n.y - H / 2}px" `);
    }).join('');

    const el = document.createElement('div');
    el.className = 'overview';
    el.innerHTML = `<div class="world" style="width:${gw}px;height:${gh}px">
            <svg width="${gw}" height="${gh}" aria-hidden="true">${edges}${dots}</svg>${cards}
        </div>
        <div class="zoom-ctl">
            <button data-zoom="in" aria-label="Hineinzoomen">+</button>
            <button data-zoom="out" aria-label="Herauszoomen">−</button>
            <button data-zoom="fit">Alles</button>
        </div>`;
    const world = el.querySelector('.world');
    const view = { x: 0, y: 0, k: 1 };
    let fitted = false;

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
        const n = g.node(`p${id}`);
        view.k = Math.max(view.k, 0.7);
        view.x = el.clientWidth / 2 - n.x * view.k;
        view.y = el.clientHeight / 2 - n.y * view.k;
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
        const z = e.target.closest('[data-zoom]')?.dataset.zoom;
        if (z === 'fit') fit();
        else if (z) zoomBy(z === 'in' ? 1.4 : 1 / 1.4);
    }, true);

    function zoomBy(factor) {
        zoomAt(el.clientWidth / 2, el.clientHeight / 2, factor, true);
    }

    return {
        el,
        /** Called after el is in the DOM. */
        show(focusId, { center }) {
            world.querySelectorAll('.is-focus, .hot').forEach((n) => n.classList.remove('is-focus', 'hot'));
            world.querySelector(`.card[data-id="${focusId}"]`)?.classList.add('is-focus');
            const p = people[focusId];
            const fams = [p.parent_family_id, ...Object.values(families).filter((f) => f.p1 === p.id || f.p2 === p.id).map((f) => f.id)];
            fams.filter(Boolean).forEach((f) => world.querySelectorAll(`.e-f${f}`).forEach((n) => n.classList.add('hot')));
            if (!fitted) {
                fitted = true;
                fit(false);
            } else if (center) {
                centerOn(focusId);
            }
        },
        fit,
        zoomBy,
    };
}
