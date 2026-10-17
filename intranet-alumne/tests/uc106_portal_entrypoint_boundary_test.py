"""UC-106: run the three real public entrypoints with synthetic Moodle/WEB.

No MySQL, Redsys, hosting, secrets or external requests.
Run: python3 intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py
"""
from pathlib import Path
import json
import os
import re
import shutil
import subprocess
import tempfile

repo = Path(__file__).resolve().parents[2]
php = shutil.which("php")
if not php:
    raise SystemExit("PHP CLI required for the UC106 offline test")

checks = 0


def check(ok, label):
    global checks
    if not ok:
        raise AssertionError("UC106 entrypoint boundary failed: " + label)
    checks += 1


with tempfile.TemporaryDirectory(prefix="uc106-portal-boundary-") as folder:
    sandbox = Path(folder)
    portal = sandbox / "campus" / "intranet-alumnes"
    private = sandbox / "private"
    (portal / "ajax/cursos").mkdir(parents=True)
    (portal / "inc").mkdir()
    (private / "inc").mkdir(parents=True)

    targets = {
        "page": "pagaments-cursos.php",
        "token": "ajax/cursos/obtenirUrlPagament.php",
        "context": "ajax/cursos/contextPagament.php",
    }
    for name in targets.values():
        shutil.copyfile(repo / "intranet-alumne" / name, portal / name)

    session = portal / "inc/CampusPaymentSession.php"
    session.write_text("""<?php
final class CampusPaymentSession {
    public static function open(): string {
        if (getenv('FIXTURE_AUTH') !== '1') {
            throw new RuntimeException('FIXTURE_PRIVATE_LOGIN_DENIED', 401);
        }
        return 'student.one';
    }
    public static function principal(): array {
        self::open();
        return ['origin'=>'https://campus-dev.example.test',
                'user_id'=>'19', 'username'=>'student.one'];
    }
}
""", encoding="utf8")
    (private / "inc/PrismaPayUrls.php").write_text("""<?php
final class PrismaPayUrls {
    public static function base(): string { return 'https://pay-dev.prisma.cat'; }
}
""", encoding="utf8")
    (private / "inc/ExistingCoursePaymentAccess.php").write_text("""<?php
require_once __DIR__ . '/PrismaPayUrls.php';
final class FixtureWebDatabase { public function close(): void {} }
final class ExistingCoursePaymentAccess {
    public static function connect(): FixtureWebDatabase { return new FixtureWebDatabase(); }
    public static function idpag(mixed $value): string {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value))
            throw new RuntimeException('DENIED', 409);
        return $value;
    }
}
""", encoding="utf8")
    (private / "inc/Uc106VerifiedCampusAccess.php").write_text("""<?php
require_once __DIR__ . '/ExistingCoursePaymentAccess.php';
final class Uc106VerifiedCampusAccess {
    public static function courses(FixtureWebDatabase $db, array $principal): array { return []; }
    public static function link(FixtureWebDatabase $db, array $principal, string $idpag): string {
        return 'https://pay-dev.prisma.cat/pagament/#v1.' . $idpag
            . '.101.9999999999.' . str_repeat('A', 43);
    }
}
""", encoding="utf8")
    (private / "CourseCheckoutToken.php").write_text("<?php\n", encoding="utf8")
    (private / "inc/WebDatabaseConfig.php").write_text("<?php\n", encoding="utf8")
    runner = sandbox / "run.php"
    runner.write_text("""<?php
$_SERVER = ['REQUEST_METHOD' => (string)getenv('FIXTURE_METHOD'),
            'HTTP_HOST' => 'campus-dev.example.test',
            'DOCUMENT_ROOT' => (string)getenv('FIXTURE_DOCUMENT_ROOT')];
$fetch = getenv('FIXTURE_FETCH_SITE');
if ($fetch !== '') $_SERVER['HTTP_SEC_FETCH_SITE'] = $fetch;
$_GET = ['idPag' => '201'];
register_shutdown_function(static function (): void {
    $status = http_response_code();
    echo '<!-- UC106:' . (is_int($status) ? $status : 200)
        . ':' . (class_exists('CampusPaymentSession', false) ? '1' : '0')
        . ':' . (class_exists('PrismaPayUrls', false) ? '1' : '0') . ' -->';
});
require (string)getenv('FIXTURE_SCRIPT');
""", encoding="utf8")

    env = dict(os.environ)
    env.update({
        "FIXTURE_METHOD": "GET",
        "FIXTURE_FETCH_SITE": "same-origin",
        "FIXTURE_AUTH": "1",
        "FIXTURE_DOCUMENT_ROOT": str(sandbox / "campus"),
        "PRISMA_COURSE_ACCESS_CODE_ROOT": str(private),
        "UC107_CONFIRMATION_RECOVERY_ENABLED": "0",
    })
    marker = re.compile(r"<!-- UC106:(\d+):([01]):([01]) -->\s*$")

    def run(kind, overrides=None):
        e = dict(env)
        e.update(overrides or {})
        e["FIXTURE_SCRIPT"] = str(portal / targets[kind])
        result = subprocess.run(
            [php, "-n", str(runner)], env=e, capture_output=True,
            text=True, timeout=8,
        )
        check(result.returncode == 0 and result.stderr == "",
              kind + " process clean: " + result.stderr[:120])
        match = marker.search(result.stdout)
        check(match is not None, kind + " emits controlled response metadata")
        return int(match.group(1)), match.group(2) == "1", match.group(3) == "1", result.stdout[:match.start()]

    for kind in targets:
        status, has_session, has_private, body = run(kind)
        check(status == 200, kind + " authorized GET status")
        check(has_session and has_private, kind + " loads approved private dependencies")
        if kind == "page":
            check("No hi ha matrícules associades al teu compte del campus" in body, "safe empty verified listing")
        else:
            parsed = json.loads(body)
            check(parsed["ok"] is True, kind + " success")
            check((parsed.get("payOrigin") == "https://pay-dev.prisma.cat")
                  if kind == "context" else
                  parsed["url"].startswith("https://pay-dev.prisma.cat/pagament/#v1.201."),
                  kind + " origin or authorized token route")

    # Method and cross-site errors must return before including Moodle or WEB.
    for kind in targets:
        for method in ("POST", "PUT", "DELETE", "HEAD"):
            status, has_session, has_private, _ = run(kind, {"FIXTURE_METHOD": method})
            check(status == 405, kind + " rejects " + method)
            check(not has_session and not has_private, kind + " rejects before bootstrap " + method)
    for kind in ("token", "context"):
        status, has_session, has_private, _ = run(kind, {"FIXTURE_FETCH_SITE": "cross-site"})
        check(status == 403 and not has_session and not has_private,
              kind + " rejects cross-site before bootstrap")

    # A broken deployment must produce a generic response, never a fatal PHP
    # error or a fallback to public PHP code.
    original = session.read_bytes()
    for kind in targets:
        session.unlink()
        try:
            status, has_session, has_private, body = run(kind)
            check(status == 503 and not has_session and not has_private,
                  kind + " missing Moodle helper denied")
            check("FIXTURE_PRIVATE_LOGIN_DENIED" not in body, kind + " no internal error")
        finally:
            session.write_bytes(original)

        session.write_text("<?php broken syntax ! ! !\n", encoding="utf8")
        try:
            status, has_session, has_private, body = run(kind)
            check(status == 503 and not has_session and not has_private,
                  kind + " broken Moodle helper denied")
            check("ParseError" not in body, kind + " no PHP parser details")
        finally:
            session.write_bytes(original)

    alias = sandbox / "external-public-symlink"
    alias.symlink_to(portal, target_is_directory=True)
    for kind in targets:
        for bad in (str(portal), str(alias), str(sandbox / "missing")):
            status, has_session, has_private, body = run(
                kind, {"PRISMA_COURSE_ACCESS_CODE_ROOT": bad})
            check(status == 503 and has_session and not has_private,
                  kind + " rejects public/missing private root " + bad.rsplit("/", 1)[-1])
            check("fixture-secret" not in body, kind + " hides private context")

    # Host-level public siblings must be denied, even if they are not inside
    # the /intranet-alumnes subdirectory protected by the older guard.
    public_web = sandbox / "campus" / "shared-public-php"
    shutil.copytree(private, public_web)
    for kind in targets:
        status, has_session, has_private, body = run(
            kind, {"PRISMA_COURSE_ACCESS_CODE_ROOT": str(public_web)})
        check(status == 503 and has_session and not has_private,
              kind + " rejects sibling public code root")
        check("fixture-secret" not in body,
              kind + " hides details for sibling public root")
        status, has_session, has_private, _ = run(
            kind, {"FIXTURE_DOCUMENT_ROOT": str(sandbox / "unresolved-docroot")})
        check(status == 503 and has_session and not has_private,
              kind + " rejects configured unreadable DocumentRoot")

    private_url = private / "inc/PrismaPayUrls.php"
    original_url = private_url.read_bytes()
    for kind in targets:
        private_url.unlink()
        try:
            status, has_session, has_private, _ = run(kind)
            check(status == 503 and has_session and not has_private,
                  kind + " missing WEB URL helper denied")
        finally:
            private_url.write_bytes(original_url)

    # A private *file* symlink into public student PHP is unsafe even when
    # the private WEB root itself resolves outside DocumentRoot.
    unsafe_file = portal / 'inc/unsafe-private-target.php'
    sentinel = sandbox / 'unexpected-php-execution.txt'
    unsafe_file.write_text(
        "<?php file_put_contents(getenv('UC106_FIXTURE_SENTINEL'), 'EXECUTED');\n",
        encoding='utf8',
    )
    private_url.unlink()
    private_url.symlink_to(unsafe_file)
    try:
        for kind in targets:
            status, has_session, has_private, body = run(
                kind, {"UC106_FIXTURE_SENTINEL": str(sentinel)})
            check(status == 503 and has_session and not has_private,
                  kind + " rejects individual PHP symlink into public portal")
            check(not sentinel.exists(), kind + " public PHP target not executed")
            check("EXECUTED" not in body, kind + " no injected PHP output")
    finally:
        private_url.unlink()
        private_url.write_bytes(original_url)
        unsafe_file.unlink()

    sibling_trap = public_web / "inc/public-sibling-PHP.php"
    sibling_sentinel = sandbox / "unexpected-sibling-PHP-execution.txt"
    sibling_trap.write_text(
        "<?php file_put_contents(getenv('UC106_FIXTURE_SENTINEL'), 'EXECUTED');\\n",
        encoding="utf8")
    private_url.unlink()
    private_url.symlink_to(sibling_trap)
    try:
        for kind in targets:
            status, has_session, has_private, body = run(
                kind, {"UC106_FIXTURE_SENTINEL": str(sibling_sentinel)})
            check(status == 503 and has_session and not has_private,
                  kind + " rejects sibling public PHP symlink")
            check(not sibling_sentinel.exists(),
                  kind + " never executes sibling public PHP")
            check("EXECUTED" not in body, kind + " no injected public PHP")
    finally:
        private_url.unlink()
        private_url.write_bytes(original_url)

    for kind in targets:
        status, has_session, has_private, body = run(kind, {"FIXTURE_AUTH": "0"})
        check(status == 401 and has_session and has_private,
              kind + " genuine Moodle denial is 401")
        check("FIXTURE_PRIVATE_LOGIN_DENIED" not in body, kind + " login error is private")

print(f"UC106 three real PHP entrypoints / synthetic Moodle and WEB: {checks} PASS / 0 FAIL")
