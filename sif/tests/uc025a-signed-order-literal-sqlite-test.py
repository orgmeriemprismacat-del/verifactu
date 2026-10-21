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
