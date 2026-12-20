"""Execute the actual sync list SQL against a synthetic queue, not hosting."""
import pathlib
import re
import sqlite3

source = pathlib.Path(__file__).resolve().parents[1] / 'src/Service/PendingRefundInboxSync.php'
sql = re.search(r'RefundRegistrationSql::rows\(\$db,"(SELECT o\.\* FROM notification_outbox o.*?)",\[', source.read_text(), re.S)[1]
# SQLite does not accept MySQL's fractional CURRENT_TIMESTAMP syntax.
sql = sql.replace('CURRENT_TIMESTAMP(6)', 'CURRENT_TIMESTAMP')
db = sqlite3.connect(':memory:')
db.executescript("""
CREATE TABLE notification_outbox(ID INTEGER PRIMARY KEY, CORRELATION_ID TEXT,
  TEMPLATE_VERSION TEXT, STATUS TEXT, NEXT_ATTEMPT_AT TEXT, TEMPLATE_CODE TEXT, PAYLOAD_JSON TEXT);
CREATE TABLE pending_refund_case(case_id TEXT PRIMARY KEY, state TEXT, version INTEGER);
INSERT INTO pending_refund_case VALUES ('a','DECISION_REQUIRED',3);
INSERT INTO pending_refund_case VALUES ('b','REVIEW',3);
""")
for i in range(1, 53):
    db.execute("INSERT INTO notification_outbox VALUES (?,?,?,'PENDING',NULL,'REFUND_CASE_INTRA','{}')",(i,'a','FAC044-v1'))
# Irrelevant, obsolete, deferred, and current incident rows.
for i,case,ver,code,payload,when in [
    (53,'a','FAC044-v1','REFUND_INCIDENT_INTRA','{"version":3}',None),
    (54,'b','FAC044-v1','REFUND_INCIDENT_INTRA','{"version":2}',None),
    (55,'b','FAC044-v1','REFUND_INCIDENT_INTRA','{"version":3}',None),
    (56,'a','other','REFUND_CASE_INTRA','{}',None),
    (57,'a','FAC044-v1','REFUND_MANAGEMENT_INTRA','{}','2999-01-01'),
    (58,'a','FAC044-v1','REFUND_MANAGEMENT_EMAIL','{}',None),
    (59,'a','FAC044-v1','REFUND_RESOLUTION_INTRA','{}',None),
    (60,'a','FAC044-v1','REFUND_TRANSFER_INTRA','{}',None),
]:
    db.execute("INSERT INTO notification_outbox VALUES (?,?,?,'PENDING',?,?,?)",(i,case,ver,when,code,payload))
def page(after,through):
    return [r[0] for r in db.execute(sql,('FAC044-v1',after,through,'REFUND_INCIDENT_INTRA',
                    'REFUND_MANAGEMENT_INTRA','REFUND_CASE_INTRA','REFUND_RESOLUTION_INTRA','REFUND_TRANSFER_INTRA'))]
through=db.execute('SELECT MAX(ID) FROM notification_outbox').fetchone()[0]
first=page(0,through)
assert first==list(range(1,27))
# First 25 may have no live audience: remain pending, don't get ACKed.
assert page(25,through)==list(range(26,52))
# Some previous rows have been ACKed; keyset does not skip later rows as OFFSET would.
db.execute("UPDATE notification_outbox SET STATUS='SENT' WHERE ID BETWEEN 26 AND 50")
db.execute("INSERT INTO notification_outbox VALUES (61,'a','FAC044-v1','PENDING',NULL,'REFUND_CASE_INTRA','{}')")
assert page(50,through)==[51,52,55,59,60]
assert page(0,61)[:25]==list(range(1,26))
assert page(60,61)==[61]
assert db.execute("SELECT COUNT(*) FROM notification_outbox WHERE ID<=25 AND STATUS='PENDING'").fetchone()[0]==25
print('PASS FAC044 keyset: blocked first batch, ACK changes, stale incident, high-water and next sweep')
