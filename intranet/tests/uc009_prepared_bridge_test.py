#!/usr/bin/env python3
"""HTTP on loopback of the PREPARED body with access/client doubles only.

The real canonical entry remains 503. Never point this test at a deployed host.
"""
import http.client
import json
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time


def main():
    root = Path(__file__).resolve().parents[1]
    source = (root / 'ajax/sif/sifAeat.php').read_text()
    assert "'UC009_PANEL_PENDING_CUTOVER'" in source
    boundary = source.index('return;\n') + len('return;\n')
    php = shutil.which('php')
    assert php, 'PHP CLI required'
    with tempfile.TemporaryDirectory(prefix='uc009-bridge-') as temporary:
        fixture = Path(temporary)
        (fixture / 'ajax/sif').mkdir(parents=True)
        (fixture / 'ajax/sif/sifAeat.php').write_text('<?php\n' + source[boundary:])
        (fixture / 'SifAeatAccess.php').write_text('''<?php
final class SifAeatAccess {
    public static function open(): array {
        $status = (int) ($_SERVER['HTTP_X_FIXTURE_ACCESS'] ?? 0);
        if ($status) throw new RuntimeException('PRIVATE_ACCESS_DETAIL', $status);
        $_SESSION = ['sif_aeat_csrf' => 'fixture-csrf'];
        return ['user' => (object) ['fixture' => true]];
    }
    public static function persist(array $context): void {}
}
final class SifAuthenticatedActor {
    public static function fromUser($user): array { return ['server-staff', ['READ','RECONCILE']]; }
}
''')
        (fixture / 'SifInternalAeatClient.php').write_text('''<?php
final class SifInternalAeatClient {
    public function request(string $actor, array $roles, array $payload): array {
        if (isset($payload['fixture_throw'])) throw new RuntimeException('PRIVATE_CLIENT_DETAIL');
        return ['ok' => true, '_http_status' => (int) ($payload['fixture_status'] ?? 200),
            'actor' => $actor, 'roles' => $roles, 'payload' => $payload];
    }
}
''')
        with socket.socket() as listener:
            listener.bind(('127.0.0.1', 0))
            port = listener.getsockname()[1]
        with (fixture / 'server.log').open('w+') as log:
            server = subprocess.Popen([php, '-S', f'127.0.0.1:{port}', '-t', str(fixture)], stdout=log, stderr=log)
            try:
                deadline = time.monotonic() + 5
                while True:
                    try:
                        with socket.create_connection(('127.0.0.1', port), timeout=.1):
                            break
                    except OSError:
                        if server.poll() is not None or time.monotonic() >= deadline:
                            raise RuntimeError('Could not start isolated PHP fixture server')
                        time.sleep(.02)
                cases = [
                    ('GET', {}, 0, 405),
                    ('POST', {'action': 'summary', 'actor_id': 'browser-forged'}, 0, 200),
                    ('POST', {'action': 'detail', 'queue_id': 1}, 0, 200),
                    ('POST', {'action': 'unknown'}, 0, 400),
                    ('POST', '{invalid', 0, 400),
                    ('POST', {'action': 'reconcile', 'csrf_token': 'bad'}, 0, 403),
                    ('POST', {'action': 'reconcile', 'csrf_token': 'fixture-csrf'}, 0, 200),
                    ('POST', {'action': 'reconcile_evidence', 'csrf_token': 'fixture-csrf'}, 0, 200),
                    ('POST', {'action': 'summary', 'fixture_status': 401}, 0, 502),
                    ('POST', {'action': 'summary', 'fixture_status': 500}, 0, 502),
                    ('POST', {'action': 'summary', 'fixture_status': 0}, 0, 502),
                    ('POST', {'action': 'summary', 'fixture_throw': True}, 0, 500),
                    ('POST', {'action': 'summary'}, 401, 401),
                    ('POST', {'action': 'summary'}, 403, 403),
                    ('POST', {'action': 'summary'}, 503, 503),
                ]
                for method, payload, denial, expected in cases:
                    body = payload if isinstance(payload, str) else json.dumps(payload)
                    connection = http.client.HTTPConnection('127.0.0.1', port, timeout=3)
                    try:
                        connection.request(method, '/ajax/sif/sifAeat.php', body, {
                            'Content-Type': 'application/json', 'X-Fixture-Access': str(denial)})
                        response = connection.getresponse()
                        raw = response.read().decode()
                        result = json.loads(raw)
                        assert response.status == expected, (method, payload, response.status, expected)
                        assert 'PRIVATE_' not in raw, 'Internal exception detail leaked'
                        assert 'no-store' in response.getheader('Cache-Control', ''), 'Missing cache boundary'
                        if expected == 200:
                            assert result['actor'] == 'server-staff'
                            assert result['roles'] == ['READ', 'RECONCILE']
                            assert '_http_status' not in result
                            assert 'csrf_token' not in result['payload']
                        else:
                            assert result['ok'] is False
                            assert 'actor' not in result and 'payload' not in result
                    finally:
                        connection.close()
                print(f'UC-009 prepared bridge BODY ONLY: {len(cases)} HTTP cases PASS; loopback, access/client doubles, no SQL/SIF/AEAT')
            finally:
                server.terminate()
                try:
                    server.wait(timeout=3)
                except subprocess.TimeoutExpired:
                    server.kill()
                    server.wait(timeout=3)


if __name__ == '__main__':
    main()
