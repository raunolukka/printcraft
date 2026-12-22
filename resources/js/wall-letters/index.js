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
    if (mode === 'title') return text.toLocaleLowerCase('et-EE').replace(/(^|\s)(\S)/gu, (m, s, c) => s + c.toLocaleUpperCase('et-EE'));

    return text;
}

export function wallLetters(config) {
    return {
        text: 'Kodu',
        font: Object.keys(config.fonts)[0],
        caseMode: 'asis',
        height: 150,
        spacing: 0,
        thickness: config.thickness,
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
            this.$watch('height', (h) => {
                if (!this.priceTouched && config.prices[h] !== undefined) this.pricePerLetter = config.prices[h];
            });
            for (const key of ['text', 'font', 'caseMode', 'height', 'spacing', 'thickness', 'recess', 'printerId', 'materialId']) {
                this.$watch(key, () => this.schedule());
            }
            this.schedule(0);
        },

        get finalText() {
            return applyCase(this.text.replace(/\s+/g, ' ').trim(), this.caseMode);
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
                });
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

        async download() {
            if (!this.meshes.length) return;
            const { build3mf } = await lib();
            const data = build3mf(this.meshes, `Seinatähed ${this.finalText}`);
            const slug = this.finalText.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^A-Za-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 40) || 'tahed';
            const blob = new Blob([data], { type: 'model/3mf' });
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = `Seinatahed_${slug}_${this.height}mm.3mf`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 5000);
        },

        summary() {
            if (!this.result) return null;

            return {
                text: this.finalText,
                font: this.font,
                height: Number(this.height),
                thickness: Number(this.thickness),
                recess: this.recess,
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
