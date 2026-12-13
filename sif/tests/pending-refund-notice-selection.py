"""Offline selector test, no SMTP, payment changes or live recipients."""
from pathlib import Path
import sqlite3

root = Path(__file__).parents[1] / 'src/Service'
internal = (root / 'PendingRefundInboxSync.php').read_text()
worker = (root / 'RefundRegistrationNotificationWorker.php').read_text()
batch = internal.split('$rows=RefundRegistrationSql::rows($db,"')[1].split('",[Pending')[0]
active = worker.split('? " AND EXISTS (')[1].split('"')[0]
db = sqlite3.connect(':memory:')
db.executescript("""
CREATE TABLE notification_outbox(ID, CORRELATION_ID, TEMPLATE_CODE, TEMPLATE_VERSION, STATUS, NEXT_ATTEMPT_AT, PAYLOAD_JSON);
CREATE TABLE pending_refund_case(case_id, state, version);
INSERT INTO pending_refund_case VALUES ('open','REVIEW',3), ('resolved','IN_PROGRESS',4);
INSERT INTO notification_outbox VALUES
(1,'open','REFUND_INCIDENT_INTRA','FAC044-v1','PENDING',NULL,'{"version":3}'),
(2,'open','REFUND_INCIDENT_INTRA','FAC044-v1','SENT',NULL,'{"version":3}'),
(3,'open','REFUND_INCIDENT_INTRA','FAC044-v1','PENDING',NULL,'{"version":1}'),
(4,'resolved','REFUND_INCIDENT_INTRA','FAC044-v1','PENDING',NULL,'{"version":4}');
""")
params = ('FAC044-v1','REFUND_INCIDENT_INTRA','REFUND_MANAGEMENT_INTRA')
assert [row[0] for row in db.execute(batch.replace('CURRENT_TIMESTAMP(6)','CURRENT_TIMESTAMP'),params)] == [1]
query = "SELECT ID FROM notification_outbox WHERE STATUS='PENDING' AND EXISTS (" + active
assert db.execute(query).fetchall() == [(1,)]
db.execute("UPDATE pending_refund_case SET state='IN_PROGRESS'")
assert not db.execute(query).fetchall()
db.execute("INSERT INTO notification_outbox SELECT 5,CORRELATION_ID,'REFUND_MANAGEMENT_INTRA',TEMPLATE_VERSION,STATUS,NULL,PAYLOAD_JSON FROM notification_outbox WHERE ID=3")
assert [r[0] for r in db.execute(batch.replace('CURRENT_TIMESTAMP(6)','CURRENT_TIMESTAMP'),params)] == [5]
print('PASS FAC044 notice selection')
