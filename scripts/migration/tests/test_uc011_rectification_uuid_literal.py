"""UC-011: synthetic SQLite NOCASE test of historical R UUID lineage.

The MySQL production contract uses CAST(... AS BINARY), modelled here by
SQLite CAST(... AS BLOB). This is NOT MySQL8, a fiscal import, or bank evidence.
"""
import sqlite3
import unittest

RECT = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc'
PARENT = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'
PARENT2 = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'


def check(*, folded_child=False, folded_parent=False,
          folded_parent_relation=False, multi_original=False):
    db = sqlite3.connect(':memory:')
    try:
        db.executescript('''
          CREATE TABLE factura (
            UUID_FACTURA TEXT COLLATE NOCASE PRIMARY KEY,
            ESTAT_FACTURA TEXT, SOURCE_CHANNEL TEXT,
            ESTAT_AEAT TEXT, TIPUS_SERIE TEXT, TIPUS_FACTURA TEXT
          );
          CREATE TABLE factura_rectificacio (
            UUID_FACTURA_RECTIFICATIVA TEXT COLLATE NOCASE,
            UUID_FACTURA_RECTIFICADA TEXT COLLATE NOCASE,
            MODE_RECTIFICACIO TEXT, MOTIU TEXT
          );
          CREATE TABLE fact_rels (
            UUID_FACTURA TEXT COLLATE NOCASE,
            SOURCE_TYPE TEXT, SOURCE_ID INTEGER, RELATION_TYPE TEXT
          );
        ''')
        db.execute('INSERT INTO factura VALUES (?,?,?,?,?,?)',
                   (RECT, 'HISTORICAL', 'MIGRACIO', 'NO_VERIFACTU', 'R', 'R4'))
        db.execute('INSERT INTO factura VALUES (?,?,?,?,?,?)',
                   (PARENT, 'HISTORICAL', 'MIGRACIO', 'NO_VERIFACTU', 'A', 'F1'))
        db.execute('INSERT INTO factura_rectificacio VALUES (?,?,?,?)',
                   (RECT.upper() if folded_child else RECT,
                    PARENT.upper() if folded_parent else PARENT,
                    'DIFERENCIES', 'Synthetic reviewed correction'))
        db.execute('INSERT INTO fact_rels VALUES (?,?,?,?)',
                   (PARENT.upper() if folded_parent_relation else PARENT,
                    'HISTORIC_WEB_FACTURES', 1001, 'HISTORIC_LINK'))
        if multi_original:
            db.execute('INSERT INTO factura VALUES (?,?,?,?,?,?)',
                       (PARENT2, 'HISTORICAL', 'MIGRACIO', 'NO_VERIFACTU', 'A', 'F1'))
            db.execute('INSERT INTO factura_rectificacio VALUES (?,?,?,?)',
                       (RECT, PARENT2, 'DIFERENCIES', 'Synthetic reviewed correction'))
            db.execute('INSERT INTO fact_rels VALUES (?,?,?,?)',
                       (PARENT2, 'HISTORIC_WEB_FACTURES', 1002, 'HISTORIC_LINK'))
        def probe(strict):
            rr_child = ('CAST(rr.UUID_FACTURA_RECTIFICATIVA AS BLOB) '
                        '<> CAST(r.UUID_FACTURA AS BLOB) OR ') if strict else ''
            rr_parent = ('CAST(rr.UUID_FACTURA_RECTIFICADA AS BLOB) '
                         '<> CAST(original.UUID_FACTURA AS BLOB) OR ') if strict else ''
            fr_parent = ('AND CAST(fr.UUID_FACTURA AS BLOB) = '
                         'CAST(original.UUID_FACTURA AS BLOB) ') if strict else ''
            sql = '''SELECT EXISTS(
                 SELECT 1 FROM factura_rectificacio rr
                 INNER JOIN factura r ON r.UUID_FACTURA=rr.UUID_FACTURA_RECTIFICATIVA
                 LEFT JOIN factura original ON original.UUID_FACTURA=rr.UUID_FACTURA_RECTIFICADA
                 WHERE r.ESTAT_FACTURA='HISTORICAL' AND r.SOURCE_CHANNEL='MIGRACIO'
                 AND (''' + rr_child + rr_parent + '''
                    COALESCE(r.ESTAT_AEAT,'')<>'NO_VERIFACTU'
                    OR COALESCE(r.TIPUS_SERIE,'')<>'R'
                    OR COALESCE(r.TIPUS_FACTURA,'') NOT IN ('R1','R2','R3','R4','R5')
                    OR original.UUID_FACTURA IS NULL
                    OR COALESCE(original.ESTAT_FACTURA,'')<>'HISTORICAL'
                    OR COALESCE(original.ESTAT_AEAT,'')<>'NO_VERIFACTU'
                    OR COALESCE(original.SOURCE_CHANNEL,'')<>'MIGRACIO'
                    OR COALESCE(original.TIPUS_SERIE,'') NOT IN ('A','D')
                    OR COALESCE(rr.MODE_RECTIFICACIO,'') NOT IN ('DIFERENCIES','SUBSTITUCIO')
                    OR TRIM(COALESCE(rr.MOTIU,''))=''
                    OR NOT EXISTS(
                      SELECT 1 FROM fact_rels fr
                      WHERE fr.UUID_FACTURA=original.UUID_FACTURA ''' + fr_parent + '''
                        AND fr.SOURCE_TYPE='HISTORIC_WEB_FACTURES'
                        AND fr.RELATION_TYPE='HISTORIC_LINK' AND fr.SOURCE_ID>0)
                 ))'''
            return db.execute(sql).fetchone()[0]
        return probe(False), probe(True)
    finally:
        db.close()


class LiteralRectificationTest(unittest.TestCase):
    def test_exact_one_original_is_clean(self):
        self.assertEqual(check(), (0, 0))

    def test_casefolded_rectifier_uuid_is_detected(self):
        self.assertEqual(check(folded_child=True), (0, 1))

    def test_casefolded_original_uuid_is_detected(self):
        self.assertEqual(check(folded_parent=True), (0, 1))

    def test_casefolded_original_relation_uuid_is_detected(self):
        self.assertEqual(check(folded_parent_relation=True), (0, 1))

    def test_two_valid_originals_are_not_collapsed(self):
        self.assertEqual(check(multi_original=True), (0, 0))


if __name__ == '__main__':
    unittest.main(verbosity=2)
