'use strict';

// Assert browser asset version matches exact Git blob bytes used by this PR.
// No network, browser, database, environment or FTP operations.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const jsBytes = fs.readFileSync(path.join(__dirname, '..', 'js', 'alumnes-factura.js'));
const page = fs.readFileSync(path.join(__dirname, '..', 'alumnes-factura.php'), 'utf8');
const references = Array.from(page.matchAll(/\/js\/alumnes-factura\.js\?v=([0-9a-f]{40})/g));

if (references.length !== 1) {
    throw new Error('Expected exactly one canonical pinned invoice JS reference');
}

const expected = crypto.createHash('sha1')
    .update(Buffer.from('blob ' + jsBytes.length + '\0'))
    .update(jsBytes)
    .digest('hex');
const actual = references[0][1];

if (actual !== expected) {
    throw new Error('Invoice UI asset pin drift: expected ' + expected + ', found ' + actual);
}

console.log('[PASS] UC-036 pinned invoice JS matches exact canonical Git blob ' + expected);
