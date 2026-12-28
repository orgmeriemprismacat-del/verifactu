"""Offline SQL contract for AL-021; SQLite grammar adaptation of MySQL BINARY only.

This intentionally tests the actual shared scope fragment with synthetic, in-memory
rows. It is not a MySQL, PHP, endpoint, deployment, or production verification.
"""
from pathlib import Path
import re
import sqlite3

source = (Path(__file__).resolve().parents[1] / "app" / "IntranetPayerEnrollmentScope.php").read_text()
match = re.search(r'public const SQL_SUFFIX = "([^"]+)";', source)
assert match
suffix = match.group(1)
assert suffix.count("BINARY i.DNI=BINARY ?") == 1
# Exact string comparison in SQLite, where MySQL's unary BINARY is not supported.
suffix = suffix.replace("BINARY i.DNI=BINARY ?", "i.DNI COLLATE BINARY = ? COLLATE BINARY")
sql = "SELECT i.IDPAG" + suffix
db = sqlite3.connect(":memory:")
db.executescript("""
CREATE TABLE inscripcions(ID INTEGER,DNI TEXT COLLATE NOCASE,TIPUS_INSC TEXT,
    `INSC CURS` TEXT,IDPAG INTEGER,ANY INTEGER,MES INTEGER,CURS TEXT);
CREATE TABLE curs(ANY INTEGER,MES INTEGER,CURS TEXT,ID_PREU INTEGER);
CREATE TABLE preu(ID INTEGER,IMPORT TEXT);
INSERT INTO curs VALUES(2026,12,'C1',4);
INSERT INTO inscripcions VALUES(1,'ExactDNI','I','1',42,2026,12,'C1');
""")
def orders(enrollment=1, dni="ExactDNI"):
    return [row[0] for row in db.execute(sql, (enrollment, dni))]

assert orders() == [42], "eligible even without a tariff"
db.executescript("INSERT INTO preu VALUES(4,'100.00'),(4,'150.00');")
assert orders() == [42], "eligible even with ambiguous tariffs"
assert orders(dni="exactdni") == [], "exact document scope"
assert orders(enrollment=99) == [], "exact enrollment scope"
for state in ("0", "M", "2"):
    db.execute("UPDATE inscripcions SET `INSC CURS`=?", (state,))
    assert orders() == [], "non-active enrollment must remain ineligible"
db.execute("UPDATE inscripcions SET `INSC CURS`='1'")
db.execute("UPDATE inscripcions SET TIPUS_INSC='G'")
assert orders() == [], "non-individual scope"
db.execute("UPDATE inscripcions SET TIPUS_INSC='I'")
db.execute("INSERT INTO inscripcions VALUES(2,'OtherDNI','I','1',42,2026,12,'C1')")
assert orders() == [], "shared payment order"
db.execute("DELETE FROM inscripcions WHERE ID=2")
db.execute("INSERT INTO curs VALUES(2026,12,'C1',4)")
assert len(orders()) == 2, "ambiguous course is never a single qualified row"
db.execute("DELETE FROM curs")
assert orders() == [], "missing canonical course"
print("PASS shared payer eligibility SQL: 11 offline fixture checks")
