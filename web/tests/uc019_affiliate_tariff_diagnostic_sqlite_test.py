"""Synthetic SQLite contract for UC-019 read-only MySQL 8 diagnostics.

Only the SELECT shape and filtering logic are exercised here. This does not
validate the real MySQL schema, DECIMAL behavior, indexing or concurrency.
"""
import pathlib
import sqlite3
import unittest

SQL = (pathlib.Path(__file__).resolve().parents[1] / 'database' / 'diagnostics'
       / 'UC019_AFFILIATE_TARIFF_READ_ONLY.sql').read_text(encoding='utf-8')


class AffiliateDiagnosticTests(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(':memory:')
        self.db.executescript('''
        CREATE TABLE inscripcions (ID INTEGER, IDPAG INTEGER, "ANY" INTEGER,
            MES TEXT, CURS TEXT, A_PAGAR NUMERIC, TIPUS_DESC INTEGER,
            VALID_DESC INTEGER, USOC_PAYMENT_MODEL TEXT);
        CREATE TABLE curs ("ANY" INTEGER, MES TEXT, CURS TEXT,
            ID_PREU INTEGER, HORES TEXT);
        CREATE TABLE preu (ID INTEGER, IMPORT NUMERIC, DATAI TEXT, DATAF TEXT);
        CREATE TABLE descomptes (ID INTEGER, ID_PREU INTEGER, TIPUS INTEGER,
            CURS TEXT, MES TEXT, PREU NUMERIC, DATAI TEXT, DATAF TEXT);
        ''')
        for ident, year, month, course, payable, idpag in [
            (1, 2026, '10', 'ALFA', 80, 101),
            (2, 2026, '10', 'BETA', 70, 102),
            (3, 2026, '11', 'GAMMA', 80, 103),
            (4, 2026, '10', 'DELTA', 80, 104),
            (5, 2026, '10', 'EPSILON', 70, 105),
            (6, 2026, '10', 'ZETA', 80, 101),
            (7, 2026, '10', 'NONE', 80, 107),
        ]:
            self.db.execute('INSERT INTO inscripcions VALUES (?,?,?,?,?,?,?,?,?)',
                            (ident, idpag, year, month, course, payable, 4, 1,
                             'AFFILIATE_DISCOUNT'))
            if course != 'NONE':
                self.db.execute('INSERT INTO curs VALUES (?,?,?,?,?)',
                                (year, month, course, 42, '99' if course == 'DELTA' else '20'))
        self.db.execute("INSERT INTO preu VALUES (42,100,'2020-01-01',NULL)")
        for ident, course, month, payable in [
            (1, 'ALFA', '10', 80), (2, 'BETA', '10', 70),
            (3, 'DELTA', '10', 80), (4, '99', '10', 80),
            (5, 'EPSILON', '10', 80), (6, 'ZETA', '10', 80)
        ]:
            self.db.execute('INSERT INTO descomptes VALUES (?,?,?,?,?,?,?,?)',
                            (ident, 42, 4, course, month, payable, '2020-01-01', None))
        self.db.commit()

    def tearDown(self):
        self.db.close()

    def test_no_mutations_or_personal_fields(self):
        upper = SQL.upper()
        # Scan executable SQL after comment lines are discarded.
        body = '\n'.join(line for line in upper.splitlines() if not line.lstrip().startswith('--'))
        for prohibited in ('INSERT ', 'UPDATE ', 'DELETE ', 'ALTER ',
                           'DROP ', 'CREATE ', 'FOR UPDATE', 'NOM', 'COGNOMS', 'DNI', 'CORREU'):
            self.assertNotIn(prohibited, body)
        self.assertIn('LIMIT 500', body)
        self.assertIn('USOC_PAYMENT_MODEL', body)

    def test_multiple_pricing_states_are_classified(self):
        results = {row[0]: row[-1] for row in self.db.execute(SQL)}
        self.assertEqual(results, {
            1: 'SHARED_IDPAG_REVIEW',
            3: 'MISSING_TARIFF_REVIEW',
            4: 'AMBIGUOUS_TARIFF_REVIEW',
            5: 'CURRENT_PRICE_MISMATCH_REVIEW',
            6: 'SHARED_IDPAG_REVIEW',
            7: 'COURSE_SCOPE_REVIEW',
        })
        self.assertNotIn(2, results)  # Correct BETA price; ALFA never leaks into BETA.

    def test_not_a_historical_price_proof(self):
        # Current base price change alone can alter the discount claimed by PAY.
        # The inventory cannot prove the original base, and must not claim it does.
        self.assertIn('not a proof of the original price', SQL.lower())
        self.db.execute('UPDATE preu SET IMPORT=120 WHERE ID=42')
        states = {row[0]: row[-1] for row in self.db.execute(SQL)}
        self.assertNotIn(2, states)  # Warn in dossier: silently changed original gross.


if __name__ == '__main__':
    unittest.main(verbosity=2)
