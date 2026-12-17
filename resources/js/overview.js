const W = 200, H = 74, M = 80; // keep in sync with .world .card in app.css
const MIN_K = 0.08, MAX_K = 2.5;

/**
 * Whole-family canvas laid out as a family tree. The direct lines ("line" people: everyone
 * childless that nobody else covers, plus all their ancestors) form the spine: parents sit as a
 * couple on the ancestor side (right, or on top when vertical). Each line family can also show
 * its other children with their partners and descendants (the side lines). Subtrees are packed
 * against each other by per-generation contours. Ancestors and side lines fold independently.
 * Partners who married into a side line can unfold their own ancestors; the tree makes room for them.
 */
export function createOverview({ people, families, card, vertical = false }) {
    const SPAN = vertical ? W : H; // card size along the sibling axis
    const STEP = vertical ? H + 80 : W + 96; // distance between generations, room for two toggles
    const GAP = vertical ? 14 : 10; // between partners
    const SIB = GAP * 2; // between siblings
    const FAR = vertical ? 44 : 30; // between unrelated branches

    const famList = Object.values(families);
    const parentsOf = (id) => {
        const f = families[people[id]?.parent_family_id];
        return f ? [f.p1, f.p2].filter((p) => people[p]) : [];
    };
    const unionsOf = (id) => famList.filter((f) => f.p1 === id || f.p2 === id);
    const partnerOf = (f, id) => (f.p1 === id ? f.p2 : f.p1);
    const ancestorsOf = (id, seen = new Set()) => {
        parentsOf(id).filter((p) => !seen.has(p)).forEach((p) => ancestorsOf(p, seen.add(p)));
        return seen;
    };
    const year = (date) => Number(date?.match(/\b(1\d{3}|20\d{2})\b/)?.[1] ?? NaN);
    const birth = (id) => year(people[id].birth_date) || Infinity;
    const byBirth = (ids) => [...ids].sort((a, b) => birth(a) - birth(b));

    // ---------- who forms the spine ----------
    const line = new Set(), covered = new Set(), roots = [];
    const beside = new Set(); // childless partners drawn next to a line or married-in person
    const join = (p) => { covered.add(p); beside.add(p); };
    const cover = (id) => unionsOf(id).forEach((f) => {
        const partner = partnerOf(f, id);
        if (!line.has(id)) [f.p1, f.p2].filter((p) => people[p]).forEach((p) => covered.add(p)); // side-line partners
        else if (!f.children.length && people[partner] && !covered.has(partner)) join(partner);
        f.children.filter((c) => !covered.has(c)).forEach((c) => { covered.add(c); cover(c); });
    });
    // in id order (the proband comes first), but people with known parents before those without, so a childless
    // spouse without ancestry joins their partner's line instead of founding the tree
    Object.values(people).sort((a, b) => !parentsOf(a.id).length - !parentsOf(b.id).length).forEach((p) => {
        if (covered.has(p.id) || unionsOf(p.id).some((f) => f.children.length)) return;
        if (unionsOf(p.id).some((f) => covered.has(partnerOf(f, p.id)))) return join(p.id); // their partner is drawn already
        roots.push(p.id);
        const spine = [p.id, ...ancestorsOf(p.id)];
        spine.forEach((id) => line.add(id));
        spine.forEach((id) => { covered.add(id); cover(id); });
    });

    // ---------- a separate tree stands in the generation of its era, not in the first tree's bottom row ----------
    const yearOf = (id) => year(people[id].birth_date) || year(people[id].death_date) - 30; // shortcut: only a death year is a guess ± a generation
    const median = (xs) => [...xs].sort((a, b) => a - b)[xs.length >> 1];
    /** Generation of each ancestor above root (root: 0). */
    const generations = (root) => {
        const gen = new Map([[root, 0]]);
        for (const [id, n] of gen) parentsOf(id).forEach((p) => gen.has(p) || gen.set(p, n + 1));
        return gen;
    };
    const eraYears = new Map(); // generation of the first tree → its line's years there
    (roots.length ? generations(roots[0]) : new Map()).forEach((g, id) => {
        if (Number.isFinite(yearOf(id))) eraYears.set(g, [...(eraYears.get(g) ?? []), yearOf(id)]);
    });
    const eras = [...eraYears].map(([g, ys]) => [g, median(ys)]);
    /** The first tree's generation for a year: the one born closest to it, 30 years a generation beyond its ends. */
    const genOfYear = (y) => {
        const [g, near] = eras.reduce((a, b) => (Math.abs(b[1] - y) < Math.abs(a[1] - y) ? b : a));
        return g + Math.round((near - y) / 30);
    };
    const lifts = roots.map((r, i) => {
        const guesses = i && eras.length ? [...generations(r)].filter(([id]) => Number.isFinite(yearOf(id))).map(([id, h]) => genOfYear(yearOf(id)) - h) : [];
        return guesses.length ? median(guesses) : 0; // no year anywhere: stays in the bottom row
    });

    const sideKids = (f) => f.children.filter((c) => !line.has(c));
    /** A line person's other families with children: the half-siblings of their line child (from family fam). */
    const halfFamsOf = (id, fam) => unionsOf(id).filter((f) => f !== fam && f.children.length && !f.children.some((c) => line.has(c)));
    const halfKids = (f) => [f.p1, f.p2].filter((p) => line.has(p)).flatMap((p) => halfFamsOf(p, f)).flatMap((h) => h.children);
    const sibCount = (f) => sideKids(f).length + halfKids(f).length;
    const foldable = Object.keys(people).map(Number).filter((id) => parentsOf(id).length); // line people and in-laws
    const sideFams = famList.filter((f) => f.children.some((c) => line.has(c)) && sibCount(f)).map((f) => f.id);

    // folding is kept per browser; everyone not stored as unfolded starts folded, show() opens the focused person's line
    const FOLD_KEY = 'ahnen.fold';
    const saved = (() => { try { return JSON.parse(localStorage.getItem(FOLD_KEY)) ?? {}; } catch { return {}; } })();
    const unfolded = new Set(saved.unfolded ?? []);
    const collapsed = new Set(foldable.filter((id) => !unfolded.has(id)));
    const openFams = new Set((saved.fams ?? []).filter((f) => families[f]));

    // ---------- contours: Map(generation → {lo, hi}) along the sibling axis ----------
    const shiftC = (c, dx, dd = 0) => new Map([...c].map(([d, r]) => [d + dd, { lo: r.lo + dx, hi: r.hi + dx }]));
    const merge = (a, b) => {
        const m = new Map(a);
        b.forEach((r, d) => {
            const o = m.get(d);
            m.set(d, o ? { lo: Math.min(o.lo, r.lo), hi: Math.max(o.hi, r.hi) } : r);
        });
        return m;
    };
    /** Smallest offset that puts b to the right of a in every shared generation (-Infinity if none is shared). */
    const clearance = (a, b, gapAt) => {
        let dx = -Infinity;
        b.forEach((r, d) => { if (a.has(d)) dx = Math.max(dx, a.get(d).hi - r.lo + gapAt(d)); });
        return dx;
    };
    function pack(contours, gapAt) {
        const offsets = [];
        let merged = new Map();
        contours.forEach((c) => {
            const dx = offsets.length ? Math.max(clearance(merged, c, gapAt), offsets.at(-1)) : 0;
            offsets.push(dx);
            merged = merge(merged, shiftC(c, dx));
        });
        return { offsets, contour: merged };
    }
    const cardContour = () => new Map([[0, { lo: -SPAN / 2, hi: SPAN / 2 }]]);

    // A block is { contour, emit(b, depth) → spot of its anchor person }; emit records spots and links.
    let raw = [], links = [], placed = new Set(); // placed: who got their ancestors (id) or siblings (`f${fam}`) drawn in this layout
    const spot = (id, b, depth) => {
        const s = { id, b, depth };
        raw.push(s);
        return s;
    };

    /** A side-line person with partners beside them and all descendants below. */
    function sideBlock(id, path) {
        const sub = new Set(path).add(id);
        const unions = unionsOf(id).map((f) => ({ f, partner: people[partnerOf(f, id)] ? partnerOf(f, id) : null }));
        const partners = unions.filter((u) => u.partner && !sub.has(u.partner));
        const kids = unions.flatMap((u) => byBirth(u.f.children.filter((c) => !sub.has(c))).map((c) => ({ f: u.f, b: sideBlock(c, sub) })));
        const pbs = partners.map((u) => lineBlock(u.partner, sub, 'right')); // married in: their ancestors fold like the line's
        const R = pack([cardContour(), ...pbs.map((p) => p.contour)], (d) => (d === 0 ? GAP : FAR));
        const K = pack(kids.map((k) => k.b.contour), (d) => (d === 0 ? SIB : FAR));
        const kidShift = kidsUnder(R.contour, K, R.offsets.at(-1) / 2);
        return {
            contour: merge(R.contour, shiftC(K.contour, kidShift, -1)),
            emit(b, depth) {
                const me = spot(id, b, depth);
                const partnerSpots = new Map(partners.map((u, i) => [u.f.id, pbs[i].emit(b + R.offsets[i + 1], depth)]));
                const kidSpots = kids.map((k, i) => ({ f: k.f, s: k.b.emit(b + kidShift + K.offsets[i], depth - 1) }));
                unions.forEach(({ f }) => {
                    const children = kidSpots.filter((k) => k.f === f).map((k) => k.s);
                    const parents = [me, partnerSpots.get(f.id)].filter(Boolean);
                    if (children.length || parents.length > 1) links.push({ parents, children });
                });
                return me;
            },
        };
    }

    /** Where packed children K go: centred on c, or past the parents' block where a child's in-laws reach up into it. */
    const kidsUnder = (top, K, c) => (K.offsets.length
        ? Math.max(c - (K.offsets[0] + K.offsets.at(-1)) / 2, clearance(top, shiftC(K.contour, 0, -1), () => FAR))
        : 0);

    /** Another family of line person id: the other partner beside them, the half-siblings below. */
    function halfBlock(f, id, sub) {
        const other = partnerOf(f, id);
        const partner = people[other] && !sub.has(other) ? other : null;
        const inner = new Set(sub).add(other);
        const kids = byBirth(f.children.filter((c) => !inner.has(c))).map((c) => sideBlock(c, inner));
        const K = pack(kids.map((k) => k.contour), (d) => (d === 0 ? SIB : FAR));
        const pb = partner && lineBlock(partner, sub, 'right');
        const top = pb ? pb.contour : new Map();
        const kidShift = kidsUnder(top, K, 0);
        return {
            half: true,
            contour: merge(top, shiftC(K.contour, kidShift, -1)),
            emit(b, depth, me) {
                const parents = [me, pb && pb.emit(b, depth)].filter(Boolean);
                const children = kids.map((k, i) => k.emit(b + kidShift + K.offsets[i], depth - 1));
                if (children.length || parents.length > 1) links.push({ parents, children, aside: true });
            },
        };
    }

    /**
     * A line person with their ancestors and, when their parents' family is open, their siblings.
     * side: where the siblings go — outward ('left' for a father, 'right' for a mother) so cousins
     * do not end up between a couple, or by birth order around the person ('both') for a root.
     * childFam: the family of their line child; when it is open, their other families sit between them and their siblings.
     */
    function lineBlock(id, path, side, childFam) {
        // pedigree collapse: someone met again over a second line is just a card pointing at the first
        if (placed.has(id)) return { contour: cardContour(), emit: (b, depth) => Object.assign(spot(id, b, depth), { ref: true }) };
        placed.add(id);
        const sub = new Set(path).add(id);
        const fam = families[people[id].parent_family_id];
        const parents = collapsed.has(id) ? [] : parentsOf(id).filter((p) => !sub.has(p)); // path guards bad data loops
        const pbs = parents.map((p, i) => lineBlock(p, sub, parents.length === 2 ? (i ? 'right' : 'left') : side, fam));
        const sibsHere = parents.length && openFams.has(fam.id) && !placed.has(`f${fam.id}`); // a collapsed couple shows them once
        if (sibsHere) placed.add(`f${fam.id}`);
        const sibs = sibsHere ? byBirth(sideKids(fam).filter((c) => !sub.has(c))) : [];
        const row = side === 'left' ? [...sibs, id] : side === 'right' ? [id, ...sibs] : byBirth([id, ...sibs]);
        const self = { contour: cardContour(), self: true };
        const rowBlocks = row.map((c) => (c === id ? self : sideBlock(c, sub)));
        const halves = childFam && openFams.has(childFam.id) ? halfFamsOf(id, childFam).map((f) => halfBlock(f, id, sub)) : [];
        const spouses = unionsOf(id).filter((f) => !f.children.length && beside.has(partnerOf(f, id))).map((f) => halfBlock(f, id, sub));
        rowBlocks.splice(rowBlocks.indexOf(self) + (side === 'left' ? 0 : 1), 0, ...(side === 'left' ? [...halves, ...spouses] : [...spouses, ...halves])); // spouses right beside them
        const S = pack(rowBlocks.map((r) => r.contour), (d) => (d === 0 ? SIB : FAR));
        const sx = S.offsets[rowBlocks.indexOf(self)];

        // order along the axis: father's block, the sibling row, mother's block
        const gapAt = (d) => (d === 1 ? GAP : FAR);
        const P = pbs.map((p) => shiftC(p.contour, 0, 1));
        let mx = P[1] ? clearance(P[0], P[1], gapAt) : 0;
        let dS = -sx, merged = shiftC(S.contour, dS);
        if (P[0]) {
            dS = Math.max(mx / 2 - sx, clearance(P[0], S.contour, gapAt)); // centred under the couple unless cousins are in the way
            merged = merge(P[0], shiftC(S.contour, dS));
            if (P[1]) {
                mx = Math.max(mx, clearance(merged, P[1], gapAt));
                merged = merge(merged, shiftC(P[1], mx));
            }
        }
        const anchor = dS + sx;
        return {
            contour: shiftC(merged, -anchor),
            emit(b, depth) {
                const base = b - anchor;
                const pSpots = pbs.map((p, i) => p.emit(base + (i ? mx : 0), depth + 1));
                const at = (i) => base + dS + S.offsets[i];
                const me = Object.assign(spot(id, at(rowBlocks.indexOf(self)), depth), { fold: true });
                const rowSpots = rowBlocks.map((r, i) => (r.self ? me : r.emit(at(i), depth, me)));
                const children = rowSpots.filter((s, i) => !rowBlocks[i].half);
                if (pSpots.length) links.push({ parents: pSpots, children, fam: fam.id, aside: !line.has(id), inlaw: !line.has(id) }); // in-laws: own, dashed bar
                return me;
            },
        };
    }

    let spots = [], drawnLinks = [], gw = 0, gh = 0;
    function layout() {
        raw = [];
        placed = new Set();
        links = [];
        const trees = roots.map((id) => lineBlock(id, new Set(), 'both'));
        // each tree right of everything before it: lifted to another generation, none may float in another's column
        let edge = -Infinity;
        trees.forEach((t, i) => {
            const rows = [...t.contour.values()];
            const b = i ? edge + FAR * 2 - Math.min(...rows.map((r) => r.lo)) : 0;
            edge = Math.max(edge, b + Math.max(...rows.map((r) => r.hi)));
            t.emit(b, lifts[i]);
        });
        const minB = Math.min(...raw.map((s) => s.b)) - SPAN / 2;
        const depths = raw.map((s) => s.depth), maxDepth = Math.max(...depths), minDepth = Math.min(...depths);
        const seen = new Map(); // key: the n-th card of a person, so a card can be followed from one layout to the next
        raw.forEach((s) => {
            seen.set(s.id, (seen.get(s.id) ?? -1) + 1);
            s.key = `${s.id}.${seen.get(s.id)}`;
            s.x = vertical ? s.b - minB + M : (s.depth - minDepth) * STEP + W / 2 + M;
            s.y = vertical ? (maxDepth - s.depth) * STEP + H / 2 + M : s.b - minB + M;
        });
        spots = raw;
        drawnLinks = links;
        gw = Math.max(...raw.map((s) => s.x)) + W / 2 + M;
        gh = Math.max(...raw.map((s) => s.y)) + H / 2 + M;
    }

    /** Elbow connector: each parent → bar between the generations → each child; partners without children get a plain line. */
    function elbow({ parents, children, aside, inlaw }) {
        const cls = `edge ${inlaw ? 'inlaw' : ''} ${children.map((c) => `c${c.id}`).join(' ')} ${parents.map((p) => `p${p.id}`).join(' ')}`;
        if (!children.length) {
            const [a, b] = [...parents].sort((p, q) => p.b - q.b); // a spouse may sit on either side
            return vertical
                ? `<path class="${cls}" d="M${a.x + W / 2},${a.y}H${b.x - W / 2}"/>`
                : `<path class="${cls}" d="M${a.x},${a.y + H / 2}V${b.y - H / 2}"/>`;
        }
        if (vertical) {
            const from = parents[0].y + H / 2, to = children[0].y - H / 2, mid = (from + to) / 2 - (aside ? 16 : 0); // own bar, apart from the line family's
            const xs = [...parents, ...children].map((s) => s.x);
            return `<path class="${cls}" d="${parents.map((p) => `M${p.x},${from}V${mid}`).join('')}M${Math.min(...xs)},${mid}H${Math.max(...xs)}${children.map((c) => `M${c.x},${mid}V${to}`).join('')}"/>`;
        }
        const from = parents[0].x - W / 2, to = children[0].x + W / 2, mid = (from + to) / 2 + (aside ? 16 : 0);
        const ys = [...parents, ...children].map((s) => s.y);
        return `<path class="${cls}" d="${parents.map((p) => `M${p.x - W / 2},${p.y}H${mid}`).join('')}M${mid},${Math.min(...ys)}V${Math.max(...ys)}${children.map((c) => `M${mid},${c.y}H${to}`).join('')}"/>`;
    }

    function twig(s) {
        if (!s.fold || !parentsOf(s.id).length) return '';
        const shut = collapsed.has(s.id);
        const [x, y] = vertical ? [s.x, s.y - H / 2 - 14] : [s.x + W / 2 + 18, s.y]; // just outside the card, on the line to the parents
        const verb = shut ? 'aufklappen' : 'zuklappen';
        return `<button class="twig ${shut ? 'shut' : ''}" data-toggle="${s.id}" style="left:${x}px;top:${y}px"
            aria-label="Vorfahren ${verb}" title="Vorfahren ${verb}">${shut ? `+${ancestorsOf(s.id).size}` : '−'}</button>`;
    }

    /** Sits on the bar under a couple and shows or hides that family's side lines. */
    function sibTwig({ parents, children, fam }) {
        if (!fam || !sideFams.includes(fam) || parents.some((p) => p.ref)) return ''; // one toggle, at the full couple
        const open = openFams.has(fam);
        const n = sibCount(families[fam]);
        const c = parents.reduce((sum, p) => sum + (vertical ? p.x : p.y), 0) / parents.length;
        const between = ((vertical ? parents[0].y + H / 2 : parents[0].x - W / 2) + (vertical ? children[0].y - H / 2 : children[0].x + W / 2)) / 2;
        const [x, y] = vertical ? [c, between] : [between, c];
        const label = open ? 'Geschwister verbergen' : `${n} Geschwister zeigen`;
        return `<button class="twig sib ${open ? '' : 'shut'}" data-fam="${fam}" style="left:${x}px;top:${y}px"
            aria-label="${label}" title="${label}">${open ? '−' : `+${n}`}</button>`;
    }

    const el = document.createElement('div');
    el.className = 'overview';
    el.innerHTML = `<div class="world"></div>
        <div class="zoom-ctl">
            <button data-zoom="in" aria-label="Hineinzoomen">+</button>
            <button data-zoom="out" aria-label="Herauszoomen">−</button>
            <button data-zoom="fit">Alles</button>
            <button data-zoom="fold" class="fold-all"></button>
            <button data-zoom="wheel" class="wheel-mode" title="Was das Mausrad tut. Strg + Rad und zwei Finger zoomen immer."></button>
        </div>`;
    const world = el.querySelector('.world');

    // the wheel: guessed per event (auto), or always zoom / always pan when the guess misreads this mouse or trackpad
    const WHEEL = { auto: 'Rad: auto', zoom: 'Rad: Zoom', pan: 'Rad: Schieben' };
    let wheelMode = (() => { try { return localStorage.getItem('ahnen.wheel'); } catch { return null; } })();
    if (!WHEEL[wheelMode]) wheelMode = 'auto';
    const showWheelMode = () => { el.querySelector('.wheel-mode').textContent = WHEEL[wheelMode]; };
    showWheelMode();
    const view = { x: 0, y: 0, k: 1 };
    let fitted = false, focus = null;
    const allOpen = () => !collapsed.size && sideFams.every((f) => openFams.has(f));

    function draw() {
        try {
            localStorage.setItem(FOLD_KEY, JSON.stringify({ unfolded: foldable.filter((id) => !collapsed.has(id)), fams: [...openFams] }));
        } catch { /* private window: just not remembered */ }
        layout();
        const edges = drawnLinks.map(elbow).join('');
        const cards = spots.map((s) => card(people[s.id], 1)
            .replace('<button ', `<button ${s.ref ? 'data-ref title="Kommt mehrfach vor, Vorfahren beim ersten Vorkommen" ' : ''}style="left:${s.x - W / 2}px;top:${s.y - H / 2}px" `)).join('');
        world.style.width = `${gw}px`;
        world.style.height = `${gh}px`;
        el.querySelector('.fold-all').textContent = allOpen() ? 'Alle einklappen' : 'Alle ausklappen';
        world.innerHTML = `<svg width="${gw}" height="${gh}" aria-hidden="true">${edges}</svg>${cards}${spots.map(twig).join('')}${drawnLinks.map(sibTwig).join('')}`;
        highlight();
    }
    function highlight() {
        if (focus === null) return;
        world.querySelectorAll(`.card[data-id="${focus}"]`).forEach((n) => n.classList.add('is-focus'));
        world.querySelectorAll(`.c${focus}, .p${focus}`).forEach((n) => n.classList.add('hot'));
    }
    const spotOf = (id) => spots.find((s) => s.id === id && !s.ref); // a reference always has its full card in the same layout

    /** Changes the folding, redraws, and keeps the given person still on screen while the tree reflows. */
    function refold(anchorId, change) {
        const before = spotOf(anchorId);
        const old = new Map(spots.map((s) => [s.key, s])), oldView = { ...view };
        change();
        draw();
        const after = spotOf(anchorId);
        if (before && after) {
            view.x -= (after.x - before.x) * view.k;
            view.y -= (after.y - before.y) * view.k;
        }
        apply();
        glide(old, oldView);
    }

    /** Cards run from where they were on screen to their new place, new ones fade in; lines and buttons fade in at the end. */
    function glide(old, oldView) {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const timing = { duration: 300, easing: 'cubic-bezier(.2,.7,.2,1)' };
        world.querySelectorAll('.card').forEach((node, i) => { // cards are rendered in spot order
            const s = spots[i], o = old.get(s.key);
            if (!o) return node.animate({ opacity: [0, 1] }, timing);
            const dx = (oldView.x - view.x) / view.k + o.x - s.x, dy = (oldView.y - view.y) / view.k + o.y - s.y;
            if (dx || dy) node.animate({ translate: [`${dx}px ${dy}px`, '0 0'] }, timing); // translate: hover owns transform
        });
        world.querySelectorAll('svg, .twig').forEach((node) => node.animate({ opacity: [0, 1] }, { ...timing, easing: 'ease-in' }));
    }
    const flip = (set, v) => (set.has(v) ? set.delete(v) : set.add(v));

    /** The line child whose open family shows f: f's own line child, or for a half family that of its line partner. */
    const lineKidOf = (f) => f.children.find((c) => line.has(c))
        ?? (f.children.length // a childless marriage hangs off nobody's family
            ? [f.p1, f.p2].filter((p) => line.has(p)).flatMap((p) => unionsOf(p)).flatMap((u) => u.children).find((c) => line.has(c))
            : undefined);

    /** Opens whatever hides id: the side-line family it hangs off and the folded ancestors above that. Returns whether anything changed. */
    function reveal(id) {
        let cur = id, opened = false;
        // an in-law's ancestor: start from the nearest descendant who is drawn
        const down = [id];
        for (let i = 0; i < down.length && i < 1000; i++) {
            if (covered.has(down[i]) || line.has(down[i])) {
                cur = down[i];
                break;
            }
            unionsOf(down[i]).forEach((f) => down.push(...f.children));
        }
        for (let i = 0; i < 100 && people[cur] && !line.has(cur); i++) {
            const fam = families[people[cur].parent_family_id];
            const lineKid = [fam, ...unionsOf(cur)].filter(Boolean).map(lineKidOf).find(Boolean); // also: married a line person
            if (lineKid) {
                const lf = people[lineKid].parent_family_id;
                opened = !openFams.has(lf) || collapsed.has(lineKid);
                openFams.add(lf);
                collapsed.delete(lineKid);
                cur = lineKid;
                break;
            }
            // climb via a parent that is itself on a side line, else via a partner (married in)
            const next = fam && [fam.p1, fam.p2].find((p) => covered.has(p));
            cur = next ?? unionsOf(cur).map((f) => partnerOf(f, cur)).find((p) => covered.has(p) && p !== cur);
        }
        const hiding = [...collapsed].filter((a) => ancestorsOf(a).has(cur) || ancestorsOf(a).has(id));
        hiding.forEach((a) => collapsed.delete(a));
        return opened || hiding.some((a) => spotOf(a)?.fold); // unfolding someone without a fold button on screen changes nothing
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
        if (!s) return; // someone not connected to any line
        view.k = Math.max(view.k, 0.7);
        view.x = el.clientWidth / 2 - s.x * view.k;
        view.y = el.clientHeight / 2 - s.y * view.k;
        apply(true);
    }

    // ---------- wheel: mouse wheel / pinch zooms, trackpad two-finger scroll pans ----------
    el.addEventListener('wheel', (e) => {
        e.preventDefault();
        const r = el.getBoundingClientRect();
        // integer deltaY without deltaX ≈ mouse wheel; some trackpads look the same, hence the switch
        const isMouseWheel = e.deltaMode !== 0 || (e.deltaX === 0 && Number.isInteger(e.deltaY) && Math.abs(e.deltaY) >= 40);
        const px = e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? el.clientHeight : 1; // Firefox may count lines or pages
        if (e.ctrlKey || (wheelMode === 'auto' ? isMouseWheel : wheelMode === 'zoom')) {
            zoomAt(e.clientX - r.left, e.clientY - r.top, Math.exp(-e.deltaY * px * (e.ctrlKey ? 0.01 : 0.0015)));
        } else {
            view.x -= e.deltaX * px;
            view.y -= e.deltaY * px;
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
        const ref = e.target.closest('[data-ref]');
        if (ref) centerOn(Number(ref.dataset.id)); // to the first occurrence; the click goes on to focus the person
        const t = e.target.closest('[data-toggle]');
        if (t) {
            e.stopPropagation();
            const id = Number(t.dataset.toggle);
            refold(id, () => flip(collapsed, id));
            return;
        }
        const sib = e.target.closest('[data-fam]');
        if (sib) {
            e.stopPropagation();
            const fam = Number(sib.dataset.fam);
            refold(families[fam].children.find((c) => line.has(c)), () => flip(openFams, fam));
            return;
        }
        const z = e.target.closest('[data-zoom]')?.dataset.zoom;
        if (z === 'fold') {
            const foldAll = allOpen();
            collapsed.clear();
            openFams.clear();
            if (foldAll) foldable.forEach((id) => collapsed.add(id));
            else sideFams.forEach((f) => openFams.add(f));
            draw();
            fit();
        } else if (z === 'wheel') {
            const modes = Object.keys(WHEEL);
            wheelMode = modes[(modes.indexOf(wheelMode) + 1) % modes.length];
            try { localStorage.setItem('ahnen.wheel', wheelMode); } catch { /* private window: just not remembered */ }
            showWheelMode();
        } else if (z === 'fit') fit();
        else if (z) zoomBy(z === 'in' ? 1.4 : 1 / 1.4);
    }, true);

    function zoomBy(factor) {
        zoomAt(el.clientWidth / 2, el.clientHeight / 2, factor, true);
    }

    return {
        el,
        /** Draws the cards again after a person's data changed; the camera stays. */
        redraw: draw,
        /** Called after el is in the DOM. Unfolds whatever hides the focused person. */
        show(focusId, { center }) {
            focus = focusId;
            const changed = reveal(focusId);
            if (!spots.length || changed) {
                draw();
            } else {
                world.querySelectorAll('.is-focus, .hot').forEach((n) => n.classList.remove('is-focus', 'hot'));
                highlight();
            }
            if (!fitted) {
                fitted = true;
                fit(false);
            } else if (center || changed) {
                centerOn(focusId);
            }
        },
        fit,
        zoomBy,
    };
}
