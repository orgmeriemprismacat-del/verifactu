#!/usr/bin/env python3
"""Real loopback HTTP; real gate/proxy/projection, fixture session and SIF client. No DB."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
UUID = '11111111-1111-4111-8111-111111111111'


def blob(data):
    return hashlib.sha1(b'blob ' + str(len(data)).encode() + b'\0' + data).hexdigest()


def main():
    passed = 0
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    with tempfile.TemporaryDirectory(prefix='invoice-treatment-http-') as tmp:
        fixture = Path(tmp)
        for name in ['InvoiceTreatmentReview.php', 'InvoiceTreatmentReviewRuntime.php', 'InvoiceTreatmentContextProjection.php',
                     'Uc001ReadChannelGate.php', 'LegacyInvoiceMutationAuthorization.php',
                     'SifAuthenticatedActor.php', 'ajax/alumnes/sifDocument.php',
                     'factura-tractament.php', 'Uc001InvoicePageView.php', 'ajax/alumnes/sifTractamentFactura.php',
                     'js/invoice-treatment-review.js', 'js/invoice-treatment-workflow.js', 'css/invoice-treatment-review.css']:
            (fixture / name).parent.mkdir(parents=True, exist_ok=True)
            browser_asset = name.startswith(('js/', 'css/'))
            source = ROOT / ('public/' + name if browser_asset else name)
            shutil.copyfile(source, fixture / name)
            if browser_asset:
                canonical = fixture / 'public' / name
                canonical.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(source, canonical)
        (fixture / 'invoice-query-fixture.php').write_text(
            '<?php require __DIR__."/Uc001InvoicePageView.php"; echo Uc001InvoicePageView::render();')
        (fixture / 'inc').mkdir()
        (fixture / 'inc/comprovarSessio.php').write_text('<?php /* synthetic session boundary; no DB */')
        (fixture / 'SifInvoiceReadContext.php').write_text('''<?php
final class SifInvoiceReadContext {
  static function authenticate(): array {
    if (($_SERVER['HTTP_X_TEST_ACTOR'] ?? '') !== 'reader') throw new RuntimeException('fixture denied', 403);
    return ['fixture-reader', ['READ_ONLY']];
  }
}
''')
        (fixture / 'SifInternalApiClient.php').write_text('''<?php
final class SifInternalApiClient {
  function searchInvoices(string $actor, array $roles, array $criteria, int $limit): array {
    if ($actor !== 'fixture-reader' || $roles !== ['READ_ONLY'] || $limit !== 2
      || $criteria !== ['num_visible'=>'A2026/42']) throw new RuntimeException('Unbounded search', 502);
    file_put_contents(__DIR__.'/read-calls.log', "SEARCH\\n", FILE_APPEND);
    $mode = $_SERVER['HTTP_X_TEST_UPSTREAM'] ?? '';
    if ($mode === 'denied') return ['_http_status'=>403, 'ok'=>false, 'error'=>'SQL SECRET sentinel'];
    $row = ['uuid_factura'=>'11111111-1111-4111-8111-111111111111',
      'num_visible'=>$mode === 'wrong-number' ? 'A2026/43' : 'A2026/42'];
    $results = $mode === 'empty' ? [] : ($mode === 'ambiguous' ? [$row,$row] : [$row]);
    return ['ok'=>true, '_http_status'=>200, 'results'=>$results,
      'count'=>$mode === 'bad-count' ? '1' : count($results), 'has_more'=>$mode === 'truncated'];
  }
  function viewInvoice(string $actor, array $roles, string $uuid): array {
    if ($actor !== 'fixture-reader' || $roles !== ['READ_ONLY']) throw new RuntimeException('Bad actor', 403);
    file_put_contents(__DIR__.'/read-calls.log', "VIEW\\n", FILE_APPEND);
    $mode = $_SERVER['HTTP_X_TEST_UPSTREAM'] ?? '';
    if (in_array($mode, ['denied','revoked'], true)
      || ($mode === 'deny-related' && $uuid === '22222222-2222-4222-8222-222222222222')) {
      return ['_http_status'=>403, 'ok'=>false, 'error'=>'SQL SECRET sentinel'];
    }
    $result = ['ok'=>true, '_http_status'=>200,
      'invoice'=>['uuid_factura'=>$mode === 'mismatch' ? '22222222-2222-4222-8222-222222222222' : $uuid,
        'num_visible'=>$mode === 'number-changed' ? 'A2026/43'
          : ($uuid === '22222222-2222-4222-8222-222222222222' ? 'R2026/7' : 'A2026/42'),
        'totals'=>['total'=>'100.00'], 'billing'=>['name'=>'Synthetic recipient'], 'pdf_status'=>'READY',
        'estat_factura'=>'ISSUED', 'estat_cobrament'=>'PARTIALLY_PAID', 'estat_aeat'=>'ACCEPTED',
        'estat_aeat_factura'=>'ACCEPTED', 'estat_aeat_registre'=>'REJECTED', 'estat_aeat_divergent'=>true],
      'lines'=>[['UUID_FACTURA'=>$uuid, 'CONCEPTE'=>'Synthetic course', 'TOTAL'=>'100.00']],
      'resolved_relations'=>[
        ['UUID_FACTURA'=>$uuid, 'RESOLVED_FOR_UUID'=>$uuid, 'RELATION_RESOLUTION'=>'DIRECT',
          'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'9007199254740993', 'RELATION_TYPE'=>'ORIGIN', 'DS_ORDER'=>'SECRET ORDER'],
        ['UUID_FACTURA'=>'33333333-3333-4333-8333-333333333333', 'RESOLVED_FOR_UUID'=>$uuid,
          'RELATION_RESOLUTION'=>'RECTIFIED_ORIGIN', 'SOURCE_TYPE'=>'INSCRIPCIO', 'SOURCE_ID'=>'102', 'RELATION_TYPE'=>'PARTICIPANT']],
      'payments'=>[
        ['UUID_PAYMENT'=>'44444444-4444-4444-8444-444444444444', 'TIPUS_MOVIMENT'=>'CHARGE',
          'IMPORT'=>'100.00','IMPORT_ASSIGNAT'=>'70.00','PROVIDER_REF'=>'SECRET REF'],
        ['UUID_PAYMENT'=>'44444444-4444-4444-8444-444444444444', 'TIPUS_MOVIMENT'=>'CHARGE',
          'IMPORT'=>'100.00','IMPORT_ASSIGNAT'=>'30.00','REFERENCIA_BANCARIA'=>'SECRET BANK']],
      'rectifications'=>[
        ['UUID_FACTURA_RECTIFICADA'=>'33333333-3333-4333-8333-333333333333',
          'UUID_FACTURA_RECTIFICATIVA'=>'11111111-1111-4111-8111-111111111111',
          'RECTIFICADA_NUM_VISIBLE'=>'F2025/1', 'RECTIFICATIVA_NUM_VISIBLE'=>'A2026/42', 'DETAILS'=>'SECRET PAYLOAD'],
        ['UUID_FACTURA_RECTIFICADA'=>'11111111-1111-4111-8111-111111111111',
          'UUID_FACTURA_RECTIFICATIVA'=>'22222222-2222-4222-8222-222222222222',
          'RECTIFICADA_NUM_VISIBLE'=>'A2026/42', 'RECTIFICATIVA_NUM_VISIBLE'=>'R2026/7'],
        ['UUID_FACTURA_RECTIFICADA'=>'33333333-3333-4333-8333-333333333333',
          'UUID_FACTURA_RECTIFICATIVA'=>'55555555-5555-4555-8555-555555555555',
          'RECTIFICADA_NUM_VISIBLE'=>'F2025/1', 'RECTIFICATIVA_NUM_VISIBLE'=>'R2026/8']],
      'fiscal_record'=>['UUID_FACTURA'=>$uuid, 'ESTAT_AEAT'=>'REJECTED', 'TIPUS_REGISTRE'=>'ALTA',
        'DATE_CREATED'=>'2026-10-24', 'DATE_SENT'=>'2026-10-25', 'XML'=>'SECRET XML'],
      'documents'=>[
        ['ID'=>17, 'UUID_FACTURA'=>$uuid, 'TIPUS'=>'PDF', 'ESTAT'=>'READY', 'CREATED_AT'=>'2026-10-25',
          'PATH_FITXER'=>'SECRET PATH', 'STORAGE_REF'=>'SECRET STORAGE', 'HASH_FITXER'=>'SECRET HASH'],
        ['ID'=>'18', 'UUID_FACTURA'=>$uuid, 'TIPUS'=>'XML', 'ESTAT'=>'ARCHIVED', 'CREATED_AT'=>'2026-10-24'],
        ['ID'=>'19', 'UUID_FACTURA'=>$uuid, 'TIPUS'=>'PDF', 'ESTAT'=>'CREATED', 'CREATED_AT'=>'2026-10-25']],
      'document_jobs'=>[['STATUS'=>'FAILED', 'LAST_ERROR'=>'SECRET WORKER ERROR']],
      'fiscal_correction_decision'=>['event_uuid'=>'event-from-read','executed'=>true,
        'ready_for_uc005_ui'=>true, 'classification'=>['decision'=>'RECTIFICATION', 'policy_version'=>'old-version']]];
    if ($mode === 'foreign-graph') $result['resolved_relations'][0]['RESOLVED_FOR_UUID'] = '22222222-2222-4222-8222-222222222222';
    if ($mode === 'bad-movements') $result['payments'] = ['unexpected'=>'SECRET PRIVATE'];
    if ($mode === 'foreign-family') $result['rectifications'][] = [
      'UUID_FACTURA_RECTIFICADA'=>'66666666-6666-4666-8666-666666666666',
      'UUID_FACTURA_RECTIFICATIVA'=>'77777777-7777-4777-8777-777777777777'];
    if ($mode === 'self-family') $result['rectifications'][0]['UUID_FACTURA_RECTIFICATIVA'] = $result['rectifications'][0]['UUID_FACTURA_RECTIFICADA'];
    if ($mode === 'foreign-document') $result['documents'][0]['UUID_FACTURA'] = '22222222-2222-4222-8222-222222222222';
    if ($mode === 'bad-document-id') $result['documents'][0]['ID'] = '2147483648';
    if ($mode === 'bad-documents') $result['documents'] = ['unexpected'=>'SECRET PRIVATE'];
    if ($mode === 'foreign-line') $result['lines'][0]['UUID_FACTURA'] = '22222222-2222-4222-8222-222222222222';
    if ($mode === 'missing-line-owner') unset($result['lines'][0]['UUID_FACTURA']);
    if ($mode === 'bad-lines') $result['lines'] = ['unexpected'=>'SECRET PRIVATE'];
    if ($mode === 'foreign-record') $result['fiscal_record']['UUID_FACTURA'] = '22222222-2222-4222-8222-222222222222';
    if ($mode === 'missing-record-owner') unset($result['fiscal_record']['UUID_FACTURA']);
    if ($mode === 'bad-record') $result['fiscal_record'] = [];
    if ($mode === 'unknown-execution') unset($result['fiscal_correction_decision']['executed']);
    if ($mode === 'bad-execution-type') $result['fiscal_correction_decision']['executed'] = 'true';
    if ($mode === 'no-divergence-signal') unset($result['invoice']['estat_aeat_divergent']);
    if ($mode === 'explicit-null-aeat') $result['invoice']['estat_aeat_factura'] = null;
    if ($mode === 'minimal') {
      $result['resolved_relations'] = []; $result['payments'] = []; $result['rectifications'] = []; $result['documents'] = [];
      unset($result['invoice']['billing'], $result['invoice']['totals']);
      unset($result['invoice']['estat_aeat_factura'], $result['invoice']['estat_aeat_registre'], $result['invoice']['estat_aeat_divergent']);
      $result['fiscal_record'] = null;
      $result['lines'] = []; $result['fiscal_correction_decision'] = null;
    }
    if ($mode === 'not-exposed') unset($result['resolved_relations'], $result['payments'], $result['rectifications'], $result['documents'], $result['invoice']['pdf_status']);
    return $result;
  }
}
''')
        # Keep the existing canonical delivery endpoint/gate intact. Only the
        # downstream client is synthetic: no HMAC, private storage or DB here.
        (fixture / 'SifInternalDocumentClient.php').write_text('''<?php
final class SifInternalDocumentClient {
  function download(string $actor, array $roles, int $documentId): array {
    if ($actor !== 'fixture-reader' || $roles !== ['READ_ONLY']) throw new RuntimeException('Bad actor', 403);
    file_put_contents(__DIR__.'/document-calls.log', $documentId."\\n", FILE_APPEND);
    $mode = $_SERVER['HTTP_X_TEST_DOCUMENT'] ?? '';
    if ($mode === 'denied') return ['status'=>403, 'bytes'=>'SECRET DENIED'];
    if ($mode === 'integrity') return ['status'=>409, 'bytes'=>'SECRET HASH MISMATCH'];
    if ($documentId === 19) return ['status'=>503, 'bytes'=>'SECRET NOT PUBLISHED'];
    if (!in_array($documentId, [17,18], true)) return ['status'=>404, 'bytes'=>'SECRET ABSENT'];
    $xml = $documentId === 18;
    return ['status'=>200, 'headers'=>[
      'content-type'=>$xml ? 'application/xml' : 'application/pdf',
      'x-sif-document-type'=>$xml ? 'XML' : 'PDF',
      'content-disposition'=>'attachment; filename="upstream-name.pdf"'],
      'bytes'=>$xml ? '<synthetic />' : "%PDF-1.4\\nSYNTHETIC CUSTODIED DOCUMENT\\n%%EOF"];
  }
}
''')
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        origin = f'http://127.0.0.1:{port}'
        settings = {
            'SIF_ENV': 'test', 'SIF_INTERNAL_API_ALLOW_HTTP': '1',
            'SIF_INTERNAL_API_URL': origin + '/api/factures/query.php',
            'SIF_INTERNAL_API_SIGNED_PATH': '/api/factures/query.php',
            'SIF_INTERNAL_API_KEY_ID': 'fixture', 'SIF_INTERNAL_API_SECRET': 'synthetic-test-only-' * 3,
            'INTRANET_ALLOWED_ORIGINS': origin,
            'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB': blob((fixture / 'inc/comprovarSessio.php').read_bytes()),
            'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB': blob((fixture / 'SifInvoiceReadContext.php').read_bytes()),
        }
        router = fixture / 'router.php'
        router.write_text('<?php\n' + '\n'.join(
            'putenv(' + json.dumps(k + '=' + v) + ');' for k, v in settings.items()) + '''
putenv('SIF_UC001_INVOICE_PAGE_ENABLED='.($_SERVER['HTTP_X_TEST_ENABLED'] ?? '1'));
putenv('SIF_UC007_QUERY_ENABLED='.($_SERVER['HTTP_X_TEST_ENABLED'] ?? '1'));
putenv('SIF_UC080_DOCUMENT_ENABLED='.($_SERVER['HTTP_X_TEST_DOCUMENT_ENABLED'] ?? '1'));
return false;
''')
        server = subprocess.Popen([os.environ.get('PHP_BINARY', 'php'), '-S', f'127.0.0.1:{port}',
                                   '-t', str(fixture), str(router)],
                                  stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        try:
            for _ in range(150):
                if server.poll() is not None:
                    raise RuntimeError('PHP fixture server exited')
                try:
                    with socket.create_connection(('127.0.0.1', port), timeout=.1):
                        break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError('PHP server did not become ready')

            def request(path, expected, method='POST', data=None, headers=None):
                nonlocal passed
                combined = {'Content-Type': 'application/json', 'Origin': origin,
                            'X-Requested-With': 'XMLHttpRequest', 'X-Test-Actor': 'reader'}
                combined.update(headers or {})
                raw = json.dumps(data).encode() if isinstance(data, (dict, list)) else data
                req = urllib.request.Request(origin + path, data=raw, headers=combined, method=method)
                try:
                    response = opener.open(req, timeout=10)
                except urllib.error.HTTPError as error:
                    response = error
                with response:
                    body = response.read().decode()
                    assert response.status == expected, (path, response.status, body)
                    assert 'no-store' in response.headers.get('Cache-Control', ''), 'Private response cached'
                    assert 'SECRET' not in body, 'Raw upstream data leaked'
                    if expected != 200 and method != 'HEAD':
                        assert json.loads(body)['ok'] is False
                    passed += 1
                    return body, response.headers

            page = '/factura-tractament.php'
            endpoint = '/ajax/alumnes/sifTractamentFactura.php'
            request(page, 503, 'GET', headers={'X-Test-Enabled': '0'})
            request(endpoint, 503, data={'uuid_factura': UUID}, headers={'X-Test-Enabled': 'true'})
            request(page, 405, 'POST')
            request(endpoint, 405, 'GET')
            request(endpoint, 405, 'DELETE')
            request(page + '?uuid_factura=' + UUID, 422, 'GET')
            request(page, 403, 'GET', headers={'X-Test-Actor': 'unauthorized'})
            request(endpoint, 403, data={'uuid_factura': UUID}, headers={'Origin': 'https://other.invalid'})
            request(endpoint, 403, data={'uuid_factura': UUID}, headers={'X-Requested-With': ''})
            request(endpoint, 403, data={'uuid_factura': UUID}, headers={'X-Test-Actor': 'unauthorized'})
            request(endpoint, 415, data=b'{}', headers={'Content-Type': 'text/plain'})
            request(endpoint, 413, data=b'x' * 1025)
            request(endpoint, 422, data=b'not JSON')
            request(endpoint, 422, data=[])
            request(endpoint, 422, data={'uuid_factura': [UUID]})
            request(endpoint, 422, data={'uuid_factura': UUID, 'action': 'approve_rectification'})
            request(endpoint, 422, data={'uuid_factura': UUID, 'roles': ['ADMIN']})
            request(endpoint, 422, data={'uuid_factura': UUID, 'facts': 'must stay in browser'})
            request(endpoint, 422, data={'uuid_factura': UUID, 'num_visible': 'A2026/42'})
            request(endpoint, 422, data={'num_visible': ['A2026/42']})
            request(endpoint, 422, data={'num_visible': 'A2026/42', 'roles': ['ADMIN']})
            assert not (fixture / 'read-calls.log').exists(), 'Rejected request reached SIF'
            body, headers = request(page, 200, 'GET')
            assert 'id="treatment-search"' in body and 'frame-ancestors' in headers['Content-Security-Policy']
            data, _ = request(endpoint, 200, data={'uuid_factura': UUID})
            result = json.loads(data)
            assert result['invoice']['total'] == '100.00'
            assert result['lines'][0]['total'] == '100.00'
            assert result['invoice']['payment_state'] == 'PARTIALLY_PAID'
            assert result['invoice']['aeat_state'] == 'ACCEPTED'
            assert result['invoice']['aeat_record_state'] == 'REJECTED'
            assert result['invoice']['aeat_divergent'] is True
            assert result['fiscal_record'] == {'availability':'ROW_EXPOSED', 'state':'REJECTED',
                'type':'ALTA', 'created_at':'2026-10-24', 'sent_at':'2026-10-25'}
            assert result['decision']['executed'] is True
            assert all(value is False for value in result['capabilities'].values())
            assert '99999.99' not in data, 'Payment incorrectly exposed as refundable funds'
            assert result['relations']['rows'][0]['source_id'] == '9007199254740993'
            assert result['relations']['rows'][1]['resolution'] == 'RECTIFIED_ORIGIN'
            assert [row['allocated_amount'] for row in result['movements']['rows']] == ['70.00', '30.00']
            assert result['movements']['rows'][0]['payment_uuid'] == result['movements']['rows'][1]['payment_uuid']
            assert len(result['fiscal_family']['rows']) == 3
            assert result['invoice']['pdf_status'] == 'READY'
            assert result['documents']['rows'][0] == {'id':'17', 'invoice_uuid':UUID, 'type':'PDF',
                                                       'state':'READY', 'created_at':'2026-10-25'}
            assert len(result['documents']['rows']) == 3
            assert result['fiscal_family']['rows'][2]['original_uuid'] == '33333333-3333-4333-8333-333333333333'
            request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'mismatch'})
            request(endpoint, 403, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'denied'})
            assert len((fixture / 'read-calls.log').read_text().splitlines()) == 3
            data, _ = request(endpoint, 200, data={'num_visible': ' a2026/42 '})
            assert json.loads(data)['invoice']['uuid'] == UUID
            # Search may not choose the first candidate or use a partial result.
            for mode, expected in [('empty',404), ('ambiguous',409), ('truncated',409),
                                   ('bad-count',502), ('wrong-number',409), ('denied',403)]:
                before = (fixture / 'read-calls.log').read_text().count('VIEW')
                request(endpoint, expected, data={'num_visible': 'A2026/42'}, headers={'X-Test-Upstream': mode})
                assert (fixture / 'read-calls.log').read_text().count('VIEW') == before
            request(endpoint, 409, data={'num_visible': 'A2026/42'}, headers={'X-Test-Upstream': 'number-changed'})
            request(endpoint, 403, data={'num_visible': 'A2026/42'}, headers={'X-Test-Upstream': 'revoked'})
            request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'foreign-graph'})
            request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'bad-movements'})
            request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'foreign-family'})
            request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'self-family'})
            for mode in ['foreign-document', 'bad-document-id', 'bad-documents']:
                request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': mode})
            for mode in ['foreign-line', 'missing-line-owner', 'bad-lines', 'foreign-record', 'missing-record-owner', 'bad-record']:
                request(endpoint, 502, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': mode})
            for mode in ['unknown-execution', 'bad-execution-type']:
                data, _ = request(endpoint, 200, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': mode})
                assert json.loads(data)['decision']['executed'] is None
            data, _ = request(endpoint, 200, data={'uuid_factura': UUID}, headers={'X-Test-Upstream':'no-divergence-signal'})
            assert json.loads(data)['invoice']['aeat_divergent'] is None
            data, _ = request(endpoint, 200, data={'uuid_factura': UUID}, headers={'X-Test-Upstream':'explicit-null-aeat'})
            assert json.loads(data)['invoice']['aeat_state'] is None
            request(endpoint, 403, data={'uuid_factura': '22222222-2222-4222-8222-222222222222'}, headers={'X-Test-Upstream': 'deny-related'})
            data, _ = request(endpoint, 200, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'minimal'})
            minimal = json.loads(data)
            assert minimal['relations'] == {'availability':'EMPTY_PROJECTION', 'rows':[]}
            assert minimal['movements'] == {'availability':'EMPTY_PROJECTION', 'rows':[]}
            assert minimal['fiscal_family'] == {'availability':'EMPTY_PROJECTION', 'rows':[]}
            assert minimal['documents'] == {'availability':'EMPTY_PROJECTION', 'rows':[]}
            assert minimal['invoice']['pdf_status'] == 'READY'
            assert minimal['invoice']['payment_state'] == 'PARTIALLY_PAID'
            assert minimal['invoice']['aeat_state'] == 'ACCEPTED'
            assert minimal['invoice']['aeat_record_state'] is None and minimal['invoice']['aeat_divergent'] is None
            assert minimal['fiscal_record']['availability'] == 'NOT_EXPOSED' and minimal['fiscal_record']['state'] is None
            assert '70.00' not in data and '9007199254740993' not in data
            data, _ = request(endpoint, 200, data={'uuid_factura': UUID}, headers={'X-Test-Upstream': 'not-exposed'})
            assert json.loads(data)['movements']['availability'] == 'NOT_EXPOSED'
            assert json.loads(data)['fiscal_family']['availability'] == 'NOT_EXPOSED'
            assert json.loads(data)['documents']['availability'] == 'NOT_EXPOSED'
            assert json.loads(data)['invoice']['pdf_status'] is None
            document = '/ajax/alumnes/sifDocument.php'
            request(document, 503, data={'document_id':'17'}, headers={'X-Test-Document-Enabled':'0'})
            request(document, 405, 'GET')
            request(document, 403, data={'document_id':'17'}, headers={'Origin':'https://other.invalid'})
            request(document, 403, data={'document_id':'17'}, headers={'X-Requested-With':''})
            request(document, 403, data={'document_id':'17'}, headers={'X-Test-Actor':'unauthorized'})
            request(document, 422, data={'document_id':'2147483648'})
            assert not (fixture / 'document-calls.log').exists(), 'Rejected download reached client'
            pdf, response_headers = request(document, 200, data={'document_id':'17'})
            assert pdf.startswith('%PDF-') and response_headers['Content-Type'] == 'application/pdf'
            xml, response_headers = request(document, 200, data={'document_id':'18'})
            assert xml == '<synthetic />' and response_headers['Content-Type'] == 'application/xml'
            request(document, 403, data={'document_id':'17'}, headers={'X-Test-Document':'denied'})
            request(document, 409, data={'document_id':'17'}, headers={'X-Test-Document':'integrity'})
            request(document, 503, data={'document_id':'19'})
            assert (fixture / 'document-calls.log').read_text().splitlines() == ['17','18','17','17','19']
            before_browser = len((fixture / 'read-calls.log').read_text().splitlines())
            # Composition test: load the actual PHP page, CSS and JS against the
            # real proxy/gate. This catches missing AJAX headers and CSP mistakes
            # that separate JS fixtures and hand-written HTTP headers would miss.
            browser_script = r'''
const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async () => {
  const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium',
    headless:true,args:['--no-sandbox']});
  try {
    const page = await browser.newPage({extraHTTPHeaders:{'X-Test-Actor':'reader'}});
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    await page.goto(process.argv[1]+'/invoice-query-fixture.php');
    await page.getByRole('link', {name:'Revisar tractament d’una factura'}).click();
    assert.equal(await page.locator('#treatment-criterion').inputValue(), 'num_visible');
    await page.locator('#treatment-uuid').fill(' a2026/42 ');
    await page.locator('button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
    assert.match(await page.locator('#treatment-result').textContent(), /A2026\/42/);
    assert.match(await page.locator('#treatment-relations').textContent(), /9007199254740993/);
    assert.match(await page.locator('#treatment-movements').textContent(), /70.00/);
    assert.match(await page.locator('#treatment-movements').textContent(), /30.00/);
    assert.match(await page.locator('#treatment-invoice-details').textContent(), /PARTIALLY_PAID/);
    assert.match(await page.locator('#treatment-invoice-details').textContent(), /ACCEPTED/);
    assert.match(await page.locator('#treatment-invoice-details').textContent(), /REJECTED/);
    assert.equal(await page.locator('#treatment-aeat-divergence').count(), 1);
    assert.match(await page.locator('#treatment-fiscal-record').textContent(), /ALTA/);
    assert.match(await page.locator('#treatment-fiscal-record').textContent(), /2026-10-25/);
    assert.match(await page.locator('#treatment-documents').textContent(), /READY/);
    assert.equal(await page.locator('.treatment-document-download').count(), 1);
    const docRequests = [];
    page.on('request', r => { if (r.url().endsWith('/ajax/alumnes/sifDocument.php')) docRequests.push(r.postDataJSON()); });
    await page.locator('#treatment-facts').fill('LOCAL-DOCUMENT-REVIEW-FACTS');
    const [download] = await Promise.all([
      page.waitForEvent('download'), page.locator('.treatment-document-download[data-document-id="17"]').click()
    ]);
    assert.equal(download.suggestedFilename(), 'factura-document-17.pdf');
    assert.equal(await download.failure(), null);
    assert.equal(require('node:fs').readFileSync(await download.path(), 'utf8').startsWith('%PDF-1.4'), true);
    await page.waitForFunction(() => document.querySelector('#treatment-document-status').dataset.state === 'ready');
    assert.equal(await page.locator('#treatment-facts').inputValue(), 'LOCAL-DOCUMENT-REVIEW-FACTS');
    await page.setExtraHTTPHeaders({'X-Test-Actor':'reader', 'X-Test-Document':'denied'});
    await page.locator('.treatment-document-download').click();
    await page.waitForFunction(() => document.querySelector('#treatment-document-status').dataset.state === 'error');
    assert.match(await page.locator('#treatment-document-status').textContent(), /autorització/);
    assert.equal(await page.locator('#treatment-facts').inputValue(), 'LOCAL-DOCUMENT-REVIEW-FACTS');
    assert.deepEqual(docRequests, [{document_id:'17'}, {document_id:'17'}]);
    await page.setExtraHTTPHeaders({'X-Test-Actor':'reader'});
    await page.locator('#treatment-facts').fill('');
    const B = '22222222-2222-4222-8222-222222222222';
    await page.locator('#treatment-fiscal-family button[data-uuid="'+B+'"]').click();
    await page.waitForFunction(target => document.querySelector('#treatment-status').dataset.state === 'ready'
      && document.querySelector('#treatment-criterion').value === 'uuid_factura'
      && document.querySelector('#treatment-uuid').value === target
      && document.querySelector('#treatment-result').textContent.includes('R2026/7'), B);
    assert.equal(await page.locator('#treatment-criterion').inputValue(), 'uuid_factura');
    assert.equal(await page.locator('#treatment-uuid').inputValue(), B);
    await page.setExtraHTTPHeaders({'X-Test-Actor':'reader', 'X-Test-Upstream':'deny-related'});
    await page.locator('#treatment-fiscal-family button[data-uuid="11111111-1111-4111-8111-111111111111"]').first().click();
    await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
    await page.locator('#treatment-fiscal-family button[data-uuid="'+B+'"]').click();
    await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'error');
    assert.equal(await page.locator('#treatment-result').textContent(), '');
    await page.setExtraHTTPHeaders({'X-Test-Actor':'reader'});
    await page.locator('#treatment-criterion').selectOption('uuid_factura');
    await page.locator('#treatment-uuid').fill('11111111-1111-4111-8111-111111111111');
    await page.locator('button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
    assert.match(await page.locator('#treatment-result').textContent(), /A2026\/42/);
    assert.equal(await page.locator('#treatment-workflow-propose').isDisabled(), true);
    assert.equal(await page.locator('#treatment-workflow-approve').isDisabled(), true);
    await page.setExtraHTTPHeaders({'X-Test-Actor':'reader', 'X-Test-Upstream':'minimal'});
    await page.locator('button[type=submit]').click();
    await page.waitForFunction(() => document.querySelector('#treatment-status').dataset.state === 'ready');
    assert.match(await page.locator('#treatment-invoice-details').textContent(), /PARTIALLY_PAID/);
    assert.match(await page.locator('#treatment-invoice-details').textContent(), /ACCEPTED/);
    assert.equal(await page.locator('#treatment-aeat-divergence').count(), 0);
    assert.match(await page.locator('#treatment-fiscal-record').textContent(), /no està exposat/i);
    assert.equal(await page.locator('#treatment-fiscal-record dl').count(), 0);
    assert.equal(await page.locator('#treatment-workflow-propose').isDisabled(), true);
    assert.equal(await page.locator('main').evaluate(n => getComputedStyle(n).maxWidth), '1024px');
    assert.deepEqual(errors, []);
    console.log('PASS real Chromium + PHP page/proxy/gate/document download composition; fixture session and upstream');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode=1; });
'''
            subprocess.run(['node', '-e', browser_script, origin], cwd=ROOT.parent, check=True, timeout=30)
            assert len((fixture / 'read-calls.log').read_text().splitlines()) == before_browser + 7
            assert (fixture / 'document-calls.log').read_text().splitlines() == ['17','18','17','17','19','17','17']
            print(f'{passed} PASS / 0 FAIL; real HTTP, real read gate; fixture identity/SIF, no DB or fiscal mutation')
        finally:
            server.terminate()
            try:
                server.wait(timeout=10)
            except subprocess.TimeoutExpired:
                server.kill()
                server.wait(timeout=5)


if __name__ == '__main__':
    main()
