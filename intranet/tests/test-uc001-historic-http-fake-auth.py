#!/usr/bin/env python3
"""UC-001 HTTP integration with REAL historic PHP controller, origin policy and SHA gate; FAKE session/DB.

No real user session, permission backend, MySQL, PDF, or external network is involved.
Only documents in a disposable temp directory are exposed to a localhost PHP server.
"""
from __future__ import annotations

import os
import hashlib
import shutil
import socket
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
from pathlib import Path

SOURCE = Path(__file__).resolve().parents[1]
WRAPPERS = [
    "mostraModalConsultaInformacio_Factures.php",
    "mostraModalPrevFactura_Factures.php",
]
# Full-role session and database are simulated; origin and read-channel SHA gate are real.
FAKE_SECURITY = {
    "SifInvoiceReadContext.php": r"""<?php
class SifInvoiceReadContext {
    public static function authenticate(): array {
        $role = $_SERVER['HTTP_X_FAKE_ROLE'] ?? '';
        if ($role === '') throw new RuntimeException('missing fake actor', 401);
        return ['test-actor', [$role]];
    }
}
""",
    "Uc001LegacyInvoiceLookup.php": r"""<?php
class Uc001LegacyInvoiceLookup {
    public static function assertFullReader(string $actor, array $roles): void {
        if (!in_array('FULL', $roles, true)) throw new RuntimeException('not full', 403);
    }
}
""",
    "ConnexioGestio.php": r"""<?php
class ConnexioGestio {
    public function connectarBD(): void {}
    public function desconectarBD(): void {}
    public function prepare(string $sql): FakeHistoricalStatement {
        if (!str_contains($sql, 'FROM factures WHERE ID = ?')
            || !str_starts_with(trim($sql), 'SELECT ')) {
            throw new RuntimeException('invalid historical SELECT', 503);
        }
        return new FakeHistoricalStatement();
    }
}
class FakeHistoricalStatement {
    public int $num_rows = 0;
    private int $id = 0;
    private array $result = [];
    public function bind_param(string $types, &$id): void { $this->id = (int) $id; }
    public function execute(): bool { return true; }
    public function store_result(): bool {
        $this->num_rows = $this->id === 42 ? 1 : 0;
        return true;
    }
    public function bind_result(&...$variables): void { $this->result = &$variables; }
    public function fetch(): bool {
        if ($this->num_rows !== 1) return false;
        $row = [42, 12, 2024, 'A/000123',
            'Empresa Error <script>alert(1)</script>', 'Q12345678',
            'Curs Error de Mostreig'];
        foreach ($row as $i => $value) $this->result[$i] = $value;
        return true;
    }
}
""",
}


def main() -> int:
    with tempfile.TemporaryDirectory(prefix="uc001-historic-http-fake-") as tmp:
        root = Path(tmp)
        (root / "ajax/alumnes").mkdir(parents=True)
        shutil.copy2(SOURCE / "Uc001LegacyInvoiceDetail.php", root / "Uc001LegacyInvoiceDetail.php")
        for name in WRAPPERS:
            shutil.copy2(SOURCE / "ajax/alumnes" / name, root / "ajax/alumnes" / name)
        for name, body in FAKE_SECURITY.items():
            (root / name).write_text(body, encoding="utf-8")
        # Real application origin/XHR policy; only session/role and DB are fake.
        shutil.copy2(SOURCE / "LegacyInvoiceMutationAuthorization.php",
                     root / "LegacyInvoiceMutationAuthorization.php")
        # Exact real read-channel gate; only its session-bootstrap and actor are
        # fake fixtures. Their temporary SHA pins are NOT deployment approvals.
        shutil.copy2(SOURCE / "Uc001ReadChannelGate.php", root / "Uc001ReadChannelGate.php")
        (root / "inc").mkdir()
        bootstrap = root / "inc/comprovarSessio.php"
        original_bootstrap = b"<?php // SYNTHETIC TEST BOOTSTRAP, never executed\n"
        bootstrap.write_bytes(original_bootstrap)
        def blob_sha(data: bytes) -> str:
            return hashlib.sha1(b"blob " + str(len(data)).encode() + b"\0" + data).hexdigest()
        with socket.socket() as listener:
            listener.bind(("127.0.0.1", 0))
            port = listener.getsockname()[1]

        env = os.environ.copy()
        env["SIF_UC001_INVOICE_PAGE_ENABLED"] = "1"
        env["SIF_UC007_QUERY_ENABLED"] = "1"
        env["SIF_ENV"] = "test"
        env["SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB"] = blob_sha(original_bootstrap)
        env["SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB"] = blob_sha(
            (root / "SifInvoiceReadContext.php").read_bytes())
        env["INTRANET_ALLOWED_ORIGINS"] = f"http://127.0.0.1:{port}"
        proc = subprocess.Popen(
            ["php", "-S", f"127.0.0.1:{port}", "-t", str(root)],
            cwd=root, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
        )
        opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
        origin = f"http://127.0.0.1:{port}"
        cases = [
            (WRAPPERS[0], "GET", "42", "FULL", origin, 200),
            (WRAPPERS[1], "GET", "42", "FULL", origin, 200),
            (WRAPPERS[0], "GET", "0", "FULL", origin, 422),
            (WRAPPERS[0], "GET", "abc", "FULL", origin, 422),
            (WRAPPERS[1], "GET", "999", "FULL", origin, 404),
            (WRAPPERS[1], "GET", "42", "MINIMAL", origin, 403),
            (WRAPPERS[0], "GET", "42", "FULL", "https://untrusted.invalid", 403),
            (WRAPPERS[0], "POST", "42", "FULL", origin, 405),
        ]
        passed = 0
        try:
            for _ in range(100):
                if proc.poll() is not None:
                    raise RuntimeError("PHP server exited before tests")
                try:
                    with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                        break
                except OSError:
                    time.sleep(0.02)
            else:
                raise RuntimeError("PHP loopback did not start")
            for endpoint, method, invoice_id, role, request_origin, expected in cases:
                url = f"{origin}/ajax/alumnes/{endpoint}?id={invoice_id}"
                req = urllib.request.Request(
                    url, method=method, data=b"id=42" if method == "POST" else None,
                    headers={"Origin": request_origin,
                             "X-Requested-With": "XMLHttpRequest",
                             "X-Fake-Role": role},
                )
                try:
                    with opener.open(req, timeout=3) as response:
                        status, body = response.status, response.read().decode("utf-8")
                except urllib.error.HTTPError as response:
                    status, body = response.code, response.read().decode("utf-8")
                if status != expected:
                    raise AssertionError(f"{endpoint}: expected {expected} got {status}: {body[:120]}")
                if status == 200:
                    if ('class="uc001-historical-readonly"' not in body
                        or "Curs Error de Mostreig" not in body
                        or "&lt;script&gt;alert(1)&lt;/script&gt;" not in body
                        or "<script>alert(1)</script>" in body):
                        raise AssertionError("Incorrect authorised historic markup escaping")
                elif not body.startswith("Error:"):
                    raise AssertionError("Failure leaked internal details or returned success markup")
                passed += 1
                print(f"PASS {endpoint} {method} {invoice_id} {role}: HTTP {status}")
            # The actual origin/XHR boundary is tested, not a permissive stub.
            # A same-site GET often sends Referer but no Origin.
            extra_headers = [
                ("valid referrer only", {
                    "Referer": origin + "/alumnes/factura/",
                    "X-Requested-With": "XMLHttpRequest", "X-Fake-Role": "FULL",
                }, 200),
                ("no origin or referrer", {
                    "X-Requested-With": "XMLHttpRequest", "X-Fake-Role": "FULL",
                }, 403),
                ("missing X-Requested-With", {
                    "Origin": origin, "X-Fake-Role": "FULL",
                }, 403),
                ("external referrer only", {
                    "Referer": "https://untrusted.invalid/forged",
                    "X-Requested-With": "XMLHttpRequest", "X-Fake-Role": "FULL",
                }, 403),
            ]
            for label, headers, expected in extra_headers:
                url = f"{origin}/ajax/alumnes/{WRAPPERS[0]}?id=42"
                req = urllib.request.Request(url, method="GET", headers=headers)
                try:
                    with opener.open(req, timeout=3) as response:
                        status, body = response.status, response.read().decode("utf-8")
                except urllib.error.HTTPError as response:
                    status, body = response.code, response.read().decode("utf-8")
                if status != expected:
                    raise AssertionError(f"{label}: expected {expected}, got {status}")
                if status == 200 and 'class="uc001-historical-readonly"' not in body:
                    raise AssertionError("Authorized referrer-only request lacked historic markup")
                if status != 200 and not body.startswith("Error:"):
                    raise AssertionError("Rejected request leaked details")
                passed += 1
                print(f"PASS {label}: HTTP {status}")
            # Prove the REAL SHA gate closes if the synthetic bootstrap changes
            # after its explicit test-only approval. Restore it before cleanup.
            bootstrap.write_bytes(b"<?php // TAMPERED SYNTHETIC BOOTSTRAP\n")
            url = f"{origin}/ajax/alumnes/{WRAPPERS[0]}?id=42"
            headers = {"Origin": origin, "X-Requested-With": "XMLHttpRequest",
                       "X-Fake-Role": "FULL"}
            try:
                try:
                    with opener.open(urllib.request.Request(url, headers=headers), timeout=3) as response:
                        actual = response.status
                except urllib.error.HTTPError as response:
                    actual = response.code
                if actual != 503:
                    raise AssertionError(f"tampered approved session bootstrap: expected 503, got {actual}")
                passed += 1
                print("PASS tampered pinned bootstrap: HTTP 503")
            finally:
                bootstrap.write_bytes(original_bootstrap)
            with opener.open(urllib.request.Request(url, headers=headers), timeout=3) as response:
                if response.status != 200 or 'class="uc001-historical-readonly"' not in response.read().decode("utf-8"):
                    raise AssertionError("restoring exact approved fake bootstrap did not reopen read channel")
            passed += 1
            print("PASS restored pinned bootstrap: HTTP 200")
        finally:
            proc.terminate()
            try:
                proc.wait(timeout=3)
            except subprocess.TimeoutExpired:
                proc.kill()
                proc.wait()
        print(f"UC-001 HTTP with fake auth and GESTIO: {passed} PASS, 0 FAIL")
    return 0


if __name__ == "__main__":
    sys.exit(main())
