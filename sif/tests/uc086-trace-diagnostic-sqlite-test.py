"""Exercise the shipped diagnostic A on synthetic in-memory data.

Only the MySQL time expression is translated to a fixed cutoff. This verifies
grouping semantics, not MySQL syntax, collation, permissions or physical schema.
"""
import sqlite3
from pathlib import Path

sql_path = Path(__file__).parents[1] / 'database/diagnostics/2026_10_15_uc086_payment_action_trace_readonly.sql'
query = sql_path.read_text().split('-- B.')[0]
query = query.replace('NOW(6) - INTERVAL 15 MINUTE', "'2026-10-16 11:45:00'")
db = sqlite3.connect(':memory:')
db.execute('''CREATE TABLE payment_action_event (
    REQUEST_ID TEXT, CORRELATION_ID TEXT, SOURCE_ENVIRONMENT TEXT,
    SOURCE_CHANNEL TEXT, ACTOR_TYPE TEXT, ACTOR_ID TEXT, ACTOR_ROLE TEXT,
    ACTION TEXT, RESULT TEXT, IS_TERMINAL INTEGER, REASON_CODE TEXT,
    RECORDED_AT TEXT)''')

def event(action, result, *, actor='operator-1', reason=None, recent=False):
    return ('req', 'corr', 'TEST', 'SIF_API', 'HUMAN', actor, 'ROLE', action,
            result, int(result != 'REQUESTED'), reason,
            '2026-10-16 11:59:00' if recent else '2026-10-16 11:00:00')

request = event('CREATE', 'REQUESTED')
cases = [
    ('orphan', [request], True),
    ('success', [request, event('CREATE', 'SUCCEEDED')], False),
    ('reuse', [request, event('CREATE', 'REUSED')], False),
    ('failure', [request, event('CREATE', 'FAILED')], False),
    ('read cannot mask orphan', [request, event('VIEW', 'SUCCEEDED')], True),
    ('denial cannot mask orphan', [request, event('ACCESS_DENIED', 'REJECTED')], True),
    ('other actor cannot mask orphan', [request, event('CREATE', 'SUCCEEDED', actor='operator-2')], True),
    ('installment success', [event('CREATE_REQUEST', 'REQUESTED'), event('CREATE', 'SUCCEEDED')], False),
    ('installment reuse', [event('CREATE_REQUEST', 'REQUESTED'), event('IDEMPOTENCY_REUSE', 'REUSED')], False),
    ('installment rejected', [event('CREATE_REQUEST', 'REQUESTED'), event('VALIDATION_REJECTED', 'REJECTED', reason='UC023_REJECTED')], False),
    ('installment failed', [event('CREATE_REQUEST', 'REQUESTED'), event('MARK_ERROR', 'FAILED', reason='UC023_FAILED')], False),
    ('recent request', [event('CREATE', 'REQUESTED', recent=True)], False),
    ('two attempts one terminal', [request, request, event('CREATE', 'REUSED')], True),
]
for name, rows, expected in cases:
    db.execute('DELETE FROM payment_action_event')
    db.executemany('INSERT INTO payment_action_event VALUES (?,?,?,?,?,?,?,?,?,?,?,?)', rows)
    found = bool(db.execute(query).fetchall())
    assert found == expected, f'{name}: expected review={expected}, got {found}'
    print(f'PASS {name}')
print(f'{len(cases)} PASS, 0 FAIL; SQLite semantics only')
