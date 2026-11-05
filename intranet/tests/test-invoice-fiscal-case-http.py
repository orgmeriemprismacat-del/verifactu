#!/usr/bin/env python3
"""Real UC-074 page/proxy/CSRF/client HTTP; only session+DB and SIF domain are fixtures.

The upstream independently verifies the actual HMAC bytes and header actor/roles.
No business mutation, external network, DB, release pin or operational flag changes.
"""
import hashlib
import hmac
import http.cookiejar
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import os
from pathlib import Path
import re
import shutil
import socket
import subprocess
import tempfile
import threading
import time
import urllib.error
import urllib.request
import uuid


ROOT = Path(__file__).resolve().parents[1]
PATH = '/api/factures/classify-correction.php'
ENDPOINT = '/ajax/alumnes/sifCasFiscal.php'
INVOICE = '11111111-1111-4111-8111-111111111111'
CASE = '22222222-2222-4222-8222-222222222222'
OPERATION = '33333333-3333-4333-8333-333333333333'
SECRET = 'synthetic-uc074-http-test-only-' * 3
FINGERPRINT = 'a' * 64


def blob(data):
    return hashlib.sha1(b'blob ' + str(len(data)).encode() + b'\0' + data).hexdigest()


class Upstream(BaseHTTPRequestHandler):
    calls = []
    failures = []
    mode = 'ok'

    def log_message(self, *_args):
        pass

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get('Content-Length', '0')))
        nonce = self.headers.get('X-SIF-Request-Id', '')
        actor = self.headers.get('X-SIF-Actor-Id', '')
        roles = self.headers.get('X-SIF-Actor-Roles', '')
        timestamp = self.headers.get('X-SIF-Timestamp', '')
        canonical = '\n'.join(['POST', self.path, timestamp, nonce, actor, roles,
                               hashlib.sha256(body).hexdigest()])
        expected = hmac.new(SECRET.encode(), canonical.encode(), hashlib.sha256).hexdigest()
        checks = [self.path == PATH, self.headers.get('X-SIF-Key-Id') == 'uc074-http-fixture',
                  actor == 'fixture-user', roles == '42', timestamp.isdigit(),
                  abs(time.time() - int(timestamp or '0')) < 30,
                  hmac.compare_digest(expected, self.headers.get('X-SIF-Signature', ''))]
        try:
            checks.append(uuid.UUID(nonce).version == 4)
            payload = json.loads(body)
        except (ValueError, json.JSONDecodeError):
            checks.append(False)
            payload = None
        self.calls.append({'payload': payload, 'nonce': nonce, 'actor': actor, 'roles': roles})
        if not all(checks):
            self.failures.append('Invalid independently verified signed request')
            self.reply(401, b'{"ok":false,"error":"PRIVATE HMAC diagnostic"}')
            return
        if self.mode == 'redirect':
            self.send_response(302)
            self.send_header('Location', '/forbidden-redirect-target')
            self.send_header('Content-Length', '0')
            self.end_headers()
            return
        if self.mode == 'oversized':
            self.reply(200, b'{"ok":true,"secret":"' + b'x' * 1048576 + b'"}')
            return
        if self.mode == 'invalid-json':
            self.reply(200, b'<html>PRIVATE INTERNAL HTML</html>')
            return
        if self.mode == 'list-json':
            self.reply(200, b'[{"ok":true}]')
            return
        if self.mode == 'conflict':
            self.reply(409, b'{"ok":false,"error":"PRIVATE SQL diagnostic"}')
            return
        if self.mode == 'denied':
            self.reply(403, b'{"ok":false,"error":"PRIVATE scope diagnostic"}')
            return
        state = 'EXECUTED' if payload['action'] == 'confirm_case' else 'PROPOSED'
        response = {'ok': True, 'case_uuid': CASE, 'state': state,
                    'uuid_factura': INVOICE, 'operation_request_id': OPERATION,
                    'policy_version': 'fixture-policy', 'expires_at': int(time.time()) + 600,
                    'proposal_fingerprint': FINGERPRINT,
                    'proposal': {'decision': 'NO_FISCAL_EFFECT', 'target_uc': 'UC-074',
                                 'reason_code': 'FIXTURE_REVIEW', 'justification': 'Synthetic proposal only',
                                 'display': {'summary': 'Synthetic proposal'}, 'available': True},
                    'result': None, 'capabilities': {'confirm': True}}
        self.reply(200, json.dumps(response).encode())

    def do_GET(self):
        self.failures.append('Unexpected redirect/follow-up GET')
        self.reply(500, b'PRIVATE REDIRECT TARGET')

    def reply(self, status, body):
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        try:
            self.wfile.write(body)
        except (BrokenPipeError, ConnectionResetError):
            # Expected when the bounded PHP client aborts a >1MiB response.
            pass


def main():
    passed = 0

    def check(condition, message):
        nonlocal passed
        if not condition:
            raise AssertionError(message)
        passed += 1

    upstream = ThreadingHTTPServer(('127.0.0.1', 0), Upstream)
    upstream.daemon_threads = True
    threading.Thread(target=upstream.serve_forever, daemon=True).start()
    upstream_origin = f'http://127.0.0.1:{upstream.server_port}'
    try:
        with tempfile.TemporaryDirectory(prefix='uc074-case-http-') as tmp:
            fixture = Path(tmp)
            files = ['InvoiceFiscalCaseAccess.php', 'InvoiceFiscalCaseClient.php', 'InvoiceFiscalCaseRequest.php',
                     'InvoiceTreatmentReviewRuntime.php', 'InvoiceTreatmentReview.php',
                     'InvoiceTreatmentContextProjection.php', 'Uc001ReadChannelGate.php',
                     'LegacyInvoiceMutationAuthorization.php', 'IntranetMutationCsrf.php',
                     'SifAuthenticatedActor.php', 'factura-tractament.php', 'ajax/alumnes/sifCasFiscal.php',
                     'js/invoice-treatment-review.js', 'js/invoice-treatment-workflow.js', 'js/invoice-fiscal-case.js',
                     'css/invoice-treatment-review.css']
            for name in files:
                (fixture / name).parent.mkdir(parents=True, exist_ok=True)
                browser_asset = name.startswith(('js/', 'css/'))
                source = ROOT / ('public/' + name if browser_asset else name)
                shutil.copyfile(source, fixture / name)
                if browser_asset:
                    canonical = fixture / 'public' / name
                    canonical.parent.mkdir(parents=True, exist_ok=True)
                    shutil.copyfile(source, canonical)
            (fixture / 'inc').mkdir()
            (fixture / 'sessions').mkdir()
            (fixture / 'inc/comprovarSessio.php').write_text('<?php /* synthetic session boundary */')
            (fixture / 'SifInternalApiClient.php').write_text('<?php final class SifInternalApiClient {}')
            (fixture / 'SifInvoiceReadContext.php').write_text('''<?php
final class SifInvoiceReadContext {
  static function authenticate(): array {
    if (($_SERVER['HTTP_X_TEST_ACTOR'] ?? '') !== 'fixture-user')
      throw new RuntimeException('PRIVATE session diagnostic', 401);
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    // Simulates refresh from usuaris on EVERY request, not a cached browser role.
    return ['fixture-user', [($_SERVER['HTTP_X_TEST_REAL_ROLE'] ?? '') === 'revoked' ? '7' : '42']];
  }
}
''')
            (fixture / 'ConnexioIntranet.php').write_text('''<?php
final class ConnexioIntranet {
  function connectarBD() {}
  function prepare($sql) {
    if ($sql !== 'SELECT ROLS_EDITAR FROM apartats WHERE URL = ? LIMIT 2')
      throw new RuntimeException('Unbounded policy query');
    return new FixtureStatement();
  }
  function closeStmt() {}
  function desconectarBD() {}
}
final class FixtureStatement {
  public int $num_rows = 1;
  private $bound;
  function bind_param($types, &$page) {
    if ($types !== 's' || $page !== '/alumnes/factura/') throw new RuntimeException('Wrong policy page');
  }
  function execute() { return true; }
  function store_result() {}
  function bind_result(&$value) { $this->bound =& $value; }
  function fetch() { $this->bound = '42'; return true; }
}
''')
            (fixture / 'csrf-fixture.php').write_text('''<?php
session_start(); require __DIR__.'/IntranetMutationCsrf.php';
if (isset($_GET['expire'])) $_SESSION['_sif_intranet_mutation_csrf']['uc074_workflow']['created_at'] = time()-7201;
header('Content-Type: application/json');
echo json_encode(['other_purpose'=>IntranetMutationCsrf::token('uc005_approve')]);
''')
            with socket.socket() as listener:
                listener.bind(('127.0.0.1', 0))
                port = listener.getsockname()[1]
            origin = f'http://127.0.0.1:{port}'
            settings = {
                'SIF_ENV': 'test', 'SIF_INTERNAL_API_ALLOW_HTTP': '1',
                'SIF_INTERNAL_API_URL': upstream_origin + '/api/factures/query.php',
                'SIF_INTERNAL_QUERY_API_URL': '', 'SIF_INTERNAL_UC074_API_URL': '',
                'SIF_INTERNAL_API_SIGNED_PATH': '/api/factures/query.php',
                'SIF_INTERNAL_UC074_SIGNED_PATH': '', 'SIF_INTERNAL_API_KEY_ID': 'uc074-http-fixture',
                'SIF_INTERNAL_API_SECRET': SECRET, 'INTRANET_ALLOWED_ORIGINS': origin,
                'SIF_UC001_INVOICE_PAGE_ENABLED': '1', 'SIF_UC007_QUERY_ENABLED': '1',
                'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB': blob((fixture / 'inc/comprovarSessio.php').read_bytes()),
                'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB': blob((fixture / 'SifInvoiceReadContext.php').read_bytes()),
            }
            router = fixture / 'router.php'
            router.write_text('<?php\n' + '\n'.join(
                'putenv(' + json.dumps(k + '=' + v) + ');' for k, v in settings.items()) + '''
putenv('SIF_UC074_WORKFLOW_UI_ENABLED='.($_SERVER['HTTP_X_TEST_ENABLED'] ?? '1'));
if (($_SERVER['HTTP_X_TEST_BAD_TARGET'] ?? '') === '1')
  putenv('SIF_INTERNAL_UC074_API_URL=http://127.0.0.1:9/not-the-fiscal-endpoint');
ini_set('session.save_path', __DIR__.'/sessions');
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
                        time.sleep(.05)
                else:
                    raise RuntimeError('PHP fixture server did not start')
                jar = http.cookiejar.CookieJar()
                opener = urllib.request.build_opener(urllib.request.ProxyHandler({}),
                                                     urllib.request.HTTPCookieProcessor(jar))
                headers = {'X-Test-Actor': 'fixture-user', 'Origin': origin,
                           'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/json'}

                def request(path, payload=None, changes=None, method=None):
                    selected = dict(headers)
                    for key, value in (changes or {}).items():
                        if value is None:
                            selected.pop(key, None)
                        else:
                            selected[key] = value
                    data = payload if isinstance(payload, bytes) else (
                        json.dumps(payload, ensure_ascii=False).encode() if payload is not None else None)
                    req = urllib.request.Request(origin + path, data=data, headers=selected,
                                                 method=method or ('POST' if data is not None else 'GET'))
                    try:
                        with opener.open(req, timeout=25) as response:
                            return response.status, response.headers, response.read()
                    except urllib.error.HTTPError as error:
                        return error.code, error.headers, error.read()

                status, _, body = request('/factura-tractament.php', changes={'X-Test-Enabled': '0'})
                check(status == 200 and b'uc074-workflow' not in body and b'invoice-fiscal-case.js' not in body,
                      'OFF default preserves the read page without workflow bootstrap')
                status, response_headers, body = request('/factura-tractament.php')
                match = re.search(rb'<meta name="uc074-workflow-csrf" content="([a-f0-9]{64})">', body)
                check(status == 200 and match is not None, 'Eligible page supplies purpose-scoped CSRF')
                csrf = match[1].decode()
                headers['X-CSRF-Token'] = csrf
                check(b'<meta name="uc074-workflow-enabled" content="1">' in body
                      and b'content="/ajax/alumnes/sifCasFiscal.php"' in body
                      and b'/js/invoice-fiscal-case.js?v=3' in body
                      and b'/js/invoice-treatment-review.js?v=10' in body
                      and b'/js/invoice-treatment-workflow.js?v=3' in body,
                      'Page composes fixed endpoint and versioned workflow/read assets')
                check("script-src 'self'" in response_headers.get('Content-Security-Policy', '')
                      and 'no-store' in response_headers.get('Cache-Control', ''), 'Page CSP and no-store retained')
                status, _, body = request('/factura-tractament.php', changes={'X-Test-Real-Role': 'revoked'})
                check(status == 200 and b'uc074-workflow' not in body, 'Read-only actor receives no mutation bootstrap')
                status, _, _ = request('/factura-tractament.php', changes={'X-Test-Bad-Target': '1'})
                check(status == 503, 'Page fails closed on misconfigured fixed fiscal target')

                proposal = {'action': 'propose_case', 'operation_request_id': OPERATION,
                            'uuid_factura': INVOICE, 'cause': 'NO_CHANGE_REVIEW',
                            'business_facts': 'Revisió sintètica amb factura immutable.',
                            'legal_basis': 'Justificació sintètica per a la prova.', 'details': {}}
                count = len(Upstream.calls)
                status, response_headers, body = request(ENDPOINT, proposal,
                    {'X-SIF-Actor-Id': 'browser-admin', 'X-SIF-Actor-Roles': 'ADMIN'})
                response = json.loads(body)
                check(status == 200 and response['case_uuid'] == CASE and response['ok'] is True,
                      'Real page session/CSRF/proxy/client composes propose response')
                check(len(Upstream.calls) == count + 1 and not Upstream.failures,
                      'Independent upstream validates exact request path/body/header HMAC')
                sent = Upstream.calls[-1]
                check(sent['actor'] == 'fixture-user' and sent['roles'] == '42',
                      'Browser actor/role headers never replace freshly authenticated identity')
                check(sent['payload']['source_type'] == 'INVOICE_REVIEW'
                      and sent['payload']['source_id'] == INVOICE and sent['payload']['details'] == {},
                      'Proxy binds source to invoice and preserves details as a JSON object')
                check('no-store' in response_headers.get('Cache-Control', '')
                      and response_headers.get('X-Content-Type-Options') == 'nosniff', 'Proxy privacy headers retained')
                status_payload = {'action': 'case_status', 'case_uuid': CASE}
                status, _, body = request(ENDPOINT, status_payload)
                check(status == 200 and json.loads(body)['case_uuid'] == CASE, 'Status uses only opaque case reference')
                check(len({call['nonce'] for call in Upstream.calls}) == len(Upstream.calls),
                      'Every signed HTTP command gets a fresh transport nonce')
                confirm = {'action': 'confirm_case', 'case_uuid': CASE,
                           'proposal_fingerprint': FINGERPRINT, 'confirmed': True}
                status, _, body = request(ENDPOINT, confirm)
                check(status == 200 and json.loads(body)['state'] == 'EXECUTED',
                      'Confirmation forwards bound case/fingerprint/explicit true only')
                check(Upstream.calls[-1]['payload'] == confirm,
                      'Confirmation cannot carry a replacement fiscal decision or invoice facts')

                denied = [
                    ('GET method', None, {}, 'GET', 405),
                    ('wrong content type', proposal, {'Content-Type': 'text/plain'}, None, 415),
                    ('disabled workflow', proposal, {'X-Test-Enabled': '0'}, None, 503),
                    ('missing session actor', proposal, {'X-Test-Actor': None}, None, 401),
                    ('freshly revoked real role', proposal, {'X-Test-Real-Role': 'revoked'}, None, 403),
                    ('wrong origin', proposal, {'Origin': 'https://attacker.invalid'}, None, 403),
                    ('missing origin', proposal, {'Origin': None}, None, 403),
                    ('conflicting referer', proposal, {'Referer': 'https://attacker.invalid/page'}, None, 403),
                    ('missing AJAX marker', proposal, {'X-Requested-With': None}, None, 403),
                    ('missing CSRF', proposal, {'X-CSRF-Token': None}, None, 403),
                    ('wrong CSRF', proposal, {'X-CSRF-Token': '0' * 64}, None, 403),
                    ('malformed CSRF', proposal, {'X-CSRF-Token': 'A' * 64}, None, 403),
                    ('oversized body', b'x' * 65537, {}, None, 413),
                    ('malformed JSON', b'{', {}, None, 422),
                    ('JSON list', b'[]', {}, None, 422),
                    ('browser URL injection', dict(proposal, api_url='https://attacker.invalid'), {}, None, 422),
                    ('browser source injection', dict(proposal, source_type='INSCRIPCIO'), {}, None, 422),
                    ('browser roles injection', dict(proposal, roles=['ADMIN']), {}, None, 422),
                    ('browser actor injection', dict(proposal, actor_id='browser-admin'), {}, None, 422),
                    ('browser decision injection', dict(proposal, decision='RECTIFICATION'), {}, None, 422),
                    ('confirmation replacement facts', dict(confirm, details={}), {}, None, 422),
                    ('confirmation false', dict(confirm, confirmed=False), {}, None, 422),
                    ('unapproved URL', proposal, {'X-Test-Bad-Target': '1'}, None, 503),
                ]
                for label, payload, changes, method, expected in denied:
                    count = len(Upstream.calls)
                    status, _, body = request(ENDPOINT, payload, changes, method)
                    check(status == expected and json.loads(body)['ok'] is False
                          and b'PRIVATE' not in body, label + ' rejects with bounded public error')
                    check(len(Upstream.calls) == count, label + ' makes no upstream call')

                for mode, expected in [('redirect', 502), ('oversized', 502), ('invalid-json', 502),
                                       ('list-json', 502), ('conflict', 409), ('denied', 403)]:
                    Upstream.mode = mode
                    count = len(Upstream.calls)
                    status, _, body = request(ENDPOINT, status_payload)
                    check(status == expected and json.loads(body)['ok'] is False and b'PRIVATE' not in body,
                          mode + ' response fails closed with normalized public error')
                    check(len(Upstream.calls) == count + 1, mode + ' never retries or follows redirects')
                Upstream.mode = 'ok'
                status, _, body = request('/csrf-fixture.php')
                other = json.loads(body)['other_purpose']
                count = len(Upstream.calls)
                status, _, body = request(ENDPOINT, proposal, {'X-CSRF-Token': other})
                check(status == 403 and len(Upstream.calls) == count, 'UC-005 scoped token cannot authorize UC-074')
                request('/csrf-fixture.php?expire=1')
                status, _, body = request(ENDPOINT, proposal)
                check(status == 403 and len(Upstream.calls) == count, 'Expired UC-074 token cannot reach canonical service')
                check(not Upstream.failures, 'All reached upstream commands satisfy independent HMAC verification')
            finally:
                server.terminate()
                try:
                    server.wait(timeout=10)
                except subprocess.TimeoutExpired:
                    server.kill()
                    server.wait(timeout=5)
    finally:
        upstream.shutdown()
        upstream.server_close()
    print(f'{passed} PASS / 0 FAIL; real page/proxy/origin/CSRF/fixed HMAC transport; fixture session/policy/SIF domain, no DB')


if __name__ == '__main__':
    main()
