/**
 * Eelvaate pilt kliendile (Messenger, Instagram): tähed seinal valitud
 * värviga, sügavuse ja varjuga, laiuse mõõtjoon ja all info koos hinnaga.
 *
 * Joonistab ükskõik millisele 2D canvas'ele (brauser või node-canvas testis).
 */

export const IMAGE_W = 1080;
export const IMAGE_H = 1350;

const COLOR_WORDS = [
    [/black|must|charcoal|absolute/i, '#1f1f22'],
    [/white|valge|ivory|jade/i, '#f3f2ee'],
    [/gr[ae]y|hall|silver/i, '#8c9095'],
    [/beige|cream|nature|natural|flesh|apricot/i, '#d9c6a5'],
    [/brown|pruun|peanut|wood/i, '#7a5236'],
    [/red|punane|maroon|magenta/i, '#b3262e'],
    [/orange|tangerine|mandarin/i, '#e0702a'],
    [/yellow|kollane|gold/i, '#e6b52e'],
    [/pink|roosa/i, '#e58fae'],
    [/violet|purple|lilla/i, '#6f4a9e'],
    [/blue|sinine|navy|cobalt|lake/i, '#2f5f9e'],
    [/green|roheline|lime|avocado|pine|forest/i, '#3f7d4e'],
];

/** Materjali värv: lao värvikood või nime järgi, muidu tumehall. */
export function colorFor(material) {
    const hex = String(material?.color || '').trim();
    if (/^#?[0-9a-f]{6}$/i.test(hex)) return hex.startsWith('#') ? hex : `#${hex}`;
    const name = String(material?.name || '');
    const hit = COLOR_WORDS.find(([re]) => re.test(name));

    return hit ? hit[1] : '#2b2b30';
}

function rgb(hex) {
    const n = parseInt(hex.slice(1), 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function shade(hex, f) {
    const [r, g, b] = rgb(hex).map((v) => Math.max(0, Math.min(255, Math.round(f < 0 ? v * (1 + f) : v + (255 - v) * f))));

    return `rgb(${r}, ${g}, ${b})`;
}

function luminance(hex) {
    const [r, g, b] = rgb(hex).map((v) => v / 255);

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** Korduv pseudojuhuslik müra, et sein ei oleks plastiliselt sile. */
function noise(ctx, x, y, w, h, alpha) {
    let seed = 7;
    const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
    for (let i = 0; i < 9000; i++) {
        ctx.fillStyle = rnd() > 0.5 ? `rgba(255,255,255,${alpha})` : `rgba(0,0,0,${alpha})`;
        ctx.fillRect(x + rnd() * w, y + rnd() * h, 1.6, 1.6);
    }
}

function tracePieces(ctx, pieces, toPx) {
    ctx.beginPath();
    for (const piece of pieces) {
        for (const ring of [piece.outer, ...piece.holes]) {
            ring.forEach((pt, i) => {
                const [px, py] = toPx(pt);
                if (i === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
            });
            ctx.closePath();
        }
    }
}

/**
 * @param {CanvasRenderingContext2D} ctx IMAGE_W × IMAGE_H
 * @param {{pieces: Array, box: object}} lay layoutText() tulemus
 * @param {{color: string, text: string, details: string, price: string, priceNote: string, footer: string, family: string, thickness: number}} o
 */
export function drawMockup(ctx, lay, o) {
    const W = IMAGE_W;
    const H = IMAGE_H;
    const panelH = 290;
    const wallH = H - panelH;
    const light = luminance(o.color) > 0.8; // ainult valged ja väga heledad tähed tumedale seinale

    // Sein
    const wall = ctx.createLinearGradient(0, 0, 0, wallH);
    if (light) {
        wall.addColorStop(0, '#77808a');
        wall.addColorStop(1, '#5d656e');
    } else {
        wall.addColorStop(0, '#f2f1ee');
        wall.addColorStop(1, '#e1dfda');
    }
    ctx.fillStyle = wall;
    ctx.fillRect(0, 0, W, wallH);
    const glow = ctx.createRadialGradient(W * 0.2, -wallH * 0.1, 50, W * 0.2, -wallH * 0.1, wallH * 1.2);
    glow.addColorStop(0, 'rgba(255,255,255,0.28)');
    glow.addColorStop(1, 'rgba(255,255,255,0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, W, wallH);
    noise(ctx, 0, 0, W, wallH, light ? 0.035 : 0.025);

    // Tähtede mõõtkava: mahutame ala sisse, aga alla 1 px/mm ei lähe (väikesed sõnad ei veni)
    const box = lay.box;
    const areaW = W - 2 * 90;
    const areaH = wallH - 2 * 150;
    const s = Math.min(areaW / box.w, areaH / box.h);
    const ox = (W - box.w * s) / 2 - box.x0 * s;
    const oy = (wallH - 60) / 2 + (box.y1 + box.y0) / 2 * s;
    const toPx = ([x, y]) => [ox + x * s, oy - y * s];

    // Sügavus (tähe paksus) ja vari seinal
    const depth = Math.max(3, Math.min(16, (o.thickness || 10) * s * 0.35));
    ctx.save();
    ctx.shadowColor = 'rgba(0,0,0,0.30)';
    ctx.shadowBlur = Math.max(12, depth * 3);
    ctx.shadowOffsetX = depth * 0.9;
    ctx.shadowOffsetY = depth * 1.6;
    ctx.fillStyle = shade(o.color, light ? -0.35 : -0.45);
    ctx.translate(depth * 0.5, depth * 0.8);
    tracePieces(ctx, lay.pieces, toPx);
    ctx.fill('evenodd');
    ctx.restore();
    const steps = Math.ceil(depth);
    for (let i = steps; i > 0; i--) {
        ctx.save();
        ctx.translate((depth * 0.5 * i) / steps, (depth * 0.8 * i) / steps);
        ctx.fillStyle = shade(o.color, (light ? -0.25 : -0.35) * (i / steps) - 0.05);
        tracePieces(ctx, lay.pieces, toPx);
        ctx.fill('evenodd');
        ctx.restore();
    }
    // Esikülg
    const face = ctx.createLinearGradient(0, oy - box.y1 * s, 0, oy - box.y0 * s);
    face.addColorStop(0, shade(o.color, light ? 0 : 0.08));
    face.addColorStop(1, shade(o.color, light ? -0.06 : -0.04));
    ctx.fillStyle = face;
    tracePieces(ctx, lay.pieces, toPx);
    ctx.fill('evenodd');

    // Laiuse mõõtjoon
    const ink = light ? 'rgba(255,255,255,0.85)' : 'rgba(40,40,45,0.75)';
    const [lx0] = toPx([box.x0, 0]);
    const [lx1] = toPx([box.x1, 0]);
    const ly = Math.min(wallH - 50, oy - box.y0 * s + depth + 55);
    ctx.strokeStyle = ink;
    ctx.fillStyle = ink;
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(lx0, ly); ctx.lineTo(lx1, ly);
    ctx.moveTo(lx0, ly - 10); ctx.lineTo(lx0, ly + 10);
    ctx.moveTo(lx1, ly - 10); ctx.lineTo(lx1, ly + 10);
    ctx.stroke();
    ctx.font = `600 26px ${o.family}`;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    const label = o.widthLabel;
    const tw = ctx.measureText(label).width + 24;
    ctx.fillStyle = light ? '#66707a' : '#e8e6e1';
    ctx.fillRect((lx0 + lx1) / 2 - tw / 2, ly - 18, tw, 36);
    ctx.fillStyle = ink;
    ctx.fillText(label, (lx0 + lx1) / 2, ly + 1);

    // Infopaneel
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, wallH, W, panelH);
    ctx.fillStyle = 'rgba(0,0,0,0.08)';
    ctx.fillRect(0, wallH, W, 2);

    const pad = 70;
    ctx.textAlign = 'left';
    ctx.textBaseline = 'alphabetic';
    ctx.fillStyle = '#111114';
    ctx.font = `700 46px ${o.family}`;
    ctx.fillText(fit(ctx, `„${o.text}“`, W - 2 * pad - 300), pad, wallH + 92);
    ctx.fillStyle = '#5c5f66';
    ctx.font = `400 27px ${o.family}`;
    ctx.fillText(fit(ctx, o.details, W - 2 * pad - 300), pad, wallH + 140);
    ctx.fillText(fit(ctx, o.details2 || '', W - 2 * pad), pad, wallH + 180);

    if (o.price) {
        ctx.textAlign = 'right';
        ctx.fillStyle = '#111114';
        ctx.font = `700 56px ${o.family}`;
        ctx.fillText(o.price, W - pad, wallH + 98);
        ctx.fillStyle = '#5c5f66';
        ctx.font = `400 24px ${o.family}`;
        ctx.fillText(o.priceNote || '', W - pad, wallH + 136);
    }

    ctx.textAlign = 'left';
    ctx.fillStyle = '#8a8d93';
    ctx.font = `400 22px ${o.family}`;
    ctx.fillText(o.footer || '', pad, H - 42);
    ctx.textAlign = 'right';
    ctx.fillText('Eelvaade, värvitoon võib ekraanil erineda', W - pad, H - 42);
}

function fit(ctx, text, maxW) {
    if (ctx.measureText(text).width <= maxW) return text;
    let t = text;
    while (t.length > 1 && ctx.measureText(`${t}…`).width > maxW) t = t.slice(0, -1);

    return `${t}…`;
}

/** Brauseris: PNG Blob. */
export async function buildImage(lay, options) {
    const canvas = document.createElement('canvas');
    canvas.width = IMAGE_W;
    canvas.height = IMAGE_H;
    try {
        await document.fonts.load(`700 46px ${options.family}`);
        await document.fonts.load(`400 27px ${options.family}`);
    } catch {
        // Font ei laadinud: joonistame süsteemi kirjaga
    }
    drawMockup(canvas.getContext('2d'), lay, options);

    return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('Pilti ei saanud teha.'))), 'image/png'));
}
