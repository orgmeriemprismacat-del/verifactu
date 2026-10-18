"""Execute exactly the three UC025a IDPAG read-only SELECTs in isolated SQLite.
No PHP/MySQL, environment, external network, real banking data or writes to SIF.
"""
import re
import sqlite3
from pathlib import Path

source = (Path(__file__).resolve().parents[1] / "src/Repository/IdpagInspectionRepository.php").read_text()


def statement(key):
    pattern = rf"'{re.escape(key)}'\s*=>\s*\$this->read\(\$sif,\s*'([^']+)'\s*,\s*\[([^\]]+)\]\)"
    found = re.search(pattern, source, re.S)
    if not found:
        raise AssertionError(f"missing exact repository SELECT for {key}")
    sql, values = found.groups()
    assert sql.strip().upper().startswith("SELECT "), key
    assert values.count("$idpag") == sql.count("?"), key
    return sql


con = sqlite3.connect(":memory:")
con.row_factory = sqlite3.Row
con.executescript("""
CREATE TABLE redsys_payment_intent(UUID_INTENT TEXT, DS_ORDER TEXT, IDPAG INTEGER,
 SOURCE_TYPE TEXT, SOURCE_ID TEXT, EXPECTED_AMOUNT TEXT, CURRENCY TEXT,
 STATUS TEXT, EXPIRES_AT TEXT, CREATED_AT TEXT);
CREATE TABLE redsys_callback_queue(ID INTEGER PRIMARY KEY, UUID_JOB TEXT,
 UUID_INTENT TEXT, STATUS TEXT, ATTEMPTS INTEGER, UUID_PAYMENT TEXT, UUID_FACTURA TEXT,
 LAST_ERROR TEXT, RESULT_JSON TEXT);
CREATE TABLE redsys_signed_callback_evidence(ID INTEGER PRIMARY KEY,
 DS_ORDER TEXT, STATUS TEXT, IMPORT TEXT, RESPONSE_CODE TEXT);
CREATE TABLE payment_transaction(DS_ORDER TEXT, IDPAG INTEGER);
CREATE TABLE redsys_notifications(DS_ORDER TEXT, IDPAG INTEGER);
CREATE TABLE fact_rels(DS_ORDER TEXT, IDPAG INTEGER);
INSERT INTO redsys_payment_intent VALUES
 ('intent-15','00015',15,'GRUP','group-15','25.50','EUR','PENDING',NULL,'2026-10-18'),
 ('intent-16','00016',16,'CURS','course-16','19.00','EUR','PENDING',NULL,'2026-10-18');
INSERT INTO redsys_callback_queue(ID, UUID_JOB, UUID_INTENT, STATUS, ATTEMPTS, LAST_ERROR)
 VALUES (1,'job-15','intent-15','RETRY',2,'PRIVATE error body'),
        (2,'job-16','intent-16','QUEUED',0,'PRIVATE');
INSERT INTO redsys_signed_callback_evidence(ID,DS_ORDER,STATUS,IMPORT,RESPONSE_CODE)
 VALUES (1,'00015','CAPTURED','25.50','0000'), (2,'00016','CAPTURED','19.00','0000');
""")
checks = 0
for key in ("intents", "jobs", "signed_evidence"):
    query = statement(key)
    params = [15] * query.count("?")
    found = con.execute(query, params).fetchall()
    assert len(found) == 1, (key, found)
    order = found[0]["DS_ORDER"]
    assert order == "00015", (key, order)
    print(f"[PASS] {key}: IDPAG 15 isolated from 16")
    checks += 1
    fields = list(found[0].keys())
    assert not any(secret in fields for secret in ("LAST_ERROR", "RESULT_JSON", "SNAPSHOT_JSON"))
    checks += 1
    print(f"[PASS] {key}: no raw payload or free-text error in projection")
    empty = con.execute(query, [999] * query.count("?")).fetchall()
    assert empty == [], (key, empty)
    checks += 1
    print(f"[PASS] {key}: unrelated IDPAG has no rows")

assert con.execute(statement("jobs"), [16]).fetchone()["UUID_JOB"] == "job-16"
checks += 1
print("[PASS] independent IDPAG 16 job remains accessible")
con.close()
print(f"UC025 IDPAG intent/queue SQLite: {checks} PASS / 0 FAIL")
