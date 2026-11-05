'use strict';
/** Real PHP proxy + JS/Chromium with synthetic SIF and session/ACL seams.
 * All traffic is loopback. This does not qualify corporate login, DB or hosting.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const crypto = require('node:crypto');
const {spawn} = require('node:child_process');
const {chromium} = require('playwright');
const root = path.resolve(__dirname, '..');
const temporary = fs.mkdtempSync(path.join(os.tmpdir(), 'uc028-browser-'));
const apiPath = '/api/payments/refund-registration.php';
const ajaxPath = '/ajax/alumnes/sifRefundRegistration.php';
const caseId = 'b'.repeat(64);
const previewHash = 'c'.repeat(64);
const paymentId = '11111111-1111-4111-8111-111111111111';
const secret = 'synthetic-uc028-browser-only-secret-'.repeat(2);
let mode = 'normal', completed = false, financialWrites = 0, notice = 'NOT_REQUESTED';
let releasePreview = null, calls = [], backendErrors = [], passed = 0;
let php, browser, backend, base;
const copy = file => {
  const target = path.join(temporary, file);
  fs.mkdirSync(path.dirname(target), {recursive: true});
  const browserAsset = /^(?:js|css)\//.test(file);
  const source = path.join(root, ...(browserAsset ? ['public'] : []), file);
  fs.copyFileSync(source, target);
  // The standalone PHP fixture serves its original URL root; page preflight
  // resolves the same bytes through the canonical private-root/public layout.
  if (browserAsset) {
    const canonical = path.join(temporary, 'public', file);
    fs.mkdirSync(path.dirname(canonical), {recursive: true});
    fs.copyFileSync(source, canonical);
  }
};
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
const success = title => { passed++; console.log('PASS ' + title); };
const body = req => new Promise((resolve, reject) => {
  let chunks = '';
  req.on('data', chunk => { chunks += chunk; if (chunks.length > 16384) reject(new Error('oversize fixture request')); });
  req.on('end', () => resolve(chunks)); req.on('error', reject);
});
function result(action) {
  const proposal = {
    amount: '35.00', currency: 'EUR', method: 'TRANSFERENCIA', reference_masked: '****REF42',
    bank: 'BANC DE PROVES', settled_at: '2026-10-27 12:00:00',
    beneficiary: {type: 'PERSON', name: mode === 'hostile' ? '<img src=x onerror=alert(1)>' : 'Titular de prova',
      ref_masked: '****1234', destination_verified: mode !== 'evidence-unavailable'},
    reason_code: 'CANCELLATION', reason: mode === 'hostile' ? '<script>window.injected=true</script>' : 'Retorn acordat a l’expedient.',
    decision_ref: 'CAS:2026-17',
    allocations: [{uuid_factura: '22222222-2222-4222-8222-222222222222', source_enrollment_id: 101, amount: '20.00', uuid_credit: null},
      {uuid_factura: '33333333-3333-4333-8333-333333333333', source_enrollment_id: 102, amount: '15.00', uuid_credit: '44444444-4444-4444-8444-444444444444'}]
  };
  return {ok: true, case_id: mode === 'wrong-case' ? 'e'.repeat(64) : caseId,
    external_evidence_state: mode === 'evidence-unavailable' ? 'UNAVAILABLE' : 'VERIFIED',
    preview_hash: previewHash, state: completed ? 'COMPLETED' : 'PREVIEWED',
    expires_at: Math.floor(Date.now() / 1000) + (mode === 'expired' ? -60 : 1800),
    idempotency_reused: completed && action !== 'confirm_refund', proposal,
    notification: {state: notice, status: notice,
      ...(notice === 'QUEUED' ? {uuid_notification: '55555555-5555-4555-8555-555555555555'} : {})},
    ...(completed ? {uuid_payment: paymentId, result: {uuid_payment: paymentId}} : {}),
    ...(mode.startsWith('credit-review') ? {
      credit_review_required: mode === 'credit-review-bad-boolean' ? 'true' : true,
      credit_states: mode === 'credit-review-bad-list' ? {} : [{
        uuid_credit: mode === 'credit-review-bad-uuid' ? 'unknown' : '44444444-4444-4444-8444-444444444444',
        state: mode === 'credit-review-bad-state' ? 42 : mode === 'credit-review-hostile' ? '<img src=x onerror=alert(1)>' : 'LEGACY_UNRECOGNIZED'
      }]
    } : {})};
}
async function fresh() {
  mode = 'normal'; completed = false; financialWrites = 0; notice = 'NOT_REQUESTED'; calls = [];
  const context = await browser.newContext();
  await context.addCookies([{name: 'fixture_auth', value: 'accounting', url: base}]);
  const page = await context.newPage();
  page.setDefaultTimeout(6000);
  const response = await page.goto(base + '/alumnes-devolucio-sif.php');
  assert.equal(response.status(), 200);
  assert.match(response.headers()['cache-control'], /no-store/);
  assert.match(response.headers()['content-security-policy'], /frame-ancestors 'none'/);
  return {context, page};
}
async function prepare(page) {
  await page.locator('#refund-evidence').fill('a'.repeat(64));
  await page.locator('#refund-reason-code').fill('CANCELLATION');
  await page.locator('#refund-decision').fill('CAS:2026-17');
  await page.locator('#refund-reason').fill('Retorn acordat a l’expedient.');
  await page.locator('#refund-preview-button').click();
}
async function confirm(page) {
  await page.locator('#refund-preview:not([hidden])').waitFor();
  await page.locator('#refund-ack').check();
  await page.locator('#refund-confirm').click();
}
async function recover(page) {
  await page.getByRole('button', {name: 'Consultar estat', exact: true}).click();
}

(async () => {
  for (const file of ['RefundRegistrationAccess.php', 'RefundRegistrationClient.php', 'IntranetMutationCsrf.php',
    'LegacyInvoiceMutationAuthorization.php', 'alumnes-devolucio-sif.php', 'ajax/alumnes/sifRefundRegistration.php',
    'js/refund-registration.js', 'css/refund-registration.css']) copy(file);
  fs.mkdirSync(path.join(temporary, 'sessions'));
  fs.writeFileSync(path.join(temporary, 'InvoiceFiscalCaseAccess.php'), `<?php
require_once __DIR__.'/LegacyInvoiceMutationAuthorization.php';
final class InvoiceTreatmentReviewRuntime {
 public static function authorize(bool $ajax): array {
  if ($ajax) LegacyInvoiceMutationAuthorization::assertSameOrigin();
  if (!in_array($_COOKIE['fixture_auth']??'', ['accounting','reader'],true)) throw new RuntimeException('Fixture login',401);
  if (session_status()!==PHP_SESSION_ACTIVE) session_start(['save_path'=>__DIR__.'/sessions']);
  return ['fixture-actor', [($_COOKIE['fixture_auth']??'')==='accounting'?'ACCOUNTING':'READER']];
 }
}
final class InvoiceFiscalCaseAccess {
 public static function assertCanEdit(array $identity): void {
  if ($identity[1]!==['ACCOUNTING']) throw new RuntimeException('Fixture edit ACL',403);
 }
}
`);
  backend = http.createServer(async (req, res) => {
    try {
      assert.equal(req.method, 'POST'); assert.equal(req.url, apiPath);
      const raw = await body(req), input = JSON.parse(raw), h = req.headers;
      assert.equal(h['x-sif-key-id'], 'uc028-browser-fixture');
      assert.equal(h['x-sif-actor-id'], 'fixture-actor'); assert.equal(h['x-sif-actor-roles'], 'ACCOUNTING');
      const expected = crypto.createHmac('sha256', secret).update(['POST', apiPath,
        h['x-sif-timestamp'], h['x-sif-request-id'], 'fixture-actor', 'ACCOUNTING',
        crypto.createHash('sha256').update(raw).digest('hex')].join('\n')).digest('hex');
      assert.equal(h['x-sif-signature'], expected);
      calls.push(input);
      if (input.action !== 'preview_refund') assert.equal(input.case_id, caseId);
      if (input.action === 'confirm_refund') {
        assert.equal(input.preview_hash, previewHash);
        if (mode === 'rejected-confirm') {
          res.writeHead(409, {'content-type': 'application/json'}); res.end('{"ok":false}'); return;
        }
        if (!completed) { completed = true; financialWrites++; }
        notice = 'PENDING';
        if (mode === 'lost-confirm') { res.destroy(); return; }
      }
      if (input.action === 'queue_refund_notice') {
        assert.equal(completed, true);
        notice = mode === 'missing-contact' ? 'CONTACT_REQUIRED' : 'QUEUED';
        if (mode === 'lost-notice') { res.destroy(); return; }
      }
      const response = result(input.action);
      if (input.action === 'confirm_refund' && mode === 'incomplete-confirm') delete response.result;
      const send = () => { res.writeHead(200, {'content-type': 'application/json'}); res.end(JSON.stringify(response)); };
      if (input.action === 'preview_refund' && mode === 'delayed') releasePreview = send;
      else send();
    } catch (error) {
      backendErrors.push(error.message); res.writeHead(500, {'content-type': 'application/json'}); res.end('{"ok":false}');
    }
  });
  await new Promise(resolve => backend.listen(0, '127.0.0.1', resolve));
  const reserve = http.createServer();
  await new Promise(resolve => reserve.listen(0, '127.0.0.1', resolve));
  const port = reserve.address().port;
  await new Promise(resolve => reserve.close(resolve));
  base = 'http://127.0.0.1:' + port;
  let phpOutput = '';
  php = spawn(process.env.PHP_BIN || 'php', ['-S', '127.0.0.1:' + port, '-t', temporary], {
    env: {...process.env, SIF_ENV: 'test', SIF_INTERNAL_API_ALLOW_HTTP: '1',
      SIF_REFUND_REGISTRATION_UI_ENABLED: '1', INTRANET_ALLOWED_ORIGINS: base,
      SIF_INTERNAL_REFUND_REGISTRATION_API_URL: 'http://127.0.0.1:' + backend.address().port + apiPath,
      SIF_INTERNAL_REFUND_REGISTRATION_SIGNED_PATH: apiPath,
      SIF_INTERNAL_API_KEY_ID: 'uc028-browser-fixture', SIF_INTERNAL_API_SECRET: secret}, stdio: ['ignore','pipe','pipe']
  });
  php.on('error', error => { phpOutput += error.message; });
  php.stdout.on('data', chunk => { phpOutput += chunk; }); php.stderr.on('data', chunk => { phpOutput += chunk; });
  let ready = false;
  for (let i = 0; i < 80; i++) {
    try { const r = await fetch(base + '/alumnes-devolucio-sif.php'); if (r.status === 401) { ready = true; break; } }
    catch (_) {}
    await sleep(25);
  }
  assert.equal(ready, true, 'PHP fixture did not start: ' + phpOutput.slice(-1000));
  browser = await chromium.launch({headless: true, ...(process.env.CHROMIUM_EXECUTABLE ? {executablePath: process.env.CHROMIUM_EXECUTABLE} : {})});

  for (const [method, target, expected] of [['POST','/alumnes-devolucio-sif.php',405], ['GET','/alumnes-devolucio-sif.php?case_id=x',422], ['GET',ajaxPath,405]]) {
    const r = await fetch(base + target, {method}); assert.equal(r.status, expected);
    assert.match(r.headers.get('cache-control'), /no-store/);
  }
  assert.equal(calls.length, 0);
  success('GET page has no business mutation; methods/query parameters fail closed');

  let {context, page} = await fresh();
  assert.equal(await page.locator('input[name=amount],input[name=beneficiary],input[type=file]').count(), 0);
  assert.equal(await page.locator('#refund-proposal').getAttribute('method'),'post');
  assert.equal(await page.locator('#refund-recovery').getAttribute('method'),'post');
  await prepare(page); await page.locator('#refund-preview:not([hidden])').waitFor();
  assert.equal(await page.locator('#refund-confirm').isDisabled(), true);
  assert.equal(await page.locator('#refund-allocations tbody tr').count(), 2);
  assert.match(await page.locator('#refund-summary').textContent(), /35\.00 EUR/);
  assert.match(await page.locator('#refund-summary').textContent(), /Acreditada a la prova privada/);
  await confirm(page); await page.getByText('Devolució registrada.', {exact: false}).waitFor();
  assert.equal(financialWrites, 1);
  await page.locator('#refund-queue-notice').click(); await page.getByText('Notificació en cua.', {exact: false}).waitFor();
  assert.equal(financialWrites, 1);
  assert.deepEqual(calls.map(c => c.action), ['preview_refund','confirm_refund','queue_refund_notice']);
  const csrf = await page.locator('#refund-registration').getAttribute('data-csrf');
  const cookie = (await context.cookies()).map(c => c.name + '=' + c.value).join('; ');
  const before = calls.length;
  for (const [extraHeaders, payload, expected] of [
    [{'Origin': 'https://foreign.example.test'}, {action:'refund_status',case_id:caseId},403],
    [{'X-CSRF-Token': 'd'.repeat(64)}, {action:'refund_status',case_id:caseId},403],
    [{}, {action:'refund_status',case_id:caseId,actor:'browser-admin'},422]
  ]) {
    const r = await fetch(base + ajaxPath, {method:'POST',headers:{'Content-Type':'application/json',Cookie:cookie,
      Origin:base,'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':csrf,...extraHeaders},body:JSON.stringify(payload)});
    assert.equal(r.status, expected);
  }
  assert.equal(calls.length, before);
  success('real PHP proxy signs fixed SIF path; CSRF/origin/browser actor attacks never reach SIF');
  const count = calls.length;
  await page.reload();
  assert.equal(calls.length, count); assert.equal(await page.locator('#refund-case').inputValue(), caseId);
  assert.equal(await page.locator('#refund-preview-button').isDisabled(), true);
  assert.deepEqual(await page.evaluate(() => Object.keys(sessionStorage)), ['uc028-refund-case']);
  await recover(page); await page.getByText('Registre recuperat.', {exact:false}).waitFor();
  assert.equal(financialWrites, 1);
  success('reload stores only case reference and requires status before any new operation');
  await context.close();

  ({context,page} = await fresh()); mode = 'lost-confirm';
  await prepare(page); await confirm(page); await page.getByText('Consulta el cas original', {exact:false}).waitFor();
  assert.equal(await page.locator('#refund-confirm').isDisabled(), true);
  assert.equal(await page.locator('#refund-preview').isHidden(), false);
  assert.equal(await page.locator('#refund-case').inputValue(), caseId);
  assert.equal(financialWrites, 1);
  mode = 'normal'; await recover(page); await page.getByText('Registre recuperat.',{exact:false}).waitFor();
  assert.equal(financialWrites, 1); assert.equal(calls.filter(c=>c.action==='confirm_refund').length,1);
  success('lost financial ACK preserves frozen data and original-key recovery without second REFUND');
  await context.close();

  ({context,page} = await fresh()); mode = 'rejected-confirm';
  await prepare(page); await confirm(page); await page.getByText('Consulta el cas original',{exact:false}).waitFor();
  assert.equal(financialWrites, 0); mode = 'normal'; await recover(page);
  await page.getByText('Revisa totes les dades acreditades',{exact:false}).waitFor();
  assert.equal(await page.locator('#refund-confirm').isDisabled(), true);
  await confirm(page); await page.getByText('Devolució registrada.',{exact:false}).waitFor();
  const confirmations = calls.filter(c=>c.action==='confirm_refund');
  assert.equal(confirmations.length,2); assert.deepEqual(confirmations[0],confirmations[1]); assert.equal(financialWrites,1);
  success('known uncommitted result permits explicit same-case/same-hash confirmation after status');
  await context.close();

  ({context,page} = await fresh()); mode = 'incomplete-confirm';
  await prepare(page); await confirm(page); await page.getByText('Consulta el cas original',{exact:false}).waitFor();
  assert.equal(await page.locator('#refund-confirm').isDisabled(), true);
  mode='wrong-case'; await recover(page); await page.getByText('La resposta és incompleta',{exact:false}).waitFor();
  assert.equal(await page.locator('#refund-case').inputValue(), caseId);
  assert.equal(await page.locator('#refund-confirm').isDisabled(), true);
  mode='normal'; await recover(page); await page.getByText('Registre recuperat.',{exact:false}).waitFor();
  assert.equal(financialWrites,1);
  success('malformed or foreign-case responses cannot enable confirmation or replace recovery identity');
  await context.close();

  ({context,page} = await fresh()); mode='delayed';
  await prepare(page);
  for(let i=0;!releasePreview && i<100;i++) await sleep(10);
  assert.ok(releasePreview); await page.locator('#refund-reason').fill('Decisió canviada.');
  releasePreview(); releasePreview=null;
  await page.getByText('Les dades han canviat durant la consulta.',{exact:false}).waitFor();
  assert.equal(await page.locator('#refund-preview').isHidden(), true); assert.equal(financialWrites,0);
  success('a delayed preview cannot confirm form data edited while the request was in flight');
  await context.close();

  ({context,page} = await fresh()); mode='expired';
  await prepare(page); await page.getByText('La proposta ha caducat.',{exact:false}).waitFor();
  await page.locator('#refund-ack').check(); assert.equal(await page.locator('#refund-confirm').isDisabled(),true);
  assert.equal(calls.filter(c=>c.action==='confirm_refund').length,0);
  success('expired preview cannot be confirmed');
  await context.close();

  ({context,page} = await fresh()); mode='hostile';
  await prepare(page); await page.locator('#refund-preview:not([hidden])').waitFor();
  assert.equal(await page.locator('#refund-summary img,#refund-summary script').count(),0);
  assert.match(await page.locator('#refund-summary').textContent(), /<img src=x/);
  assert.equal(await page.evaluate(()=>window.injected),undefined);
  success('all bank/payer/decision display uses text nodes, including hostile source strings');
  await context.close();

  ({context,page} = await fresh()); await prepare(page); await confirm(page);
  await page.getByText('Devolució registrada.',{exact:false}).waitFor(); mode='missing-contact';
  await page.locator('#refund-queue-notice').click(); await page.getByText('Falta un contacte autoritzat.',{exact:false}).waitFor();
  assert.equal(financialWrites,1); mode='lost-notice'; await page.locator('#refund-queue-notice').click();
  await page.getByText('La devolució consta com a registrada.',{exact:false}).waitFor();
  assert.match(await page.locator('#refund-summary').textContent(),new RegExp(paymentId));
  mode='normal'; await recover(page); await page.getByText('Notificació en cua.',{exact:false}).waitFor();
  assert.equal(financialWrites,1);
  success('missing contact and lost notice ACK preserve financial completion and recover one queued notice');
  await context.close();

  ({context,page} = await fresh()); await prepare(page); await confirm(page);
  await page.getByText('Devolució registrada.',{exact:false}).waitFor(); mode='evidence-unavailable';
  await recover(page); await page.getByText('La prova privada no està disponible ara.',{exact:false}).waitFor();
  assert.match(await page.locator('#refund-summary').textContent(),new RegExp(paymentId));
  assert.equal(await page.locator('#refund-queue-notice').isDisabled(),true);
  assert.equal(await page.locator('#refund-confirmation').isHidden(),true); assert.equal(financialWrites,1);
  success('unavailable external evidence preserves known financial completion while blocking new commands');
  await context.close();

  ({context,page} = await fresh()); await prepare(page); await confirm(page);
  await page.getByText('Devolució registrada.',{exact:false}).waitFor(); mode='credit-review';
  await recover(page); await page.getByText('L’estat actual d’un saldo consumit requereix revisió.',{exact:false}).waitFor();
  assert.match(await page.locator('#refund-summary').textContent(),new RegExp(paymentId));
  assert.match(await page.locator('#refund-summary').textContent(),/44444444-4444-4444-8444-444444444444 · Estat informat: LEGACY_UNRECOGNIZED/);
  assert.match(await page.locator('#refund-status').textContent(),/Registre recuperat/);
  assert.doesNotMatch(await page.locator('#refund-status').textContent(),/CANCELLED|anul·lada/i);
  assert.equal(await page.locator('#refund-confirmation').isHidden(),true);
  for (const malformed of ['credit-review-bad-boolean','credit-review-bad-list','credit-review-bad-uuid','credit-review-bad-state']) {
    mode=malformed; await recover(page); await page.getByText('La resposta és incompleta',{exact:false}).waitFor();
    assert.match(await page.locator('#refund-summary').textContent(),new RegExp(paymentId));
    assert.equal(await page.locator('#refund-confirmation').isHidden(),true);
  }
  mode='credit-review-hostile'; await recover(page);
  await page.getByText('L’estat actual d’un saldo consumit requereix revisió.',{exact:false}).waitFor();
  assert.equal(await page.locator('#refund-summary img').count(),0);
  assert.match(await page.locator('#refund-summary').textContent(),/<img src=x/);
  assert.equal(financialWrites,1); assert.equal(calls.filter(c=>c.action==='confirm_refund').length,1);
  success('unknown current credit state warns safely, validates optional fields and preserves the completed refund UUID');
  await context.close();

  const readerContext = await browser.newContext();
  await readerContext.addCookies([{name:'fixture_auth',value:'reader',url:base}]);
  const readerPage = await readerContext.newPage();
  assert.equal((await readerPage.goto(base+'/alumnes-devolucio-sif.php')).status(),403);
  assert.equal(await readerPage.locator('#refund-registration').count(),0);
  success('read-only session cannot render editor page or obtain its CSRF');
  await readerContext.close();
  assert.deepEqual(backendErrors,[]);
  console.log(`UC028 HTTP/browser: ${passed} PASS / 0 FAIL (synthetic SIF/session seams; no DB or hosting)`);
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(async () => {
  if(browser) await browser.close();
  if(php && php.exitCode===null) { php.kill('SIGTERM'); await new Promise(resolve=>php.once('exit',resolve)); }
  if(backend) await new Promise(resolve=>backend.close(resolve));
  fs.rmSync(temporary,{recursive:true,force:true});
});
