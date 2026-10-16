"""Execute the production portal SQL on synthetic SQLite; not a MySQL test."""
import pathlib
import re
import sqlite3

source = (pathlib.Path(__file__).parents[2] / 'web/inc/ExistingCoursePaymentAccess.php').read_text()
queries = dict(re.findall(r"public const (\w+) = <<<'SQL'\n(.*?)\nSQL;", source, re.S))
db = sqlite3.connect(':memory:')
db.execute('CREATE TABLE inscripcions (ID TEXT, IDPAG TEXT, USUARI TEXT COLLATE NOCASE, CURS TEXT, A_PAGAR TEXT, PAGAMENT TEXT, `INSC CURS` TEXT, TIPUS_INSC TEXT, TIPUS_DESC TEXT, VALID_DESC TEXT, ANY TEXT, MES TEXT)')
base = ['101','201','student.one','COURSE','90.10','10.10','0','I','0','1','2026','10']
checks = 0
def check(ok):
    global checks
    assert ok
    checks += 1
for state in ['0', '1', 'M', 'D']:
    db.execute('DELETE FROM inscripcions')
    row = base.copy()
    row[6] = state
    db.execute('INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', row)
    check(len(db.execute(queries['OWNED_COURSE_SQL'], ('201','student.one')).fetchall()) == 1)
    check(len(db.execute(queries['SECRETARY_COURSE_SQL'], ('101',)).fetchall()) == 1)
    check(db.execute(queries['OWNED_COURSE_SQL'], ('201','other')).fetchall() == [])
    listing = db.execute(queries['COURSES_SQL'], ('student.one',)).fetchall()
    check(len(listing) == (0 if state == 'D' else 1))
    if listing:
        check(listing[0][-1] == 1)  # Exactly one IDPAG before a sibling appears
    # A duplicate owned by another person, even inactive, prevents rebind.
    other = base.copy()
    other[0], other[2], other[6] = '102', 'other', 'D'
    db.execute('INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', other)
    check(db.execute(queries['OWNED_COURSE_SQL'], ('201','student.one')).fetchall() == [])
    check(db.execute(queries['SECRETARY_COURSE_SQL'], ('101',)).fetchall() == [])
    listed_shared = db.execute(queries['COURSES_SQL'], ('student.one',)).fetchall()
    if listed_shared:
        check(listed_shared[0][-1] == 0)  # Inactive OTHER owner still blocks link
check(db.execute(queries['OWNED_COURSE_SQL'], ('201', "' OR 1=1 --")).fetchall() == [])
check(db.execute(queries['OWNED_COURSE_SQL'], ('999','student.one')).fetchall() == [])
# Demonstrate why the production PHP must still filter exact campus username:
# MySQL-like NOCASE can return a second literal account even with bound SQL.
db.execute('DELETE FROM inscripcions')
db.execute('INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', base)
variant = base.copy()
variant[0], variant[1], variant[2], variant[3] = '103', '203', 'STUDENT.ONE', 'PRIVATE_OTHER_ACCOUNT'
db.execute('INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', variant)
ambiguous = db.execute(queries['COURSES_SQL'], ('student.one',)).fetchall()
check(len(ambiguous) == 2)
check(len([row for row in ambiguous if row[2] == 'student.one']) == 1)
check(all(row[-1] == 1 for row in ambiguous))
print(f'UC106 portal production SQL: {checks} PASS / 0 FAIL (SQLite NOCASE, not MySQL)')
