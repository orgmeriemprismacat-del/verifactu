#!/usr/bin/env python3
"""UC-023 read-only workspace ledger diagnostics, executed on synthetic SQLite.

No SIF, MySQL, browser, HTTP or production connections are opened.
SQLite compatibility and fixture PASS do not certify MySQL 8 or the E2E flow.
"""
import re
import sqlite3
from pathlib import Path

SQL_FILE = (Path(__file__).resolve().parents[1] / "database" / "diagnostics"
            / "2026_10_16_uc023_workspace_installment_readonly.sql")
SCHEMA = """
CREATE TABLE payment_transaction (
 UUID_PAYMENT TEXT PRIMARY KEY, IDEMPOTENCY_KEY TEXT, TIPUS_MOVIMENT TEXT,
 SOURCE_CHANNEL TEXT, METODE TEXT, IMPORT NUMERIC,
 REFERENCIA_BANCARIA TEXT, DS_ORDER TEXT, ESTAT TEXT);
CREATE TABLE payment_allocation (
 ID INTEGER, UUID_PAYMENT TEXT, UUID_FACTURA TEXT,
 IMPORT_ASSIGNAT NUMERIC, TIPUS_ASSIGNACIO TEXT);
CREATE TABLE enrollment_fund_movement (
 ID INTEGER, UUID_MOVEMENT TEXT, UUID_PAYMENT TEXT, UUID_FACTURA TEXT,
 ID_FACTURA_LINIA INTEGER, ID_INSC_DESTI INTEGER, IMPORT NUMERIC,
 MOVEMENT_TYPE TEXT);
CREATE TABLE payment_external_receipt_claim (
 RECEIPT_KEY TEXT PRIMARY KEY, RECEIPT_TYPE TEXT, RECEIPT_VALUE TEXT,
 UUID_PAYMENT TEXT REFERENCES payment_transaction(UUID_PAYMENT),
 UNIQUE (RECEIPT_TYPE, RECEIPT_VALUE));
CREATE TABLE factura_linia (ID INTEGER, UUID_FACTURA TEXT);
CREATE TABLE fact_rels (
 UUID_FACTURA TEXT, SOURCE_TYPE TEXT, SOURCE_ID INTEGER,
 ID_FACTURA_LINIA INTEGER, RELATION_TYPE TEXT);
"""


def read_queries():
    text = SQL_FILE.read_text(encoding="utf-8")
    code = "\n".join(line for line in text.splitlines()
                     if not line.lstrip().startswith("--"))
    statements = [sql.strip() for sql in code.split(";") if sql.strip()]
    if len(statements) != 5:
        raise AssertionError(f"Expected 5 SELECT queries; found {len(statements)}")
    forbidden = re.compile(
        r"\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE|TRUNCATE|"
        r"GRANT|REVOKE|CALL|SET|LOCK)\b", re.I)
    for label, sql in zip("ABCDE", statements):
        if not re.match(r"^SELECT\b", sql, re.I) or forbidden.search(sql):
            raise AssertionError(f"Query {label} violates read-only contract")
    return statements


def fixture(direct, changes):
    db = sqlite3.connect(":memory:")
    db.execute("PRAGMA foreign_keys=ON")
    db.executescript(SCHEMA)
    key = ("MANUAL|FRACCIO|EVENT:uuid-1" if direct
           else "INTRANET|PAGAMENT|COMMAND:uuid-1")
    db.execute("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
               ("P", key, "CHARGE", "INTRANET", "MANUAL", 50, "BANK-1", None, "CONFIRMED"))
    db.execute("INSERT INTO payment_allocation VALUES (?,?,?,?,?)",
               (1, "P", "F", 50, "INSTALLMENT_PAYMENT"))
    db.execute("INSERT INTO enrollment_fund_movement VALUES (?,?,?,?,?,?,?,?)",
               (1, "MOV", "P", "F", 10, 101, 50, "EXTERNAL_ALLOCATION"))
    db.execute("INSERT INTO factura_linia VALUES (?,?)", (10, "F"))
    db.execute("INSERT INTO fact_rels VALUES (?,?,?,?,?)",
               ("F", "INSCRIPCIO", 101, 10, "ORIGIN"))
    for sql, params in changes:
        db.execute(sql, params)
    db.commit()
    db.execute("PRAGMA query_only=ON")
    return db


def run():
    queries = read_queries()
    cases = [
        ("workspace-valid", False, (), set()),
        ("workspace-zero-eur", False, (
            ("UPDATE payment_transaction SET IMPORT=0", ()),
            ("UPDATE payment_allocation SET IMPORT_ASSIGNAT=0", ()),
            ("UPDATE enrollment_fund_movement SET IMPORT=0", ())), {"A"}),
        ("workspace-negative-eur", False, (
            ("UPDATE payment_transaction SET IMPORT=-5", ()),
            ("UPDATE payment_allocation SET IMPORT_ASSIGNAT=-5", ()),
            ("UPDATE enrollment_fund_movement SET IMPORT=-5", ())), {"A"}),
        ("workspace-no-reference", False, (
            ("UPDATE payment_transaction SET REFERENCIA_BANCARIA=NULL", ()),), {"A"}),
        ("workspace-wrong-channel", False, (
            ("UPDATE payment_transaction SET SOURCE_CHANNEL='WEB'", ()),), {"A"}),
        ("workspace-wrong-type", False, (
            ("UPDATE payment_transaction SET TIPUS_MOVIMENT='REFUND'", ()),), {"A"}),
        ("workspace-unequal-charge", False, (
            ("UPDATE payment_transaction SET IMPORT=51", ()),), {"A"}),
        ("workspace-extra-allocation", False, (
            ("INSERT INTO payment_allocation VALUES (?,?,?,?,?)",
             (2, "P", "F", 0, "OTHER")),), {"A"}),
        ("workspace-duplicate-external-receipt", False, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "CONFIRMED")),), {"A"}),
        ("workspace-other-payment-unconfirmed", False, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "PENDING")),), set()),
        ("workspace-fabricated-ds-order", False, (
            ("UPDATE payment_transaction SET DS_ORDER='123456789'", ()),), {"A"}),
        ("workspace-blank-ds-order", False, (
            ("UPDATE payment_transaction SET DS_ORDER='   '", ()),), {"A"}),
        ("workspace-foreign-bank-reference-claim", False, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|BANK-1", "BANK_REFERENCE", "BANK-1", "OTHER")),), {"A"}),
        ("workspace-foreign-legacy-bank-ref-claim", False, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REF|BANK-1", "BANK_REF", "BANK-1", "OTHER")),), {"A"}),
        ("workspace-own-bank-reference-claim", False, (
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|BANK-1", "BANK_REFERENCE", "BANK-1", "P")),), set()),
        ("workspace-other-bank-claim", False, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "DIFFERENT", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|DIFFERENT", "BANK_REFERENCE", "DIFFERENT", "OTHER")),), set()),
        ("workspace-no-fund", False, (
            ("DELETE FROM enrollment_fund_movement", ()),), {"B"}),
        ("workspace-two-funds", False, (
            ("INSERT INTO enrollment_fund_movement VALUES (?,?,?,?,?,?,?,?)",
             (2, "MOV2", "P", "F", 10, 101, 0, "EXTERNAL_ALLOCATION")),), {"B"}),
        ("workspace-cross-invoice-extra-fund", False, (
            ("INSERT INTO enrollment_fund_movement VALUES (?,?,?,?,?,?,?,?)",
             (2, "MOV2", "P", "OTHER-INVOICE", 99, 202, 0, "EXTERNAL_ALLOCATION")),), {"B"}),
        ("workspace-other-movement-type-ignored", False, (
            ("INSERT INTO enrollment_fund_movement VALUES (?,?,?,?,?,?,?,?)",
             (2, "MOV2", "P", "OTHER-INVOICE", 99, 202, 0, "COMPENSATION_ALLOCATION")),), set()),
        ("workspace-orphan-line", False, (
            ("UPDATE enrollment_fund_movement SET ID_FACTURA_LINIA=999", ()),), {"C"}),
        ("workspace-wrong-origin-line", False, (
            ("UPDATE fact_rels SET ID_FACTURA_LINIA=11", ()),), {"C"}),
        ("workspace-null-origin-line", False, (
            ("UPDATE fact_rels SET ID_FACTURA_LINIA=NULL", ()),), {"C"}),
        ("workspace-wrong-enrollment", False, (
            ("UPDATE enrollment_fund_movement SET ID_INSC_DESTI=102", ()),), {"C"}),
        ("direct-valid", True, (), set()),
        ("direct-zero-eur", True, (
            ("UPDATE payment_transaction SET IMPORT=0", ()),
            ("UPDATE payment_allocation SET IMPORT_ASSIGNAT=0", ()),
            ("UPDATE enrollment_fund_movement SET IMPORT=0", ())), {"D"}),
        ("direct-no-reference", True, (
            ("UPDATE payment_transaction SET REFERENCIA_BANCARIA=NULL", ()),), {"D"}),
        ("direct-synthetic-reference", True, (
            ("UPDATE payment_transaction SET REFERENCIA_BANCARIA='FRACCIO|FAKE'", ()),), {"D"}),
        ("direct-whitespace-reference", True, (
            ("UPDATE payment_transaction SET REFERENCIA_BANCARIA=' BANK-1'", ()),), {"D"}),
        ("direct-fabricated-ds-order", True, (
            ("UPDATE payment_transaction SET DS_ORDER='123456789'", ()),), {"D"}),
        ("direct-whitespace-ds-order", True, (
            ("UPDATE payment_transaction SET DS_ORDER='   '", ()),), {"D"}),
        ("direct-trailing-reference", True, (
            ("UPDATE payment_transaction SET REFERENCIA_BANCARIA='BANK-1   '", ()),), {"D"}),
        ("direct-duplicate-external-receipt", True, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "CONFIRMED")),), {"D"}),
        ("direct-other-payment-separate-reference", True, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-DIFFERENT", None, "CONFIRMED")),), set()),
        ("direct-foreign-bank-reference-claim", True, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|BANK-1", "BANK_REFERENCE", "BANK-1", "OTHER")),), {"D"}),
        ("direct-foreign-legacy-bank-ref-claim", True, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "BANK-1", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REF|BANK-1", "BANK_REF", "BANK-1", "OTHER")),), {"D"}),
        ("direct-own-bank-reference-claim", True, (
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|BANK-1", "BANK_REFERENCE", "BANK-1", "P")),), set()),
        ("direct-other-bank-claim", True, (
            ("INSERT INTO payment_transaction VALUES (?,?,?,?,?,?,?,?,?)",
             ("OTHER", "OTHER:EXTERNAL", "CHARGE", "WEB", "TRANSFERENCIA",
              50, "DIFFERENT", None, "PENDING")),
            ("INSERT INTO payment_external_receipt_claim VALUES (?,?,?,?)",
             ("BANK_REFERENCE|DIFFERENT", "BANK_REFERENCE", "DIFFERENT", "OTHER")),), set()),
        ("direct-no-allocation", True, (
            ("DELETE FROM payment_allocation", ()),), {"D"}),
        ("direct-no-fund", True, (
            ("DELETE FROM enrollment_fund_movement", ()),), {"D"}),
        ("direct-wrong-amount", True, (
            ("UPDATE payment_transaction SET IMPORT=51", ()),), {"D"}),
        ("direct-wrong-channel", True, (
            ("UPDATE payment_transaction SET SOURCE_CHANNEL='WEB'", ()),), {"D"}),
        ("direct-orphan-line", True, (
            ("UPDATE enrollment_fund_movement SET ID_FACTURA_LINIA=999", ()),), {"E"}),
        ("direct-wrong-origin-line", True, (
            ("UPDATE fact_rels SET ID_FACTURA_LINIA=11", ()),), {"E"}),
        ("direct-null-origin-line", True, (
            ("UPDATE fact_rels SET ID_FACTURA_LINIA=NULL", ()),), {"E"}),
        ("direct-wrong-enrollment", True, (
            ("UPDATE enrollment_fund_movement SET ID_INSC_DESTI=102", ()),), {"E"}),
        ("non-UC023-key-excluded", False, (
            ("UPDATE payment_transaction SET IDEMPOTENCY_KEY='OTHER:uuid-1'", ()),), set()),
        ("unconfirmed-excluded", False, (
            ("UPDATE payment_transaction SET ESTAT='PENDING'", ()),), set()),
    ]
    for index, (name, direct, changes, expected) in enumerate(cases, 1):
        db = fixture(direct, changes)
        try:
            actual = {label for label, query in zip("ABCDE", queries)
                      if db.execute(query).fetchall()}
        finally:
            db.close()
        if actual != expected:
            raise AssertionError(
                f"{name}: expected {sorted(expected)}, got {sorted(actual)}")
        print(f"PASS {index:02d} {name}: {','.join(sorted(actual)) or 'none'}")
    print(f"UC-023 read-only workspace ledger: {len(cases)} PASS / 0 FAIL (SQLite synthetic)")


if __name__ == "__main__":
    run()
