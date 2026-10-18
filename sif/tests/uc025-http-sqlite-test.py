"""Local HTTP/HMAC tests, exact endpoint bytes; fixture config and SQLite factory.

Not MySQL/session/hosting/bank validation. Requires PHP mbstring/pdo_sqlite.
UC025_TEST_PHP_ARGS is JSON with optional CLI -d extension=... arguments.
UC025_TEST_UC086_SOURCE_ROOT selects the exact #927 dependency checkout and its
reconcile.php. Never copies a second gateway into the application tree.
"""
import hashlib
import hmac
import json
import os
from pathlib import Path
import re
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time
import urllib.error
import urllib.request
import uuid

ROOT = Path(__file__).resolve().parents[2]
PATH = "/api/payments/idpag-inspection.php"
ARGS = json.loads(os.environ.get("UC025_TEST_PHP_ARGS", "[]"))
AUDIT = Path(os.environ["UC025_TEST_UC086_SOURCE_ROOT"]) if os.environ.get("UC025_TEST_UC086_SOURCE_ROOT") else None
KEY = "synthetic-key"
SECRET = "synthetic-test-secret-only"
passed = 0


def check(condition, label):
    global passed
    if not condition:
        raise AssertionError(label)
    passed += 1
    print("[PASS]", label)


def main():
    with tempfile.TemporaryDirectory(prefix="uc025-http-") as raw:
        stage = Path(raw)
        (stage / "src").mkdir()
        (stage / "config").mkdir()
        (stage / "public/api/payments").mkdir(parents=True)
        shutil.copyfile(ROOT / "sif/public" / PATH.lstrip("/"), stage / "public" / PATH.lstrip("/"))
        if AUDIT:
            shutil.copyfile(AUDIT / "sif/public/api/payments/reconcile.php", stage / "public/api/payments/reconcile.php")
        preload = ""
        if AUDIT:
            for path in ["Exception/CommitOutcomeUnknownException.php", "Database/TransactionRunner.php", "Service/PaymentActionGateway.php", "Repository/PaymentActionEventRepository.php"]:
                preload += "require_once " + json.dumps(str(AUDIT / "sif/src" / path)) + ";\n"
        (stage / "src/autoload.php").write_text("<?php\nrequire_once " + json.dumps(str(ROOT / "sif/src/autoload.php")) + ";\n" + preload)
        (stage / "config/sif.php").write_text(
            "<?php return ['env'=>'test','internal_api'=>['key_id'=>'" + KEY
            + "','secret'=>'" + SECRET + "'],'payments'=>['reconcile_roles'=>['FINANCE']]];")
        (stage / "router.php").write_text("<?php\nrequire_once " + json.dumps(str(ROOT / "sif/tests/Support/Uc025HttpFixture.php"))
            + ";\nrequire __DIR__ . '/public' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);")
        database = stage / "test.sqlite"
        db = sqlite3.connect(database)
        fixture = (ROOT / "sif/tests/Contract/Uc025DiagnosticWorkflowTest.php").read_text()
        schema = re.search(r"\$this->exec\('CREATE TABLE reconciliation_run (.*?)'\);", fixture, re.S)
        if not schema:
            raise RuntimeError("Synthetic schema fixture missing")
        db.executescript("CREATE TABLE reconciliation_run " + schema.group(1))
        audit_sql = """CREATE TABLE payment_action_event (ID INTEGER PRIMARY KEY, UUID_EVENT TEXT,
            UUID_PAYMENT TEXT, PAYMENT_IDEMPOTENCY_KEY TEXT, REQUEST_ID TEXT, CORRELATION_ID TEXT,
            CAUSATION_ID TEXT, ACTION TEXT, RESULT TEXT, IS_TERMINAL INTEGER, SOURCE_ENVIRONMENT TEXT,
            SOURCE_CHANNEL TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT, REASON_CODE TEXT,
            BEFORE_HASH TEXT, AFTER_HASH TEXT, CHANGESET_JSON TEXT, ERROR_CODE TEXT, OCCURRED_AT TEXT)"""
        db.execute(audit_sql)
        db.execute("""CREATE TABLE internal_api_request(REQUEST_ID TEXT UNIQUE,KEY_ID TEXT,ACTOR_ID TEXT,
            ACTOR_ROLES TEXT,HTTP_METHOD TEXT,REQUEST_PATH TEXT,BODY_HASH TEXT,REQUESTED_AT TEXT)""")
        db.executescript("INSERT INTO inscripcions(ID,IDPAG,TIPUS_INSC) VALUES(1,15,'P'),(2,15,'P'),(3,16,'G'),(4,16,'G');")
        db.commit()
        with socket.socket() as reserve:
            reserve.bind(("127.0.0.1", 0))
            port = reserve.getsockname()[1]
        env = os.environ | {"UC025_TEST_SQLITE_FILE": str(database), "SIF_IDPAG_INSPECTION_ENABLED": "1",
            "SIF_IDPAG_INSPECTION_READ_ROLES": "FINANCE"}
        with (stage / "server.log").open("w+") as logs:
            process = subprocess.Popen(["php", *ARGS, "-S", f"127.0.0.1:{port}", str(stage / "router.php")],
                cwd=stage, env=env, stdout=logs, stderr=logs)
            try:
                for _ in range(100):
                    try:
                        with socket.create_connection(("127.0.0.1", port), timeout=.1):
                            break
                    except OSError:
                        if process.poll() is not None:
                            raise RuntimeError("PHP fixture server stopped")
                        time.sleep(.03)

                def request(payload, role="FINANCE", path=PATH, signed_path=None, method="POST",
                            bad_signature=False, timestamp=None, request_id=None, signed=True):
                    body = payload.encode() if isinstance(payload, str) else json.dumps(payload, separators=(",", ":")).encode()
                    timestamp = str(int(time.time())) if timestamp is None else str(timestamp)
                    request_id = request_id or str(uuid.uuid4())
                    canonical = "\n".join(["POST", signed_path or path, timestamp, request_id, "fixture-operator",
                        role, hashlib.sha256(body).hexdigest()])
                    signature = hmac.new(SECRET.encode(), canonical.encode(), hashlib.sha256).hexdigest()
                    headers = {"Content-Type": "application/json"}
                    if signed:
                        headers |= {"X-SIF-Key-Id": KEY, "X-SIF-Timestamp": timestamp, "X-SIF-Request-Id": request_id,
                            "X-SIF-Actor-Id": "fixture-operator", "X-SIF-Actor-Roles": role,
                            "X-SIF-Signature": ("0" * 64) if bad_signature else signature}
                    req = urllib.request.Request(f"http://127.0.0.1:{port}{path}",
                        data=None if method == "GET" else body, headers=headers, method=method)
                    try:
                        with urllib.request.urlopen(req, timeout=5) as res:
                            return res.status, json.load(res)
                    except urllib.error.HTTPError as error:
                        return error.code, json.load(error)

                query = {"action": "inspect_idpag", "idpag": 15}
                check(request(query, method="GET")[0] == 405, "HTTP method denied")
                check(request(query, signed=False)[0] == 401, "unsigned request denied")
                check(request(query, bad_signature=True)[0] == 401, "bad HMAC denied")
                check(request(query, signed_path="/wrong")[0] == 401, "signed path bound")
                check(request(query, timestamp=1)[0] == 401, "expired request denied")
                check(request(query, role="OTHER")[0] == 403, "read role denied")
                check(request("{")[0] == 422, "malformed JSON audited and denied")
                check(request({"action": "inspect_idpag", "idpag": "1 OR 1=1"})[0] == 422, "invalid identifier denied")
                code, result = request(query)
                check(code == 200 and result["diagnostic_only"] and len(result["snapshot"]["enrollments"]) == 2,
                    "authenticated real HTTP inspection")
                check(result["classification"] == "REVIEW_REQUIRED" and not result["bank_settlement_verified"],
                    "shared IDPAG never asserts bank duplication")
                token = str(uuid.uuid4())
                check(request(query, request_id=token)[0] == 200 and request(query, request_id=token)[0] == 409,
                    "real anti-replay claim")
                code, page = request({"action": "search_idpag_candidates", "limit": 1})
                check(code == 200 and page["next_after_idpag"] == 15, "HTTP candidate pagination")
                db.execute("DROP TABLE inscripcions"); db.commit()
                check(request(query)[0] == 503, "source outage cannot return successful inspection")
                check(db.execute("SELECT RESULT FROM payment_action_event ORDER BY ID DESC LIMIT 1").fetchone()[0] == "FAILED",
                    "source outage has terminal audit")
                db.execute("DROP TABLE payment_action_event"); db.commit()
                check(request(query)[0] == 503, "audit outage fails closed")
                db.execute(audit_sql); db.commit()
                if AUDIT:
                    path = "/api/payments/reconcile.php"
                    payload = {"action": "reconcile_tpv_file", "input_hash": "a" * 64, "idempotency_key": "fixture-tpv",
                        "correlation_id": "fixture-corr", "rows": [{"ds_order": "0001AB", "movement_type": "CHARGE", "amount": "23.40", "movement_date": "2026-10-16"}]}
                    code, first = request(payload, path=path)
                    check(code == 200 and first["status"] == "COMPLETED", "UC086 endpoint composes with UC025 service")
                    code, second = request(payload, path=path)
                    check(code == 200 and second["idempotency_reused"] and second["uuid_run"] == first["uuid_run"],
                        "signed replay reuses exact persisted run")
                    payload["rows"][0]["amount"] = "23.41"
                    check(request(payload, path=path)[0] == 409, "changed rows cannot reuse same declared file hash")
                    check(db.execute("SELECT COUNT(*) FROM payment_transaction").fetchone()[0] == 0,
                        "HTTP analysis creates no payments")
            except Exception:
                logs.flush(); logs.seek(0)
                print(logs.read()[-5000:])
                raise
            finally:
                process.terminate()
                process.wait(timeout=5)
                db.close()
    print(f"UC025 synthetic HTTP: {passed} PASS / 0 FAIL")


if __name__ == "__main__":
    main()
