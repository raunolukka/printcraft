import { threeMfImport } from './threemf.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('threeMfImport', threeMfImport);
});
