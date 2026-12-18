/**
 * Kliendi mudeli vaade ja asendi valik.
 *
 * Mudel avatakse brauseris (STL, 3MF või OBJ), seda saab pöörata ja panna mõne pinnaga
 * plaadile. Serverisse saadetakse juba pööratud mudel STL-failina ning server slice'ib
 * selle Bambu Studioga täpselt selles asendis.
 */
import { readBambuSliceData } from './threemf.js';

let threePromise = null;

/** three.js laetakse alles siis, kui mudelivaadet päriselt vaja on. */
function loadThree() {
    threePromise ??= Promise.all([
        import('three'),
        import('three/addons/controls/OrbitControls.js'),
        import('three/addons/loaders/STLLoader.js'),
        import('three/addons/loaders/3MFLoader.js'),
        import('three/addons/loaders/OBJLoader.js'),
        import('three/addons/exporters/STLExporter.js'),
    ]).then(([THREE, orbit, stl, threemf, obj, exporter]) => ({
        THREE,
        OrbitControls: orbit.OrbitControls,
        STLLoader: stl.STLLoader,
        ThreeMFLoader: threemf.ThreeMFLoader,
        OBJLoader: obj.OBJLoader,
        STLExporter: exporter.STLExporter,
    }));

    return threePromise;
}

const MODEL_COLOR = 0x6b4fa3;
const MAX_FILE = 300 * 1024 * 1024;

export function modelSlicer({ volumes = {}, stored = [] } = {}) {
    // three.js objektid hoitakse väljaspool Alpine'i, et neid ei mähitaks Proxy sisse
    let lib = null;
    let renderer = null;
    let scene = null;
    let camera = null;
    let controls = null;
    let mesh = null;
    let bed = null;
    let resizeObserver = null;
    const geometries = new Map();
    const originals = new Map();
    let nextId = 1;

    return {
        models: [],
        selected: null,
        dragging: false,
        busy: false,
        loading: false,
        error: '',
        dims: null,
        fits: true,

        async init() {
            this.$watch('$wire.printer_id', () => {
                this.buildBed();
                this.measure();
                this.render();
            });

            for (const model of stored) {
                await this.loadStored(model);
            }
        },

        destroy() {
            resizeObserver?.disconnect();
            renderer?.dispose();
        },

        get build() {
            return volumes[this.$wire.printer_id] ?? [256, 256, 256];
        },

        get hasModels() {
            return this.models.length > 0;
        },

        get needsUpload() {
            return this.models.some((m) => m.dirty);
        },

        // ---------- Vaate seadistamine ----------

        async setup() {
            if (renderer) {
                return;
            }
            lib = await loadThree();
            const { THREE, OrbitControls } = lib;
            THREE.Object3D.DEFAULT_UP.set(0, 0, 1);

            const host = this.$refs.viewport;
            renderer = new THREE.WebGLRenderer({ antialias: true });
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
            renderer.setClearColor(0xf5f5f5);
            host.appendChild(renderer.domElement);

            scene = new THREE.Scene();
            scene.add(new THREE.HemisphereLight(0xffffff, 0x8a8a8a, 2.2));
            const sun = new THREE.DirectionalLight(0xffffff, 1.6);
            sun.position.set(-300, -400, 600);
            scene.add(sun);

            camera = new THREE.PerspectiveCamera(35, 1, 1, 10000);
            camera.up.set(0, 0, 1);
            controls = new OrbitControls(camera, renderer.domElement);
            controls.enableDamping = false;
            controls.addEventListener('change', () => this.render());

            this.listenForFaceClicks(renderer.domElement);
            resizeObserver = new ResizeObserver(() => this.resize());
            resizeObserver.observe(host);

            this.buildBed();
            this.resize();
            this.frame();
        },

        buildBed() {
            if (!scene) {
                return;
            }
            const { THREE } = lib;
            if (bed) {
                scene.remove(bed);
            }
            const [x, y, z] = this.build;
            bed = new THREE.Group();

            const plate = new THREE.Mesh(
                new THREE.PlaneGeometry(x, y),
                new THREE.MeshStandardMaterial({ color: 0xe4e4e4, roughness: 0.95 }),
            );
            plate.position.z = -0.05;
            bed.add(plate);

            const lines = [];
            for (let gx = -x / 2; gx <= x / 2 + 0.01; gx += 10) {
                lines.push(gx, -y / 2, 0, gx, y / 2, 0);
            }
            for (let gy = -y / 2; gy <= y / 2 + 0.01; gy += 10) {
                lines.push(-x / 2, gy, 0, x / 2, gy, 0);
            }
            const grid = new THREE.BufferGeometry();
            grid.setAttribute('position', new THREE.Float32BufferAttribute(lines, 3));
            bed.add(new THREE.LineSegments(grid, new THREE.LineBasicMaterial({ color: 0xcfcfcf })));

            const box = new THREE.LineSegments(
                new THREE.EdgesGeometry(new THREE.BoxGeometry(x, y, z)),
                new THREE.LineBasicMaterial({ color: 0xb8b8b8 }),
            );
            box.position.z = z / 2;
            bed.add(box);

            scene.add(bed);
        },

        resize() {
            if (!renderer) {
                return;
            }
            const host = this.$refs.viewport;
            const width = host.clientWidth;
            const height = host.clientHeight;
            renderer.setSize(width, height);
            camera.aspect = width / Math.max(1, height);
            camera.updateProjectionMatrix();
            this.render();
        },

        frame() {
            if (!camera) {
                return;
            }
            const [x, y, z] = this.build;
            let height = z * 0.4;
            if (mesh) {
                mesh.geometry.computeBoundingBox();
                height = Math.max(height, mesh.geometry.boundingBox.max.z);
            }
            const size = Math.max(x, y, height);
            camera.position.set(size * 0.9, -size * 1.5, size * 1.1);
            controls.target.set(0, 0, height / 3);
            controls.update();
            this.render();
        },

        render() {
            if (renderer) {
                renderer.render(scene, camera);
            }
        },

        // ---------- Failid ----------

        drop(event) {
            this.dragging = false;
            this.addFiles(event.dataTransfer.files);
        },

        async addFiles(fileList) {
            this.error = '';
            const files = Array.from(fileList ?? []);
            if (!files.length) {
                return;
            }
            this.loading = true;
            try {
                await this.setup();
                for (const file of files) {
                    await this.addFile(file);
                }
            } catch (e) {
                this.error = e.message || 'Faili ei saanud avada.';
            } finally {
                this.loading = false;
            }
        },

        async addFile(file) {
            const name = file.name.replace(/\.(stl|3mf|obj)$/i, '');
            const ext = (file.name.split('.').pop() || '').toLowerCase();

            if (file.size > MAX_FILE) {
                throw new Error(`${file.name} on liiga suur (üle 300 MB).`);
            }

            if (ext === '3mf') {
                // Viilutatud Bambu fail: võta aeg ja kaal otse failist, slice'ida pole vaja
                try {
                    const data = await readBambuSliceData(file);
                    await this.$wire.importSlice(data.sliceInfo, data.printerModel, file.name);
                    return;
                } catch {
                    // slice'imata projekt või muu 3MF: ava mudelina
                }
            }

            let geometry;
            if (ext === 'stl') {
                geometry = new lib.STLLoader().parse(await file.arrayBuffer());
            } else if (ext === '3mf') {
                geometry = this.merge(new lib.ThreeMFLoader().parse(await file.arrayBuffer()));
            } else if (ext === 'obj') {
                geometry = this.merge(new lib.OBJLoader().parse(await file.text()));
            } else {
                throw new Error(`${file.name}: toetatud on STL, 3MF ja OBJ. STEP-faili ava Bambu Studios ja salvesta STL-ina.`);
            }

            this.addGeometry(geometry, name, 1, true);
        },

        async loadStored(model) {
            try {
                await this.setup();
                const response = await fetch(model.url, { credentials: 'same-origin' });
                if (!response.ok) {
                    throw new Error();
                }
                const geometry = new lib.STLLoader().parse(await response.arrayBuffer());
                this.addGeometry(geometry, model.name, model.copies, false);
            } catch {
                this.error = `Salvestatud mudelit „${model.name}“ ei leitud.`;
            }
        },

        /** Kõik 3MF/OBJ osad üheks geomeetriaks (ainult tipud, asend säilib). */
        merge(group) {
            const { THREE } = lib;
            group.updateMatrixWorld(true);
            const chunks = [];
            group.traverse((child) => {
                if (child.isMesh && child.geometry?.attributes?.position) {
                    let g = child.geometry.index ? child.geometry.toNonIndexed() : child.geometry.clone();
                    g.applyMatrix4(child.matrixWorld);
                    chunks.push(g.attributes.position.array);
                }
            });
            if (!chunks.length) {
                throw new Error('Failis pole ühtegi mudelit.');
            }
            const total = chunks.reduce((n, a) => n + a.length, 0);
            const positions = new Float32Array(total);
            let offset = 0;
            for (const a of chunks) {
                positions.set(a, offset);
                offset += a.length;
            }
            const geometry = new THREE.BufferGeometry();
            geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));

            return geometry;
        },

        addGeometry(geometry, name, copies, dirty) {
            if (geometry.index) {
                geometry = geometry.toNonIndexed();
            }
            geometry.deleteAttribute('normal');
            geometry.deleteAttribute('uv');
            this.placeOnBed(geometry);
            geometry.computeVertexNormals();

            const id = nextId++;
            geometries.set(id, geometry);
            originals.set(id, geometry.attributes.position.array.slice());
            this.models.push({ id, name, copies, dirty, triangles: geometry.attributes.position.count / 3 });
            this.select(this.models.length - 1);
        },

        remove(index) {
            const model = this.models[index];
            geometries.delete(model.id);
            originals.delete(model.id);
            this.models.splice(index, 1);
            this.$wire.forgetModel(index);
            this.select(this.models.length ? Math.min(index, this.models.length - 1) : null);
        },

        select(index) {
            this.selected = index;
            if (!scene) {
                return;
            }
            if (mesh) {
                scene.remove(mesh);
                mesh.material.dispose();
                mesh = null;
            }
            if (index !== null) {
                const { THREE } = lib;
                mesh = new THREE.Mesh(
                    geometries.get(this.models[index].id),
                    new THREE.MeshStandardMaterial({ color: MODEL_COLOR, roughness: 0.6, metalness: 0.05, flatShading: true }),
                );
                scene.add(mesh);
            }
            this.measure();
            this.frame();
        },

        // ---------- Asend ----------

        placeOnBed(geometry) {
            geometry.computeBoundingBox();
            const box = geometry.boundingBox;
            geometry.translate(-(box.min.x + box.max.x) / 2, -(box.min.y + box.max.y) / 2, -box.min.z);
            geometry.computeBoundingBox();
        },

        transformed() {
            const geometry = mesh.geometry;
            this.placeOnBed(geometry);
            geometry.computeVertexNormals();
            geometry.attributes.position.needsUpdate = true;
            this.models[this.selected].dirty = true;
            this.measure();
            this.frame();
        },

        rotate(axis, degrees = 90) {
            if (!mesh) {
                return;
            }
            const radians = (degrees * Math.PI) / 180;
            if (axis === 'x') mesh.geometry.rotateX(radians);
            if (axis === 'y') mesh.geometry.rotateY(radians);
            if (axis === 'z') mesh.geometry.rotateZ(radians);
            this.transformed();
        },

        resetOrientation() {
            if (!mesh) {
                return;
            }
            const id = this.models[this.selected].id;
            mesh.geometry.attributes.position.array.set(originals.get(id));
            this.transformed();
        },

        layOnFace(normal) {
            const { THREE } = lib;
            const q = new THREE.Quaternion().setFromUnitVectors(normal.clone().normalize(), new THREE.Vector3(0, 0, -1));
            mesh.geometry.applyQuaternion(q);
            this.transformed();
        },

        listenForFaceClicks(canvas) {
            let start = null;
            canvas.addEventListener('pointerdown', (e) => {
                start = { x: e.clientX, y: e.clientY };
            });
            canvas.addEventListener('pointerup', (e) => {
                if (!start || !mesh || Math.hypot(e.clientX - start.x, e.clientY - start.y) > 4) {
                    return;
                }
                const { THREE } = lib;
                const rect = canvas.getBoundingClientRect();
                const pointer = new THREE.Vector2(
                    ((e.clientX - rect.left) / rect.width) * 2 - 1,
                    -((e.clientY - rect.top) / rect.height) * 2 + 1,
                );
                const raycaster = new THREE.Raycaster();
                raycaster.setFromCamera(pointer, camera);
                const hit = raycaster.intersectObject(mesh, false)[0];
                if (hit?.face) {
                    this.layOnFace(hit.face.normal);
                }
            });
        },

        measure() {
            if (!mesh) {
                this.dims = null;
                this.fits = true;

                return;
            }
            mesh.geometry.computeBoundingBox();
            const box = mesh.geometry.boundingBox;
            const size = [box.max.x - box.min.x, box.max.y - box.min.y, box.max.z - box.min.z];
            const [bx, by, bz] = this.build;
            this.dims = size.map((v) => v.toFixed(1).replace('.', ',')).join(' × ');
            this.fits = ((size[0] <= bx && size[1] <= by) || (size[0] <= by && size[1] <= bx)) && size[2] <= bz;
        },

        // ---------- Slice'imine ----------

        async slice() {
            if (this.busy || !this.models.length) {
                return;
            }
            this.error = '';
            this.busy = true;
            try {
                const upload = this.needsUpload;
                if (upload) {
                    const exporter = new lib.STLExporter();
                    for (let i = 0; i < this.models.length; i++) {
                        const model = this.models[i];
                        const data = exporter.parse(new lib.THREE.Mesh(geometries.get(model.id)), { binary: true });
                        const file = new File([data.buffer], `${model.name}.stl`, { type: 'model/stl' });
                        await new Promise((resolve, reject) => {
                            this.$wire.upload(`uploads.${i}`, file, resolve, () => reject(new Error(`„${model.name}“ üleslaadimine ebaõnnestus. Kontrolli Herdi failisuuruse piirangut.`)));
                        });
                    }
                }

                const meta = this.models.map((m) => ({ name: m.name, copies: Math.max(1, parseInt(m.copies, 10) || 1) }));
                const ok = await this.$wire.sliceModels(meta, upload);
                if (ok) {
                    this.models.forEach((m) => (m.dirty = false));
                }
            } catch (e) {
                this.error = e.message || 'Slice\'imine ebaõnnestus.';
            } finally {
                this.busy = false;
            }
        },
    };
}
