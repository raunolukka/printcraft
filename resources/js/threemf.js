/**
 * Bambu Studio 3MF-faili lugemine brauseris.
 *
 * Viilutatud 3MF võib olla sadu megabaite (sees on iga plaadi G-kood), seega
 * faili serverisse ei laadita. Brauser loeb ZIP-i sisukorrast ainult vajalikud
 * väikesed failid ja saadab serverisse nende teksti.
 */

const EOCD = 0x06054b50;
const ZIP64_LOCATOR = 0x07064b50;
const CENTRAL_FILE = 0x02014b50;
const MAX = 0xffffffff;

async function view(file, start, end) {
    return new DataView(await file.slice(start, end).arrayBuffer());
}

/**
 * Loeb ZIP-failist nimetatud kirjed tekstina.
 *
 * @param {Blob} file
 * @param {string[]} names
 * @returns {Promise<Record<string, string>>}
 */
export async function readZipEntries(file, names) {
    const size = file.size;
    const tailStart = Math.max(0, size - 65557);
    const tail = await view(file, tailStart, size);

    let eocd = -1;
    for (let i = tail.byteLength - 22; i >= 0; i--) {
        if (tail.getUint32(i, true) === EOCD) {
            eocd = i;
            break;
        }
    }
    if (eocd < 0) {
        throw new Error('See ei ole 3MF-fail.');
    }

    let entries = tail.getUint16(eocd + 10, true);
    let cdSize = tail.getUint32(eocd + 12, true);
    let cdOffset = tail.getUint32(eocd + 16, true);

    if (cdOffset === MAX || cdSize === MAX || entries === 0xffff) {
        const locator = eocd - 20;
        if (locator < 0 || tail.getUint32(locator, true) !== ZIP64_LOCATOR) {
            throw new Error('3MF-faili sisukorda ei õnnestunud lugeda.');
        }
        const zip64Offset = Number(tail.getBigUint64(locator + 8, true));
        const zip64 = await view(file, zip64Offset, zip64Offset + 56);
        cdSize = Number(zip64.getBigUint64(40, true));
        cdOffset = Number(zip64.getBigUint64(48, true));
    }

    const cd = await view(file, cdOffset, cdOffset + cdSize);
    const decoder = new TextDecoder();
    const result = {};
    let p = 0;

    while (p + 46 <= cd.byteLength && cd.getUint32(p, true) === CENTRAL_FILE) {
        const method = cd.getUint16(p + 10, true);
        let compressedSize = cd.getUint32(p + 20, true);
        let uncompressedSize = cd.getUint32(p + 24, true);
        const nameLength = cd.getUint16(p + 28, true);
        const extraLength = cd.getUint16(p + 30, true);
        const commentLength = cd.getUint16(p + 32, true);
        let localOffset = cd.getUint32(p + 42, true);
        const name = decoder.decode(new Uint8Array(cd.buffer, cd.byteOffset + p + 46, nameLength));

        if (compressedSize === MAX || uncompressedSize === MAX || localOffset === MAX) {
            let e = p + 46 + nameLength;
            const end = e + extraLength;
            while (e + 4 <= end) {
                const id = cd.getUint16(e, true);
                const len = cd.getUint16(e + 2, true);
                if (id === 0x0001) {
                    let q = e + 4;
                    if (uncompressedSize === MAX) { uncompressedSize = Number(cd.getBigUint64(q, true)); q += 8; }
                    if (compressedSize === MAX) { compressedSize = Number(cd.getBigUint64(q, true)); q += 8; }
                    if (localOffset === MAX) { localOffset = Number(cd.getBigUint64(q, true)); q += 8; }
                }
                e += 4 + len;
            }
        }

        if (names.includes(name)) {
            const local = await view(file, localOffset, localOffset + 30);
            const dataStart = localOffset + 30 + local.getUint16(26, true) + local.getUint16(28, true);
            const data = file.slice(dataStart, dataStart + compressedSize);

            if (method === 0) {
                result[name] = await data.text();
            } else if (method === 8) {
                const stream = data.stream().pipeThrough(new DecompressionStream('deflate-raw'));
                result[name] = await new Response(stream).text();
            } else {
                throw new Error('3MF-faili pakkimisviisi ei toetata.');
            }
        }

        p += 46 + nameLength + extraLength + commentLength;
    }

    return result;
}

/**
 * Loeb Bambu Studio 3MF-ist viilutamise andmed ja printeri mudeli.
 *
 * @param {Blob} file
 * @returns {Promise<{sliceInfo: string, printerModel: string|null}>}
 */
export async function readBambuSliceData(file) {
    const entries = await readZipEntries(file, ['Metadata/slice_info.config', 'Metadata/project_settings.config']);
    const sliceInfo = entries['Metadata/slice_info.config'];

    if (!sliceInfo || !sliceInfo.includes('key="prediction"')) {
        throw new Error('Failis pole viilutamise andmeid. Vajuta Bambu Studios „Slice plate“ (või „Slice all“) ja salvesta projekt uuesti.');
    }

    let printerModel = null;
    try {
        const settings = JSON.parse(entries['Metadata/project_settings.config'] ?? '{}');
        printerModel = typeof settings.printer_model === 'string' ? settings.printer_model : null;
    } catch (e) {
        printerModel = null;
    }

    return { sliceInfo, printerModel };
}

/**
 * Alpine'i komponent kalkulaatori faili kasti jaoks.
 */
export function threeMfImport() {
    return {
        busy: false,
        dragging: false,
        error: null,

        async load(file) {
            if (!file) {
                return;
            }
            this.error = null;

            if (!file.name.toLowerCase().endsWith('.3mf')) {
                this.error = 'Vali Bambu Studios salvestatud .3mf fail.';
                return;
            }
            if (typeof DecompressionStream === 'undefined') {
                this.error = 'See brauser ei oska 3MF-faili lugeda. Kasuta Chrome’i või Edge’i, või sisesta andmed käsitsi.';
                return;
            }

            this.busy = true;
            try {
                const data = await readBambuSliceData(file);
                await this.$wire.importSlice(data.sliceInfo, data.printerModel, file.name);
            } catch (e) {
                this.error = e.message || 'Faili lugemine ebaõnnestus.';
            } finally {
                this.busy = false;
            }
        },

        drop(event) {
            this.dragging = false;
            this.load(event.dataTransfer.files[0]);
        },
    };
}
