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
