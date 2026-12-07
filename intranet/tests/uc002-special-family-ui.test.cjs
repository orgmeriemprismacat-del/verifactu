'use strict';

// Execute only the canonical UC002 renderer with inert dependencies.
// No DOM/browser, AJAX, SIF, DB, email, fiscal or payment writes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(
    path.resolve(__dirname, '../public/js/alumnes-pagaments.js'), 'utf8'
);
new vm.Script(source, {filename: 'alumnes-pagaments.js'});

const start = source.indexOf('function renderWorkspace(');
const end = source.indexOf('function loadWorkspace(', start + 1);
assert.ok(start > 0 && end > start, 'canonical workspace renderer missing');

const render = vm.runInNewContext(
    source.slice(start, end) + ';renderWorkspace;',
    {
        sifUuidV4: () => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
        sifTodayLocal: () => '2026-10-18',
        // Renderer reads the invoice-local in-flight fence. This read-only UI
        // test has no pending command and must supply the same global helper.
        sifUc002ExistingCommand: () => null,
        sifEscape: value => String(value === null || value === undefined ? '' : value),
        sifMoney: value => String(value),
        paymentRowsHtml: () => '<p>confirmed payment history</p>',
    }
);

function htmlFor(variant, canEdit = true, complete = true) {
    let html = '';
    render({html(value) {html = value;}}, {
        ok: true,
        can_register_payment: canEdit,
        read_integrity: complete,
        invoice_before_payment: false,
        invoice: {uuid_factura: '11111111-1111-4111-8111-111111111111'},
        financial: {total: '100.00', paid: '20.00', outstanding: '80.00'},
        flow_variant: variant,
        payments: [],
        installment_enrollment_ids: [],
    });
    return html;
}

const cases = [
    ['ordinary CURS editor can submit', () => {
        const h = htmlFor('CURS');
        assert.match(h, /data-sif-can-register="true"/);
        assert.doesNotMatch(h, /sif-register-payment" disabled/);
    }],
    ['read-only CURS user cannot submit', () => {
        const h = htmlFor('CURS', false);
        assert.match(h, /data-sif-can-register="false"/);
        assert.match(h, /sif-register-payment" disabled/);
    }],
    ['incomplete CURS query cannot submit', () => {
        const h = htmlFor('CURS', true, false);
        assert.match(h, /Lectura SIF incompleta/);
        assert.match(h, /sif-register-payment" disabled/);
    }],
    ...Object.entries({
        PACK: 'UC-15',
        GRUP: 'UC-20',
        REGAL: 'UC-17',
        USOC: 'UC-13/UC-111',
        EMPRESA_RESPONSABLE: 'UC-22/UC-50',
        RECLAMACIO: 'UC-24',
    }).map(([variant, route]) => [variant + ' shows read-only special route', () => {
        const h = htmlFor(variant);
        assert.match(h, /data-sif-can-register="false"/);
        assert.match(h, /sif-register-payment" disabled/);
        assert.ok(h.includes(route), route);
        assert.match(h, /confirmed payment history/);
    }]),
    ['unknown fiscal source also fails closed', () => {
        const h = htmlFor('ANOTHER_FAMILY');
        assert.match(h, /data-sif-can-register="false"/);
        assert.match(h, /sif-register-payment" disabled/);
        assert.match(h, /revisió de font fiscal/);
    }],
    ['missing variant never silently becomes ordinary CURS', () => {
        const h = htmlFor('');
        assert.match(h, /data-sif-can-register="false"/);
        assert.match(h, /sif-register-payment" disabled/);
    }],
];

let passed = 0;
for (const [name, fn] of cases) {
    fn();
    ++passed;
    console.log('[PASS] ' + name);
}
console.log('UC002 special family UI: ' + passed + ' PASS / 0 FAIL');
