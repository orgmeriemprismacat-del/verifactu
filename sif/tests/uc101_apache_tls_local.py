#!/usr/bin/env python3
"""UC-101: Apache + mod_php HTTPS boundary in an isolated temporary copy.

No DB, public network, payment, certificate trust-store change, or repository
mutation. Requires Apache 2.4, mod_php, OpenSSL and an unprivileged PHP worker.
It tests synthetic TLS transport, NOT real hosting certificates or FastCGI.
"""
import getpass
import grp
import http.client
import json
import os
from pathlib import Path
import shutil
import socket
import ssl
import subprocess
import sys
import tempfile
import time

REPO = Path(__file__).resolve().parents[2]
APACHE = os.environ.get('APACHE_BINARY', '/usr/sbin/apache2')
MODULES = Path(os.environ.get('APACHE_MODULE_DIR', '/usr/lib/apache2/modules'))
PHP_MODULE = Path(os.environ.get('PHP_APACHE_MODULE', str(MODULES / 'libphp8.4.so')))
CHECKED_FILES = (
    'sif/config/load-runtime-secrets.php',
    'sif/src/Http/PayWebRouter.php',
    'sif/src/autoload.php',
    'sif/public/api/factures/issue.php',
    'sif/public/api/redsys/callback.php',
    'sif/public/.htaccess',
)
PASSED = 0


def check(condition, label):
    global PASSED
    PASSED += 1
    if not condition:
        raise AssertionError(f'{label} (assertion {PASSED})')


def free_port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def setup_source(temp):
    app = temp / 'app'
    for relative in CHECKED_FILES:
        dest = app / relative
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copy2(REPO / relative, dest)
    docroot = app / 'sif/public'
    (app / 'sif/config/sif.php').write_text(
        "<?php\nrequire __DIR__ . '/load-runtime-secrets.php';\n"
        "file_put_contents((string)getenv('UC101_SENTINEL'), 'CALLED');\n"
        "throw new RuntimeException('UC101_SYNTHETIC_NO_DATABASE');\n"
    )
    probe = docroot / 'api/__uc101_probe.php'
    probe.write_text(
        "<?php require dirname(__DIR__, 2) . '/config/load-runtime-secrets.php'; "
        "header('Content-Type: application/json'); "
        "echo json_encode(['environment'=>getenv('SIF_ENV')]);"
    )
    (docroot / 'dump.sql').write_text('MUST_NEVER_BE_SERVED')
    return docroot


def request(host, url, *, port, ssl_port, method='GET', secure=True, body=b''):
    if secure:
        connection = http.client.HTTPSConnection('127.0.0.1', ssl_port,
            context=ssl._create_unverified_context(), timeout=4)
    else:
        connection = http.client.HTTPConnection('127.0.0.1', port, timeout=4)
    try:
        connection.request(method, url, body, {
            'Host': host, 'Content-Type': 'application/x-www-form-urlencoded'})
        response = connection.getresponse()
        return (response.status,
            {key.lower(): value for key, value in response.getheaders()},
            response.read().decode('utf-8', 'replace'))
    finally:
        connection.close()


def run():
    if not (Path(APACHE).is_file() and PHP_MODULE.is_file()):
        raise RuntimeError('Apache/mod_php test runtime unavailable; do not record PASS')
    with tempfile.TemporaryDirectory(prefix='uc101_apache_tls_') as folder:
        temp = Path(folder)
        docroot = setup_source(temp)
        cert, key = temp / 'synthetic.crt', temp / 'synthetic.key'
        subprocess.run(['openssl', 'req', '-x509', '-newkey', 'rsa:2048',
            '-nodes', '-days', '1', '-subj', '/CN=pay-dev.prisma.cat',
            '-keyout', str(key), '-out', str(cert)],
            check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        port, ssl_port = free_port(), free_port()
        modules = ('mpm_prefork', 'authz_core', 'authz_host', 'access_compat',
            'mime', 'dir', 'alias', 'headers', 'rewrite', 'env', 'setenvif',
            'ssl', 'socache_shmcb')
        loaded = '\n'.join(f'LoadModule {module}_module "{MODULES / ("mod_" + module + ".so")}"'
            for module in modules)
        user = os.environ.get('UC101_APACHE_USER', 'oai' if os.geteuid() == 0 else getpass.getuser())
        group = os.environ.get('UC101_APACHE_GROUP', 'oai' if os.geteuid() == 0 else grp.getgrgid(os.getgid()).gr_name)
        conf = temp / 'apache.conf'
        conf.write_text(f'''ServerRoot "{temp}"
ServerName localhost
PidFile "{temp / 'apache.pid'}"
Listen 127.0.0.1:{port}
Listen 127.0.0.1:{ssl_port}
ServerAdmin devnull@example.invalid
ErrorLog "{temp / 'error.log'}"
LogLevel warn
User {user}
Group {group}
TypesConfig "{temp / 'mime.types'}"
{loaded}
LoadModule php_module "{PHP_MODULE}"
<Directory />
    Require all denied
</Directory>
<Directory "{docroot}">
    Options FollowSymLinks
    Require all granted
    AllowOverride All
</Directory>
<FilesMatch "\\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
<VirtualHost 127.0.0.1:{port}>
    ServerName pay-dev.prisma.cat
    ServerAlias pay.prisma.cat pay-pre.prisma.cat pay-test.prisma.cat
    DocumentRoot "{docroot}"
    AllowEncodedSlashes NoDecode
    SetEnv SIF_ENV development
</VirtualHost>
<VirtualHost 127.0.0.1:{ssl_port}>
    ServerName pay-dev.prisma.cat
    ServerAlias pay.prisma.cat pay-pre.prisma.cat pay-test.prisma.cat
    DocumentRoot "{docroot}"
    AllowEncodedSlashes NoDecode
    SSLEngine On
    SSLCertificateFile "{cert}"
    SSLCertificateKeyFile "{key}"
    SetEnv SIF_ENV development
</VirtualHost>
''')
        (temp / 'mime.types').write_text('text/html html\ntext/plain txt\n')
        # Apache workers must be able to traverse the temporary fixture.
        os.chmod(temp, 0o755)
        os.chmod(temp / 'app', 0o755)
        os.chmod(temp / 'app/sif', 0o755)
        os.chmod(temp / 'app/sif/public', 0o755)
        os.chmod(cert, 0o644)
        os.chmod(key, 0o644)
        marker = temp / 'synthetic_marker'
        env = {**os.environ, 'SIF_RUNTIME_SECRETS_FILE': str(temp / 'missing.ini'),
            'UC101_SENTINEL': str(marker)}
        syntax = subprocess.run([APACHE, '-t', '-f', str(conf)],
            env=env, capture_output=True, text=True)
        check(syntax.returncode == 0,
            'Apache syntax: ' + syntax.stderr[-250:])
        process = subprocess.Popen([APACHE, '-X', '-f', str(conf)],
            env=env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        def call(host, url, **params):
            return request(host, url, port=port, ssl_port=ssl_port, **params)
        try:
            for _ in range(40):
                try:
                    call('pay-dev.prisma.cat', '/api/__uc101_probe.php')
                    break
                except OSError:
                    time.sleep(.1)
            else:
                raise RuntimeError('Local Apache startup failed')
            host = 'pay-dev.prisma.cat'
            status, headers, body = call(host, '/api/__uc101_probe.php')
            check(status == 200, f'correct TLS Host: {status} {body[:100]}')
            check(json.loads(body)['environment'] == 'development', 'SIF_ENV in mod_php')
            for wrong in ('pay.prisma.cat', 'pay-pre.prisma.cat', 'pay-test.prisma.cat'):
                status, headers, body = call(wrong, '/api/__uc101_probe.php')
                check(status == 421, 'other PAY alias rejected by PHP')
                check('location' not in headers, 'no cross-environment redirect')
                check('set-cookie' not in headers, 'no token cookie')
                check('no-store' in headers.get('cache-control', ''), 'security cache header')
            for url in ('/dump.sql', '/private/config/runtime-secrets.ini',
                '/.env', '/config/sif.php'):
                status, headers, body = call(host, url)
                check(status == 404, 'sensitive route is not served: '+url)
                check('MUST_NEVER' not in body, 'secret fixture is not returned')
            url = '/confirmacio/a%2Bb%2Fc%3D?token=x%2B%2F'
            status, headers, body = call(host, url, secure=False)
            check(status == 302, 'HTTP GET redirects to HTTPS')
            check(headers.get('location', '').startswith('https://pay-dev.prisma.cat/'),
                'known redirect origin')
            status, headers, body = call(host, url, secure=False, method='POST', body=b'a=1')
            check(status == 400, 'HTTP POST rejected without downgrade')
            check('location' not in headers, 'POST not redirected')
            for wrong in ('unknown.invalid', 'pay.prisma.cat.evil.invalid'):
                status, headers, body = call(wrong, '/api/__uc101_probe.php')
                check(status == 400, 'non-PAY Host rejected by Apache')
            for endpoint, body in (
                ('/api/factures/issue.php', b'synthetic=1'),
                ('/api/redsys/callback.php',
                    b'Ds_SignatureVersion=HMAC_SHA256_V1&'
                    b'Ds_MerchantParameters=synthetic&Ds_Signature=synthetic'),
            ):
                marker.unlink(missing_ok=True)
                status, headers, response = call('pay.prisma.cat', endpoint,
                    method='POST', body=body)
                check(status == 421, 'native endpoint rejects cross-environment Host')
                check(not marker.exists(), 'native endpoint never enters business fixture')
            print(f'UC-101 synthetic Apache/TLS: {PASSED} PASS, 0 FAIL '
                  '(real Apache+mod_php, temporary certificate, no DB/hosting)')
        finally:
            process.terminate()
            try:
                process.communicate(timeout=3)
            except subprocess.TimeoutExpired:
                process.kill()
                process.communicate()


if __name__ == '__main__':
    run()
