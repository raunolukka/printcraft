/**
 * EAN-koodi skanner telefoni kaameraga (laoleht).
 * Kasutab brauseri enda BarcodeDetectorit, kui see on olemas (Android Chrome),
 * muidu ZXing WebAssembly versiooni (iPhone Safari, arvuti). Mõlemad kontrollivad kontrollnumbrit.
 */
const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e'];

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

export function eanScanner() {
    // Kaamera voog ja detektor on väljaspool Alpine'i olekut: proxy all native objektid ei tööta
    let detector = null;
    let stream = null;
    let timer = null;

    return {
        active: false,
        message: '',

        async start() {
            this.message = '';

            if (! navigator.mediaDevices?.getUserMedia) {
                this.message = 'See brauser ei luba kaamerat kasutada. Sisesta kood käsitsi.';

                return;
            }

            this.active = true;
            this.message = 'Avan kaamerat…';

            try {
                detector ??= await createDetector();
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                });

                const video = this.$refs.video;
                video.srcObject = stream;
                await video.play();

                this.message = 'Suuna punane joon üle ribakoodi.';
                this.scan();
            } catch (error) {
                this.stop();
                this.message = error?.name === 'NotAllowedError'
                    ? 'Kaamera on keelatud. Luba kaamera brauseri seadetes või sisesta kood käsitsi.'
                    : 'Kaamerat ei saanud avada. Sisesta kood käsitsi.';
            }
        },

        scan() {
            if (! this.active) {
                return;
            }

            timer = setTimeout(async () => {
                try {
                    const video = this.$refs.video;
                    if (video.readyState >= 2) {
                        const codes = await detector.detect(video);
                        const code = codes.map((c) => c.rawValue).find((value) => /^\d{8,14}$/.test(value));
                        if (code) {
                            this.found(code);

                            return;
                        }
                    }
                } catch {
                    // üks kaader ebaõnnestus, proovi järgmist
                }
                this.scan();
            }, 150);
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
