/**
 * EAN-koodi skanner telefoni kaameraga (laoleht).
 * Loeb EAN/UPC koode ja Code 128 koode (EAN-number või tootja oma kood; kood kontrollitakse serveris).
 * Kasutab brauseri enda BarcodeDetectorit, kui see on olemas (Android Chrome),
 * muidu ZXing WebAssembly versiooni (iPhone Safari, arvuti). Mõlemad kontrollivad kontrollnumbrit.
 * Varuvõimalus: „Pildista kood“ teeb tavalise foto ja loeb koodi sealt.
 */
// Mõnel karbil (nt SKU-sildiga) on sama EAN-number Code 128 ribakoodina
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'];

let detectorPromise = null;

function getDetector() {
    detectorPromise ??= createDetector().catch((error) => {
        detectorPromise = null;
        throw error;
    });

    return detectorPromise;
}

async function createDetector() {
    if ('BarcodeDetector' in window) {
        try {
            const supported = await window.BarcodeDetector.getSupportedFormats();
            const formats = FORMATS.filter((format) => supported.includes(format));
            if (formats.length) {
                return new window.BarcodeDetector({ formats });
            }
        } catch {
            // proovi ZXingiga
        }
    }

    const [{ BarcodeDetector, prepareZXingModule }, { default: wasmUrl }] = await Promise.all([
        import('barcode-detector/ponyfill'),
        import('zxing-wasm/reader/zxing_reader.wasm?url'),
    ]);

    // .wasm tuleb oma serverist, mitte CDN-ist
    prepareZXingModule({
        overrides: {
            locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path),
        },
    });

    return new BarcodeDetector({ formats: FORMATS });
}

function firstCode(codes) {
    const values = codes.map((c) => String(c.rawValue ?? '').trim()).filter(Boolean);

    // EAN eelistatud; muidu tootja oma kood (nt Inslogicu 15-kohaline Code 128)
    return values.find((value) => /^\d{8,14}$/.test(value))
        ?? values.find((value) => /^[0-9A-Za-z][0-9A-Za-z\-./]{5,31}$/.test(value))
        ?? null;
}

export function eanScanner() {
    // Kaamera voog on väljaspool Alpine'i olekut: proxy all native objektid ei tööta
    let stream = null;
    let timer = null;

    return {
        active: false,
        message: '',

        init() {
            // Laadi lugeja juba ette, et skannimine algaks kohe
            getDetector().catch(() => {});
        },

        async start() {
            this.message = '';

            if (! navigator.mediaDevices?.getUserMedia) {
                this.message = 'See brauser ei luba kaamerat kasutada. Kasuta nuppu „Pildista kood“.';

                return;
            }

            this.active = true;
            const video = this.$refs.video;
            // iPhone näitab videot ainult nende seadetega (ja ainult siis, kui see on kasutaja vajutusest käivitatud)
            video.muted = true;
            video.setAttribute('muted', '');
            video.setAttribute('playsinline', '');
            video.setAttribute('autoplay', '');

            try {
                // Kaamera kohe vajutuse peale, lugeja laadimine alles pärast seda
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                });
                video.srcObject = stream;
                await video.play();
            } catch (error) {
                this.stop();
                this.message = error?.name === 'NotAllowedError'
                    ? 'Kaamera on keelatud. Luba kaamera (iPhone: Seaded → Safari → Kaamera) või kasuta nuppu „Pildista kood“.'
                    : 'Kaamerat ei saanud avada. Kasuta nuppu „Pildista kood“.';

                return;
            }

            this.message = 'Suuna punane joon üle ribakoodi.';

            try {
                await getDetector();
            } catch {
                this.stop();
                this.message = 'Koodilugejat ei saanud laadida. Kontrolli internetiühendust ja proovi uuesti.';

                return;
            }

            this.scan();
        },

        scan() {
            if (! this.active) {
                return;
            }

            timer = setTimeout(async () => {
                try {
                    const video = this.$refs.video;
                    if (video.readyState >= 2 && video.videoWidth > 0) {
                        const code = firstCode(await (await getDetector()).detect(video));
                        if (code) {
                            this.found(code);

                            return;
                        }
                    }
                } catch {
                    // üks kaader ebaõnnestus, proovi järgmist
                }
                this.scan();
            }, 200);
        },

        /** Foto ribakoodist (varuvõimalus, töötab igas telefonis). */
        async photo(file) {
            if (! file) {
                return;
            }

            this.stop();
            this.message = 'Loen koodi pildilt…';

            try {
                const image = await createImageBitmap(file);
                const code = firstCode(await (await getDetector()).detect(image));
                image.close?.();

                if (code) {
                    this.found(code);
                } else {
                    this.message = 'Pildilt ei leidnud koodi. Pildista lähemalt ja nii, et kood oleks terav ja otse.';
                }
            } catch {
                this.message = 'Pilti ei saanud lugeda. Proovi uuesti või sisesta kood käsitsi.';
            }
        },

        found(code) {
            navigator.vibrate?.(80);
            this.stop();
            this.message = '';
            this.$wire.lookup(code);
        },

        stop() {
            clearTimeout(timer);
            stream?.getTracks().forEach((track) => track.stop());
            stream = null;
            this.active = false;
            if (this.$refs.video) {
                this.$refs.video.srcObject = null;
            }
        },

        destroy() {
            this.stop();
        },
    };
}
