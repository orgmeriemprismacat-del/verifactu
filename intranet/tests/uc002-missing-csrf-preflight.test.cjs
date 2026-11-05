'use strict';
// Read the canonical payment handler, exercise its no-CSRF early path.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const src = fs.readFileSync(path.join(__dirname, '..', 'public', 'js', 'alumnes-pagaments.js'), 'utf8');
const start = src.indexOf('function registerWorkspacePayment($form) {');
const end = src.indexOf('\nfunction renderReconciliation(', start);
assert.ok(start >= 0 && end > start, 'canonical payment handler missing');
const body = src.slice(start, end);
const csrf = body.indexOf('if (!sifCsrfToken())');
const recovery = body.indexOf("if ($form.data('sif-recovery-required') === true)");
const inFlight = body.indexOf('sifUc002TrackInFlight(uuid, sentCommand)');
assert.ok(recovery >= 0 && csrf > recovery && inFlight > csrf,
    'CSRF preflight must respect recovery fence and precede reservation');
const $ = {Deferred: () => ({reject: () => ({promise: () => ({rejected: true})})})};
let passed = 1;
function check(name, unknown, expected) {
    let error = '';
    let accessedInputs = false;
    let sent = false;
    const $form = {
        data(key) { if (key === 'sif-recovery-required') return unknown; accessedInputs = true; throw Error('unexpected access'); },
        attr() { accessedInputs = true; throw Error('unexpected form read'); }
    };
    const response = vm.runInNewContext(body + '\nregisterWorkspacePayment($form);', {
        $form, $, sifCsrfToken: () => '',
        sifShowError: message => {error = message;},
        sifAjaxJson: () => {sent = true; throw Error('must not POST');}
    });
    assert.equal(response.rejected, true);
    assert.equal(accessedInputs, false);
    assert.equal(sent, false);
    assert.match(error, expected);
    passed += 4;
    console.log('PASS ' + name);
}
check('missing CSRF cannot reserve or send', false, /Token CSRF/);
check('existing UNKNOWN stays in reconciliation before CSRF', true, /conciliació SIF/);
console.log('UC002 predispatch CSRF/recovery: ' + passed + ' PASS / 0 FAIL');
