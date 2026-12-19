"""Execute the literal SQL fragments from the PHP reader in an isolated SQLite fixture.
Checks predicate syntax and attribution detection, not PHP, MySQL or HTTP/ACL.
"""
from pathlib import Path
import re
import sqlite3

source = (Path(__file__).parent.parent / "src/Repository/EnrollmentPaymentMethodSearch.php").read_text()
confirmed = re.search(r'\$confirmed="([^"]+)";', source, re.S).group(1)
def fragments(var):
    match = re.search(r'\$' + var + r'="([^"]+)"\s*\.\s*\$methodPredicate\s*\.\s*\$confirmed\s*\.\s*"([^"]+)"', source, re.S)
    assert match, var
    return match[1] + "p.METODE IN (?)" + confirmed + match[2]

orphan = fragments("orphanSql")
missing = "SELECT DISTINCT p.IDPAG" + fragments("missing")
db = sqlite3.connect(":memory:")
db.executescript("""
CREATE TABLE payment_transaction (UUID_PAYMENT TEXT PRIMARY KEY, METODE TEXT, TIPUS_MOVIMENT TEXT, ESTAT TEXT, IMPORT NUMERIC, IDPAG INTEGER);
CREATE TABLE payment_allocation (UUID_PAYMENT TEXT,UUID_FACTURA TEXT,IMPORT_ASSIGNAT NUMERIC);
CREATE TABLE enrollment_fund_movement (UUID_PAYMENT TEXT,UUID_FACTURA TEXT,ID_FACTURA_LINIA INTEGER,ID_INSC_DESTI INTEGER,ID_INSC_ORIGEN INTEGER,MOVEMENT_TYPE TEXT,IMPORT NUMERIC);
CREATE TABLE factura_linia (ID INTEGER PRIMARY KEY,UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER);
CREATE TABLE fact_rels (UUID_FACTURA TEXT,SOURCE_TYPE TEXT,SOURCE_ID INTEGER,ID_FACTURA_LINIA INTEGER);
""")
def charge(n, idpag, amount=100, alloc=100, lot=100, line="INSCRIPCIO", movement="CHARGE", state="CONFIRMED"):
    p,f = f"P{n}",f"F{n}"
    db.execute("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?)",(p,"REDSYS",movement,state,amount,idpag))
    if alloc is not None:
        db.execute("INSERT INTO payment_allocation VALUES (?,?,?)",(p,f,alloc))
    if lot is not None:
        db.execute("INSERT INTO factura_linia VALUES (?,?,?,?)",(n,f,line,n))
        db.execute("INSERT INTO enrollment_fund_movement VALUES (?,?,?,?,?,?,?)",(p,f,n,n,None,"EXTERNAL_ALLOCATION",lot))

charge(1,101)                         # exact destination
charge(2,102,lot=40)                  # partial allocation
charge(3,103,lot=None)                # commercial document only
charge(4,104,alloc=None,lot=None)     # no allocation
charge(5,None,line="PACK")            # explicit destination, invalid line, no IDPAG
charge(6,106,movement="REFUND")       # refund not charge
charge(7,107,state="PENDING")         # pending not charge
charge(8,108,alloc=40,lot=40)         # incomplete invoice allocation
charge(9,109,line="PACK")             # canonical line-specific rels can evidence the destination
db.execute("INSERT INTO fact_rels VALUES ('F9','INSCRIPCIO',9,9)")
# Direct line ownership vs conflicting explicit line relation; two owner
# relations on a commercial line; and a relation that tries to override
# another enrollment's direct line owner.
charge(10,110)
db.execute("INSERT INTO fact_rels VALUES ('F10','INSCRIPCIO',1010,10)")
charge(11,111,line="PACK")
db.execute("INSERT INTO fact_rels VALUES ('F11','INSCRIPCIO',11,11)")
db.execute("INSERT INTO fact_rels VALUES ('F11','INSCRIPCIO',1011,11)")
charge(12,112)
db.execute("UPDATE factura_linia SET SOURCE_ID=1012 WHERE ID=12")
db.execute("INSERT INTO fact_rels VALUES ('F12','INSCRIPCIO',12,12)")
# Duplicate agreeing target evidence is not an unrelated owner.
charge(13,113)
db.execute("INSERT INTO fact_rels VALUES ('F13','INSCRIPCIO',13,13)")

positive_match = re.search(r'\$sql = "(SELECT DISTINCT m.ID_INSC_DESTI AS enrollment_id.*?)"\s*\.\s*\$methodPredicate\s*\.\s*"(.*?)"\s*\.\s*\$where', source, re.S)
assert positive_match
positive = positive_match[1] + "p.METODE IN (?)" + positive_match[2]
coverage_match = re.search(r'\$sql="(SELECT 1 AS unresolved FROM payment_transaction.*?)"\s*\.\s*\$methodPredicate\s*\.\s*"(.*?)"\s*\.\s*\$relScope\s*\.\s*"(.*?)"\s*\.\s*\$lineScope\s*\.\s*"(.*?)";', source, re.S)
assert coverage_match
coverage = coverage_match[1] + "p.METODE IN (?)" + coverage_match[2] + " AND r.SOURCE_ID IN (?)" + coverage_match[3] + " AND l.SOURCE_ID IN (?)" + coverage_match[4]
assert {r[0] for r in db.execute(missing,("REDSYS",))} == {102,103,104,108,110,111,112}
assert db.execute(orphan+" AND m.ID_INSC_DESTI IN (?) LIMIT 1",("REDSYS",5)).fetchone() == (1,)
assert db.execute(orphan+" AND m.ID_INSC_DESTI IN (?) LIMIT 1",("REDSYS",1)).fetchone() is None
assert db.execute(orphan+" AND m.ID_INSC_DESTI IN (?) LIMIT 1",("REDSYS",9)).fetchone() is None
assert db.execute(missing+" AND p.IDPAG>? ORDER BY p.IDPAG LIMIT 500",("REDSYS",103)).fetchall()==[(104,),(108,),(110,),(111,),(112,)]
for enrollment in (10,11,12):
    assert db.execute(orphan+" AND m.ID_INSC_DESTI IN (?) LIMIT 1",("REDSYS",enrollment)).fetchone() == (1,)
    assert db.execute(positive+" AND m.ID_INSC_DESTI=?",("REDSYS",enrollment)).fetchone() is None
    assert db.execute(coverage,("REDSYS",enrollment,enrollment)).fetchone() == (1,)
for enrollment in (1,9,13):
    assert db.execute(positive+" AND m.ID_INSC_DESTI=?",("REDSYS",enrollment)).fetchone() == (enrollment,)
    assert db.execute(coverage,("REDSYS",enrollment,enrollment)).fetchone() is None
# The contradictory target also gets a diagnostic, not a match.
assert db.execute(coverage,("REDSYS",1010,1010)).fetchone() == (1,)
print("Payment-method uncertainty SQL: 21 PASS (SQLite fragments; no PHP/MySQL/HTTP)")
