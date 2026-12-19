#!/usr/bin/env python3
"""Read-only Consulta informació SQL contract with synthetic SQLite fixtures.
Not a MySQL, PHP or hosting test. Run from any directory; no real DB.
"""
import re
import sqlite3
from pathlib import Path

reader = Path(__file__).resolve().parents[1] / "app" / "IntranetEnrollmentAcademicReader.php"
source = reader.read_text(encoding="utf-8")

def sql(name):
    match = re.search(r"public const " + name + r" = '((?:\\.|[^'\\])*)';", source)
    assert match, name
    return match[1].replace("\\'", "'")

course_sql = sql("INFORMATION_COURSE_SQL")
tutor_sql = sql("INFORMATION_TUTOR_SQL")
journal_sql = sql("INFORMATION_JOURNAL_SQL")
db = sqlite3.connect(":memory:")
db.row_factory = sqlite3.Row
db.executescript("""
CREATE TABLE curs(ID_CURS TEXT, ANY INTEGER, MES TEXT, CURS TEXT, ID_AULA INTEGER,
                  NOM_CURS TEXT, HORES INTEGER, DATAI TEXT, DATAF TEXT, CURS_ESCOLAR TEXT, ESTAT TEXT);
CREATE TABLE aula(ID_AULA INTEGER, AULA TEXT, ID_CUHO INTEGER, GTAF_AULA TEXT);
CREATE TABLE rel_cuho(id_cuho INTEGER,id_hono INTEGER);
CREATE TABLE honoraris(ID INTEGER,DNI_TUTOR TEXT,PERFIL TEXT);
CREATE TABLE personal(DNI TEXT,NOM TEXT,COGNOMS TEXT);
CREATE TABLE jornades(ANY INTEGER,MES TEXT,CODI_CURS TEXT,TITOL TEXT,HORES INTEGER,
                      DATAI TEXT,DATAF TEXT,GTAF TEXT,CURS_ESCOLAR TEXT,ESTAT INTEGER);
INSERT INTO curs VALUES('2026ABC11',2026,'11','ABC',42,'Curs original',30,'2026-11-01','2026-11-30','2026/27','T');
INSERT INTO aula VALUES(42,'A',17,'GTAF-A');
INSERT INTO aula VALUES(42,'B',18,'GTAF-B');
INSERT INTO jornades VALUES(2026,'11','ABC','Jornada amb codi coincident',5,'2026-11-01','2026-11-01','J','2026/27',1);
INSERT INTO jornades VALUES(2025,'03','J01','Jornada històrica',5,'2025-03-01','2025-03-01','H','2024/25',0);
""")
def course(group="A", code="2026ABC11", year=2026, month="11", curriculum="ABC"):
    return db.execute(course_sql, (group, code, year, month, curriculum)).fetchall()

def tutors(group):
    return db.execute(tutor_sql, (group,)).fetchall()

assert len(course()) == 1 and course()[0]["TITOL"] == "Curs original" and course()[0]["GTAF"] == "GTAF-A"
assert tutors(17) == [], "a course without tutor is still found"
assert course("B")[0]["GTAF"] == "GTAF-B"
assert course("Z")[0]["AULA_MATCH"] is None and course("Z")[0]["TITOL"] == "Curs original"
assert not course(year=2025), "exact edition, not merely concatenated code"
assert not course(month="10")
assert not course(curriculum="BBB")
db.executescript("""
INSERT INTO personal VALUES('A','Tutor','Un'),('B','Tutor','Dos'),('C','No','Tutor');
INSERT INTO honoraris VALUES(1,'A','tutor'),(2,'B','tutor'),(3,'C','gestio');
INSERT INTO rel_cuho VALUES(17,1),(17,1),(17,2),(17,3),(18,3);
""")
assert [(r["TUTOR_NOM"],r["TUTOR_COG"]) for r in tutors(17)] == [('Tutor','Dos'),('Tutor','Un')]
assert not tutors(18)
assert len(course()) == 1, "multiple tutors do not multiply a course row"
db.execute("INSERT INTO aula VALUES(42,'A',19,'GTAF-alt')")
assert len(course()) == 2, "duplicate classroom results are observable, never silently picked"
assert db.execute(journal_sql,(2025,"03","J01")).fetchone()["ESTAT"] == 0
assert not db.execute(journal_sql,(2025,"04","J01")).fetchall()
db.execute("INSERT INTO jornades VALUES(2025,'03','J01','Duplicada',5,NULL,NULL,NULL,NULL,1)")
assert len(db.execute(journal_sql,(2025,"03","J01")).fetchall()) == 2
assert "count($courses) === 1 ? $courses[0] : []" in source
assert "if ($courses === [])" in source
assert "elseif (count($courses) > 1)" in source
assert all(q.lstrip().startswith("SELECT ") for q in (course_sql,tutor_sql,journal_sql))
print("Consulta informació: 18 SQL/source assertions PASS (SQLite synthetic; no DB server)")
