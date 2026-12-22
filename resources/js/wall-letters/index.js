/**
 * Seinatähtede generaator (Alpine): tekst → eelvaade, mõõdud, grammid, hind ja 3MF-fail.
 * Kõik arvutused käivad brauseris, serverisse läheb ainult tellimuse rida.
 */
// Rasked teegid (fondid, kolmnurgad, ZIP) laaditakse alles sellel lehel
let libPromise = null;
function lib() {
    libPromise ??= Promise.all([
        import('opentype.js/dist/opentype.mjs'),
        import('./geometry.js'),
        import('./export.js'),
    ]).then(([opentype, geometry, exporter]) => ({ parse: opentype.parse, ...geometry, ...exporter }));

    return libPromise;
}

const fontCache = new Map();

async function loadFont(url) {
    if (!fontCache.has(url)) {
        fontCache.set(url, Promise.all([lib(), fetch(url).then((r) => {
            if (!r.ok) throw new Error('Kirja faili ei saanud laadida.');

            return r.arrayBuffer();
        })]).then(([{ parse }, buf]) => parse(buf)));
    }

    return fontCache.get(url);
}

const DENSITY = { pla: 1.24, petg: 1.27, abs: 1.04, asa: 1.07, tpu: 1.21, pc: 1.2 };

function density(type) {
    const t = String(type || '').toLowerCase();
    const key = Object.keys(DENSITY).find((k) => t.includes(k));

    return key ? DENSITY[key] : 1.25;
}

function applyCase(text, mode) {
    if (mode === 'upper') return text.toLocaleUpperCase('et-EE');
    if (mode === 'lower') return text.toLocaleLowerCase('et-EE');
    if (mode === 'first') {
        const lower = text.toLocaleLowerCase('et-EE');

        return lower.charAt(0).toLocaleUpperCase('et-EE') + lower.slice(1);
    }
    if (mode === 'title') return text.toLocaleLowerCase('et-EE').replace(/(^|\s)(\S)/gu, (m, s, c) => s + c.toLocaleUpperCase('et-EE'));

    return text;
}

export function wallLetters(config) {
    let lastLayout = null; // viimane paigutus šablooni jaoks (suur, ei pea olema reaktiivne)

    return {
        text: 'Kodu',
        font: Object.keys(config.fonts)[0],
        caseMode: 'asis',
        height: 150,
        spacing: 0,
        thickness: config.thickness,
        minStroke: config.minStroke,
        vatRate: config.vatRate,
        imagePrice: true,
        imageVat: config.vatRate > 0,
        recess: true,
        printerId: config.printers[0]?.id ?? null,
        materialId: config.materials[0]?.id ?? null,
        pricePerLetter: config.prices[150] ?? 0,
        priceTouched: false,
        busy: false,
        error: '',
        result: null,
        meshes: [],
        svg: '',
        timer: null,

        init() {
            const pre = config.prefill;
            if (pre) {
                if (pre.text) this.text = pre.text;
                if (config.fonts[pre.font]) this.font = pre.font;
                this.caseMode = pre.caseMode || 'asis';
                this.height = pre.height || this.height;
                if (config.prices[this.height] !== undefined) this.pricePerLetter = config.prices[this.height];
                if (pre.colorMatch) {
                    const re = new RegExp(pre.colorMatch, 'i');
                    const hit = config.materials.find((m) => re.test(m.name));
                    if (hit) this.materialId = hit.id;
                }
            }
            this.$watch('height', (h) => {
                if (!this.priceTouched && config.prices[h] !== undefined) this.pricePerLetter = config.prices[h];
            });
            for (const key of ['text', 'font', 'caseMode', 'height', 'spacing', 'thickness', 'minStroke', 'recess', 'printerId', 'materialId']) {
                this.$watch(key, () => this.schedule());
            }
            this.schedule(0);
        },

        get finalText() {
            return applyCase(this.text.replace(/\s+/g, ' ').trim(), this.caseMode);
        },

        get previewText() {
            return this.finalText || 'Kodu';
        },

        get letters() {
            return [...this.finalText].filter((c) => c.trim() !== '').length;
        },

        get total() {
            return Math.round(this.letters * Number(this.pricePerLetter || 0) * 100) / 100;
        },

        get printer() {
            return config.printers.find((p) => p.id === Number(this.printerId)) ?? { name: '', x: 250, y: 250 };
        },

        get material() {
            return config.materials.find((m) => m.id === Number(this.materialId)) ?? null;
        },

        schedule(wait = 400) {
            clearTimeout(this.timer);
            this.timer = setTimeout(() => this.generate(), wait);
        },

        async generate() {
            const text = this.finalText;
            this.error = '';
            if (!text) {
                this.result = null; this.svg = ''; this.meshes = [];

                return;
            }
            this.busy = true;
            await new Promise((r) => setTimeout(r, 20)); // lase „Arvutan…“ ekraanile
            try {
                const { layoutText, pieceMesh, arrange } = await lib();
                const font = await loadFont(config.fonts[this.font].url);
                const lay = layoutText(font, text, {
                    capHeight: Number(this.height),
                    spacing: Number(this.spacing) || 0,
                    recessMargin: this.recess ? config.recessMargin : 0,
                    minStroke: Math.max(0, Number(this.minStroke) || 0),
                });
                lastLayout = lay;
                const meshes = lay.pieces.map((p) => pieceMesh(p, { thickness: Number(this.thickness), recessDepth: this.recess ? config.recessDepth : 0 }));
                const { placed, plates } = arrange(meshes, this.printer.x, this.printer.y);
                const mat = this.material;
                const volume = meshes.reduce((s, m) => s + m.volume, 0) / 1000; // cm³
                const grams = volume * density(mat?.type) * config.fillFactor;

                this.meshes = meshes.map((mesh, i) => ({ name: lay.pieces[i].label, mesh, x: placed[i].x, y: placed[i].y }));
                this.result = {
                    width: lay.width,
                    height: lay.height,
                    plates,
                    grams,
                    materialCost: mat?.price ? grams / 1000 * mat.price : null,
                    missing: lay.missing,
                    thickened: lay.thickened,
                    // Printerid, mille alusele mahuvad kõik tükid (sama 6 mm ääris kui paigutusel)
                    fitPrinters: config.printers
                        .filter((pr) => meshes.every((m) => m.size.x + 12 <= pr.x && m.size.y + 12 <= pr.y))
                        .map((pr) => pr.name),
                    pieces: lay.pieces.map((p, i) => ({
                        label: p.label,
                        w: p.box.w,
                        h: p.box.h,
                        fits: placed[i].fits,
                        recess: meshes[i].recessArea > 0,
                    })),
                };
                this.svg = this.renderSvg(lay, placed, (await lib()).svgPath);
            } catch (e) {
                this.error = e?.message || 'Tähtede arvutamine ebaõnnestus.';
                this.result = null;
                lastLayout = null;
            } finally {
                this.busy = false;
            }
        },

        renderSvg(lay, placed, svgPath) {
            const pad = Math.max(lay.width, lay.height) * 0.04 + 5;
            const { x0, y1 } = lay.box;
            const vb = `${(x0 - pad).toFixed(1)} ${(-y1 - pad).toFixed(1)} ${(lay.width + 2 * pad).toFixed(1)} ${(lay.height + 2 * pad).toFixed(1)}`;
            const paths = lay.pieces.map((p, i) => `<path d="${svgPath(p)}" fill-rule="evenodd" fill="${placed[i].fits ? '#1d1b2e' : '#b91c1c'}"/>`).join('');

            return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb}" class="h-full w-full" role="img" aria-label="Tähtede eelvaade">${paths}</svg>`;
        },

        get slug() {
            return this.finalText.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40) || 'tahed';
        },

        save(data, type, name) {
            const blob = new Blob([data], { type });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = name;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 5000);
        },

        async download() {
            if (!this.meshes.length) return;
            const { build3mf } = await lib();
            this.save(build3mf(this.meshes, `Seinatähed ${this.finalText}`), 'model/3mf', `Seinatahed_${this.slug}_${this.height}mm.3mf`);
        },

        async downloadTemplate() {
            if (!lastLayout) return;
            try {
                const { buildTemplate } = await import('./template.js'); // jsPDF alles siis, kui vaja
                const pdf = buildTemplate(lastLayout, {
                    title: this.finalText,
                    height: Number(this.height),
                    font: config.fonts[this.font]?.label ?? '',
                });
                this.save(pdf, 'application/pdf', `Paigaldussabloon_${this.slug}_${this.height}mm.pdf`);
            } catch (e) {
                this.error = 'Šablooni tegemine ebaõnnestus: ' + (e?.message || e);
            }
        },

        async downloadImage() {
            if (!lastLayout) return;
            try {
                const { buildImage, colorFor } = await import('./image.js');
                const mat = this.material;
                const base = (String(mat?.type || mat?.name || '').match(/petg|pla|abs|asa/i)?.[0] || 'PETG').toUpperCase();
                const gross = this.imageVat && this.vatRate > 0 ? this.total * (1 + this.vatRate / 100) : this.total;
                const money = (v) => v.toLocaleString('et-EE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
                const cm = (mm) => (Math.round(mm / 10 * 10) / 10).toLocaleString('et-EE') + ' cm';
                const blob = await buildImage(lastLayout, {
                    color: colorFor(mat),
                    text: this.finalText,
                    details: `${config.fonts[this.font]?.label ?? ''} · kõrgus ${cm(Number(this.height))} · ${this.letters} ${this.letters === 1 ? 'täht' : 'tähte'}`,
                    details2: `${base}, paksus ${Number(this.thickness)} mm · kahepoolne teip ja paigaldusšabloon kaasas`,
                    price: this.imagePrice ? money(gross) : '',
                    priceNote: this.vatRate > 0 ? (this.imageVat ? 'hind koos käibemaksuga' : 'hind käibemaksuta') : 'tühikud tasuta, saatmine lisandub',
                    widthLabel: cm(this.result.width),
                    footer: 'Printcraft · printcraft.ee',
                    family: "'wl-montserrat', 'Helvetica Neue', Arial, sans-serif",
                    thickness: Number(this.thickness),
                });
                this.save(blob, 'image/png', `Seinatahed_${this.slug}_${this.height}mm.png`);
            } catch (e) {
                this.error = 'Pildi tegemine ebaõnnestus: ' + (e?.message || e);
            }
        },

        summary() {
            if (!this.result) return null;

            return {
                text: this.finalText,
                font: this.font,
                height: Number(this.height),
                thickness: Number(this.thickness),
                recess: this.recess,
                min_stroke: Math.max(0, Number(this.minStroke) || 0),
                letters: this.letters,
                pieces: this.result.pieces.length,
                grams: Math.round(this.result.grams),
                material_id: this.material?.id ?? null,
                material_cost: this.result.materialCost === null ? null : Math.round(this.result.materialCost * 100) / 100,
                price_per_letter: Number(this.pricePerLetter || 0),
                width: Math.round(this.result.width),
            };
        },
    };
}
