"""Exercise the actual FAC044 reservation and release SQL without MySQL lock semantics."""
from pathlib import Path
import sqlite3

source = (Path(__file__).parents[1] / 'src/Service/PendingRefundCases.php').read_text()
def sql(prefix):
    return prefix + source.split("$this->query('" + prefix, 1)[1].split("'", 1)[0].removesuffix(' FOR UPDATE')

held = sql('SELECT lot_uuid,reserved_cents FROM pending_refund_lot')
split = sql('UPDATE pending_refund_lot SET reserved_cents=?')
retain = sql('UPDATE pending_refund_lot SET reserved_cents=0')
settle = sql('UPDATE pending_refund_lot SET reserved_cents=reserved_cents-?')
db = sqlite3.connect(':memory:')
db.executescript("""
CREATE TABLE pending_refund_lot(case_id,enrollment_id,lot_uuid,reserved_cents,PRIMARY KEY(case_id,lot_uuid));
INSERT INTO pending_refund_lot VALUES ('A',1,'x',6000),('A',1,'y',4000),('B',1,'x',2000),('C',2,'z',999);
""")
def rows():
    return db.execute(held,(1,)).fetchall()

assert rows()==[('x',6000),('x',2000),('y',4000)]
db.execute(split,(3500,'A','x'))
db.execute(split,(0,'A','y'))
assert rows()==[('x',3500),('x',2000)]
assert db.execute(settle,(3501,'A',1,'x',3501)).rowcount==0
assert db.execute(settle,(500,'A',1,'x',3000)).rowcount==0  # stale expected reserve
assert db.execute(settle,(500,'A',1,'x',3500)).rowcount==1
assert rows()==[('x',3000),('x',2000)]
db.execute(retain,('B',))
assert rows()==[('x',3000)]
assert db.execute(held,(2,)).fetchall()==[('z',999)]
# New case compare-and-set and exact reservation read-back.
case_cas = sql('UPDATE pending_refund_case SET state=?,confirmed_cents=?,reserved_cents=?,version=?')
db.executescript("""
CREATE TABLE pending_refund_case(case_id PRIMARY KEY,state,confirmed_cents,reserved_cents,version);
INSERT INTO pending_refund_case VALUES ('A','AUTHORIZED',500,3000,4);
INSERT INTO pending_refund_lot VALUES ('D',1,'x',1200);
""")
db.commit()
db.execute('BEGIN')
assert db.execute(settle,(1000,'A',1,'x',3000)).rowcount==1
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',3,3000,500)).rowcount==0
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',4,3000,500)).rowcount==1
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='D'").fetchone()==(1200,)
# Simulate a later PREPARE failure: the owning transaction rolls back both rows.
db.rollback()
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='A' AND lot_uuid='x'").fetchone()==(3000,)
assert db.execute("SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case WHERE case_id='A'").fetchone()==('AUTHORIZED',500,3000,4)
db.execute('BEGIN')
assert db.execute(settle,(1000,'A',1,'x',3000)).rowcount==1
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',4,3000,500)).rowcount==1
db.commit()
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='A' AND lot_uuid='x'").fetchone()==(2000,)
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='D'").fetchone()==(1200,)
assert db.execute("SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case WHERE case_id='A'").fetchone()==('PARTIAL',1500,2000,5)
print('PASS FAC044 reservation SQL, stale CAS and owner rollback')
