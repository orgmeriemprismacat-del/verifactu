"""UC-018 recovery marker regression with an isolated, synthetic SQLite database.

Run: python3 sif/tests/gift_confirmation_recovery_marker_sql_no_db.py
Extracts the actual PHP reader's WEB SQL. Only MySQL BINARY comparison is
adapted to SQLite BLOB comparison. This is not MySQL/HTTP or deployment QA.
"""
import re
import sqlite3
from pathlib import Path

root = Path(__file__).resolve().parents[2]
source = (root / "sif/src/Service/GiftRedemptionConfirmationRecoveryReader.php").read_text(encoding="utf-8")
sql = re.search(r'"(SELECT r.ID, r.CODI, r.IMPORT,[\s\S]+?LIMIT 2)"', source).group(1)
binary = "BINARY i.pag_observacions = BINARY r.CODI"
assert sql.count(binary) == 1
sql = sql.replace(binary, "CAST(i.pag_observacions AS BLOB) = CAST(r.CODI AS BLOB)")
db = sqlite3.connect(":memory:")
db.row_factory = sqlite3.Row
db.executescript("""
CREATE TABLE regal(ID INTEGER PRIMARY KEY, CODI TEXT, IMPORT NUMERIC, USAT INTEGER);
CREATE TABLE inscripcions(ID INTEGER PRIMARY KEY, DNI TEXT, TIPUS_DOCUMENT TEXT,
 PAIS_EMISSOR_DOCUMENT TEXT, TIPUS_INSC TEXT, `INSC CURS` TEXT, A_PAGAR NUMERIC,
 pag_observacions TEXT, OBSERVACIONS TEXT);
""")
cases = [
    ("explicit R", "I", "R", 0, "gift-a", None, 1),
    ("legacy observation", "I", None, 0, "gift-a", "CURS REGAL", 1),
    ("legacy type", "R", None, 0, "gift-a", None, 1),
    ("no marker", "I", None, 0, "gift-a", "normal", 0),
    ("unpaid", "I", "R", 5, "gift-a", None, 0),
    ("mismatch", "I", "R", 0, "gift-b", None, 0),
    ("case mismatch", "I", "R", 0, "GIFT-A", None, 0),
    ("other enrollment status", "X", "R", 0, "gift-a", None, 0),
    ("null amount", "I", "R", None, "gift-a", None, 0),
    ("lowercase explicit marker", "I", "r", 0, "gift-a", None, 1),
]
for i, (label, kind, marker, amount, code, obs, expect) in enumerate(cases, 1):
    db.execute("INSERT INTO regal VALUES(?,?,?,?)", (i, "gift-a", 100, i))
    db.execute("INSERT INTO inscripcions VALUES(?,?,?,?,?,?,?,?,?)",
               (i, "TEST", "PASSAPORT", "FR", kind, marker, amount, code, obs))
    rows = db.execute(sql, (i,)).fetchall()
    assert len(rows) == 1 and rows[0]["ELIGIBLE"] == expect, label
    print("PASS", label)
db.execute("INSERT INTO regal VALUES(?,?,?,?)", (99, "wrong-code", 100, 1))
rows = db.execute(sql, (1,)).fetchall()
assert len(rows) == 2 and sorted(x["ELIGIBLE"] for x in rows) == [0, 1]
print("PASS duplicate includes non-eligible link")
print("11/11 synthetic SQLite scenarios; no real MySQL")
db.close()
