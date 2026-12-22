/**
 * Avalik seinatähtede päringuvorm (Alpine): kliendi tekst valitud kirjas ja
 * värvis, ligikaudne laius ja hind. Kerge: kasutab brauseri enda kirjade
 * joonistamist, mitte opentype'i ega 3D arvutust.
 */
function applyCase(text, mode) {
    const t = String(text || '').replace(/\s+/g, ' ').trim();
    if (mode === 'upper') return t.toLocaleUpperCase('et-EE');
    if (mode === 'lower') return t.toLocaleLowerCase('et-EE');
    if (mode === 'first') {
        const lower = t.toLocaleLowerCase('et-EE');

        return lower.charAt(0).toLocaleUpperCase('et-EE') + lower.slice(1);
    }
    if (mode === 'title') return t.toLocaleLowerCase('et-EE').replace(/(^|\s)(\S)/gu, (m, s, c) => s + c.toLocaleUpperCase('et-EE'));

    return t;
}

function darker(hex, f) {
    const n = parseInt(hex.slice(1), 16);
    const c = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((v) => Math.round(v * (1 - f)));

    return `rgb(${c.join(',')})`;
}

const measureCanvas = typeof document !== 'undefined' ? document.createElement('canvas') : null;

export function wallLettersPublic(cfg) {
    return {
        fontSize: 96,
        widthCm: null,

        init() {
            for (const key of ['text', 'font', 'case_mode', 'height']) {
                this.$watch(`$wire.${key}`, () => this.measure());
            }
            this.$nextTick(() => this.measure());
            window.addEventListener('resize', () => this.measure());
        },

        get finalText() {
            return applyCase(this.$wire.text, this.$wire.case_mode);
        },

        get shown() {
            return this.finalText || 'Kodu';
        },

        get letters() {
            return [...this.finalText].filter((c) => c.trim() !== '').length;
        },

        get perLetter() {
            return cfg.prices[this.$wire.height] ?? 0;
        },

        get total() {
            return Math.round(this.letters * this.perLetter * 100) / 100;
        },

        money(v) {
            return v.toLocaleString('et-EE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €';
        },

        get colorHex() {
            return cfg.colors[this.$wire.color]?.hex ?? '#1f1f22';
        },

        get light() {
            const n = parseInt(this.colorHex.slice(1), 16);

            return (0.2126 * ((n >> 16) & 255) + 0.7152 * ((n >> 8) & 255) + 0.0722 * (n & 255)) / 255 > 0.8;
        },

        /** Tähe sügavus ja vari CSS-iga: paar nihutatud tumedamat kihti + pehme vari. */
        get letterStyle() {
            const d = Math.max(2, Math.round(this.fontSize / 28));
            const side = darker(this.colorHex, this.light ? 0.22 : 0.4);
            const layers = [];
            for (let i = 1; i <= d; i++) layers.push(`${i * 0.6}px ${i}px 0 ${side}`);
            layers.push(`${d * 1.5}px ${d * 2.6}px ${d * 3}px rgba(0,0,0,0.28)`);

            return `font-family: 'wl-${this.$wire.font}', sans-serif; font-size: ${this.fontSize}px; color: ${this.colorHex}; text-shadow: ${layers.join(', ')};`;
        },

        async measure() {
            const family = `'wl-${this.$wire.font}'`;
            try {
                await document.fonts.load(`100px ${family}`, this.shown);
            } catch {
                // kiri pole veel laadinud: mõõdame varukirjaga
            }
            const ctx = measureCanvas.getContext('2d');
            ctx.font = `100px ${family}, sans-serif`;
            const width = ctx.measureText(this.shown).width;
            const cap = ctx.measureText('H').actualBoundingBoxAscent || 70;
            const stage = this.$refs.stage?.clientWidth || 600;
            this.fontSize = Math.max(28, Math.min(150, (stage * 0.86 * 100) / Math.max(width, 1)));
            this.widthCm = this.finalText ? Math.round((width / cap) * this.$wire.height / 10) : null;
        },
    };
}
