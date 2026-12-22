/**
 * Seinatähtede geomeetria: tekst kirjastiili järgi tükkideks, igale tükile
 * kolmnurkvõrk prindiasendis (esikülg laual) ja tagaküljele teibi süvend.
 *
 * Kõik mõõdud millimeetrites. Font tuleb opentype.js-ist.
 */
import ClipperLib from 'clipper-lib';
import earcut from 'earcut';

const SCALE = 100; // Clipperi täisarvud: 0,01 mm

/**
 * Fondi suurtähe kõrgus fondi ühikutes: H-tähe ülaserv. Fondi tabeli väärtus
 * on mõnes fondis vale (Courgette'is 301 ühikut 1555 asemel).
 */
function capUnits(font) {
    const h = font.charToGlyph('H');
    if (h && h.index !== 0) {
        const top = h.getBoundingBox().y2;
        if (top > 0) return top;
    }
    const fromTable = font.tables.os2?.sCapHeight;

    return fromTable > 0 ? fromTable : font.unitsPerEm * 0.7;
}

/** Joonistuskäsud lamedateks kontuurideks (y üles). */
function flatten(commands, tolerance = 0.15) {
    const contours = [];
    let current = [];
    let x = 0;
    let y = 0;

    const push = (px, py) => current.push([px, -py]);
    const steps = (len) => Math.max(2, Math.min(64, Math.ceil(len / tolerance / 4)));

    for (const c of commands) {
        if (c.type === 'M') {
            if (current.length > 2) contours.push(current);
            current = [];
            x = c.x; y = c.y;
            push(x, y);
        } else if (c.type === 'L') {
            x = c.x; y = c.y;
            push(x, y);
        } else if (c.type === 'Q') {
            const n = steps(Math.hypot(c.x1 - x, c.y1 - y) + Math.hypot(c.x - c.x1, c.y - c.y1));
            for (let i = 1; i <= n; i++) {
                const t = i / n; const u = 1 - t;
                push(u * u * x + 2 * u * t * c.x1 + t * t * c.x, u * u * y + 2 * u * t * c.y1 + t * t * c.y);
            }
            x = c.x; y = c.y;
        } else if (c.type === 'C') {
            const n = steps(Math.hypot(c.x1 - x, c.y1 - y) + Math.hypot(c.x2 - c.x1, c.y2 - c.y1) + Math.hypot(c.x - c.x2, c.y - c.y2));
            for (let i = 1; i <= n; i++) {
                const t = i / n; const u = 1 - t;
                push(
                    u * u * u * x + 3 * u * u * t * c.x1 + 3 * u * t * t * c.x2 + t * t * t * c.x,
                    u * u * u * y + 3 * u * u * t * c.y1 + 3 * u * t * t * c.y2 + t * t * t * c.y,
                );
            }
            x = c.x; y = c.y;
        } else if (c.type === 'Z') {
            if (current.length > 2) contours.push(current);
            current = [];
        }
    }
    if (current.length > 2) contours.push(current);

    return contours;
}

const toInt = (contour) => contour.map(([x, y]) => ({ X: Math.round(x * SCALE), Y: Math.round(y * SCALE) }));
/** Täisarvulise kontuuri puhastus: korduvad ja täpselt ühel joonel olevad punktid välja (earcut teeb sama). */
function clean(path) {
    let pts = path.filter((p, i) => {
        const q = path[(i + path.length - 1) % path.length];
        return p.X !== q.X || p.Y !== q.Y;
    });
    let changed = true;
    while (changed && pts.length > 3) {
        changed = false;
        for (let i = 0; i < pts.length; i++) {
            const a = pts[(i + pts.length - 1) % pts.length];
            const b = pts[i];
            const c = pts[(i + 1) % pts.length];
            if ((b.X - a.X) * (c.Y - a.Y) - (c.X - a.X) * (b.Y - a.Y) === 0) {
                pts.splice(i, 1);
                changed = true;
                break;
            }
        }
    }

    return pts;
}

const toMm = (path) => clean(path).map((p) => [p.X / SCALE, p.Y / SCALE]);

/** Märgiga pindala (vastupäeva positiivne). */
export function signedArea(poly) {
    let a = 0;
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
        a += (poly[j][0] * poly[i][1]) - (poly[i][0] * poly[j][1]);
    }

    return a / 2;
}

function orient(poly, ccw) {
    return (signedArea(poly) > 0) === ccw ? poly : [...poly].reverse();
}

function pointInPolygon([x, y], poly) {
    let inside = false;
    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
        const [xi, yi] = poly[i];
        const [xj, yj] = poly[j];
        if ((yi > y) !== (yj > y) && x < ((xj - xi) * (y - yi)) / (yj - yi) + xi) {
            inside = !inside;
        }
    }

    return inside;
}

/** Clipperi PolyTree → [{outer, holes}] (saared aukude sees on eraldi tükid). */
function regionsFromTree(tree) {
    const regions = [];
    const walk = (node) => {
        for (const child of node.Childs()) {
            if (!child.IsHole()) {
                const outer = orient(toMm(child.Contour()), true);
                const holes = child.Childs().map((h) => orient(toMm(h.Contour()), false));
                regions.push({ outer, holes });
                for (const h of child.Childs()) walk(h);
            }
        }
    };
    walk(tree);

    return regions;
}

function union(intPaths) {
    const c = new ClipperLib.Clipper();
    c.StrictlySimple = true; // ei mingeid ühes punktis kokku puutuvaid servi
    c.AddPaths(intPaths, ClipperLib.PolyType.ptSubject, true);
    const tree = new ClipperLib.PolyTree();
    c.Execute(ClipperLib.ClipType.ctUnion, tree, ClipperLib.PolyFillType.pftNonZero, ClipperLib.PolyFillType.pftNonZero);

    return tree;
}

/** Kas tähe kontuurid ja tüki välisserv katavad üksteist (> 1 mm²)? */
function overlaps(contours, outer) {
    if (!contours.length) return false;
    const c = new ClipperLib.Clipper();
    c.AddPaths(contours.map(toInt), ClipperLib.PolyType.ptSubject, true);
    c.AddPath(toInt(outer), ClipperLib.PolyType.ptClip, true);
    const solution = new ClipperLib.Paths();
    c.Execute(ClipperLib.ClipType.ctIntersection, solution, ClipperLib.PolyFillType.pftNonZero, ClipperLib.PolyFillType.pftNonZero);
    const area = solution.reduce((sum, path) => sum + ClipperLib.Clipper.Area(path), 0) / (SCALE * SCALE);

    return Math.abs(area) > 1;
}

function regionArea(r) {
    return Math.abs(signedArea(r.outer)) - r.holes.reduce((s, h) => s + Math.abs(signedArea(h)), 0);
}

function bounds(points) {
    let x0 = Infinity; let y0 = Infinity; let x1 = -Infinity; let y1 = -Infinity;
    for (const [x, y] of points) {
        if (x < x0) x0 = x; if (x > x1) x1 = x;
        if (y < y0) y0 = y; if (y > y1) y1 = y;
    }

    return { x0, y0, x1, y1, w: x1 - x0, h: y1 - y0 };
}

/**
 * Tekst tükkideks. Kokku puutuvad tähed (käekiri) on üks tükk, i-täpp eraldi.
 *
 * @returns {{pieces: Array, width: number, height: number, missing: string[]}}
 */
export function layoutText(font, text, { capHeight = 150, spacing = 0, recessMargin = 2.5, minRecessArea = 40, minStroke = 0 } = {}) {
    const fontSize = capHeight * font.unitsPerEm / capUnits(font);
    const glyphs = [];
    const missing = [];
    let index = 0;
    const chars = [...text];

    font.forEachGlyph(text, 0, 0, fontSize, { kerning: true }, (glyph, gx, gy, size) => {
        const char = chars[index] ?? '';
        if (glyph.index === 0 && char.trim() !== '') missing.push(char);
        const offset = index * spacing;
        let contours = bridgeGaps(flatten(glyph.getPath(gx + offset, gy, size).commands), capHeight);
        let thickened = false;
        if (minStroke > 0 && contours.length) {
            const before = contours;
            contours = enforceMinStroke(contours, minStroke);
            thickened = contours !== before;
        }
        glyphs.push({ char, contours, thickened });
        index++;
    });

    const all = glyphs.flatMap((g) => g.contours.map(toInt));
    const regions = all.length ? regionsFromTree(union(all)) : [];

    const pieces = regions
        .map((region) => {
            const box = bounds(region.outer);
            // Mis tähtedest tükk koosneb (nimeks)
            const letters = [];
            glyphs.forEach((g) => {
                if (g.char.trim() !== '' && overlaps(g.contours, region.outer)) {
                    letters.push(g.char);
                }
            });

            return { ...region, box, area: regionArea(region), label: [...new Set(letters)].join('') || '·' };
        })
        .filter((p) => p.area > 1)
        .sort((a, b) => a.box.x0 - b.box.x0 || b.box.y1 - a.box.y1);

    // Teibi süvend: tükk seestpoolt ääre võrra väiksemaks
    for (const piece of pieces) {
        piece.recess = recessFor(piece, recessMargin, minRecessArea);
    }

    // Sama tähega tükkidele järjekorranumber (i ja i täpp)
    const seen = {};
    for (const piece of pieces) {
        seen[piece.label] = (seen[piece.label] ?? 0) + 1;
        if (seen[piece.label] > 1) piece.label += ` ${seen[piece.label]}`;
    }

    const box = bounds(pieces.flatMap((p) => p.outer));

    const thickened = [...new Set(glyphs.filter((g) => g.thickened).map((g) => g.char))];

    return { pieces, width: pieces.length ? box.w : 0, height: pieces.length ? box.h : 0, box, fontSize, missing: [...new Set(missing)], thickened };
}

/**
 * Mõnes kirjas (nt DM Serif K ja k) puudutavad tähe osad teineteist vaid
 * peaaegu: vahe on alla millimeetri. Prinditult tuleks siis kaks lahtist
 * tükki. Sellise tähe osad liidetakse (sulgemine: laiendus ja tagasi), aga
 * ainult tähe sees ja ainult siis, kui tükke jääb vähemaks. i täpp ja
 * täpitähtede märgid jäävad eraldi, sest nende vahe on palju suurem.
 */
function bridgeGaps(contours, capHeight) {
    if (contours.length < 2) return contours;
    const parts = regionsFromTree(union(contours.map(toInt))).filter((r) => regionArea(r) > 1);
    if (parts.length < 2) return contours;

    const d = Math.max(0.4, capHeight * 0.008) * SCALE;
    const merged = new ClipperLib.Paths();
    const c = new ClipperLib.Clipper();
    c.AddPaths(contours.map(toInt), ClipperLib.PolyType.ptSubject, true);
    c.Execute(ClipperLib.ClipType.ctUnion, merged, ClipperLib.PolyFillType.pftNonZero, ClipperLib.PolyFillType.pftNonZero);
    const grown = new ClipperLib.Paths();
    const out = new ClipperLib.ClipperOffset(2, 0.05 * SCALE);
    out.AddPaths(merged, ClipperLib.JoinType.jtRound, ClipperLib.EndType.etClosedPolygon);
    out.Execute(grown, d);
    const closed = new ClipperLib.Paths();
    const back = new ClipperLib.ClipperOffset(2, 0.05 * SCALE);
    back.AddPaths(grown, ClipperLib.JoinType.jtRound, ClipperLib.EndType.etClosedPolygon);
    back.Execute(closed, -d);

    const regions = regionsFromTree(union(closed)).filter((r) => regionArea(r) > 1);
    if (regions.length >= parts.length) return contours;

    return asFontContours(regions, contours);
}

/** Piirkonnad tagasi kontuurideks fondi enda keerdumissuunaga, et liit teiste tähtedega töötaks. */
function asFontContours(regions, original) {
    const largest = original.reduce((a, b) => (Math.abs(signedArea(b)) > Math.abs(signedArea(a)) ? b : a));
    const outerCcw = signedArea(largest) > 0;

    return regions.flatMap((r) => [orient(r.outer, outerCcw), ...r.holes.map((h) => orient(h, !outerCcw))]);
}

function offsetPaths(paths, delta) {
    const co = new ClipperLib.ClipperOffset(2, 0.05 * SCALE);
    co.AddPaths(paths, ClipperLib.JoinType.jtRound, ClipperLib.EndType.etClosedPolygon);
    const out = new ClipperLib.Paths();
    co.Execute(out, delta);

    return out;
}

function clip(subject, clipPaths, type) {
    const c = new ClipperLib.Clipper();
    c.AddPaths(subject, ClipperLib.PolyType.ptSubject, true);
    if (clipPaths) c.AddPaths(clipPaths, ClipperLib.PolyType.ptClip, true);
    const out = new ClipperLib.Paths();
    c.Execute(type, out, ClipperLib.PolyFillType.pftNonZero, ClipperLib.PolyFillType.pftNonZero);

    return out;
}

/**
 * Õhukesed jooned paksemaks, et prinditud täht ei murduks: jämedad jooned
 * jäävad samaks, ainult minStroke'ist kitsamad kohad (seriifkirja juuksepeen
 * joon, K haru, U parem jalg, teravad seriifid) kasvavad 0,5 mm kaupa
 * mõlemalt poolt, kuni neid enam pole. Täisnurga nurgad ei loe.
 */
function enforceMinStroke(contours, minStroke) {
    let paths = clip(contours.map(toInt), null, ClipperLib.ClipType.ctUnion);
    if (!paths.length) return contours;

    const r = (minStroke / 2) * SCALE;
    const minThinArea = minStroke * minStroke * 0.3 * SCALE * SCALE;
    const thinParts = (p) => clip(p, offsetPaths(offsetPaths(p, -r), r), ClipperLib.ClipType.ctDifference)
        .filter((t) => Math.abs(ClipperLib.Clipper.Area(t)) > minThinArea);

    let thin = thinParts(paths);
    if (!thin.length) return contours;
    for (let step = 0; step < Math.ceil(minStroke) && thin.length; step++) {
        paths = clip(paths.concat(offsetPaths(thin, 0.5 * SCALE)), null, ClipperLib.ClipType.ctUnion);
        thin = thinParts(paths);
    }

    return asFontContours(regionsFromTree(union(paths)).filter((reg) => regionArea(reg) > 1), contours);
}

function recessFor(piece, margin, minArea) {
    if (margin <= 0) return [];
    // Sisse ääre + 1 mm võrra ja tagasi 1 mm välja: kitsad kiilud ja teravad nurgad kaovad
    const inner = new ClipperLib.Paths();
    const co = new ClipperLib.ClipperOffset(2, 0.25 * SCALE);
    co.AddPaths([piece.outer, ...piece.holes].map(toInt), ClipperLib.JoinType.jtRound, ClipperLib.EndType.etClosedPolygon);
    co.Execute(inner, -(margin + 1) * SCALE);
    const back = new ClipperLib.ClipperOffset(2, 0.25 * SCALE);
    back.AddPaths(inner, ClipperLib.JoinType.jtRound, ClipperLib.EndType.etClosedPolygon);
    const out = new ClipperLib.Paths();
    back.Execute(out, 1 * SCALE);
    const tree = union(out);

    return regionsFromTree(tree).filter((r) => regionArea(r) >= minArea);
}

/** Kolmnurgad pinnale, suund järgi (üles = vastupäeva XY-s). */
function triangulate(outer, holes, z, up, out) {
    const flat = [];
    const holeIdx = [];
    const pts = [];
    for (const p of outer) { flat.push(p[0], p[1]); pts.push(p); }
    for (const h of holes) {
        holeIdx.push(pts.length);
        for (const p of h) { flat.push(p[0], p[1]); pts.push(p); }
    }
    const tri = earcut(flat, holeIdx, 2);
    const list = [];
    for (let i = 0; i < tri.length; i += 3) list.push([pts[tri[i]], pts[tri[i + 1]], pts[tri[i + 2]]]);

    // Kui kolmnurga serv läheb üle teise kontuuri tipu (ühel joonel servad), poolita see,
    // muidu jääb võrku auk („T-ristmik“)
    const sorted = [...pts].sort((p, q) => p[0] - q[0]);
    const done = [];
    while (list.length) {
        const [a, b, c] = list.pop();
        const hit = splitPoint([a, b, c], sorted);
        if (hit) {
            const [p, edge] = hit;
            if (edge === 0) list.push([a, p, c], [p, b, c]);
            else if (edge === 1) list.push([b, p, a], [p, c, a]);
            else list.push([c, p, b], [p, a, b]);
        } else {
            done.push([a, b, c]);
        }
    }

    for (let [a, b, c] of done) {
        const ccw = ((b[0] - a[0]) * (c[1] - a[1]) - (c[0] - a[0]) * (b[1] - a[1])) > 0;
        if (ccw !== up) [b, c] = [c, b];
        out.push([[a[0], a[1], z], [b[0], b[1], z], [c[0], c[1], z]]);
    }
}

/** Esimene tipp, mis asub kolmnurga serva sees (mitte otspunktis). `pts` on x järgi sorteeritud. */
function splitPoint(t, pts) {
    for (let e = 0; e < 3; e++) {
        const a = t[e];
        const b = t[(e + 1) % 3];
        const minX = Math.min(a[0], b[0]) - 1e-9; const maxX = Math.max(a[0], b[0]) + 1e-9;
        const minY = Math.min(a[1], b[1]) - 1e-9; const maxY = Math.max(a[1], b[1]) + 1e-9;
        const len2 = (b[0] - a[0]) ** 2 + (b[1] - a[1]) ** 2;
        let lo = 0; let hi = pts.length;
        while (lo < hi) { const mid = (lo + hi) >> 1; if (pts[mid][0] < minX) lo = mid + 1; else hi = mid; }
        for (let i = lo; i < pts.length && pts[i][0] <= maxX; i++) {
            const p = pts[i];
            if (p[1] < minY || p[1] > maxY) continue;
            if ((p[0] === a[0] && p[1] === a[1]) || (p[0] === b[0] && p[1] === b[1])) continue;
            const cross = (b[0] - a[0]) * (p[1] - a[1]) - (b[1] - a[1]) * (p[0] - a[0]);
            if (cross * cross <= 1e-12 * len2) return [p, e];
        }
    }

    return null;
}

/** Seinad mööda kontuuri; kontuuri suund määrab välisnormaali (flip = õõnsuse sein). */
function walls(contour, z0, z1, flip, out) {
    for (let i = 0; i < contour.length; i++) {
        const a = contour[i];
        const b = contour[(i + 1) % contour.length];
        const a0 = [a[0], a[1], z0]; const b0 = [b[0], b[1], z0];
        const a1 = [a[0], a[1], z1]; const b1 = [b[0], b[1], z1];
        if (flip) {
            out.push([a0, b1, b0], [a0, a1, b1]);
        } else {
            out.push([a0, b0, b1], [a0, b1, a1]);
        }
    }
}

/**
 * Tüki kolmnurgad prindiasendis: esikülg z=0 laual, tagakülg üleval, kiri peegeldatud,
 * et seinal oleks õigetpidi. Tagasi indekseeritud võrk.
 */
export function pieceMesh(piece, { thickness = 10, recessDepth = 0.5 } = {}) {
    const mirror = (poly) => poly.map(([x, y]) => [-x, y]);
    const outer = orient(mirror(piece.outer), true);
    const holes = piece.holes.map((h) => orient(mirror(h), false));
    const depth = Math.min(Math.max(recessDepth, 0), thickness - 1);
    const recess = depth > 0 ? piece.recess.map((r) => ({
        outer: orient(mirror(r.outer), true),
        holes: r.holes.map((h) => orient(mirror(h), false)),
    })) : [];

    const tris = [];
    const T = thickness;

    // Esikülg (laual, normaal alla)
    triangulate(outer, holes, 0, false, tris);
    // Välisseinad
    walls(outer, 0, T, false, tris);
    for (const h of holes) walls(h, 0, T, false, tris);

    if (!recess.length) {
        triangulate(outer, holes, T, true, tris);
    } else {
        // Tagakülg: tükk miinus süvendid
        const freeHoles = holes.filter((h) => !recess.some((r) => r.holes.some((rh) => pointInPolygon(h[0], rh))));
        triangulate(outer, [...freeHoles, ...recess.map((r) => orient(r.outer, false))], T, true, tris);
        // Süvendi aukude sees olevad saared (tähe sisemine ääris)
        for (const r of recess) {
            for (const rh of r.holes) {
                const inner = holes.filter((h) => pointInPolygon(h[0], rh));
                triangulate(orient(rh, true), inner, T, true, tris);
            }
        }
        // Süvendi põhi ja seinad
        for (const r of recess) {
            triangulate(r.outer, r.holes, T - depth, true, tris);
            walls(r.outer, T - depth, T, true, tris);
            for (const rh of r.holes) walls(rh, T - depth, T, true, tris);
        }
    }

    // Indekseeritud võrk, ühised tipud kokku
    const index = new Map();
    const vertices = [];
    const triangles = [];
    const key = (p) => `${p[0].toFixed(3)},${p[1].toFixed(3)},${p[2].toFixed(3)}`;
    const vid = (p) => {
        const k = key(p);
        let i = index.get(k);
        if (i === undefined) {
            i = vertices.length;
            index.set(k, i);
            vertices.push(p);
        }

        return i;
    };
    for (const [a, b, c] of tris) {
        const ia = vid(a); const ib = vid(b); const ic = vid(c);
        if (ia !== ib && ib !== ic && ia !== ic) triangles.push([ia, ib, ic]);
    }

    const recessArea = recess.reduce((s, r) => s + regionArea(r), 0);
    const volume = piece.area * T - recessArea * depth;
    const box = bounds(outer);

    return { vertices, triangles, volume, size: { x: box.w, y: box.h, z: T }, offset: { x: box.x0, y: box.y0 }, recessArea };
}

/** Tükid alusele ridadena; mis ei mahu, läheb järgmisele plaadile (paremale kõrvale). */
export function arrange(meshes, bedX, bedY, gap = 6) {
    const order = meshes.map((m, i) => i).sort((a, b) => meshes[b].size.y - meshes[a].size.y);
    const placed = new Array(meshes.length);
    let plate = 0; let x = gap; let y = gap; let rowH = 0;
    for (const i of order) {
        const { x: w, y: h } = meshes[i].size;
        if (x + w + gap > bedX && x > gap) { x = gap; y += rowH + gap; rowH = 0; }
        if (y + h + gap > bedY && y > gap) { plate++; x = gap; y = gap; rowH = 0; }
        placed[i] = { plate, x: plate * (bedX + 30) + x - meshes[i].offset.x, y: y - meshes[i].offset.y, fits: w + 2 * gap <= bedX && h + 2 * gap <= bedY };
        x += w + gap;
        rowH = Math.max(rowH, h);
    }

    return { placed, plates: plate + 1 };
}

/** SVG tee tükist (eestvaade, y alla). */
export function svgPath(piece) {
    const ring = (poly) => `M${poly.map(([x, y]) => `${x.toFixed(2)} ${(-y).toFixed(2)}`).join('L')}Z`;

    return [piece.outer, ...piece.holes].map(ring).join('');
}
