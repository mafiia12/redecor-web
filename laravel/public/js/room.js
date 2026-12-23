/* RE DECOR & MORE. "How we work": one room, first as a floor plan, then as a 3D design, then finished.
   It follows the scroll. Everything is drawn here from the measurements below (metres), with no library.
   Without JavaScript the section shows the finished drawing as a still picture (img/how-we-work.webp). */
(function () {
    'use strict';
    var stage = document.querySelector('[data-room], [data-photos]');
    var canvas = stage && stage.querySelector('canvas');
    // Drawn by the processor on purpose. Hundreds of small shapes per picture make a laptop's graphics chip stall the whole page.
    var SOFT = { willReadFrequently: true };
    var page = canvas && canvas.getContext && canvas.getContext('2d', SOFT), ctx = page;
    var steps = Array.prototype.slice.call(document.querySelectorAll('[data-room-step]'));
    if (!stage || steps.length !== 3) { return; }
    var progressN = stage.querySelector('.how-progress-n b');
    function progress(v) {
        stage.style.setProperty('--how-p', Math.max(0, Math.min(1, v / 2)).toFixed(3));
        if (progressN) { progressN.textContent = Math.round(v) + 1; }
    }
    if (!ctx) {
        // Real photos instead of the drawing: the same step tracking, without a canvas.
        var photoWhere = function () {
            var small = innerWidth < 900, eye = small ? stage.getBoundingClientRect().bottom + 24 : innerHeight * .52;
            var c = steps.map(function (st) { var r = st.getBoundingClientRect(); return small ? r.top : r.top + r.height / 2; });
            return eye <= c[0] ? 0 : eye >= c[2] ? 2 : eye < c[1] ? (eye - c[0]) / (c[1] - c[0]) : 1 + (eye - c[1]) / (c[2] - c[1]);
        };
        var photoMark = function () {
            var v = photoWhere(), i = Math.round(v);
            stage.dataset.step = i + 1;
            steps.forEach(function (st, n) { st.classList.toggle('is-now', n === i); });
            progress(v);
        };
        photoMark();
        addEventListener('scroll', photoMark, { passive: true });
        addEventListener('resize', photoMark);
        return;
    }

    var W = 10, D = 7, H = 2.9, T = .2;
    var still = matchMedia('(prefers-reduced-motion: reduce)').matches;
    var clamp = function (v, a, b) { return Math.max(a, Math.min(b, v)); };
    var ease = function (a, b, v) { v = clamp((v - a) / (b - a), 0, 1); return v * v * (3 - 2 * v); };
    var mix = function (a, b, t) { return a + (b - a) * t; };
    var hex = function (s) { return [1, 3, 5].map(function (i) { return parseInt(s.substr(i, 2), 16); }); };

    /* Colours: the paper, the pencil, and the real materials */
    var PAPER = hex('#2b211a'), MODEL = hex('#4a3b30'), PENCIL = hex('#efe6d8');
    var M = {
        wall: hex('#d3bfa1'), cap: hex('#efe6d8'), floor: hex('#a87a50'), slab: hex('#6d5a48'), wood: hex('#7b5133'), stone: hex('#efe5d5'),
        rust: hex('#b1552f'), oak: hex('#bb8a58'), metal: hex('#3b3531'), brass: hex('#d9a65a'), green: hex('#5f7d4e'), pot: hex('#e4d8c6'),
        dark: hex('#4b3425'), glass: hex('#cfe0e0'), rug: hex('#c9b698'), sand: hex('#d9c7aa')
    };

    /* The view: straight down for the plan, then the camera leans over and turns */
    var view = {}, rise = 0, real = 0;
    function look() {
        var az = rise * 38 * Math.PI / 180, el = mix(90, 35, rise) * Math.PI / 180;
        view.c = Math.cos(az); view.s = Math.sin(az); view.up = Math.cos(el); view.flat = Math.sin(el);
    }
    function raw(x, y, z) {
        x -= W / 2; y -= D / 2;
        return [x * view.c + y * view.s, -((y * view.c - x * view.s) * view.flat + z * view.up)];
    }
    function P(x, y, z) { var r = raw(x, y, z * rise); return [r[0] * view.k + view.x, r[1] * view.k + view.y]; }
    function far(x, y) { return (y - D / 2) * view.c - (x - W / 2) * view.s; }
    function fit(w, h) {
        var pad = mix(1.25, .1, rise), x0 = 1e9, x1 = -1e9, y0 = 1e9, y1 = -1e9;
        [[-T - pad, -T - pad], [W + T, -T - pad], [W + T, D + T], [-T - pad, D + T]].forEach(function (c, i) {
            [-.25, i === 1 ? 0 : H].forEach(function (z) {
                var r = raw(c[0], c[1], z * rise);
                x0 = Math.min(x0, r[0]); x1 = Math.max(x1, r[0]); y0 = Math.min(y0, r[1]); y1 = Math.max(y1, r[1]);
            });
        });
        view.k = Math.min(w * mix(.8, .86, rise) / (x1 - x0), h * mix(.72, .8, rise) / (y1 - y0));
        view.x = w / 2 - (x0 + x1) / 2 * view.k; view.y = h * mix(.52, .5, rise) - (y0 + y1) / 2 * view.k;
    }

    /* Drawing */
    var rgba = function (c, a) { return 'rgba(' + Math.round(c[0]) + ',' + Math.round(c[1]) + ',' + Math.round(c[2]) + ',' + (a === undefined ? 1 : a) + ')'; };
    function paint(mat, light) { // paper, then a plain model, then the material
        var out = [];
        for (var i = 0; i < 3; i++) { out[i] = mix(mix(PAPER[i], MODEL[i] * light, rise), mat[i] * light, real); }
        return out;
    }
    function line(alpha) { return rgba([0, 1, 2].map(function (i) { return mix(PENCIL[i], 40, real); }), alpha * mix(1, .5, real)); }
    function path(points, open) {
        ctx.beginPath();
        points.forEach(function (p, i) { if (i) { ctx.lineTo(p[0], p[1]); } else { ctx.moveTo(p[0], p[1]); } });
        if (!open) { ctx.closePath(); }
    }
    function shape(points, fill, stroke, width) {
        path(points);
        if (fill) { ctx.fillStyle = fill; ctx.fill(); }
        if (stroke) { ctx.strokeStyle = stroke; ctx.lineWidth = width || view.pen; ctx.stroke(); }
    }
    function wire(points, stroke, width) { path(points, true); ctx.strokeStyle = stroke; ctx.lineWidth = width || view.pen; ctx.stroke(); }
    function turns(p) { var a = 0; for (var i = 0; i < p.length; i++) { var q = p[(i + 1) % p.length]; a += p[i][0] * q[1] - q[0] * p[i][1]; } return a; }

    var rect = function (x0, y0, x1, y1) { return [[x0, y0], [x1, y0], [x1, y1], [x0, y1]]; };
    var circle = function (cx, cy, r, n) { var o = []; n = n || 24; for (var i = 0; i < n; i++) { o.push([cx + Math.cos(i / n * 2 * Math.PI) * r, cy + Math.sin(i / n * 2 * Math.PI) * r]); } return o; };
    var turned = function (cx, cy, a, pts) { return pts.map(function (p) { return [cx + p[0] * Math.cos(a) - p[1] * Math.sin(a), cy + p[0] * Math.sin(a) + p[1] * Math.cos(a)]; }); };

    /* An upright solid. Its top may be smaller than its base (lamps, legs). */
    function solid(s) {
        var top = s.top || s.base, n = s.base.length, round = n > 8, alpha = s.alpha === undefined ? 1 : s.alpha;
        var lo = s.base.map(function (p) { return P(p[0], p[1], s.z0); }), hi = top.map(function (p) { return P(p[0], p[1], s.z1); });
        var seen = [], pen = line(s.pen || .85);
        for (var i = 0; i < n; i++) {
            var j = (i + 1) % n, quad = [lo[i], lo[j], hi[j], hi[i]];
            seen[i] = turns(quad) < -.01;
            if (!seen[i] || rise < .02) { continue; }
            var nx = s.base[j][1] - s.base[i][1], ny = s.base[i][0] - s.base[j][0], len = Math.hypot(nx, ny) || 1;
            var light = .68 + .24 * ((nx * -.62 + ny * -.78) / len), fill = rgba(paint(s.mat, light), alpha);
            shape(quad, fill, round ? fill : pen, round ? .6 : 0);
        }
        if (round && rise >= .02) {
            for (i = 0; i < n; i++) {
                j = (i + 1) % n;
                if (seen[i]) { wire([lo[i], lo[j]], pen); if (!seen[(i + n - 1) % n]) { wire([lo[i], hi[i]], pen); } if (!seen[j]) { wire([lo[j], hi[j]], pen); } }
            }
        }
        shape(hi, rgba(s.cap ? s.cap : paint(s.mat, 1), alpha), pen);
    }

    /* Flat pieces fixed to a wall: along the back wall (x, z) and along the window wall (y, z) */
    var onBack = function (pts, off) { return pts.map(function (p) { return P(p[0], D - (off || 0), p[1]); }); };
    var onSide = function (pts) { return pts.map(function (p) { return P(0, p[0], p[1]); }); };
    // The rounded corner of the logo, used for windows and doors: square on three corners, a quarter circle on the fourth.
    function corner(a0, a1, z0, z1, roundAtEnd) {
        var r = Math.abs(a1 - a0), o = [[a0, z0], [a1, z0]], i;
        if (roundAtEnd) { for (i = 0; i <= 12; i++) { o.push([a1 - r + Math.cos(i / 12 * Math.PI / 2) * r, z1 - r + Math.sin(i / 12 * Math.PI / 2) * r]); } }
        else { o.push([a1, z1]); for (i = 0; i <= 12; i++) { o.push([a1 - Math.sin(i / 12 * Math.PI / 2) * r, z1 - r + Math.cos(i / 12 * Math.PI / 2) * r]); } }
        return o;
    }
    var windows = [[.7, 2.2], [2.75, 4.25], [4.8, 6.3]].map(function (w) { return corner(w[0], w[1], .75, 2.55, true); });
    var arch = (function () { var o = [[2.95, 0], [6.65, 0]]; for (var i = 0; i <= 28; i++) { o.push([4.8 + Math.cos(i / 28 * Math.PI) * 1.85, .78 + Math.sin(i / 28 * Math.PI) * 1.85]); } return o; })();

    /* The furniture */
    var things = [];
    function add(base, z0, z1, mat, more) {
        var o = { base: base, z0: z0, z1: z1, mat: mat }, cx = 0, cy = 0;
        base.forEach(function (p) { cx += p[0] / base.length; cy += p[1] / base.length; });
        o.at = [cx, cy];
        Object.keys(more || {}).forEach(function (k) { o[k] = more[k]; });
        things.push(o);
    }
    function chair(cx, cy, a, mat) {
        [[-.17, -.17], [.17, -.17], [.17, .17], [-.17, .17]].forEach(function (l) { add(turned(cx, cy, a, rect(l[0] - .018, l[1] - .018, l[0] + .018, l[1] + .018)), 0, .43, M.wood, { pen: .5, leg: true }); });
        add(turned(cx, cy, a, rect(-.21, -.21, .21, .21)), .43, .49, mat || M.rust);
        add(turned(cx, cy, a, rect(.17, -.21, .22, .21)), .55, .86, mat || M.rust, { bias: -.02 });
    }
    function table(base, cx, cy, mat) {
        add(circle(cx, cy, .2, 16), 0, .03, M.metal, { leg: true, pen: .5 }); add(circle(cx, cy, .035, 10), .03, .71, M.metal, { leg: true, pen: .5 });
        add(base, .71, .76, mat || M.stone);
    }
    // Counter, with its machine and display
    add(rect(2.75, 4.7, 6.95, 5.35), 0, 1.02, M.wood, { slats: true });
    add(rect(2.65, 4.6, 7.05, 5.45), 1.02, 1.1, M.stone);
    add(rect(3.05, 4.82, 3.85, 5.28), 1.1, 1.52, M.metal, { bias: -.4 }); add(rect(3.1, 4.86, 3.8, 5.24), 1.52, 1.58, M.brass, { bias: -.5 });
    add(rect(5.35, 4.8, 6.5, 5.26), 1.1, 1.5, M.glass, { bias: -.4, alpha: .62 });
    [3.25, 4.15, 5.05, 5.95].forEach(function (x) {
        add(circle(x, 4.08, .17, 16), 0, .025, M.metal, { leg: true, pen: .5 }); add(circle(x, 4.08, .028, 8), .025, .68, M.metal, { leg: true, pen: .5 });
        add(circle(x, 4.08, .19, 20), .68, .75, M.rust);
    });
    // The bench under the windows
    add(rect(.03, .35, .62, 4.35), 0, .44, M.wood, { bias: 5 }); add(rect(.03, .35, .64, 4.35), .44, .52, M.green, { bias: 4.9 }); add(rect(.03, .35, .17, 4.35), .52, .98, M.green, { bias: 4.8 });
    [.95, 2.35, 3.75].forEach(function (y) { table(rect(.92, y - .32, 1.52, y + .32), 1.22, y, M.oak); chair(2, y, 0); });
    // Two round tables, one of them on the rug
    table(circle(4.35, 1.65, .46, 32), 4.35, 1.65); [2.2, 4.3, 6.4].forEach(function (a) { chair(4.35 + Math.cos(a) * .82, 1.65 + Math.sin(a) * .82, a, M.oak); });
    table(circle(7.35, 2.35, .6, 36), 7.35, 2.35); [.75, 2.32, 3.89, 5.46].forEach(function (a) { chair(7.35 + Math.cos(a) * .98, 2.35 + Math.sin(a) * .98, a); });
    // Lounge corner
    add(rect(8.15, 5.75, 9.85, 6.75), 0, .2, M.wood); add(rect(8.15, 5.75, 9.85, 6.75), .2, .46, M.sand); add(rect(8.15, 6.5, 9.85, 6.75), .46, .86, M.sand, { bias: .3 });
    add(circle(8.95, 5.05, .34, 28), .3, .36, M.brass); add(circle(8.95, 5.05, .24, 20), 0, .3, M.metal, { leg: true });

    var plants = [{ at: [1.0, 6.25], r: .3, h: .55, reach: .78, tall: 1.35 }, { at: [9.35, 1.0], r: .27, h: .5, reach: .62, tall: 1.05 }];
    plants.forEach(function (p) { add(circle(p.at[0], p.at[1], p.r, 24), 0, p.h, M.pot, { top: circle(p.at[0], p.at[1], p.r * 1.12, 24), plant: p }); });

    var lamps = [3.55, 4.8, 6.05].map(function (x) { return [x, 5.02, 2.0]; });

    function leaves(p) {
        var n = 11;
        for (var i = 0; i < n; i++) {
            var a = i * 2.4, r = p.reach * (.62 + .38 * ((i * 7) % 5) / 4), z = p.h + (p.tall - p.h) * (.45 + .55 * ((i * 3) % 7) / 6) + .25;
            var from = P(p.at[0], p.at[1], p.h), tip = P(p.at[0] + Math.cos(a) * r, p.at[1] + Math.sin(a) * r, z), mid = P(p.at[0] + Math.cos(a) * r * .42, p.at[1] + Math.sin(a) * r * .42, z + .18);
            var dx = tip[0] - from[0], dy = tip[1] - from[1], l = Math.hypot(dx, dy) || 1, b = view.k * .13;
            ctx.beginPath(); ctx.moveTo(from[0], from[1]);
            ctx.quadraticCurveTo(mid[0] - dy / l * b, mid[1] + dx / l * b, tip[0], tip[1]); ctx.quadraticCurveTo(mid[0] + dy / l * b, mid[1] - dx / l * b, from[0], from[1]);
            ctx.fillStyle = rgba(paint(M.green, .72 + .34 * ((i * 5) % 4) / 3)); ctx.fill(); ctx.strokeStyle = line(.7); ctx.lineWidth = view.pen * .8; ctx.stroke();
        }
    }

    /* Shadows on the floor, away from the windows */
    function hull(pts) {
        pts = pts.slice().sort(function (a, b) { return a[0] - b[0] || a[1] - b[1]; });
        var half = function (list) { var o = []; list.forEach(function (p) { while (o.length > 1 && (o[o.length - 1][0] - o[o.length - 2][0]) * (p[1] - o[o.length - 2][1]) - (o[o.length - 1][1] - o[o.length - 2][1]) * (p[0] - o[o.length - 2][0]) <= 0) { o.pop(); } o.push(p); }); o.pop(); return o; };
        return half(pts).concat(half(pts.reverse()));
    }
    function shadow(s) {
        var a = s.z0 * .42, b = s.z1 * .42, pts = [];
        s.base.forEach(function (p) { pts.push([p[0] + a, p[1] - a * .3], [p[0] + b, p[1] - b * .3]); });
        path(hull(pts).map(function (p) { return P(clamp(p[0], 0, W), clamp(p[1], 0, D), 0); })); ctx.fill();
    }
    function glow(x, y, r, colour, alpha) {
        var g = ctx.createRadialGradient(x, y, 0, x, y, r);
        g.addColorStop(0, rgba(colour, alpha)); g.addColorStop(.35, rgba(colour, alpha * .42)); g.addColorStop(1, rgba(colour, 0));
        ctx.fillStyle = g; ctx.fillRect(x - r, y - r, r * 2, r * 2);
    }

    function dimensions() { // the drawing-office marks around the plan
        var a = 1 - ease(0, .4, rise);
        if (a <= 0) { return; }
        var pen = rgba(PENCIL, .55 * a), xs = [0, 2.65, 7.05, W], ys = [0, 2.35, 4.6, D], b = view.k * .24, i, p;
        ctx.setLineDash([view.k * .16, view.k * .08, view.k * .03, view.k * .08]);
        xs.forEach(function (x) { wire([P(x, -1.0, 0), P(x, D, 0)], rgba(PENCIL, .16 * a)); }); ys.forEach(function (y) { wire([P(-1.0, y, 0), P(W, y, 0)], rgba(PENCIL, .16 * a)); });
        ctx.setLineDash([]);
        wire([P(-.15, -.62, 0), P(W + .15, -.62, 0)], pen); wire([P(-.62, -.15, 0), P(-.62, D + .15, 0)], pen);
        var tick = function (x, y) { wire([P(x - .09, y - .09, 0), P(x + .09, y + .09, 0)], rgba(PENCIL, .9 * a), view.pen * 1.5); };
        ctx.font = '500 ' + Math.max(9, b * .95) + 'px Archivo, Arial, sans-serif'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        var bubble = function (x, y, t) { p = P(x, y, 0); ctx.beginPath(); ctx.arc(p[0], p[1], b, 0, 7); ctx.strokeStyle = pen; ctx.lineWidth = view.pen; ctx.stroke(); ctx.fillStyle = rgba(PENCIL, .85 * a); ctx.fillText(t, p[0], p[1] + b * .06); };
        for (i = 0; i < 4; i++) { tick(xs[i], -.62); tick(-.62, ys[i]); bubble(xs[i], -1.24, String(i + 1)); bubble(-1.24, ys[i], 'ABCD'[i]); }
    }

    function shell() {
        var pen = line(.85), i;
        // Slab and floor
        if (rise > .02) {
            shape([P(-T, -T, -.25), P(W + T, -T, -.25), P(W + T, -T, 0), P(-T, -T, 0)], rgba(paint(M.slab, .8)), pen); shape([P(W + T, -T, -.25), P(W + T, D + T, -.25), P(W + T, D + T, 0), P(W + T, -T, 0)], rgba(paint(M.slab, .56)), pen);
        }
        shape(rect(-T, -T, W + T, D + T).map(function (p) { return P(p[0], p[1], 0); }), rgba(paint(M.floor, 1)));
        if (real > .01) { // boards
            for (i = 0; i < 28; i++) {
                var y = i * .25, tone = [0, .06, .02, .09, .03][(i * 3) % 5];
                shape(rect(0, y, W, y + .25).map(function (p) { return P(p[0], p[1], 0); }), rgba([30, 14, 4], tone * real), rgba([50, 26, 10], .28 * real), view.pen * .6);
                for (var x = (i * 1.37) % 2.1; x < W; x += 2.1) { wire([P(x, y, 0), P(x, y + .25, 0)], rgba([50, 26, 10], .35 * real), view.pen * .6); }
            }
        }
        if (real < 1) { for (i = 1; i < W; i++) { wire([P(i, 0, 0), P(i, D, 0)], rgba(PENCIL, .07 * (1 - real))); } for (i = 1; i < D; i++) { wire([P(0, i, 0), P(W, i, 0)], rgba(PENCIL, .07 * (1 - real))); } }
        shape(circle(7.35, 2.35, 1.5, 48).map(function (p) { return P(p[0], p[1], 0); }), rgba(M.rug, real * .92), line(.4)); shape(circle(7.35, 2.35, 1.36, 48).map(function (p) { return P(p[0], p[1], 0); }), null, line(.28));

        // Back wall and window wall, with what is fixed to them
        if (rise > .02) {
            shape(onBack([[0, 0], [W + T, 0], [W + T, H], [0, H]]), rgba(paint(M.wall, .95)), pen);
            shape(onBack(arch), rgba(paint(M.dark, .95)), pen, view.pen * 1.3);
            ctx.save(); path(onBack(arch)); ctx.clip();
            [.98, 1.42, 1.86, 2.26].forEach(function (z, row) {
                var half = z <= .78 ? 1.85 : Math.sqrt(Math.max(0, 1.85 * 1.85 - (z - .78) * (z - .78))) - .06;
                if (real > .01) { shape(onBack([[4.8 - half, z - .02], [4.8 + half, z - .02], [4.8 + half, z + .3], [4.8 - half, z + .3]].map(function (p) { return [clamp(p[0], 4.8 - half * .93, 4.8 + half * .93), p[1]]; })), rgba([255, 190, 105], .13 * real)); }
                for (var x = 4.8 - half + .16, n = 0; x < 4.8 + half - .2; x += .23, n++) {
                    if ((n * 5 + row * 3) % 7 === 0) { continue; }
                    var tall = [.2, .27, .16, .24][(n + row) % 4], wide = [.1, .08, .13][(n * 2 + row) % 3];
                    if (Math.abs(x + wide - 4.8) > Math.sqrt(Math.max(0, 1.7 * 1.7 - Math.pow(z + tall - .78, 2)))) { continue; }
                    shape(onBack([[x, z], [x + wide, z], [x + wide, z + tall], [x, z + tall]]), rgba(paint([M.stone, M.brass, M.green, M.rust, M.sand][(n * 3 + row) % 5], .95)), line(.4), view.pen * .7);
                }
                wire(onBack([[2.95, z], [6.65, z]]), line(.9), view.pen * 1.5);
            });
            ctx.restore();
            shape(onBack(corner(8.45, 9.55, 1.15, 2.4, false)), rgba(paint(M.stone, .98)), pen); shape(onBack(corner(8.45, 9.0, 1.15, 1.7, true)), rgba(paint(M.rust, .98)), line(.5)); shape(onBack(corner(9.0, 9.55, 1.7, 2.25, false)), rgba(paint(M.brass, .98)), line(.5));
            shape(onSide([[-T, 0], [D, 0], [D, H], [-T, H]]), rgba(paint(M.wall, .8)), pen);
            windows.forEach(function (w) {
                shape(onSide(w), rgba(paint(M.glass, 1.05)), pen, view.pen * 1.3);
                ctx.save(); path(onSide(w)); ctx.clip();
                wire(onSide([[(w[0][0] + w[1][0]) / 2, .75], [(w[0][0] + w[1][0]) / 2, 2.55]]), line(.7)); wire(onSide([[w[0][0], 1.55], [w[1][0], 1.55]]), line(.7));
                ctx.restore();
            });
        }
        // Sunlight through the windows
        if (real > .01) {
            ctx.save(); path(rect(0, 0, W, D).map(function (p) { return P(p[0], p[1], 0); })); ctx.clip(); ctx.globalCompositeOperation = 'soft-light';
            windows.forEach(function (w) { shape(w.map(function (p) { return P(p[1] * 1.55 - .4, p[0] - p[1] * .5, 0); }), rgba([255, 236, 196], .85 * real)); });
            ctx.restore();
            ctx.save(); path(rect(0, 0, W, D).map(function (p) { return P(p[0], p[1], 0); })); ctx.clip(); ctx.globalCompositeOperation = 'multiply'; ctx.fillStyle = rgba([92, 60, 40], .34 * real);
            ctx.beginPath(); things.forEach(function (s) { if (!s.leg && s.z0 < 1) { ctx.save(); shadow(s); ctx.restore(); } }); ctx.restore();
        }
    }

    function tops() { // the cut through the walls stays solid from the first drawing to the last
        var cap = PENCIL, pen = rgba([60, 44, 32], .5 * rise), low = .12;
        var bar = function (x0, y0, x1, y1, z) { solid({ base: rect(x0, y0, x1, y1), z0: 0, z1: z, mat: M.wall, cap: cap }); };
        var flat = function (x0, y0, x1, y1, z) { shape(rect(x0, y0, x1, y1).map(function (p) { return P(p[0], p[1], z); }), rgba(cap), pen); };
        flat(-T, D, W + T, D + T, H); flat(-T, -T, 0, D, H);
        if (rise > .02) { shape([P(W + T, D, 0), P(W + T, D + T, 0), P(W + T, D + T, H), P(W + T, D, H)], rgba(paint(M.wall, .6)), line(.85)); shape([P(-T, -T, 0), P(0, -T, 0), P(0, -T, H), P(-T, -T, H)], rgba(paint(M.wall, .9)), line(.85)); }
        // Windows as they read on a plan
        var a = 1 - ease(0, .5, rise);
        if (a > 0) {
            windows.forEach(function (w) {
                shape(rect(-T, w[0][0], 0, w[1][0]).map(function (p) { return P(p[0], p[1], H); }), rgba(PAPER, a), rgba(PENCIL, a)); wire([P(-T / 2, w[0][0], H), P(-T / 2, w[1][0], H)], rgba(PENCIL, a));
            });
        }
        return function () { // the two near walls are cut low, so the room stays open to the eye
            bar(W, 0, W + T, D, low); bar(0, -T, 8.3, 0, low); bar(9.5, -T, W + T, 0, low);
            if (a > 0) {
                wire([P(8.3, 0, 0), P(8.3, 1.2, 0)], rgba(PENCIL, a), view.pen * 1.8); var swing = [];
                for (var i = 0; i <= 14; i++) { swing.push(P(8.3 + Math.sin(i / 14 * Math.PI / 2) * 1.2, Math.cos(i / 14 * Math.PI / 2) * 1.2, 0)); } wire(swing, rgba(PENCIL, .6 * a));
            }
        };
    }

    function hang() {
        lamps.forEach(function (l) {
            if (rise < .05) { ctx.setLineDash([3, 3]); shape(circle(l[0], l[1], .24, 24).map(function (p) { return P(p[0], p[1], 0); }), null, rgba(PENCIL, .6)); ctx.setLineDash([]); return; }
            wire([P(l[0], l[1], l[2] + .2), P(l[0], l[1], 3.3)], rgba(PENCIL, .7 * rise));
            solid({ base: circle(l[0], l[1], .25, 24), top: circle(l[0], l[1], .07, 24), z0: l[2], z1: l[2] + .2, mat: M.brass });
        });
        if (real > .01) {
            ctx.save(); path([P(0, 0, 0), P(W, 0, 0), P(W, D, 0), P(W, D, H), P(0, D, H), P(0, 0, H)]); ctx.clip(); ctx.globalCompositeOperation = 'screen';
            lamps.forEach(function (l) { var p = P(l[0], l[1], l[2] - .05), q = P(l[0], l[1], 1.1); glow(p[0], p[1], view.k * 1.15, [255, 196, 112], .62 * real); glow(q[0], q[1], view.k * .8, [255, 186, 96], .34 * real); });
            var c = P(4.8, D, 1.4); glow(c[0], c[1], view.k * 2.6, [255, 170, 80], .26 * real); ctx.restore();
        }
    }

    function swatches(w, h) { // the materials being chosen, between the design and the build
        var a = ease(.72, 1, rise) * (1 - ease(.05, .5, real)), r = clamp(w / 46, 9, 18), rtl = document.documentElement.dir === 'rtl';
        if (a <= 0) { return; }
        [M.stone, M.brass, M.rust, M.green, M.wood].forEach(function (c, i) {
            var x = clamp(w * .05, 20, 60) + r + i * r * 2.7;
            ctx.beginPath(); ctx.arc(rtl ? x : w - x, h - clamp(w * .038, 24, 48), r, 0, 7);
            ctx.fillStyle = rgba(c, a); ctx.fill(); ctx.strokeStyle = rgba(PENCIL, a); ctx.lineWidth = 1.5; ctx.stroke();
        });
    }

    /* The room itself, in the size of the canvas it is given */
    function room(w, h, dpr) {
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0); ctx.clearRect(0, 0, w, h); ctx.lineJoin = 'round'; ctx.lineCap = 'round';
        look(); fit(w, h); view.pen = clamp(view.k / 52, .7, 1.5);
        dimensions(); shell(); var near = tops();
        things.map(function (s) { return [far(s.at[0], s.at[1]) + (s.bias || 0) - s.z0 * .06, s]; }).sort(function (a, b) { return b[0] - a[0]; }).forEach(function (o) {
            var s = o[1];
            if (s.leg && rise < .05) { return; }
            solid(s);
            if (s.slats && rise > .1) {
                for (var x = 2.75 + .14; x < 6.95; x += .14) { wire([P(x, 4.7, .06), P(x, 4.7, 1.02)], line(.42), view.pen * .7); } for (var y = 4.84; y < 5.35; y += .14) { wire([P(6.95, y, .06), P(6.95, y, 1.02)], line(.42), view.pen * .7); }
            }
            if (s.plant) { leaves(s.plant); }
        });
        near(); hang();
    }

    /* Once the room stands, only its colours change: two pictures are kept, the design and the finished room, and one fades into the other. */
    var kept = {};
    function keep(w, h, dpr) {
        var size = [w, h, dpr].join();
        if (kept.size === size) { return kept; }
        var was = [rise, real]; kept = { size: size }; rise = 1;
        [0, 1].forEach(function (finished) {
            var c = document.createElement('canvas'); c.width = canvas.width; c.height = canvas.height;
            ctx = c.getContext('2d', SOFT); real = finished; room(w, h, dpr); kept[finished] = c;
        });
        ctx = page; rise = was[0]; real = was[1];
        return kept;
    }

    function measure() {
        var w = canvas.clientWidth, h = canvas.clientHeight, dpr = Math.min(devicePixelRatio || 1, innerWidth > 1100 ? 1.5 : 2);
        if (!w || !h) { return null; }
        if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) { canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr); }
        return [w, h, dpr];
    }
    function draw(p) {
        var m = measure();
        if (!m) { return; }
        rise = ease(.1, .92, p); real = ease(1.1, 1.92, p);
        if (rise < 1) { room(m[0], m[1], m[2]); } else {
            var k = keep(m[0], m[1], m[2]);
            ctx.setTransform(1, 0, 0, 1, 0, 0); ctx.clearRect(0, 0, canvas.width, canvas.height);
            if (real < 1) { ctx.drawImage(k[0], 0, 0); }
            if (real > 0) { ctx.globalAlpha = real; ctx.drawImage(k[1], 0, 0); ctx.globalAlpha = 1; }
            ctx.setTransform(m[2], 0, 0, m[2], 0, 0);
        }
        swatches(m[0], m[1]);
    }

    /* Where the reader is: 0 at the first step, 1 at the second, 2 at the third */
    var shown = 0, aim = 0, busy = false, now = -1, last = 0;
    function where() {
        // On a phone the drawing stays above the text, so a step begins when it reaches the drawing.
        var small = innerWidth < 900, eye = small ? stage.getBoundingClientRect().bottom + 24 : innerHeight * .52;
        var c = steps.map(function (s) { var r = s.getBoundingClientRect(); return small ? r.top : r.top + r.height / 2; });
        return eye <= c[0] ? 0 : eye >= c[2] ? 2 : eye < c[1] ? (eye - c[0]) / (c[1] - c[0]) : 1 + (eye - c[1]) / (c[2] - c[1]);
    }
    function mark(i) {
        if (i === now) { return; }
        now = i; stage.dataset.step = i + 1; progress(i);
        steps.forEach(function (s, n) { s.classList.toggle('is-now', n === i); });
    }
    function tick(time) {
        // Follows the scroll closely, at the same pace on every screen's refresh rate.
        shown += (aim - shown) * (1 - Math.exp(-Math.min(50, time - (last || time - 16)) / 55)); last = time;
        if (Math.abs(aim - shown) < .002) { shown = aim; busy = false; last = 0; }
        draw(shown);
        if (busy) { requestAnimationFrame(tick); }
    }
    var onStage = true;
    function move() {
        if (!onStage) { return; }
        aim = where(); mark(Math.round(aim)); progress(aim);
        if (still) { if (shown !== now) { shown = now; draw(shown); } return; }
        if (!busy && Math.abs(aim - shown) > .002) { busy = true; requestAnimationFrame(tick); }
    }
    aim = where(); mark(Math.round(aim)); shown = still ? now : aim; draw(shown);
    // The two pictures are made while nothing else is going on, so the scroll never waits for them.
    if (!still) { (window.requestIdleCallback || function (f) { setTimeout(f, 600); })(function () { var m = measure(); if (m) { keep(m[0], m[1], m[2]); draw(shown); } }, { timeout: 4000 }); }
    addEventListener('scroll', move, { passive: true });
    addEventListener('resize', function () { move(); draw(shown); });
    // No drawing while the section is off screen; one catch-up frame when it returns.
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (list) {
            var was = onStage;
            onStage = list[0].isIntersecting;
            if (onStage && !was) { move(); }
        }, { rootMargin: '20% 0px' }).observe(stage);
    }
    progress(shown);
    if (document.fonts && document.fonts.ready) { document.fonts.ready.then(function () { draw(shown); }); }
})();
