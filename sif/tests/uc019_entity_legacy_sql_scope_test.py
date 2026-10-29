"""UC-019b WEB read-only query tested against synthetic SQLite enrollment rows.

The SQL string is extracted from the actual PHP reader to avoid parallel SQL
implementations. SQLite is only a contract oracle; MySQL is not executed.
"""
import pathlib
import re
import sqlite3
import unittest

SOURCE = pathlib.Path(__file__).resolve().parents[1] / 'src' / 'Repository' / 'LegacyUsocSnapshotRepository.php'

def php_enrollment_sql():
    text = SOURCE.read_text(encoding='utf-8')
    begin = text.index("'SELECT ID, IDPAG, " + chr(96) + "ANY" + chr(96))
    end = text.index("'\n        );", begin)
    sql = text[begin + 1:end].replace("\\'", "'")
    return sql

class EntityScopeTests(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(':memory:')
        self.db.execute('''CREATE TABLE inscripcions (
            ID INTEGER PRIMARY KEY, IDPAG INTEGER, "ANY" INTEGER, MES TEXT, CURS TEXT,
            NOM TEXT, COGNOMS TEXT, DNI TEXT, CORREU TEXT, ADRECA TEXT,
            Codi_Postal TEXT, Poblacio TEXT, FACTURA_RELACIONADA TEXT,
            A_PAGAR TEXT, PAGAMENT TEXT, TIPUS_DESC INTEGER, VALID_DESC INTEGER,
            FRACCIO INTEGER, FRACCIONAT INTEGER, "INSC CURS" TEXT, TIPUS_INSC TEXT
        )''')
        for rid, payment, mode, category in [
            (101, 201, '0', None), (102, 202, 'M', 'C'),
            (103, 203, '1', 'T'), (104, 204, '2', None),
            (105, 205, '0', None), (106, 205, '1', None),
            (107, 207, 'T', None), (108, 208, '1', 'C'),
        ]:
            self.db.execute('''INSERT INTO inscripcions
                (ID,IDPAG,"ANY",MES,CURS,NOM,COGNOMS,DNI,CORREU,ADRECA,
                Codi_Postal,Poblacio,FACTURA_RELACIONADA,A_PAGAR,PAGAMENT,
                TIPUS_DESC,VALID_DESC,FRACCIO,FRACCIONAT,"INSC CURS",TIPUS_INSC)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)''',
                (rid,payment,2026,'10','EX','Synthetic','Course','','','','','','',
                 '10.00','0',4,1,0,0,mode,category))
        self.db.commit()

    def tearDown(self):
        self.db.close()

    def lookup(self, idpag, id_insc):
        return self.db.execute(php_enrollment_sql(), (idpag, id_insc)).fetchall()

    def test_query_is_read_only_and_exact(self):
        sql = php_enrollment_sql()
        self.assertTrue(sql.startswith('SELECT '))
        self.assertIn('AND ID = ?', sql)
        self.assertIn('AND (TIPUS_INSC IS NULL OR TIPUS_INSC <>', sql)
        self.assertIn('NOT EXISTS (', sql)
        self.assertIn('other.ID <> inscripcions.ID', sql)
        self.assertEqual(sql.count('?'), 2)
        self.assertNotRegex(sql, r'\b(INSERT|UPDATE|DELETE|DROP|ALTER|CREATE)\b')

    def test_valid_individual_course_enrollments(self):
        for pair in [(201, 101),(202,102),(208,108)]:
            with self.subTest(pair=pair):
                self.assertEqual(len(self.lookup(*pair)),1)

    def test_taller_inactive_and_shared_payment_blocked(self):
        for pair in [(203,103),(204,104),(205,105),(205,106),(207,107)]:
            with self.subTest(pair=pair):
                self.assertEqual(self.lookup(*pair), [])

    def test_same_id_but_other_payment_cannot_match(self):
        self.assertEqual(self.lookup(999,101),[])
        self.assertEqual(self.lookup(201,102),[])

if __name__ == '__main__':
    unittest.main(verbosity=2)
