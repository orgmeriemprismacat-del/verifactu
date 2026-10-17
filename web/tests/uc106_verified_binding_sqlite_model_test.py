"""UC106: independent SQLite model of the verified-account read predicates.

Synthetic only. The actual production queries are MySQL; this test does NOT
certify those queries, hosting, proofs, data or Moodle identity assignments.
"""
import sqlite3

db = sqlite3.connect(":memory:")
db.row_factory = sqlite3.Row
db.executescript("""
CREATE TABLE i(id INTEGER PRIMARY KEY,idpag INTEGER,usuari TEXT,status TEXT,kind TEXT,apagar TEXT,pagat TEXT);
CREATE TABLE b(id INTEGER PRIMARY KEY,idpag INTEGER,owner TEXT,origin TEXT,uid INTEGER,status TEXT,proof TEXT,verifier TEXT,verified_at TEXT,revoked_at TEXT);
INSERT INTO i VALUES (101,201,'12345678','0','I','90.10','10.10');
INSERT INTO i VALUES (102,202,'87654321','0','I','90.10','10.10');
INSERT INTO b VALUES (101,201,'12345678','https://campus-dev.example.test',19,'VERIFIED',printf('%064d',1),'staff','2026-10-17',NULL);
INSERT INTO b VALUES (102,202,'87654321','https://campus-dev.example.test',19,'VERIFIED',printf('%064d',2),'staff','2026-10-17',NULL);
""")

# Equivalent semantics for the supported SQLite subset, not literal MySQL SQL.
sql = """SELECT i.id,i.idpag FROM i JOIN b
 ON b.id=i.id AND b.idpag=i.idpag
 AND CAST(i.usuari AS TEXT) COLLATE BINARY=b.owner COLLATE BINARY
 WHERE b.origin COLLATE BINARY=? AND b.uid=? AND b.status='VERIFIED'
 AND b.proof IS NOT NULL AND length(b.proof)=64
 AND b.verifier<>'' AND b.verified_at IS NOT NULL AND b.revoked_at IS NULL
 AND i.status IN ('0','1','M') AND i.usuari<>'0'
 AND NOT EXISTS(SELECT 1 FROM i AS other WHERE other.idpag=i.idpag AND other.id<>i.id)"""

def own(origin="https://campus-dev.example.test", uid=19):
    return [tuple(r) for r in db.execute(sql, (origin, uid))]

checks = 0
def check(ok):
    global checks
    assert ok
    checks += 1

check(own() == [(101,201),(102,202)])
check(own(uid=20) == [])
check(own(origin="https://campus-pre.example.test") == [])
check(own(origin="HTTPS://campus-dev.example.test") == [])
for field, value in [
    ("status","PENDING"),("status","REVOKED"),("proof","broken"),
    ("verifier",""),("verified_at",None),("revoked_at","2026-10-17"),
    ("owner","00012345678"),("uid",20),
    ("origin","https://different.example.test"),("idpag",999)
]:
    db.execute(f"UPDATE b SET {field}=? WHERE id=101", (value,))
    check(own() == [(102,202)])
    db.rollback()

db.execute("INSERT INTO i VALUES (103,201,'55555555','D','I','10.00','0.00')")
check(own() == [(102,202)])  # inactive sibling still blocks payment
db.rollback()

db.execute("DELETE FROM b WHERE id=101")
check(own() == [(102,202)])  # never infer ownership when binding absent
print(f"UC106 synthetic SQLite verified binding: {checks} PASS / 0 FAIL (not MySQL/PHP/Moodle)")
