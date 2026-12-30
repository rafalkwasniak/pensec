// The plant on the home page, drawn on a canvas. Only the chosen building is lit: it
// turns into a glass cutaway with the devices inside, the others stay in the background.
// On a narrow screen the camera moves in on it instead of showing the whole plant.

// Order of every array below: office, server room, production hall, warehouse.
const PL = [{ b: [40, 70, 300, 330] }, { b: [358, 226, 184, 174] }, { b: [560, 208, 360, 192] }, { b: [938, 240, 222, 160] }];
const DV = [
  [['pc', 90, 146, 'Zarząd'], ['ap', 190, 146, 'Wi-Fi'], ['pc', 290, 146, 'Kadry'], ['pc', 90, 256, 'Księgowość', 1], ['prn', 190, 256, 'Drukarka', 1], ['pc', 290, 256, 'Sprzedaż'], ['pc', 90, 362, 'Recepcja'], ['cam', 190, 362, 'Kamera'], ['tel', 290, 362, 'Telefon']],
  [['srv', 396, 338, 'Pliki', 1], ['db', 450, 338, 'Baza', 1], ['srv', 504, 338, 'Domena']],
  [['plc', 614, 272, 'Sterownik', 1], ['hmi', 700, 272, 'Panel'], ['plc', 784, 272, 'Modbus', 1], ['cam', 866, 272, 'Kamera']],
  [['ap', 984, 306, 'Wi-Fi', 1], ['hmi', 1052, 306, 'Terminal'], ['cam', 1120, 306, 'Brama']],
];
const SIL = [
  [[40, 400], [40, 70], [340, 70], [340, 400]],
  [[358, 400], [358, 226], [542, 226], [542, 400]],
  [[560, 400], [560, 160], [680, 208], [680, 160], [800, 208], [800, 160], [920, 208], [920, 400]],
  [[938, 400], [938, 240], [1049, 200], [1160, 240], [1160, 400]],
];
// buildings keep their own coordinates; OX moves them so the low ones stand under the text
const OX = [830, -72, -70, -896];
// Night palette: every daylight colour becomes a dark blue of the same relative brightness.
const NC = { '#d3e2ef': '#0f1f3d', '#c5d5e4': '#1b2d4e', '#e4edf5': '#2a4069', '#a3bfb9': '#17343c', '#bcd3cd': '#1f444b', '#a7bace': '#2b4168' };
const nc = (c) => { if (NC[c]) return NC[c]; const h = c.length === 4 ? c.replace(/[0-9a-f]/g, '$&$&') : c, v = [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16)), l = Math.max(0, (v[0] * .3 + v[1] * .59 + v[2] * .11 - 110) / 145); return (NC[c] = `rgb(${Math.round(17 + 33 * l)},${Math.round(30 + 46 * l)},${Math.round(56 + 62 * l)})`); };
export class Plant {
  constructor(el, start) { this.el = el; this.all = true; this.gr = [124, 116]; this.i = start; this.h = -1; this.n = false; this.k = PL.map((_, i) => i === start ? 1 : 0); this.mq = matchMedia('(prefers-reduced-motion: reduce)'); this.seen = true; this.io = new IntersectionObserver((e) => { this.seen = e[0].isIntersecting; }); this.io.observe(el); this.theme(); new MutationObserver(() => this.theme()).observe(document.documentElement, { attributeFilter: ['data-theme'] }); const f = (n) => { this.raf = requestAnimationFrame(f); if (this.seen && n - (this.p || 0) > 24) { this.p = n; this.draw(n / 1000); } }; this.raf = requestAnimationFrame(f); }
  theme() { this.n = document.documentElement.dataset.theme === 'dark'; }
  hit(e) { const r = this.el.getBoundingClientRect(), c = this.cam; if (!r.width || !c) return -1; const q = this.el.clientWidth / r.width, x = ((e.clientX - r.left) * q - c.ox) / c.s, y = ((e.clientY - r.top) * q - c.oy) / c.s; return PL.findIndex(({ b }, i) => x - OX[i] > b[0] - 6 && x - OX[i] < b[0] + b[2] + 6 && y > b[1] - 44 && y < 412); }
  path(g, i) { g.beginPath(); SIL[i].forEach((p, j) => j ? g.lineTo(...p) : g.moveTo(...p)); g.closePath(); }
  draw(t) {
    const el = this.el, w = el.clientWidth, h = el.clientHeight, d = Math.min(2, devicePixelRatio || 1); if (!w) return;
    if (el.width !== Math.round(w * d) || el.height !== Math.round(h * d)) { el.width = Math.round(w * d); el.height = Math.round(h * d); }
    const calm = this.mq.matches; if (calm) t = 2; const wide = this.all && w > 760, b = PL[this.i].b, gr = w > 760 ? this.gr[0] : this.gr[1];
    const s1 = wide ? Math.min(w / 1200, (h - gr) / 384) : Math.min(w / (b[2] + 34), (h - gr) / (b[3] + 52), 1.7), x1 = wide ? 600 : OX[this.i] + b[0] + b[2] / 2;
    this.v = this.v || { s: s1, x: x1 }; const e = calm ? 1 : .11; this.v.s += (s1 - this.v.s) * e; this.v.x += (x1 - this.v.x) * e; if (this.w !== w) { this.w = w; this.v = { s: s1, x: x1 }; }
    const s = this.v.s, c = this.cam = { s, ox: w / 2 - this.v.x * s, oy: h - gr - 400 * s };
    const g = el.getContext('2d'); g.setTransform(d, 0, 0, d, 0, 0); g.clearRect(0, 0, w, h); g.translate(c.ox, c.oy); g.scale(s, s);
    this.bg(g); for (let i = 0; i < 4; i++) if (this.k[i] > .01) { g.save(); g.translate(OX[i], 0); const [x, , bw, bh] = PL[i].b, q = g.createLinearGradient(0, 403, 0, 403 + bh * .75); q.addColorStop(0, `rgba(16,84,214,${.72 * this.k[i]})`); q.addColorStop(1, 'rgba(16,84,214,0)'); g.fillStyle = q; g.fillRect(x, 403, bw, bh * .75); for (const v of DV[i]) if (v[4]) { g.fillStyle = `rgba(255,150,60,${.6 * this.k[i]})`; g.fillRect(v[1] - 13, 410, 26, 46); } g.restore(); }
    for (let i = 0; i < 4; i++) { this.k[i] += ((i === this.i ? 1 : 0) - this.k[i]) * (calm ? 1 : .17); if (Math.abs((i === this.i ? 1 : 0) - this.k[i]) < .04) this.k[i] = i === this.i ? 1 : 0; g.save(); g.translate(OX[i], 0); this['f' + i](g); this.path(g, i); g.fillStyle = this.n ? `rgba(8,15,32,${i === this.h ? 0 : .1 * (1 - this.k[i])})` : `rgba(226,237,247,${i === this.h ? .1 : .42 * (1 - this.k[i])})`; g.fill(); g.restore(); }
    this.front(g, t); for (let i = 0; i < 4; i++) if (this.k[i] > .01) { g.save(); g.translate(OX[i], 0); this.inside(g, i, this.k[i], t, s * d); g.restore(); }
  }
  r(g, x, y, w, h, c) { g.fillStyle = this.n && c[0] === '#' ? nc(c) : c; g.fillRect(x, y, w, h); }
  poly(g, p, c) { g.fillStyle = this.n ? nc(c) : c; g.beginPath(); p.forEach((a, i) => i ? g.lineTo(...a) : g.moveTo(...a)); g.fill(); }
  win(g, x, y, w, h) { if (this.n) { const on = ((x >> 4) * 3 + (y >> 5) * 5 + (x >> 6)) % 7 < 3; g.fillStyle = on ? '#ffd58a' : '#132444'; g.fillRect(x, y, w, h); if (on) { g.fillStyle = 'rgba(255,170,70,.28)'; g.fillRect(x, y + h * .55, w, h * .45); } this.r(g, x - 2, y + h, w + 4, 4, '#dbe5ee'); return; } const q = g.createLinearGradient(x, y, x + w, y + h); q.addColorStop(0, '#c6dcf0'); q.addColorStop(.48, '#b4d0e9'); q.addColorStop(.5, '#8fb4d6'); q.addColorStop(1, '#7fa7cc'); g.fillStyle = q; g.fillRect(x, y, w, h); this.r(g, x - 2, y + h, w + 4, 4, '#dbe5ee'); }
  bg(g) {
    this.poly(g, [[-900, 400], [-900, 330], [-300, 300], [120, 322], [420, 286], [760, 316], [1080, 280], [1500, 310], [2100, 290], [2100, 400]], '#d3e2ef');
    g.fillStyle = this.n ? '#0c1830' : '#c3d1df'; g.fillRect(-900, 400, 3000, 400); this.r(g, -900, 400, 3000, 3, '#a7bace');
  }
  front(g, t) {
    const tree = (x, r) => { this.r(g, x - 2, 400 - r * 1.2, 4, r * 1.2, '#8397ab'); g.fillStyle = this.n ? nc('#a3bfb9') : '#a3bfb9'; g.beginPath(); g.ellipse(x, 400 - r * 1.9, r * .8, r * 1.15, 0, 0, 7); g.fill(); g.fillStyle = this.n ? nc('#bcd3cd') : '#bcd3cd'; g.beginPath(); g.ellipse(x - r * .2, 400 - r * 2.1, r * .5, r * .75, 0, 0, 7); g.fill(); };
    tree(18, 24); tree(-40, 30); tree(1194, 26); tree(1240, 32);
  }
  f0(g) {
    this.r(g, 92, 48, 70, 24, '#b6c7d8'); this.r(g, 180, 56, 44, 16, '#c9d6e2'); this.r(g, 288, 20, 3, 52, '#8ba1b8'); this.r(g, 40, 70, 300, 330, '#fbfdff'); this.r(g, 304, 70, 36, 330, '#d6e1eb'); this.r(g, 34, 64, 312, 9, '#9fb4c8');
    for (let f = 0; f < 3; f++) { for (let c = 0; c < 5; c++) if (f < 2 || c < 1 || c > 2) this.win(g, 58 + c * 48, 96 + f * 110, 34, 58); this.r(g, 40, 180 + f * 110, 264, 3, '#e3ebf3'); }
    this.r(g, 98, 322, 92, 78, '#5f82a5'); this.r(g, 143, 322, 2, 78, '#dce7f1'); this.r(g, 88, 314, 112, 9, '#9fb4c8');
  }
  f1(g) { this.r(g, 380, 204, 48, 24, '#b6c7d8'); this.r(g, 440, 210, 60, 18, '#c9d6e2'); for (let i = 0; i < 4; i++) this.r(g, 384 + i * 11, 208, 6, 16, '#93a9bf'); this.r(g, 358, 226, 184, 174, '#eaf0f6'); this.r(g, 352, 220, 196, 8, '#9fb4c8'); for (let y = 250; y < 330; y += 9) this.r(g, 378, y, 66, 4, '#c3d1df'); this.r(g, 470, 306, 48, 94, '#7f9bb7'); this.r(g, 508, 350, 4, 12, '#fff'); this.win(g, 466, 250, 56, 32); }
  f2(g) {
    for (const [x, y, w] of [[600, 96, 22], [646, 118, 18]]) { this.r(g, x, y, w, 120, '#c5d5e4'); this.r(g, x, y + 10, w, 8, '#e4edf5'); this.r(g, x, y + 28, w, 8, '#e4edf5'); }
    for (let i = 0; i < 3; i++) { const x = 560 + i * 120; this.poly(g, [[x, 208], [x, 160], [x + 120, 208]], '#bccddd'); this.poly(g, [[x, 208], [x, 160], [x + 17, 167], [x + 17, 208]], '#86abcf'); }
    this.r(g, 560, 208, 360, 192, '#f3f7fb'); this.r(g, 554, 203, 372, 8, '#9fb4c8'); for (let x = 572; x < 920; x += 12) this.r(g, x, 211, 1, 189, '#dbe5ee'); for (let i = 0; i < 7; i++) this.win(g, 578 + i * 48, 232, 36, 24);
    for (const x of [586, 700, 814]) { this.r(g, x, 300, 88, 100, '#c4d3e1'); for (let y = 312; y < 398; y += 12) this.r(g, x, y, 88, 1.6, '#a3b8cc'); }
  }
  f3(g) { this.poly(g, [[930, 244], [1049, 196], [1168, 244]], '#9fb4c8'); this.poly(g, [[938, 246], [1049, 203], [1160, 246]], '#eaf0f6'); this.r(g, 938, 240, 222, 160, '#eaf0f6'); this.r(g, 1046, 166, 3, 34, '#8ba1b8'); this.win(g, 1026, 226, 46, 22); for (const x of [956, 1056]) { this.r(g, x, 300, 86, 100, '#b9cadb'); for (let y = 312; y < 398; y += 12) this.r(g, x, y, 86, 1.6, '#9ab1c7'); } }
  inside(g, i, k, t, dp) {
    const [bx, by, bw, bh] = PL[i].b, top = by - 50, hh = (400 - top) * Math.min(1, k * 1.04);
    g.save(); g.globalAlpha = Math.min(1, k * 1.5); g.shadowColor = this.n ? 'rgba(60,140,255,.7)' : 'rgba(10,80,230,.45)'; g.shadowBlur = 34 * dp; g.shadowOffsetY = 8 * dp; g.fillStyle = '#0a2350'; g.beginPath(); g.rect(-900, 330 - hh, 3000, hh + 70); g.clip(); this.path(g, i); g.fill(); g.restore();
    g.save(); g.beginPath(); g.rect(-900, 400 - hh, 3000, hh); g.clip(); this.path(g, i); g.save(); g.clip();
    let q = g.createLinearGradient(bx, by, bx + bw, 400); q.addColorStop(0, this.n ? '#1d5cb8' : '#174a94'); q.addColorStop(.5, this.n ? '#103c86' : '#0c2d63'); q.addColorStop(1, this.n ? '#0b2b63' : '#081f47'); g.fillStyle = q; g.fillRect(bx, top, bw, 460);
    g.strokeStyle = 'rgba(150,200,255,.13)'; g.lineWidth = .7; g.beginPath(); for (let x = bx; x < bx + bw; x += 20) { g.moveTo(x, top); g.lineTo(x, 400); } for (let y = 400; y > top; y -= 20) { g.moveTo(bx, y); g.lineTo(bx + bw, y); } g.stroke();
    if (i === 0) for (const y of [180, 290]) this.r(g, bx, y, bw, 4, 'rgba(160,205,255,.55)'); if (i === 2 || i === 3) this.r(g, bx, by, bw, 2.5, 'rgba(160,205,255,.4)');
    g.lineJoin = 'round'; const L = i === 0 ? 326 : bx + bw - 12;
    DV[i].forEach(([ty, x, y, l, bad], n) => {
      const lo = i === 0 ? (y < 180 ? 174 : y < 290 ? 284 : 392) : 392, P = i === 0 ? [[x, y + 12], [x, lo], [L, lo], [L, 396]] : [[x, y + 12], [x, i === 1 ? 380 : y + 32], [L, i === 1 ? 380 : y + 32], [L, 396]];
      g.strokeStyle = bad ? '#ffa552' : 'rgba(110,180,255,.8)'; g.lineWidth = bad ? 2 : 1.5; g.beginPath(); P.forEach((a, j) => j ? g.lineTo(...a) : g.moveTo(...a)); g.stroke();
      const S = P.slice(1).map((a, j) => Math.hypot(a[0] - P[j][0], a[1] - P[j][1])), T = S.reduce((a, b) => a + b); let u = (t * 46 + n * 53) % T, j = 0; while (j < S.length - 1 && u > S[j]) u -= S[j++]; const m = S[j] ? u / S[j] : 0; g.fillStyle = '#fff'; g.beginPath(); g.arc(P[j][0] + (P[j + 1][0] - P[j][0]) * m, P[j][1] + (P[j + 1][1] - P[j][1]) * m, 2.3, 0, 7); g.fill();
    });
    if (i === 2) { g.strokeStyle = '#8fc6ff'; g.lineWidth = 2; g.strokeRect(590, 382, 300, 8); for (let n = 0; n < 6; n++) g.strokeRect(592 + (n * 52 + t * 16) % 284, 364, 17, 17); for (const x of [640, 760, 850]) { const a = Math.sin(t * 1.2 + x) * 7; g.lineWidth = 4; g.beginPath(); g.moveTo(x, 382); g.lineTo(x - 7, 348); g.lineTo(x + 16 + a, 336); g.lineTo(x + 20 + a, 352); g.stroke(); } }
    if (i === 3) { g.strokeStyle = 'rgba(143,198,255,.75)'; g.lineWidth = 1.6; for (const y of [366, 390]) { g.beginPath(); g.moveTo(952, y); g.lineTo(1136, y); g.stroke(); for (let n = 0; n < 8; n++) if ((n * 5 + y) % 4) g.strokeRect(956 + n * 22, y - 16, 16, 15); } }
    DV[i].forEach((v) => this.dev(g, v, t));
    g.fillStyle = 'rgba(255,255,255,.07)'; g.beginPath(); g.moveTo(bx + bw * .1, top); g.lineTo(bx + bw * .42, top); g.lineTo(bx + bw * .12, 400); g.lineTo(bx - bw * .2, 400); g.fill(); g.restore();
    this.path(g, i); q = g.createLinearGradient(bx, top, bx + bw, 400); q.addColorStop(0, '#fff'); q.addColorStop(.45, 'rgba(170,212,255,.55)'); q.addColorStop(1, '#fff'); g.strokeStyle = q; g.lineWidth = 3; g.stroke(); g.restore();
  }
  dev(g, [k, x, y, l, bad], t) {
    const c = bad ? '#ffb469' : '#b5dbff', b = (a, e, w, h) => { g.fillRect(x + a, y + e, w, h); g.strokeRect(x + a, y + e, w, h); }, ln = (...p) => { g.beginPath(); for (let i = 0; i < p.length; i += 4) { g.moveTo(x + p[i], y + p[i + 1]); g.lineTo(x + p[i + 2], y + p[i + 3]); } g.stroke(); };
    g.strokeStyle = c; g.fillStyle = bad ? '#5a3413' : '#123c7a'; g.lineWidth = 2;
    if (k === 'pc') { b(-17, -14, 34, 22); ln(0, 8, 0, 14, -9, 14, 9, 14); } if (k === 'prn') { b(-18, -5, 36, 18); b(-10, -15, 20, 10); } if (k === 'srv') { b(-16, -34, 32, 48); ln(-9, -23, 9, -23, -9, -11, 9, -11, -9, 1, 9, 1); } if (k === 'db') { b(-16, -24, 32, 36); g.beginPath(); g.ellipse(x, y - 24, 16, 6, 0, 0, 7); g.fill(); g.stroke(); ln(-16, -6, 16, -6); }
    if (k === 'plc') { b(-20, -16, 40, 28); ln(-7, -16, -7, 12, 7, -16, 7, 12); g.fillStyle = c; g.fillRect(x - 16, y - 11, 4, 4); } if (k === 'hmi') { b(-19, -15, 38, 26); ln(-11, 4, -4, -5, -4, -5, 3, 1, 3, 1, 11, -8); } if (k === 'cam') { b(-13, -8, 22, 14); g.beginPath(); g.arc(x + 14, y - 1, 5, 0, 7); g.fill(); g.stroke(); } if (k === 'tel') { b(-15, -6, 30, 18); b(-18, -14, 36, 8); }
    if (k === 'ap') { b(-15, 4, 30, 9); for (const q of [7, 13, 19]) { g.globalAlpha = .45 + .55 * Math.max(0, Math.sin(t * 3 - q / 4)); g.beginPath(); g.arc(x, y + 2, q, -2.4, -.74); g.stroke(); } g.globalAlpha = 1; }
    g.font = '500 13px "JetBrains Mono", monospace'; g.textAlign = 'center'; g.fillStyle = bad ? '#ffd3a6' : '#e4f1ff'; g.fillText(l, x, y - (k === 'srv' || k === 'db' ? 42 : 24));
    if (bad) { const s = (t * .6 + x / 90) % 1; g.strokeStyle = `rgba(255,150,50,${1 - s})`; g.lineWidth = 2; const X = x + 20, Y = y - (k === 'srv' || k === 'db' ? 28 : 13); g.beginPath(); g.arc(X, Y, 5 + s * 10, 0, 7); g.stroke(); g.fillStyle = '#ff8a2a'; g.beginPath(); g.arc(X, Y, 5.5, 0, 7); g.fill(); }
  }
}
