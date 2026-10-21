"""SQLite parity for the test-only translation of MySQL BINARY DS_ORDER.
Not a real MySQL or Redsys test.
"""
import sqlite3

db = sqlite3.connect(":memory:")
tables = ("redsys_notifications", "redsys_signed_callback_evidence", "payment_transaction")
passed = 0
for table in tables:
    db.execute(f"CREATE TABLE {table} (DS_ORDER TEXT COLLATE NOCASE)")
    db.execute(f"INSERT INTO {table} (DS_ORDER) VALUES (?)", ("00AbC912",))
    for order, expected in (("00AbC912", True), ("00abc912", False), ("00ABC912", False)):
        query = (f"SELECT DS_ORDER FROM {table} "
                 "WHERE DS_ORDER = ? AND DS_ORDER COLLATE BINARY = ?")
        rows = db.execute(query, (order, order)).fetchall()
        assert bool(rows) is expected, (table, order, rows)
        passed += 1
        print("[PASS]", table, order, "literal:", expected)
print(f"UC025 SQLite literal DS_ORDER: {passed} PASS / 0 FAIL (synthetic)")
