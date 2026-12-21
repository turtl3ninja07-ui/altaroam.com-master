import {
  GAP_M, uid, esc, clone, hav, fmtKm, fmtM, fmtH, fmtPct, fmtDate, UNKNOWN, wayClass, surfClass, parseT, WAYCLASS_LABEL, SURF_LABEL,
  makeLeg, densify, legEnds, reverseLeg, internalGaps, joinPieces, legStats, sumStats, overpass, osmEntry, stitchWays, relationWays,
  piecesLength, fetchRelationsGeom, fetchChildRelations, reverseRegion, routeBRouter, fillElevation, parseGPX, buildGPX,
  encodeShare, decodeShare, packPlan, unpackPlan, download, safeName, safeUrl, wmtList, wmtSearch, wmtDetails, wmtEntry, wmtApply, joinLines, regionOf
} from './lib.js';
import { loadIcons } from './icons.js';

const $ = s => document.querySelector(s);
const $$ = s => [...document.querySelectorAll(s)];
const LS = {
  get(k, d) { try { const v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch { return d; } },
  set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); return true; } catch { return false; } }
};
const V = window.ATP_VARIANT || 'A';
const KP = 'atp' + V + '.';
const K = { plans: KP + 'plans', draft: KP + 'draft', base: KP + 'base', catImp: KP + 'cat.imported', catOsm: KP + 'cat.osm', split: KP + 'split' };
let REGIONS = [];
let tripRefresh = null;
// altaroam.com: the plan is blue, so orange (site routes), green (long-distance) and grey (OSM) stay free for the catalogue
const PLAN_C = '#3B82F6';
const KIND_C = { site: '#FF6B00', long: '#2FB866', osm: '#8A99A6' };
const SRC_KIND = { site: 'AltaRoam', long: 'Μεγάλη διαδρομή', osm: 'OpenStreetMap' };
const catCount = k => [...S.cat.values()].filter(e => kindOf(e) === k).length;
const kindOf = en => en.bundled ? 'site' : en.longSlug || en.longNet ? 'long' : 'osm';
const DAYC = [PLAN_C, '#FFC24B', '#C9A7FF', '#FF5A8A', '#5EE0D6', '#B8E05E', '#4FB3FF', '#E86BFF'];
const CMPC = ['#FF6B00', '#4FB3FF', '#3FC380', '#E86BFF', '#FFE14D', '#FF5A5F'];
const STATUS = { official: 'Επίσημη / διαχειριζόμενη', verified: 'Επαληθευμένη', community: 'Κοινοτική' };
const STATUS_C = V === 'B' || V === 'C' ? { official: '#b4e979', verified: '#43d5c0', community: '#75bafb' } : { official: '#3FC380', verified: '#4FB3FF', community: '#C9A7FF' };
const TYPE = { loop: 'Κυκλική', linear: 'Γραμμική', multi: 'Πολυήμερη / με σκέλη' };
const KIND = { trail: 'Μονοπάτι', routed: 'Χάραξη δικτύου', manual: 'Δικό μου σκέλος', connector: 'Σύνδεση κενού', gpx: 'GPX' };
const GR = [[34.8, 19.3], [41.8, 28.3]];

// ================= κατάσταση =================
const newPlan = () => ({ id: null, name: 'Νέο πλάνο', days: [{ id: uid('day'), name: '', items: [] }] });
const S = {
  plan: LS.get(K.draft, null) || newPlan(),
  dirty: false, view: false, sel: null, selCat: null, mode: null, compare: null, undo: [],
  cat: new Map(), profileFor: null
};
if (!S.plan.days?.length) S.plan = newPlan();
S.dirty = !!S.plan._dirty;

// ================= βοηθητικά UI =================
let toastT;
function toast(msg, ms = 3200) { const t = $('#toast'); t.textContent = msg; t.classList.add('on'); clearTimeout(toastT); if (ms) toastT = setTimeout(() => t.classList.remove('on'), ms); }
const dlg = $('#dlg');
function ask(html, btns = [['ok', 'OK', 'acc']]) {
  return new Promise(res => {
    $('#dlgBody').innerHTML = html;
    $('#dlgBtns').innerHTML = btns.map(([v, l, c]) => `<button value="${v}" class="btn ${c || 'ghost'}">${esc(l)}</button>`).join('');
    const done = () => { dlg.removeEventListener('close', done); res(dlg.returnValue || 'cancel'); };
    dlg.returnValue = ''; dlg.addEventListener('close', done); dlg.showModal();
  });
}
async function copyText(t) {
  try { await navigator.clipboard.writeText(t); toast('Αντιγράφηκε'); return true; } catch { return false; }
}

// ================= χάρτης =================
const map = L.map('map', { zoomControl: false, worldCopyJump: false, tap: true }).fitBounds(GR);
if (innerWidth > 820) L.control.zoom({ position: 'topright' }).addTo(map);
L.control.scale({ imperial: false, position: 'bottomright' }).addTo(map);
for (const [n, z] of [['cat', 410], ['plan', 430], ['over', 440], ['clus', 445], ['gaps', 450], ['mode', 460]]) map.createPane(n).style.zIndex = z;
const catRenderer = L.canvas({ pane: 'cat', tolerance: 6 });
const BASES = {
  dark: { label: 'Σκούρο', url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', o: { maxZoom: 19, className: 'tiles-dark', attribution: '© OpenStreetMap contributors (σκούρο φίλτρο)' } },
  light: { label: 'Φωτεινό', url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', o: { maxZoom: 19, attribution: '© OpenStreetMap contributors' } },
  topo: { label: 'Τοπογραφικό', url: 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', o: { subdomains: 'abc', maxZoom: 17, attribution: '© OpenStreetMap contributors, SRTM · © OpenTopoMap (CC-BY-SA)' } },
  sat: { label: 'Δορυφορικό', url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', o: { maxZoom: 19, attribution: 'Εικόνες © Esri, Maxar, Earthstar Geographics' } }
};
let baseLayer, baseKey = LS.get(K.base, 'dark');
if (!BASES[baseKey]) baseKey = 'dark';
function setBase(k) {
  if (baseLayer) map.removeLayer(baseLayer);
  const b = BASES[k]; let ok = 0, bad = 0;
  baseLayer = L.tileLayer(b.url, b.o).addTo(map);
  baseLayer.on('tileload', () => ok++);
  baseLayer.on('tileerror', () => { bad++; if (bad === 6 && !ok) toast(`Η πηγή υποβάθρου «${b.label}» δεν απαντά (χρειάζεται σύνδεση).`); });
  baseKey = k; LS.set(K.base, k);
  const sel = document.querySelector('#baseSel'); if (sel) sel.value = k;
}
$('#baseSw').innerHTML = '<span>Στυλ χάρτη</span><select id="baseSel" aria-label="Στυλ χάρτη">' + Object.entries(BASES).map(([k, b]) => `<option value="${k}">${b.label}</option>`).join('') + '</select>';
$('#baseSw').addEventListener('change', e => { setBase(e.target.value); drawCatalogMap(); });
setBase(baseKey);

const catLayer = L.layerGroup().addTo(map);
const planLayer = L.layerGroup().addTo(map);
const cmpLayer = L.layerGroup().addTo(map);
const modeLayer = L.layerGroup().addTo(map);
const hoverMk = L.circleMarker([0, 0], { radius: 7, color: '#fff', weight: 3, fillColor: PLAN_C, fillOpacity: 1, pane: 'mode', interactive: false });
const overlayOn = { road: true, unk: true };

// ================= δομή πλάνου =================
const allItems = (p = S.plan) => p.days.flatMap((d, di) => d.items.map((it, ii) => ({ it, di, ii, d })));
const allLegs = (p = S.plan) => allItems(p).filter(x => x.it.type === 'leg');
function findLeg(id, p = S.plan) { return allLegs(p).find(x => x.it.leg.id === id); }
function planGaps(p = S.plan) {
  const legs = allLegs(p), out = [];
  for (const x of legs) for (const g of internalGaps(x.it.leg)) if (g.d > GAP_M) out.push({ kind: 'internal', legId: x.it.leg.id, i: g.i, a: g.a, b: g.b, d: g.d });
  for (let k = 0; k < legs.length - 1; k++) {
    const A = legEnds(legs[k].it.leg), B = legEnds(legs[k + 1].it.leg);
    if (!A || !B) continue;
    const d = hav(A.end, B.start);
    if (d > GAP_M) out.push({ kind: 'between', from: legs[k].it.leg.id, to: legs[k + 1].it.leg.id, a: A.end, b: B.start, d });
  }
  return out;
}
function planStats(p = S.plan) {
  const per = allLegs(p).map(x => legStats(x.it.leg));
  const tot = sumStats(per);
  tot.days = p.days.filter(d => d.items.length).length || 0;
  tot.gaps = planGaps(p);
  return tot;
}
function pushUndo() {
  S.undo.push(JSON.stringify(S.plan)); if (S.undo.length > 15) S.undo.shift();
}
function changed(opts = {}) {
  S.dirty = true; S.plan._dirty = true;
  saveDraft(); render(opts);
}
let draftT;
function saveDraft() {
  if (S.view) return;
  clearTimeout(draftT);
  draftT = setTimeout(() => { if (!LS.set(K.draft, S.plan)) toast('Ο τοπικός χώρος του browser γέμισε· αποθήκευσε ή διάγραψε πλάνα.'); }, 250);
}

// ================= απόδοση πλάνου στον χάρτη =================
function runs(pc, pred) {
  const out = []; let cur = null;
  for (let i = 0; i < pc.t.length; i++) {
    if (pred(pc.t[i])) { if (!cur) { cur = [pc.p[i]]; out.push(cur); } cur.push(pc.p[i + 1]); } else cur = null;
  }
  return out;
}
const isRoad = t => wayClass(parseT(t).hw) === 'road';
const isUnkSurf = t => !parseT(t).sf;
function drawPlan(p, layer, colorFn, opts = {}) {
  const legs = allLegs(p);
  for (const x of legs) {
    const leg = x.it.leg, col = colorFn(x), sel = S.sel === leg.id && !opts.cmp;
    for (const pc of leg.pieces) {
      if (pc.p.length < 2) continue;
      const ll = pc.p.map(q => [q[0], q[1]]);
      if (!opts.cmp || !opts.idx) L.polyline(ll, { pane: 'plan', color: '#071019', weight: sel ? 11 : opts.cmp ? 14 : 8, opacity: .75, interactive: false }).addTo(layer);
      const pl = L.polyline(ll, { pane: 'plan', color: sel ? '#fff' : col, weight: sel ? 6 : opts.cmp ? Math.max(3, 11 - 3 * (opts.idx || 0)) : 5, opacity: 1, dashArray: leg.kind === 'manual' || leg.kind === 'connector' ? '10 7' : null }).addTo(layer);
      if (!opts.cmp && !S.view) pl.on('click', () => { if (!S.mode) selectLeg(leg.id, false); });
      else pl.bindTooltip(esc(opts.label || leg.name), { sticky: true });
      if (!opts.cmp) {
        if (overlayOn.road) for (const r of runs(pc, isRoad)) L.polyline(r.map(q => [q[0], q[1]]), { pane: 'over', color: '#FFE14D', weight: 3, dashArray: '8 6', interactive: false }).addTo(layer);
        if (overlayOn.unk) for (const r of runs(pc, isUnkSurf)) L.polyline(r.map(q => [q[0], q[1]]), { pane: 'over', color: '#fff', weight: 2, dashArray: '1 6', opacity: .9, interactive: false }).addTo(layer);
      }
    }
    if (!opts.cmp) { const e = legEnds(leg); if (e) for (const q of [e.start, e.end]) L.circleMarker([q[0], q[1]], { pane: 'over', radius: 4, color: '#071019', weight: 2, fillColor: col, fillOpacity: 1, interactive: false }).addTo(layer); }
  }
  if (opts.cmp) return;
  for (const x of allItems(p).filter(x => x.it.type === 'stop')) {
    const s = x.it, ov = s.kind === 'overnight';
    L.marker([s.lat, s.lon], { pane: 'over', icon: L.divIcon({ className: 'stopic' + (ov ? ' ov' : ''), html: ov ? 'Δ' : 'Σ', iconSize: [22, 22] }), title: s.name })
      .bindPopup(`<b>${esc(s.name)}</b><br>${ov ? 'Διανυκτέρευση' : 'Στάση'} · Ημέρα ${x.di + 1}`).addTo(layer);
  }
  for (const g of planGaps(p)) {
    L.polyline([[g.a[0], g.a[1]], [g.b[0], g.b[1]]], { pane: 'gaps', color: '#FF5A5F', weight: 4, dashArray: '6 6', interactive: false }).addTo(layer);
    const mk = L.marker([(g.a[0] + g.b[0]) / 2, (g.a[1] + g.b[1]) / 2], { pane: 'gaps', icon: L.divIcon({ className: 'gapic', html: 'Κενό ' + fmtKm(g.d), iconSize: null }) }).addTo(layer);
    if (!S.view) mk.bindPopup(() => gapPopup(g));
  }
}
function gapPopup(g) {
  const div = document.createElement('div');
  div.innerHTML = `<b>${g.kind === 'internal' ? 'Ασυνέχεια στη χάραξη' : 'Κενό ανάμεσα σε σκέλη'}: ${fmtKm(g.d)}</b><br><span class="muted">Δεν μετρά στα σύνολα μέχρι να συνδεθεί.</span><div class="row wrap" style="margin-top:8px"><button class="btn sm" data-c="line">Ευθεία σύνδεση</button><button class="btn sm acc" data-c="route">Σύνδεση μέσω δικτύου</button></div>`;
  div.addEventListener('click', e => { const b = e.target.closest('button'); if (b) { map.closePopup(); connectGap(g, b.dataset.c); } });
  return div;
}
function render(opts = {}) {
  planLayer.clearLayers();
  drawPlan(S.plan, planLayer, x => DAYC[x.di % DAYC.length]);
  drawPois();
  renderPlanPanel();
  ensurePois();
  renderSaved();
  drawCatalogMap();
  if (opts.fit) fitPlan();
}
function fitPad(o = {}) {
  const m = isMobile() ? 24 : 40;
  return { padding: [m, m], ...o };
}
function fitPlan(p = S.plan) {
  const b = L.latLngBounds([]);
  for (const x of allLegs(p)) for (const pc of x.it.leg.pieces) for (const q of pc.p) b.extend([q[0], q[1]]);
  for (const x of allItems(p)) if (x.it.type === 'stop') b.extend([x.it.lat, x.it.lon]);
  if (b.isValid()) map.fitBounds(b, fitPad({ maxZoom: 15 }));
}

// ================= πάνελ πλάνου =================
function statLine(s) {
  if (s.noGeom) return `<span class="warn">Χωρίς διαθέσιμη χάραξη</span>`;
  const road = s.dist ? (s.byWay.road || 0) / s.dist * 100 : null;
  return [fmtKm(s.dist), '≈ ' + fmtH(s.time), '↑ ' + fmtM(s.asc), '↓ ' + fmtM(s.desc), 'μέγ. κλίση ' + (s.maxUp == null ? UNKNOWN : fmtPct(s.maxUp) + ' / ' + fmtPct(s.maxDown)), road ? `<span class="badge b-road">δρόμος ${fmtPct(road)}</span>` : ''].filter(Boolean).map(v => `<span>${v}</span>`).join('');
}
function renderPlanPanel() {
  const p = S.plan;
  if (document.activeElement !== $('#planName')) $('#planName').value = p.name;
  const nLegs = allLegs().length;
  $('#tabPlanN').textContent = nLegs || '';
  $('#saveState').textContent = S.view ? 'Προβολή μόνο — οι αλλαγές δεν αποθηκεύονται.' : p.id ? (S.dirty ? 'Μη αποθηκευμένες αλλαγές' : 'Αποθηκευμένο') : (nLegs ? 'Δεν έχει αποθηκευτεί ακόμη (κρατιέται πρόχειρο)' : '');
  $('#undoBtn').disabled = !S.undo.length;
  $('#planNote').textContent = p.note || ''; $('#planNote').hidden = !p.note;
  tripRefresh?.(nLegs > 0);
  const st = planStats();
  const v = s => nLegs ? s : '—';
  const gapsLen = st.gaps.reduce((a, g) => a + g.d, 0);
  const eleMissing = allLegs().some(x => x.it.leg.pieces.some(pc => pc.p.some(q => q[2] == null)));
  $('#totals').innerHTML = `
    <div class="kpis">
      <div class="kpi big"><b>${v(fmtKm(st.dist))}</b><span>Συνολική απόσταση</span></div>
      <div class="kpi big"><b>${v(fmtH(st.time))}</b><span>Εκτιμώμενος χρόνος</span></div>
      <div class="kpi"><b>${v(st.days)}</b><span>Ημέρες</span></div>
      <div class="kpi"><b>${v(fmtM(st.asc))}</b><span>Ανάβαση</span></div>
      <div class="kpi"><b>${v(fmtM(st.desc))}</b><span>Κατάβαση</span></div>
      <div class="kpi"><b>${v(st.maxUp == null ? UNKNOWN : fmtPct(st.maxUp))}</b><span>Μέγ. κλίση (100 μ)</span></div>
    </div>
    ${st.gaps.length ? `<p class="small warn" style="margin:10px 0 0">${st.gaps.length} ασύνδετα κενά (${fmtKm(gapsLen)}) — εκτός υπολογισμών μέχρι να συνδεθούν.</p>` : ''}
    ${eleMissing && nLegs ? `<p class="small warn" style="margin:8px 0 0">Λείπουν υψόμετρα σε ορισμένα σκέλη. <button class="btn sm edit" id="eleBtn">Λήψη υψομέτρων</button></p>` : ''}`;
  $('#eleBtn')?.addEventListener('click', () => ensureEle(allLegs().map(x => x.it.leg.id)));
  $('#surfBars').innerHTML = nLegs ? bars(st) : '';
  drawProfile();
  renderDays(st);
}
const WC = { path: '#3FC380', track: '#C9A16B', road: '#FFE14D', manual: '#9DB3C2', unknown: '#4b6576' };
const SC = { ground: '#B07B4F', gravel: '#C9B48A', rock: '#9AA7B0', paved: '#6E7F8C', unknown: '#3b5262' };
function bars(st) {
  const one = (title, obj, labels, cols) => {
    const tot = Object.values(obj).reduce((a, b) => a + b, 0) || 1;
    const ks = Object.keys(obj).filter(k => obj[k] > 0).sort((a, b) => obj[b] - obj[a]);
    return `<h5>${title}</h5><div class="bar">${ks.map(k => `<i style="width:${obj[k] / tot * 100}%;background:${cols[k]}" title="${labels[k]}"></i>`).join('')}</div>
      <div class="bkey">${ks.map(k => `<span><s style="background:${cols[k]}"></s>${labels[k]} ${fmtKm(obj[k])} (${fmtPct(obj[k] / tot * 100)})</span>`).join('')}</div>`;
  };
  return `<div class="bars">${one('Τύπος διαδρομής', st.byWay, WAYCLASS_LABEL, WC)}${one('Επιφάνεια', st.bySurf, SURF_LABEL, SC)}</div>`;
}
function renderDays(st) {
  const p = S.plan, gaps = st.gaps;
  const gapAfter = id => gaps.filter(g => g.kind === 'between' && g.from === id);
  const gapIn = id => gaps.filter(g => g.kind === 'internal' && g.legId === id);
  const dayOpts = cur => p.days.map((d, i) => `<option value="${i}" ${i === cur ? 'selected' : ''}>Ημέρα ${i + 1}</option>`).join('');
  const html = p.days.map((d, di) => {
    const legs = d.items.filter(i => i.type === 'leg');
    const ds = sumStats(legs.map(i => legStats(i.leg)));
    const items = d.items.map((it, ii) => {
      const first = di === 0 && ii === 0, last = di === p.days.length - 1 && ii === d.items.length - 1;
      const mv = `<button class="ibtn" data-a="up" data-d="${di}" data-i="${ii}" title="Πάνω" aria-label="Μετακίνηση πάνω" ${first ? 'disabled' : ''}>↑</button><button class="ibtn" data-a="down" data-d="${di}" data-i="${ii}" title="Κάτω" aria-label="Μετακίνηση κάτω" ${last ? 'disabled' : ''}>↓</button>`;
      const cut = ii > 0 ? `<button class="ibtn" data-a="cut" data-d="${di}" data-i="${ii}" title="Νέα ημέρα από εδώ" aria-label="Νέα ημέρα από εδώ">✂</button>` : '';
      if (it.type === 'stop') {
        const ov = it.kind === 'overnight';
        return `<div class="stop ${ov ? 'ov' : ''}"><span class="ic">${ov ? 'Δ' : 'Σ'}</span><div style="flex:1"><b>${esc(it.name)}</b><div class="small muted">${ov ? 'Διανυκτέρευση' : 'Στάση'}</div></div>
          <div class="ctl edit">${mv}<button class="ibtn" data-a="kind" data-d="${di}" data-i="${ii}" title="Αλλαγή τύπου">⇆</button><button class="ibtn" data-a="ren" data-d="${di}" data-i="${ii}" title="Μετονομασία">✎</button>${cut}<button class="ibtn" data-a="del" data-d="${di}" data-i="${ii}" title="Αφαίρεση" aria-label="Αφαίρεση">✕</button></div></div>`;
      }
      const leg = it.leg, s = legStats(leg);
      const ig = gapIn(leg.id);
      const src = safeUrl(leg.sourceUrl) ? `<a href="${esc(safeUrl(leg.sourceUrl))}" target="_blank" rel="noopener">${esc(leg.source || 'Πηγή')}</a>` : esc(leg.source || KIND[leg.kind] || '');
      return `<div class="leg ${S.sel === leg.id ? 'sel' : ''}" data-leg="${leg.id}">
        <div class="nm" data-a="sel" data-id="${leg.id}"><span style="color:${DAYC[di % DAYC.length]}">●</span>${esc(leg.name)} <small>${KIND[leg.kind] || ''}${leg.reversed ? ' · αντίστροφα' : ''}</small></div>
        <div class="meta">${statLine(s)}</div>
        <div class="small muted">${src}${leg.operator ? ` · Δηλωμένος διαχειριστής: ${esc(leg.operator)}` : ''}${leg.eleSource ? ` · Υψόμ.: ${esc(leg.eleSource)}` : ''}</div>
        ${ig.length ? `<div class="small warn">${ig.length} ασυνέχειες στη χάραξη (${fmtKm(ig.reduce((a, g) => a + g.d, 0))}) — εκτός υπολογισμών. <button class="btn sm edit" data-a="joinall" data-id="${leg.id}">Ένωση με ευθείες</button></div>` : ''}
        <div class="ctl edit">${mv}<button class="ibtn" data-a="rev" data-d="${di}" data-i="${ii}" title="Αντιστροφή φοράς" aria-label="Αντιστροφή φοράς">⇄</button>${cut}<button class="ibtn" data-a="splitleg" data-id="${leg.id}" title="Κόψιμο σκέλους στα δύο, σε σημείο στον χάρτη" aria-label="Κόψιμο σκέλους στα δύο">⫽</button>
          <select data-a="day" data-d="${di}" data-i="${ii}" aria-label="Μεταφορά σε ημέρα">${dayOpts(di)}</select>
          <button class="ibtn" data-a="ren" data-d="${di}" data-i="${ii}" title="Μετονομασία">✎</button>
          <button class="ibtn" data-a="del" data-d="${di}" data-i="${ii}" title="Αφαίρεση σκέλους" aria-label="Αφαίρεση σκέλους">✕</button></div>
      </div>` + gapAfter(leg.id).map(g => `<div class="gaprow">Κενό ${fmtKm(g.d)} ως το επόμενο σκέλος · εκτός υπολογισμών${helpQ('s9', 'κενά ανάμεσα στα σκέλη')} <span class="row edit"><button class="btn sm" data-a="gap" data-c="line" data-from="${g.from}">Ευθεία</button><button class="btn sm acc" data-a="gap" data-c="route" data-from="${g.from}">Μέσω δικτύου</button></span></div>`).join('');
    }).join('');
    return `<div class="day"><div class="dayh"><span class="dot" style="background:${DAYC[di % DAYC.length]}"></span>
      <input value="${esc(d.name)}" placeholder="Ημέρα ${di + 1}" data-a="dname" data-d="${di}" aria-label="Όνομα ημέρας ${di + 1}" ${S.view ? 'readonly' : ''}>
      <span class="small muted">Ημ. ${di + 1}</span>${p.days.length > 1 ? `<button class="ibtn edit" data-a="dday" data-d="${di}" title="Κατάργηση ημέρας (τα σκέλη πάνε στη διπλανή)" aria-label="Κατάργηση ημέρας">✕</button>` : ''}</div>
      ${legs.length ? `<div class="daysum">${statLine(ds)}</div>${dayPoiHtml(d)}` : ''}
      ${items || `<div class="empty">Κενή ημέρα. Πρόσθεσε μονοπάτι από τον κατάλογο, χάραξε ή μετέφερε σκέλος εδώ.</div>`}</div>`;
  }).join('');
  $('#days').innerHTML = html;
}
$('#days').addEventListener('click', e => {
  const b = e.target.closest('[data-a]'); if (!b || b.tagName === 'SELECT' || b.tagName === 'INPUT') return;
  const a = b.dataset.a, di = +b.dataset.d, ii = +b.dataset.i;
  if (a === 'sel') return selectLeg(b.dataset.id, true);
  if (S.view) return;
  const days = S.plan.days;
  if (a === 'up' || a === 'down') { pushUndo(); moveItem(di, ii, a === 'up' ? -1 : 1); return changed(); }
  if (a === 'rev') { pushUndo(); reverseLeg(days[di].items[ii].leg); return changed(); }
  if (a === 'del') { pushUndo(); const it = days[di].items.splice(ii, 1)[0]; if (it.leg?.id === S.sel) S.sel = null; return changed(); }
  if (a === 'cut') { pushUndo(); const rest = days[di].items.splice(ii); days.splice(di + 1, 0, { id: uid('day'), name: '', items: rest }); return changed(); }
  if (a === 'dday') { pushUndo(); const d = days.splice(di, 1)[0]; if (di > 0) days[di - 1].items.push(...d.items); else days[0].items.unshift(...d.items); return changed(); }
  if (a === 'kind') { pushUndo(); const s = days[di].items[ii]; s.kind = s.kind === 'overnight' ? 'stop' : 'overnight'; return changed(); }
  if (a === 'ren') return renameItem(days[di].items[ii]);
  if (a === 'splitleg') return startCutMode(b.dataset.id);
  if (a === 'joinall') { pushUndo(); const x = findLeg(b.dataset.id); while (x.it.leg.pieces.length > 1) joinPieces(x.it.leg, 0); return changed(); }
  if (a === 'gap') { const g = planGaps().find(g => g.kind === 'between' && g.from === b.dataset.from); if (g) connectGap(g, b.dataset.c); }
});
$('#days').addEventListener('change', e => {
  const t = e.target;
  if (t.dataset.a === 'day') { pushUndo(); const di = +t.dataset.d, ii = +t.dataset.i, to = +t.value; const it = S.plan.days[di].items.splice(ii, 1)[0]; if (to > di) S.plan.days[to].items.unshift(it); else S.plan.days[to].items.push(it); changed(); }
  if (t.dataset.a === 'dname') { pushUndo(); S.plan.days[+t.dataset.d].name = t.value.trim(); changed(); }
});
function moveItem(di, ii, dir) {
  const days = S.plan.days, d = days[di];
  const j = ii + dir;
  if (j >= 0 && j < d.items.length) { [d.items[ii], d.items[j]] = [d.items[j], d.items[ii]]; return; }
  const it = d.items.splice(ii, 1)[0];
  if (dir < 0 && di > 0) days[di - 1].items.push(it);
  else if (dir > 0 && di < days.length - 1) days[di + 1].items.unshift(it);
  else d.items.splice(ii, 0, it);
}
async function renameItem(it) {
  const cur = it.type === 'leg' ? it.leg.name : it.name;
  const r = await ask(`<h3>Μετονομασία</h3><input id="renIn" value="${esc(cur)}" style="width:100%" maxlength="80">`, [['cancel', 'Άκυρο'], ['ok', 'Αποθήκευση', 'acc']]);
  const v = $('#renIn').value.trim();
  if (r !== 'ok' || !v) return;
  pushUndo(); if (it.type === 'leg') it.leg.name = v; else it.name = v; changed();
}
function selectLeg(id, zoom) {
  S.sel = S.sel === id && !zoom ? null : id;
  if (zoom) { const x = findLeg(id); if (x) { const b = L.latLngBounds(x.it.leg.pieces.flatMap(pc => pc.p.map(q => [q[0], q[1]]))); if (b.isValid()) map.fitBounds(b, fitPad()); } }
  render();
  if (S.sel && !zoom) { setTab('plan'); document.querySelector(`[data-leg="${id}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
}

// ================= υψομετρικό προφίλ =================
const cv = $('#profile');
let prof = null;
function profileSeries() {
  const pts = []; let d0 = 0; const dayMarks = [];
  let lastDay = -1;
  for (const x of allLegs()) {
    if (x.di !== lastDay) { dayMarks.push({ d: d0, di: x.di }); lastDay = x.di; }
    for (const pc of x.it.leg.pieces) {
      if (pc.p.length < 2) continue;
      if (pts.length) pts.push(null);
      let prev = null;
      for (const q of pc.p) { if (prev) d0 += hav(prev, q); pts.push({ d: d0, e: q[2], lat: q[0], lon: q[1], leg: x.it.leg.name, di: x.di }); prev = q; }
    }
  }
  return { pts, total: d0, dayMarks };
}
function drawProfile() {
  const W = cv.clientWidth || 360, H = 150, dpr = devicePixelRatio || 1;
  cv.width = W * dpr; cv.height = H * dpr; cv.style.height = H + 'px';
  const c = cv.getContext('2d'); c.setTransform(dpr, 0, 0, dpr, 0, 0); c.clearRect(0, 0, W, H);
  const s = profileSeries(); const real = s.pts.filter(Boolean);
  const withE = real.filter(q => q.e != null);
  prof = null;
  c.font = '12px Manrope, sans-serif'; c.fillStyle = '#9DB3C2';
  if (!real.length) { c.fillText('Πρόσθεσε σκέλη για να δεις το προφίλ.', 10, H / 2); $('#profInfo').textContent = ''; return; }
  if (!withE.length) { c.fillText('Υψόμετρα: Άγνωστο', 10, H / 2); $('#profInfo').textContent = fmtKm(s.total); return; }
  let mn = Math.min(...withE.map(q => q.e)), mx = Math.max(...withE.map(q => q.e));
  const pad = Math.max(20, (mx - mn) * .1); mn -= pad; mx += pad;
  const L0 = 38, R0 = 6, T0 = 8, B0 = 20, w = W - L0 - R0, h = H - T0 - B0;
  const X = d => L0 + d / (s.total || 1) * w, Y = e => T0 + h - (e - mn) / (mx - mn) * h;
  c.strokeStyle = '#25465C'; c.lineWidth = 1;
  for (let k = 0; k <= 3; k++) { const e = mn + (mx - mn) * k / 3, y = Y(e); c.beginPath(); c.moveTo(L0, y); c.lineTo(W - R0, y); c.stroke(); c.fillText(Math.round(e) + '', 2, y + 4); }
  for (const m of s.dayMarks) { const x = X(m.d); c.strokeStyle = DAYC[m.di % DAYC.length]; c.setLineDash([3, 3]); c.beginPath(); c.moveTo(x, T0); c.lineTo(x, T0 + h); c.stroke(); c.setLineDash([]); c.fillStyle = DAYC[m.di % DAYC.length]; c.fillText('Η' + (m.di + 1), x + 3, T0 + 11); }
  c.fillStyle = '#9DB3C2'; c.fillText('0', L0, H - 5); const tl = fmtKm(s.total); c.fillText(tl, W - R0 - c.measureText(tl).width, H - 5);
  // γραμμή και γέμισμα ανά συνεχές τμήμα
  let seg = [];
  const flush = () => {
    if (seg.length > 1) {
      const g = c.createLinearGradient(0, T0, 0, T0 + h); g.addColorStop(0, '#FF6B0088'); g.addColorStop(1, '#FF6B0008');
      c.beginPath(); c.moveTo(X(seg[0].d), T0 + h); seg.forEach(q => c.lineTo(X(q.d), Y(q.e))); c.lineTo(X(seg.at(-1).d), T0 + h); c.closePath(); c.fillStyle = g; c.fill();
      c.beginPath(); seg.forEach((q, i) => i ? c.lineTo(X(q.d), Y(q.e)) : c.moveTo(X(q.d), Y(q.e))); c.strokeStyle = '#FF6B00'; c.lineWidth = 2; c.stroke();
    }
    seg = [];
  };
  for (const q of s.pts) { if (!q || q.e == null) flush(); else seg.push(q); }
  flush();
  prof = { s, X, Y, L0, w };
  $('#profInfo').textContent = `${Math.round(Math.min(...withE.map(q => q.e)))}–${Math.round(Math.max(...withE.map(q => q.e)))} μ`;
}
let tip;
cv.addEventListener('pointermove', e => {
  if (!prof) return;
  const r = cv.getBoundingClientRect(), x = e.clientX - r.left;
  const d = (x - prof.L0) / prof.w * prof.s.total;
  const pts = prof.s.pts.filter(Boolean);
  let lo = 0, hi = pts.length - 1;
  while (lo < hi) { const m = (lo + hi) >> 1; if (pts[m].d < d) lo = m + 1; else hi = m; }
  const q = pts[lo]; if (!q) return;
  let a = lo, b = lo;
  while (a > 0 && q.d - pts[a].d < 50) a--; while (b < pts.length - 1 && pts[b].d - q.d < 50) b++;
  const gd = pts[b].d - pts[a].d, g = gd > 20 && pts[a].e != null && pts[b].e != null ? (pts[b].e - pts[a].e) / gd * 100 : null;
  tip ??= Object.assign(document.createElement('div'), { className: 'ptip' }); $('#profWrap').appendChild(tip);
  tip.textContent = `${q.e == null ? UNKNOWN : fmtM(q.e)} · ${fmtKm(q.d)} · κλίση ${g == null ? UNKNOWN : fmtPct(g)} · ${q.leg}`;
  tip.style.left = Math.min(Math.max(x, 90), r.width - 90) + 'px'; tip.style.top = (q.e != null ? prof.Y(q.e) : 60) + 'px';
  hoverMk.setLatLng([q.lat, q.lon]).addTo(map);
});
cv.addEventListener('pointerleave', () => { tip?.remove(); hoverMk.remove(); });
new ResizeObserver(() => drawProfile()).observe($('#profWrap'));

// ================= υψόμετρα =================
let eleBusy = false; const eleQueue = new Set();
async function ensureEle(ids) {
  ids.forEach(i => eleQueue.add(i));
  if (eleBusy) return; eleBusy = true;
  let failed = false;
  try {
    while (eleQueue.size) {
      const id = eleQueue.values().next().value; eleQueue.delete(id);
      const x = findLeg(id); if (!x) continue;
      const leg = x.it.leg;
      if (!leg.pieces.some(pc => pc.p.some(q => q[2] == null))) continue;
      const work = clone(leg);
      const ok = await fillElevation(work, m => toast(`${leg.name}: ${m}`, 0));
      const y = findLeg(id);
      if (y) { y.it.leg.pieces = work.pieces; y.it.leg.eleSource = work.eleSource; saveDraft(); render(); }
      if (!ok) failed = true;
    }
    toast(failed ? 'Τα υψόμετρα δεν ήταν διαθέσιμα για όλα τα σκέλη· όπου λείπουν εμφανίζονται ως «Άγνωστο».' : 'Τα υψομετρικά ενημερώθηκαν', failed ? 6000 : 1800);
  } finally { eleBusy = false; }
}

// ================= προσθήκη σκελών =================
function targetDay() { return S.plan.days.length - 1; }
function addLegs(legs, { dayEach = false, day = targetDay(), undo = true } = {}) {
  if (undo) pushUndo();
  if (dayEach) {
    const d = S.plan.days;
    if (d.length === 1 && !d[0].items.length) d.pop();
    for (const l of legs) d.push({ id: uid('day'), name: l.name, items: [{ type: 'leg', leg: l }] });
  } else S.plan.days[day].items.push(...legs.map(l => ({ type: 'leg', leg: l })));
  changed();
  ensureEle(legs.map(l => l.id));
}
async function legsFromEntry(en, opts = {}) {
  try { return await legsFromEntry0(en, opts); }
  catch (e) {
    if (en.fromDb && !en.pieces?.length) { try { await dbEntryGeom(en); } catch { /* συνεχίζει με το αρχικό σφάλμα */ } }
    if (en.pieces?.length && !(en.type === 'multi' || en.geomState === 'children')) { toast('Το OSM δεν απάντησε· χρησιμοποιώ τη χάραξη του καταλόγου (χωρίς στοιχεία επιφάνειας).', 5000); return legsFromEntry0({ ...en, osmId: null }, opts); }
    throw e;
  }
}
async function legsFromEntry0(en, { stages = false } = {}) {
  const status = m => toast(m, 0);
  const base = { source: en.source === 'OpenStreetMap' ? `OSM σχέση ${en.osmId}` : en.source || 'Κατάλογος', sourceUrl: en.sourceUrl, operator: en.operator, ref: en.id, status: en.status };
  const multi = en.type === 'multi' || en.geomState === 'children';
  if (en.osmId && (multi || !en.pieces?.length || !en.hasTags)) {
    try {
      status('Φόρτωση χάραξης από OpenStreetMap…');
      const det = await wmtDetails(en.osmId);
      toast('', 1);
      if (det.subs.length > 1) return det.subs.filter(s => s.pieces.length).map(s => makeLeg('trail', s.name, clone(s.pieces), { ...base, source: `OSM σχέση ${s.id}`, sourceUrl: `https://www.openstreetmap.org/relation/${s.id}` }));
      if (!det.pieces.length) return [];
      return [makeLeg('trail', en.name, det.pieces, { ...base, operator: det.tags.operator || en.operator })];
    } catch (e) { console.warn('Waymarked Trails:', e); }
    const ch = await fetchChildRelations(en.osmId, status);
    const kidIds = (ch.parent?.members || []).filter(m => m.type === 'relation').map(m => m.ref);
    if (kidIds.length && ch.kids && Object.keys(ch.kids).length) {
      const legs = kidIds.map(id => ch.kids[id]).filter(Boolean).map(k => {
        const pieces = stitchWays(relationWays(k, ch.tags));
        return makeLeg('trail', k.tags?.name || k.tags?.ref || `Σκέλος ${k.id}`, pieces, { ...base, source: `OSM σχέση ${k.id}`, sourceUrl: `https://www.openstreetmap.org/relation/${k.id}`, operator: k.tags?.operator || en.operator, declared: { asc: k.tags?.ascent, desc: k.tags?.descent } });
      }).filter(l => l.pieces.length);
      toast('', 1);
      return legs;
    }
    const { rels, tags } = await fetchRelationsGeom([en.osmId], status);
    const r = rels[en.osmId]; toast('', 1);
    if (!r) throw new Error('Η σχέση δεν βρέθηκε στο OSM');
    const pieces = stitchWays(relationWays(r, tags));
    if (!pieces.length) return [];
    return [makeLeg('trail', en.name, pieces, base)];
  }
  if (!en.pieces?.length) return [];
  if (en.siteStages) return en.siteStages.map((st, i) => {
    const tmp = { pieces: clone(st.pieces) }; finishEntryGeom(tmp);
    return makeLeg('trail', stageLegName(st, i), tmp.pieces.map(pc => ({ p: pc.p.map(q => [q[0], q[1], null]), t: pc.t })), base);
  });
  return [makeLeg('trail', en.name, clone(en.pieces).map(pc => ({ p: pc.p.map(q => [q[0], q[1], q[2] ?? null]), t: pc.p.slice(1).map((_, i) => pc.t?.[i] || ';') })), base)];
}
async function addEntry(en, { reverse = false, stages = false } = {}) {
  try {
    const legs = await legsFromEntry(en, { stages });
    if (!legs.length) return ask(`<h3>${esc(en.name)}</h3><p>Δεν υπάρχει διαθέσιμη χάραξη γι' αυτή τη διαδρομή. Δεν προστέθηκε τίποτα στο πλάνο.</p>`);
    if (reverse) { legs.reverse(); legs.forEach(reverseLeg); }
    addLegs(legs, { dayEach: stages });
    toast(`Προστέθηκε: ${en.name}${legs.length > 1 ? ` (${legs.length} σκέλη)` : ''}`);
    if (innerWidth <= 820) setSheet('peek');
    fitPlan();
  } catch (e) { toast('Σφάλμα: ' + e.message, 6000); }
}

// ================= κατάλογος =================
// Οδηγός χρήσης: σελίδα του site, σε νέα καρτέλα, στην ενότητα που ταιριάζει
const helpUrl = a => (window.ATP_HELP || '') + (a ? '#' + a : '');
const helpQ = (a, label) => window.ATP_HELP ? ` <a class="help-q" data-help="${esc(a)}" href="${esc(helpUrl(a))}" title="Βοήθεια" aria-label="Βοήθεια: ${esc(label)}">?</a>` : '';
// Η προβολή «Βοήθεια»: ο οδηγός φορτώνεται μία φορά από το site και δείχνεται μέσα στον σχεδιαστή
let helpLoad = null;
function loadHelp() {
  helpLoad ||= fetch(helpUrl('') + '?fragment=1', { headers: { Accept: 'text/html' } })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.text(); })
    .then(html => { $('#helpBody').innerHTML = html; })
    .catch(() => { helpLoad = null; $('#helpBody').innerHTML = '<p class="warn">Ο οδηγός δεν φορτώθηκε. Έλεγξε τη σύνδεση και ξαναπάτα «Βοήθεια».</p>'; });
  return helpLoad;
}
async function openHelp(anchor) {
  if ($('#view-help').hidden) showView('help');
  await loadHelp();
  $$('#helpBody .hl').forEach(x => x.classList.remove('hl'));
  const el = anchor ? document.getElementById(anchor) : null;
  // κύλιση μόνο μέσα στον σχεδιαστή (όχι και της σελίδας του site γύρω του), κάτω από την κεφαλίδα του οδηγού
  const top = el && $('#helpBody').contains(el) ? el : $('#view-help');
  if (top !== $('#view-help')) top.classList.add('hl');
  const head = top === $('#view-help') ? 0 : $('.help-head').offsetHeight + 10;
  scrollTo({ top: Math.max(0, top.getBoundingClientRect().top + scrollY - head) });
}
// «?» του σχεδιαστή και σύνδεσμοι μέσα στον οδηγό: μένουν στη σελίδα (όχι νέα καρτέλα, όχι αλλαγή του # του πλάνου)
document.addEventListener('click', e => {
  const q = e.target.closest('a.help-q, #helpBody a[href^="#"]'); if (!q) return;
  e.preventDefault();
  openHelp(q.classList.contains('help-q') ? q.dataset.help || '' : q.getAttribute('href').slice(1));
});
const hostOf = u => { try { return new URL(u).hostname.replace(/^www\./, ''); } catch { return null; } };
const API = window.ATP_API || '/api/v1';
async function apiGet(path) {
  const r = await fetch(API + path, { headers: { Accept: 'application/json' } });
  if (!r.ok) throw new Error('API ' + r.status);
  return r.json();
}
function apiEntry(x) {
  const num = x.osm_relation_id;
  const id = num ? 'osm:r' + num : 'v4:' + x.id;
  const lines = (x.geometry?.coordinates || []).map(l => l.map(c => [c[1], c[0]]));
  const managed = x.catalog === 'managed';
  const en = {
    id, apiId: x.id, osmId: num || null, name: x.name, nameAlt: [x.alias, x.area].filter(Boolean).join(' · '),
    region: x.region || null, regionApprox: false, lengthKm: null, declaredKm: x.published_km || null, difficulty: null, type: null,
    status: ['official', 'verified', 'community'].includes(x.status) ? x.status : 'community',
    source: 'AltaRoam · ' + (x.source_label || (num ? 'χάραξη OpenStreetMap' : 'χωρίς πηγή χάραξης')),
    sourceUrl: x.source_url || (num ? 'https://www.openstreetmap.org/relation/' + num : null),
    operator: managed ? (x.network?.name || null) : (x.manager_url ? hostOf(x.manager_url) : null), website: x.manager_url || null,
    network: x.network?.slug || null, declaredAscent: x.ascent_m ?? null, declaredDescent: x.descent_m ?? null, eleNote: x.elevation_source || null,
    ref: x.ref || null, bundled: true, managed, pieces: joinLines(lines), geomState: 'ok', bbox: null
  };
  if (en.pieces.length) finishEntryGeom(en); else { en.pieces = null; en.geomState = 'none'; }
  // Πολυήμερη διαδρομή του site: ένα στάδιο ανά γραμμή του GPX (ή ανά στάδιο του site), με τη σειρά
  if (en.pieces && Array.isArray(x.stages) && x.stages.length > 1 && x.stages.length === lines.length) {
    en.siteStages = x.stages.map((st, i) => ({ name: st.name || null, km: st.km ?? null, pieces: joinLines([lines[i]]) })).filter(st => st.pieces.length);
    if (en.siteStages.length < 2) en.siteStages = null; else en.type = 'multi';
  }
  en.wpts = (x.waypoints || []).map(w => ({ lat: w[0], lon: w[1], name: w[2] }));
  return en;
}
const stageLegName = (st, i) => `Σκέλος ${i + 1}${st.name ? ' · ' + st.name : ''}`;
async function loadBundled() {
  try {
    const [trails, regions] = await Promise.all([apiGet('/trails?include=geometry'), apiGet('/regions').catch(() => ({ data: [] }))]);
    REGIONS = regions.data || [];
    for (const x of trails.data || []) { const en = apiEntry(x); S.cat.set(en.id, en); }
    S.apiMeta = trails.meta || null;
  } catch (e) {
    console.warn('AltaRoam API:', e);
    toast('Ο κατάλογος του AltaRoam δεν φορτώθηκε· παραμένει η αναζήτηση OSM («Μονοπάτια εδώ»).', 6000);
  }
  await loadOsmIndex();
}
// Μονοπάτια OpenStreetMap όλης της Ελλάδας από τη βάση του site (ανανεώνονται κάθε εβδομάδα): κύκλοι αμέσως, γραμμές ανά περιοχή
async function loadOsmIndex() {
  let res;
  try { res = await apiGet('/osm/index'); } catch (e) { console.warn('OSM index:', e); return; }
  for (const x of res.data || []) {
    const id = 'osm:r' + x.id, old = S.cat.get(id);
    S.cat.set(id, {
      ...(old || {}), id, osmId: x.id, name: x.name, nameAlt: [x.name_en, x.ref].filter(Boolean).join(' · '),
      region: old?.region || null, regionApprox: false, lengthKm: old?.lengthKm ?? x.km ?? null, declaredKm: null,
      difficulty: old?.difficulty || null, type: old?.type || null, status: 'community', source: 'OpenStreetMap',
      sourceUrl: 'https://www.openstreetmap.org/relation/' + x.id, operator: x.operator || null, website: x.website || null,
      network: x.network || null, ref: x.ref || null, fromDb: true, longSlug: x.long || null, center: x.c,
      bbox: old?.bbox || x.b, pieces: old?.pieces || null, geomState: old?.pieces?.length ? 'ok' : 'lazy'
    });
  }
  S.longs = {};
  for (const l of res.long || []) {
    S.longs[l.slug] = l;
    const kids = [...S.cat.values()].filter(e => e.longSlug === l.slug && e.bbox);
    const bbox = kids.length ? [Math.min(...kids.map(e => e.bbox[0])), Math.min(...kids.map(e => e.bbox[1])), Math.max(...kids.map(e => e.bbox[2])), Math.max(...kids.map(e => e.bbox[3]))] : null;
    S.cat.set('long:' + l.slug, {
      id: 'long:' + l.slug, longNet: true, longSlug: l.slug, name: l.name, nameAlt: l.name_en && l.name_en !== l.name ? l.name_en : null,
      status: 'community', source: 'Μεγάλη διαδρομή', operator: l.operator || null, website: l.website || null, stages: l.stages,
      stagesWithLines: l.stages_with_lines, lengthKm: kids.length ? Math.round(kids.reduce((s, e) => s + (e.lengthKm || 0), 0) * 10) / 10 : null,
      type: 'multi', geomState: l.stages_with_lines ? 'children' : 'none', pieces: null, bbox, region: null, difficulty: null
    });
  }
  S.osmUpdated = res.updated_at || null;
}
let dbLinesKey = '', dbLinesBusy = false;
async function loadDbLines() {
  if (dbLinesBusy || map.getZoom() < LINE_ZOOM) return;
  const b = map.getBounds().pad(0.15), box = [b.getSouth(), b.getWest(), b.getNorth(), b.getEast()].map(v => v.toFixed(2));
  if (box[2] - box[0] > 3 || box[3] - box[1] > 4) return;
  const key = box.join(','); if (key === dbLinesKey) return;
  const missing = [...S.cat.values()].some(e => e.fromDb && !e.pieces?.length && e.bbox && b.intersects([[e.bbox[0], e.bbox[1]], [e.bbox[2], e.bbox[3]]]));
  if (!missing) return;
  dbLinesBusy = true; dbLinesKey = key;
  try {
    const res = await apiGet('/osm/lines?bbox=' + key);
    let n = 0;
    for (const [id, lines] of Object.entries(res.data || {})) {
      const en = S.cat.get('osm:r' + id);
      if (!en || en.pieces?.length || !lines?.length) continue;
      en.pieces = joinLines(lines.map(l => l.map(c => [c[1], c[0]]))); finishEntryGeom(en); en.geomFrom = 'db'; n++;
    }
    if (n) drawCatalogMap();
  } catch (e) { console.warn('OSM lines:', e); dbLinesKey = ''; }
  finally { dbLinesBusy = false; }
}
async function dbEntryGeom(en) {
  const res = await apiGet('/osm/trails/' + en.osmId);
  const lines = res.data?.geometry?.coordinates || [];
  if (!lines.length) return false;
  en.pieces = joinLines(lines.map(l => l.map(c => [c[1], c[0]]))); finishEntryGeom(en); en.geomFrom = 'db';
  return !!en.pieces?.length;
}
async function longLegs(slug) {
  const res = await apiGet('/long/' + encodeURIComponent(slug) + '/trails');
  return (res.data || []).map(x => {
    const tmp = { pieces: joinLines((x.geometry?.coordinates || []).map(l => l.map(c => [c[1], c[0]]))) };
    finishEntryGeom(tmp);
    return tmp.pieces?.length ? makeLeg('trail', x.name, clone(tmp.pieces).map(pc => ({ p: pc.p.map(q => [q[0], q[1], null]), t: pc.t })),
      { source: `OSM σχέση ${x.id}`, sourceUrl: `https://www.openstreetmap.org/relation/${x.id}`, operator: x.operator || null, ref: 'osm:r' + x.id, status: 'community' }) : null;
  }).filter(Boolean);
}
async function apiNetworkLegs(net) {
  const res = await apiGet('/networks/' + encodeURIComponent(net) + '/trails');
  return (res.data || []).map(apiEntry).filter(e => e.pieces?.length)
    .map(e => makeLeg('trail', e.name, clone(e.pieces).map(pc => ({ p: pc.p.map(q => [q[0], q[1], null]), t: pc.t })), { source: e.source, sourceUrl: e.sourceUrl, operator: e.operator, ref: e.id, status: e.status }));
}
function loadCatalog() {
  for (const en of LS.get(K.catImp, [])) S.cat.set(en.id, en);
  for (const en of LS.get(K.catOsm, [])) if (!S.cat.has(en.id)) S.cat.set(en.id, en);
}
function persistCatalog() {
  // Ό,τι έρχεται από τη βάση του site (διαδρομές, μονοπάτια OSM, μεγάλες διαδρομές) ξαναφορτώνεται στο άνοιγμα· δεν κρατιέται στον browser
  const own = [...S.cat.values()].filter(e => !e.bundled && !e.fromDb && !e.longNet);
  const imp = own.filter(e => e.source !== 'OpenStreetMap' || e.imported);
  const osm = own.filter(e => e.source === 'OpenStreetMap' && !e.imported);
  LS.set(K.catImp, imp);
  if (!LS.set(K.catOsm, osm)) LS.set(K.catOsm, osm.map(e => ({ ...e, pieces: null, geomState: e.pieces ? 'lazy' : e.geomState })));
}
const entryType = en => en.type || 'unknown';
function filtered() {
  const q = $('#q').value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const reg = $('#fRegion').value, dif = $('#fDiff').value, typ = $('#fType').value;
  const mn = parseFloat($('#fMin').value), mx = parseFloat($('#fMax').value);
  const sts = $$('#filters .chips input:checked').map(i => i.value);
  const vb = $('#fView').checked ? map.getBounds() : null;
  const out = [];
  for (const en of S.cat.values()) {
    if (q) { const hay = [en.name, en.nameAlt, en.region, en.operator, en.network, en.source].join(' ').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); if (!hay.includes(q)) continue; }
    if (reg && en.region !== reg) continue;
    if (dif && (en.difficulty || '') !== dif) continue;
    if (typ && entryType(en) !== typ) continue;
    const km = en.lengthKm ?? en.declaredKm;
    if (!isNaN(mn) && !(km >= mn)) continue;
    if (!isNaN(mx) && !(km <= mx)) continue;
    if (!sts.includes(en.status)) continue;
    if ($('#fGeom').checked && en.geomState === 'none') continue;
    if (vb && en.bbox && !vb.intersects([[en.bbox[0], en.bbox[1]], [en.bbox[2], en.bbox[3]]])) continue;
    out.push(en);
  }
  const rank = { official: 0, verified: 1, community: 2 }, krank = { site: 0, long: 1, osm: 2 };
  return out.sort((a, b) => krank[kindOf(a)] - krank[kindOf(b)] || !!b.longNet - !!a.longNet || rank[a.status] - rank[b.status] || a.name.localeCompare(b.name, 'el'));
}
function kindBadge(en) {
  const k = kindOf(en);
  return `<span class="badge k-${k}"><b></b>${en.longNet ? 'Μεγάλη διαδρομή · ' + (en.stages || 0) + ' σκέλη' : SRC_KIND[k]}</span>`;
}
function geomLabel(en) {
  if (en.longNet) return en.stagesWithLines ? '' : `<span class="badge b-nogeom">Δεν υπάρχει χάραξη στο OSM</span>`;
  if (en.geomState === 'none') return `<span class="badge b-nogeom">Χωρίς διαθέσιμη χάραξη</span>`;
  if (en.geomState === 'children') return `<span class="small muted">χάραξη από σκέλη</span>`;
  if (en.geomState === 'lazy' || en.geomState === 'pending') return `<span class="small muted">χάραξη κατά την επιλογή</span>`;
  return '';
}
function renderCatalog() {
  const list = filtered();
  const regions = [...new Set([...S.cat.values()].map(e => e.region).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'el'));
  const diffs = [...new Set([...S.cat.values()].map(e => e.difficulty).filter(Boolean))].sort();
  const fill = (sel, vals, first) => { const cur = sel.value; sel.innerHTML = `<option value="">${first}</option>` + vals.map(v => `<option ${v === cur ? 'selected' : ''}>${esc(v)}</option>`).join(''); };
  fill($('#fRegion'), regions, 'Όλες'); fill($('#fDiff'), diffs, 'Όλες');
  $('#catCount').textContent = S.cat.size ? `${list.length} από ${S.cat.size} διαδρομές` : 'Ο κατάλογος είναι άδειος';
  $('#catList').innerHTML = !S.cat.size
    ? `<li class="empty">Πάτησε <b>«Μονοπάτια εδώ»</b> πάνω στον χάρτη για να φέρεις τις καταγεγραμμένες διαδρομές OpenStreetMap της περιοχής, άνοιξε ένα έτοιμο πολυήμερο ή κάνε <b>εισαγωγή καταλόγου</b> με χαράξεις, διαχειριστές και πηγές.</li>`
    : list.slice(0, 300).map(en => `<li class="it ${S.selCat === en.id ? 'sel' : ''}" data-id="${esc(en.id)}" tabindex="0">
      <h4>${esc(en.name)}</h4>
      <div class="meta">${kindBadge(en)}<span class="badge b-${en.status}">${STATUS[en.status]}</span>${geomLabel(en)}
        <span>${en.lengthKm != null ? fmtKm(en.lengthKm * 1000) : en.declaredKm ? 'δηλ. ' + fmtKm(en.declaredKm * 1000) : 'Μήκος: ' + UNKNOWN}</span>
        <span>${TYPE[entryType(en)] || 'Τύπος: ' + UNKNOWN}</span><span>Δυσκολία: ${esc(en.difficulty || UNKNOWN)}</span></div>
      <div class="meta"><span>${esc(en.region || 'Περιοχή: ' + UNKNOWN)}${en.regionApprox ? ' (κατά προσέγγιση)' : ''}</span><span>Πηγή: ${esc(en.source)}</span>${en.operator ? `<span>Διαχειριστής${en.source === 'OpenStreetMap' ? ' (δηλωμένος στο OSM)' : ''}: ${esc(en.operator)}</span>` : ''}</div>
    </li>`).join('') + (list.length > 300 ? `<li class="empty">Εμφανίζονται οι πρώτες 300. Στένεψε την αναζήτηση.</li>` : '');
  drawCatalogMap(list);
}
// Διαδρομές στον χάρτη: κύκλοι με αριθμό (ομαδοποίηση ανά περιοχή) σε μικρό ζουμ, γραμμές από LINE_ZOOM και πάνω.
const LINE_ZOOM = 11, CELL_PX = 64;
const repCache = new WeakMap();
function repPoint(en) {
  if (!en.pieces?.length) return en.center ? L.latLng(en.center[0], en.center[1]) : null;
  let r = repCache.get(en);
  if (!r || r.p !== en.pieces) {
    const pc = en.pieces[Math.floor(en.pieces.length / 2)], q = pc.p[Math.floor(pc.p.length / 2)];
    r = { p: en.pieces, ll: L.latLng(q[0], q[1]) }; repCache.set(en, r);
  }
  return r.ll;
}
function planRefs() { return new Set(allLegs().map(x => x.it.leg.ref).filter(Boolean)); }
let lastCatList = [];
function drawCatalogMap(list = lastCatList) {
  lastCatList = list;
  catLayer.clearLayers();
  const z = map.getZoom(), inPlan = planRefs();
  const sel = list.find(e => e.id === S.selCat) || S.cat.get(S.selCat);
  // Όσο το πλάνο έχει σκέλη, ο κατάλογος φαίνεται αχνός ώστε να ξεχωρίζει η διαδρομή (ζωντανεύει στο πέρασμα του ποντικιού)
  const dim = allLegs().length > 0 && !S.view;
  const line = (en, hi) => {
    if (dim && !hi && inPlan.has(en.id)) return;
    const faint = dim && !hi;
    for (const pc of en.pieces) {
      const ll = pc.p.map(q => [q[0], q[1]]);
      if (!faint) L.polyline(ll, { renderer: catRenderer, color: '#0b1823', weight: hi ? 9 : 6, opacity: .55, interactive: false }).addTo(catLayer);
      const full = { color: hi ? '#fff' : inPlan.has(en.id) ? PLAN_C : KIND_C[kindOf(en)], weight: hi ? 5 : kindOf(en) === 'osm' ? 3 : 3.5, opacity: 1, dashArray: null };
      const style = faint ? { color: baseKey === 'dark' ? '#9db3c2' : '#2f4656', weight: 2.5, opacity: .75, dashArray: '6 6' } : full;
      const pl = L.polyline(ll, { renderer: catRenderer, ...style });
      pl.on('click', () => { if (!S.mode) showDetail(en.id); }); pl.bindTooltip(esc(en.name), { sticky: true });
      if (faint) { pl.on('mouseover', () => pl.setStyle({ ...full, weight: 4 })); pl.on('mouseout', () => pl.setStyle(style)); }
      pl.addTo(catLayer);
    }
  };
  if (z >= LINE_ZOOM) {
    const vb = map.getBounds().pad(0.25);
    // γκρι (OSM) πρώτα, μετά πράσινες και πορτοκαλί από πάνω
    const order = { osm: 0, long: 1, site: 2 };
    for (const en of list.filter(e => e.pieces?.length && e !== sel && (!e.bbox || vb.intersects([[e.bbox[0], e.bbox[1]], [e.bbox[2], e.bbox[3]]]))).sort((a, b) => order[kindOf(a)] - order[kindOf(b)])) line(en, false);
    loadDbLines();
  } else {
    const cells = new Map();
    for (const en of list) {
      const ll = repPoint(en); if (!ll) continue;
      const px = map.project(ll, z), key = Math.floor(px.x / CELL_PX) + ':' + Math.floor(px.y / CELL_PX);
      let c = cells.get(key); if (!c) cells.set(key, c = { items: [], x: 0, y: 0 });
      c.items.push(en); c.x += px.x; c.y += px.y;
    }
    for (const c of cells.values()) {
      const n = c.items.length, at = map.unproject(L.point(c.x / n, c.y / n), z);
      // πορτοκαλί αν έχει διαδρομή του site, πράσινο αν έχει σκέλος μεγάλης διαδρομής, αλλιώς γκρι (OSM)· μπλε αν είναι στο πλάνο
      const kinds = new Set(c.items.map(kindOf));
      const cls = c.items.some(e => inPlan.has(e.id)) ? 'plan' : kinds.has('site') ? 'site' : kinds.has('long') ? 'long' : 'osm';
      const size = n === 1 ? 24 : n < 10 ? 32 : n < 50 ? 38 : 44;
      const mk = L.marker(at, { pane: 'clus', icon: L.divIcon({ className: 'tc tc-' + cls + (dim && cls !== 'plan' ? ' tc-dim' : ''), html: '<span>' + (n > 1 ? n : '') + '</span>', iconSize: [size, size] }), keyboard: false });
      const names = c.items.slice(0, 6).map(e => esc(e.name)).join('<br>') + (n > 6 ? `<br><i>…και ${n - 6} ακόμη</i>` : '');
      mk.bindTooltip(n > 1 ? `<b>${n} διαδρομές</b><br>${names}` : names, { direction: 'top', offset: [0, -size / 2] });
      mk.on('click', () => {
        if (S.mode) return;
        if (n === 1) return showDetail(c.items[0].id, true);
        const b = L.latLngBounds([]);
        c.items.forEach(e => e.bbox ? b.extend([[e.bbox[0], e.bbox[1]], [e.bbox[2], e.bbox[3]]]) : b.extend(repPoint(e)));
        const target = Math.max(map.getBoundsZoom(b, false, L.point(60, 60)), z + 2);
        map.flyTo(b.getCenter(), Math.min(target, 15), { duration: .6 });
      });
      mk.addTo(catLayer);
    }
  }
  if (sel?.pieces?.length) line(sel, true);
}
map.on('zoomend', () => drawCatalogMap());
map.on('moveend', () => { if (map.getZoom() >= LINE_ZOOM) drawCatalogMap(); });
['#q', '#fRegion', '#fDiff', '#fType', '#fMin', '#fMax', '#fGeom', '#fView'].forEach(s => $(s).addEventListener('input', renderCatalog));
$('#filters').addEventListener('change', renderCatalog);
map.on('moveend', () => { if ($('#fView').checked) renderCatalog(); });
$('#toggleFilters').addEventListener('click', e => { const f = $('#filters'); f.hidden = !f.hidden; e.currentTarget.setAttribute('aria-expanded', !f.hidden); });
$('#catList').addEventListener('click', e => { const li = e.target.closest('.it'); if (li) showDetail(li.dataset.id, true); });
$('#catList').addEventListener('keydown', e => { if (e.key === 'Enter') { const li = e.target.closest('.it'); if (li) showDetail(li.dataset.id, true); } });
$('#catClear').addEventListener('click', () => { for (const [k, v] of S.cat) if (v.source === 'OpenStreetMap' && !v.imported && !v.bundled) S.cat.delete(k); persistCatalog(); renderCatalog(); toast('Τα αποτελέσματα OSM καθαρίστηκαν'); });

async function ensureEntryGeom(en) {
  if (en.pieces?.length || en.geomState === 'none' || !en.osmId) return;
  if (en.fromDb) { try { if (await dbEntryGeom(en)) return; } catch (e) { console.warn('OSM από τη βάση:', e); } }
  try {
    toast('Φόρτωση χάραξης…', 0);
    wmtApply(en, await wmtDetails(en.osmId)); toast('', 1); finishEntryGeom(en); persistCatalog(); return;
  } catch (e) { console.warn('Waymarked Trails:', e); }
  try {
    if (en.geomState === 'children' || en.type === 'multi') {
      const ch = await fetchChildRelations(en.osmId, m => toast(m, 0));
      const kids = Object.values(ch.kids);
      en.pieces = kids.flatMap(k => stitchWays(relationWays(k)).map(pc => ({ p: pc.p, t: pc.t })));
      if (!kids.length) { const { rels } = await fetchRelationsGeom([en.osmId], null, false); const r = rels[en.osmId]; if (r) en.pieces = stitchWays(relationWays(r)); }
    } else {
      const { rels } = await fetchRelationsGeom([en.osmId], m => toast(m, 0), false);
      const r = rels[en.osmId]; en.pieces = r ? stitchWays(relationWays(r)) : [];
    }
    toast('', 1);
    finishEntryGeom(en);
    persistCatalog();
  } catch (e) { toast('Δεν φορτώθηκε η χάραξη: ' + e.message, 5000); }
}
function finishEntryGeom(en) {
  en.pieces = (en.pieces || []).filter(pc => pc.p.length > 1).map(pc => ({ p: pc.p.map(q => [+q[0].toFixed(6), +q[1].toFixed(6)]), t: pc.p.slice(1).map((_, i) => pc.t?.[i] || ';') }));
  if (!en.pieces.length) { en.pieces = null; en.geomState = 'none'; return; }
  en.geomState = 'ok';
  en.lengthKm = Math.round(piecesLength(en.pieces) / 100) / 10;
  if (!en.type) { const s = en.pieces[0].p[0], e = en.pieces.at(-1).p.at(-1); en.type = en.pieces.length === 1 ? (hav(s, e) < 300 ? 'loop' : 'linear') : null; }
  const b = L.latLngBounds(en.pieces.flatMap(pc => pc.p)); en.bbox = [b.getSouth(), b.getWest(), b.getNorth(), b.getEast()];
  if ((!en.region || en.regionApprox) && REGIONS.length) { const pc = en.pieces[Math.floor(en.pieces.length / 2)], q = pc.p[Math.floor(pc.p.length / 2)]; const r = regionOf(REGIONS, q[0], q[1]); if (r) { en.region = r; en.regionApprox = false; en.regionFromGeom = true; } }
}
async function showDetail(id, zoom) {
  const en = S.cat.get(id); if (!en) return;
  S.selCat = id;
  const box = $('#detail'); box.hidden = false;
  const paint = () => {
    if (en.longNet) return paintLong(box, en);
    const long = en.longSlug && S.longs?.[en.longSlug];
    const geom = en.geomState === 'none' ? `<p class="warn"><b>Δεν υπάρχει διαθέσιμη χάραξη</b> γι' αυτή τη διαδρομή. Μπορείς να τη σχεδιάσεις μόνος σου με «Χάραξη» ή «Δικό μου σκέλος».</p>` : '';
    const isMulti = en.type === 'multi' || en.geomState === 'children' || !!en.siteStages;
    const stagesHtml = en.siteStages ? `<p class="small" style="margin:.4rem 0 .2rem"><b>${en.siteStages.length} σκέλη</b> από το GPX της διαδρομής:</p><ol class="small" style="margin:0 0 .6rem 1.1rem;padding:0">${en.siteStages.map((st, i) => `<li>${esc(st.name || 'Σκέλος ' + (i + 1))}${st.km != null ? ' · ' + fmtKm(st.km * 1000) : ''}</li>`).join('')}</ol>` : '';
    box.innerHTML = `<button class="ibtn x" aria-label="Κλείσιμο">✕</button><h3>${esc(en.name)}${helpQ(en.siteStages ? 'site-stages' : 's5', 'η καρτέλα μονοπατιού')}</h3>
      <div class="meta">${kindBadge(en)}<span class="badge b-${en.status}">${STATUS[en.status]}</span>${geomLabel(en)}</div>
      ${long ? `<div class="long-note">Σκέλος της μεγάλης διαδρομής <b>${esc(long.name)}</b>. <button class="btn ghost" data-d="long" type="button">Όλη η διαδρομή</button></div>` : ''}
      ${geom}
      <dl class="kv">
        <dt>Μήκος</dt><dd>${en.lengthKm != null ? fmtKm(en.lengthKm * 1000) + ' (από τη χάραξη)' : UNKNOWN}${en.declaredKm ? ` · δηλωμένο ${fmtKm(en.declaredKm * 1000)}` : ''}</dd>
        <dt>Τύπος</dt><dd>${TYPE[entryType(en)] || UNKNOWN}</dd>
        <dt>Δυσκολία</dt><dd>${esc(en.difficulty || UNKNOWN)}</dd>
        <dt>Περιοχή</dt><dd>${esc(en.region || UNKNOWN)}${en.regionApprox ? ' (κατά προσέγγιση, από το κέντρο αναζήτησης)' : ''}</dd>
        ${en.from || en.to ? `<dt>Από / προς</dt><dd>${esc(en.from || '—')} → ${esc(en.to || '—')}</dd>` : ''}
        ${en.declaredAscent ? `<dt>Δηλωμένα υψομετρικά</dt><dd>↑ ${esc(en.declaredAscent)} μ · ↓ ${esc(en.declaredDescent ?? '?')} μ (${en.eleNote ? 'πηγή: ' + esc(en.eleNote) : 'ετικέτες OSM'})</dd>` : ''}
        <dt>${en.managed ? 'Φορέας' : 'Διαχειριστής'}</dt><dd>${en.managed && safeUrl(en.website) ? `<a href="${esc(safeUrl(en.website))}" target="_blank" rel="noopener">${esc(en.operator || en.website)}</a> <span class="muted">(φορέας διαχείρισης στο AltaRoam)</span>` : en.operator ? esc(en.operator) + (en.source === 'OpenStreetMap' ? ' <span class="muted">(δηλωμένος στο OSM — δεν σημαίνει επίσημη πιστοποίηση ή επιβεβαιωμένη συντήρηση)</span>' : '') : UNKNOWN}</dd>
        ${en.network ? `<dt>Δίκτυο</dt><dd>${esc({ iwn: 'Διεθνές', nwn: 'Εθνικό', rwn: 'Περιφερειακό', lwn: 'Τοπικό' }[en.network] || en.network)}</dd>` : ''}
        <dt>Πηγή</dt><dd>${safeUrl(en.sourceUrl) ? `<a href="${esc(safeUrl(en.sourceUrl))}" target="_blank" rel="noopener">${esc(en.source)}</a>` : esc(en.source)}${safeUrl(en.website) ? ` · <a href="${esc(safeUrl(en.website))}" target="_blank" rel="noopener">ιστότοπος</a>` : ''}</dd>
        ${en.nameAlt ? `<dt>Λοιπά</dt><dd>${esc(en.nameAlt)}</dd>` : ''}
      </dl>
      ${stagesHtml}
      <div class="row wrap edit">
        ${en.siteStages ? `<button class="btn acc" data-d="stagesnew">Νέο πλάνο με όλη τη διαδρομή</button>` : ''}
        ${en.geomState !== 'none' ? `<button class="btn ${en.siteStages ? '' : 'acc'}" data-d="add">Προσθήκη στο πλάνο</button><button class="btn" data-d="rev">Προσθήκη αντίστροφα</button>${isMulti ? `<button class="btn" data-d="stages">Ένα σκέλος ανά ημέρα</button>` : ''}` : ''}
        ${en.bbox ? `<button class="btn ghost" data-d="zoom">Εστίαση</button>` : ''}
      </div>`;
  };
  paint();
  renderCatalog();
  if (innerWidth <= 820) setSheet('peek');
  if (zoom && en.bbox) map.fitBounds([[en.bbox[0], en.bbox[1]], [en.bbox[2], en.bbox[3]]], fitPad());
  if (!en.pieces?.length && en.geomState !== 'none' && en.osmId) { await ensureEntryGeom(en); if (S.selCat === id) { paint(); renderCatalog(); if (zoom && en.bbox) map.fitBounds([[en.bbox[0], en.bbox[1]], [en.bbox[2], en.bbox[3]]], fitPad()); } }
  // ακριβέστερη περιοχή από το μέσο της χάραξης (μία κλήση ανά διαδρομή)
  if (en.regionApprox && en.pieces?.length && !en.regionFromGeom) {
    const pc = en.pieces[Math.floor(en.pieces.length / 2)], q = pc.p[Math.floor(pc.p.length / 2)];
    const r = await reverseRegion(q[0], q[1]);
    if (r) { en.region = r; en.regionApprox = false; en.regionFromGeom = true; persistCatalog(); if (S.selCat === id) paint(); renderCatalog(); }
  }
}
// Μεγάλη διαδρομή (λίστα του site): τα σκέλη της από το OSM, με τη σειρά τους
function paintLong(box, en) {
  const kids = [...S.cat.values()].filter(e => e.longSlug === en.longSlug && !e.longNet);
  box.innerHTML = `<button class="ibtn x" aria-label="Κλείσιμο">✕</button><h3>${esc(en.name)}${helpQ('s6', 'μεγάλες διαδρομές')}</h3>
    <div class="meta">${kindBadge(en)}${geomLabel(en)}</div>
    ${en.stagesWithLines ? '' : `<p class="warn"><b>Δεν υπάρχει χάραξη αυτής της διαδρομής στο OpenStreetMap.</b> Δεν σχεδιάζουμε τίποτα που δεν υπάρχει· δες τη διαδρομή στον ιστότοπο του φορέα ή σχεδίασέ τη με «Χάραξη».</p>`}
    <dl class="kv">
      <dt>Σκέλη στο OSM</dt><dd>${en.stagesWithLines || 0}${en.stages > en.stagesWithLines ? ` (και ${en.stages - en.stagesWithLines} χωρίς γραμμή)` : ''}</dd>
      <dt>Μήκος</dt><dd>${en.lengthKm ? fmtKm(en.lengthKm * 1000) + ' (άθροισμα σκελών OSM)' : UNKNOWN}</dd>
      <dt>Φορέας</dt><dd>${esc(en.operator || UNKNOWN)}</dd>
      ${safeUrl(en.website) ? `<dt>Ιστότοπος</dt><dd><a href="${esc(safeUrl(en.website))}" target="_blank" rel="noopener">${esc(en.website.replace(/^https?:\/\//, ''))}</a></dd>` : ''}
      <dt>Πηγή χάραξης</dt><dd>OpenStreetMap (κοινοτικά δεδομένα — όχι επίσημη πιστοποίηση)</dd>
    </dl>
    ${kids.length ? `<ol class="small" style="margin:.3rem 0 .6rem 1.1rem;padding:0">${kids.slice(0, 40).map(k => `<li><a href="#" data-kid="${esc(k.id)}">${esc(k.name)}</a>${k.lengthKm ? ' · ' + fmtKm(k.lengthKm * 1000) : ''}</li>`).join('')}</ol>` : ''}
    <div class="row wrap edit">
      ${en.stagesWithLines ? `<button class="btn acc" data-d="longnew">Νέο πλάνο με όλη τη διαδρομή</button><button class="btn" data-d="longadd">Προσθήκη στο πλάνο (ένα σκέλος ανά ημέρα)</button>` : ''}
      ${en.bbox ? `<button class="btn ghost" data-d="zoom">Εστίαση</button>` : ''}
    </div>`;
}
async function newPlanFromEntry(en) {
  if (!(await guardUnsaved())) return;
  try {
    const legs = await legsFromEntry(en, { stages: true });
    if (!legs.length) return toast('Δεν βρέθηκαν σκέλη με χάραξη.');
    startPresetPlan(en.name, legs, `Σκέλη από το GPX της διαδρομής στο AltaRoam (${legs.length}). Έλεγξε τη σειρά, τα ονόματα και τις διανυκτερεύσεις πριν από την εκδρομή.`);
  } catch (e) { toast('Σφάλμα: ' + e.message, 6000); }
}
async function addLong(en, asNew) {
  try {
    toast('Φόρτωση σκελών…', 0);
    const legs = await longLegs(en.longSlug); toast('', 1);
    if (!legs.length) return toast('Δεν βρέθηκαν σκέλη με χάραξη.');
    if (asNew) return startPresetPlan(en.name, legs, `Σκέλη από το OpenStreetMap (${legs.length}). Έλεγξε τη σειρά και τα κενά πριν από την εκδρομή.`);
    addLegs(legs, { dayEach: true }); toast(`Προστέθηκε: ${en.name} (${legs.length} σκέλη)`); fitPlan();
  } catch (e) { toast('Δεν φορτώθηκαν τα σκέλη: ' + e.message, 5000); }
}
$('#detail').addEventListener('click', e => {
  const kid = e.target.closest('[data-kid]'); if (kid) { e.preventDefault(); return showDetail(kid.dataset.kid, true); }
  const b = e.target.closest('button'); if (!b) return;
  const en = S.cat.get(S.selCat);
  if (b.classList.contains('x')) { $('#detail').hidden = true; S.selCat = null; return renderCatalog(); }
  if (!en) return;
  if (b.dataset.d === 'long' && en.longSlug) return showDetail('long:' + en.longSlug, true);
  if (b.dataset.d === 'longnew') return addLong(en, true);
  if (b.dataset.d === 'longadd') return addLong(en, false);
  if (b.dataset.d === 'add') addEntry(en);
  if (b.dataset.d === 'rev') addEntry(en, { reverse: true });
  if (b.dataset.d === 'stages') addEntry(en, { stages: true });
  if (b.dataset.d === 'stagesnew') newPlanFromEntry(en);
  if (b.dataset.d === 'zoom' && en.bbox) map.fitBounds([[en.bbox[0], en.bbox[1]], [en.bbox[2], en.bbox[3]]], fitPad());
});

// «Μονοπάτια εδώ»
async function trailsHere() {
  if (map.getZoom() < 9) return toast('Μεγέθυνε λίγο ακόμη (ζουμ 9+) για να ψάξω μονοπάτια στην περιοχή.');
  const b = map.getBounds();
  const btn = $('#hereBtn'); btn.disabled = true;
  let list;
  try {
    toast('Αναζήτηση μονοπατιών OpenStreetMap στην περιοχή…', 0);
    list = await wmtList(b.getSouth(), b.getWest(), b.getNorth(), b.getEast());
  } catch (e) { console.warn('Waymarked Trails:', e); btn.disabled = false; return trailsHereOverpass(); }
  try {
    const c = b.getCenter(); const region = list.length && !REGIONS.length ? await reverseRegion(c.lat, c.lng) : null;
    let added = 0; const need = [];
    for (const r of list) {
      const id = 'osm:r' + r.id;
      if (S.cat.has(id) && S.cat.get(id).pieces) continue;
      const en = wmtEntry(r, region);
      if (!S.cat.has(id)) added++;
      S.cat.set(id, en);
      if (en.geomState === 'pending') need.push(en);
    }
    renderCatalog(); setTab('catalog');
    let done = 0, failed = 0;
    const worker = async () => {
      while (need.length) {
        const en = need.shift();
        try { wmtApply(en, await wmtDetails(en.osmId)); finishEntryGeom(en); }
        catch { en.geomState = 'lazy'; failed++; }
        toast(`Χαράξεις ${++done}/${done + need.length}…`, 0);
        if (done % 4 === 0) renderCatalog();
      }
    };
    await Promise.all(Array.from({ length: 5 }, worker));
    persistCatalog(); renderCatalog();
    toast(list.length ? `Βρέθηκαν ${list.length} διαδρομές OSM (${added} νέες)${failed ? ` · ${failed} χωρίς χάραξη ακόμη, φορτώνουν όταν τις επιλέξεις` : ''}` : 'Δεν υπάρχουν καταγεγραμμένες πεζοπορικές διαδρομές OSM σε αυτή την περιοχή. Απομάκρυνε το ζουμ για ευρύτερη αναζήτηση ή σχεδίασε με «Χάραξη» / «Δικό μου σκέλος».', 5000);
  } catch (e) { toast(e.message, 6000); }
  finally { btn.disabled = false; }
}
async function trailsHereOverpass() {
  if (map.getZoom() < 9) return;
  const b = map.getBounds(), bb = [b.getSouth(), b.getWest(), b.getNorth(), b.getEast()].map(v => v.toFixed(4)).join(',');
  const btn = $('#hereBtn'); btn.disabled = true;
  try {
    const d = await overpass(`[out:json][timeout:60];rel["type"="route"]["route"~"^(hiking|foot)$"](${bb})->.a;.a out body bb;rel(br.a)["route"~"^(hiking|foot)$"]->.p;.p out body bb;`, m => toast(m, 0));
    const c = b.getCenter(); const region = await reverseRegion(c.lat, c.lng);
    const rels = d.elements.filter(e => e.type === 'relation');
    let added = 0; const needGeom = [];
    for (const r of rels) {
      const id = 'osm:r' + r.id;
      if (S.cat.has(id) && S.cat.get(id).pieces) continue;
      const en = osmEntry(r, region);
      const hasKids = (r.members || []).some(m => m.type === 'relation');
      const diag = en.bbox ? hav([en.bbox[0], en.bbox[1]], [en.bbox[2], en.bbox[3]]) : 0;
      en.geomState = hasKids ? 'children' : diag > 120000 ? 'lazy' : 'pending';
      if (!(r.members || []).length) en.geomState = 'none';
      if (en.geomState === 'pending') needGeom.push(r.id);
      if (!S.cat.has(id)) added++;
      S.cat.set(id, en);
    }
    for (let i = 0; i < needGeom.length; i += 40) {
      const ids = needGeom.slice(i, i + 40);
      const { rels: gr, tags: wt } = await fetchRelationsGeom(ids, m => toast(`${m} (χαράξεις ${Math.min(i + 40, needGeom.length)}/${needGeom.length})`, 0), true);
      for (const id of ids) { const en = S.cat.get('osm:r' + id), r = gr[id]; en.pieces = r ? stitchWays(relationWays(r, wt)) : []; en.hasTags = true; finishEntryGeom(en); }
      renderCatalog();
    }
    persistCatalog(); renderCatalog();
    toast(rels.length ? `Βρέθηκαν ${rels.length} διαδρομές OSM (${added} νέες)` : 'Δεν βρέθηκαν καταγεγραμμένες πεζοπορικές διαδρομές OSM σε αυτή την περιοχή.', 4500);
    setTab('catalog');
  } catch (e) { toast(e.message, 6000); }
  finally { btn.disabled = false; }
}
$('#hereBtn').addEventListener('click', trailsHere);

// εισαγωγή καταλόγου
$('#catImportBtn').addEventListener('click', async () => {
  const r = await ask(`<h3>Εισαγωγή καταλόγου</h3><p class="small">Δέχεται JSON (πίνακας) ή GeoJSON FeatureCollection. Ανά διαδρομή: <code>name</code>, <code>region</code>, <code>lengthKm</code>, <code>difficulty</code>, <code>type</code> (loop/linear/multi), <code>status</code> (official/managed/verified/community), <code>operator</code>, <code>source</code>, <code>sourceUrl</code>, <code>website</code>, προαιρετικά <code>osmId</code> και γεωμετρία LineString/MultiLineString. Χωρίς γεωμετρία ή osmId η διαδρομή εμφανίζεται ως «Χωρίς διαθέσιμη χάραξη».</p>`, [['cancel', 'Άκυρο'], ['tpl', 'Λήψη προτύπου'], ['ok', 'Επιλογή αρχείου', 'acc']]);
  if (r === 'tpl') download('altaroam-catalog-template.json', JSON.stringify({ type: 'FeatureCollection', features: [{ type: 'Feature', properties: { id: '', name: '', region: '', lengthKm: null, difficulty: '', type: 'linear', status: 'official', operator: '', source: '', sourceUrl: '', website: '', osmId: null }, geometry: null }] }, null, 2), 'application/json');
  if (r === 'ok') $('#catFile').click();
});
$('#catFile').addEventListener('change', async e => {
  const f = e.target.files[0]; e.target.value = ''; if (!f) return;
  try {
    const n = importCatalog(JSON.parse(await f.text()), f.name);
    persistCatalog(); renderCatalog(); toast(`Εισήχθησαν ${n} διαδρομές από ${f.name}`);
  } catch (err) { ask(`<h3>Η εισαγωγή απέτυχε</h3><p>${esc(err.message)}</p>`); }
});
function importCatalog(data, fname) {
  const arr = Array.isArray(data) ? data.map(o => ({ props: o, geom: o.geometry || null })) : data.type === 'FeatureCollection' ? data.features.map(f => ({ props: f.properties || {}, geom: f.geometry })) : null;
  if (!arr) throw new Error('Μη αναγνωρίσιμη μορφή: αναμένεται πίνακας JSON ή GeoJSON FeatureCollection.');
  const stMap = s => { s = String(s || '').toLowerCase(); if (/official|managed|επίσημ|διαχειρ/.test(s)) return 'official'; if (/verif|επαλ|επιβεβ/.test(s)) return 'verified'; return 'community'; };
  const tyMap = s => { s = String(s || '').toLowerCase(); if (/loop|κυκλ|round/.test(s)) return 'loop'; if (/multi|πολυ|stage/.test(s)) return 'multi'; if (/linear|γραμμ|point/.test(s)) return 'linear'; return null; };
  let n = 0;
  for (const { props: p, geom } of arr) {
    if (!p.name) continue;
    let pieces = null;
    const g = geom || (p.coordinates ? { type: 'LineString', coordinates: p.coordinates } : null);
    if (g?.type === 'LineString') pieces = [{ p: g.coordinates.map(c => [c[1], c[0], c[2] ?? null]), t: [] }];
    if (g?.type === 'MultiLineString') pieces = g.coordinates.map(l => ({ p: l.map(c => [c[1], c[0], c[2] ?? null]), t: [] }));
    const osmId = p.osmId ? parseInt(String(p.osmId).replace(/\D/g, '')) || null : null;
    const en = {
      id: 'cat:' + (p.id || safeName(p.name) + '_' + n), name: String(p.name), nameAlt: p.nameAlt || '', region: p.region || null, regionApprox: false,
      lengthKm: p.lengthKm != null && p.lengthKm !== '' ? +p.lengthKm : null, declaredKm: null, difficulty: p.difficulty || null, type: tyMap(p.type),
      status: stMap(p.status), source: p.source || fname, sourceUrl: p.sourceUrl || null, operator: p.operator || null, website: p.website || null,
      network: p.network || null, osmId, imported: true, pieces, geomState: pieces ? 'ok' : osmId ? 'lazy' : 'none', bbox: null
    };
    if (pieces) { const keepLen = en.lengthKm; finishEntryGeom(en); if (keepLen != null) en.lengthKm = keepLen; }
    S.cat.set(en.id, en); n++;
  }
  return n;
}

// ================= έτοιμες πολυήμερες =================
const PRESETS = {
  menalon: { name: 'Menalon Trail', osmId: 19773901, website: 'https://menalontrail.eu/', network: 'menalon' },
  andros: { name: 'Andros Route', find: `[out:json][timeout:60];(rel["route"~"^(hiking|foot)$"]["name"~"^(Andros Route|Διαδρομή Άνδρου|Ανδρος Route)$",i](37.6,24.6,38.05,25.05);rel["route"~"^(hiking|foot)$"]["name:en"~"^Andros Route$",i](37.6,24.6,38.05,25.05););out tags;`, check: () => true }
};
function bundledNetworkLegs(net) {
  return [...S.cat.values()].filter(e => e.bundled && e.network === net && e.pieces?.length)
    .sort((a, b) => (parseFloat(a.ref) || 0) - (parseFloat(b.ref) || 0))
    .map(e => makeLeg('trail', e.name, clone(e.pieces).map(pc => ({ p: pc.p.map(q => [q[0], q[1], null]), t: pc.t })), { source: e.source, sourceUrl: e.sourceUrl, operator: e.operator, ref: e.id, status: e.status }));
}
function startPresetPlan(name, legs, note) {
  S.plan = newPlan(); S.plan.name = name; S.undo = []; S.sel = null;
  S.plan.days = legs.map(l => ({ id: uid('day'), name: l.name, items: [{ type: 'leg', leg: l }] }));
  S.plan.note = note || '';
  changed({ fit: true }); setTab('plan');
  toast(`${name}: ${legs.length} σκέλη, ένα ανά ημέρα. Φορτώνω υψόμετρα…`, 4000);
  ensureEle(legs.map(l => l.id));
}
async function openPreset(k) {
  const P = PRESETS[k];
  if (!(await guardUnsaved())) return;
  if (P.network && !P.osmId) {
    let legs = await apiNetworkLegs(P.network).catch(() => []);
    if (!legs.length) legs = bundledNetworkLegs(P.network);
    if (!legs.length) return ask(`<h3>${P.name}</h3><p>Ο κατάλογος δεν έχει χάραξη γι' αυτή τη διαδρομή.</p>`);
    return startPresetPlan(P.name, legs, P.note);
  }
  try {
    let el;
    if (P.osmId) el = { id: P.osmId, tags: { name: P.name, website: P.website }, members: [{ type: 'relation' }] };
    else {
      let viaWmt = null;
      try { toast('Αναζήτηση στο OpenStreetMap…', 0); viaWmt = (await wmtSearch(P.name)).find(r => (r.name || '').trim().toLowerCase() === P.name.toLowerCase()) || false; } catch (e) { console.warn('Waymarked Trails:', e); }
      if (viaWmt) el = { id: viaWmt.id, tags: { name: viaWmt.name }, members: [{ type: 'relation' }] };
      else if (viaWmt === false) el = null;
      else { const d = await overpass(P.find, m => toast(m, 0)); el = d.elements.find(P.check); }
    }
    toast('', 1);
    if (!el) {
      const r = await ask(`<h3>${P.name}: δεν βρέθηκαν δεδομένα</h3><p>Στο OpenStreetMap δεν υπάρχει καταγεγραμμένη η ενιαία διαδρομή «${P.name}» με χάραξη, οπότε δεν δημιουργώ έτοιμο πλάνο. Υπάρχουν όμως οι επιμέρους διαδρομές του δικτύου «Andros Routes» (δηλωμένος διαχειριστής στο OSM).</p><p class="small muted">Μπορείς να τις φέρεις στον κατάλογο και να συνθέσεις μόνος σου πολυήμερο.</p>`, [['cancel', 'Κλείσιμο'], ['load', 'Φόρτωση διαδρομών Άνδρου', 'acc']]);
      if (r === 'load') { map.fitBounds([[37.78, 24.68], [37.98, 24.98]]); setTimeout(trailsHere, 700); }
      return;
    }
    const en = { ...osmEntry(el, null), type: 'multi' };
    const legs = await legsFromEntry(en, { stages: true });
    if (!legs.length) return ask(`<h3>${P.name}</h3><p>Η σχέση OSM βρέθηκε αλλά δεν έχει διαθέσιμη χάραξη.</p>`);
    S.plan = newPlan(); S.plan.name = P.name; S.undo = []; S.sel = null;
    S.plan.days = legs.map(l => ({ id: uid('day'), name: l.name, items: [{ type: 'leg', leg: l }] }));
    S.plan.note = `Από OSM σχέση ${el.id}${el.tags?.website ? ' · ' + el.tags.website : ''}`;
    changed({ fit: true }); setTab('plan');
    toast(`${P.name}: ${legs.length} σκέλη, ένα ανά ημέρα. Φορτώνω υψόμετρα…`, 4000);
    ensureEle(legs.map(l => l.id));
  } catch (e) {
    const legs = P.network ? bundledNetworkLegs(P.network) : [];
    if (legs.length) return startPresetPlan(P.name, legs, 'Από τον κατάλογο v4 (χωρίς στοιχεία επιφάνειας, το OSM δεν απάντησε).');
    toast('Σφάλμα: ' + e.message, 6000);
  }
}
$$('.preset').forEach(b => b.addEventListener('click', () => openPreset(b.dataset.preset)));

// ================= λειτουργίες χάρτη (χάραξη, σκέλος, στάση) =================
function lastEnd() { const l = allLegs().at(-1); return l ? legEnds(l.it.leg)?.end : null; }
function startMode(type) {
  if (S.view) return;
  endMode();
  $('#detail').hidden = true;
  S.mode = { type, pts: [], fromEnd: !!lastEnd(), result: null, profile: 'hiking-mountain' };
  if (type !== 'stop' && S.mode.fromEnd) S.mode.pts.push(lastEnd().slice(0, 2));
  $$('[data-mode]').forEach(b => b.classList.toggle('on', b.dataset.mode === type));
  map.getContainer().style.cursor = 'crosshair'; document.body.classList.add('moding');
  if (innerWidth <= 820) setSheet('peek');
  paintMode();
}
function endMode() {
  S.mode = null; modeLayer.clearLayers(); $('#modeBar').hidden = true;
  $$('[data-mode]').forEach(b => b.classList.remove('on')); map.getContainer().style.cursor = ''; document.body.classList.remove('moding');
}
function paintMode() {
  const m = S.mode, bar = $('#modeBar'); if (!m) return;
  bar.hidden = false; modeLayer.clearLayers();
  if (m.type === 'stop') { bar.innerHTML = `<p><b>Στάση / διανυκτέρευση:</b> πάτησε στον χάρτη το σημείο.</p><div class="row"><button class="btn sm ghost" data-m="cancel">Άκυρο</button></div>`; return; }
  if (m.type === 'cutleg') {
    const x = findLeg(m.legId); if (!x) return endMode();
    const places = legPlaces(x.it.leg);
    for (const pl of places) {
      L.circleMarker([pl.lat, pl.lon], { pane: 'mode', radius: 7, color: '#fff', weight: 2, fillColor: '#FF6B00', fillOpacity: 1, bubblingMouseEvents: false })
        .bindTooltip(esc(pl.name)).on('click', () => cutLegHere(m.legId, pl.at, pl.name)).addTo(modeLayer);
    }
    bar.innerHTML = `<p><b>Κόψιμο σκέλους «${esc(x.it.leg.name)}»${helpQ('cut', 'κόψιμο σκέλους')}:</b> πάτα στον χάρτη πάνω στο σκέλος το σημείο όπου θα κοπεί στα δύο${places.length ? ', ή μία από τις πορτοκαλί κουκκίδες (χωριά και σημεία του GPX)' : ''}.</p><div class="row"><button class="btn sm ghost" data-m="cancel">Άκυρο</button></div>`;
    return;
  }
  const label = i => i === 0 ? 'Αφετηρία' : i === m.pts.length - 1 ? 'Τερματισμός' : `Ενδιάμεσο ${i}`;
  m.pts.forEach((p, i) => {
    const mk = L.marker(p, { draggable: true, pane: 'mode', icon: L.divIcon({ className: 'wp', html: i === 0 ? 'Α' : i === m.pts.length - 1 && i ? 'Τ' : String(i), iconSize: [26, 26] }) }).addTo(modeLayer);
    mk.on('dragend', () => { m.pts[i] = [mk.getLatLng().lat, mk.getLatLng().lng]; m.result = null; paintMode(); });
    mk.on('click', () => { if (m.pts.length > 1) { m.pts.splice(i, 1); m.result = null; paintMode(); } });
  });
  if (m.type === 'manual' && m.pts.length > 1) L.polyline(m.pts, { pane: 'mode', color: '#fff', weight: 4, dashArray: '10 7' }).addTo(modeLayer);
  if (m.type === 'route' && m.result) {
    L.polyline(m.result.p.map(q => [q[0], q[1]]), { pane: 'mode', color: '#fff', weight: 6 }).addTo(modeLayer);
    for (const r of runs(m.result, isRoad)) L.polyline(r.map(q => [q[0], q[1]]), { pane: 'mode', color: '#FFE14D', weight: 3, dashArray: '8 6' }).addTo(modeLayer);
  } else if (m.type === 'route' && m.pts.length > 1) L.polyline(m.pts, { pane: 'mode', color: '#fff', weight: 2, dashArray: '2 6', opacity: .7 }).addTo(modeLayer);
  let res = '';
  if (m.result) {
    const s = legStats({ pieces: [m.result] });
    res = `<div class="meta" style="margin-bottom:8px">${statLine(s)}</div>`;
  }
  if (m.error) res = `<p class="small warn">${esc(m.error)}</p>`;
  bar.innerHTML = `<p><b>${m.type === 'route' ? 'Χάραξη στην περιοχή' : 'Δικό μου σκέλος'}${helpQ('s10', 'χάραξη και τμήμα')}:</b> ${m.type === 'route' ? 'πάτα στον χάρτη αφετηρία, ενδιάμεσα και τερματισμό. Η χάραξη ακολουθεί το καταγεγραμμένο δίκτυο OSM (BRouter).' : 'πάτα σημεία· ενώνονται με ευθείες.'} Σύρε σημείο για μετακίνηση, πάτα το για αφαίρεση.</p>
    ${m.pts.length ? `<ol>${m.pts.map((p, i) => `<li>${label(i)}${i === 0 && m.fromEnd ? ' (τέλος πλάνου)' : ''}</li>`).join('')}</ol>` : ''}
    ${res}
    <div class="row wrap">
      ${m.type === 'route' ? `<select data-m="prof" aria-label="Προφίλ"><option value="hiking-mountain" ${m.profile === 'hiking-mountain' ? 'selected' : ''}>Πεζοπορία (βουνό)</option><option value="shortest" ${m.profile === 'shortest' ? 'selected' : ''}>Συντομότερη</option></select>
        <button class="btn sm" data-m="calc" ${m.pts.length < 2 ? 'disabled' : ''}>Υπολογισμός</button>` : ''}
      <button class="btn sm acc" data-m="add" ${m.type === 'route' ? (!m.result ? 'disabled' : '') : (m.pts.length < 2 ? 'disabled' : '')}>Προσθήκη στο πλάνο</button>
      ${m.type === 'route' && m.error && m.pts.length > 1 ? `<button class="btn sm" data-m="straight">Ως ευθεία (εκτός δικτύου)</button>` : ''}
      <button class="btn sm ghost" data-m="undo" ${!m.pts.length ? 'disabled' : ''}>Αναίρεση σημείου</button>
      <button class="btn sm ghost" data-m="cancel">Άκυρο</button>
    </div>`;
}
$('#modeBar').addEventListener('click', async e => {
  const b = e.target.closest('[data-m]'); if (!b || b.tagName === 'SELECT') return;
  const m = S.mode; if (!m) return;
  const a = b.dataset.m;
  if (a === 'cancel') return endMode();
  if (a === 'undo') { m.pts.pop(); m.result = null; m.error = null; return paintMode(); }
  if (a === 'calc') {
    b.disabled = true; b.textContent = 'Υπολογισμός…'; m.error = null;
    try { m.result = await routeBRouter(m.pts, m.profile); } catch (err) { m.error = 'Η υπηρεσία δρομολόγησης (BRouter) δεν έδωσε διαδρομή: ' + err.message; m.result = null; }
    return paintMode();
  }
  if (a === 'straight' || (a === 'add' && m.type === 'manual')) {
    const p = densify(m.pts.map(q => [q[0], q[1], null]));
    const leg = makeLeg('manual', a === 'straight' ? 'Ευθεία (εκτός δικτύου)' : `Δικό μου σκέλος ${allLegs().filter(x => x.it.leg.kind === 'manual').length + 1}`, [{ p, t: Array(p.length - 1).fill('manual;') }], { source: 'Χειροκίνητο' });
    endMode(); addLegs([leg]); return toast('Προστέθηκε το σκέλος');
  }
  if (a === 'add' && m.result) {
    const leg = makeLeg('routed', `Χάραξη ${allLegs().filter(x => x.it.leg.kind === 'routed').length + 1}`, [m.result], { source: 'BRouter (' + (m.profile === 'shortest' ? 'συντομότερη' : 'πεζοπορία βουνού') + ')', sourceUrl: 'https://brouter.de/', eleSource: m.result.p.every(q => q[2] != null) ? 'BRouter (SRTM)' : null });
    endMode(); addLegs([leg]); return toast('Προστέθηκε η χάραξη');
  }
});
$('#modeBar').addEventListener('change', e => { if (e.target.dataset.m === 'prof' && S.mode) { S.mode.profile = e.target.value; S.mode.result = null; paintMode(); } });
map.on('click', async e => {
  const m = S.mode; if (!m) return;
  if (m.type === 'cutleg') {
    const x = findLeg(m.legId); if (!x) return endMode();
    const c = map.latLngToContainerPoint(e.latlng);
    let best = null;
    for (const t of legTrack(x.it.leg)) { const px = c.distanceTo(map.latLngToContainerPoint([t.q[0], t.q[1]])); if (!best || px < best.px) best = { px, t }; }
    if (!best || best.px > 30) return toast('Πάτα πάνω στη γραμμή του σκέλους.');
    return cutLegHere(m.legId, best.t, null);
  }
  if (m.type === 'stop') {
    const days = S.plan.days.map((d, i) => `<option value="${i}" ${i === S.plan.days.length - 1 ? 'selected' : ''}>Ημέρα ${i + 1}${d.name ? ' – ' + esc(d.name) : ''}</option>`).join('');
    const r = await ask(`<h3>Νέα στάση</h3><label>Όνομα<input id="stName" value="Στάση" maxlength="80"></label><label style="margin-top:8px">Τύπος<select id="stKind"><option value="stop">Στάση</option><option value="overnight">Διανυκτέρευση</option></select></label><label style="margin-top:8px">Ημέρα<select id="stDay">${days}</select></label>`, [['cancel', 'Άκυρο'], ['ok', 'Προσθήκη', 'acc']]);
    if (r === 'ok') {
      pushUndo();
      S.plan.days[+$('#stDay').value].items.push({ type: 'stop', id: uid('stop'), name: $('#stName').value.trim() || 'Στάση', kind: $('#stKind').value, lat: e.latlng.lat, lon: e.latlng.lng });
      endMode(); changed();
    }
    return;
  }
  m.pts.push([e.latlng.lat, e.latlng.lng]); m.result = null; m.error = null; paintMode();
});
$$('[data-mode]').forEach(b => b.addEventListener('click', () => S.mode?.type === b.dataset.mode ? endMode() : startMode(b.dataset.mode)));
addEventListener('keydown', e => { if (e.key === 'Escape' && S.mode) endMode(); });

// σύνδεση κενού
async function connectGap(g, how) {
  let piece;
  if (how === 'route') {
    toast('Δρομολόγηση στο δίκτυο…', 0);
    try { piece = await routeBRouter([g.a, g.b]); toast('', 1); }
    catch (e) { toast('Η δρομολόγηση απέτυχε· χρησιμοποίησε ευθεία σύνδεση. (' + e.message + ')', 6000); return; }
  } else { const p = densify([[g.a[0], g.a[1], g.a[2] ?? null], [g.b[0], g.b[1], g.b[2] ?? null]]); piece = { p, t: Array(p.length - 1).fill('manual;') }; }
  pushUndo();
  if (g.kind === 'internal') {
    const x = findLeg(g.legId); const leg = x.it.leg;
    const A = leg.pieces[g.i], B = leg.pieces[g.i + 1];
    A.t.push(piece.t[0] || ';');
    A.p.push(...piece.p.slice(1, -1)); A.t.push(...piece.t.slice(1));
    A.p.push(...B.p); A.t.push(...B.t); leg.pieces.splice(g.i + 1, 1);
    // διόρθωση αντιστοίχισης t/p
    A.t.length = A.p.length - 1; for (let i = 0; i < A.t.length; i++) A.t[i] ??= ';';
    changed(); ensureEle([leg.id]);
  } else {
    const x = findLeg(g.from);
    const leg = makeLeg('connector', 'Σύνδεση κενού', [piece], { source: how === 'route' ? 'BRouter' : 'Ευθεία σύνδεση' });
    x.d.items.splice(x.ii + 1, 0, { type: 'leg', leg });
    changed(); ensureEle([leg.id]);
  }
  toast('Το κενό συνδέθηκε');
}

// ================= νερό και σημεία κατά μήκος του πλάνου =================
// Από τον πίνακα του site με τα σημεία του OpenStreetMap (ποτέ απευθείας από το OpenStreetMap):
// μετράνε μόνο όσα είναι έως POI_NEAR μ. από το ίχνος· προειδοποίηση όταν το νερό λείπει πάνω από WATER_GAP μ.
const POI_NEAR = 150, WATER_GAP = 8000, POI_ZOOM = 11, POI_TILE = 0.5;
const POI_SUB = { drinking_water: 'Βρύση πόσιμου νερού', spring: 'Πηγή', water_tap: 'Βρύση', alpine_hut: 'Ορειβατικό καταφύγιο', wilderness_hut: 'Καταφύγιο ανάγκης' };
const POI_KIND = { water: 'Νερό', viewpoint: 'Θέα', hut: 'Καταφύγιο', peak: 'Κορυφή', cave: 'Σπηλιά' };
const POI_SVG = {
  water: '<path d="M12 3s6 6.6 6 11a6 6 0 0 1-12 0c0-4.4 6-11 6-11Z"/>',
  viewpoint: '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>',
  hut: '<path d="M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10M10 19.5v-5h4v5"/>',
  peak: '<path d="M2.5 20 9.5 7l3.5 6 2-3 6.5 10Z"/>',
  cave: '<path d="M3 20v-6a9 9 0 0 1 18 0v6M8.5 20v-4a3.5 3.5 0 0 1 7 0v4"/>'
};
const kmN = m => (Math.round(m / 100) / 10).toLocaleString('el-GR');
const poiIcon = k => `<svg viewBox="0 0 24 24" aria-hidden="true">${POI_SVG[k]}</svg>`;
const poiLayer = L.layerGroup().addTo(map);
const poiTiles = new Map(), poiCache = new Map();
let poiError = false, poiBusy = false, poiAgain = false;
const legSig = leg => leg.pieces.map(pc => pc.p.length + ':' + pc.p[0]?.slice(0, 2) + ':' + pc.p.at(-1)?.slice(0, 2)).join('|');
const poiReady = leg => poiCache.get(leg.id)?.sig === legSig(leg);
function poiTile(la, lo) {
  const key = la.toFixed(1) + ',' + lo.toFixed(1);
  if (!poiTiles.has(key)) poiTiles.set(key, apiGet(`/osm/pois?bbox=${la.toFixed(1)},${lo.toFixed(1)},${(la + POI_TILE).toFixed(1)},${(lo + POI_TILE).toFixed(1)}`)
    .then(r => (r.data || []).map(([id, kind, sub, lat, lon, name, ele, seasonal]) => ({ id, kind, sub, lat, lon, name, ele, seasonal: !!seasonal })))
    .catch(e => { poiTiles.delete(key); throw e; }));
  return poiTiles.get(key);
}
// Τα σημεία έως POI_NEAR μ. από το σκέλος, με την απόσταση από την αρχή του (d) και από το ίχνος (off)
async function computeLegPois(leg) {
  const pts = leg.pieces.flatMap(pc => pc.p); if (pts.length < 2) { poiCache.set(leg.id, { sig: legSig(leg), list: [] }); return; }
  const pad = 0.0025;
  const s = Math.min(...pts.map(q => q[0])) - pad, n = Math.max(...pts.map(q => q[0])) + pad, w = Math.min(...pts.map(q => q[1])) - pad, e = Math.max(...pts.map(q => q[1])) + pad;
  const tiles = [];
  for (let la = Math.floor(s / POI_TILE) * POI_TILE; la < n; la += POI_TILE) for (let lo = Math.floor(w / POI_TILE) * POI_TILE; lo < e; lo += POI_TILE) tiles.push(poiTile(la, lo));
  const cand = (await Promise.all(tiles)).flat().filter(p => p.lat >= s && p.lat <= n && p.lon >= w && p.lon <= e);
  const kx = Math.cos(((s + n) / 2) * Math.PI / 180) * 111320, ky = 110540;
  const list = [], seen = new Set();
  for (const p of cand) {
    if (seen.has(p.id)) continue;
    let best = null, along = 0;
    for (const pc of leg.pieces) {
      for (let i = 1; i < pc.p.length; i++) {
        const a = pc.p[i - 1], b = pc.p[i];
        const ax = (a[1] - p.lon) * kx, ay = (a[0] - p.lat) * ky, bx = (b[1] - p.lon) * kx, by = (b[0] - p.lat) * ky;
        const dx = bx - ax, dy = by - ay, len2 = dx * dx + dy * dy;
        const t = len2 ? Math.max(0, Math.min(1, -(ax * dx + ay * dy) / len2)) : 0;
        const m = Math.hypot(ax + t * dx, ay + t * dy), seg = Math.sqrt(len2);
        if (!best || m < best.off) best = { off: m, d: along + t * seg };
        along += seg;
      }
    }
    if (best && best.off <= POI_NEAR) { seen.add(p.id); list.push({ ...p, d: best.d, off: best.off }); }
  }
  list.sort((a, b) => a.d - b.d);
  poiCache.set(leg.id, { sig: legSig(leg), list });
}
async function ensurePois() {
  if (poiBusy) { poiAgain = true; return; }
  poiBusy = true;
  try {
    do {
      poiAgain = false;
      const legs = allLegs().map(x => x.it.leg).filter(l => !poiReady(l));
      if (!legs.length) break;
      let done = 0;
      for (const leg of legs) {
        try { await computeLegPois(leg); done++; poiError = false; } catch (e) { console.warn('Σημεία OSM:', e); poiError = true; }
      }
      if (done || poiError) { drawPois(); renderPlanPanel(); }
    } while (poiAgain);
  } finally { poiBusy = false; }
}
// Τα σημεία μιας ημέρας με την απόσταση από την αρχή της, και το μεγαλύτερο κομμάτι χωρίς γνωστό νερό
function dayPois(d) {
  let off = 0; const list = [];
  for (const it of d.items) {
    if (it.type !== 'leg') continue;
    const c = poiCache.get(it.leg.id);
    if (!c || c.sig !== legSig(it.leg)) return null;
    for (const p of c.list) list.push({ ...p, dd: off + p.d });
    off += legStats(it.leg).dist || 0;
  }
  if (!off) return null;
  const marks = [0, ...list.filter(p => p.kind === 'water').map(p => p.dd).sort((a, b) => a - b), off];
  let gap = 0, from = 0;
  for (let i = 1; i < marks.length; i++) if (marks[i] - marks[i - 1] > gap) { gap = marks[i] - marks[i - 1]; from = marks[i - 1]; }
  const count = k => list.filter(p => p.kind === k).length;
  return { list, len: off, gap, from, water: count('water') };
}
function dayPoiHtml(d) {
  if (!allLegs().length) return '';
  const info = dayPois(d);
  if (!info) return d.items.some(i => i.type === 'leg') ? `<div class="poiline small muted">${poiError ? 'Τα σημεία νερού δεν φορτώθηκαν (δοκίμασε ξανά αργότερα).' : 'Νερό και σημεία: φόρτωση…'}</div>` : '';
  const n = k => info.list.filter(p => p.kind === k).length;
  const parts = [['water', 'σημεία νερού', 'σημείο νερού'], ['viewpoint', 'θέες', 'θέα'], ['hut', 'καταφύγια', 'καταφύγιο'], ['peak', 'κορυφές', 'κορυφή'], ['cave', 'σπηλιές', 'σπηλιά']]
    .filter(([k]) => n(k)).map(([k, many, one]) => `<span class="poic poi-${k}">${poiIcon(k)}${n(k)} ${n(k) === 1 ? one : many}</span>`);
  const warn = info.gap > WATER_GAP
    ? `<div class="small warn water-warn">${poiIcon('water')}${info.water ? `Χωρίς γνωστό σημείο νερού για ${fmtKm(info.gap)} (χλμ ${kmN(info.from)}–${kmN(info.from + info.gap)} της ημέρας).` : `Κανένα γνωστό σημείο νερού σε όλη την ημέρα (${fmtKm(info.len)}).`} Πάρε αρκετό νερό μαζί σου.${helpQ('water', 'νερό και σημεία')}</div>` : '';
  return `${parts.length ? `<div class="poiline small">${parts.join('')}</div>` : `<div class="poiline small muted">Κανένα γνωστό σημείο κοντά στο ίχνος.</div>`}${warn}`;
}
function drawPois() {
  poiLayer.clearLayers();
  if (map.getZoom() < POI_ZOOM) return;
  const days = S.plan.days, shown = new Set();
  days.forEach((d, di) => {
    let off = 0;
    for (const it of d.items) {
      if (it.type !== 'leg') continue;
      const c = poiCache.get(it.leg.id);
      if (c && c.sig === legSig(it.leg)) for (const p of c.list) {
        if (shown.has(p.id)) continue; shown.add(p.id);
        const title = p.name || POI_SUB[p.sub] || POI_KIND[p.kind];
        L.marker([p.lat, p.lon], { icon: L.divIcon({ className: `poi poi-${p.kind}${p.seasonal ? ' seasonal' : ''}`, html: poiIcon(p.kind), iconSize: [22, 22] }), title, keyboard: false })
          .bindPopup(`<b>${esc(title)}</b>${p.name || p.ele ? `<br><span class="muted">${p.name ? esc(POI_SUB[p.sub] || POI_KIND[p.kind]) : ''}${p.name && p.ele ? ' · ' : ''}${p.ele ? fmtM(p.ele) : ''}</span>` : ''}
            <br>Ημέρα ${di + 1}, χλμ ${kmN(off + p.d)} της ημέρας · ${Math.round(p.off)} μ. από το ίχνος
            ${p.seasonal ? '<br><span class="warn">Εποχική: μπορεί να μην έχει νερό.</span>' : ''}
            <br><a href="https://www.openstreetmap.org/${{ n: 'node', w: 'way', r: 'relation' }[p.id[0]]}/${p.id.slice(1)}" target="_blank" rel="noopener">OpenStreetMap</a>`)
          .addTo(poiLayer);
      }
      off += legStats(it.leg).dist || 0;
    }
  });
}
map.on('zoomend', drawPois);

// ================= χωρισμός σε ημέρες =================
// Κόψιμο σκέλους: τα σημεία της χάραξης με την απόσταση από την αρχή (μόνο μέσα στα κομμάτια· τα κενά δεν μετρούν)
function legTrack(leg) {
  const out = []; let d = 0;
  leg.pieces.forEach((pc, pi) => pc.p.forEach((q, j) => { if (j) d += hav(pc.p[j - 1], q); out.push({ pi, j, d, q }); }));
  return out;
}
// Σημεία με όνομα κοντά στο σκέλος: τα σημεία του GPX της διαδρομής του καταλόγου και οι στάσεις του πλάνου
function legPlaces(leg, track = legTrack(leg)) {
  const src = [...(S.cat.get(leg.ref)?.wpts || []), ...(poiReady(leg) ? poiCache.get(leg.id).list.filter(p => p.name).map(p => ({ lat: p.lat, lon: p.lon, name: p.name })) : []), ...allItems().filter(x => x.it.type === 'stop').map(x => ({ lat: x.it.lat, lon: x.it.lon, name: x.it.name }))];
  const out = [];
  for (const w of src) {
    let best = null;
    for (const t of track) { const m = hav([w.lat, w.lon], t.q); if (!best || m < best.m) best = { m, t }; }
    if (best && best.m <= 400) out.push({ name: w.name, lat: w.lat, lon: w.lon, at: best.t });
  }
  // στις άκρες του σκέλους δεν κόβεται τίποτα
  const total = track.at(-1)?.d || 0;
  return out.filter(p => p.at.d > 150 && p.at.d < total - 150);
}
// Το σκέλος σε δύο στο σημείο t (από legTrack)· null αν κάποιο μέρος θα έβγαινε άδειο
function splitLegAt(leg, t, names) {
  const pcs = leg.pieces, { pi, j } = t, a = [], b = [];
  pcs.forEach((pc, k) => {
    if (k < pi) a.push(clone(pc)); else if (k > pi) b.push(clone(pc));
    else {
      if (j > 0) a.push({ p: clone(pc.p.slice(0, j + 1)), t: pc.t.slice(0, j) });
      if (j < pc.p.length - 1) b.push({ p: clone(pc.p.slice(j)), t: pc.t.slice(j) });
    }
  });
  if (!a.some(pc => pc.p.length > 1) || !b.some(pc => pc.p.length > 1)) return null;
  const { id, pieces, name, declared, ...rest } = leg;
  return [makeLeg(leg.kind, names[0], a.filter(pc => pc.p.length > 1), rest), makeLeg(leg.kind, names[1], b.filter(pc => pc.p.length > 1), rest)];
}
// Σε k περίπου ίσα μέρη, με τα σημεία κοπής πάνω σε χωριό ή σημείο του GPX όταν υπάρχει κοντά στο ιδανικό
function cutLegInto(leg, k) {
  const track = legTrack(leg), total = track.at(-1)?.d || 0;
  if (k < 2 || total < 200) return [leg];
  const places = legPlaces(leg, track), win = Math.min(total / k * 0.2, 3000);
  const cuts = [];
  for (let i = 1; i < k; i++) {
    const want = total * i / k;
    const pl = places.filter(p => Math.abs(p.at.d - want) <= win && !cuts.some(c => c.t === p.at)).sort((x, y) => Math.abs(x.at.d - want) - Math.abs(y.at.d - want))[0];
    const t = pl ? pl.at : track.reduce((best, t) => Math.abs(t.d - want) < Math.abs(best.d - want) ? t : best, track[0]);
    cuts.push({ t, name: pl?.name || null });
  }
  cuts.sort((x, y) => x.t.d - y.t.d);
  const label = i => `${leg.name} · ${i + 1}/${k}${i < k - 1 && cuts[i]?.name ? ' έως ' + cuts[i].name : ''}`;
  // από το τέλος προς την αρχή, ώστε οι θέσεις των σημείων να μένουν σωστές
  let head = leg; const parts = [];
  for (let i = cuts.length - 1; i >= 0; i--) {
    const r = splitLegAt(head, cuts[i].t, [label(i), label(i + 1)]);
    if (!r) continue;
    head = r[0]; parts.unshift(r[1]);
  }
  head.name = label(0);
  return [head, ...parts].map((l, i, all) => { l.name = all.length === k ? label(i) : `${leg.name} · ${i + 1}/${all.length}`; return l; });
}
// k ομάδες στη σειρά, με αθροίσματα όσο πιο κοντά γίνεται στο ίδιο (ελάχιστα τετράγωνα)
function partition(vals, k) {
  const n = vals.length; k = Math.min(k, n);
  const pre = [0]; vals.forEach(v => pre.push(pre.at(-1) + v));
  const avg = pre[n] / k, cost = (i, j) => (pre[j] - pre[i] - avg) ** 2;
  const D = Array.from({ length: k + 1 }, () => Array(n + 1).fill(Infinity)), P = Array.from({ length: k + 1 }, () => Array(n + 1).fill(0));
  D[0][0] = 0;
  for (let g = 1; g <= k; g++) for (let j = g; j <= n; j++) for (let i = g - 1; i < j; i++) {
    const c = D[g - 1][i] + cost(i, j); if (c < D[g][j]) { D[g][j] = c; P[g][j] = i; }
  }
  const ends = []; for (let g = k, j = n; g > 0; g--) { ends.unshift(j); j = P[g][j]; }
  return ends; // το τέλος κάθε ομάδας (αποκλειστικό)
}
const sp = LS.get(K.split, null); if (sp) { $('#splitVal').value = sp.v; $('#splitUnit').value = sp.u; if (sp.c === false) $('#splitCut').checked = false; }
$('#splitUnit').addEventListener('change', () => { const u = $('#splitUnit').value; $('#splitVal').step = u === 'days' ? '1' : '0.5'; });
$('#splitUnit').dispatchEvent(new Event('change'));
$('#splitBtn').addEventListener('click', () => {
  const u = $('#splitUnit').value, cut = $('#splitCut').checked;
  let v = parseFloat($('#splitVal').value);
  if (u === 'days') v = Math.round(v);
  if (!(v > 0)) return toast(u === 'days' ? 'Δώσε πόσες ημέρες' : 'Δώσε θετικό στόχο ανά ημέρα');
  if (u === 'days' && v > 60) return toast('Έως 60 ημέρες');
  LS.set(K.split, { v, u, c: cut });
  let items = S.plan.days.flatMap(d => d.items);
  const legItems = items.filter(i => i.type === 'leg');
  if (!legItems.length) return toast('Δεν υπάρχουν σκέλη για χωρισμό');
  // σε «ημέρες» μετράει ο χρόνος όταν τον έχουν όλα τα σκέλη, αλλιώς τα χλμ
  const byTime = u === 'h' || (u === 'days' && legItems.every(it => legStats(it.leg).time > 0));
  const val = leg => { const s = legStats(leg); return byTime ? (s.time || 0) : (s.dist || 0) / 1000; };
  const total = legItems.reduce((a, it) => a + val(it.leg), 0);
  const target = u === 'days' ? total / v : v;
  if (!(target > 0)) return toast('Τα σκέλη δεν έχουν μήκος ή χρόνο για χωρισμό');
  pushUndo();
  let cutN = 0;
  if (cut) {
    items = items.flatMap(it => {
      if (it.type !== 'leg') return [it];
      const k = Math.round(val(it.leg) / target);
      if (k < 2 || val(it.leg) < target * 1.4) return [it];
      const parts = cutLegInto(it.leg, k);
      if (parts.length > 1) cutN++;
      return parts.map(l => ({ type: 'leg', leg: l }));
    });
  }
  const legs = items.filter(i => i.type === 'leg');
  let groups;
  if (u === 'days') {
    const ends = partition(legs.map(it => val(it.leg)), v);
    groups = ends.map(() => []); let g = 0, li = 0;
    for (const it of items) { if (it.type === 'leg') { if (li >= ends[g]) g++; li++; } groups[g].push(it); }
  } else {
    groups = []; let cur = [], acc = 0;
    for (const it of items) {
      if (it.type !== 'leg') { cur.push(it); continue; }
      const x = val(it.leg);
      if (cur.some(i => i.type === 'leg') && Math.abs(acc + x - v) > Math.abs(acc - v) && acc + x > v) { groups.push(cur); cur = []; acc = 0; }
      cur.push(it); acc += x;
    }
    if (cur.length) groups.push(cur);
  }
  const old = S.plan.days;
  S.plan.days = groups.map((items, i) => ({ id: uid('day'), name: old.length === groups.length ? old[i].name : '', items }));
  changed();
  ensureEle(legs.map(it => it.leg.id));
  const unit = byTime ? 'ώρες' : 'χλμ', per = (Math.round(target * 10) / 10).toLocaleString('el-GR');
  const short = u === 'days' && groups.length < v ? ` Βγήκαν ${groups.length} αντί για ${v}: τα σκέλη δεν φτάνουν${cut ? '' : ' (άνοιξε το κόψιμο σκελών)'}.` : '';
  toast(`Πρόταση: ${groups.length} ημέρες, περίπου ${per} ${unit}/ημέρα${cutN ? `· κόπηκαν ${cutN} σκέλη` : ''}.${short} Προσαρμόζεις ελεύθερα· Αναίρεση για επιστροφή.`, 6000);
});
// Χειροκίνητο κόψιμο: πάτημα στον χάρτη πάνω στο σκέλος ή σε σημείο του GPX
function startCutMode(legId) {
  if (S.view) return;
  endMode();
  const x = findLeg(legId); if (!x) return;
  S.mode = { type: 'cutleg', legId, pts: [] };
  $('#detail').hidden = true; S.selCat = null;
  map.getContainer().style.cursor = 'crosshair'; document.body.classList.add('moding');
  if (innerWidth <= 820) setSheet('peek');
  selectLeg(legId, true);
  paintMode();
}
function cutLegHere(legId, t, placeName) {
  const x = findLeg(legId); if (!x) return;
  const leg = x.it.leg;
  const r = splitLegAt(leg, t, [`${leg.name} · 1/2${placeName ? ' έως ' + placeName : ''}`, `${leg.name} · 2/2${placeName ? ' από ' + placeName : ''}`]);
  if (!r) return toast('Πάτα πιο μέσα στο σκέλος· στην άκρη του δεν κόβεται.');
  pushUndo();
  x.d.items.splice(x.ii, 1, { type: 'leg', leg: r[0] }, { type: 'leg', leg: r[1] });
  endMode(); S.sel = r[1].id; changed();
  toast(`Το σκέλος κόπηκε στα δύο${placeName ? ' στο ' + placeName : ''}. Με ✂ στο δεύτερο ξεκινάς νέα ημέρα από εκεί.`, 5000);
}
$('#addDayBtn').addEventListener('click', () => { pushUndo(); S.plan.days.push({ id: uid('day'), name: '', items: [] }); changed(); });

// ================= αποθήκευση / πλάνα =================
const getPlans = () => LS.get(K.plans, []);
function savePlan(asCopy = false) {
  const plans = getPlans();
  const p = clone(S.plan); delete p._dirty;
  if (!p.id || asCopy) { p.id = uid('plan'); delete p.acct; p.created = Date.now(); if (asCopy) p.name = p.name + ' (αντίγραφο)'; }
  p.updated = Date.now();
  const i = plans.findIndex(x => x.id === p.id);
  if (i >= 0) plans[i] = p; else plans.unshift(p);
  if (!LS.set(K.plans, plans)) { ask('<h3>Δεν χωράει</h3><p>Ο τοπικός χώρος του browser γέμισε. Διάγραψε κάποιο πλάνο ή εξήγαγέ το σε GPX.</p>'); return false; }
  S.plan = clone(p); S.dirty = false; S.plan._dirty = false; saveDraft(); render();
  if (USER) {
    toast('Αποθήκευση στον λογαριασμό…', 0);
    pushPlan(p).then(() => toast(asCopy ? 'Το αντίγραφο αποθηκεύτηκε στον λογαριασμό σου' : 'Αποθηκεύτηκε στον λογαριασμό σου'))
      .catch(e => toast(accFail(e), 6000));
  } else toast(asCopy ? 'Αποθηκεύτηκε ως αντίγραφο' : 'Αποθηκεύτηκε τοπικά');
  return true;
}

// ================= λογαριασμός («Τα ταξίδια μου») =================
// Συνδεδεμένο μέλος: κάθε πλάνο κρατιέται και στον λογαριασμό, με το ίδιο id. acct = το μέλος που το έχει.
const USER = window.ATP_USER || null;
async function accFetch(path, opts = {}) {
  const r = await fetch(API + path, { credentials: 'same-origin', ...opts,
    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': window.ATP_CSRF || '', 'X-Requested-With': 'XMLHttpRequest', ...(opts.body ? { 'Content-Type': 'application/json' } : {}) } });
  if (!r.ok) { let m = ''; try { m = (await r.json()).message || ''; } catch { } const e = new Error(m || 'API ' + r.status); e.status = r.status; throw e; }
  return r.json();
}
const accFail = e => e.status === 422 && e.message ? e.message : 'Αποθηκεύτηκε σε αυτόν τον browser· ο λογαριασμός θα ενημερωθεί στο επόμενο άνοιγμα (' + e.message + ').';
const bare = p => { const c = { ...p }; delete c.acct; delete c._dirty; return c; };
function markAcc(id, on = true) {
  const plans = getPlans(), p = plans.find(x => x.id === id); if (!p) return;
  if (on) p.acct = USER.id; else delete p.acct;
  LS.set(K.plans, plans);
}
async function pushPlan(p) {
  const st = planStats(p);
  await accFetch('/my-plans/' + encodeURIComponent(p.id), { method: 'PUT', body: JSON.stringify({
    name: p.name || 'Πλάνο AltaRoam', days: Math.max(1, st.days || 1), distance_km: st.dist ? Math.round(st.dist / 100) / 10 : null,
    updated: p.updated || Date.now(), payload: await packPlan(bare(p)) }) });
  markAcc(p.id);
}
// Ενώνει τα πλάνα του browser με του λογαριασμού: κερδίζει το πιο πρόσφατο· ό,τι λείπει από τον λογαριασμό ανεβαίνει.
// Πλάνα λογαριασμού δεν μένουν σε browser χωρίς σύνδεση ή με άλλο μέλος (είναι ασφαλή στον λογαριασμό τους).
async function syncAccount() {
  const plans = getPlans();
  if (S.plan.acct && S.plan.acct !== USER?.id) { S.plan = newPlan(); S.dirty = false; saveDraft(); }
  if (!USER) {
    const keep = plans.filter(p => !p.acct);
    if (keep.length !== plans.length) LS.set(K.plans, keep);
    $('#savedNote').innerHTML = `Αποθηκεύονται μόνο σε αυτόν τον browser. <a href="${esc(window.ATP_LOGIN || '/')}" target="_top">Συνδέσου</a> για να τα έχεις στον λογαριασμό σου και σε κάθε συσκευή. Τσέκαρε δύο ή περισσότερα για σύγκριση.`;
    return;
  }
  $('#savedNote').innerHTML = `Αποθηκεύονται στον λογαριασμό σου (<a href="${esc(window.ATP_MY_TRIPS || '/')}" target="_top">Τα ταξίδια μου</a>) και σε αυτόν τον browser. Τσέκαρε δύο ή περισσότερα για σύγκριση.`;
  let remote;
  try { remote = (await accFetch('/my-plans')).data; } catch (e) { console.warn('Πλάνα λογαριασμού:', e); toast('Τα πλάνα του λογαριασμού δεν φορτώθηκαν· βλέπεις όσα έχει αυτός ο browser.', 5000); return; }
  const byId = new Map(remote.map(r => [r.id, r]));
  const fromAcc = async r => { const q = await unpackPlan(r.payload); q.id = r.id; q.updated = r.updated; q.acct = USER.id; return q; };
  const out = [], ups = [];
  for (const p of plans) {
    const r = byId.get(p.id);
    if (r) {
      byId.delete(p.id);
      if ((p.updated || 0) > r.updated) { ups.push(p); out.push(p); }
      else if ((p.updated || 0) < r.updated) { try { out.push(await fromAcc(r)); } catch { out.push(p); } }
      else out.push({ ...p, acct: USER.id });
    } else if (!p.acct) { ups.push(p); out.push(p); }
    // p.acct χωρίς αντίστοιχο: διαγράφηκε από τον λογαριασμό σε άλλη συσκευή
  }
  for (const r of byId.values()) { try { out.push(await fromAcc(r)); } catch (e) { console.warn('Πλάνο ' + r.id + ':', e); } }
  out.sort((a, b) => (b.updated || 0) - (a.updated || 0));
  LS.set(K.plans, out);
  let failed = 0;
  for (const p of ups) { try { await pushPlan(p); } catch (e) { failed++; console.warn('Ανέβασμα πλάνου:', e); } }
  if (ups.length && !failed) toast(`${ups.length === 1 ? 'Ένα πλάνο αυτού του browser μπήκε' : ups.length + ' πλάνα αυτού του browser μπήκαν'} στον λογαριασμό σου.`, 4000);
  if (failed) toast(`${failed} πλάνα δεν ανέβηκαν στον λογαριασμό· θα ξαναδοκιμάσει στο επόμενο άνοιγμα.`, 5000);
}
function openPlan(p) {
  exitCompare(); S.plan = clone(p); S.dirty = false; S.undo = []; S.sel = null; saveDraft(); setTab('plan'); render();
  if (isMobile()) S.needFit = true; else setTimeout(() => { map.invalidateSize(); fitPlan(); }, 80);
  toast('Άνοιξε: ' + p.name);
}
async function guardUnsaved() {
  if (!S.dirty || !allLegs().length || S.view) return true;
  const r = await ask(`<h3>Μη αποθηκευμένες αλλαγές</h3><p>Το «${esc(S.plan.name)}» έχει αλλαγές που δεν αποθηκεύτηκαν.</p>`, [['cancel', 'Άκυρο'], ['drop', 'Συνέχεια χωρίς αποθήκευση'], ['save', 'Αποθήκευση και συνέχεια', 'acc']]);
  if (r === 'save') return savePlan();
  return r === 'drop';
}
$('#saveBtn').addEventListener('click', () => savePlan());
$('#undoBtn').addEventListener('click', () => { const s = S.undo.pop(); if (s) { S.plan = JSON.parse(s); changed(); toast('Αναίρεση'); } });
$('#planName').addEventListener('change', e => { pushUndo(); S.plan.name = e.target.value.trim() || 'Χωρίς όνομα'; changed(); });
$('#moreBtn').addEventListener('click', e => { e.stopPropagation(); $('#moreMenu').hidden = !$('#moreMenu').hidden; });
document.addEventListener('click', e => { if (!e.target.closest('#moreMenu')) $('#moreMenu').hidden = true; });
$('#moreMenu').addEventListener('click', async e => {
  const a = e.target.closest('button')?.dataset.act; if (!a) return;
  $('#moreMenu').hidden = true;
  if (a === 'new') { if (await guardUnsaved()) { S.plan = newPlan(); S.undo = []; S.sel = null; S.dirty = false; saveDraft(); render(); } }
  if (a === 'dup') savePlan(true);
  if (a === 'gpxOut') exportGPX(S.plan);
  if (a === 'gpxIn') $('#gpxFile').click();
  if (a === 'share') sharePlan();
  if (a === 'clear') { pushUndo(); S.plan.days = [{ id: uid('day'), name: '', items: [] }]; changed(); }
});
function exportGPX(p) {
  if (!allLegs(p).length && !allItems(p).length) return toast('Το πλάνο είναι άδειο');
  download(safeName(p.name) + '.gpx', buildGPX(p));
  toast('Εξήχθη το GPX');
}
$('#gpxFile').addEventListener('change', async e => {
  const files = [...e.target.files]; e.target.value = '';
  let nl = 0, ns = 0;
  for (const f of files) {
    try {
      const { legs, stops } = parseGPX(await f.text(), f.name);
      if (!legs.length && !stops.length) { toast(`${f.name}: δεν βρέθηκαν ίχνη ή σημεία`); continue; }
      pushUndo(); // ένα βήμα αναίρεσης για όλο το αρχείο
      if (legs.length) addLegs(legs, { undo: false });
      if (stops.length) { S.plan.days[targetDay()].items.push(...stops); changed(); }
      nl += legs.length; ns += stops.length;
    } catch (err) { ask(`<h3>${esc(f.name)}</h3><p>${esc(err.message)}</p>`); }
  }
  if (nl || ns) { toast(`GPX: ${nl} σκέλη, ${ns} σημεία`); fitPlan(); setTab('plan'); }
});
// Κοινοποίηση: το πλάνο αποθηκεύεται στο AltaRoam API και δίνει σύντομο σύνδεσμο (/p/κωδικός).
async function sharePlan() {
  if (!allLegs().length) return toast('Πρόσθεσε πρώτα σκέλη');
  let url, shortLink = false;
  try {
    toast('Δημιουργία συνδέσμου…', 0);
    const payload = await encodeShare(S.plan);
    const st = planStats();
    const r = await fetch(API + '/shared-plans', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.ATP_CSRF || '', 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify({ name: S.plan.name || 'Πλάνο AltaRoam', days: Math.max(1, st.days || 1), distance_km: st.dist ? Math.round(st.dist / 100) / 10 : null, format: 'v1', payload, locale: window.ATP_LOCALE || undefined }) });
    if (!r.ok) throw new Error('API ' + r.status);
    url = (await r.json()).data.url; shortLink = true;
    toast('', 1);
  } catch (e) {
    console.warn('Κοινοποίηση μέσω API:', e);
    try { url = (window.ATP_SHARE_BASE || location.origin + location.pathname) + '#v=' + await encodeShare(S.plan); toast('', 1); }
    catch (err) { return toast('Δεν δημιουργήθηκε σύνδεσμος: ' + err.message); }
  }
  const canShare = typeof navigator.share === 'function';
  const r = await ask(`<h3>Κοινοποίηση πλάνου</h3>
    <p class="small">${shortLink ? 'Στείλε αυτόν τον σύνδεσμο. Όποιος τον ανοίξει βλέπει το «' + esc(S.plan.name) + '» και μπορεί να το προσθέσει στα δικά του πλάνα. Δεν χρειάζεται λογαριασμός.' : 'Το AltaRoam δεν απάντησε· ο σύνδεσμος περιέχει όλο το πλάνο μέσα του (μεγάλος, αλλά λειτουργεί το ίδιο).'}</p>
    <input id="shareTxt" readonly value="${esc(url)}" style="width:100%">
    <p class="small muted">Το ίχνος απλοποιείται στα ~2 μ, οπότε η απόσταση μπορεί να διαφέρει ελάχιστα. Όποιος κάνει αλλαγές, τις κάνει στο δικό του αντίγραφο.</p>`,
    [['cancel', 'Κλείσιμο'], ...(canShare ? [['native', 'Αποστολή…']] : []), ['copy', 'Αντιγραφή συνδέσμου', 'acc']]);
  if (r === 'copy' && !(await copyText(url))) { toast('Αντέγραψέ τον χειροκίνητα από το πεδίο'); }
  if (r === 'native') { try { await navigator.share({ title: S.plan.name, text: 'Πλάνο πεζοπορίας: ' + S.plan.name, url }); } catch { } }
}

function renderSaved() {
  const plans = getPlans();
  const chosen = new Set($$('#savedList input:checked').map(i => i.value));
  $('#savedList').innerHTML = plans.length ? plans.map(p => {
    const st = planStats(p);
    return `<li class="it ${S.plan.id === p.id ? 'sel' : ''}"><div class="row between"><h4>${esc(p.name)}</h4><label class="inline" title="Για σύγκριση"><input type="checkbox" value="${p.id}" ${chosen.has(p.id) || S.compare?.includes(p.id) ? 'checked' : ''} aria-label="Σύγκριση ${esc(p.name)}"></label></div>
      <div class="meta"><span>${fmtKm(st.dist)}</span><span>≈ ${fmtH(st.time)}</span><span>↑ ${fmtM(st.asc)}</span><span>${st.days} ημ.</span><span>${fmtDate(p.updated)}</span></div>
      <div class="ctl"><button class="btn sm" data-s="open" data-id="${p.id}">Άνοιγμα</button><button class="btn sm ghost" data-s="dup" data-id="${p.id}">Αντίγραφο</button><button class="btn sm ghost" data-s="gpx" data-id="${p.id}">GPX</button><button class="btn sm ghost" data-s="del" data-id="${p.id}">Διαγραφή</button></div></li>`;
  }).join('') : `<li class="empty">Δεν υπάρχουν αποθηκευμένα πλάνα. Σύνθεσε ένα και πάτησε «Αποθήκευση».</li>`;
  updCmpBtn();
}
function updCmpBtn() { const n = $$('#savedList input:checked').length; $('#cmpBtn').disabled = n < 2; $('#cmpBtn').textContent = n >= 2 ? `Σύγκριση (${n})` : 'Σύγκριση επιλεγμένων'; }
$('#savedList').addEventListener('change', updCmpBtn);
$('#savedList').addEventListener('click', async e => {
  const b = e.target.closest('[data-s]'); if (!b) return;
  const plans = getPlans(), p = plans.find(x => x.id === b.dataset.id); if (!p) return;
  if (b.dataset.s === 'open') { if (!(await guardUnsaved())) return; openPlan(p); }
  if (b.dataset.s === 'dup') {
    const c = clone(p); delete c.acct; c.id = uid('plan'); c.name += ' (αντίγραφο)'; c.created = c.updated = Date.now(); plans.unshift(c); LS.set(K.plans, plans); renderSaved(); toast('Δημιουργήθηκε αντίγραφο');
    if (USER) pushPlan(c).catch(e => toast(accFail(e), 6000));
  }
  if (b.dataset.s === 'gpx') exportGPX(p);
  if (b.dataset.s === 'del') {
    const r = await ask(`<h3>Διαγραφή πλάνου</h3><p>Να διαγραφεί οριστικά το «${esc(p.name)}» ${USER ? 'από τον λογαριασμό σου και από αυτόν τον browser' : 'από αυτόν τον browser'}; Δεν αναιρείται.</p>`, [['cancel', 'Άκυρο'], ['del', 'Διαγραφή', 'acc']]);
    if (r === 'del' && USER) {
      try { await accFetch('/my-plans/' + encodeURIComponent(p.id), { method: 'DELETE' }); }
      catch (e) { return toast('Η διαγραφή από τον λογαριασμό απέτυχε (' + e.message + '). Δοκίμασε ξανά.', 6000); }
    }
    if (r === 'del') { LS.set(K.plans, plans.filter(x => x.id !== p.id)); if (S.plan.id === p.id) { S.plan.id = null; delete S.plan.acct; S.dirty = true; saveDraft(); } if (S.compare) S.compare = S.compare.filter(i => i !== p.id); render(); if (S.compare) renderCompare(); }
  }
});

// ================= σύγκριση (προβολή «Σύγκριση» με δικό της χάρτη) =================
$('#cmpBtn').addEventListener('click', () => { S.compare = $$('#savedList input:checked').map(i => i.value); showView('compare'); });
let cmpMap = null, cmpLayerC = null;
function ensureCmpMap() {
  if (cmpMap) { setTimeout(() => cmpMap.invalidateSize(), 30); return; }
  cmpMap = L.map('cmpMap', { zoomControl: true }).fitBounds(GR);
  cmpMap.createPane('plan').style.zIndex = 430;
  const b = BASES[baseKey]; L.tileLayer(b.url, b.o).addTo(cmpMap);
  cmpLayerC = L.layerGroup().addTo(cmpMap);
}
function renderComparePick() {
  const plans = getPlans();
  $('#cmpPick').innerHTML = plans.length < 2
    ? '<p class="small muted">Χρειάζονται τουλάχιστον δύο αποθηκευμένα πλάνα.</p>'
    : plans.map(p => `<label><input type="checkbox" value="${p.id}" ${S.compare?.includes(p.id) ? 'checked' : ''}> ${esc(p.name)}</label>`).join('') + '<button id="cmpGo" class="button primary" type="button">Σύγκριση</button>';
  $('#cmpGo')?.addEventListener('click', () => { S.compare = $$('#cmpPick input:checked').map(i => i.value); renderCompare(); });
  renderCompare();
}
function exitCompare() { S.compare = null; cmpLayerC?.clearLayers(); $('#compare').innerHTML = ''; }
function renderCompare() {
  const plans = getPlans().filter(p => S.compare?.includes(p.id));
  ensureCmpMap(); cmpLayerC.clearLayers();
  if (plans.length < 2) { $('#compare').innerHTML = '<p class="small muted">Τσέκαρε δύο ή περισσότερα πλάνα και πάτησε «Σύγκριση».</p>'; return; }
  plans.forEach((p, i) => drawPlan(p, cmpLayerC, () => CMPC[i % CMPC.length], { cmp: true, label: p.name, idx: i }));
  const b = L.latLngBounds([]);
  plans.forEach(p => allLegs(p).forEach(x => x.it.leg.pieces.forEach(pc => pc.p.forEach(q => b.extend([q[0], q[1]])))));
  setTimeout(() => { cmpMap.invalidateSize(); if (b.isValid()) cmpMap.fitBounds(b, { padding: [30, 30] }); }, 60);
  const st = plans.map(planStats);
  const rows = [
    ['Απόσταση', s => s.dist, fmtKm], ['Χρόνος', s => s.time, fmtH], ['Ανάβαση', s => s.asc, fmtM], ['Κατάβαση', s => s.desc, fmtM],
    ['Ημέρες', s => s.days, v => String(v)], ['Σκέλη', s => s.legs, v => String(v)], ['Μέγ. κλίση', s => s.maxUp, fmtPct],
    ['Σε δρόμο', s => s.dist ? (s.byWay.road || 0) / s.dist * 100 : null, fmtPct], ['Ασύνδετα κενά', s => s.gaps.length, v => String(v)]
  ];
  $('#compare').innerHTML = `<div class="table-scroll"><table class="cmp"><thead><tr><th>Μέτρηση</th>${plans.map((p, i) => `<th><span class="sw" style="background:${CMPC[i % CMPC.length]}"></span>${esc(p.name)}</th>`).join('')}</tr></thead>
    <tbody>${rows.map(([n, f, fm]) => { const vs = st.map(f); const mx = Math.max(...vs.filter(v => v != null && isFinite(v)), 0) || 1; return `<tr><td>${n}</td>${vs.map((v, i) => `<td>${v == null ? UNKNOWN : fm(v)}<div class="cmpbar" style="width:${v == null ? 0 : Math.max(4, v / mx * 100)}%;background:${CMPC[i % CMPC.length]}"></div></td>`).join('')}</tr>`; }).join('')}</tbody></table></div>
    <p class="small muted">Ένα χρώμα ανά πλάνο στον χάρτη· όπου μοιράζονται διαδρομή, το πρώτο φαίνεται ως φαρδύτερο περίγραμμα.</p>`;
}

// ================= προβολές (Σχεδιασμός / Τα πλάνα μου / Σύγκριση) και καρτέλες κινητού =================
function isMobile() { return innerWidth <= 800; }
function showView(v) {
  $$('#tabs [data-view]').forEach(b => b.classList.toggle('active', b.dataset.view === v));
  $$('.view').forEach(s => { s.hidden = s.id !== 'view-' + v; });
  if (v === 'planner') setTimeout(() => { map.invalidateSize(); drawCatalogMap(); drawProfile(); }, 50);
  if (v === 'saved') renderSaved();
  if (v === 'compare') renderComparePick();
  if (v === 'help') loadHelp();
}
function setMobile(m) {
  $('#workbench').dataset.mobileView = m;
  $$('.mobile-tabs [data-mobile]').forEach(b => b.classList.toggle('active', b.dataset.mobile === m));
  if (m === 'map') setTimeout(() => { map.invalidateSize(); if (S.needFit) { S.needFit = false; fitPlan(); } drawCatalogMap(); }, 50);
  if (m === 'plan') requestAnimationFrame(drawProfile);
}
function setTab(t) {
  if (t === 'saved') return showView('saved');
  if ($('#view-planner').hidden) showView('planner');
  if (isMobile()) setMobile(t === 'catalog' ? 'trails' : 'plan');
  if (t === 'plan') requestAnimationFrame(drawProfile);
}
// στο κινητό: «peek» = εμφάνιση χάρτη (π.χ. μετά από προσθήκη ή κατά τη σχεδίαση)
function setSheet(s) { if (isMobile() && s === 'peek') setMobile('map'); }
$('#tabs').addEventListener('click', e => { const b = e.target.closest('[data-view]'); if (b) showView(b.dataset.view); });
$$('.mobile-tabs [data-mobile]').forEach(b => b.addEventListener('click', () => setMobile(b.dataset.mobile)));
addEventListener('resize', () => map.invalidateSize());
$('#newPlanBtn').addEventListener('click', () => $('#moreMenu [data-act=new]').click());
$('#importGpxBtn').addEventListener('click', () => $('#gpxFile').click());
$('#tripOpen').addEventListener('click', () => { if (!allLegs().length) return toast('Πρόσθεσε πρώτα σκέλη'); $('#tripDlg').showModal(); });
$('#tripGpx').addEventListener('click', () => exportGPX(S.plan));
$('#tripShare').addEventListener('click', () => { $('#tripDlg').close(); sharePlan(); });
$('#shareBtn').addEventListener('click', () => sharePlan());
$('#dataDetails').addEventListener('click', () => ask(`<h3>Πηγές και υπολογισμοί</h3>
  <p class="small">Κατάλογος: AltaRoam, με ${catCount('site')} διαδρομές του AltaRoam, ${catCount('long')} μεγάλες διαδρομές και ${catCount('osm')} μονοπάτια OpenStreetMap.</p>
  <p class="small">«Μονοπάτια εδώ»: OpenStreetMap μέσω Waymarked Trails (εφεδρεία Overpass). Χάραξη: BRouter. Υψόμετρα: Open-Meteo (Copernicus DEM 90 μ). Περιφέρειες: από τα στοιχεία κάθε διαδρομής.</p>
  <p class="small">Χρόνος κατά DIN 33466 (4 χλμ/ώ, 300 μ/ώ ανάβαση, 500 μ/ώ κατάβαση), χωρίς στάσεις. Όπου λείπουν δεδομένα γράφει «Άγνωστο». Ο «διαχειριστής» του OSM δεν σημαίνει επίσημη πιστοποίηση.</p>`));

// ================= σύνδεση δικτύου / offline =================
function netState() {
  const n = $('#netState');
  n.hidden = navigator.onLine;
  n.textContent = 'Χωρίς σύνδεση · φαίνεται το αποθηκευμένο ίχνος· το υπόβαθρο χάρτη χρειάζεται σύνδεση';
}
addEventListener('online', netState); addEventListener('offline', netState); netState();
if ('serviceWorker' in navigator && location.protocol !== 'file:' && V !== 'C') navigator.serviceWorker.register('sw.js').catch(() => { });

// ================= λεζάντα (ενεργοποίηση επικαλύψεων) =================
$('#legend').addEventListener('click', e => {
  const s = e.target.closest('span'); if (!s) return;
  const k = s.querySelector('.road') ? 'road' : s.querySelector('.unk') ? 'unk' : null; if (!k) return;
  overlayOn[k] = !overlayOn[k]; s.style.opacity = overlayOn[k] ? 1 : .4; render();
});

// ================= Trail Mode του v4 (εκδοχή B) =================
function planToTrip(p = S.plan) {
  const days = [];
  p.days.forEach((d, di) => {
    const legs = d.items.filter(i => i.type === 'leg' && i.leg.pieces.some(pc => pc.p.length > 1));
    if (!legs.length) return;
    let sections = legs.flatMap(i => i.leg.pieces.filter(pc => pc.p.length > 1).map(pc => pc.p.map(q => [+q[0].toFixed(6), +q[1].toFixed(6)])));
    while (sections.length > 40) { const a = sections.shift(), b = sections.shift(); sections.unshift(a.concat(b)); }
    const st = sumStats(legs.map(i => legStats(i.leg)));
    const nights = d.items.filter(i => i.type === 'stop' && i.kind === 'overnight');
    const last = nights.at(-1);
    days.push({ title: d.name || `Ημέρα ${di + 1}`, night: nights.map(s => s.name).join(', '), meters: Math.round(st.dist || 0), seconds: Math.round((st.time || 0) * 3600), sections, ...(last ? { stop: { name: last.name, point: [last.lat, last.lon] } } : {}) });
  });
  const waypoints = allItems(p).filter(x => x.it.type === 'stop' && x.it.kind !== 'overnight').map(x => ({ name: x.it.name, point: [x.it.lat, x.it.lon] }));
  return days.length ? (window.cleanTrip?.({ title: p.name || 'Εκδρομή AltaRoam', days, waypoints }) || null) : null;
}
function setupTripTools() {
  const root = $('#tripToolsRoot');
  if (!root || typeof window.tripTools !== 'function') return;
  $('#tripCard').hidden = false;
  // Αν ο server δεν επιτρέπει service worker (π.χ. ο ενσωματωμένος server της PHP), το Trail Mode ανοίγει χωρίς αποθήκευση offline.
  if (typeof window.prepareOfflineTrip === 'function' && !window.prepareOfflineTrip.wrapped) {
    const original = window.prepareOfflineTrip;
    window.prepareOfflineTrip = async trip => {
      try { await original(trip); }
      catch (e) {
        console.warn('Trail Mode offline:', e);
        localStorage.setItem('altaroam-offline-trip-v1', JSON.stringify(trip));
        try { sessionStorage.setItem('atp.tripNoOffline', '1'); } catch { }
      }
    };
    window.prepareOfflineTrip.wrapped = true;
  }
  const t = window.tripTools(root, () => { const tr = planToTrip(); if (!tr) toast('Το πλάνο είναι άδειο ή πολύ μεγάλο για το Trail Mode.'); return tr; }, m => toast(m, 5000), { transfer: false });
  tripRefresh = ok => t.refresh(ok);
  tripRefresh(allLegs().length > 0);
}
async function importTransfer() {
  let raw = null;
  try { raw = sessionStorage.getItem('altaroam-planner-transfer'); } catch { }
  if (!raw) return;
  try { sessionStorage.removeItem('altaroam-planner-transfer'); } catch { }
  try {
    const tr = window.cleanTrip?.(JSON.parse(raw).trip);
    if (!tr) throw new Error('μη έγκυρο πλάνο');
    if (!(await guardUnsaved())) return;
    S.plan = newPlan(); S.plan.name = tr.title; S.undo = []; S.sel = null; S.plan.note = 'Από τις Πολυήμερες διαδρομές.';
    S.plan.days = tr.days.map((d, i) => {
      const leg = makeLeg('gpx', d.title || `Ημέρα ${i + 1}`, d.sections.map(s => ({ p: s.map(q => [q[0], q[1], null]), t: Array(s.length - 1).fill(';') })), { source: 'Πολυήμερες διαδρομές (v4)' });
      const items = [{ type: 'leg', leg }];
      if (d.stop) items.push({ type: 'stop', id: uid('stop'), name: d.stop.name || d.night || 'Διανυκτέρευση', kind: 'overnight', lat: d.stop.point[0], lon: d.stop.point[1] });
      return { id: uid('day'), name: d.title || '', items };
    });
    for (const w of tr.waypoints || []) S.plan.days.at(-1).items.push({ type: 'stop', id: uid('stop'), name: w.name, kind: 'stop', lat: w.point[0], lon: w.point[1] });
    changed({ fit: true }); setTab('plan');
    toast('Το πλάνο από τις Πολυήμερες ήρθε στον σχεδιαστή.', 4000);
    ensureEle(allLegs().map(x => x.it.leg.id));
  } catch (e) { toast('Η μεταφορά του πλάνου απέτυχε: ' + e.message, 5000); }
}

// ================= εκκίνηση =================
async function boot() {
  loadIcons();
  $$('[data-help]').forEach(a => { if (window.ATP_HELP) a.href = helpUrl(a.dataset.help); else a.hidden = true; });
  if (!window.ATP_HELP) $('#tabs [data-view=help]').hidden = true;
  if (window.ATP_HELP_PDF) $('#helpPdf').href = window.ATP_HELP_PDF; else $('#helpPdf').hidden = true;
  $('#helpTop').addEventListener('click', () => openHelp('toc'));
  loadCatalog();
  await loadBundled();
  await syncAccount();
  const h = location.hash;
  if (h.startsWith('#v=') || h.startsWith('#s=')) {
    try {
      let shared = null;
      if (h.startsWith('#s=')) {
        const code = h.slice(3).replace(/[^A-Za-z0-9]/g, '');
        const r = await fetch(API + '/shared-plans/' + code, { headers: { Accept: 'application/json' } });
        if (!r.ok) throw new Error(r.status === 404 ? 'το πλάνο δεν βρέθηκε' : 'API ' + r.status);
        shared = (await r.json()).data;
        S.plan = await decodeShare(shared.payload); S.plan.name = shared.name || S.plan.name;
      } else S.plan = await decodeShare(h.slice(3));
      S.view = true; document.body.classList.add('view');
      const known = shared && LS.get(KP + 'sharedAdded', {})[shared.code];
      $('#viewInfo').textContent = `Κοινόχρηστο πλάνο «${S.plan.name}»${shared ? ' · ' + shared.days + ' ημ. · ' + fmtKm((shared.distance_km || 0) * 1000) : ''} · προβολή μόνο`;
      if (known && getPlans().some(p => p.id === known)) $('#viewCopy').textContent = 'Υπάρχει ήδη στα πλάνα σου · Άνοιγμα';
      $('#viewBanner').hidden = false; $$('#tabs [data-view=saved],#tabs [data-view=compare]').forEach(b => b.hidden = true);
      $('#mapTools').hidden = true; setTab('plan');
      $('#viewCopy').addEventListener('click', () => {
        const added = LS.get(KP + 'sharedAdded', {});
        let id = shared && added[shared.code];
        if (!id || !getPlans().some(p => p.id === id)) {
          const p = clone(S.plan); p.id = id = uid('plan'); p.created = p.updated = Date.now(); p.sharedFrom = shared?.code || null;
          const plans = getPlans(); plans.unshift(p);
          if (!LS.set(K.plans, plans)) return toast('Ο χώρος του browser γέμισε· διάγραψε κάποιο πλάνο.');
          if (shared) { added[shared.code] = id; LS.set(KP + 'sharedAdded', added); }
        }
        try { sessionStorage.setItem(KP + 'justAdded', id); } catch { }
        history.replaceState(null, '', location.pathname + location.search); location.reload();
      });
    } catch (e) { toast('Ο σύνδεσμος προβολής δεν διαβάζεται: ' + e.message, 6000); }
  }
  renderCatalog(); render();
  setupTripTools();
  let justAdded = null; try { justAdded = sessionStorage.getItem(KP + 'justAdded'); sessionStorage.removeItem(KP + 'justAdded'); } catch { }
  if (justAdded && !S.view) { showView('saved'); const p = getPlans().find(x => x.id === justAdded); toast(p ? `Το «${p.name}» είναι στα πλάνα σου. Πάτα «Άνοιγμα» για να το επεξεργαστείς.` : 'Προστέθηκε στα πλάνα σου.', 6000); }
  if (!S.view) await importTransfer();
  // #p=id: ένα πλάνο από τα «Τα ταξίδια μου» · #add=r12: η διαδρομή μιας σελίδας του site μπαίνει στο πλάνο
  if (!S.view && (h.startsWith('#p=') || h.startsWith('#add='))) {
    history.replaceState(null, '', location.pathname + location.search);
    if (h.startsWith('#p=')) {
      const id = decodeURIComponent(h.slice(3)), p = getPlans().find(x => x.id === id);
      if (!p) toast('Το πλάνο δεν βρέθηκε σε αυτόν τον browser ή στον λογαριασμό σου.', 5000);
      else if (await guardUnsaved()) openPlan(p);
    } else {
      const id = h.slice(5), en = [...S.cat.values()].find(e => e.apiId === id);
      if (en) { await addEntry(en); setTab('plan'); }
      else toast('Η διαδρομή δεν βρέθηκε στον σχεδιαστή (ίσως δεν είναι δημοσιευμένη).', 5000);
    }
  }
  if (allLegs().length) fitPlan();
  if (allLegs().length && !S.view && !isMobile()) setTab('plan');
  const missing = allLegs().filter(x => x.it.leg.pieces.some(pc => pc.p.some(q => q[2] == null))).map(x => x.it.leg.id);
  if (missing.length && navigator.onLine) ensureEle(missing);
}
boot();

// δημόσια για δοκιμές από κονσόλα
window.ATP = { S, map, render, savePlan, planStats, planGaps };
