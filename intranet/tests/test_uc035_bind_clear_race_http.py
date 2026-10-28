#!/usr/bin/env python3
"""Regress an old bind overtaking a confirmed clear, using real PHP sessions.

The UC035 bridge, session helper, role gate and CSRF helper are copied unchanged
to a disposable loopback site. Identity and PAY validation are explicit doubles.
Two PHP workers and a pre-session barrier force the problematic arrival order.
No application DB, real account, credential, external HTTP or deployment is used.
"""
from __future__ import annotations

import argparse
import concurrent.futures
import hashlib
import http.cookiejar
import json
import os
from pathlib import Path
import shutil
import signal
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--php", default=shutil.which("php"))
    parser.add_argument("--source", type=Path, default=Path(__file__).resolve().parents[1])
    parser.add_argument("--output", type=Path, help="Optional JSON evidence, without credentials or session identifiers")
    args = parser.parse_args()
    if not args.php or not hasattr(os, "killpg"):
        print("NO EXECUTAT: a native PHP runtime and Unix worker processes are required.")
        return 2
    source = args.source.resolve()
    copied = ["SifFiscalAuditRuntimeGate.php", "SifFiscalAuditAccess.php", "SifFiscalAuditGrantSession.php",
              "SifAuthenticatedActor.php", "IntranetMutationCsrf.php", "ajax/sif/sifFiscalAudit.php"]
    blobs: dict[str, str] = {}
    with tempfile.TemporaryDirectory(prefix="uc035-bind-clear-") as temporary:
        root = Path(temporary)
        site = root / "site"
        site.mkdir()
        (root / "sessions").mkdir()
        for name in copied:
            data = (source / name).read_bytes()
            target = site / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(data)
            blobs[name] = hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()
        (site / "LegacyInvoiceReadContext.php").write_text(r'''<?php
final class RaceUser {
    public function getUsuari() { return 'Synthetic reader'; }
    public function getRols() { return ['READER', 'AUDITOR']; }
}
final class LegacyInvoiceReadContext {
    public static function open(string $page): array {
        // This barrier models a request delayed before admission to the session
        // lock. It is confined to this test double and cannot run in production.
        if (($_SERVER['HTTP_X_REPRO_DELAY'] ?? '') === '1') {
            file_put_contents(getenv('UC035_RACE_ROOT') . '/started', '1');
            $until = microtime(true) + 5;
            while (!is_file(getenv('UC035_RACE_ROOT') . '/resume') && microtime(true) < $until) usleep(10000);
            if (!is_file(getenv('UC035_RACE_ROOT') . '/resume')) throw new RuntimeException('Test barrier timed out', 503);
        }
        if (session_status() !== PHP_SESSION_ACTIVE) session_start();
        return [new RaceUser(), (object) []];
    }
    public static function persist($user, $intranet): void { $_SESSION['synthetic_refreshed'] = true; }
}
''', encoding="utf-8")
        (site / "SifFiscalAuditClient.php").write_text(r'''<?php
require_once __DIR__ . '/SifFiscalAuditGrantSession.php';
final class SifFiscalAuditClient {
    public function __construct(?string $url = null, ?string $keyId = null, ?string $secret = null, int $timeout = 10) {}
    public static function normalizeRequest(mixed $input): array { return $input; }
    public function request(string $actor, array $roles, array $input, ?array $access = null): array {
        return ['ok' => true, 'data' => [
            'scope' => $access === null ? ['kind' => 'INTERNAL'] : ['kind' => 'AUDITOR_GRANT', 'grant_id' => $access['grant_id']],
            'audit_event_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb']];
    }
}
''', encoding="utf-8")
        (site / "control.php").write_text(r'''<?php
require_once __DIR__ . '/IntranetMutationCsrf.php';
require_once __DIR__ . '/SifFiscalAuditGrantSession.php';
session_start();
$read = SifFiscalAuditGrantSession::read('Synthetic reader');
header('Content-Type: application/json');
echo json_encode(['csrf' => IntranetMutationCsrf::token('uc035_fiscal_audit'), 'selected' => $read !== null,
    'revision' => SifFiscalAuditGrantSession::revision('Synthetic reader')], JSON_THROW_ON_ERROR);
session_write_close();
''', encoding="utf-8")
        with socket.socket() as reserve:
            reserve.bind(("127.0.0.1", 0))
            port = reserve.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        environment = os.environ.copy()
        environment.update({"PHP_CLI_SERVER_WORKERS": "2", "SIF_UC035_READ_ENABLED": "1",
                            "SIF_UC035_GRANTS_ENABLED": "1", "SIF_ENV": "test", "SIF_AEAT_READ_ROLES": "READER",
                            "SIF_UC035_INTERNAL_READ_ROLES": "READER", "SIF_UC035_AUDITOR_READ_ROLES": "AUDITOR",
                            "UC035_RACE_ROOT": str(root)})
        with (root / "server.log").open("w", encoding="utf-8") as server_log:
            server = subprocess.Popen([args.php, "-d", "display_errors=0", "-d", f"session.save_path={root / 'sessions'}",
                                       "-S", f"127.0.0.1:{port}", "-t", str(site)], env=environment,
                                      stdout=server_log, stderr=server_log, start_new_session=True)
            try:
                ready = False
                for _ in range(80):
                    if server.poll() is not None:
                        break
                    try:
                        with socket.create_connection(("127.0.0.1", port), timeout=.1):
                            ready = True
                            break
                    except OSError:
                        time.sleep(.025)
                if not ready:
                    raise RuntimeError("Isolated two-worker PHP server did not start")
                cookies = http.cookiejar.CookieJar()
                opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cookies))
                with opener.open(base + "/control.php", timeout=3) as reply:
                    initial = json.load(reply)
                cookie = "; ".join(f"{item.name}={item.value}" for item in cookies)

                def request(payload: dict, delayed: bool = False) -> tuple[int, dict]:
                    headers = {"Content-Type": "application/json", "Origin": base, "Cookie": cookie,
                               "X-CSRF-Token": initial["csrf"]}
                    if delayed:
                        headers["X-Repro-Delay"] = "1"
                    req = urllib.request.Request(base + "/ajax/sif/sifFiscalAudit.php",
                                                 data=json.dumps(payload).encode(), headers=headers, method="POST")
                    try:
                        with urllib.request.urlopen(req, timeout=8) as reply:
                            return reply.status, json.load(reply)
                    except urllib.error.HTTPError as reply:
                        return reply.code, json.load(reply)

                with concurrent.futures.ThreadPoolExecutor(max_workers=2) as pool:
                    pending = pool.submit(request, {"action": "access_bind", "access_revision": initial["revision"],
                                                   "grant_id": "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa", "token": "A" * 43}, True)
                    for _ in range(100):
                        if (root / "started").exists():
                            break
                        time.sleep(.01)
                    if not (root / "started").exists():
                        raise RuntimeError("Delayed bind did not reach the pre-session barrier")
                    clear_status, clear = request({"action": "access_clear", "access_revision": initial["revision"]})
                    (root / "resume").write_text("1", encoding="utf-8")
                    bind_status, bind = pending.result()
                with opener.open(base + "/control.php", timeout=3) as reply:
                    final = json.load(reply)
                checks = {
                    "clear_confirmed": clear_status == 200 and clear.get("data", {}).get("bound") is False,
                    "clear_rotates_selection_revision": final["revision"] != initial["revision"],
                    "delayed_old_bind_rejected": bind_status == 409,
                    "late_bind_does_not_restore_session": final["selected"] is False,
                    "current_revision_returned_without_secret": bind.get("access_revision") == final["revision"]
                        and "A" * 43 not in json.dumps([clear, bind]),
                }
                report = {"scope": "Actual PHP session/bridge on loopback with two worker processes; identity and PAY are doubles",
                          "sequence": ["old bind waits before session_start", "clear completes", "old bind resumes", "inspect session"],
                          "source_blobs": blobs, "clear_status": clear_status, "late_bind_status": bind_status,
                          "session_selected_after_clear": final["selected"], "checks": checks,
                          "passed": sum(checks.values()), "failed": sum(not value for value in checks.values()),
                          "result": "PASS" if all(checks.values()) else "FAIL"}
                if args.output:
                    args.output.parent.mkdir(parents=True, exist_ok=True)
                    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
                for name, passed in checks.items():
                    print(("PASS " if passed else "FAIL ") + name)
                print(f"UC035 bind/clear HTTP race: {report['passed']} PASS / {report['failed']} FAIL")
                return 0 if all(checks.values()) else 1
            finally:
                os.killpg(server.pid, signal.SIGTERM)
                try:
                    server.wait(timeout=3)
                except subprocess.TimeoutExpired:
                    os.killpg(server.pid, signal.SIGKILL)
                    server.wait(timeout=3)


if __name__ == "__main__":
    raise SystemExit(main())
