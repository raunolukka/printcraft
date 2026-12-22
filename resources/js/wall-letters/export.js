/**
 * Võrgud 3MF-failiks (Bambu Studio, OrcaSlicer, Creality Print avavad selle).
 * Iga tükk on eraldi objekt oma nimega, juba alusele paigutatud.
 */
import { strToU8, zipSync } from 'fflate';

const esc = (s) => String(s).replace(/[<>&"']/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&apos;' }[c]));
const n = (v) => (Math.round(v * 1000) / 1000).toString();

/**
 * @param {{name: string, mesh: {vertices: number[][], triangles: number[][]}, x: number, y: number}[]} items
 * @returns {Uint8Array}
 */
export function build3mf(items, title = 'Seinatähed') {
    const objects = [];
    const build = [];

    items.forEach((item, i) => {
        const id = i + 1;
        const v = item.mesh.vertices.map((p) => `<vertex x="${n(p[0])}" y="${n(p[1])}" z="${n(p[2])}"/>`).join('');
        const t = item.mesh.triangles.map((tr) => `<triangle v1="${tr[0]}" v2="${tr[1]}" v3="${tr[2]}"/>`).join('');
        objects.push(`<object id="${id}" name="${esc(item.name)}" type="model"><mesh><vertices>${v}</vertices><triangles>${t}</triangles></mesh></object>`);
        build.push(`<item objectid="${id}" transform="1 0 0 0 1 0 0 0 1 ${n(item.x)} ${n(item.y)} 0" printable="1"/>`);
    });

    const model = '<?xml version="1.0" encoding="UTF-8"?>\n'
        + '<model unit="millimeter" xml:lang="et-EE" xmlns="http://schemas.microsoft.com/3dmanufacturing/core/2015/02">'
        + `<metadata name="Title">${esc(title)}</metadata><metadata name="Application">Printcraft</metadata>`
        + `<resources>${objects.join('')}</resources><build>${build.join('')}</build></model>`;

    const contentTypes = '<?xml version="1.0" encoding="UTF-8"?>\n'
        + '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        + '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        + '<Default Extension="model" ContentType="application/vnd.ms-package.3dmanufacturing-3dmodel+xml"/></Types>';

    const rels = '<?xml version="1.0" encoding="UTF-8"?>\n'
        + '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        + '<Relationship Target="/3D/3dmodel.model" Id="rel0" Type="http://schemas.microsoft.com/3dmanufacturing/2013/01/3dmodel"/></Relationships>';

    return zipSync({
        '[Content_Types].xml': strToU8(contentTypes),
        '_rels/.rels': strToU8(rels),
        '3D/3dmodel.model': strToU8(model),
    }, { level: 6 });
}
