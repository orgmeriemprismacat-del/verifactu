"""SQLite regression for the actual SQL predicate, with MySQL JSON type adapters.
No hosting/real DB. The native MySQL locking and PHP integration remain separate.
"""
from pathlib import Path
import json
import re
import sqlite3

source = (Path(__file__).resolve().parents[1] / "src/Repository/DocumentJobRepository.php").read_text()
predicate = re.search(r'private static function transitionalPdfPredicate.*?return "(.*?)";', source, re.S).group(1).replace("{$alias}", "j")
db = sqlite3.connect(":memory:")
def json_type(value):
    # JSON_EXTRACT adapter returns raw JSON, as MySQL does.
    if value is None:
        return None
    v = json.loads(value)
    return {bool:"BOOLEAN", str:"STRING", int:"INTEGER", float:"DOUBLE", type(None):"NULL", dict:"OBJECT", list:"ARRAY"}[type(v)]
def extract(value, path):
    return json.dumps(json.loads(value)[path[2:]]) if path[2:] in json.loads(value) else None
db.create_function("JSON_EXTRACT", 2, extract)
db.create_function("JSON_TYPE", 1, json_type)
db.create_function("JSON_UNQUOTE", 1, lambda value: json.loads(value) if value and isinstance(json.loads(value), str) else value)
db.executescript("""
CREATE TABLE document_job(UUID_FACTURA TEXT, DOCUMENT_TYPE TEXT, STATUS TEXT);
CREATE TABLE factura_registres(UUID_FACTURA TEXT, TIPUS_REGISTRE TEXT, PAYLOAD_JSON TEXT);
""")
fixtures = [
    ("valid", "PDF", '{"fiscal_qr_enabled":false}'),
    ("legacy", "PDF", '{"fiscal_qr_enabled":true}'),
    ("missing", "PDF", '{}'),
    ("string", "PDF", '{"fiscal_qr_enabled":"false"}'),
    ("number", "PDF", '{"fiscal_qr_enabled":0}'),
    ("null", "PDF", '{"fiscal_qr_enabled":null}'),
    ("malformed", "PDF", '{"fiscal_qr_enabled":'),
    ("duplicate", "PDF", '{"fiscal_qr_enabled":false}'),
    ("none", "PDF", None),
    ("xml", "XML", '{"fiscal_qr_enabled":false}'),
    ("qr", "QR", '{"fiscal_qr_enabled":false}'),
]
for name, kind, payload in fixtures:
    for status in ("PENDING", "RETRY", "PROCESSING", "ERROR", "COMPLETED"):
        db.execute("INSERT INTO document_job VALUES (?,?,?)", (name, kind, status))
    if payload is not None:
        db.execute("INSERT INTO factura_registres VALUES (?, 'ALTA', ?)", (name, payload))
db.execute("INSERT INTO factura_registres VALUES ('duplicate','ALTA','{}')")
db.execute("INSERT INTO factura_registres VALUES ('valid','ANULACION','{}')")
for status in ("PENDING", "RETRY", "PROCESSING", "ERROR", "COMPLETED"):
    eligible = db.execute(f"SELECT UUID_FACTURA FROM document_job j WHERE STATUS=? AND {predicate}", (status,)).fetchall()
    assert eligible == [("valid",)], (status, eligible)
deferred = db.execute(f"SELECT COUNT(*) FROM document_job j WHERE DOCUMENT_TYPE='PDF' AND STATUS IN ('PENDING','RETRY','PROCESSING') AND NOT {predicate}").fetchone()[0]
assert deferred == 24, deferred
for status in ("PENDING","RETRY","PROCESSING"):
    db.execute(f"UPDATE document_job AS j SET STATUS='TESTED' WHERE STATUS=? AND {predicate}", (status,))
assert db.execute("SELECT COUNT(*) FROM document_job WHERE STATUS='TESTED' AND UUID_FACTURA <> 'valid'").fetchone()[0] == 0
assert db.execute("SELECT COUNT(*) FROM document_job WHERE STATUS='TESTED'").fetchone()[0] == 3
print("PASS: explicit false PDF scope, 8 deferred types x 3 statuses, no historical/QR/XML mutations")
