"""Read-only regression for the legacy room/honorarium assignment join."""
import pathlib
import re
import sqlite3

source = (pathlib.Path(__file__).parent.parent / "app" / "CourseDetailReader.php").read_text()
sql = re.search(r"public const ROOM_SQL='([^']+)';", source).group(1)
db = sqlite3.connect(":memory:")
db.executescript("""
CREATE TABLE aula(ID_AULA INT, ID_CUHO INT, AULA TEXT, DATA_REVISIO TEXT, DATA_INFORME TEXT, OBS TEXT);
CREATE TABLE rel_cuho(ID_CUHO INT, ID_HONO INT, ACTIU INT);
CREATE TABLE honoraris(ID INT, PERFIL TEXT, DNI_TUTOR TEXT);
CREATE TABLE personal(DNI TEXT, NOM TEXT, COGNOMS TEXT);
INSERT INTO aula VALUES (1,10,'A',NULL,NULL,''),(1,20,'B',NULL,NULL,''),(1,30,'C',NULL,NULL,''),(2,40,'D',NULL,NULL,'');
INSERT INTO honoraris VALUES (100,'tutor','T'),(101,'tutor','OLD'),(102,'corrector','X'),(103,'tutor','Z');
INSERT INTO rel_cuho VALUES (10,100,1),(10,101,0),(10,102,1),(20,101,0),(20,102,1),(40,103,1);
INSERT INTO personal VALUES ('T','Tutor','Actiu'),('OLD','Tutor','Anterior'),('X','Altre','Perfil'),('Z','Altra','Edicio');
""")
assert [(r[0],r[4],r[5]) for r in db.execute(sql, ("tutor",1))] == [
    ("A","Tutor","Actiu"),("B",None,None),("C",None,None)]
assert [(r[0],r[4]) for r in db.execute(sql, ("tutor",2))] == [("D","Altra")]
print("PASS exact classrooms, active tutor, inactive assignment, unrelated role, unassigned rooms and edition isolation")
