"""Offline selector test only. Does not verify journal signatures or MySQL locks."""
import json
import sqlite3
from pathlib import Path

source = (Path(__file__).parents[1] / 'src/Service/PendingRefundCases.php').read_text()
selector = source.split('$matches=$this->query("')[1].split('",[')[0]
db = sqlite3.connect(':memory:')
db.create_function('JSON_UNQUOTE', 1, lambda value: value)
db.execute('CREATE TABLE sif_audit_event(RESOURCE_ID TEXT, RESOURCE_TYPE TEXT, CHANGESET_JSON TEXT)')
def add(reg, state='COMPLETED', decision='FAC044:one', digest='abc'):
    case = dict(state=state, input=dict(decision_ref=decision),
                evidence=dict(source_evidence_sha256=digest))
    db.execute('INSERT INTO sif_audit_event VALUES(?,?,?)',
               (reg, 'REFUND_REGISTRATION_CASE', json.dumps(dict(case=case))))
def matches():
    return db.execute(selector, ('FAC044:one', 'abc')).fetchall()

add('wrong-decision', decision='FAC044:two')
add('wrong-file', digest='other')
add('not-settled', state='PREVIEWED')
assert matches() == []
add('settled')
add('settled')
assert matches() == [('settled',)]
add('ambiguous')
assert len(matches()) == 2
print('PASS FAC044 receipt selection')

receipt = source.split('$registration=$this->query("SELECT s.registration_id')[1].split('",[')[0]
receipt = 'SELECT s.registration_id' + receipt
db.executescript("""
CREATE TABLE pending_refund_settlement(case_id,version,registration_id,cents);
CREATE TABLE pending_refund_event(case_id,version,action_name);
CREATE TABLE pending_refund_access(case_id,actor_id,can_manage);
INSERT INTO pending_refund_access VALUES ('A','operator',1),('A','reader',0);
INSERT INTO pending_refund_event VALUES ('A',2,'PARTIAL'),('A',3,'incident'),('A',4,'COMPLETED'),('B',2,'PARTIAL');
INSERT INTO pending_refund_settlement VALUES ('A',2,'first',3500),('A',3,'bad',1),('A',4,'last',6500),('B',2,'other',99);
""")
assert db.execute(receipt,('A',2,'operator')).fetchall()==[('first',)]
assert db.execute(receipt,('A',4,'operator')).fetchall()==[('last',)]
for args in [('A',3,'operator'),('A',2,'reader'),('B',2,'operator'),('A',2,'other')]:
    assert not db.execute(receipt,args).fetchall()
print('PASS FAC044 receipt access and version')

bridge = (Path(__file__).parents[1] / 'src/Service/PendingRefundRegistration.php').read_text()
pending = bridge.split('$open=RefundRegistrationSql::one($this->db,"')[1].split('",[')[0]
db.execute('DELETE FROM sif_audit_event')
add('reg1')
add('reg1')
assert db.execute(pending,('FAC044:one','one')).fetchone()==('reg1',)
assert not db.execute(pending,('FAC044:two','two')).fetchone()
db.execute("INSERT INTO pending_refund_settlement VALUES ('one',3,'reg1',1234)")
assert not db.execute(pending,('FAC044:one','one')).fetchone()
add('reg2')
assert db.execute(pending,('FAC044:one','one')).fetchone()==('reg2',)
print('PASS FAC044 unlinked registration recovery')
