"""Synthetic SQLite/NOCASE model of UC-011 UUID lineage comparisons.

This demonstrates a case-folding regression only; it does not test MySQL 8,
MigrationRunner, fiscal imports, or production source data.
"""
import sqlite3
import unittest

LOW = "aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee"
UPPER = "AAAAAAAA-bbbb-4ccc-8ddd-eeeeeeeeeeee"


def probe(claim_uuid=LOW, relation_uuid=LOW, claim_key="idempotency-abc"):
    db = sqlite3.connect(":memory:")
    try:
        db.executescript("""
            CREATE TABLE factura (
                UUID_FACTURA TEXT COLLATE NOCASE,
                IDEMPOTENCY_KEY TEXT COLLATE NOCASE
            );
            CREATE TABLE historical_invoice_legacy_coverage (
                SOURCE_TYPE TEXT COLLATE NOCASE,
                SOURCE_ID INTEGER,
                UUID_FACTURA TEXT COLLATE NOCASE,
                IDEMPOTENCY_KEY TEXT COLLATE NOCASE
            );
            CREATE TABLE fact_rels (
                SOURCE_TYPE TEXT COLLATE NOCASE,
                SOURCE_ID INTEGER,
                UUID_FACTURA TEXT COLLATE NOCASE,
                RELATION_TYPE TEXT COLLATE NOCASE
            );
        """)
        db.execute("INSERT INTO factura VALUES (?, ?)", (LOW, "idempotency-abc"))
        db.execute("INSERT INTO historical_invoice_legacy_coverage VALUES (?, ?, ?, ?)",
                   ("HISTORIC_WEB_FACTURES", 101, claim_uuid, claim_key))
        db.execute("INSERT INTO fact_rels VALUES (?, ?, ?, ?)",
                   ("HISTORIC_WEB_FACTURES", 101, relation_uuid, "HISTORIC_LINK"))
        row = db.execute("""
            SELECT
              (c.UUID_FACTURA <> f.UUID_FACTURA) AS old_invoice_uuid_mismatch,
              (CAST(c.UUID_FACTURA AS BLOB) <> CAST(f.UUID_FACTURA AS BLOB)) AS new_invoice_uuid_mismatch,
              NOT EXISTS (
                SELECT 1 FROM fact_rels fr
                WHERE fr.SOURCE_TYPE = c.SOURCE_TYPE
                  AND fr.SOURCE_ID = c.SOURCE_ID
                  AND fr.UUID_FACTURA = c.UUID_FACTURA
                  AND fr.RELATION_TYPE = 'HISTORIC_LINK'
              ) AS old_relation_missing,
              NOT EXISTS (
                SELECT 1 FROM fact_rels fr
                WHERE fr.SOURCE_TYPE = c.SOURCE_TYPE
                  AND fr.SOURCE_ID = c.SOURCE_ID
                  AND fr.UUID_FACTURA = c.UUID_FACTURA
                  AND CAST(fr.UUID_FACTURA AS BLOB) = CAST(c.UUID_FACTURA AS BLOB)
                  AND fr.RELATION_TYPE = 'HISTORIC_LINK'
              ) AS new_relation_missing,
              (c.IDEMPOTENCY_KEY <> f.IDEMPOTENCY_KEY) AS old_key_mismatch,
              (CAST(c.IDEMPOTENCY_KEY AS BLOB) <> CAST(f.IDEMPOTENCY_KEY AS BLOB)) AS new_key_mismatch
            FROM historical_invoice_legacy_coverage c
            JOIN factura f ON f.UUID_FACTURA = c.UUID_FACTURA
        """).fetchone()
        return tuple(int(x) for x in row)
    finally:
        db.close()


class TestLiteralIdentity(unittest.TestCase):
    def test_exact_identity_passes_all_checks(self):
        self.assertEqual(probe(), (0, 0, 0, 0, 0, 0))

    def test_casefolded_claim_uuid_rejected_only_by_literal_invoice_check(self):
        self.assertEqual(probe(claim_uuid=UPPER), (0, 1, 0, 1, 0, 0))

    def test_casefolded_relation_uuid_rejected_by_literal_relation_check(self):
        self.assertEqual(probe(relation_uuid=UPPER), (0, 0, 0, 1, 0, 0))

    def test_casefolded_idempotency_key_rejected_by_literal_key_check(self):
        self.assertEqual(probe(claim_key="IDEMPOTENCY-abc"), (0, 0, 0, 0, 0, 1))


if __name__ == "__main__":
    unittest.main(verbosity=2)
