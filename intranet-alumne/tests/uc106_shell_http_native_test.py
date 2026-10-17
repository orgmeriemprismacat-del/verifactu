"""UC106 actual PHP shell + auth helper under a synthetic Moodle, no DB or network.

Run: python3 intranet-alumne/tests/uc106_shell_http_native_test.py
The PHP files are copied byte-for-byte from the current checkout, with synthetic
private dependencies. This never opens the installed Moodle or a real WEB DB.
"""
from pathlib import Path
import os
import shutil
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
php = shutil.which("php")
if not php:
    raise SystemExit("UC106 PHP CLI is required")

checks = 0

def assert_ok(result, label):
    global checks
    if not result:
        raise AssertionError("UC106 HTTP fixture failed: " + label)
    checks += 1

with tempfile.TemporaryDirectory(prefix="uc106-real-http-") as tmp:
    base = Path(tmp)
    portal = base / "intranet-alumne"
    inc = portal / "inc"
    private = base / "private" / "inc"
    inc.mkdir(parents=True)
    private.mkdir(parents=True)
    for name in ("meus-cursos.php",):
        shutil.copyfile(root / "intranet-alumne" / name, portal / name)
    shutil.copyfile(root / "intranet-alumne/inc/Uc106StudentShellAuth.php",
                    inc / "Uc106StudentShellAuth.php")
    (inc / "CampusPaymentSession.php").write_text("""<?php
class CampusPaymentSession {
    public static function principal(): array {
        $code = (int) (getenv('FIXTURE_STATUS') ?: '200');
        if ($code !== 200) throw new RuntimeException('fixture-private', $code);
        return ['origin'=>'https://campus-dev.example.test',
                'user_id'=>'19', 'username'=>'student.one'];
    }
}
""", encoding="utf8")
    (private / "PrismaPayUrls.php").write_text("<?php\nclass PrismaPayUrls {}\n", encoding="utf8")
    (base / "config.php").write_text("<?php\n$CFG=(object)['wwwroot'=>getenv('FIXTURE_ORIGIN') ?: 'https://campus.prisma.cat'];\n",
                                      encoding="utf8")
    (inc / "comprovarSessio.php").write_text("<?php\n$configOk=getenv('FIXTURE_LEGACY_AUTH')==='1';\necho '<!--legacy-session-loaded-->';\n",
                                                encoding="utf8")
    runner = base / "run.php"
    runner.write_text("""<?php
$_SERVER['HTTP_HOST'] = getenv('FIXTURE_HOST') ?: 'campus-dev.example.test';
$_SERVER['REQUEST_METHOD'] = getenv('FIXTURE_METHOD') ?: 'GET';
register_shutdown_function(static function () {
    $status=http_response_code();
    echo '<!--fixture-status:' . (is_int($status) ? $status : '200') . '-->';
    echo '<!--fixture-moodle-loaded:' .
        (class_exists('CampusPaymentSession', false) ? 'yes' : 'no') . '-->';
});
require __DIR__ . '/intranet-alumne/meus-cursos.php';
""", encoding="utf8")

    environment = dict(os.environ)
    environment.update({
        "SIF_ENV": "development",
        "PRISMA_COURSE_ACCESS_CODE_ROOT": str(private.parent),
        "FIXTURE_STATUS": "200", "FIXTURE_METHOD": "GET",
        "FIXTURE_HOST": "campus-dev.example.test",
        "FIXTURE_ORIGIN": "https://campus.prisma.cat",
        "FIXTURE_LEGACY_AUTH": "1",
        "UC107_CONFIRMATION_RECOVERY_ENABLED": "0",
    })

    def render(**changes):
        env = dict(environment)
        env.update({k: str(v) for k, v in changes.items()})
        result = subprocess.run([php, "-n", str(runner)], env=env,
                                text=True, capture_output=True, timeout=8)
        assert_ok(result.returncode == 0 and not result.stderr,
                  "PHP runtime clean " + repr(changes) + " " + result.stderr)
        return result.stdout

    for mode in ("development", "test", "preproduction"):
        html = render(SIF_ENV=mode)
        assert_ok("<!--fixture-status:200-->" in html, mode + " 200")
        assert_ok('data-uc106-navigation="1"' in html, mode + " payment link")
        assert_ok("js/meus-cursos.js?ver=5.2" not in html, mode + " no PROD-only JS")
        assert_ok("<!--legacy-session-loaded-->" not in html, mode + " no old session")
        assert_ok("<!--fixture-moodle-loaded:yes-->" in html, mode + " principal")

    for method in ("POST", "PUT", "DELETE", "HEAD", "PATCH"):
        html = render(FIXTURE_METHOD=method)
        assert_ok("<!--fixture-status:405-->" in html, method + " returns 405")
        assert_ok("Mètode no permès." in html, method + " generic 405")
        assert_ok("<!--fixture-moodle-loaded:no-->" in html, method + " no bootstrap")
        assert_ok("data-uc106-navigation" not in html, method + " no payment link")
        assert_ok("window.location.href" not in html, method + " no login redirect")

    for reported in (401, 403, 404, 500, 503):
        html = render(FIXTURE_STATUS=reported)
        expected = 401 if reported == 401 else 503
        assert_ok(f"<!--fixture-status:{expected}-->" in html, f"{reported} mapped status")
        assert_ok("data-uc106-navigation" not in html, f"{reported} no payment link")
        assert_ok(('window.location.href = "/login"' in html) == (reported == 401),
                  f"{reported} only actual principal denial sends to login")
        assert_ok(("Contacta amb secretaria." in html) == (reported != 401),
                  f"{reported} Secretary recovery instead of login loop")

    for invalid_root in ("/path-not-present", str(portal)):
        html = render(PRISMA_COURSE_ACCESS_CODE_ROOT=invalid_root)
        assert_ok("<!--fixture-status:503-->" in html, "unsafe code root 503")
        assert_ok("data-uc106-navigation" not in html, "unsafe code root no link")
        assert_ok("window.location.href" not in html, "unsafe root no login loop")

    for bad_environment in ("LOCAL", "local", " production", "production ",
                            "Development", "unknown", "preproduction "):
        html = render(SIF_ENV=bad_environment)
        assert_ok("<!--fixture-status:503-->" in html, "invalid environment status")
        assert_ok("<!--fixture-moodle-loaded:no-->" in html, "invalid env no Moodle")
        assert_ok("data-uc106-navigation" not in html, "invalid env no link")
        assert_ok("window.location.href" not in html, "invalid env no login loop")

    for production_mode in ("production", ""):
        html = render(SIF_ENV=production_mode, FIXTURE_HOST="campus.prisma.cat")
        assert_ok("data-uc106-navigation" in html, "legacy mode link retained")
        assert_ok("js/meus-cursos.js?ver=5.2" in html, "legacy JS retained")
        assert_ok("<!--legacy-session-loaded-->" in html, "legacy gate retained")
        denied = render(SIF_ENV=production_mode, FIXTURE_HOST="campus.prisma.cat",
                        FIXTURE_LEGACY_AUTH="0")
        assert_ok("data-uc106-navigation" not in denied, "legacy access denied")
        assert_ok("window.location.href" in denied, "legacy login retained")

    off = render(UC107_CONFIRMATION_RECOVERY_ENABLED="0")
    assert_ok("js/course-confirmation.js" not in off, "UC107 browser navigation OFF")
    on = render(UC107_CONFIRMATION_RECOVERY_ENABLED="1")
    assert_ok("js/course-confirmation.js" in on, "UC107 browser navigation ON")

    # Model a partial upload safely: missing helper must produce a 503 and
    # not a PHP fatal, Moodle bootstrap, data leak or login redirect.
    helper = inc / "Uc106StudentShellAuth.php"
    parked = inc / "Uc106StudentShellAuth.off.php"
    helper.rename(parked)
    try:
        missing = render()
        assert_ok("<!--fixture-status:503-->" in missing, "missing helper generic 503")
        assert_ok("<!--fixture-moodle-loaded:no-->" in missing, "missing helper no Moodle")
        assert_ok("data-uc106-navigation" not in missing, "missing helper no payment link")
        assert_ok("window.location.href" not in missing, "missing helper no login loop")
        assert_ok("Contacta amb secretaria." in missing, "missing helper Secretary recovery")
    finally:
        parked.rename(helper)

    # Damaged/partially uploaded helper PHP (syntax error) also fails closed.
    original = helper.read_bytes()
    helper.write_text("<?php this_is_invalid_php_syntax !!!\n", encoding="utf8")
    try:
        corrupt = render()
        assert_ok("<!--fixture-status:503-->" in corrupt, "malformed helper gives 503")
        assert_ok("<!--fixture-moodle-loaded:no-->" in corrupt, "malformed helper no Moodle")
        assert_ok("data-uc106-navigation" not in corrupt, "malformed helper no payment link")
        assert_ok("window.location.href" not in corrupt, "malformed helper no login loop")
        assert_ok("Contacta amb secretaria." in corrupt, "malformed helper Secretary recovery")
    finally:
        helper.write_bytes(original)

print(f"UC106 real canonical PHP shell, isolated dependencies: {checks} PASS / 0 FAIL")
