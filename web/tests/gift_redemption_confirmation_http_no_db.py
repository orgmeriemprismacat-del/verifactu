"""UC-018 HTTP boundary fixture: real PHP endpoint/crypto, fake WEB database.

Run: python3 web/tests/gift_redemption_confirmation_http_no_db.py
Requires PHP CLI with OpenSSL; never connects to WEB/SIF or sends mail.
"""
import hashlib
import os
from pathlib import Path
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
VIEW = "0123456789abcdef"
ENDPOINT = "mostrar_confirmacio_bescanvia.php"


def run(root):
    root = Path(root)
    app = root / "app"
    public = root / "public"
    (app / "inc").mkdir(parents=True)
    (public / "ajax").mkdir(parents=True)
    for name in ("PayBrowserAccess.php", "GiftRedemptionConfirmationToken.php"):
        shutil.copyfile(ROOT / "web/app/inc" / name, app / "inc" / name)
    shutil.copyfile(ROOT / "web/public/ajax" / ENDPOINT, public / "ajax" / ENDPOINT)
    (app / "PrismaWebLayout.php").write_text(
        "<?php final class PrismaWebLayout { public static function path(string $p): string {return __DIR__.'/'. $p;} }",
        encoding="utf-8",
    )
    (app / "inc/PrismaPayUrls.php").write_text(
        "<?php final class PrismaPayUrls {public static function webBase(): string {return 'https://web-dev.prisma.cat';}}",
        encoding="utf-8",
    )
    (app / "ConnexioBBDD_PreparedStatment.php").write_text("""<?php
final class ConnexioBBDDSTMT {
    public function connectarBD() {
        header('X-Test-DB: attempted');
        if (($_SERVER['HTTP_X_FIXTURE_MODE'] ?? '') === 'down') throw new RuntimeException('fixture down');
    }
    public function prepare($sql) {
        if (!str_starts_with($sql, 'SELECT ')) throw new RuntimeException('non-read');
        return new class {
            public function bind_param($t, &$id) { return $t === 'i' && $id === 1234; }
            public function execute() { return ($_SERVER['HTTP_X_FIXTURE_MODE'] ?? '') !== 'execute-fail'; }
            public function store_result() { return true; }
            public function num_rows() { return ($_SERVER['HTTP_X_FIXTURE_MODE'] ?? '') === 'absent' ? 0 : 1; }
        };
    }
    public function closeStmt() {}
    public function desconectarBD() {}
}
""", encoding="utf-8")
    env = dict(os.environ, SIF_ENV="test",
               SIF_GIFT_REDEMPTION_CONFIRMATION_SECRET="ab" * 32)
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = subprocess.Popen(
        ["php", "-S", f"127.0.0.1:{port}", "-t", str(public)],
        env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
    )
    try:
        for _ in range(50):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.2):
                    break
            except OSError:
                time.sleep(.1)
        else:
            raise RuntimeError("PHP fixture server did not start")

        def token(age=0):
            return subprocess.check_output(
                ["php", "-r", 'require $argv[1]; echo GiftRedemptionConfirmationToken::issue(1234,time()-(int)$argv[2]);',
                 str(app / "inc/GiftRedemptionConfirmationToken.php"), str(age)],
                env=env, text=True,
            )

        valid, expired = token(), token(901)
        tampered = valid[:25] + ("A" if valid[25] != "A" else "B") + valid[26:]
        cookie = "pay_access_" + hashlib.sha256(ENDPOINT.encode()).hexdigest()[:16] + "_" + VIEW

        def check(name, status, value=None, mode="", method="GET", view=VIEW, delete=False, db=False):
            headers = {"X-Fixture-Mode": mode}
            if value is not None:
                headers["Cookie"] = cookie + "=" + value
            req = urllib.request.Request(
                f"http://127.0.0.1:{port}/ajax/{ENDPOINT}?view={view}",
                method=method, headers=headers,
            )
            try:
                response = urllib.request.urlopen(req, timeout=5)
            except urllib.error.HTTPError as error:
                response = error
            with response:
                content = response.read().decode()
                hdr = response.headers
                assert response.status == status, (name, response.status)
                assert bool(hdr.get("Set-Cookie")) == delete, name
                assert bool(hdr.get("X-Test-DB")) == db, name
                assert "no-store" in hdr.get("Cache-Control", ""), name
                assert hdr.get("Referrer-Policy") == "no-referrer", name
                if delete:
                    h = hdr["Set-Cookie"].lower()
                    assert all(x in h for x in ("max-age=0", "secure", "httponly", "samesite=strict",
                                                f"path=/ajax/{ENDPOINT}")), name
                assert ("Acabes de bescanviar el teu regal." in content) == (status == 200), name
                assert valid not in content and expired not in content, name
            print(f"PASS {name}: {status}")

        check("temporary DB failure", 503, valid, "down", db=True)
        # Discard the first successful body after receiving its headers.
        req = urllib.request.Request(
            f"http://127.0.0.1:{port}/ajax/{ENDPOINT}?view={VIEW}",
            headers={"Cookie": cookie + "=" + valid},
        )
        with urllib.request.urlopen(req, timeout=5) as response:
            assert response.status == 200
            assert not response.headers.get("Set-Cookie"), "lost body must not consume or renew view"
        print("PASS lost response body: view retained")
        check("retry same token and view", 200, valid, db=True)
        check("repeat read within original TTL", 200, valid, db=True)
        check("execute failed", 503, valid, "execute-fail", db=True)
        check("absent redemption", 400, valid, "absent", delete=True, db=True)
        check("expired", 400, expired, delete=True)
        check("tampered", 400, tampered, delete=True)
        check("missing cookie after terminal", 400)
        check("wrong view", 400, valid, view="0123456789abcdea")
        check("POST forbidden", 405, valid, method="POST")
    finally:
        server.terminate()
        server.wait(timeout=5)


if __name__ == "__main__":
    with tempfile.TemporaryDirectory(prefix="uc018-http-") as directory:
        run(directory)
