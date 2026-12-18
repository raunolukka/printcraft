import { threeMfImport } from './threemf.js';
import { modelSlicer } from './model-slicer.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('threeMfImport', threeMfImport);
    window.Alpine.data('modelSlicer', modelSlicer);
});
