'use strict';

// UC-036/UC-007: exercise the real invoice modal renderer from its canonical JS.
// No browser, SQL, SIF calls, fixtures of fiscal bytes, or hosting configuration.
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const sourcePath = path.join(__dirname, '..', 'js', 'alumnes-factura.js');
const source = fs.readFileSync(sourcePath, 'utf8');
const start = source.indexOf('function uc007RenderFacturaSif(res) {');
const end = source.indexOf('function uc005RenderRectificationPanel(view) {', start);
if (start < 0 || end <= start) {
    throw new Error('Canonical invoice modal renderer was not located');
}

const context = {
    uc007InvoiceKindHtml: () => '',
    uc007Dl: () => '',
    uc007EscapeHtml: value => String(value == null ? '' : value),
    uc005RenderRectificationPanel: () => '',
};
vm.runInNewContext(source.slice(start, end), context, {
    filename: sourcePath,
    timeout: 1000,
});
if (typeof context.uc007RenderFacturaSif !== 'function') {
    throw new Error('Canonical UC-007 renderer could not be loaded');
}

let pass = 0;
let fail = 0;
function check(name, id, state, expected) {
    try {
        const html = context.uc007RenderFacturaSif({
            invoice: { uuid_factura: '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd' },
            documents: [{ ID: id, TIPUS: 'PDF', ESTAT: state }],
        });
        const hasDownload = html.includes('uc007-sif-document-download');
        const unavailable = html.includes('No disponible');
        if (hasDownload !== expected || unavailable === expected) {
            throw new Error('Unexpected UI download action / unavailable label');
        }
        if (expected && !html.includes('data-document-id="' + String(id) + '"')) {
            throw new Error('Document ID did not roundtrip canonically');
        }
        ++pass;
        console.log('[PASS]', name);
    } catch (error) {
        ++fail;
        console.error('[FAIL]', name, error.message);
    }
}

check('READY positive ID', 1, 'READY', true);
check('ARCHIVED positive ID', '42', 'ARCHIVED', true);
check('READY lower case state', '14', 'ready', true);
check('max canonical ID', '2147483647', 'READY', true);
check('CREATED metadata is not downloadable', '42', 'CREATED', false);
check('PENDING not downloadable', '42', 'PENDING', false);
check('RETRY not downloadable', '42', 'RETRY', false);
check('ERROR not downloadable', '42', 'ERROR', false);
check('UNKNOWN status not downloadable', '42', 'UNKNOWN', false);
check('empty status not downloadable', '42', '', false);
check('leading zero ID rejected', '01', 'READY', false);
check('non-canonical ID rejected', '1abc', 'READY', false);
check('overflow ID rejected', '2147483648', 'READY', false);
check('space ID rejected', ' 1', 'READY', false);
check('decimal string ID rejected', '1.5', 'READY', false);
check('fractional number rejected', 1.5, 'READY', false);
check('zero ID rejected', 0, 'ARCHIVED', false);
check('negative ID rejected', -1, 'READY', false);
check('null ID rejected', null, 'READY', false);
check('true ID rejected', true, 'READY', false);

console.log('UC-036 invoice modal document availability:', pass, 'PASS,', fail, 'FAIL');
process.exit(fail === 0 && pass === 20 ? 0 : 1);
