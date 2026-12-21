// AltaRoam Trip Planner — βοηθητικά, γεωμετρία, δίκτυο (OSM, BRouter, Open-Meteo), GPX
export const GAP_M = 25;

export const uid = (p = 'id') => p + '_' + Math.random().toString(36).slice(2, 9) + Date.now().toString(36).slice(-4);
export const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const clone = o => JSON.parse(JSON.stringify(o));
// μόνο σύνδεσμοι http(s): μπλοκάρει javascript:, data: κ.λπ. (π.χ. από ετικέτες OSM ή εισαγόμενους καταλόγους)
export const safeUrl = u => { const s = String(u ?? '').trim(); return /^https?:\/\//i.test(s) ? s : null; };
export const sleep = ms => new Promise(r => setTimeout(r, ms));

export function hav(a, b) {
  const R = 6371008.8, r = Math.PI / 180;
  const dLat = (b[0] - a[0]) * r, dLon = (b[1] - a[1]) * r;
  const s = Math.sin(dLat / 2) ** 2 + Math.cos(a[0] * r) * Math.cos(b[0] * r) * Math.sin(dLon / 2) ** 2;
  return 2 * R * Math.asin(Math.min(1, Math.sqrt(s)));
}

// ---------- μορφοποίηση ----------
const nf1 = new Intl.NumberFormat('el-GR', { maximumFractionDigits: 1, minimumFractionDigits: 1 });
const nf0 = new Intl.NumberFormat('el-GR', { maximumFractionDigits: 0 });
export const UNKNOWN = 'Άγνωστο';
export const fmtKm = m => m == null || isNaN(m) ? UNKNOWN : (m < 1000 ? nf0.format(m) + ' μ' : nf1.format(m / 1000) + ' χλμ');
export const fmtM = m => m == null || isNaN(m) ? UNKNOWN : nf0.format(m) + ' μ';
export const fmtH = h => {
  if (h == null || isNaN(h)) return UNKNOWN;
  const t = Math.round(h * 60), hh = Math.floor(t / 60), mm = t % 60;
  return hh ? `${hh} ώ ${String(mm).padStart(2, '0')}′` : `${mm}′`;
};
export const fmtPct = p => p == null || isNaN(p) ? UNKNOWN : nf0.format(p) + '%';
export const fmtDate = ts => new Date(ts).toLocaleString('el-GR', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

// ---------- κατηγορίες οδού/επιφάνειας ----------
const ROAD = /^(motorway|trunk|primary|secondary|tertiary|unclassified|residential|service|living_street|road)(_link)?$/;
export function wayClass(hw) {
  if (!hw) return 'unknown';
  if (ROAD.test(hw)) return 'road';
  if (hw === 'track') return 'track';
  if (/^(path|footway|bridleway|steps|pedestrian|cycleway|via_ferrata)$/.test(hw)) return 'path';
  return 'unknown';
}
export const WAYCLASS_LABEL = { path: 'Μονοπάτι', track: 'Χωματόδρομος (track)', road: 'Δρόμος', manual: 'Χειροκίνητο τμήμα', unknown: UNKNOWN };
export function surfClass(sf) {
  if (!sf) return 'unknown';
  if (/^(asphalt|paved|concrete|concrete:.*|paving_stones|sett|cobblestone|chipseal|metal|wood)$/.test(sf)) return 'paved';
  if (/^(gravel|fine_gravel|pebblestone|compacted)$/.test(sf)) return 'gravel';
  if (/^(dirt|ground|earth|mud|sand|grass|unpaved|woodchips)$/.test(sf)) return 'ground';
  if (/^(rock|stone|scree|bare_rock)$/.test(sf)) return 'rock';
  return 'unknown';
}
export const SURF_LABEL = { paved: 'Άσφαλτος / πλακόστρωτο', gravel: 'Χαλίκι / πατημένο', ground: 'Χώμα / έδαφος', rock: 'Βράχος / πέτρα', unknown: UNKNOWN };
const tagStr = (hw, sf) => (hw || '') + ';' + (sf || '');
export const parseT = s => { const [hw, sf] = (s || ';').split(';'); return { hw: hw || null, sf: sf || null }; };

// ---------- σκέλη ----------
// leg = { id, kind, name, source, ref, pieces:[{p:[[lat,lon,ele|null],...], t:["hw;sf", ...]}], eleSource }
export function makeLeg(kind, name, pieces, extra = {}) {
  return { id: uid('leg'), kind, name, pieces, ...extra };
}
export function legEnds(leg) {
  const ps = leg.pieces.filter(p => p.p.length);
  if (!ps.length) return null;
  return { start: ps[0].p[0], end: ps[ps.length - 1].p[ps[ps.length - 1].p.length - 1] };
}
export function reverseLeg(leg) {
  leg.pieces.reverse();
  for (const pc of leg.pieces) { pc.p.reverse(); pc.t.reverse(); }
  leg.reversed = !leg.reversed;
  return leg;
}
export function internalGaps(leg) {
  const out = [];
  for (let i = 0; i < leg.pieces.length - 1; i++) {
    const a = leg.pieces[i].p.at(-1), b = leg.pieces[i + 1].p[0];
    if (a && b) out.push({ i, a, b, d: hav(a, b) });
  }
  return out;
}
// ένωση εσωτερικής ασυνέχειας με ευθεία
export function joinPieces(leg, i) {
  const A = leg.pieces[i], B = leg.pieces[i + 1];
  A.t.push(tagStr('manual', ''));
  A.p = A.p.concat(B.p); A.t = A.t.concat(B.t);
  leg.pieces.splice(i + 1, 1);
}

// πύκνωση ευθύγραμμων τμημάτων (για υψόμετρα κατά μήκος της ευθείας)
export function densify(p, step = 40) {
  const out = [p[0]];
  for (let i = 1; i < p.length; i++) {
    const a = p[i - 1], b = p[i], n = Math.floor(hav(a, b) / step);
    for (let k = 1; k < n; k++) out.push([a[0] + (b[0] - a[0]) * k / n, a[1] + (b[1] - a[1]) * k / n, null]);
    out.push(b);
  }
  return out;
}

// στατιστικά σκέλους
export function legStats(leg) {
  let dist = 0, asc = 0, desc = 0, eleKnown = true, maxUp = null, maxDown = null, minE = null, maxE = null;
  const byWay = {}, bySurf = {};
  let anyPts = false;
  for (const pc of leg.pieces) {
    const p = pc.p;
    if (p.length < 2) continue;
    anyPts = true;
    const cum = [0];
    for (let i = 1; i < p.length; i++) {
      const d = hav(p[i - 1], p[i]);
      cum.push(cum[i - 1] + d);
      const { hw, sf } = parseT(pc.t[i - 1]);
      const wc = hw === 'manual' ? 'manual' : wayClass(hw);
      byWay[wc] = (byWay[wc] || 0) + d;
      const sc = surfClass(sf);
      bySurf[sc] = (bySurf[sc] || 0) + d;
    }
    dist += cum.at(-1);
    if (p.some(q => q[2] == null)) { eleKnown = false; continue; }
    // άνοδος/κάθοδος με κατώφλι 4 μ για να μη μετρά θόρυβο
    let ref = p[0][2];
    for (const q of p) {
      const e = q[2];
      if (minE == null || e < minE) minE = e;
      if (maxE == null || e > maxE) maxE = e;
      if (e - ref >= 4) { asc += e - ref; ref = e; } else if (ref - e >= 4) { desc += ref - e; ref = e; }
    }
    // κλίση σε παράθυρα ≥100 μ
    let j = 0;
    for (let i = 0; i < p.length; i++) {
      while (j < p.length - 1 && cum[j] - cum[i] < 100) j++;
      const d = cum[j] - cum[i];
      if (d >= 100) {
        const g = (p[j][2] - p[i][2]) / d * 100;
        if (maxUp == null || g > maxUp) maxUp = g;
        if (maxDown == null || g < maxDown) maxDown = g;
      }
    }
  }
  if (!anyPts) return { dist: null, asc: null, desc: null, time: null, byWay, bySurf, eleKnown: false, noGeom: true };
  if (!eleKnown) { asc = desc = null; maxUp = maxDown = null; }
  return { dist, asc, desc, time: hikeTime(dist, asc, desc), byWay, bySurf, eleKnown, maxUp, maxDown, minE, maxE };
}
// DIN 33466: 4 χλμ/ώ οριζόντια, 300 μ/ώ ανάβαση, 500 μ/ώ κατάβαση
export function hikeTime(dist, asc, desc) {
  if (dist == null) return null;
  const th = dist / 1000 / 4;
  if (asc == null) return th;
  const tv = asc / 300 + desc / 500;
  return Math.max(th, tv) + Math.min(th, tv) / 2;
}
export function sumStats(list) {
  const o = { dist: 0, asc: 0, desc: 0, time: 0, byWay: {}, bySurf: {}, eleKnown: true, maxUp: null, maxDown: null, legs: 0 };
  for (const s of list) {
    if (s.noGeom) continue;
    o.legs++;
    o.dist += s.dist; o.time += s.time;
    if (s.asc == null) o.eleKnown = false; else { o.asc += s.asc; o.desc += s.desc; }
    if (s.maxUp != null && (o.maxUp == null || s.maxUp > o.maxUp)) o.maxUp = s.maxUp;
    if (s.maxDown != null && (o.maxDown == null || s.maxDown < o.maxDown)) o.maxDown = s.maxDown;
    for (const k in s.byWay) o.byWay[k] = (o.byWay[k] || 0) + s.byWay[k];
    for (const k in s.bySurf) o.bySurf[k] = (o.bySurf[k] || 0) + s.bySurf[k];
  }
  if (!o.legs) { o.dist = o.time = null; }
  if (!o.eleKnown) { o.asc = o.desc = null; }
  return o;
}

// ---------- απλοποίηση (Douglas–Peucker σε μέτρα) ----------
export function simplify(pts, tol = 5) {
  if (pts.length < 3) return pts.slice();
  const keep = new Uint8Array(pts.length); keep[0] = keep[pts.length - 1] = 1;
  const k = Math.cos(pts[0][0] * Math.PI / 180) * 111320, m = 110540;
  const xy = pts.map(p => [p[1] * k, p[0] * m]);
  const st = [[0, pts.length - 1]];
  while (st.length) {
    const [a, b] = st.pop();
    let md = 0, mi = -1;
    const [x1, y1] = xy[a], [x2, y2] = xy[b], dx = x2 - x1, dy = y2 - y1, L = dx * dx + dy * dy;
    for (let i = a + 1; i < b; i++) {
      const [x, y] = xy[i];
      let t = L ? ((x - x1) * dx + (y - y1) * dy) / L : 0; t = Math.max(0, Math.min(1, t));
      const d = Math.hypot(x - (x1 + t * dx), y - (y1 + t * dy));
      if (d > md) { md = d; mi = i; }
    }
    if (md > tol && mi > 0) { keep[mi] = 1; st.push([a, mi], [mi, b]); }
  }
  return pts.filter((_, i) => keep[i]);
}
export function simplifyPiece(pc, tol = 5) {
  if (pc.p.length < 3) return clone(pc);
  const idx = pc.p.map((q, i) => [q[0], q[1], i]);
  const kept = simplify(idx, tol).map(q => q[2]);
  const p = kept.map(i => pc.p[i]), t = [];
  for (let k = 0; k < kept.length - 1; k++) t.push(pc.t[kept[k]] || ';');
  return { p, t };
}

// ---------- δίκτυο ----------
async function getJSON(url, opt = {}, ms = 60000) {
  const ac = new AbortController(); const tm = setTimeout(() => ac.abort(), ms);
  try {
    const r = await fetch(url, { ...opt, signal: ac.signal });
    if (!r.ok) { const e = new Error('HTTP ' + r.status); e.status = r.status; throw e; }
    return await r.json();
  } finally { clearTimeout(tm); }
}

const OVERPASS = ['https://overpass-api.de/api/interpreter', 'https://maps.mail.ru/osm/tools/overpass/api/interpreter', 'https://overpass.private.coffee/api/interpreter'];
export async function overpass(q, onStatus) {
  const ask = (u, ms) => getJSON(u, { method: 'POST', body: 'data=' + encodeURIComponent(q), headers: { 'Content-Type': 'application/x-www-form-urlencoded' } }, ms)
    .then(d => { if (d && Array.isArray(d.elements)) return d; throw new Error('Μη έγκυρη απάντηση'); });
  let lastErr;
  for (let round = 0; round < 3; round++) {
    onStatus?.(round ? `Το OpenStreetMap είναι φορτωμένο· νέα προσπάθεια (${round + 1}/3)…` : 'Ερώτημα στο OpenStreetMap (Overpass)…');
    try { return await Promise.any([ask(OVERPASS[0], 60000), ask(OVERPASS[1], 60000)]); }
    catch (e) { lastErr = e.errors?.[0] || e; }
    try { return await ask(OVERPASS[2], 45000); } catch (e) { lastErr = e; }
    await sleep(2000 * (round + 1));
  }
  console.warn('Overpass:', lastErr);
  throw new Error('Το OpenStreetMap (Overpass) είναι φορτωμένο και δεν απάντησε. Δοκίμασε ξανά σε λίγο.');
}

// ---------- Waymarked Trails (δεδομένα OSM, γρήγορο API με έτοιμη σειρά/φορά δρόμων) ----------
const WMT = 'https://hiking.waymarkedtrails.org/api/v1';
const RM = 6378137;
const m2ll = c => [+((2 * Math.atan(Math.exp(c[1] / RM)) - Math.PI / 2) * 180 / Math.PI).toFixed(6), +(c[0] / RM * 180 / Math.PI).toFixed(6)];
const ll2m = (lat, lon) => [lon * Math.PI / 180 * RM, Math.log(Math.tan(Math.PI / 4 + lat * Math.PI / 360)) * RM];
const SAC = ['hiking', 'mountain_hiking', 'demanding_mountain_hiking', 'alpine_hiking', 'demanding_alpine_hiking', 'difficult_alpine_hiking'];
export const WMT_GROUP = { INT: 'iwn', NAT: 'nwn', REG: 'rwn', LOC: 'lwn' };
export async function wmtList(s, w, n, e) {
  const a = ll2m(s, w), b = ll2m(n, e);
  const d = await getJSON(`${WMT}/list/by_area?bbox=${[a[0], a[1], b[0], b[1]].map(Math.round).join(',')}&limit=200`, {}, 25000);
  return d.results || [];
}
export async function wmtSearch(q) {
  const d = await getJSON(`${WMT}/list/search?query=${encodeURIComponent(q)}&limit=50`, {}, 25000);
  return d.results || [];
}
// λεπτομέρειες: ετικέτες, κομμάτια χάραξης με ετικέτες δρόμων, υπο-διαδρομές (σκέλη), μέγιστο sac_scale
export async function wmtDetails(id) {
  const d = await getJSON(`${WMT}/details/relation/${id}`, {}, 40000);
  let sac = -1;
  const fromWays = ways => {
    const pieces = []; let cur = null;
    for (const w of ways || []) {
      const g = w.geometry; if (!g || g.type !== 'LineString' || g.coordinates.length < 2) continue;
      let pts = g.coordinates.map(c => [...m2ll(c), null]);
      const tg = tagStr(w.tags?.highway, w.tags?.surface);
      const si = SAC.indexOf(w.tags?.sac_scale); if (si > sac) sac = si;
      if (cur) {
        const dd = hav(cur.p.at(-1), pts[0]);
        if (dd < 0.5) pts = pts.slice(1);
        else if (dd <= GAP_M) cur.t.push(tg);
        else { pieces.push(cur); cur = null; }
      }
      if (!cur) { cur = { p: [], t: [] }; }
      cur.p.push(...pts); cur.t.push(...Array(Math.max(0, pts.length - (cur.p.length === pts.length ? 1 : 0))).fill(tg));
    }
    if (cur && cur.p.length > 1) pieces.push(cur);
    for (const pc of pieces) { pc.t.length = pc.p.length - 1; for (let i = 0; i < pc.t.length; i++) pc.t[i] ??= ';'; }
    return pieces;
  };
  const subs = [];
  const walk = (node, top) => {
    if (!node) return [];
    if (!top && node.route_type === 'route' && node.id) {
      const pieces = walk({ ...node, id: null }, true);
      subs.push({ id: node.id, name: d.subroutes?.[node.id]?.name || d.subroutes?.[node.id]?.ref || `Σκέλος ${node.id}`, pieces });
      return pieces;
    }
    if (node.ways) return fromWays(node.ways);
    return (node.main || node.forward || []).flatMap(n => walk(n, false));
  };
  const pieces = walk(d.route, true);
  return { id: d.id, name: d.name, tags: d.tags || {}, group: d.group, length: d.route?.length ?? null, pieces, subs, sac: sac >= 0 ? 'T' + (sac + 1) : null };
}
// στοιχείο καταλόγου από αποτέλεσμα λίστας Waymarked Trails
export function wmtEntry(r, region) {
  return {
    id: 'osm:r' + r.id, osmId: r.id, name: r.name || r.ref || `Σχέση OSM ${r.id}`,
    nameAlt: [r.ref, (r.itinerary || []).join(' → ')].filter(Boolean).join(' · '),
    region: region || null, regionApprox: !!region, lengthKm: null, declaredKm: null, difficulty: null, type: null,
    status: 'community', source: 'OpenStreetMap', sourceUrl: `https://www.openstreetmap.org/relation/${r.id}`,
    operator: null, network: WMT_GROUP[r.group] || null, website: null, bbox: null, pieces: null,
    geomState: r.group === 'INT' || r.group === 'NAT' ? 'lazy' : 'pending'
  };
}
// εφαρμογή λεπτομερειών σε στοιχείο καταλόγου
export function wmtApply(en, det) {
  const t = det.tags;
  Object.assign(en, {
    operator: t.operator || en.operator, website: t.website || t.url || en.website,
    declaredKm: t.distance ? parseFloat(String(t.distance).replace(',', '.')) || null : en.declaredKm,
    from: t.from || null, to: t.to || null, declaredAscent: t.ascent || null, declaredDescent: t.descent || null,
    difficulty: t.sac_scale || t.difficulty || (det.sac ? `έως ${det.sac} (sac_scale OSM)` : en.difficulty),
    type: det.subs.length > 1 ? 'multi' : t.roundtrip === 'yes' ? 'loop' : en.type,
    nameAlt: [en.nameAlt, t.description].filter(Boolean).join(' · '),
    pieces: det.pieces, hasTags: true, subCount: det.subs.length
  });
  return en;
}

// στοιχείο καταλόγου από σχέση OSM (μόνο ετικέτες + bbox)
export function osmEntry(el, region) {
  const t = el.tags || {};
  const b = el.bounds;
  const isSuper = t.type === 'superroute' || (el.members || []).some(m => m.type === 'relation');
  return {
    id: 'osm:r' + el.id, osmId: el.id, name: t.name || t['name:el'] || t['name:en'] || t.ref || `Σχέση OSM ${el.id}`,
    nameAlt: [t['name:en'], t.int_name, t.description, t.ref].filter(Boolean).join(' · '),
    region: region || null, regionApprox: !!region,
    lengthKm: null, declaredKm: t.distance ? parseFloat(String(t.distance).replace(',', '.')) || null : null,
    difficulty: t.sac_scale || t.difficulty || null,
    type: isSuper ? 'multi' : (t.roundtrip === 'yes' ? 'loop' : null),
    status: 'community', source: 'OpenStreetMap', sourceUrl: `https://www.openstreetmap.org/relation/${el.id}`,
    operator: t.operator || null, network: t.network || null, website: t.website || t.url || null,
    from: t.from || null, to: t.to || null, declaredAscent: t.ascent || null, declaredDescent: t.descent || null,
    symbol: t['osmc:symbol'] || null,
    bbox: b ? [b.minlat, b.minlon, b.maxlat, b.maxlon] : null,
    pieces: null, geomState: 'pending'
  };
}

// συρραφή μελών-δρόμων σχέσης σε συνεχή κομμάτια
export function stitchWays(ways) {
  const pieces = [];
  let cur = null, curWays = 0;
  const pushWay = (g, tag, rev) => {
    let pts = g.map(q => [q.lat, q.lon, null]); if (rev) pts.reverse();
    return pts;
  };
  for (const w of ways) {
    if (!w.geometry || w.geometry.length < 2) continue;
    const g = w.geometry.filter(Boolean);
    if (g.length < 2) continue;
    const tg = tagStr(w.tags?.highway, w.tags?.surface);
    const gs = [g[0].lat, g[0].lon], ge = [g.at(-1).lat, g.at(-1).lon];
    if (!cur) { cur = { p: pushWay(g), t: Array(g.length - 1).fill(tg) }; curWays = 1; continue; }
    let cs = cur.p[0], ce = cur.p.at(-1);
    if (curWays === 1) { // ο πρώτος δρόμος μπορεί να χρειάζεται αντιστροφή
      const opts = [[hav(ce, gs), 0, 0], [hav(ce, ge), 0, 1], [hav(cs, gs), 1, 0], [hav(cs, ge), 1, 1]].sort((a, b) => a[0] - b[0]);
      if (opts[0][0] <= GAP_M && opts[0][1]) { cur.p.reverse(); cur.t.reverse(); ce = cur.p.at(-1); }
    }
    const dS = hav(ce, gs), dE = hav(ce, ge);
    if (Math.min(dS, dE) <= GAP_M) {
      const pts = pushWay(g, tg, dE < dS);
      if (Math.min(dS, dE) > 0.5) cur.t.push(tg); else pts.shift();
      cur.p.push(...pts); cur.t.push(...Array(g.length - 1).fill(tg));
      curWays++;
    } else {
      pieces.push(cur); cur = { p: pushWay(g), t: Array(g.length - 1).fill(tg) }; curWays = 1;
    }
  }
  if (cur) pieces.push(cur);
  // διόρθωση μήκους t
  for (const pc of pieces) { pc.t.length = Math.max(0, pc.p.length - 1); for (let i = 0; i < pc.t.length; i++) pc.t[i] ??= ';'; }
  return pieces;
}
const SKIP_ROLES = /^(alternative|excursion|approach|link|connection|alternate|detour)$/;
export function relationWays(rel, wayTags) {
  return (rel.members || []).filter(m => m.type === 'way' && !SKIP_ROLES.test(m.role || '')).map(m => ({ geometry: m.geometry, tags: wayTags?.[m.ref] }));
}
export function piecesLength(pieces) {
  let d = 0; for (const pc of pieces || []) for (let i = 1; i < pc.p.length; i++) d += hav(pc.p[i - 1], pc.p[i]);
  return d;
}

// πλήρης γεωμετρία σχέσεων (με ετικέτες δρόμων για επιφάνεια)
export async function fetchRelationsGeom(ids, onStatus, withTags = true) {
  const q = `[out:json][timeout:120];rel(id:${ids.join(',')})->.r;.r out geom;` + (withTags ? `way(r.r);out tags;` : '');
  const d = await overpass(q, onStatus);
  const tags = {}; const rels = {};
  for (const e of d.elements) { if (e.type === 'way') tags[e.id] = e.tags; else if (e.type === 'relation') rels[e.id] = e; }
  return { rels, tags };
}
// υπο-σχέσεις (π.χ. σκέλη πολυήμερης)
export async function fetchChildRelations(id, onStatus) {
  const d = await overpass(`[out:json][timeout:120];rel(${id})->.p;.p out body;rel(r.p)->.c;.c out geom;way(r.c);out tags;`, onStatus);
  let parent = null; const kids = {}, tags = {};
  for (const e of d.elements) {
    if (e.type === 'way') tags[e.id] = e.tags;
    else if (e.id === id) parent = e; else kids[e.id] = e;
  }
  return { parent, kids, tags };
}

export async function reverseRegion(lat, lon) {
  try {
    const d = await getJSON(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&zoom=8&accept-language=el&lat=${lat.toFixed(4)}&lon=${lon.toFixed(4)}`, {}, 15000);
    const a = d.address || {};
    return a.county || a.state_district || a.state || a.region || null;
  } catch { return null; }
}

// BRouter: πεζοπορική δρομολόγηση στο δίκτυο OSM
export async function routeBRouter(points, profile = 'hiking-mountain') {
  const ll = points.map(p => p[1].toFixed(6) + ',' + p[0].toFixed(6)).join('|');
  const u = `https://brouter.de/brouter?lonlats=${ll}&profile=${profile}&alternativeidx=0&format=geojson`;
  let d;
  for (let k = 0; k < 3; k++) {
    try {
      const r = await fetch(u);
      const txt = await r.text();
      if (!r.ok || txt[0] !== '{') throw new Error(txt.slice(0, 160) || ('HTTP ' + r.status));
      d = JSON.parse(txt); break;
    } catch (e) { if (k === 2) throw e; await sleep(1200 * (k + 1)); }
  }
  const f = d.features?.[0]; if (!f) throw new Error('Δεν βρέθηκε διαδρομή');
  const co = f.geometry.coordinates; // [lon,lat,ele]
  const p = co.map(c => [c[1], c[0], c.length > 2 ? c[2] : null]);
  const t = Array(Math.max(0, p.length - 1)).fill(';');
  const msgs = (f.properties.messages || []).slice(1);
  let k = 0, prev = 0;
  for (const row of msgs) {
    const lon = +row[0] / 1e6, lat = +row[1] / 1e6;
    const kv = {}; for (const s of String(row[9] || '').split(' ')) { const [a, b] = s.split('='); if (a) kv[a] = b; }
    const tg = tagStr(kv.highway, kv.surface);
    while (k < co.length - 1 && !(Math.abs(co[k][0] - lon) < 3e-6 && Math.abs(co[k][1] - lat) < 3e-6)) k++;
    for (let i = prev; i < Math.min(k, t.length); i++) t[i] = tg;
    prev = k;
  }
  if (msgs.length) { const last = msgs.at(-1); const kv = {}; for (const s of String(last[9] || '').split(' ')) { const [a, b] = s.split('='); if (a) kv[a] = b; } for (let i = prev; i < t.length; i++) t[i] = tagStr(kv.highway, kv.surface); }
  return { p, t };
}

// Open-Meteo υψομετρικά (Copernicus DEM 90 μ)
const eleCache = new Map();
export async function fillElevation(leg, onStatus) {
  const need = leg.pieces.some(pc => pc.p.some(q => q[2] == null));
  if (!need) return true;
  const samples = [];
  const plan = leg.pieces.map(pc => {
    const p = pc.p, cum = [0];
    for (let i = 1; i < p.length; i++) cum.push(cum[i - 1] + hav(p[i - 1], p[i]));
    const L = cum.at(-1), step = Math.max(60, L / 300);
    const idx = [0]; let nx = step;
    for (let i = 1; i < p.length - 1; i++) if (cum[i] >= nx) { idx.push(i); nx = cum[i] + step; }
    if (p.length > 1) idx.push(p.length - 1);
    for (const i of idx) samples.push(p[i]);
    return { pc, cum, idx };
  });
  const keys = samples.map(q => q[0].toFixed(4) + ',' + q[1].toFixed(4));
  const miss = [...new Set(keys.filter(k => !eleCache.has(k)))];
  for (let i = 0; i < miss.length; i += 100) {
    const ch = miss.slice(i, i + 100);
    onStatus?.(`Υψομετρικά… ${Math.min(i + 100, miss.length)}/${miss.length}`);
    const lat = ch.map(k => k.split(',')[0]).join(','), lon = ch.map(k => k.split(',')[1]).join(',');
    let d;
    for (let k = 0; k < 5; k++) {
      try { d = await getJSON(`https://api.open-meteo.com/v1/elevation?latitude=${lat}&longitude=${lon}`, {}, 30000); break; }
      catch (e) { if (k === 4) return false; await sleep(2000 * 2 ** k); }
    }
    ch.forEach((k, j) => { const v = d.elevation?.[j]; eleCache.set(k, typeof v === 'number' && isFinite(v) ? v : null); });
  }
  for (const { pc, cum, idx } of plan) {
    const p = pc.p;
    const raw = idx.map(i => eleCache.get(p[i][0].toFixed(4) + ',' + p[i][1].toFixed(4)));
    if (raw.some(v => v == null)) continue;
    // εξομάλυνση θορύβου DEM (κινητός μέσος ~5 δειγμάτων)
    const ev = raw.map((_, k) => { let a = 0, n = 0; for (let j = Math.max(0, k - 2); j <= Math.min(raw.length - 1, k + 2); j++) { a += raw[j]; n++; } return a / n; });
    let s = 0;
    for (let i = 0; i < p.length; i++) {
      if (p[i][2] != null) continue;
      while (s < idx.length - 2 && idx[s + 1] < i) s++;
      const a = idx[s], b = idx[Math.min(s + 1, idx.length - 1)];
      const f = cum[b] > cum[a] ? (cum[i] - cum[a]) / (cum[b] - cum[a]) : 0;
      p[i][2] = Math.round((ev[s] + (ev[Math.min(s + 1, ev.length - 1)] - ev[s]) * Math.max(0, Math.min(1, f))) * 10) / 10;
    }
  }
  leg.eleSource = leg.eleSource || 'Copernicus DEM 90 μ (Open-Meteo)';
  return !leg.pieces.some(pc => pc.p.some(q => q[2] == null));
}

// ---------- GPX ----------
export function parseGPX(text, fname = 'GPX') {
  const doc = new DOMParser().parseFromString(text, 'application/xml');
  if (doc.querySelector('parsererror')) throw new Error('Μη έγκυρο αρχείο GPX');
  const num = (el, n) => { const v = el.getElementsByTagName(n)[0]?.textContent; return v != null && v !== '' ? +v : null; };
  const nm = el => [...el.children].find(c => c.localName === 'name')?.textContent?.trim();
  const pt = el => [+el.getAttribute('lat'), +el.getAttribute('lon'), num(el, 'ele')];
  const legs = [], stops = [];
  for (const trk of doc.getElementsByTagName('trk')) {
    const pieces = [...trk.getElementsByTagName('trkseg')].map(s => { const p = [...s.getElementsByTagName('trkpt')].map(pt).filter(q => isFinite(q[0]) && isFinite(q[1])); return { p, t: Array(Math.max(0, p.length - 1)).fill(';') }; }).filter(pc => pc.p.length > 1);
    if (pieces.length) legs.push(makeLeg('gpx', nm(trk) || fname, pieces, { source: 'Εισαγωγή GPX: ' + fname, eleSource: pieces.every(pc => pc.p.every(q => q[2] != null)) ? 'Αρχείο GPX' : null }));
  }
  for (const rte of doc.getElementsByTagName('rte')) {
    const p = [...rte.getElementsByTagName('rtept')].map(pt);
    if (p.length > 1) legs.push(makeLeg('gpx', nm(rte) || fname, [{ p, t: Array(p.length - 1).fill(';') }], { source: 'Εισαγωγή GPX: ' + fname }));
  }
  for (const w of doc.getElementsByTagName('wpt')) {
    const [lat, lon] = pt(w); const type = [...w.children].find(c => c.localName === 'type')?.textContent || '';
    stops.push({ type: 'stop', id: uid('stop'), name: nm(w) || 'Σημείο', kind: /διανυκτ|overnight|camp|hut|καταφύγ/i.test(type + ' ' + (nm(w) || '')) ? 'overnight' : 'stop', lat, lon });
  }
  for (const l of legs) for (const pc of l.pieces) for (const q of pc.p) if (q[2] != null && !isFinite(q[2])) q[2] = null;
  return { legs, stops };
}
const x = s => esc(s);
export function buildGPX(plan) {
  const out = [`<?xml version="1.0" encoding="UTF-8"?>`, `<gpx version="1.1" creator="AltaRoam Trip Planner" xmlns="http://www.topografix.com/GPX/1/1">`, `<metadata><name>${x(plan.name)}</name><time>${new Date().toISOString()}</time></metadata>`];
  plan.days.forEach(d => d.items.filter(i => i.type === 'stop').forEach(s => out.push(`<wpt lat="${s.lat.toFixed(6)}" lon="${s.lon.toFixed(6)}"><name>${x(s.name)}</name><type>${s.kind === 'overnight' ? 'Διανυκτέρευση' : 'Στάση'}</type></wpt>`)));
  plan.days.forEach((d, di) => {
    const legs = d.items.filter(i => i.type === 'leg');
    if (!legs.length) return;
    out.push(`<trk><name>${x(`Ημέρα ${di + 1}${d.name ? ' – ' + d.name : ''}`)}</name>`);
    for (const it of legs) for (const pc of it.leg.pieces) {
      if (pc.p.length < 2) continue;
      out.push(`<trkseg>` + pc.p.map(q => `<trkpt lat="${q[0].toFixed(6)}" lon="${q[1].toFixed(6)}">${q[2] != null ? `<ele>${q[2].toFixed(1)}</ele>` : ''}</trkpt>`).join('') + `</trkseg>`);
    }
    out.push(`</trk>`);
  });
  out.push(`</gpx>`);
  return out.join('\n');
}

// ---------- σύνδεσμος κοινοποίησης (συμπίεση) ----------
function encPoly(pts) {
  let o = '', pl = 0, pn = 0, pe = 0;
  const e = v => { v = v < 0 ? ~(v << 1) : v << 1; let s = ''; while (v >= 0x20) { s += String.fromCharCode((0x20 | (v & 0x1f)) + 63); v >>= 5; } return s + String.fromCharCode(v + 63); };
  for (const q of pts) {
    const la = Math.round(q[0] * 1e5), ln = Math.round(q[1] * 1e5), el = q[2] == null ? -99999 : Math.round(q[2]);
    o += e(la - pl) + e(ln - pn) + e(el - pe); pl = la; pn = ln; pe = el;
  }
  return o;
}
function decPoly(s) {
  const out = []; let i = 0, la = 0, ln = 0, el = 0;
  const d = () => { let r = 0, sh = 0, b; do { b = s.charCodeAt(i++) - 63; r |= (b & 0x1f) << sh; sh += 5; } while (b >= 0x20); return r & 1 ? ~(r >> 1) : r >> 1; };
  while (i < s.length) { la += d(); ln += d(); el += d(); out.push([la / 1e5, ln / 1e5, el === -99999 ? null : el]); }
  return out;
}
const unb64u = s => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
async function streamBytes(stream) { return new Uint8Array(await new Response(stream).arrayBuffer()); }
export async function encodeShare(plan) {
  const lite = { n: plan.name, d: plan.days.map(d => ({ n: d.name || '', i: d.items.map(it => it.type === 'stop' ? { s: [it.name, it.kind, +it.lat.toFixed(5), +it.lon.toFixed(5)] } : { l: [it.leg.name, it.leg.kind, it.leg.pieces.map(pc => { const sp = simplifyPiece(pc, 2); return [encPoly(sp.p), sp.t.join('|')]; })] }) })) };
  const bytes = new TextEncoder().encode(JSON.stringify(lite));
  const comp = await streamBytes(new Blob([bytes]).stream().pipeThrough(new CompressionStream('deflate-raw')));
  let s = ''; for (let i = 0; i < comp.length; i += 8192) s += String.fromCharCode(...comp.subarray(i, i + 8192));
  return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
export async function decodeShare(str) {
  const comp = unb64u(str);
  const raw = await streamBytes(new Blob([comp]).stream().pipeThrough(new DecompressionStream('deflate-raw')));
  const lite = JSON.parse(new TextDecoder().decode(raw));
  return {
    id: null, name: lite.n || 'Κοινόχρηστο πλάνο',
    days: lite.d.map(d => ({ id: uid('day'), name: d.n, items: d.i.map(it => it.s ? { type: 'stop', id: uid('stop'), name: it.s[0], kind: it.s[1], lat: it.s[2], lon: it.s[3] } : { type: 'leg', leg: makeLeg(it.l[1], it.l[0], it.l[2].map(([e, t]) => { const p = decPoly(e); const tt = t ? t.split('|') : []; return { p, t: p.slice(1).map((_, i) => tt[i] || ';') }; })) }) }))
  };
}
// Πλάνο λογαριασμού: όλο το πλάνο χωρίς απώλειες (σε αντίθεση με την κοινοποίηση), συμπιεσμένο
export async function packPlan(plan) {
  const comp = await streamBytes(new Blob([new TextEncoder().encode(JSON.stringify(plan))]).stream().pipeThrough(new CompressionStream('deflate-raw')));
  let s = ''; for (let i = 0; i < comp.length; i += 8192) s += String.fromCharCode(...comp.subarray(i, i + 8192));
  return btoa(s).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}
export async function unpackPlan(str) {
  const raw = await streamBytes(new Blob([unb64u(str)]).stream().pipeThrough(new DecompressionStream('deflate-raw')));
  return JSON.parse(new TextDecoder().decode(raw));
}

// ---------- αρχεία ----------
export function download(name, text, type = 'application/gpx+xml') {
  const url = URL.createObjectURL(new Blob([text], { type }));
  const a = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.appendChild(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 4000);
}
export const safeName = s => (s || 'plano').normalize('NFC').replace(/[\\/:*?"<>|]+/g, '').replace(/\s+/g, '_').slice(0, 60) || 'plano';

// ---------- κατάλογος v4: ένωση γραμμών και περιφέρειες εκτός σύνδεσης ----------
// lines: [[[lat,lon],...], ...] → κομμάτια {p,t} (ενώνει διαδοχικές γραμμές σε απόσταση ≤ 25 μ)
export function joinLines(lines) {
  return stitchWays((lines || []).filter(l => l && l.length > 1).map(l => ({ geometry: l.map(q => ({ lat: q[0], lon: q[1] })) })));
}
function inRing(ring, lat, lon) {
  let inside = false;
  for (let i = 0, j = ring.length - 1; i < ring.length; j = i++) {
    const [x, y] = ring[i], [u, v] = ring[j];
    if ((y > lat) !== (v > lat) && lon < (u - x) * (lat - y) / (v - y) + x) inside = !inside;
  }
  return inside;
}
// regions: [{name, polygons:[[outer,...holes]]}] με συντεταγμένες [lon,lat]
export function regionOf(regions, lat, lon) {
  for (const r of regions || []) if (r.polygons.some(([outer, ...holes]) => inRing(outer, lat, lon) && !holes.some(h => inRing(h, lat, lon)))) return r.name;
  return null;
}
