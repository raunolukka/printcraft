import { threeMfImport } from './threemf.js';
import { modelSlicer } from './model-slicer.js';
import { eanScanner } from './ean-scanner.js';
import { invoiceUpload } from './invoice-pdf.js';
import { wallLetters } from './wall-letters/index.js';
import { wallLettersPublic } from './wall-letters/public.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('threeMfImport', threeMfImport);
    window.Alpine.data('modelSlicer', modelSlicer);
    window.Alpine.data('eanScanner', eanScanner);
    window.Alpine.data('invoiceUpload', invoiceUpload);
    window.Alpine.data('wallLetters', wallLetters);
    window.Alpine.data('wallLettersPublic', wallLettersPublic);
});
