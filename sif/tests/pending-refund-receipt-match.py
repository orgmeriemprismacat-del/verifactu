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

# Discovery is now owned by FAC044, shared by V5 and private reconciliation.
# SQLite does not implement MySQL locking reads; strip only that suffix.
pending = source.split('$candidates=$this->query("SELECT DISTINCT a.RESOURCE_ID')[1].split('",[')[0]
pending = ('SELECT DISTINCT a.RESOURCE_ID' + pending).removesuffix(' FOR UPDATE NOWAIT')
db.execute('DELETE FROM sif_audit_event')
def candidates(case='one'):
    return {row[0] for row in db.execute(pending, ('FAC044:'+case,case))}
assert candidates()==set()
add('reg1',state='PREVIEWED')
add('foreign',decision='FAC044:two')
assert candidates()==set()
add('reg1')
add('reg1')
assert candidates()=={'reg1'}
assert candidates('two')=={'foreign'}
db.execute("INSERT INTO pending_refund_settlement VALUES ('one',3,'reg1',1234)")
assert candidates()==set()
add('reg2')
assert candidates()=={'reg2'}
# A settlement linked to a different case must remain a visible conflict,
# not disappear and permit another registration.
db.execute("INSERT INTO pending_refund_settlement VALUES ('other',3,'reg2',1234)")
assert candidates()=={'reg2'}
add('reg3')
assert candidates()=={'reg2','reg3'}
add('reg4')
assert len(candidates())==2
print('PASS FAC044 unlinked registration selector (9 checks)')


# Recovery using the original UC028 ID, not most recent settlement version.
# Exercise the exact shared selectors used by recoverRegistration(). The full
# projector's manifest, signed identity and MySQL transactions are separate QA.
prepared = source.split('$operationMatches=$this->query("')[1].split('".($locked?',1)[0]
binding = source.split("$row=$this->query('SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name",1)[1].split("'\n            .($locked?",1)[0]
binding = 'SELECT s.case_id,s.uuid_payment,s.cents,s.version,e.action_name' + binding
db.execute('ALTER TABLE sif_audit_event ADD COLUMN CORRELATION_ID TEXT')
db.execute('ALTER TABLE sif_audit_event ADD COLUMN ACTION TEXT')
db.execute('ALTER TABLE sif_audit_event ADD COLUMN RESULT TEXT')
db.execute('ALTER TABLE pending_refund_settlement ADD COLUMN uuid_payment TEXT')
db.execute("UPDATE pending_refund_settlement SET uuid_payment='refund-'||registration_id")
def prepare(reg, op, result='PENDING'):
    db.execute('INSERT INTO sif_audit_event(RESOURCE_TYPE,CHANGESET_JSON,CORRELATION_ID,ACTION,RESULT) VALUES(?,?,?,?,?)',
               ('TRANSITIONAL_FUND_PROJECTION',json.dumps({'refund_case_id':reg}),op,'FUND_PROJECTION_PREPARED',result))
prepare('first','op-1')
prepare('first','op-1')
prepare('last','op-2')
prepare('first','ignored','ACKNOWLEDGED')
assert db.execute(prepared,('first',)).fetchall()==[('op-1',)]
assert db.execute(prepared,('last',)).fetchall()==[('op-2',)]
assert not db.execute(prepared,('unlinked',)).fetchall()
assert db.execute(binding,('first','A','operator')).fetchall()==[('A','refund-first',3500,2,'PARTIAL')]
assert db.execute(binding,('last','A','operator')).fetchall()==[('A','refund-last',6500,4,'COMPLETED')]
for args in [('first','A','reader'),('first','B','operator'),('other','A','operator'),('unlinked','A','operator')]:
    assert not db.execute(binding,args).fetchall()
prepare('first','conflicting-op')
assert len(db.execute(prepared,('first',)).fetchall())==2 # PHP uniquePreparedOperation rejects it
print('PASS FAC044 original registration selectors (10 checks, SQL only)')

# Explicit unlinked return recovery uses the live case and its manage grant.
# SQL only; the PHP owner checks exact expected version and allowed state.
selection = source.split('public function reconcileCurrentUnlinkedRegistration',1)[1]
scope = "SELECT c.version,c.state FROM pending_refund_case c" + selection.split(
    "$row=$this->query('SELECT c.version,c.state FROM pending_refund_case c",1)[1].split("',",1)[0].removesuffix(' FOR UPDATE')
db.execute("CREATE TABLE pending_refund_case(case_id,version,state)")
db.execute("INSERT INTO pending_refund_case VALUES ('A',4,'PARTIAL')")
assert db.execute(scope,('A','operator')).fetchall()==[(4,'PARTIAL')]
assert not db.execute(scope,('A','reader')).fetchall()
assert not db.execute(scope,('B','operator')).fetchall()
print('PASS FAC044 gap recovery scope selector (SQL only)')
# Any projection journal on a registration without a settlement is a conflict,
# not a chance to manufacture a settlement around a possibly applied intent.
orphan = "SELECT 1 FROM sif_audit_event" + source.split(
    '$orphan=$this->query("SELECT 1 FROM sif_audit_event',1)[1].split('",',1)[0].removesuffix(' FOR UPDATE NOWAIT')
assert db.execute(orphan,('first',)).fetchone()==(1,)
assert db.execute(orphan,('unlinked',)).fetchone() is None
print('PASS FAC044 gap recovery rejects existing/orphan projection (SQL only)')
