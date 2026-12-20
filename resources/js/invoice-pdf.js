/**
 * Ostuarve PDF → tekst brauseris (pdf.js). Serverisse läheb ainult tekst, PDF jääb sinu seadmesse.
 * Samal kõrgusel olevad tekstitükid pannakse üheks reaks vasakult paremale.
 */
async function pdfText(file) {
    const [pdfjs, { default: workerUrl }] = await Promise.all([
        import('pdfjs-dist'),
        import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
    ]);
    pdfjs.GlobalWorkerOptions.workerSrc = workerUrl;

    const task = pdfjs.getDocument({ data: new Uint8Array(await file.arrayBuffer()) });
    const pdf = await task.promise;
    const pages = [];

    for (let number = 1; number <= pdf.numPages; number++) {
        const content = await (await pdf.getPage(number)).getTextContent();
        const rows = [];

        for (const item of content.items) {
            if (! ('str' in item) || item.str.trim() === '') {
                continue;
            }
            const x = item.transform[4];
            const y = item.transform[5];
            let row = rows.find((r) => Math.abs(r.y - y) < 2.5);
            if (! row) {
                row = { y, items: [] };
                rows.push(row);
            }
            row.items.push({ x, str: item.str });
        }

        rows.sort((a, b) => b.y - a.y);
        pages.push(rows.map((r) => r.items.sort((a, b) => a.x - b.x).map((i) => i.str.trim()).join(' ')).join('\n'));
    }

    await task.destroy();

    return pages.join('\n');
}

export function invoiceUpload() {
    return {
        busy: false,
        dragging: false,
        error: '',

        async load(file) {
            this.error = '';
            if (! file) {
                return;
            }
            if (! /\.pdf$/i.test(file.name)) {
                this.error = 'Vali PDF-fail (Bambu Labi või Creality poe arve).';

                return;
            }

            this.busy = true;
            try {
                const text = await pdfText(file);
                await this.$wire.importInvoice(text.slice(0, 200000), file.name);
            } catch (error) {
                console.error('Arve PDF', error);
                this.error = 'PDF-i ei saanud lugeda. Proovi uuesti.';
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
