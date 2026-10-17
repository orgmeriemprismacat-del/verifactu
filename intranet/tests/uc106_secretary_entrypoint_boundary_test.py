"""UC-106 Secretary payment link: execute the real PHP page with private stubs.

Run: python3 intranet/tests/uc106_secretary_entrypoint_boundary_test.py
Requires PHP CLI, no Moodle, live web database, FTP, Redsys or real students.
"""
from pathlib import Path
import os
import re
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
php = shutil.which('php')
if not php:
    raise SystemExit('PHP CLI unavailable')
checks = 0


def check(value, label):
    global checks
    if not value:
        raise AssertionError('UC106 Secretary fixture FAIL: ' + label)
    checks += 1


with tempfile.TemporaryDirectory(prefix='uc106-secretary-') as tmp:
    base = Path(tmp)
    intranet = base / 'intranet'
    private = base / 'web-private'
    (intranet / 'nested-public').mkdir(parents=True)
    (private / 'inc').mkdir(parents=True)
    shutil.copyfile(root / 'intranet/enllac-pagament-curs.php',
                    intranet / 'enllac-pagament-curs.php')
    auth = intranet / 'LegacyInvoiceReadContext.php'
    auth.write_text('''<?php
final class LegacyInvoiceReadContext {
    public static function open(string $page): array {
        if ($page !== '/alumnes/mostrar-alumne/') throw new RuntimeException('WRONG_PERMISSION', 403);
        if (getenv('FIXTURE_AUTH') !== '1') throw new RuntimeException('PRIVATE_AUTH_DETAIL', 401);
        if (getenv('FIXTURE_ROLE') !== '1') throw new RuntimeException('PRIVATE_ROLE_DETAIL', 403);
        return [];
    }
}
''', encoding='utf8')
    bridge = private / 'inc/ExistingCoursePaymentAccess.php'
    bridge.write_text('''<?php
final class FixtureCourseConnection { public function close(): void {} }
final class ExistingCoursePaymentAccess {
    public static function idpag(mixed $id): string {
        if (!is_string($id) || !preg_match('/^[1-9][0-9]*$/D', $id))
            throw new RuntimeException('PRIVATE_INVALID_ID', 409);
        return $id;
    }
    public static function connect(): FixtureCourseConnection { return new FixtureCourseConnection(); }
    public static function secretaryLink(FixtureCourseConnection $db, string $id): string {
        if ($id === '999') throw new RuntimeException('PRIVATE_NOT_PAYABLE', 409);
        return 'https://pay-dev.prisma.cat/pagament/#v1.201.' . $id . '.9999999999.' . str_repeat('A', 43);
    }
}
''', encoding='utf8')
    for name in ['CourseCheckoutToken.php', 'inc/PrismaPayUrls.php', 'inc/WebDatabaseConfig.php']:
        p = private / name
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_text('<?php\n', encoding='utf8')
    runner = base / 'run.php'
    runner.write_text('''<?php
$_SERVER['REQUEST_METHOD'] = (string)getenv('FIXTURE_METHOD');
$_GET = [];
if (getenv('FIXTURE_ID') !== '__ABSENT__') $_GET['idInsc'] = getenv('FIXTURE_ID');
register_shutdown_function(static function (): void {
    $status = http_response_code();
    echo "\n<!-- UC106_META:" . (is_int($status) ? $status : 200)
        . ':' . (class_exists('LegacyInvoiceReadContext', false) ? '1' : '0')
        . ':' . (class_exists('ExistingCoursePaymentAccess', false) ? '1' : '0') . ' -->';
});
require (string)getenv('FIXTURE_PAGE');
''', encoding='utf8')
    env = dict(os.environ)
    env.update(FIXTURE_PAGE=str(intranet / 'enllac-pagament-curs.php'),
               FIXTURE_METHOD='GET', FIXTURE_ID='__ABSENT__',
               FIXTURE_AUTH='1', FIXTURE_ROLE='1',
               PRISMA_COURSE_ACCESS_CODE_ROOT=str(private))
    marker = re.compile(r'\n<!-- UC106_META:(\d+):([01]):([01]) -->\s*$')

    def render(**changes):
        e = dict(env)
        e.update({name: str(value) for name, value in changes.items()})
        process = subprocess.run([php, '-n', str(runner)], env=e, capture_output=True,
                                 text=True, timeout=10)
        check(process.returncode == 0 and process.stderr == '',
              'no PHP error or fatal: ' + repr(changes) + ' / ' + process.stderr[:180])
        m = marker.search(process.stdout)
        check(m is not None, 'shutdown metadata returned')
        return int(m.group(1)), m.group(2) == '1', m.group(3) == '1', process.stdout[:m.start()]

    status, has_auth, has_bridge, body = render()
    check((status, has_auth, has_bridge) == (200, True, True), 'authorized Secretary GET')
    check('Enllaç de pagament del curs' in body and '/confirmacio-matricula.php' in body,
          'original Secretary page and UC107 route retained')
    status, has_auth, has_bridge, body = render(FIXTURE_ID='101')
    check(status == 200 and has_auth and has_bridge, 'authorized original enrollment')
    check('https://pay-dev.prisma.cat/pagament/#v1.201.101.' in body,
          'original enrollment handoff, not a new registration')
    check('rel="noreferrer"' in body, 'token-bearing link suppresses referrer')

    for method in ('POST', 'PUT', 'DELETE', 'HEAD', 'PATCH', 'get', ''):
        status, has_auth, has_bridge, body = render(FIXTURE_METHOD=method)
        check(status == 405 and not has_auth and not has_bridge,
              method + ' rejected before session and WEB bridge')
        check('No es pot obtenir' in body, method + ' generic response')
    for role, auth_allowed, expected in (('1', '0', 401), ('0', '1', 403)):
        status, has_auth, has_bridge, body = render(FIXTURE_ROLE=role, FIXTURE_AUTH=auth_allowed)
        check(status == expected and has_auth and not has_bridge, 'denied principal before private WEB code')
        check('PRIVATE_' not in body, 'auth/role exception is private')

    saved_auth = auth.read_bytes()
    for kind, bad_content in (('missing', None), ('malformed', b'<?php invalid syntax ? ?\n')):
        if bad_content is None:
            auth.unlink()
        else:
            auth.write_bytes(bad_content)
        try:
            status, has_auth, has_bridge, body = render()
            check(status == 503 and not has_auth and not has_bridge,
                  kind + ' Secretary session helper safe 503')
            check('ParseError' not in body and 'PRIVATE_' not in body, 'no leaked error')
        finally:
            auth.write_bytes(saved_auth)

    alias = base / 'outside-alias-to-public'
    alias.symlink_to(intranet, target_is_directory=True)
    for bad_root in (str(intranet), str(intranet / 'nested-public'),
                     str(alias), str(base / 'missing-root'), 'relative-root'):
        status, has_auth, has_bridge, body = render(PRISMA_COURSE_ACCESS_CODE_ROOT=bad_root)
        check(status == 503 and has_auth and not has_bridge, 'public/missing WEB root blocked')
        check('PRIVATE_' not in body, 'no internal WEB disclosure')

    saved_bridge = bridge.read_bytes()
    for kind, bad_content in (('missing', None), ('malformed', b'<?php broken ? ? !\n')):
        if bad_content is None:
            bridge.unlink()
        else:
            bridge.write_bytes(bad_content)
        try:
            status, has_auth, has_bridge, body = render()
            check(status == 503 and has_auth and not has_bridge, kind + ' private WEB helper safe 503')
            check('ParseError' not in body and 'PRIVATE_' not in body, kind + ' no parser/error details')
        finally:
            bridge.write_bytes(saved_bridge)

    url_helper = private / 'inc/PrismaPayUrls.php'
    saved_url = url_helper.read_bytes()
    url_helper.unlink()
    try:
        status, has_auth, has_bridge, body = render()
        check(status == 503 and has_auth and not has_bridge, 'missing WEB dependency denied')
    finally:
        url_helper.write_bytes(saved_url)

    # A file-level symlink can point into the public intranet even when
    # the private directory itself is correctly outside DocumentRoot.
    public_trap = intranet / 'nested-public' / 'unsafe-payment-helper.php'
    marker_file = base / 'unexpected-php-execution.txt'
    public_trap.write_text(
        "<?php file_put_contents(getenv('UC106_FIXTURE_SENTINEL'), 'EXECUTED');\n",
        encoding='utf8',
    )
    url_helper.unlink()
    url_helper.symlink_to(public_trap)
    try:
        status, has_auth, has_bridge, body = render(
            UC106_FIXTURE_SENTINEL=str(marker_file)
        )
        check(status == 503 and has_auth and not has_bridge,
              'file symlink into intranet public root denied')
        check(not marker_file.exists(),
              'public PHP symlink target was not executed')
        check('EXECUTED' not in body, 'no unexpected PHP output')
    finally:
        url_helper.unlink()
        url_helper.write_bytes(saved_url)
        public_trap.unlink()

    for bad_id in ('', '0', '01', '101 ', '1e2', '1.0', '-1'):
        status, has_auth, has_bridge, body = render(FIXTURE_ID=bad_id)
        check(status == 409 and has_auth and has_bridge, 'invalid original enrollment rejected')
        check('PRIVATE_' not in body and 'pay-dev.prisma.cat' not in body,
              'invalid ID gets no token or private error')
    status, has_auth, has_bridge, body = render(FIXTURE_ID='999')
    check(status == 409 and has_auth and has_bridge, 'unpayable original enrollment refused')
    check('PRIVATE_NOT_PAYABLE' not in body and 'pay-dev.prisma.cat' not in body,
          'failed enrollment does not leak token')

print(f'UC106 Secretary real PHP endpoint, isolated auth/WEB: {checks} PASS / 0 FAIL')
