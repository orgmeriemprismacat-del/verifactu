import sqlite3,re
from pathlib import Path
sql=(Path(__file__).resolve().parents[1] / 'database/diagnostics/2027_01_01_uc112_order_custody_readonly.sql').read_text(encoding='utf-8')
db=sqlite3.connect(':memory:'); db.row_factory=sqlite3.Row
db.create_function('UTC_TIMESTAMP',0,lambda:'2027-01-01 05:00:00')
db.create_function('CONCAT',-1,lambda *v:''.join(str(x) for x in v))
db.executescript('''CREATE TABLE redsys_payment_intent(UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT, CURRENCY, TERMINAL, STATUS, CREATED_AT, EXPIRES_AT);
CREATE TABLE commercial_operation(UUID_OPERATION,SOURCE_TYPE,SOURCE_ID,STATUS,UUID_INTENT,UUID_FACTURA,UUID_PAYMENT);
CREATE TABLE redsys_notifications(DS_ORDER);CREATE TABLE redsys_signed_callback_evidence(DS_ORDER);CREATE TABLE payment_transaction(DS_ORDER);CREATE TABLE redsys_callback_queue(UUID_INTENT);CREATE TABLE payment_external_receipt_claim(RECEIPT_KEY);CREATE TABLE course_payment_fiscal_link(DS_ORDER);CREATE TABLE redsys_verified_intent_retirement(UUID_INTENT,DS_ORDER);CREATE TABLE redsys_payment_intent_revocation(UUID_INTENT);''')
sql=re.sub(r'^--.*$', '',sql,flags=re.M); sql=re.sub(r"SET @uc112_order = '[^']+';",'',sql); sql=sql.replace('@uc112_order',":order")
q1,q2=[q.strip() for q in sql.split(';') if q.strip()]
n=0
for ix,source in enumerate(('CURS','PACK','GRUP','USOC_ALUMNE','REGAL')):
 o=f'00000000000{ix}'; u=f'uuid-{ix}'
 db.execute('INSERT INTO redsys_payment_intent VALUES (?,?,?,?,?,?,?,?,?,?,?)',(u,o,1,source,'1','60.00','EUR','1','PENDING','2027-01-01 01:00:00','2027-01-01 02:00:00'))
 db.execute('INSERT INTO commercial_operation VALUES (?,?,?,?,?,?,?)',(u,source,'1','INTENT_CREATED',u,None,None))
 def check(label):
  global n
  row=db.execute(q1,{'order':o}).fetchone(); assert row['DIAGNOSTIC']==label,(source,row['DIAGNOSTIC']);n+=1
 check('EXPIRED_NO_LOCAL_EVIDENCE_BANK_NOT_PROVEN')
 assert len(db.execute(q2,{'order':o}).fetchall())==1;n+=1
 for table,field,value,label in [('payment_transaction','DS_ORDER',o,'MONEY_OR_CUSTODY_RECONCILIATION'),('redsys_callback_queue','UUID_INTENT',u,'MONEY_OR_CUSTODY_RECONCILIATION'),('payment_external_receipt_claim','RECEIPT_KEY','DS_ORDER|'+o,'MONEY_OR_CUSTODY_RECONCILIATION'),('course_payment_fiscal_link','DS_ORDER',o,'MONEY_OR_CUSTODY_RECONCILIATION'),('redsys_notifications','DS_ORDER',o,'BANK_RESULT_RECONCILIATION'),('redsys_signed_callback_evidence','DS_ORDER',o,'BANK_RESULT_RECONCILIATION'),('redsys_payment_intent_revocation','UUID_INTENT',u,'RETIREMENT_OR_REVOCATION_RECONCILIATION'),('redsys_verified_intent_retirement','UUID_INTENT',u,'RETIREMENT_OR_REVOCATION_RECONCILIATION')]:
  db.execute(f'INSERT INTO {table}({field}) VALUES (?)',(value,));check(label);db.execute(f'DELETE FROM {table}')
 db.execute('UPDATE redsys_payment_intent SET EXPIRES_AT=NULL WHERE UUID_INTENT=?',(u,));check('NOT_CONFIRMED_EXPIRED')
 db.execute('UPDATE redsys_payment_intent SET STATUS=\'REVIEW\' WHERE UUID_INTENT=?',(u,));check('STATUS_RECONCILIATION')
assert db.execute(q1,{'order':'missing'}).fetchall()==[];n+=1
print(f'PASS {n} synthetic SQLite checks (not MySQL)')
