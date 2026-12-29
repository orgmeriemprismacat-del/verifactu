'use strict';

// UC-080: actual canonical Intranet invoice modal must only offer
// the approved fiscal PDF; no browser, network, SQL or rollout flags.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const sourceFile = path.join(__dirname, '..', 'public', 'js', 'alumnes-factura.js');
const js = fs.readFileSync(sourceFile, 'utf8');
const start = js.indexOf('function uc007RenderFacturaSif(res) {');
const end = js.indexOf('function uc005RenderRectificationPanel(view) {', start);
if (start < 0 || end <= start) throw new Error('Canonical invoice renderer missing');
const sandbox = {
    uc007InvoiceKindHtml: () => '',
    uc007Dl: () => '',
    uc007EscapeHtml: value => String(value == null ? '' : value),
    uc005RenderRectificationPanel: () => '',
};
// Load the real pure helpers used by the current renderer, not stale stubs.
for (const name of ['uc007Object','uc007DataOperacio','uc007InvoiceKinds']) {
    const at = js.indexOf('function '+name+'(');
    const next = js.indexOf('\nfunction ', at+1);
    if (at<0 || next<=at) throw new Error('Missing invoice helper: '+name);
    vm.runInNewContext(js.slice(at,next),sandbox,{filename:sourceFile,timeout:1000});
}
vm.runInNewContext(js.slice(start, end), sandbox, {filename: sourceFile, timeout: 1000});

const cases = [
    ['PDF READY numeric ID', {ID: 1, TIPUS: 'PDF', ESTAT: 'READY'}, true],
    ['PDF ARCHIVED', {ID: '42', TIPUS: 'PDF', ESTAT: 'ARCHIVED'}, true],
    ['PDF lowercase', {ID: '42', TIPUS: 'pdf', ESTAT: 'READY'}, true],
    ['PDF mixed case', {ID: '42', TIPUS: 'Pdf', ESTAT: 'ready'}, true],
    ['PDF highest canonical ID', {ID: '2147483647', TIPUS: 'PDF', ESTAT: 'READY'}, true],
    ['PDF CREATED not yet published', {ID: 1, TIPUS: 'PDF', ESTAT: 'CREATED'}, false],
    ['PDF ERROR unavailable', {ID: 1, TIPUS: 'PDF', ESTAT: 'ERROR'}, false],
    ['PDF PROCESSING unavailable', {ID: 1, TIPUS: 'PDF', ESTAT: 'PROCESSING'}, false],
    ['XML READY rejected', {ID: 1, TIPUS: 'XML', ESTAT: 'READY'}, false],
    ['QR READY rejected', {ID: 1, TIPUS: 'QR', ESTAT: 'READY'}, false],
    ['BIN READY rejected', {ID: 1, TIPUS: 'BIN', ESTAT: 'READY'}, false],
    ['empty type rejected', {ID: 1, TIPUS: '', ESTAT: 'READY'}, false],
    ['missing type rejected', {ID: 1, ESTAT: 'READY'}, false],
    ['whitespace type rejected', {ID: 1, TIPUS: ' PDF ', ESTAT: 'READY'}, false],
    ['array type rejected', {ID: 1, TIPUS: ['PDF'], ESTAT: 'READY'}, false],
    ['object type rejected', {ID: 1, TIPUS: {value: 'PDF'}, ESTAT: 'READY'}, false],
    ['leading zero ID rejected', {ID: '01', TIPUS: 'PDF', ESTAT: 'READY'}, false],
    ['overflow ID rejected', {ID: '2147483648', TIPUS: 'PDF', ESTAT: 'READY'}, false],
    ['fraction ID rejected', {ID: 1.5, TIPUS: 'PDF', ESTAT: 'READY'}, false],
    ['boolean ID rejected', {ID: true, TIPUS: 'PDF', ESTAT: 'READY'}, false],
    ['zero ID rejected', {ID: 0, TIPUS: 'PDF', ESTAT: 'ARCHIVED'}, false],
];
let pass = 0;
for (const [name, document, allow] of cases) {
    const html = sandbox.uc007RenderFacturaSif({
        invoice: {uuid_factura: '12345678-1234-4123-8123-123456789012'},
        documents: [document],
    });
    const hasAction = html.includes('uc007-sif-document-download');
    if (hasAction !== allow || html.includes('No disponible') === allow) {
        throw new Error('UC-080 modal failure: ' + name);
    }
    if (allow && !html.includes('data-document-id="' + String(document.ID) + '"')) {
        throw new Error('UC-080 lost canonical document ID: ' + name);
    }
    ++pass;
    console.log('[PASS] ' + name);
}
const client = fs.readFileSync(path.join(__dirname, '..', 'app', 'SifInternalDocumentClient.php'), 'utf8');
if (!client.includes("'Accept: application/pdf',")
    || client.includes('Accept: application/octet-stream, application/pdf, application/xml, image/png')) {
    throw new Error('Signed document client allows non-PDF recipient formats');
}
++pass;
console.log('[PASS] signed document client requests only PDF');
console.log('UC-080 PDF download modal/client:', pass, '/', cases.length + 1, 'PASS');
