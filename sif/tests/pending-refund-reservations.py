"""Exercise the actual FAC044 reservation and release SQL without MySQL lock semantics."""
from pathlib import Path
import sqlite3

source = (Path(__file__).parents[1] / 'src/Service/PendingRefundCases.php').read_text()
def sql(prefix):
    return prefix + source.split("$this->query('" + prefix, 1)[1].split("'", 1)[0].removesuffix(' FOR UPDATE')

held = sql('SELECT lot_uuid,reserved_cents FROM pending_refund_lot')
reduce = sql('UPDATE pending_refund_lot SET reserved_cents=?')
db = sqlite3.connect(':memory:')
db.executescript("""
CREATE TABLE pending_refund_lot(case_id,enrollment_id,lot_uuid,reserved_cents,PRIMARY KEY(case_id,lot_uuid));
INSERT INTO pending_refund_lot VALUES ('A',1,'x',6000),('A',1,'y',4000),('B',1,'x',2000),('C',2,'z',999);
""")
def rows():
    return db.execute(held,(1,)).fetchall()

assert rows()==[('x',6000),('x',2000),('y',4000)]
assert db.execute(reduce,(3500,'A',1,'x',6000)).rowcount==1
assert db.execute(reduce,(0,'A',1,'y',4000)).rowcount==1
assert rows()==[('x',3500),('x',2000)]
assert db.execute(reduce,(0,'A',1,'x',3501)).rowcount==0
assert db.execute(reduce,(2500,'A',1,'x',3000)).rowcount==0  # stale expected reserve
assert db.execute(reduce,(3000,'A',1,'x',3500)).rowcount==1
assert rows()==[('x',3000),('x',2000)]
assert db.execute(reduce,(0,'B',1,'x',2000)).rowcount==1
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
assert db.execute(reduce,(2000,'A',1,'x',3000)).rowcount==1
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',3,3000,500)).rowcount==0
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',4,3000,500)).rowcount==1
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='D'").fetchone()==(1200,)
# Simulate a later PREPARE failure: the owning transaction rolls back both rows.
db.rollback()
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='A' AND lot_uuid='x'").fetchone()==(3000,)
assert db.execute("SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case WHERE case_id='A'").fetchone()==('AUTHORIZED',500,3000,4)
db.execute('BEGIN')
assert db.execute(reduce,(2000,'A',1,'x',3000)).rowcount==1
assert db.execute(case_cas,('PARTIAL',1500,2000,5,'A',4,3000,500)).rowcount==1
db.commit()
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='A' AND lot_uuid='x'").fetchone()==(2000,)
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='D'").fetchone()==(1200,)
assert db.execute("SELECT state,confirmed_cents,reserved_cents,version FROM pending_refund_case WHERE case_id='A'").fetchone()==('PARTIAL',1500,2000,5)
print('PASS FAC044 reservation SQL, stale CAS and owner rollback')

# Decision CAS: same lot held by another case; rollback after a stale case
# version must restore all reductions. No-op reductions are skipped in PHP.
decision_cas = sql('UPDATE pending_refund_case SET state=?,authorized_cents=?,reserved_cents=?,display_json=?,version=version+1')
db.executescript("""
ALTER TABLE pending_refund_case ADD COLUMN authorized_cents INTEGER;
ALTER TABLE pending_refund_case ADD COLUMN display_json TEXT;
INSERT INTO pending_refund_case VALUES ('D','DECISION_REQUIRED',0,1200,1,0,'{}');
""")
db.commit()
db.execute('BEGIN')
assert db.execute(reduce,(600,'D',1,'x',1200)).rowcount==1
assert db.execute(decision_cas,('AUTHORIZED',600,600,'{}','D',2,'DECISION_REQUIRED',0,0,1200)).rowcount==0
db.rollback()
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='D'").fetchone()==(1200,)
db.execute('BEGIN')
assert db.execute(reduce,(600,'D',2,'x',1200)).rowcount==0  # wrong enrollment
assert db.execute(reduce,(600,'D',1,'x',1200)).rowcount==1
assert db.execute(decision_cas,('AUTHORIZED',600,600,'{}','D',1,'DECISION_REQUIRED',0,0,1200)).rowcount==1
assert db.execute(decision_cas,('AUTHORIZED',600,600,'{}','D',1,'DECISION_REQUIRED',0,0,1200)).rowcount==0
assert db.execute("SELECT reserved_cents FROM pending_refund_lot WHERE case_id='A' AND lot_uuid='x'").fetchone()==(2000,)
db.commit()
assert db.execute("SELECT state,authorized_cents,reserved_cents,version FROM pending_refund_case WHERE case_id='D'").fetchone()==('AUTHORIZED',600,600,2)
print('PASS FAC044 decision CAS, foreign lot and rollback')

# V5.3: exercise only SQL persistence and authorization-event selection.
# Synthetic events do not attest a UC028 return or WEB ACK.
import json
latest = "SELECT action_name,allocation_json" + source.split(
    '$q=$db->prepare("SELECT action_name,allocation_json', 1)[1].split('");', 1)[0].removesuffix(' FOR UPDATE')
db.executescript("""
CREATE TABLE pending_refund_event(case_id,version,action_name,allocation_json,PRIMARY KEY(case_id,version));
INSERT INTO pending_refund_case VALUES ('E','DECISION_REQUIRED',0,10000,1,0,'{}');
INSERT INTO pending_refund_lot VALUES ('E',3,'a',6000),('E',3,'b',4000);
INSERT INTO pending_refund_event VALUES ('E',1,'decision',NULL);
""")
proof = dict(schema='FAC044_PARTIAL_AUTH_V1', authorized_cents=3500, undecided_cents=6500,
             lots=[dict(enrollment_id=3, lot_uuid='a', before_cents=6000, authorized_cents=3500, undecided_cents=2500),
                   dict(enrollment_id=3, lot_uuid='b', before_cents=4000, authorized_cents=0, undecided_cents=4000)])
db.execute('BEGIN')
assert db.execute(decision_cas,('AUTHORIZED',3500,10000,'{}','E',1,'DECISION_REQUIRED',0,0,10000)).rowcount==1
db.execute("INSERT INTO pending_refund_event VALUES ('E',2,'authorize_partial',?)",(json.dumps(proof),))
assert db.execute(held,(3,)).fetchall()==[('a',6000),('b',4000)]
assert json.loads(db.execute(latest,('E',2)).fetchone()[1])==proof
db.rollback()
assert db.execute(latest,('E',2)).fetchone() is None
assert db.execute(held,(3,)).fetchall()==[('a',6000),('b',4000)]
assert db.execute(decision_cas,('AUTHORIZED',3500,10000,'{}','E',1,'DECISION_REQUIRED',0,0,10000)).rowcount==1
db.execute("INSERT INTO pending_refund_event VALUES ('E',2,'authorize_partial',?)",(json.dumps(proof),))
assert db.execute(reduce,(2500,'E',3,'a',6000)).rowcount==1
assert db.execute(case_cas,('DECISION_REQUIRED',3500,6500,3,'E',2,10000,0)).rowcount==1
db.execute("INSERT INTO pending_refund_event VALUES ('E',3,'PARTIAL',NULL)")
assert db.execute(held,(3,)).fetchall()==[('a',2500),('b',4000)]
assert json.loads(db.execute(latest,('E',3)).fetchone()[1])==proof
assert db.execute(decision_cas,('PARTIAL',10000,6500,'{}','E',3,'DECISION_REQUIRED',3500,3500,6500)).rowcount==1
db.execute("INSERT INTO pending_refund_event VALUES ('E',4,'authorize',NULL)")
assert db.execute(latest,('E',4)).fetchone()==('authorize',None)
assert json.loads(db.execute(latest,('E',3)).fetchone()[1])==proof
assert db.execute(held,(3,)).fetchall()==[('a',2500),('b',4000)]
db.rollback()
print('PASS FAC044 V5.3 hold, settlement CAS, next authorization and immutable event selector (SQL only)')

# Direct requests check ALL original receipt roots, including spent lots and
# cases with zero reserved cents. Only the MySQL locking clause is removed.
prior_receipt_case = "SELECT DISTINCT case_id FROM pending_refund_lot" + source.split(
    '$this->query("SELECT DISTINCT case_id FROM pending_refund_lot', 1)[1].split('",', 1)[0].removesuffix(' FOR UPDATE')
prior_receipt_case = prior_receipt_case.replace('$marks','?,?')
db.execute("INSERT INTO pending_refund_lot VALUES ('CLOSED',4,'old-root',0)")
db.execute("INSERT INTO pending_refund_lot VALUES ('ANOTHER',5,'new-root',3500)")
assert db.execute(prior_receipt_case,(4,'new-root','old-root')).fetchone()==('CLOSED',)
assert db.execute(prior_receipt_case,(4,'new-root','unrelated')).fetchone() is None
assert db.execute(prior_receipt_case,(5,'new-root','old-root')).fetchone()==('ANOTHER',)
db.rollback()
print('PASS FAC044 previous direct receipt lookup includes zero-reserve cases (SQL only)')

# Review link: include closed cases but reject ambiguities and authenticate
# the actual actor before disclosing the canonical case ID.
direct_review = "SELECT DISTINCT case_id FROM pending_refund_lot" + source.split(
    '$this->query("SELECT DISTINCT case_id FROM pending_refund_lot',1)[1].split('",',1)[0].removesuffix(' FOR UPDATE')
direct_review = direct_review.replace('$marks','?,?')
assert direct_review == prior_receipt_case
assert source.count('$this->originalReceiptCases($enrollment,$roots)') == 2
db.execute("INSERT INTO pending_refund_lot VALUES ('CLOSED',4,'old-root',0)")
assert db.execute(direct_review,(4,'old-root','unrelated')).fetchall()==[('CLOSED',)]
db.execute("INSERT INTO pending_refund_lot VALUES ('OTHER',4,'new-root',3500)")
assert len(db.execute(direct_review,(4,'old-root','new-root')).fetchall())==2
assert not db.execute(direct_review,(9,'old-root','new-root')).fetchall()
db.execute("INSERT INTO pending_refund_case VALUES ('CLOSED','COMPLETED',3500,0,9,3500,'{}')")
db.execute("CREATE TABLE pending_refund_access(case_id,actor_id)")
db.execute("INSERT INTO pending_refund_access VALUES ('CLOSED','operator')")
visible_review = "SELECT c.case_id FROM pending_refund_case c" + source.split(
    "$visible=$this->query('SELECT c.case_id FROM pending_refund_case c",1)[1].split("',",1)[0].removesuffix(' FOR UPDATE')
assert db.execute(visible_review,('CLOSED','operator')).fetchone()==('CLOSED',)
assert not db.execute(visible_review,('CLOSED','other')).fetchone()
db.rollback()
print('PASS FAC044 closed case review, ambiguity and ACL (SQL only)')
