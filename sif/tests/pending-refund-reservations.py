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
assert db.execute(settle,(500,'A',1,'x',500)).rowcount==1
assert rows()==[('x',3000),('x',2000)]
db.execute(retain,('B',))
assert rows()==[('x',3000)]
assert db.execute(held,(2,)).fetchall()==[('z',999)]
print('PASS FAC044 reservation SQL')
