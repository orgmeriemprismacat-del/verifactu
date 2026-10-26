#!/usr/bin/env python3
"""UC-002/023 — execute the two SELECT-only diagnostic queries on SQLite fixtures.

NO external DB connection, no migrations or project imports. SQLite validates
portable query semantics only; MySQL8/grants/data remain NOT EXECUTED.
"""
from __future__ import annotations

import re
import sqlite3
from pathlib import Path

SQL = Path(__file__).resolve().parents[1] / 'database' / 'diagnostics' / '2026_10_19_uc002_installment_receipt_ownership_readonly.sql'
raw = SQL.read_text(encoding='utf-8')
# Strip full-line MySQL comments BEFORE splitting on semicolons; comments may
# legitimately contain punctuation and must never become SQL statements.
code = re.sub(r'(?m)^\s*--[^\n]*(?:\n|$)', '', raw)
statements = [query.strip() for query in code.split(';') if query.strip()]
if len(statements) != 2:
    raise SystemExit(f'Expected two queries, got {len(statements)}')
for query in statements:
    statement = re.sub(r'--[^\n]*(?:\n|$)', '', query).strip()
    if not re.match(r'(?is)^SELECT\s', statement) or ';' in statement:
        raise SystemExit('Unexpected non-SELECT statement')

with sqlite3.connect(':memory:') as db:
    db.executescript('''
    CREATE TABLE payment_transaction (UUID_PAYMENT TEXT PRIMARY KEY, ESTAT TEXT, TIPUS_MOVIMENT TEXT);
    CREATE TABLE payment_allocation (UUID_PAYMENT TEXT, UUID_FACTURA TEXT, IMPORT_ASSIGNAT NUMERIC, TIPUS_ASSIGNACIO TEXT);
    CREATE TABLE enrollment_fund_movement (UUID_PAYMENT TEXT, UUID_FACTURA TEXT, ID_INSC_DESTI INTEGER, IMPORT NUMERIC, MOVEMENT_TYPE TEXT);
    CREATE TABLE fact_rels (UUID_FACTURA TEXT, SOURCE_TYPE TEXT, SOURCE_ID INTEGER, RELATION_TYPE TEXT);
    ''')
    cases = [
        ('CANONICAL', 'F1', 10, 'INSTALLMENT_PAYMENT', 'CHARGE', 101, 101),
        ('CASE_VARIANT', 'F2', 20, 'installment_payment', 'CHARGE', 202, 202),
        ('BAD_OWNER', 'F3', 30, 'INSTALLMENT_PAYMENT', 'CHARGE', 999, 303),
        ('MISSING_LOT', 'F4', 40, 'INSTALLMENT_PAYMENT', 'CHARGE', None, 404),
        ('BAD_MOVEMENT', 'F5', 50, 'INSTALLMENT_PAYMENT', 'REFUND', 505, 505),
        ('PADDED', 'F6', 60, ' INSTALLMENT_PAYMENT ', 'CHARGE', 606, 606),
        ('NOT_INSTALLMENT', 'F7', 70, 'INVOICE_PAYMENT', 'CHARGE', None, None),
        ('DUPLICATE_LOT', 'F8', 80, 'INSTALLMENT_PAYMENT', 'CHARGE', 808, 808),
        ('MULTI_ALLOCATION', 'F9', 90, 'INSTALLMENT_PAYMENT', 'CHARGE', 909, 909),
    ]
    for payment, invoice, amount, kind, movement, funded, origin in cases:
        db.execute('INSERT INTO payment_transaction VALUES (?, ?, ?)', (payment, 'CONFIRMED', movement))
        db.execute('INSERT INTO payment_allocation VALUES (?, ?, ?, ?)', (payment, invoice, amount, kind))
        if funded is not None:
            db.execute('INSERT INTO enrollment_fund_movement VALUES (?, ?, ?, ?, ?)',
                       (payment, invoice, funded, amount, 'EXTERNAL_ALLOCATION'))
        if origin is not None:
            db.execute('INSERT INTO fact_rels VALUES (?, ?, ?, ?)', (invoice, 'INSCRIPCIO', origin, 'ORIGIN'))

    # Two invalid cardinalities that must not pass merely because one good lot exists.
    db.execute('INSERT INTO enrollment_fund_movement VALUES (?, ?, ?, ?, ?)',
               ('DUPLICATE_LOT', 'F8', 808, 80, 'EXTERNAL_ALLOCATION'))
    db.execute('INSERT INTO payment_allocation VALUES (?, ?, ?, ?)',
               ('MULTI_ALLOCATION', 'F10', 1, 'INVOICE_PAYMENT'))

    by_case = {row[0] for row in db.execute(statements[0])}
    by_fund = {row[0] for row in db.execute(statements[1])}
    expected_case = {'CASE_VARIANT', 'PADDED'}
    expected_fund = {'BAD_OWNER', 'MISSING_LOT', 'BAD_MOVEMENT', 'DUPLICATE_LOT', 'MULTI_ALLOCATION'}
    if by_case != expected_case:
        raise SystemExit(f'Case diagnostic: expected {expected_case}, got {by_case}')
    if by_fund != expected_fund:
        raise SystemExit(f'Fund diagnostic: expected {expected_fund}, got {by_fund}')
    for check, condition in [
        ('case variants flagged', 'CASE_VARIANT' in by_case and 'PADDED' in by_case),
        ('canonical case ignored', 'CANONICAL' not in by_case),
        ('bad enrollment owner flagged', 'BAD_OWNER' in by_fund),
        ('missing lot flagged', 'MISSING_LOT' in by_fund),
        ('non-CHARGE flagged', 'BAD_MOVEMENT' in by_fund),
        ('valid lowercase with ownership not falsely classified', 'CASE_VARIANT' not in by_fund),
        ('unrelated invoice payment ignored', 'NOT_INSTALLMENT' not in by_fund and 'NOT_INSTALLMENT' not in by_case),
        ('valid canonical installment ignored', 'CANONICAL' not in by_fund),
        ('duplicate money lot flagged', 'DUPLICATE_LOT' in by_fund),
        ('multiple invoice allocations flagged', 'MULTI_ALLOCATION' in by_fund),
    ]:
        print(f'{"PASS" if condition else "FAIL"} {check}')
        if not condition:
            raise SystemExit(f'FAIL: {check}')
print('UC-002/023 read-only SQLite fixtures: 10/10 PASS; MySQL8 NOT EXECUTED')
