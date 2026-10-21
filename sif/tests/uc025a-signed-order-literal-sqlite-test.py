"""Case-sensitive signed callback evidence provenance under NOCASE test schema.

Test-only SQLite translation of MySQL BINARY comparisons. No real MySQL or data.
"""
import sqlite3

tables = (
    ("payment_transaction", "p"),
    ("redsys_notifications", "n"),
    ("fact_rels", "r"),
    ("redsys_payment_intent", "i"),
)
passed = 0
for source, alias in tables:
    conn = sqlite3.connect(":memory:")
    conn.execute("CREATE TABLE redsys_signed_callback_evidence (ID INTEGER PRIMARY KEY, DS_ORDER TEXT COLLATE NOCASE)")
    conn.execute(f"CREATE TABLE {source} (IDPAG INTEGER, DS_ORDER TEXT COLLATE NOCASE)")
    conn.execute(f"INSERT INTO {source} VALUES (?, ?)", (19, "AbC019"))
    conn.executemany("INSERT INTO redsys_signed_callback_evidence (DS_ORDER) VALUES (?)",
                     [("AbC019",), ("abc019",)])
    query = (f"SELECT e.DS_ORDER FROM redsys_signed_callback_evidence e WHERE EXISTS "
             f"(SELECT 1 FROM {source} {alias} WHERE {alias}.IDPAG = ? "
             f"AND {alias}.DS_ORDER = e.DS_ORDER "
             f"AND e.DS_ORDER COLLATE BINARY = {alias}.DS_ORDER COLLATE BINARY) "
             "ORDER BY e.ID ASC")
    for idpag, expected in ((19, ["AbC019"]), (20, [])):
        rows = [row[0] for row in conn.execute(query, (idpag,)).fetchall()]
        assert rows == expected, (source, idpag, rows, expected)
        passed += 1
        print("[PASS]", source, "IDPAG", idpag, "rows", rows)
    conn.close()
print(f"UC025a signed evidence exact order: {passed} PASS / 0 FAIL (SQLite synthetic)")

# Also exercise the combined four-source OR EXISTS expression used by SIF.
conn = sqlite3.connect(":memory:")
conn.execute("CREATE TABLE redsys_signed_callback_evidence (ID INTEGER PRIMARY KEY, DS_ORDER TEXT COLLATE NOCASE)")
for source, _ in tables:
    conn.execute(f"CREATE TABLE {source} (IDPAG INTEGER, DS_ORDER TEXT COLLATE NOCASE)")
conn.execute("INSERT INTO redsys_payment_intent VALUES (?, ?)", (19, "AbC019"))
conn.execute("INSERT INTO redsys_notifications VALUES (?, ?)", (20, "abc019"))
conn.executemany("INSERT INTO redsys_signed_callback_evidence (DS_ORDER) VALUES (?)",
                 [("AbC019",), ("abc019",)])
combined = """SELECT e.DS_ORDER FROM redsys_signed_callback_evidence e
WHERE (
    EXISTS (SELECT 1 FROM payment_transaction p
            WHERE p.IDPAG = ? AND p.DS_ORDER = e.DS_ORDER
              AND e.DS_ORDER COLLATE BINARY = p.DS_ORDER COLLATE BINARY)
    OR EXISTS (SELECT 1 FROM redsys_notifications n
               WHERE n.IDPAG = ? AND n.DS_ORDER = e.DS_ORDER
                 AND e.DS_ORDER COLLATE BINARY = n.DS_ORDER COLLATE BINARY)
    OR EXISTS (SELECT 1 FROM fact_rels r
               WHERE r.IDPAG = ? AND r.DS_ORDER = e.DS_ORDER
                 AND e.DS_ORDER COLLATE BINARY = r.DS_ORDER COLLATE BINARY)
    OR EXISTS (SELECT 1 FROM redsys_payment_intent i
               WHERE i.IDPAG = ? AND i.DS_ORDER = e.DS_ORDER
                 AND e.DS_ORDER COLLATE BINARY = i.DS_ORDER COLLATE BINARY)
) ORDER BY e.ID ASC LIMIT 201"""
for idpag, expected in ((19, ["AbC019"]), (20, ["abc019"])):
    rows = [row[0] for row in conn.execute(combined, (idpag,) * 4).fetchall()]
    assert rows == expected, (idpag, rows)
    passed += 1
    print("[PASS] combined four-source snapshot IDPAG", idpag, "rows", rows)
print(f"UC025a signed evidence with combined SQL: {passed} PASS / 0 FAIL (SQLite synthetic)")
