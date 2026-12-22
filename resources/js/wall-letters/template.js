/**
 * Paigaldusšabloon: tähtede piirjooned 1:1 A4 lehtedel. Lehed teibitakse
 * kokku ja seinale, tähed asetatakse piirjoonte sisse ja šabloon rebitakse
 * ära. Nii jäävad vahed ja joon täpselt samaks nagu eelvaates.
 *
 * Mõõdud millimeetrites, tükid layoutText() väljundist (y üles).
 */
import { jsPDF } from 'jspdf';

const MARGIN = 10;
const BORDER_X = 25; // ruum tähtede ees ja taga
const BORDER_Y = 10; // ruum all ja üleval

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

function rings(piece) {
    return [piece.outer, ...piece.holes];
}

/** Piirjoon jsPDF lines() kujul (suhtelised sammud), lehe koordinaatides. */
function drawRing(doc, ring, toPage) {
    if (ring.length < 3) return;
    const pts = ring.map(toPage);
    const steps = [];
    for (let i = 1; i < pts.length; i++) {
        steps.push([pts[i][0] - pts[i - 1][0], pts[i][1] - pts[i - 1][1]]);
    }
    doc.lines(steps, pts[0][0], pts[0][1], [1, 1], 'S', true);
}

function cross(doc, x, y, s = 4) {
    doc.line(x - s, y, x + s, y);
    doc.line(x, y - s, x, y + s);
}

/**
 * @param {{pieces: Array, box: object}} lay layoutText() tulemus
 * @param {{title: string, height: number, font: string}} info
 * @returns {Uint8Array} PDF
 */
export function buildTemplate(lay, { title, height, font }) {
    const box = lay.box;
    // Šablooni ala: tähed + ääris, baasjoon y = 0
    const x0 = box.x0 - BORDER_X;
    const y1 = box.y1 + BORDER_Y; // ülaserv (y üles)
    const totalW = box.w + 2 * BORDER_X;
    const totalH = box.h + 2 * BORDER_Y;

    // Püst- või rõhtpaigutus: see, kummaga tuleb vähem lehti
    const layouts = [['landscape', 297, 210], ['portrait', 210, 297]].map(([orientation, w, h]) => {
        const cols = Math.max(1, Math.ceil(totalW / (w - 2 * MARGIN)));
        const rows = Math.max(1, Math.ceil(totalH / (h - 2 * MARGIN)));

        return { orientation, w, h, cols, rows, pages: cols * rows };
    });
    const { orientation, w: PAGE_W, h: PAGE_H, cols, rows } = layouts.reduce((a, b) => (b.pages < a.pages ? b : a));
    const AREA_W = PAGE_W - 2 * MARGIN;
    const AREA_H = PAGE_H - 2 * MARGIN;

    const doc = new jsPDF({ orientation, unit: 'mm', format: 'a4' });
    doc.setProperties({ title: `Paigaldusšabloon: ${title}`, creator: 'Printcraft' });

    // 1. leht: juhend
    doc.setFont('helvetica', 'bold');
    doc.setFontSize(18);
    doc.text('Paigaldusšabloon', MARGIN, MARGIN + 8);
    doc.setFont('helvetica', 'normal');
    doc.setFontSize(11);
    const lines = [
        `Tekst: ${title}`,
        `Kiri: ${font}, suurtähe kõrgus ${(height / 10).toLocaleString('et-EE')} cm, laius kokku ${(Math.round(box.w) / 10).toLocaleString('et-EE')} cm`,
        `Lehti: ${cols * rows} (${rows} rida × ${cols} veergu), mõõtkava 1:1`,
        '',
        '1. Prindi lehed tegeliku suurusega (100 %, "Actual size"), mitte "Fit to page".',
        '2. Kontrolli igal lehel all olevat 100 mm joont joonlauaga.',
        '3. Lõika valged ääred raami joonest ära ja teibi lehed kokku tähiste järgi',
        '   (A1, A2 ... lehe ülanurgas). Nurgaristid peavad kattuma.',
        '4. Teibi šabloon seinale. Joonda punktiirjoon (tähtede alus) vesiloodiga.',
        '5. Lõika iga täht piirjoone järgi välja (terava noaga, sein jääb alles)',
        '   või tõmba piirjooned pliiatsiga läbi paberi seinale.',
        '6. Puhasta sein, kleebi teip tähe tagaküljele süvendisse, aseta täht oma kohale',
        '   ja suru 30 sekundit kõvasti. Eemalda šabloon.',
        '',
        'Teibi hoidvus kasvab 24 tunni jooksul. Väga karedale või pudenevale pinnale',
        'kasuta teibi asemel montaažiliimi.',
    ];
    doc.text(lines, MARGIN, MARGIN + 20, { lineHeightFactor: 1.45 });

    // Pisike ülevaade, kuidas lehed paiknevad
    const ovW = PAGE_W - 2 * MARGIN;
    const ovS = Math.min(ovW / totalW, 60 / totalH);
    const ovX = PAGE_W - MARGIN - totalW * ovS;
    const ovY = PAGE_H - MARGIN - totalH * ovS - 6;
    doc.setLineWidth(0.2);
    doc.setDrawColor(150);
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
            const w = Math.min(AREA_W, totalW - c * AREA_W) * ovS;
            const h = Math.min(AREA_H, totalH - r * AREA_H) * ovS;
            doc.rect(ovX + c * AREA_W * ovS, ovY + r * AREA_H * ovS, w, h);
            doc.setFontSize(7);
            doc.text(`${LETTERS[r % 26]}${c + 1}`, ovX + c * AREA_W * ovS + 1.5, ovY + r * AREA_H * ovS + 3.5);
        }
    }
    doc.setDrawColor(20);
    doc.setLineWidth(0.15);
    const ovPage = ([x, y]) => [ovX + (x - x0) * ovS, ovY + (y1 - y) * ovS];
    for (const piece of lay.pieces) {
        for (const ring of rings(piece)) drawRing(doc, ring, ovPage);
    }

    // Lehed 1:1
    for (let r = 0; r < rows; r++) {
        for (let c = 0; c < cols; c++) {
            doc.addPage('a4', orientation);
            const tileX = x0 + c * AREA_W; // šablooni vasak serv (mm, tähtede koordinaadid)
            const tileY = y1 - r * AREA_H; // ülaserv
            const toPage = ([x, y]) => [MARGIN + (x - tileX), MARGIN + (tileY - y)];

            // Baasjoon üle kogu lehe
            const baseY = MARGIN + tileY;
            if (baseY > MARGIN && baseY < PAGE_H - MARGIN) {
                doc.setLineDashPattern([3, 2], 0);
                doc.setDrawColor(90);
                doc.setLineWidth(0.3);
                doc.line(MARGIN, baseY, PAGE_W - MARGIN, baseY);
                doc.setLineDashPattern([], 0);
            }

            // Tähed, mis lehele ulatuvad
            doc.setDrawColor(0);
            doc.setLineWidth(0.35);
            for (const piece of lay.pieces) {
                const b = piece.box;
                if (b.x1 < tileX || b.x0 > tileX + AREA_W || b.y0 > tileY || b.y1 < tileY - AREA_H) continue;
                for (const ring of rings(piece)) drawRing(doc, ring, toPage);
            }

            // Ääred valgeks (jooned ei lähe raamist välja)
            doc.setFillColor(255, 255, 255);
            doc.rect(0, 0, PAGE_W, MARGIN, 'F');
            doc.rect(0, PAGE_H - MARGIN, PAGE_W, MARGIN, 'F');
            doc.rect(0, 0, MARGIN, PAGE_H, 'F');
            doc.rect(PAGE_W - MARGIN, 0, MARGIN, PAGE_H, 'F');

            // Tähtede nimed (tüki keskele, kui see on sellel lehel)
            doc.setFontSize(9);
            doc.setTextColor(120);
            for (const piece of lay.pieces) {
                const cx = (piece.box.x0 + piece.box.x1) / 2;
                const cy = (piece.box.y0 + piece.box.y1) / 2;
                const [px, py] = toPage([cx, cy]);
                if (px > MARGIN + 3 && px < PAGE_W - MARGIN - 3 && py > MARGIN + 3 && py < PAGE_H - MARGIN - 3) {
                    doc.text(piece.label, px, py, { align: 'center', baseline: 'middle' });
                }
            }
            doc.setTextColor(0);

            // Raam, nurgaristid ja tähis
            doc.setDrawColor(160);
            doc.setLineWidth(0.2);
            doc.rect(MARGIN, MARGIN, AREA_W, AREA_H);
            doc.setDrawColor(0);
            for (const [x, y] of [[MARGIN, MARGIN], [PAGE_W - MARGIN, MARGIN], [MARGIN, PAGE_H - MARGIN], [PAGE_W - MARGIN, PAGE_H - MARGIN]]) {
                cross(doc, x, y);
            }
            doc.setFontSize(9);
            const code = `${LETTERS[r % 26]}${c + 1}`;
            doc.text(`${code}  (${rows} × ${cols} lehte)   ${title}`, MARGIN, MARGIN - 4);
            if (c > 0) doc.text(`vasakul ${LETTERS[r % 26]}${c}`, MARGIN + 2, PAGE_H / 2);
            if (c < cols - 1) doc.text(`paremal ${LETTERS[r % 26]}${c + 2}`, PAGE_W - MARGIN - 2, PAGE_H / 2, { align: 'right' });
            if (r > 0) doc.text(`üleval ${LETTERS[(r - 1) % 26]}${c + 1}`, PAGE_W / 2, MARGIN + 5, { align: 'center' });
            if (r < rows - 1) doc.text(`all ${LETTERS[(r + 1) % 26]}${c + 1}`, PAGE_W / 2, PAGE_H - MARGIN - 2, { align: 'center' });

            // 100 mm kontrolljoon
            doc.setLineWidth(0.4);
            const ly = PAGE_H - MARGIN / 2;
            doc.line(PAGE_W - MARGIN - 100, ly, PAGE_W - MARGIN, ly);
            doc.line(PAGE_W - MARGIN - 100, ly - 1.5, PAGE_W - MARGIN - 100, ly + 1.5);
            doc.line(PAGE_W - MARGIN, ly - 1.5, PAGE_W - MARGIN, ly + 1.5);
            doc.setFontSize(7);
            doc.text('100 mm', PAGE_W - MARGIN - 50, ly - 1.2, { align: 'center' });
        }
    }

    return new Uint8Array(doc.output('arraybuffer'));
}
