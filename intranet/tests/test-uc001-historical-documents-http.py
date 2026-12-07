#!/usr/bin/env python3
"""Real PHP endpoints, SHA gate, role resolver and signed clients; FAKE session/SIF.

All HTTP stays on 127.0.0.1. No MySQL, stored invoices, SMTP or AEAT.
Use --browser for the optional Playwright UI checks against this same fixture.
"""
import hashlib
import hmac
import json
import os
from pathlib import Path
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time
import urllib.error
import urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

SOURCE = Path(__file__).resolve().parents[1]
UUID = '11111111-1111-4111-8111-111111111111'
PDF = b'%PDF-1.4\nsynthetic fixture only\n%%EOF\n'
SECRET = 'uc001-synthetic-hmac-not-a-real-secret-20261016'
STATE = {'mode': 'ok', 'calls': [], 'nonces': set(), 'signature_errors': []}


class SifFixture(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
        canonical = '\n'.join(['POST', self.path, self.headers.get('X-SIF-Timestamp', ''),
            self.headers.get('X-SIF-Request-Id', ''), self.headers.get('X-SIF-Actor-Id', ''),
            self.headers.get('X-SIF-Actor-Roles', ''), hashlib.sha256(body).hexdigest()])
        nonce = self.headers.get('X-SIF-Request-Id')
        valid = (self.headers.get('X-SIF-Key-Id') == 'fixture'
            and self.headers.get('X-SIF-Actor-Id') == 'qa-actor'
            and self.headers.get('X-SIF-Actor-Roles') == 'FULL'
            and abs(time.time() - int(self.headers.get('X-SIF-Timestamp', 0))) < 300
            and nonce and nonce not in STATE['nonces']
            and hmac.compare_digest(self.headers.get('X-SIF-Signature', ''),
                hmac.new(SECRET.encode(), canonical.encode(), hashlib.sha256).hexdigest()))
        if not valid:
            STATE['signature_errors'].append(self.path)
            self.respond(401, {'ok': False})
            return
        STATE['nonces'].add(nonce)
        payload = json.loads(body)
        STATE['calls'].append((self.path, payload))
        mode = STATE['mode']
        invoice = {'uuid_factura': UUID, 'num_visible': 'A2024/000123', 'is_historical': True,
            'estat_factura': 'HISTORICAL', 'estat_aeat': 'NO_VERIFACTU', 'source_channel': 'MIGRACIO'}
        if self.path == '/api/factures/query.php':
            if payload.get('action') == 'search':
                assert payload.get('limit') == 2 and set(payload.get('criteria', {})) == {'num_visible'}
                number = payload['criteria']['num_visible']
                rows = [] if mode == 'missing' or number != invoice['num_visible'] else [invoice]
                if mode == 'duplicate':
                    rows = [invoice, invoice]
                if mode == 'outage':
                    self.respond(503, {'ok': False, 'error': 'private upstream detail must not reach browser'})
                else:
                    self.respond(200, {'ok': True, 'results': rows, 'count': len(rows), 'has_more': mode == 'partial'})
            elif payload.get('action') == 'view' and payload.get('uuid_factura') == UUID:
                documents = [] if mode == 'no_pdf' else [{'ID': 17, 'UUID_FACTURA': UUID, 'TIPUS': 'PDF', 'ESTAT': 'ARCHIVED'}]
                self.respond(200, {'ok': True, 'invoice': invoice, 'documents': documents})
            else:
                raise AssertionError('No writes, emissions, arbitrary UUIDs or payment actions allowed')
        elif self.path == '/api/documents/download.php':
            assert payload == {'document_id': 17}
            if mode == 'hash_conflict':
                self.respond(409, {'ok': False})
                return
            self.send_response(200)
            self.send_header('Content-Type', 'application/pdf')
            self.send_header('X-SIF-Document-Id', '99' if mode == 'wrong_doc' else '17')
            self.send_header('X-SIF-Document-Type', 'PDF')
            self.send_header('X-SIF-Invoice-UUID', UUID)
            self.send_header('Content-Length', str(len(PDF)))
            self.end_headers()
            self.wfile.write(PDF)
        else:
            raise AssertionError('Unexpected SIF route')

    def respond(self, status, data):
        body = json.dumps(data).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        self.wfile.write(body)


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def blob(path):
    body = path.read_bytes()
    return hashlib.sha1(b'blob ' + str(len(body)).encode() + b'\0' + body).hexdigest()


def main():
    passed = 0
    server = ThreadingHTTPServer(('127.0.0.1', 0), SifFixture)
    thread = threading.Thread(target=server.serve_forever, daemon=True)
    thread.start()
    proc = None
    try:
        with tempfile.TemporaryDirectory(prefix='uc001-historical-documents-') as tmp:
            root = Path(tmp) / 'intranet'
            paths = ['Uc001HistoricalDocumentRuntime.php', 'Uc001HistoricalDocumentReader.php',
                'Uc001ReadChannelGate.php', 'LegacyInvoiceMutationAuthorization.php',
                'SifInternalApiClient.php', 'SifInternalDocumentClient.php',
                'Uc001HistoricalFullReadGate.php', 'factures-historiques.php',
                'ajax/alumnes/sifDocumentsHistorics.php', 'js/uc001-historical-documents.js',
                'css/uc001-historical-documents.css']
            for relative in paths:
                target = root / relative
                target.parent.mkdir(parents=True, exist_ok=True)
                browser_asset = relative.startswith(('js/', 'css/'))
                source_file = SOURCE / ('public/' + relative if browser_asset else relative)
                shutil.copyfile(source_file, target)
                if browser_asset:
                    canonical = root / 'public' / relative
                    canonical.parent.mkdir(parents=True, exist_ok=True)
                    shutil.copyfile(source_file, canonical)
            assert not (Path(tmp) / 'sif').exists(), 'INTRANET fixture must not bundle PAY source'\n            context = root / 'SifInvoiceReadContext.php'
            context.write_text('''<?php
class SifInvoiceReadContext {
    public static function authenticate(): array {
        $role = $_SERVER['HTTP_X_FAKE_ROLE'] ?? '';
        if ($role === '') throw new RuntimeException('missing fake session', 401);
        return ['qa-actor', [$role]];
    }
}
''')
            (root / 'inc').mkdir()
            (root / 'inc/comprovarSessio.php').write_text('<?php // FAKE bootstrap: no actual session or DB.\n')
            port = free_port()
            base = 'http://127.0.0.1:' + str(port)
            upstream = 'http://127.0.0.1:' + str(server.server_port)
            env = dict(os.environ)
            env.update({'SIF_ENV': 'test', 'SIF_INTERNAL_API_ALLOW_HTTP': '1',
                'SIF_INTERNAL_API_URL': upstream + '/api/factures/query.php',
                'SIF_INTERNAL_API_SIGNED_PATH': '/api/factures/query.php',
                'SIF_INTERNAL_DOCUMENT_API_URL': upstream + '/api/documents/download.php',
                'SIF_INTERNAL_DOCUMENT_SIGNED_PATH': '/api/documents/download.php',
                'SIF_INTERNAL_API_KEY_ID': 'fixture', 'SIF_INTERNAL_API_SECRET': SECRET,
                'SIF_INVOICE_FULL_READ_ROLES': 'FULL', 'SIF_INVOICE_MINIMAL_READ_ROLES': 'MINIMAL',
                'INTRANET_ALLOWED_ORIGINS': base,
                'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB': blob(root / 'inc/comprovarSessio.php'),
                'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB': blob(context)})
            flags = ['SIF_UC001_INVOICE_PAGE_ENABLED', 'SIF_UC007_QUERY_ENABLED', 'SIF_UC080_DOCUMENT_ENABLED']

            def stop():
                nonlocal proc
                if proc:
                    proc.terminate()
                    try:
                        proc.wait(timeout=3)
                    except subprocess.TimeoutExpired:
                        proc.kill()
                        proc.wait()
                    proc = None

            def start(enabled):
                nonlocal proc
                stop()
                env.update({flag: '1' if enabled else '0' for flag in flags})
                proc = subprocess.Popen(['php', '-S', '127.0.0.1:' + str(port), '-t', str(root)],
                    env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                for _ in range(100):
                    try:
                        with socket.create_connection(('127.0.0.1', port), timeout=.05):
                            return
                    except OSError:
                        time.sleep(.02)
                raise RuntimeError('Local PHP fixture did not start')

            def check(name, expected, payload=None, *, path='/ajax/alumnes/sifDocumentsHistorics.php', method='POST', role='FULL', origin=True, xhr=True):
                nonlocal passed
                headers = {'Content-Type': 'application/json', 'X-Fake-Role': role}
                if origin:
                    headers['Origin'] = base if origin is True else origin
                if xhr:
                    headers['X-Requested-With'] = 'XMLHttpRequest'
                request = urllib.request.Request(base + path, data=json.dumps(payload).encode() if method == 'POST' else None,
                    headers=headers, method=method)
                try:
                    response = urllib.request.urlopen(request, timeout=5)
                except urllib.error.HTTPError as error:
                    response = error
                with response:
                    body = response.read()
                    assert response.status == expected, (name, response.status, body)
                    assert 'no-store' in response.headers['Cache-Control']
                    assert b'private upstream detail' not in body and b'Traceback' not in body
                    if response.headers.get('Content-Type', '').startswith('application/pdf'):
                        assert body == PDF and response.headers.get('Content-Disposition') == 'attachment; filename="factura-historica-17.pdf"'
                    elif expected != 200 or method == 'POST':
                        data = json.loads(body)
                        assert data['ok'] is (expected == 200)
                        assert '_uuid' not in data
                    else:
                        assert b'historical-search' in body and b'uc001-historical-documents.js' in body
                        assert "script-src 'self'" in response.headers['Content-Security-Policy']
                passed += 1
                print('PASS', name, 'HTTP', expected)

            try:
                find = {'action': 'find', 'number': 'A2024/000123'}
                download = {'action': 'download', 'number': 'A2024/000123', 'document_id': 17}
                start(False)
                check('disabled page', 503, path='/factures-historiques.php', method='GET')
                check('disabled reader', 503, find)
                assert STATE['calls'] == []
                start(True)
                check('authorized page', 200, path='/factures-historiques.php', method='GET')
                check('page POST forbidden', 405, find, path='/factures-historiques.php')
                check('reader GET forbidden', 405, method='GET')
                for name, kwargs, code in [('missing actor', {'role': ''}, 401),
                    ('minimal role', {'role': 'MINIMAL'}, 403), ('wrong origin', {'origin': 'https://foreign.invalid'}, 403),
                    ('no origin', {'origin': False}, 403), ('no AJAX marker', {'xhr': False}, 403)]:
                    before = len(STATE['calls'])
                    check(name, code, find, **kwargs)
                    assert len(STATE['calls']) == before
                check('exact-number metadata lookup', 200, find)
                check('custodied PDF bytes via signed clients', 200, download)
                check('arbitrary document ID rejected', 404, {**download, 'document_id': 99})
                check('array invoice number rejected', 422, {**find, 'number': []})
                check('caller actor injection rejected', 422, {**find, 'actor_id': 'someone-else'})
                check('unknown action rejected', 422, {**find, 'action': 'issue'})
                for mode, code in [('duplicate', 409), ('partial', 409), ('missing', 404), ('outage', 503)]:
                    STATE['mode'] = mode
                    check(mode, code, find)
                STATE['mode'] = 'no_pdf'
                check('known history without PDF', 200, find)
                before = sum(path.endswith('/download.php') for path, _ in STATE['calls'])
                check('missing PDF is not generated', 404, download)
                assert sum(path.endswith('/download.php') for path, _ in STATE['calls']) == before
                for mode, code in [('wrong_doc', 502), ('hash_conflict', 409)]:
                    STATE['mode'] = mode
                    check(mode, code, download)
                STATE['mode'] = 'ok'
                original = context.read_bytes()
                context.write_bytes(original + b'\n// tampered fixture\n')
                check('changed session pin rejected', 503, find)
                context.write_bytes(original)
                check('restored session pin', 200, find)
                assert not STATE['signature_errors'], STATE['signature_errors']
                assert all(path in ['/api/factures/query.php', '/api/documents/download.php'] for path, _ in STATE['calls'])
                print('PASS real-client HMAC, fresh nonces and read-only route allowlist:', len(STATE['calls']), 'requests')
                if '--browser' in sys.argv:
                    browser_env = dict(os.environ, UC001_HISTORY_TEST_BASE_URL=base)
                    subprocess.run(['node', str(SOURCE / 'tests/uc001_historical_documents_browser.cjs')],
                        env=browser_env, check=True, timeout=60)
            finally:
                stop()
    finally:
        if proc:
            proc.terminate()
            proc.wait(timeout=3)
        server.shutdown()
        server.server_close()
        thread.join(timeout=3)
    print(f'Historical document HTTP: {passed} PASS / 0 FAIL; fake session and fake SIF; no MySQL or external services')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
