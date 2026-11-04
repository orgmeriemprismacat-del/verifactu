'use strict';

// Inert UI test: compile and call only workspace functions, never the AJAX
// bootstrap. No browser, DOM, network, SIF database or payment mutation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../public/js/alumnes-pagaments.js'), 'utf8');
new vm.Script(source, {filename: 'alumnes-pagaments.js'});

function functionSource(name, following) {
    const start = source.indexOf('function ' + name + '(');
    const end = source.indexOf('function ' + following + '(', start + 10);
    assert.ok(start >= 0 && end > start, 'missing workspace function ' + name);
    return source.slice(start, end);
}
const sandbox = {
    sifUuidV4: () => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    sifTodayLocal: () => '2026-10-16',
    sifUc002ExistingCommand: () => null,
    sifCsrfToken: () => 'fixed-test-csrf',
    sifUc002TrackInFlight: () => true,
    sifUc002ClearKnown: () => {},
    sifUc002MarkUnknown: () => {},
    sifEscape: value => String(value),
    sifMoney: value => String(value),
    paymentRowsHtml: () => '<p>history</p>',
};
// Evaluate the same receipt/response rules as the actual browser, not
// a permissive local substitute for a typed SIF acknowledgement.
sandbox.sifUc002HasConfirmedPaymentAck = vm.runInNewContext(
    functionSource('sifUc002HasConfirmedPaymentAck', 'sifUc002HoldUnknownPayment') + '; sifUc002HasConfirmedPaymentAck;'
);
sandbox.sifUc002DefinitiveNoMutation = vm.runInNewContext(
    functionSource('sifUc002DefinitiveNoMutation', 'sifUc002RequiresReconciliation') + '; sifUc002DefinitiveNoMutation;'
);
sandbox.sifUc002HoldUnknownPayment = vm.runInNewContext(
    functionSource('sifUc002HoldUnknownPayment', 'registerWorkspacePayment') + '; sifUc002HoldUnknownPayment;', sandbox
);
const render = vm.runInNewContext(
    functionSource('renderWorkspace', 'loadWorkspace') + '; renderWorkspace;', sandbox
);
const fixture = {
    ok: true,
    can_register_payment: true,
    invoice: {uuid_factura: '11111111-1111-4111-8111-111111111111'},
    financial: {total: '100.00', paid: '0.00', outstanding: '100.00'},
    payments: [],
    flow_variant: 'CURS',
    installment_enrollment_ids: [10],
};
function renderHtml(view) {
    let html = '';
    render({html(value) {html = value;}}, view);
    return html;
}
let passed = 0;
function check(label, fn) {
    fn();
    ++passed;
    console.log('PASS ' + label);
}
const paymentRows = vm.runInNewContext(
    functionSource('paymentRowsHtml', 'renderWorkspace') + '; paymentRowsHtml;', sandbox
);
const confirmedManual = {
    UUID_PAYMENT: '11111111-1111-4111-8111-111111111111',
    ESTAT: 'CONFIRMED', TIPUS_MOVIMENT: 'CHARGE',
    SOURCE_CHANNEL: 'INTRANET', METODE: 'TRANSFERENCIA',
    TIPUS_ASSIGNACIO: 'INVOICE_PAYMENT', IMPORT_ASSIGNAT: '10.00'
};
check('confirmed manual receipt has separate notice action for authorized editor', () => {
    const html = paymentRows([confirmedManual], true, '22222222-2222-4222-8222-222222222222');
    assert.match(html, /sif-manual-receipt-notice/);
    assert.match(html, /data-payment="11111111-1111-4111-8111-111111111111"/);
    assert.match(html, /data-invoice="22222222-2222-4222-8222-222222222222"/);
});
check('UC023 confirmed manual installment offers distinct explicit notice action', () => {
    const installment = {...confirmedManual, TIPUS_ASSIGNACIO: 'INSTALLMENT_PAYMENT'};
    const html = paymentRows([installment], true, '22222222-2222-4222-8222-222222222222');
    assert.match(html, /sif-manual-receipt-notice/);
    assert.match(html, /Preparar avís de fracció/);
    assert.doesNotMatch(html, /Preparar avís de rebut/);
});
check('UC023 unpaid or unsupported installment never exposes notice action', () => {
    const bad = [
        {...confirmedManual, TIPUS_ASSIGNACIO: 'INSTALLMENT_PAYMENT', ESTAT: 'PENDING'},
        {...confirmedManual, TIPUS_ASSIGNACIO: 'INSTALLMENT_PAYMENT', METODE: 'REDSYS'},
        {...confirmedManual, TIPUS_ASSIGNACIO: 'INSTALLMENT_PAYMENT', TIPUS_MOVIMENT: 'REFUND'},
    ];
    assert.doesNotMatch(paymentRows(bad, true, '22222222-2222-4222-8222-222222222222'), /sif-manual-receipt-notice/);
    assert.doesNotMatch(paymentRows([{...confirmedManual, TIPUS_ASSIGNACIO: 'INSTALLMENT_PAYMENT'}], false,
        '22222222-2222-4222-8222-222222222222'), /sif-manual-receipt-notice/);
});
check('UC023 historical confirmed receipt with unresolved fund ownership is surfaced for review', () => {
    assert.match(source, /fund_attribution_status === 'REVIEW_REQUIRED'/);
    assert.match(source, /no torneu a registrar aquest cobrament/);
});
check('read only user never sees a notice mutation action', () => {
    const html = paymentRows([confirmedManual], false, '22222222-2222-4222-8222-222222222222');
    assert.doesNotMatch(html, /sif-manual-receipt-notice/);
});
check('unconfirmed and redsys receipts cannot request manual notices', () => {
    const bad = [
        {...confirmedManual, ESTAT: 'PENDING'},
        {...confirmedManual, SOURCE_CHANNEL: 'REDSYS'},
        {...confirmedManual, TIPUS_MOVIMENT: 'REFUND'},
        {...confirmedManual, TIPUS_ASSIGNACIO: 'CLAIM_PAYMENT'},
    ];
    const html = paymentRows(bad, true, '22222222-2222-4222-8222-222222222222');
    assert.doesNotMatch(html, /sif-manual-receipt-notice/);
});

check('trusted SIF view renders enabled form', () => {
    const html = renderHtml({...fixture, read_integrity: true});
    assert.match(html, /data-sif-read-integrity="true"/);
    assert.doesNotMatch(html, /sif-register-payment" disabled/);
    assert.doesNotMatch(html, /Lectura SIF incompleta/);
});
check('untrusted view shows warning and disables submit', () => {
    const html = renderHtml({...fixture, read_integrity: false});
    assert.match(html, /Lectura SIF incompleta/);
    assert.match(html, /data-sif-read-integrity="false"/);
    assert.match(html, /sif-register-payment" disabled/);
});
check('missing integrity flag also disables submit', () => {
    const html = renderHtml(fixture);
    assert.match(html, /data-sif-read-integrity="false"/);
    assert.match(html, /sif-register-payment" disabled/);
});
check('reader sees history but cannot register', () => {
    const html = renderHtml({...fixture, read_integrity: true, can_register_payment: false});
    assert.match(html, /data-sif-can-register="false"/);
    assert.match(html, /sif-register-payment" disabled/);
    assert.match(html, /history/);
});
check('untrusted payment never sends any AJAX', () => {
    let alertText = '';
    let ajaxCalls = 0;
    const stub = {
        ...sandbox,
        sifShowError: message => {alertText = message;},
        sifAjaxJson: () => {++ajaxCalls; throw Error('Unexpected network call');},
        $: {Deferred: () => ({reject() {return {promise() {return {rejected: true};}};}})},
    };
    const register = vm.runInNewContext(
        functionSource('registerWorkspacePayment', 'renderReconciliation')
            + '; registerWorkspacePayment;', stub
    );
    const result = register({data: () => false, attr: key => key === 'data-sif-read-integrity' ? 'false' : ''});
    assert.deepEqual(JSON.parse(JSON.stringify(result)), {rejected: true});
    assert.equal(ajaxCalls, 0);
    assert.match(alertText, /lectura SIF és incompleta/i);
});

function deliverPaymentResult(response) {
    let command = 'original-command';
    let success = 0;
    let successText = '';
    let refreshed = 0;
    let html = '';
    const stub = {
        ...sandbox,
        path: '/intranet-dev/ajax/',
        sifShowSuccess: text => {++success; successText = text;},
        sifShowError: () => {throw Error('Unexpected validation error');},
        loadWorkspace: () => {++refreshed;},
        sifAjaxJson: () => ({done(fn) {fn(response); return {fail() {return {always(fn) {fn();}};}};}}),
    };
    const register = vm.runInNewContext(
        functionSource('registerWorkspacePayment', 'renderReconciliation')
            + '; registerWorkspacePayment;', stub
    );
    register({
        attr: () => 'true',
        data(key, value) {
            if (key === 'sif-sending') return false;
            // Writes to sif-sending / sif-recovery-required are not a new command.
            if (value !== undefined && key === 'command') {command = value;}
            if (key === 'sif-sending' || key === 'sif-recovery-required') return false;
            return key === 'command' ? command : '11111111-1111-4111-8111-111111111111';
        },
        find(selector) {
            const values = {'.sif-method': 'MANUAL', '.sif-reference': 'RECEIPT-1', '.sif-amount': '10.00'};
            return {val: () => values[selector] || '', is: () => false, prop() {return this;}};
        },
        siblings: () => ({html(value) {html = value;}}),
        closest: () => ({}),
    });
    return {command, success, successText, refreshed, html};
}
check('confirmed receipt preserves success and explains pending WEB projection', () => {
    const result = deliverPaymentResult({ok: true, command_confirmed: true, idempotency_reused: false,
        mutation_performed: true, recovery_required: false,
        uuid_payment: '22222222-2222-4222-8222-222222222222',
        web_projection: {status: 'PENDING', retry_payment: false}});
    assert.equal(result.success, 1);
    assert.match(result.successText, /WEB queda pendent/);
    assert.match(result.successText, /No tornis a registrar/);
});
check('reused confirmed receipt is success even without a new mutation', () => {
    const result = deliverPaymentResult({ok: true, command_confirmed: true, idempotency_reused: true,
        mutation_performed: false, recovery_required: false,
        uuid_payment: '22222222-2222-4222-8222-222222222222'});
    assert.equal(result.success, 1);
    assert.equal(result.refreshed, 0);
    assert.notEqual(result.command, 'original-command');
});
check('ambiguous acknowledgement preserves command and never announces success', () => {
    const result = deliverPaymentResult({ok: false, command_confirmed: false, mutation_performed: null, recovery_required: true, error: 'Resultat no confirmat'});
    assert.equal(result.success, 0);
    assert.equal(result.refreshed, 0);
    assert.equal(result.command, 'original-command');
    assert.match(result.html, /Resultat del cobrament no confirmat/);
});
check('SIF receipt for the exact invoice is accepted by the payment form', () => {
    const result = deliverPaymentResult({ok: true, command_confirmed: true,
        recovery_required: false, mutation_performed: true, idempotency_reused: false,
        uuid_payment: '22222222-2222-4222-8222-222222222222',
        uuid_factura: '11111111-1111-4111-8111-111111111111'});
    assert.equal(result.success, 1);
    assert.notEqual(result.command, 'original-command');
});
check('foreign SIF fiscal invoice must not unlock or rotate payment command', () => {
    const result = deliverPaymentResult({ok: true, command_confirmed: true,
        recovery_required: false, mutation_performed: true, idempotency_reused: false,
        uuid_payment: '22222222-2222-4222-8222-222222222222',
        uuid_factura: '33333333-3333-4333-8333-333333333333'});
    assert.equal(result.success, 0);
    assert.equal(result.command, 'original-command');
    assert.match(result.html, /Resultat del cobrament no confirmat/);
});
check('ordinary route refusal still displays its route without resetting command', () => {
    const result = deliverPaymentResult({ok: false, mutation_performed: false, route: 'UC-104', reason: 'Excés'});
    assert.equal(result.success, 0);
    assert.equal(result.command, 'original-command');
    assert.match(result.html, /UC-104/);
});

check('complete script bootstraps its own page without legacy dispatcher/network', () => {
    let requests = 0;
    const handlers = [];
    const surface = {bind() {return this;}, on(event, selector) {handlers.push([event, selector]); return this;}};
    const jquery = arg => {if (typeof arg === 'function') {arg();} return surface;};
    jquery.ajax = () => {++requests; throw Error('Unexpected bootstrap network');};
    vm.runInNewContext(source, {window: {location: {pathname: '/intranet-dev/alumnes/pagaments/'}}, document: {}, $: jquery});
    assert.equal(requests, 0);
    assert.ok(handlers.some(([event, selector]) => event === 'click' && selector === '#cercar-pagament'));
    assert.ok(handlers.some(([event, selector]) => event === 'submit' && selector === '.sif-payment-form'));
    assert.ok(handlers.some(([event, selector]) => event === 'click' && selector === '.sif-manual-receipt-notice'));
    assert.doesNotMatch(source, /mostrarMain\.php|guardarEnviar?DadesPagament_ConsultaInformacio/);
});
check('read-only actor and concurrent submit cannot dispatch a payment', () => {
    for (const [canWrite, sending] of [[false, false], [true, true]]) {
        let requests = 0;
        const stub = {...sandbox, sifShowError() {}, sifAjaxJson() {++requests;},
            $: {Deferred: () => ({reject() {return {promise: () => ({rejected: true})};}})}};
        const register = vm.runInNewContext(functionSource('registerWorkspacePayment','renderReconciliation') + '; registerWorkspacePayment;', stub);
        register({attr: key => key === 'data-sif-can-register' && !canWrite ? 'false' : 'true', data: () => sending});
        assert.equal(requests, 0);
    }
});
console.log('UC002 read-integrity UI: ' + passed + ' passed, 0 failed');
