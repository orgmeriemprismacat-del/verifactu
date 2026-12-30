"""Read-only regression for the legacy room/honorarium assignment join."""
import pathlib
import re
import sqlite3

source = (pathlib.Path(__file__).parent.parent / "app" / "CourseDetailReader.php").read_text()
sql = re.search(r"public const ROOM_SQL='([^']+)';", source).group(1)
honoraria = re.search(r"public const HONORARIA_SQL='([^']+)';", source).group(1)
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
assert [(r[0],r[1]) for r in db.execute(sql, (1,))] == [("A",10),("B",20),("C",30)]
assert list(db.execute(honoraria, (1,"tutor"))) == [("A",10,"Tutor","Actiu")]
assert list(db.execute(honoraria, (2,"tutor"))) == [("D",40,"Altra","Edicio")]
assert list(db.execute(honoraria, (3,"tutor"))) == []
print("PASS independent exact room metadata and original active tutor relation")
