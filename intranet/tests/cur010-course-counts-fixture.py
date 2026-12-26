"""Run the actual census query on synthetic rows, adapting only MySQL syntax.
Not a MySQL parser, integration test, or runtime simulation."""
from pathlib import Path
import re
import sqlite3

source = (Path(__file__).parent / "../app/CourseStatusReader.php").read_text()
sql = source.split("$sql = <<<'SQL'\n", 1)[1].split("\nSQL;", 1)[0]
# SQLite BINARY comparison is its default, and IS supplies null-safe equality.
sql = re.sub(r"\bBINARY\s+", "", sql).replace("<=>", "IS")
db = sqlite3.connect(":memory:")
db.executescript("""
CREATE TABLE curs (`ANY` INTEGER, MES TEXT, CURS TEXT, NOM_CURS TEXT, ESTAT TEXT);
CREATE TABLE inscripcions (ID INTEGER, `ANY` INTEGER, MES TEXT, CURS TEXT, `INSC CURS` TEXT,
TIPUS_INSC TEXT, A_PAGAR INTEGER, PAGAMENT INTEGER, ENTITAT TEXT, USOC_PAYMENT_MODEL TEXT,
OBSERVACIONS TEXT, pag_observacions TEXT, FACTURA_RELACIONADA TEXT);
CREATE TABLE regal (CODI TEXT, USAT INTEGER, FACT_REL TEXT);
INSERT INTO curs VALUES (2027,'01','ACO','Test','1'),(2027,'01','PROJ','Zero','P'),(2027,'02','ACO','Other','1');
INSERT INTO inscripcions VALUES
(1,2027,'01','ACO','0','I',50,10,'','', '', '', NULL),
(2,2027,'01','ACO','1','I',50,50,'School','', '', '', NULL),
(3,2027,'01','ACO','0','I',10,10,'','ENTITY_FINANCING', '', '', NULL),
(4,2027,'01','ACO','0','R',0,0,'','', 'CURS REGAL','GOOD','F'),
(5,2027,'01','ACO','0','R',0,0,'','', 'CURS REGAL','MISSING','F'),
(6,2027,'01','ACO','0','I',50,10,'School','', 'CURS REGAL','MISSING','F'),
(7,2027,'01','ACO','0','R',0,0,'','', 'CURS REGAL','DUP','F'),
(8,2027,'01','ACO','X','I',50,50,'School','', '', '', NULL),
(9,2027,'02','ACO','0','I',50,50,'School','', '', '', NULL),
(10,2027,'01','ACO','0','I',0,0,'','', '', 'LINK','F'),
(11,2027,'01','ACO','0','R',0,0,'','', 'CURS REGAL','MULTI','F');
INSERT INTO regal VALUES ('GOOD',4,'F'),('DUP',7,'F'),('DUP',999,'F'),('LINK',10,'F'),
('MULTI',11,'F'),('OTHER',11,'F');
""")
rows = db.execute(sql, (2027, "01", 2027, "01")).fetchall()
assert rows == [("ACO","Test","1",5,3,2,2,4),("PROJ","Zero","P",0,0,0,0,0)], rows
assert db.execute(sql,(2027,"02",2027,"02")).fetchall()==[("ACO","Other","1",1,1,0,1,0)]
print("CUR010 census fixture: valid/invalid gifts, shared codes, entity & USOC counts, zero courses, period PASS")

# Test legacy schema without the optional column, using the same fixed substitution as PHP.
legacy = sql.replace("i.USOC_PAYMENT_MODEL", "NULL AS USOC_PAYMENT_MODEL")
db.execute("ALTER TABLE inscripcions DROP COLUMN USOC_PAYMENT_MODEL")
assert db.execute(legacy, (2027,"01",2027,"01")).fetchall() == [("ACO","Test","1",5,3,2,1,4),("PROJ","Zero","P",0,0,0,0,0)]
print("CUR010 legacy WEB schema without optional USOC role PASS")
