'use strict';
// Pure check of the UC-002 browser date default; no DOM/network/DB.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'js', 'alumnes-pagaments.js'), 'utf8');
const start = source.indexOf('function sifTodayLocal() {');
const end = source.indexOf('\nfunction sifCsrfToken(', start);
assert.ok(start >= 0 && end > start, 'canonical business date helper missing');
let passed = 0;
function check(name, zone, now, expected) {
    class Clock extends Date {
        constructor(...args) { super(...(args.length ? args : [now])); }
    }
    const $ = () => ({attr: () => zone});
    const date = vm.runInNewContext(source.slice(start, end) + '\nsifTodayLocal();', {Date: Clock, Intl, $});
    assert.equal(date, expected, name);
    ++passed;
}
check('Madrid after summer local midnight', 'Europe/Madrid', '2026-10-20T22:30:00Z', '2026-10-21');
check('New York is on the previous calendar day', 'America/New_York', '2026-10-20T22:30:00Z', '2026-10-20');
check('Madrid before winter local midnight', 'Europe/Madrid', '2026-12-20T22:30:00Z', '2026-12-20');
check('Madrid after winter local midnight', 'Europe/Madrid', '2026-12-20T23:30:00Z', '2026-12-21');
check('invalid server timezone fails closed', 'Not/AZone', '2026-10-20T22:30:00Z', '');
check('missing server timezone fails closed', '', '2026-10-20T22:30:00Z', '');
console.log('UC002 business timezone date: ' + passed + ' PASS / 0 FAIL');
