import { createOverview } from './overview';

const { people, families, sources, factTypes, familyFactTypes } = JSON.parse(document.getElementById('tree-data').textContent);
const csrf = document.querySelector('meta[name=csrf-token]').content;
const GENERATIONS = 4;

const chart = document.getElementById('chart');
const panel = document.getElementById('panel');
const q = document.getElementById('q');
const results = document.getElementById('results');

const params = new URLSearchParams(location.search);
const initial = Number(params.get('p'));
let focusId = people[initial] ? initial : Number(Object.keys(people)[0]);
let mode = params.get('v') === 'gesamt' ? 'gesamt' : 'tafel';
let editing = false; // the notes
let editingFacts = null; // whose data points the editor holds: { kind: 'people' | 'families', id }
let removedFacts = []; // ids taken out in the open editor
// orientation is a per-viewer preference, not part of the shared link
const stored = (k) => { try { return localStorage.getItem(k); } catch { return null; } };
let dir = stored('ahnen.dir') === 'v' ? 'v' : 'h';
let overview = null;
const url = () => `?p=${focusId}${mode === 'gesamt' ? '&v=gesamt' : ''}`;

// ---------- data helpers ----------
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const year = (d) => d?.match(/\b(1\d{3}|20\d{2})\b/)?.[1] ?? '';
// "nach 06.07.1884" → "n. 1884", "03.04.1858 (?)" → "1858?": never shorten a fuzzy date into a precise-looking one
const fuzzyYear = (d) => {
    const y = year(d);
    if (!y) return '';
    const q = d.match(/^\s*(nach|vor|um|ca\.?|etwa)\b/i)?.[1].toLowerCase();
    const prefix = { nach: 'n. ', vor: 'v. ', um: 'um ', 'ca.': 'ca. ', ca: 'ca. ', etwa: 'ca. ' }[q] ?? '';
    return prefix + y + (d.includes('?') ? '?' : '');
};
const fullName = (p) => [p.given_name, p.surname].filter(Boolean).join(' ') || '(unbekannt)';
const norm = (s) => s.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
const life = (p) => {
    const b = fuzzyYear(p.birth_date), d = fuzzyYear(p.death_date);
    if (b && d) return `${b} – ${d}`;
    return b ? `* ${b}` : d ? `† ${d}` : '';
};
const parentsOf = (p) => {
    const f = families[p?.parent_family_id];
    return f ? [people[f.p1], people[f.p2]] : [];
};
const unionsOf = (id) => Object.values(families).filter((f) => f.p1 === id || f.p2 === id);
const childrenOf = (id) => unionsOf(id).flatMap((f) => f.children.map((c) => people[c]));
const siblingsOf = (p) => (families[p.parent_family_id]?.children ?? []).filter((c) => c !== p.id).map((c) => people[c]);

// ---------- pedigree chart ----------
function card(p, gen) {
    const more = gen === GENERATIONS - 1 && parentsOf(p).some(Boolean);
    return `<button class="card ${p.sex ? 'sex-' + p.sex : ''} ${gen === 0 ? 'is-focus' : ''}" data-id="${p.id}" style="view-transition-name:p${p.id}">
        <span class="given">${esc(p.given_name ?? '')}</span>
        <span class="sur">${esc(p.surname ?? '')}</span>
        <span class="meta">${life(p) ? `<span>${esc(life(p))}</span>` : ''}${p.birth_place ? `<span class="place">${esc(p.birth_place)}</span>` : ''}</span>
        ${more ? '<span class="more" title="weitere Vorfahren">›</span>' : ''}
    </button>`;
}

function node(p, gen, role) {
    if (!p) return `<div class="node"><div class="card ghost">${role} unbekannt</div></div>`;
    const [fa, mo] = parentsOf(p);
    const parents = gen < GENERATIONS - 1 && (fa || mo)
        ? `<div class="parents">${node(fa, gen + 1, 'Vater')}${node(mo, gen + 1, 'Mutter')}</div>`
        : '';
    return `<div class="node">${card(p, gen)}${parents}</div>`;
}

// ---------- detail panel ----------
const chip = (p) => `<button class="chip ${p.sex ? 'sex-' + p.sex : ''}" data-id="${p.id}">${esc(fullName(p))}${life(p) ? ` <small>${esc(life(p))}</small>` : ''}</button>`;
const chips = (list) => list.filter(Boolean).map(chip).join('');
const wrapChips = (list) => { const c = chips(list); return c && `<div class="chips">${c}</div>`; };
// evidence status of a data point: glyph + label (the label is also the tooltip and the screen-reader text)
const STATUS = { proven: ['✓', 'Belegt'], hint: ['~', 'Indiz'], unchecked: ['?', 'Ungeprüft'], disproven: ['✕', 'Widerlegt'] };
const badge = (status) => `<span class="st st-${status}" title="${STATUS[status][1]}" role="img" aria-label="${STATUS[status][1]}">${STATUS[status][0]}</span>`;
// each parent with how well the link to them is backed, when that is known
const parentChips = (p) => {
    const status = [p.parent1_status, p.parent2_status];
    const c = parentsOf(p).map((q, i) => q && chip(q).replace(/<\/button>$/, `${status[i] ? ` ${badge(status[i])}` : ''}</button>`)).filter(Boolean).join('');
    return c && `<div class="chips">${c}</div>`;
};
const sourceLinks = (ids) => ids.map((id) => sources[id]).filter(Boolean).map((src) => `<span class="src">
        <a href="${esc(src.url ?? src.edit_url)}" target="_blank" rel="noopener" title="${esc(src.description ?? '')}">${esc(src.title)}</a>${src.file_url ? ` <a href="${esc(src.file_url)}" target="_blank" rel="noopener">Datei</a>` : ''}
    </span>`).join('');
// "Klempner · 1890 · Köln" / "03.04.1858 · Badorf"; on a timeline the date sits in its own column
const factValue = (v, timeline = false) => {
    const main = timeline ? [v.value, v.place] : [v.value, v.date, v.place];
    return `<span class="fv ${v.status === 'disproven' ? 'is-disproven' : ''}">${main.filter(Boolean).map(esc).join(' · ')} ${badge(v.status)}</span>`
        + (v.note ? `<span class="fnote">${esc(v.note)}</span>` : '')
        + (v.sources.length ? `<span class="srcs">${sourceLinks(v.sources)}</span>` : '');
};
// names already head the panel: list them only when there is more to say (variants, evidence, sources, a note)
const worthListing = (f) => !['given_name', 'surname'].includes(f.type) || f.values.length > 1 || f.values.some((v) => v.status !== 'unchecked' || v.sources.length || v.note);
const factList = (facts) => {
    const rows = (facts ?? []).filter(worthListing).map((f) => {
        if (f.timeline) {
            return `<div class="fact"><dt>${esc(f.label)}</dt><dd><ol class="timeline">${f.values.map((v) =>
                `<li><span class="when">${esc(v.date ?? '')}</span><span>${factValue(v, true)}</span></li>`).join('')}</ol></dd></div>`;
        }
        const [main, ...variants] = f.values;
        return `<div class="fact"><dt>${esc(f.label)}</dt><dd>${factValue(main)}${variants.length
            ? `<ul class="variants">${variants.map((v) => `<li><span class="muted">auch</span> ${factValue(v)}</li>`).join('')}</ul>` : ''}</dd></div>`;
    }).join('');
    return rows && `<dl class="facts">${rows}</dl>`;
};
const group = (title, body) => body ? `<section class="group"><h2>${title}</h2>${body}</section>` : '';

// ---------- data point editor: one card per data point, saved as the person's whole list ----------
const options = (pairs, selected) => pairs.map(([value, label]) => `<option value="${esc(value)}" ${value === selected ? 'selected' : ''}>${esc(label)}</option>`).join('');
const forFamily = () => editingFacts?.kind === 'families';
const factCard = (v = { type: forFamily() ? 'marriage' : 'residence', status: 'unchecked', sources: [] }) => `<fieldset class="fe" data-fact-id="${v.id ?? ''}">
        <div class="fe-head">
            <select name="type" aria-label="Art">${options(Object.entries(forFamily() ? familyFactTypes : factTypes), v.type)}</select>
            <select name="status" aria-label="Beleg">${options(Object.entries(STATUS).map(([k, [, label]]) => [k, label]), v.status)}</select>
            <button type="button" class="fe-del" data-action="fact-remove" aria-label="Datenpunkt entfernen" title="Entfernen">✕</button>
        </div>
        <input name="value" value="${esc(v.value ?? '')}" placeholder="Wert / Bemerkung" aria-label="Wert">
        <div class="fe-pair">
            <input name="date" value="${esc(v.date ?? '')}" placeholder="Datum, z. B. um 1890" aria-label="Datum">
            <input name="place" value="${esc(v.place ?? '')}" placeholder="Ort" aria-label="Ort">
        </div>
        <input name="note" value="${esc(v.note ?? '')}" placeholder="Anmerkung" aria-label="Anmerkung">
        <label class="fe-primary"><input type="checkbox" name="is_primary" ${v.is_primary ? 'checked' : ''}> Hauptwert</label>
        <div class="fe-src" data-sources="${v.sources.join(',')}">
            <span class="fe-src-list">${sourceChips(v.sources)}</span>
            <input class="fe-src-add" list="source-list" placeholder="+ Quelle zuordnen" aria-label="Quelle zuordnen">
        </div>
    </fieldset>`;
const sourceChips = (ids) => ids.map((id) => `<span class="src-chip">${esc(sources[id]?.title ?? `#${id}`)}<button type="button" data-action="src-remove" data-src="${id}" aria-label="Quelle abnehmen" title="Abnehmen">✕</button></span>`).join('');
/** The source ids a card holds, kept on its data-sources attribute while editing. */
const cardSources = (card, ids) => {
    const box = card.querySelector('.fe-src');
    if (ids) {
        box.dataset.sources = ids.join(',');
        box.querySelector('.fe-src-list').innerHTML = sourceChips(ids);
    }
    return box.dataset.sources ? box.dataset.sources.split(',').map(Number) : [];
};
// suggestions end in "· #id" so the chosen one is known even when two sources share a title
const factEditor = (facts) => `<div class="fact-editor">
        <datalist id="source-list">${Object.values(sources).map((src) => `<option value="${esc(src.title)} · #${src.id}">`).join('')}</datalist>
        <div class="fe-list">${(facts ?? []).flatMap((f) => f.values.map((v) => factCard({ ...v, type: f.type }))).join('')}</div>
        <div class="note-actions">
            <button class="btn" data-action="fact-add">+ Datenpunkt</button>
            <button class="btn primary" data-action="facts-save">Speichern <kbd>Strg ↵</kbd></button>
            <button class="btn" data-action="facts-cancel">Abbrechen <kbd>Esc</kbd></button>
            <span class="hint">Neuer Titel legt eine Quelle an, „Buch › Seite“ darunter</span>
        </div>
    </div>`;

function renderPanel() {
    const p = people[focusId];
    const unions = unionsOf(p.id).map((f) => {
        const partner = people[f.p1 === p.id ? f.p2 : f.p1];
        const kids = chips(f.children.map((c) => people[c]));
        const meta = editingFacts?.kind === 'families' && editingFacts.id === f.id
            ? factEditor(f.facts)
            : `<div class="union-meta">${factList(f.facts)}${editingFacts ? '' : `<button class="link-btn" data-action="facts-edit" data-family="${f.id}">Heirat bearbeiten</button>`}</div>`;
        return `<div class="union">
            ${partner ? chip(partner) : '<span class="muted">Partner unbekannt</span>'}
            ${meta}
            ${kids ? `<div class="chips kids">${kids}</div>` : ''}
        </div>`;
    }).join('');

    const notes = editing
        ? `<textarea id="notes-input" rows="14" aria-label="Notiz (Markdown)">${esc(p.notes ?? '')}</textarea>
           <div class="note-actions">
             <button class="btn primary" data-action="save">Speichern <kbd>Strg ↵</kbd></button>
             <button class="btn" data-action="cancel">Abbrechen <kbd>Esc</kbd></button>
             <span class="hint">Markdown, [[Wikilinks]] öffnen Obsidian</span>
           </div>`
        : `<div class="notes prose">${p.notes_html || '<p class="muted">Noch keine Notiz.</p>'}</div>
           <button class="btn" data-action="edit">Notiz bearbeiten <kbd>e</kbd></button>`;

    panel.innerHTML = `
        <header class="person">
            <p class="given">${esc(p.given_name ?? '')}</p>
            <h1>${esc(p.surname ?? '(unbekannt)')}</h1>
            ${p.occupation ? `<p class="muted">${esc(p.occupation)}</p>` : ''}
        </header>
        ${editingFacts?.kind === 'people' ? factEditor(p.facts) : `${factList(p.facts)}${editingFacts ? '' : '<button class="btn" data-action="facts-edit">Datenpunkte bearbeiten <kbd>d</kbd></button>'}`}
        ${group('Eltern', parentChips(p))}
        ${group('Partner & Kinder', unions)}
        ${group('Geschwister', wrapChips(siblingsOf(p)))}
        <section class="group"><h2>Notizen</h2>${notes}</section>
        <a class="edit-link" href="${esc(p.edit_url)}">In der Verwaltung bearbeiten ↗</a>`;

    panel.querySelectorAll('.notes a[href^="http"]').forEach((a) => Object.assign(a, { target: '_blank', rel: 'noopener' }));
    if (editingFacts) panel.querySelector('.fact-editor input[name=value]')?.focus();
    if (editing) {
        const ta = document.getElementById('notes-input');
        ta.focus();
        ta.setSelectionRange(ta.value.length, ta.value.length);
    }
}

function render({ center = true } = {}) {
    const p = people[focusId];
    if (!p) return; // empty tree: the welcome text stays
    document.title = `${fullName(p)} · Ahnen`;
    document.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.mode === mode));
    document.querySelectorAll('[data-dir]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.dir === dir));
    document.querySelectorAll('.k-up').forEach((k) => { k.textContent = dir === 'v' ? '↑' : '→'; });
    document.querySelectorAll('.k-down').forEach((k) => { k.textContent = dir === 'v' ? '↓' : '←'; });
    chart.classList.toggle('is-overview', mode === 'gesamt');
    if (mode === 'gesamt') {
        overview ??= createOverview({ people, families, card, vertical: dir === 'v' });
        if (overview.el.parentNode !== chart) chart.replaceChildren(overview.el);
        overview.show(focusId, { center });
        renderPanel();
        return;
    }
    const draw = () => {
        chart.innerHTML = `<div class="tree ${dir === 'v' ? 'vertical' : ''}">${node(p, 0)}</div>`;
        chart.querySelector('.is-focus').scrollIntoView({ block: 'nearest', inline: 'center' });
        renderPanel();
    };
    document.startViewTransition && !matchMedia('(prefers-reduced-motion: reduce)').matches
        ? document.startViewTransition(draw)
        : draw();
}

/** center: false when the click came from the canvas, so the camera stays where the user put it. */
function go(id, { push = true, center = true } = {}) {
    if (!people[id] || id === focusId) return;
    focusId = id;
    editing = false;
    editingFacts = null;
    if (push) history.pushState({ id, mode }, '', url());
    render({ center });
}

function setMode(m) {
    if (m === mode) return;
    mode = m;
    history.replaceState({ id: focusId, mode }, '', url());
    render({ center: false });
}

function setDir(d) {
    if (d === dir) return;
    dir = d;
    try { localStorage.setItem('ahnen.dir', d); } catch { /* private window: just not remembered */ }
    overview = null; // layout depends on the direction, rebuild on next show
    render({ center: false });
}

async function saveNotes() {
    const ta = document.getElementById('notes-input');
    const res = await fetch(`/people/${focusId}/notes`, {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ notes: ta.value }),
    });
    if (!res.ok) {
        // keep the textarea (and the user's text) on screen when saving fails
        alert(`Speichern fehlgeschlagen (${res.status}). Der Text bleibt im Editor.`);
        return;
    }
    people[focusId] = await res.json();
    editing = false;
    renderPanel();
}

/** Sends only what changed in the editor: data points added or corrected elsewhere since the page loaded stay as they are. */
async function saveFacts() {
    // a title typed but not yet taken in (Save clicked or Ctrl+Enter pressed right after typing) still counts
    panel.querySelectorAll('.fe-src-add').forEach((input) => input.value.trim() && addTypedSource(input));
    await sourcesPending;
    const FIELDS = ['type', 'status', 'value', 'date', 'place', 'note'];
    const { kind, id } = editingFacts;
    const store = kind === 'people' ? people : families;
    const loaded = new Map((store[id].facts ?? []).flatMap((f) => f.values.map((v) => [v.id, { ...v, type: f.type }])));
    const sameSources = (a, b) => [...a].sort().join() === [...b].sort().join();
    const changed = (row) => {
        const before = loaded.get(row.id);
        return !before || FIELDS.some((k) => (before[k] ?? '') !== row[k]) || Boolean(before.is_primary) !== row.is_primary
            || !sameSources(before.sources, row.sources);
    };
    const facts = [...panel.querySelectorAll('.fact-editor .fe')].map((fs) => ({
        id: Number(fs.dataset.factId) || null,
        ...Object.fromEntries(FIELDS.map((name) => [name, fs.querySelector(`[name=${name}]`).value])),
        is_primary: fs.querySelector('[name=is_primary]').checked,
        sources: cardSources(fs),
    })).filter(changed)
        // unchanged sources are left out, so the server keeps any attached elsewhere since the page loaded
        .map((row) => (row.id && sameSources(loaded.get(row.id).sources, row.sources) ? { ...row, sources: undefined } : row));
    const res = await fetch(`/${kind}/${id}/facts`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ facts, removed: removedFacts }),
    });
    if (!res.ok) {
        // the editor and everything typed stay on screen
        const reason = res.status === 422 ? Object.values((await res.json()).errors ?? {})[0]?.[0] : null;
        alert(`Speichern fehlgeschlagen (${reason ?? res.status}). Die Eingaben bleiben stehen.`);
        return;
    }
    store[id] = await res.json();
    editingFacts = null;
    overview?.redraw(); // names and dates are on the cards too
    render({ center: false });
}

// ---------- search ----------
let hits = [], active = 0;
function search() {
    const terms = norm(q.value.trim()).split(/\s+/).filter(Boolean);
    hits = terms.length ? Object.values(people)
        .filter((p) => terms.every((t) => norm(`${fullName(p)} ${p.birth_place ?? ''}`).includes(t)))
        .sort((a, b) => (a.surname ?? '').localeCompare(b.surname ?? '') || (year(a.birth_date) - year(b.birth_date)))
        .slice(0, 8) : [];
    active = 0;
    results.hidden = !hits.length;
    results.innerHTML = hits.map((p, i) => `<li role="option" class="${i === active ? 'active' : ''}" data-id="${p.id}">
        <span>${esc(fullName(p))}</span><small>${esc(life(p))}</small></li>`).join('');
}
function closeSearch() {
    q.value = '';
    results.hidden = true;
    q.blur();
}
q.addEventListener('input', search);
q.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        active = (active + (e.key === 'ArrowDown' ? 1 : -1) + hits.length) % hits.length;
        [...results.children].forEach((li, i) => li.classList.toggle('active', i === active));
    } else if (e.key === 'Enter' && hits[active]) {
        go(hits[active].id);
        closeSearch();
    } else if (e.key === 'Escape') {
        closeSearch();
    }
});

// ---------- events ----------
/** The source a typed text names: a picked suggestion ("… · #12") or a title only one source has. */
const namedSource = (text) => {
    const titled = Object.values(sources).filter((src) => src.title === text);
    const id = Number(text.match(/#(\d+)$/)?.[1] ?? (titled.length === 1 ? titled[0].id : NaN));
    return sources[id] ? id : null;
};

/** A new source from a title nobody has; "Taufbuch St. Marien › S. 12" (or "> S. 12") puts it below that source. */
async function createSource(text) {
    const cut = text.match(/^(.*\S)\s*[›>]\s*([^›>]+)$/);
    const parent = cut && namedSource(cut[1]);
    if (cut && !parent) {
        alert(`„${cut[1]}“ gibt es nicht als Quelle.`); // never a top-level source that only looks like a child
        return null;
    }
    const title = parent ? cut[2].trim() : text;
    if (!confirm(parent ? `Neue Quelle „${title}“ unter „${sources[parent].title}“ anlegen?` : `Neue Quelle „${title}“ anlegen?`)) return null;
    const res = await fetch('/sources', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ title, parent_id: parent }),
    });
    if (!res.ok) {
        alert(`Quelle anlegen fehlgeschlagen (${res.status}).`);
        return null;
    }
    const src = await res.json();
    sources[src.id] = src;
    document.getElementById('source-list')?.insertAdjacentHTML('beforeend', `<option value="${esc(src.title)} · #${src.id}">`);
    return src.id;
}

let sourcesPending = Promise.resolve(); // sources still being created from the field: saving waits for them
/** "+ Quelle zuordnen": a picked suggestion or a known title adds that source to the card, a new title creates it first. */
function addTypedSource(input) {
    const text = input.value.trim();
    const card = input.closest('.fe');
    input.value = '';
    const known = Object.values(sources).some((src) => src.title === text); // a title several sources share: pick one
    const job = (async () => {
        const id = namedSource(text) ?? (text && !known ? await createSource(text) : null);
        if (id && !cardSources(card).includes(id)) cardSources(card, [...cardSources(card), id]);
    })();
    sourcesPending = Promise.all([sourcesPending, job.catch(() => {})]);
}
document.addEventListener('change', (e) => { if (e.target.matches('.fe-src-add')) addTypedSource(e.target); });
// pressing Save keeps the focus in a source field: its blur would add a chip, shift the button and lose the click
document.addEventListener('mousedown', (e) => { if (e.target.closest('[data-action=facts-save]')) e.preventDefault(); });

document.addEventListener('click', (e) => {
    const target = e.target.closest('[data-id], [data-action], [data-mode], [data-dir]');
    if (!target) return;
    if (target.dataset.id) {
        go(Number(target.dataset.id), { center: !target.closest('.overview') });
        closeSearch();
    }
    if (target.dataset.mode) setMode(target.dataset.mode);
    if (target.dataset.dir) setDir(target.dataset.dir);
    const action = target.dataset.action;
    if (action === 'edit' || action === 'cancel') { editing = action === 'edit'; renderPanel(); }
    if (action === 'save') saveNotes();
    if (action === 'facts-edit' || action === 'facts-cancel') {
        const family = Number(target.dataset.family);
        editingFacts = action === 'facts-cancel' ? null : family ? { kind: 'families', id: family } : { kind: 'people', id: focusId };
        removedFacts = [];
        renderPanel();
    }
    if (action === 'facts-save') saveFacts();
    if (action === 'fact-remove') {
        const card = target.closest('.fe');
        if (card.dataset.factId) removedFacts.push(Number(card.dataset.factId));
        card.remove();
    }
    if (action === 'src-remove') {
        const card = target.closest('.fe');
        cardSources(card, cardSources(card).filter((id) => id !== Number(target.dataset.src)));
    }
    if (action === 'fact-add') {
        panel.querySelector('.fe-list').insertAdjacentHTML('beforeend', factCard());
        panel.querySelector('.fe:last-child input[name=value]').focus();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.target.id === 'notes-input') {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) saveNotes();
        if (e.key === 'Escape') { editing = false; renderPanel(); }
        return;
    }
    if (e.target.closest('.fact-editor')) {
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) saveFacts();
        if (e.key === 'Escape') { editingFacts = null; renderPanel(); }
        return;
    }
    if (e.target.matches('input, textarea, select') || e.altKey || e.ctrlKey || e.metaKey) return;
    const p = people[focusId];
    const [fa, mo] = parentsOf(p);
    if (e.key === '/') { e.preventDefault(); q.focus(); }
    else if (e.key === (dir === 'v' ? 'ArrowUp' : 'ArrowRight')) { e.preventDefault(); go((e.shiftKey ? mo : fa)?.id); }
    else if (e.key === (dir === 'v' ? 'ArrowDown' : 'ArrowLeft')) { e.preventDefault(); go(childrenOf(p.id)[0]?.id); }
    else if (e.key === 'e') { e.preventDefault(); editing = true; renderPanel(); }
    else if (e.key === 'd' && !editingFacts) { e.preventDefault(); editingFacts = { kind: 'people', id: focusId }; removedFacts = []; renderPanel(); }
    else if (e.key === 'g') setMode(mode === 'gesamt' ? 'tafel' : 'gesamt');
    else if (e.key === 'o') setDir(dir === 'v' ? 'h' : 'v');
    else if (mode === 'gesamt' && e.key === '0') overview.fit();
    else if (mode === 'gesamt' && (e.key === '+' || e.key === '=')) overview.zoomBy(1.4);
    else if (mode === 'gesamt' && e.key === '-') overview.zoomBy(1 / 1.4);
});

window.addEventListener('popstate', (e) => {
    if (e.state?.mode && e.state.mode !== mode) setMode(e.state.mode);
    go(e.state?.id ?? initial, { push: false });
});
if (Object.keys(people).length) {
    history.replaceState({ id: focusId, mode }, '', url());
    render();
} else {
    // fresh install: nothing to draw yet
    chart.innerHTML = `<div class="empty"><h1>Noch niemand im Stammbaum</h1>
        <p>Lege die erste Person in der <a href="/admin/people/create">Verwaltung</a> an
        oder importiere die Ahnenliste mit <code>php artisan ahnen:import-obsidian</code>.</p></div>`;
}
