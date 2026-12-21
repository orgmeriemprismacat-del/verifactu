"""SQLite check of the exact discovery SQL; no PHP, locks, or MySQL ACK test."""
from pathlib import Path
import re
import sqlite3

source = (Path(__file__).resolve().parents[1] / 'src/Service/TransitionalProjectionRecoveryQueue.php').read_text()
query = re.search(r'\$sql = "(SELECT DISTINCT .*?)";', source, re.S).group(1)
db = sqlite3.connect(':memory:')
db.execute('''CREATE TABLE sif_audit_event (
 UUID_EVENT TEXT, RESOURCE_TYPE TEXT, RESOURCE_ID TEXT, CORRELATION_ID TEXT,
 ACTION TEXT, RESULT TEXT, CAUSATION_ID TEXT, AFTER_HASH TEXT)''')
resource = 'TRANSITIONAL_FUND_PROJECTION'
ops = [str(n) * 64 for n in range(1, 7)]


def prepare(op, member, event):
    db.execute('INSERT INTO sif_audit_event VALUES(?,?,?,?,?,?,?,?)',
               (event, resource, member, op, 'FUND_PROJECTION_PREPARED', 'PENDING', None, 'digest'))


def ack(op, member, event, cause, digest='digest', res=resource):
    db.execute('INSERT INTO sif_audit_event VALUES(?,?,?,?,?,?,?,?)',
               (event, res, member, op, 'FUND_PROJECTION_ACK', 'APPLIED', cause, digest))


def page(after=None, limit=100):
    cursor = ' AND p.CORRELATION_ID>?' if after else ''
    return [r[0] for r in db.execute(query+cursor+' ORDER BY p.CORRELATION_ID LIMIT '+str(limit+1), (after,) if after else ())]


# Fully acknowledged identities are absent; an operation with only one of
# two ACKs remains discoverable exactly once.
prepare(ops[0], '17', 'p1'); ack(ops[0], '17', 'a1', 'p1')
prepare(ops[1], '17', 'p2'); prepare(ops[1], '18', 'p3'); ack(ops[1], '17', 'a2', 'p2')
# Wrong cause, wrong digest, wrong member and foreign resource cannot hide a PREPARE.
prepare(ops[2], '19', 'p4'); ack(ops[2], '19', 'a3', 'wrong')
prepare(ops[3], '20', 'p5'); ack(ops[3], '20', 'a4', 'p5', 'wrong')
prepare(ops[4], '21', 'p6'); ack(ops[4], '22', 'a5', 'p6')
prepare(ops[5], '23', 'p7'); ack(ops[5], '23', 'a6', 'p7', res='UNRELATED')
assert page() == ops[1:]
assert page(limit=2) == ops[1:4]  # 2 + one look-ahead; token belongs to last returned row
assert page(after=ops[2], limit=2) == ops[3:]
ack(ops[1], '18', 'a7', 'p3')
assert page() == ops[2:]
assert page(after=ops[5]) == []
print('PASS: 5 recovery-selector assertions; SQLite only')
