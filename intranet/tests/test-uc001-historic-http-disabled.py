#!/usr/bin/env python3
"""UC-001 historical AJAX deny-mode HTTP smoke. No DB, secrets or network outside loopback."""
from __future__ import annotations

import os
import socket
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
CASES = [
    ("mostraModalConsultaInformacio_Factures.php", "GET", 503),
    ("mostraModalPrevFactura_Factures.php", "GET", 503),
    ("mostraModalConsultaInformacio_Factures.php", "POST", 405),
    ("mostraModalPrevFactura_Factures.php", "POST", 405),
    ("descarregaFactura.php", "GET", 405),
    ("descarregaFactura.php", "POST", 410),
]


def main() -> int:
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        port = listener.getsockname()[1]

    env = os.environ.copy()
    # Regardless of developer's local shell: never reach a DB or SIF HTTP service.
    env["SIF_UC001_INVOICE_PAGE_ENABLED"] = "0"
    env["SIF_UC007_QUERY_ENABLED"] = "0"
    env["SIF_UC080_DOCUMENT_ENABLED"] = "0"
    env["SIF_INTERNAL_API_ALLOW_HTTP"] = "0"
    opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
    process = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", str(ROOT)],
        cwd=str(ROOT),
        env=env,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    passed = 0
    try:
        for _ in range(100):
            if process.poll() is not None:
                raise RuntimeError("PHP loopback server exited before tests")
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=0.1):
                    break
            except OSError:
                time.sleep(0.02)
        else:
            raise RuntimeError("PHP loopback server did not start")

        for endpoint, method, expected in CASES:
            url = f"http://127.0.0.1:{port}/ajax/alumnes/{endpoint}"
            request = urllib.request.Request(
                url, method=method, data=b"id=42" if method == "POST" else None
            )
            try:
                with opener.open(request, timeout=3) as response:
                    status = response.status
                    content = response.read(1024)
            except urllib.error.HTTPError as response:
                status = response.code
                content = response.read(1024)
            if status != expected or not content.startswith(b"Error:"):
                raise AssertionError(
                    f"{endpoint} {method}: expected {expected} and generic error, got {status}"
                )
            passed += 1
            print(f"PASS {endpoint} {method}: HTTP {status}")
    finally:
        process.terminate()
        try:
            process.wait(timeout=3)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()

    print(f"UC-001 historical HTTP disabled boundary: {passed} PASS, 0 FAIL")
    return 0


if __name__ == "__main__":
    sys.exit(main())
