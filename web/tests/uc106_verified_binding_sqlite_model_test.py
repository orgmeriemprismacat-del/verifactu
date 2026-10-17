"""UC106: SQLite model of the ORIGINAL automatic Moodle.username -> WEB.USUARI.

This does not execute MySQL SQL, HTTP or Moodle, and cannot validate
existing person data. No manual binding or auto-backfill exists in this model.
"""
import sqlite3

db=sqlite3.connect(':memory:')
db.execute("""CREATE TABLE inscripcions (
 id INTEGER PRIMARY KEY, idpag INTEGER, usuari INTEGER, state TEXT,
 kind TEXT, total TEXT, paid TEXT
)""")
db.executemany("INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?)",[
    (101,201,12345678,'0','I','90.10','10.10'),
    (102,202,12345678,'1','I','90.10','10.10'),
    (103,203,87654321,'0','I','90.10','0.00'),
    (104,204,12345678,'D','I','90.10','0.00'),
    (105,205,0,'0','I','90.10','0.00')
])
# Logical model: actual PHP rejects noncanonical IDs before querying.
sql="""SELECT i.id,i.idpag,
 CASE WHEN EXISTS(SELECT 1 FROM inscripcions o
                  WHERE o.idpag=i.idpag AND o.id<>i.id) THEN 0 ELSE 1 END
 FROM inscripcions i
 WHERE CAST(i.usuari AS TEXT) COLLATE BINARY=?
   AND i.usuari<>0 AND i.state IN ('0','1','M')
 ORDER BY i.id"""
def canonical(username):
    return isinstance(username,str) and username.isascii() and username.isdecimal()         and not username.startswith('0') and int(username)<2**63 and str(int(username))==username
def owned(username):
    if not canonical(username): return []
    return db.execute(sql,(username,)).fetchall()
def can_issue_payment(username,idpag):
    return [(id,ip) for id,ip,unique in owned(username)
            if str(ip)==str(idpag) and unique==1]
pass_count=0
def check(condition,label):
    global pass_count
    assert condition,label
    pass_count+=1

check(owned('12345678')==[(101,201,1),(102,202,1)],
      'existing two enrollments of the same WEB owner visible automatically')
check(owned('87654321')==[(103,203,1)],'other owner sees only its enrollment')
check(owned('55555555')==[],'missing owner has no courses')
for value in ('', '0','012345678','12345678 ','1e2','+12345678','12345678.0',
              'X12345678','９９９','999999999999999999999999'):
    check(owned(value)==[],'noncanonical Moodle username refused: '+repr(value))
check(can_issue_payment('12345678',201)==[(101,201)],'one original payable IDPAG')
check(can_issue_payment('87654321',201)==[],'other owner cannot pay foreign IDPAG')
check(can_issue_payment('12345678',203)==[],'owner cannot pay another owner IDPAG')
db.execute("INSERT INTO inscripcions VALUES (106,201,87654321,'D','I','90.10','0.00')")
check(owned('12345678')==[(101,201,0),(102,202,1)],
      'inactive sibling still makes IDPAG nonunique')
check(can_issue_payment('12345678',201)==[],'duplicate IDPAG fails closed')
db.execute("DELETE FROM inscripcions WHERE id=106")
check(can_issue_payment('12345678',201)==[(101,201)],'original IDPAG recovered unchanged')
check(not any('binding' in row[0] for row in db.execute(
    "SELECT name FROM sqlite_master WHERE type='table'")),
    'model requires no manual enrollment binding table')
print(f'UC106 SQLite automatic original WEB owner model: {pass_count} PASS / 0 FAIL (not MySQL/HTTP)')
