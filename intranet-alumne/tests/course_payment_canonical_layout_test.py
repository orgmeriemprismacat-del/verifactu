"""UC-106: canonical layout promotion, pinned source blobs and offline fixture rendering.

Requires only PHP CLI + Python. No real Moodle/DB/HTTP, FTP or hosting changes.
"""
from pathlib import Path
import hashlib
import json
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2]
HEADER = ("header('Cache-Control: private, no-store, max-age=0');\n"
          "header('Referrer-Policy: no-referrer');\n"
          "header('X-Content-Type-Options: nosniff');\n")
# Audited additive UC106 shell delta: DEV/PRE/TEST authenticate with live Moodle
# instead of relying on the full serialized legacy session, PROD stays legacy.
ORIGINAL_SHELL_TOP = "require('../config.php');\n\nsession_start();\ninclude(\"inc/comprovarSessio.php\");\n\n// print_r($_SESSION);"
SHELL_TOP = "// PROD retains the original Moodle/serialized-session shell. DEV/PRE/TEST\n// do not need the old session object or its unpromoted AJAX dependencies;\n// they only expose the authenticated same-origin UC106 payment navigation.\n$uc106ShellEnv = getenv('SIF_ENV');\n$configOk = false;\n$uc106ModernStatus = null;\nif (in_array($uc106ShellEnv, ['development', 'test', 'preproduction'], true)) {\n    // The standalone course shell is read-only. A POST/PUT must not bootstrap\n    // Moodle or fall through to the historical serialized-session handler.\n    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {\n        http_response_code(405);\n        header('Allow: GET');\n    } else {\n        // A partial channel upload may lack this PHP helper. In that case\n        // deny with the same generic 503 as other configuration failures\n        // rather than executing a missing require_once (fatal PHP error).\n        $uc106AuthHelper = __DIR__ . '/inc/Uc106StudentShellAuth.php';\n        if (is_file($uc106AuthHelper) && is_readable($uc106AuthHelper)) {\n            try {\n                require_once $uc106AuthHelper;\n                $configOk = Uc106StudentShellAuth::authenticated($uc106ModernStatus);\n            } catch (Throwable $error) {\n                // A damaged PHP helper must not disclose parser/runtime errors\n                // or turn a broken deployment into a login loop.\n                $configOk = false;\n                $uc106ModernStatus = 503;\n            }\n        } else {\n            $uc106ModernStatus = 503;\n        }\n    }\n} elseif ($uc106ShellEnv === 'production' || $uc106ShellEnv === false || $uc106ShellEnv === '') {\n    require __DIR__ . '/../config.php';\n\n    session_start();\n    include __DIR__ . '/inc/comprovarSessio.php';\n}\n// Unknown, padded or mis-cased environments fail closed without Moodle boot.\n// A method violation on the standalone shell is not a login failure: return\n// the original 405 and do not redirect to Moodle as though authentication\n// could repair an unsupported request.\nif (in_array($uc106ShellEnv, ['development', 'test', 'preproduction'], true)\n    && http_response_code() === 405) {\n    header('Content-Type: text/plain; charset=utf-8');\n    exit('Mètode no permès.');\n}"
CASES = [
    {
        "source": "original/intranet-alumne/meus-cursos.php",
        "sha": "f409d45f582c9b51a36d82caff2bc9448054084a",
        "target": "intranet-alumne/meus-cursos.php",
        "origin": "https://campus.prisma.cat/intranet-alumnes/",
        "path": "/intranet-alumnes/",
        "extra_origin": "https://campus.prisma.cat/login",
        "extra_path": "/login",
        "anchor": '\t\t<script src="/intranet-alumnes/js/meus-cursos.js?ver=5.2"></script>',
        "injection": '\t\t<script defer src="/intranet-alumnes/js/course-payment.js?ver=uc106-2"></script>',
        "guards": ["inc/comprovarSessio.php", "$configOk", "meus-cursos.js?ver=5.2",
                   "general.js?ver=7.0"],
        "uc106_static_navigation": (
            '\t\t\t\t<nav data-uc106-navigation="1" aria-label="Pagaments dels cursos">\n'
            '\t\t\t\t\t<a href="/intranet-alumnes/pagaments-cursos.php">Pagaments dels meus cursos</a>\n'
            '\t\t\t\t</nav>'
        ),
        "legacy_host_guard": True,
        "modern_shell_auth": True,
        "uc107_recovery_markup": (
            "\t\t<?php if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') === '1'): ?>\n"
            '\t\t<script defer src="/intranet-alumnes/js/course-confirmation.js?ver=uc107-1"></script>\n'
            '\t\t<?php endif; ?>'
        ),
    },
    {
        "source": "codi-drive/intranet-actual/alumnes-mostrar-alumne.php",
        "sha": "83d6165b3e0fb243e475cbf5663b0dd6cc316e69",
        "target": "intranet/alumnes-mostrar-alumne.php",
        "origin": "https://intranet.prisma.cat/",
        "path": "/",
        "extra_origin": None,
        "extra_path": None,
        "anchor": ("<?php if (getenv('SIF_NOVICE_PROMOTION_UI_ENABLED') === '1') { ?>\n"
                   '\t\t<script src="/js/alumnes-mostrar-alumne-uc111.js?ver=1.1"></script>\n'
                   "<?php } ?>"),
        "injection": '\t\t<script defer src="/js/uc106-course-payment-navigation.js?ver=uc106-1"></script>',
        "guards": ["inc/comprovarSessio.php", "$configOk", "csrf_alumnes_lifecycle",
                   "SIF_COURSE_CHANGE_UI_ENABLED", "SIF_ENROLLMENT_CANCELLATION_UI_ENABLED",
                   "SIF_USOC_UI_ENABLED", "SIF_NOVICE_PROMOTION_UI_ENABLED",
                   "/js/alumnes-mostrar-alumne.js?ver=2.1"],
    }
]

checks = 0
def check(condition: bool, message: str) -> None:
    global checks
    if not condition:
        raise AssertionError(message)
    checks += 1

with tempfile.TemporaryDirectory(prefix="uc106-layouts-") as folder:
    sandbox = Path(folder)
    (sandbox / "config.php").write_text(
        "<?php\n"
        "$CFG=(object)['wwwroot'=>getenv('UC106_FIXTURE_CAMPUS_ORIGIN')?:'https://campus-dev.example.test'];\n"
        "$_SERVER['HTTP_HOST']=getenv('UC106_FIXTURE_HTTP_HOST')?:'campus-dev.example.test';\n",
        encoding="utf8"
    )
    for case in CASES:
        source = (root / case["source"]).read_bytes()
        blob = hashlib.sha1(b"blob " + str(len(source)).encode() + b"\0" + source).hexdigest()
        check(blob == case["sha"], "Legacy source Git SHA changed " + case["source"])
        expected = source.decode("utf8")
        expected = expected.replace(case["origin"], case["path"])
        if case.get("modern_shell_auth"):
            check(expected.count(ORIGINAL_SHELL_TOP) == 1,
                  "Original Moodle shell bootstrap anchor drift")
            expected = expected.replace(ORIGINAL_SHELL_TOP, SHELL_TOP, 1)
            original_denied = 'if (!$configOk) {\n\t?>'
            replacement_denied = '''if (!$configOk) {
    // A missing private code root, wrong campus origin, disabled service or
    // unknown SIF_ENV is not an authentication problem. Do not trap an
    // enrolled student in repeated login attempts.
    if ($uc106ShellEnv !== false && $uc106ShellEnv !== ''
        && $uc106ShellEnv !== 'production' && $uc106ModernStatus !== 401) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('No es poden consultar els cursos. Contacta amb secretaria.');
    }
    if ($uc106ModernStatus === 401) {
        http_response_code(401);
    }
\t?>'''
            check(expected.count(original_denied) == 1,
                  "Original denial handler anchor drift")
            expected = expected.replace(original_denied, replacement_denied, 1)
        if case.get("legacy_host_guard"):
            original_else = "else {\n?>"
            check(expected.count(original_else) == 1,
                  "Legacy PHP authenticated-block insertion anchor drift")
            expected = expected.replace(original_else,
                "else {\n" + """// UC106: legacy JS has hard-coded campus.prisma.cat requests. Do not load
// it on unknown DEV/PRE campus hosts: keep the new authenticated payment link
// available, but never cross from a test campus to production AJAX.
// Preserve the old production site if SIF_ENV was not supplied historically,
// but never load PROD-only JS when the channel explicitly says DEV/TEST/PRE.
$uc106RuntimeEnv = getenv('SIF_ENV');
$uc106RuntimeCanLoadLegacy = $uc106RuntimeEnv === false
    || $uc106RuntimeEnv === ''
    || $uc106RuntimeEnv === 'production';
$uc106LegacyCampusScriptsAllowed = $uc106RuntimeCanLoadLegacy
    && isset($CFG) && is_object($CFG)
    && ($CFG->wwwroot ?? null) === 'https://campus.prisma.cat'
    && ($_SERVER['HTTP_HOST'] ?? null) === 'campus.prisma.cat';
""" + "?>", 1)
            legacy_scripts = (
                '\t\t<script src="/intranet-alumnes/js/general.js?ver=7.0"></script>\n'
                '\t\t<script src="/intranet-alumnes/js/meus-cursos.js?ver=5.2"></script>'
            )
            check(expected.count(legacy_scripts) == 1, "Legacy asset pair anchor drift")
            expected = expected.replace(legacy_scripts,
                '\t\t<?php if ($uc106LegacyCampusScriptsAllowed): ?>\n' + legacy_scripts +
                '\n\t\t<?php endif; ?>', 1)
        if "uc106_static_navigation" in case:
            original_panel = '\t\t\t<div class="mainpanel h-100 position-relative float-right ps active">\n'
            check(expected.count(original_panel) == 1, "Legacy mainpanel insertion anchor drift")
            expected = expected.replace(
                original_panel, original_panel + case["uc106_static_navigation"] + "\n", 1
            )
        if case["extra_origin"]:
            expected = expected.replace(case["extra_origin"], case["extra_path"])
        check(expected.count(case["anchor"]) == 1, "Original insertion anchor drift")
        if case.get("legacy_host_guard"):
            # UC106's own adapter must remain OUTSIDE the production-only
            # legacy script guard so the fallback works on DEV/PRE.
            guarded_anchor = case["anchor"] + "\n\t\t<?php endif; ?>"
            check(expected.count(guarded_anchor) == 1,
                  "Legacy guard closing anchor drift")
            expected = expected.replace(guarded_anchor,
                guarded_anchor + "\n" + case["injection"], 1)
        else:
            expected = expected.replace(case["anchor"],
                case["anchor"] + "\n" + case["injection"], 1)
        if "uc107_recovery_markup" in case:
            expected = expected.replace(case["injection"],
                case["injection"] + "\n" + case["uc107_recovery_markup"], 1)
        expected = expected.replace("<?php\n", "<?php\n" + HEADER, 1)
        actual = (root / case["target"]).read_text(encoding="utf8")
        check(actual == expected, "Canonical page differs beyond reviewed deltas: " + case["target"])
        check(actual.count(case["injection"]) == 1, "Script hook not exactly once")
        if "uc106_static_navigation" in case:
            check(actual.count(case["uc106_static_navigation"]) == 1,
                  "Static payment navigation missing or duplicated")
        if "uc107_recovery_markup" in case:
            check(actual.count(case["uc107_recovery_markup"]) == 1,
                  "UC107 gated confirmation script lost or duplicated")
        check(case["origin"] not in actual, "Unexpected production host in page")
        check(all(flag in actual for flag in case["guards"]), "Lost legacy controls")
        check(actual.count("Cache-Control: private, no-store") == 1, "No-store header absent")
        check(subprocess.run(["php", "-l", str(root / case["target"])],
                             capture_output=True, text=True).returncode == 0,
              "PHP syntax error")
        dest = sandbox / case["target"]
        dest.parent.mkdir(parents=True, exist_ok=True)
        dest.write_text(actual, encoding="utf8")
        include = dest.parent / "inc" / "comprovarSessio.php"
        include.parent.mkdir(parents=True, exist_ok=True)
        include.write_text(
            "<?php\n"
            "if (session_status() !== PHP_SESSION_ACTIVE) session_start();\n"
            "$configOk = getenv('UC106_FIXTURE_AUTH') === '1';\n",
            encoding="utf8")
        if case.get("modern_shell_auth"):
            (include.parent / "Uc106StudentShellAuth.php").write_text(
                (root / "intranet-alumne/inc/Uc106StudentShellAuth.php").read_text(
                    encoding="utf8"), encoding="utf8")
            (include.parent / "CampusPaymentSession.php").write_text(
                "<?php\nfinal class CampusPaymentSession {"
                "public static function principal(): array {"
                "if (getenv('UC106_FIXTURE_AUTH') !== '1') "
                "throw new RuntimeException('AUTH_DENIED', 401);"
                "return ['origin'=>'https://campus-dev.example.test',"
                "'user_id'=>'19','username'=>'student.one'];"
                "}}\n", encoding="utf8")
            private_code = sandbox / "private-code" / "inc"
            private_code.mkdir(parents=True, exist_ok=True)
            (private_code / "PrismaPayUrls.php").write_text(
                "<?php final class PrismaPayUrls {}\n", encoding="utf8")

        for authorized in (True, False):
            env = dict(os.environ)
            env["UC106_FIXTURE_AUTH"] = "1" if authorized else "0"
            env["SIF_ENV"] = "development"
            if case.get("modern_shell_auth"):
                env["PRISMA_COURSE_ACCESS_CODE_ROOT"] = str(sandbox / "private-code")
            env["UC106_FIXTURE_CAMPUS_ORIGIN"] = "https://campus-dev.example.test"
            env["UC106_FIXTURE_HTTP_HOST"] = "campus-dev.example.test"
            env.pop("UC107_CONFIRMATION_RECOVERY_ENABLED", None)
            # These flags belong to other UCs and remain disabled by default.
            for key in ("SIF_COURSE_CHANGE_UI_ENABLED", "SIF_ENROLLMENT_CANCELLATION_UI_ENABLED",
                        "SIF_USOC_UI_ENABLED", "SIF_NOVICE_PROMOTION_UI_ENABLED",
                        "SIF_UC042_ECONOMIC_UI_ENABLED"):
                env.pop(key, None)
            process = subprocess.run(["php", "-d", "display_errors=1", dest.name],
                                     cwd=dest.parent, env=env,
                                     capture_output=True, text=True)
            check(process.returncode == 0 and not process.stderr,
                  "Offline fixture runtime failed " + process.stderr)
            check((case["injection"] in process.stdout) is authorized,
                  "UC106 script leaked to unauthorized page")
            if "uc106_static_navigation" in case:
                check((case["uc106_static_navigation"] in process.stdout) is authorized,
                      "Static payment route disclosed outside authenticated layout")
            if case.get("legacy_host_guard"):
                check('js/meus-cursos.js?ver=5.2' not in process.stdout
                      and 'js/general.js?ver=7.0' not in process.stdout,
                      "Non-production host triggered a hard-coded PROD campus script")
                production_env = dict(env)
                production_env["UC106_FIXTURE_CAMPUS_ORIGIN"] = "https://campus.prisma.cat"
                production_env["UC106_FIXTURE_HTTP_HOST"] = "campus.prisma.cat"
                production_env["SIF_ENV"] = "production"
                prod = subprocess.run(["php", "-d", "display_errors=1", dest.name],
                                      cwd=dest.parent, env=production_env,
                                      capture_output=True, text=True)
                check(prod.returncode == 0 and not prod.stderr,
                      "Verified production campus layout failed")
                check(('js/meus-cursos.js?ver=5.2' in prod.stdout) is authorized,
                      "Legacy JS should load only on authenticated verified production host")
                wrong_env = dict(production_env)
                wrong_env["SIF_ENV"] = "development"
                env_check = subprocess.run(["php", "-d", "display_errors=1", dest.name],
                                           cwd=dest.parent, env=wrong_env,
                                           capture_output=True, text=True)
                check(env_check.returncode == 0 and not env_check.stderr
                      and 'js/meus-cursos.js?ver=5.2' not in env_check.stdout,
                      "SIF_ENV=development must never emit production legacy JS")
                host_mismatch = dict(production_env)
                host_mismatch["UC106_FIXTURE_HTTP_HOST"] = "campus-pre.example.test"
                mismatch = subprocess.run(["php", "-d", "display_errors=1", dest.name],
                                          cwd=dest.parent, env=host_mismatch,
                                          capture_output=True, text=True)
                check(mismatch.returncode == 0 and not mismatch.stderr
                      and 'js/meus-cursos.js?ver=5.2' not in mismatch.stdout,
                      "Moodle origin without matching request host cannot load legacy JS")
            if "uc107_recovery_markup" in case:
                check("course-confirmation.js" not in process.stdout,
                      "UC107 opt-in script emitted when recovery flag is OFF")
                enabled_env = dict(env)
                enabled_env["UC107_CONFIRMATION_RECOVERY_ENABLED"] = "1"
                enabled_process = subprocess.run(
                    ["php", "-d", "display_errors=1", dest.name],
                    cwd=dest.parent, env=enabled_env,
                    capture_output=True, text=True
                )
                check(enabled_process.returncode == 0 and not enabled_process.stderr,
                      "UC107 conditional layout render failed")
                check(("course-confirmation.js" in enabled_process.stdout) is authorized,
                      "UC107 script exposed to an unauthorized session or hidden when enabled")
            if authorized:
                check("https://campus.prisma.cat" not in process.stdout
                      and "https://intranet.prisma.cat" not in process.stdout,
                      "Production legacy host emitted by canonical layout")
        if case["target"].startswith("intranet/"):
            env = dict(os.environ)
            env["UC106_FIXTURE_AUTH"] = "1"
            env["SIF_COURSE_CHANGE_UI_ENABLED"] = "1"
            env["SIF_ENROLLMENT_CANCELLATION_UI_ENABLED"] = "1"
            env["SIF_USOC_UI_ENABLED"] = "1"
            env["SIF_NOVICE_PROMOTION_UI_ENABLED"] = "1"
            proc = subprocess.run(["php", "-d", "display_errors=1", dest.name],
                                  cwd=dest.parent, env=env, capture_output=True, text=True)
            check(proc.returncode == 0 and not proc.stderr, "Legacy feature flag render error")
            check("alumnes-canvi-curs-sif.js" in proc.stdout
                  and "alumnes-baixa-sif.js" in proc.stdout
                  and "alumnes-usoc-lifecycle-preview.js" in proc.stdout
                  and "alumnes-mostrar-alumne-uc111.js" in proc.stdout,
                  "Unrelated legacy conditional scripts were lost")
    manifest = json.loads((root / "intranet-alumne/config/uc106-channel-module.json").read_text())
    check("meus-cursos.php" in manifest["portal_public_files"],
          "Student page missing from channel release inventory")
    check("alumnes-mostrar-alumne.php" in manifest["intranet_public_files"],
          "Secretary page missing from channel release inventory")
    check(manifest["status"] == "CODE_LAYOUTS_IN_MAIN_NOT_DEPLOYED",
          "Layout status must not imply deployment")
    check(all(item["applied"] is True
              and item["runtime_dependencies_verified_on_hosting"] is False
              for item in manifest["layout_deltas"]),
          "Both layouts must be integrated in code but unverified on hosting")
print(f"UC106 canonical legacy layout integration: {checks} PASS / 0 FAIL "
      "(pinned git sources; PHP CLI stubs, no hosting or Moodle)")
