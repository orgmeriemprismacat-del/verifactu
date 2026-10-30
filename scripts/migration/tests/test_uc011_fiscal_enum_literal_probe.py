"""UC-011 synthetic NOCASE model of historical fiscal enum token comparisons.

No MySQL connection, no invoicing, no ledger, no private data. SQLite's
COLLATE NOCASE emulates only the case-folding risk, not all MySQL semantics.
"""
import sqlite3
import unittest


def compare(actual, expected):
    db = sqlite3.connect(':memory:')
    try:
        old_equal, byte_equal = db.execute(
            "SELECT ((? COLLATE NOCASE) = ?), "
            "(CAST(COALESCE(?, '') AS BLOB) = CAST(? AS BLOB))",
            (actual, expected, actual, expected),
        ).fetchone()
        return bool(old_equal), bool(byte_equal)
    finally:
        db.close()


class HistoricalEnumLiteralTest(unittest.TestCase):
    def test_correct_invoice_status(self):
        self.assertEqual(compare('HISTORICAL', 'HISTORICAL'), (True, True))

    def test_casefolded_invoice_status_is_rejected(self):
        self.assertEqual(compare('historical', 'HISTORICAL'), (True, False))

    def test_casefolded_migration_channel_is_rejected(self):
        self.assertEqual(compare('migracio', 'MIGRACIO'), (True, False))

    def test_casefolded_aeat_status_is_rejected(self):
        self.assertEqual(compare('no_verifactu', 'NO_VERIFACTU'), (True, False))

    def test_casefolded_rectification_series_is_rejected(self):
        self.assertEqual(compare('r', 'R'), (True, False))

    def test_casefolded_rectification_type_is_rejected(self):
        self.assertEqual(compare('r4', 'R4'), (True, False))

    def test_casefolded_original_series_is_rejected(self):
        self.assertEqual(compare('a', 'A'), (True, False))

    def test_casefolded_rectification_mode_is_rejected(self):
        self.assertEqual(compare('diferencies', 'DIFERENCIES'), (True, False))

    def test_correct_substitution_mode_is_preserved(self):
        self.assertEqual(compare('SUBSTITUCIO', 'SUBSTITUCIO'), (True, True))

    def test_missing_field_remains_invalid(self):
        self.assertEqual(compare(None, 'HISTORICAL'), (False, False))

    def test_extra_space_is_not_silently_stripped(self):
        self.assertEqual(compare('MIGRACIO ', 'MIGRACIO'), (False, False))


if __name__ == '__main__':
    unittest.main(verbosity=2)
