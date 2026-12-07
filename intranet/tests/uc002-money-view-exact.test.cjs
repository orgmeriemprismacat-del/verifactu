'use strict';
// Pure extraction from the canonical UC-002 browser view; no DOM or money POST.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
const start = source.indexOf('function sifMoney(value) {');
const end = source.indexOf('\nfunction sifTodayLocal(', start);
assert.ok(start >= 0 && end > start, 'canonical SIF monetary renderer missing');
const format = vm.runInNewContext(source.slice(start, end) + '\nthis.sifMoney = sifMoney; sifMoney;', {});
const cases = [
    ['0.00', '0.00 €'],
    ['100', '100.00 €'],
    ['0,5', '0.50 €'],
    [' 0042.2 ', '42.20 €'],
    ['-12.30', '-12.30 €'],
    ['1234567890123.45', '1234567890123.45 €'],
    ['2.999', '—'],
    ['1e3', '—'],
    ['NaN', '—'],
    ['Infinity', '—'],
    ['1,234.56', '—'],
    ['9007199254740993.00', '—'],
    ['', '—'],
    [null, '—'],
    [undefined, '—'],
    [0, '—'],
    [12.5, '—'],
    [['1.23'], '—'],
    [{amount:'1.23'}, '—']
];
for (const [value, expected] of cases) {
    assert.equal(format(value), expected, 'exact SIF amount: ' + String(value));
}
console.log('UC002 exact money display: ' + cases.length + ' PASS / 0 FAIL');
