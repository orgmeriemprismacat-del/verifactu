"""UC-106 -> UC-107: real Moodle recovery endpoint, synthetic private files.

Run: python3 intranet-alumne/tests/uc107_private_php_boundary_test.py
No database, payment, SMTP, secrets, flags or hosting required.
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
    raise SystemExit("PHP CLI required")

checks = 0

def check(condition, message):
    global checks
    if not condition:
        raise AssertionError("UC106/107 recovery boundary: " + message)
    checks += 1

with tempfile.TemporaryDirectory(prefix="uc106-107-private-boundary-") as directory:
    root = Path(directory)
    portal = root / "campus" / "intranet-alumnes"
    private = root / "private"
    (portal / "inc").mkdir(parents=True)
    (portal / "ajax/cursos").mkdir(parents=True)
    (private / "inc").mkdir(parents=True)

    route = portal / "ajax/cursos/obtenirUrlConfirmacio.php"
    shutil.copyfile(repo / "intranet-alumne/ajax/cursos/obtenirUrlConfirmacio.php", route)
    session = portal / "inc/CampusPaymentSession.php"
    session_content = """<?php
final class CampusPaymentSession {
    public static function principal(): array {
        if (getenv('UC107_FIXTURE_DENY') === '1') {
            throw new RuntimeException('FIXTURE_DENIED', 401);
        }
        return ['origin'=>'https://campus-dev.example.test',
                'user_id'=>'19','username'=>'42000001'];
    }
}
function confirm_sesskey($value): bool { return $value === 'valid'; }
"""
    session.write_text(session_content, encoding="utf8")
    stubs = {
        "inc/PrismaPayUrls.php": "<?php\n",
        "inc/Uc107RecoverySignedProtocol.php": "<?php\n",
        "inc/Uc107RecoveryPrivateClient.php": """<?php
final class Uc107RecoveryPrivateClient {
    public static function portal(array $principal, string $id): string {
        return 'https://www.prisma.cat/tallers/confirmacio/#uc107v2.' . $id;
    }
}
""",
        "inc/Uc106VerifiedCampusAccess.php": """<?php
require_once __DIR__ . '/ExistingCoursePaymentAccess.php';
final class Uc106VerifiedCampusAccess {
    public static function assertBoundEnrollment($db, array $principal, string $id): void {
        if ($id !== '42' || $principal['username'] !== '42000001')
            throw new RuntimeException('FIXTURE_OWNER_DENIED', 409);
    }
}
""",
        "inc/ExistingCoursePaymentAccess.php": """<?php
final class UC107FixtureDb { public function close(): void {} }
final class ExistingCoursePaymentAccess {
    public static function connect(): UC107FixtureDb { return new UC107FixtureDb(); }
}
""",
        "inc/WebDatabaseConfig.php": "<?php\n",
        "CourseCheckoutToken.php": "<?php\n",
    }
    for relative, contents in stubs.items():
        (private / relative).write_text(contents, encoding="utf8")

    runner = root / "run.php"
    runner.write_text("""<?php
$_SERVER = [
    'REQUEST_METHOD' => (string)getenv('UC107_FIXTURE_METHOD'),
    'HTTP_SEC_FETCH_SITE' => (string)getenv('UC107_FIXTURE_FETCH'),
    'DOCUMENT_ROOT' => (string)getenv('UC107_FIXTURE_DOCUMENT_ROOT')
];
$_POST = [
    'sesskey' => (string)getenv('UC107_FIXTURE_SESSKEY'),
    'idInsc' => '42'
];
register_shutdown_function(static function(): void {
    $status = http_response_code();
    echo '<!-- fixture-status:' . (is_int($status) ? $status : 200)
        . ':session:' . (class_exists('CampusPaymentSession', false) ? '1' : '0')
        . ' -->';
});
require (string)getenv('UC107_FIXTURE_ROUTE');
""", encoding="utf8")

    defaults = dict(os.environ)
    defaults.update({
        "UC107_FIXTURE_ROUTE": str(route),
        "UC107_FIXTURE_METHOD": "POST",
        "UC107_FIXTURE_FETCH": "same-origin",
        "UC107_FIXTURE_SESSKEY": "valid",
        "UC107_FIXTURE_DENY": "0",
        "UC107_FIXTURE_DOCUMENT_ROOT": str(root / "campus"),
        "PRISMA_COURSE_ACCESS_CODE_ROOT": str(private),
    })
    meta = re.compile(r"<!-- fixture-status:(\d+):session:([01]) -->\s*$")

    def execute(**kwargs):
        env = dict(defaults)
        env.update(kwargs)
        result = subprocess.run(
            [php, "-n", str(runner)], env=env, text=True,
            capture_output=True, timeout=8,
        )
        check(result.returncode == 0 and result.stderr == "",
              "endpoint process without fatal/error: " + result.stderr[:120])
        found = meta.search(result.stdout)
        check(found is not None, "structured status emitted")
        return int(found.group(1)), found.group(2) == "1", result.stdout[:found.start()]

    status, session_loaded, body = execute()
    check(status == 200 and session_loaded, "valid signed recovery navigation")
    check(json.loads(body)["url"].endswith("#uc107v2.42"), "original enrollment ID returned")
    for method in ("GET", "PUT", "DELETE"):
        code, loaded, body = execute(UC107_FIXTURE_METHOD=method)
        check(code == 405 and not loaded, method + " denied before Moodle bootstrap")
        check(json.loads(body)["ok"] is False, method + " generic response")
    code, loaded, body = execute(UC107_FIXTURE_FETCH="cross-site")
    check(code == 403 and not loaded, "cross-site denied before Moodle bootstrap")
    code, loaded, body = execute(UC107_FIXTURE_SESSKEY="wrong")
    check(code == 403 and loaded and json.loads(body)["ok"] is False,
          "Moodle sesskey required")
    code, loaded, body = execute(UC107_FIXTURE_DENY="1")
    check(code == 401 and loaded and json.loads(body)["ok"] is False,
          "Moodle principal required")

    session.unlink()
    try:
        code, loaded, body = execute()
        check(code == 503 and not loaded, "missing session PHP handled without fatal")
        check("FIXTURE_" not in body, "private details absent from error response")
    finally:
        session.write_text(session_content, encoding="utf8")

    code, loaded, body = execute(PRISMA_COURSE_ACCESS_CODE_ROOT=str(portal))
    check(code == 503 and loaded, "public portal cannot be private WEB root")
    code, loaded, body = execute(PRISMA_COURSE_ACCESS_CODE_ROOT=str(root / "missing"))
    check(code == 503 and loaded, "missing private WEB root is 503")

    # Portal is a subdirectory of the host's DocumentRoot. A second sibling
    # public PHP directory was previously accepted as a "private" code root.
    public_sibling = root / "campus" / "shared-public-web"
    for relative, contents in stubs.items():
        candidate = public_sibling / relative
        candidate.parent.mkdir(parents=True, exist_ok=True)
        candidate.write_text(contents, encoding="utf8")
    code, loaded, body = execute(
        PRISMA_COURSE_ACCESS_CODE_ROOT=str(public_sibling))
    check(code == 503 and loaded and json.loads(body)["ok"] is False,
          "sibling public WEB PHP directory denied by host DocumentRoot")
    code, loaded, body = execute(UC107_FIXTURE_DOCUMENT_ROOT=str(root / "missing-documentroot"))
    check(code == 503 and loaded, "non-resolving configured DocumentRoot denied")

    private_client = private / "inc/Uc107RecoveryPrivateClient.php"
    original = private_client.read_bytes()
    private_client.unlink()
    try:
        code, loaded, body = execute()
        check(code == 503 and loaded, "missing private PHP dependency is 503")
    finally:
        private_client.write_bytes(original)

    public_trap = portal / "inc/UC107PublicTrap.php"
    sentinel = root / "UC107-public-PHP-executed"
    public_trap.write_text("<?php file_put_contents(" + repr(str(sentinel)).replace(
        '"', r'\"') + ", 'EXECUTED');\n", encoding="utf8")
    private_client.unlink()
    private_client.symlink_to(public_trap)
    try:
        code, loaded, body = execute()
        check(code == 503 and loaded, "individual PHP symlink to public portal denied")
        check(not sentinel.exists(), "no PHP in public trap executed")
        check("EXECUTED" not in body, "public PHP output never reaches browser")
    finally:
        private_client.unlink()
        private_client.write_bytes(original)

    # A PHP symlink can point outside /intranet-alumnes while still being in
    # the same host's public DocumentRoot. It must not execute a single byte.
    sibling_trap = public_sibling / "inc/public-sibling-trap.php"
    sibling_sentinel = root / "UC107-sibling-public-executed"
    sibling_trap.write_text(
        "<?php file_put_contents(" + json.dumps(str(sibling_sentinel))
        + ", 'EXECUTED');\\n", encoding="utf8")
    private_client.unlink()
    private_client.symlink_to(sibling_trap)
    try:
        code, loaded, body = execute()
        check(code == 503 and loaded, "public sibling PHP symlink denied")
        check(not sibling_sentinel.exists(), "sibling public PHP not executed")
        check("EXECUTED" not in body, "sibling PHP output cannot leak")
    finally:
        private_client.unlink()
        private_client.write_bytes(original)

print(f"UC106/UC107 Moodle recovery private boundary: {checks} PASS / 0 FAIL")
