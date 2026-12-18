"""Offline exact SQL selector tests; not MySQL locking or journal verification."""
import json
import sqlite3
from pathlib import Path

source = (Path(__file__).parents[1] / 'src/Service/PendingRefundCases.php').read_text()
method = source.split('public function committedProjectionForSettlement(', 1)[1]
settlement = method.split("$settlement=$this->query('", 1)[1].split("',[$caseId,$version,$actor])", 1)[0].replace("\\'", "'")
helper = source.split('private function projectionForRegistration(', 1)[1]
prepare = helper.split('$operationMatches=$this->query("', 1)[1].split('".($locked?', 1)[0]
assert "FOR UPDATE NOWAIT" in helper.split('public static function uniquePreparedOperation',1)[0]
db = sqlite3.connect(':memory:')
db.create_function('JSON_UNQUOTE', 1, lambda value: value)
db.executescript('''
CREATE TABLE pending_refund_settlement(case_id,version,registration_id,uuid_payment, UNIQUE(case_id,version));
CREATE TABLE pending_refund_event(case_id,version,action_name);
CREATE TABLE pending_refund_access(case_id,actor_id,can_manage);
CREATE TABLE sif_audit_event(CORRELATION_ID,RESOURCE_TYPE,ACTION,RESULT,CHANGESET_JSON);
INSERT INTO pending_refund_access VALUES ('A','operator',1),('A','reader',0);
INSERT INTO pending_refund_event VALUES ('A',2,'PARTIAL'),('A',3,'incident'),('A',4,'COMPLETED'),('B',2,'PARTIAL');
INSERT INTO pending_refund_settlement VALUES ('A',2,'first','p1'),('A',3,'bad','p3'),('A',4,'last','p2'),('B',2,'other','p4');
''')
checks = 0
for args, expected in [
    (('A',2,'operator'), [('first','p1')]),
    (('A',4,'operator'), [('last','p2')]),
    (('A',3,'operator'), []),
    (('A',2,'reader'), []),
    (('B',2,'operator'), []),
    (('A',2,'other'), []),
    (('A',5,'operator'), []),
]:
    assert db.execute(settlement,args).fetchall() == expected
    checks += 1

def add(operation, registration, action='FUND_PROJECTION_PREPARED', result='PENDING', resource='TRANSITIONAL_FUND_PROJECTION'):
    db.execute('INSERT INTO sif_audit_event VALUES(?,?,?,?,?)',
               (operation,resource,action,result,json.dumps({'refund_case_id':registration})))

def find(registration):
    return db.execute(prepare,(registration,)).fetchall()

add('ignored','first',action='FUND_PROJECTION_ACK',result='APPLIED')
add('ignored','first',result='FAILED')
add('ignored','first',resource='REFUND_REGISTRATION_CASE')
add('ignored','other')
assert find('first') == []
checks += 1
add('op1','first')
add('op1','first')
add('op2','last')
assert find('first') == [('op1',)]
assert find('last') == [('op2',)]
assert find('missing') == []
checks += 3
add('ambiguous','first')
assert len(find('first')) == 2
assert find('last') == [('op2',)]
checks += 2
print(f'PASS FAC044 projection discovery SQL: {checks} checks')
