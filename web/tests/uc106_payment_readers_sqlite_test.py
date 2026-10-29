#!/usr/bin/env python3
"""Execute the four production lookup SELECTs on synthetic in-memory SQLite.

No PHP, MySQL, network, credentials or operational database are used. This
checks row selection, not MySQL collation/locking, PHP policy or settlement.
The selector may select TALLER 0/1; the three CURS consumers must reject it.
"""
from pathlib import Path
import re
import sqlite3
import sys
import unittest

ROOT = Path(__file__).resolve().parents[2]


def literal_query(path, pattern, single_quoted=False):
    source = (ROOT / path).read_text(encoding="utf-8")
    matches = re.findall(pattern, source, re.S)
    if len(matches) != 1:
        raise AssertionError(f"Expected one literal lookup in {path}, got {len(matches)}")
    query = matches[0]
    if single_quoted:
        query = query.replace("\\'", "'").replace("\\\\", "\\")
    if not query.lstrip().upper().startswith("SELECT ") or "$" in query:
        raise AssertionError(f"Lookup is no longer a static SELECT in {path}")
    return query


def queries():
    return {
        "selector": literal_query(
            "web/ajax/mostrar_pagina_pagament_automatic.php",
            r'\$cnsInsc\s*=\s*"(SELECT TIPUS_INSC.*?)";'),
        "view": literal_query(
            "web/PagamentCursAutomatic.php",
            r'\$cnsInsc\s*=\s*"(SELECT ID, ANY.*?)";'),
        "gate": literal_query(
            "web/inc/JasomNovicePaymentGate.php",
            r'"(SELECT i\.ID,.*?LIMIT 2)"'),
        "sif": literal_query(
            "sif/src/Repository/LegacyCourseSnapshotRepository.php",
            r"'(SELECT ID, `ANY`.*?)'\s*\);", True),
    }


def enrollment(**changes):
    row = dict(ID=710, IDPAG="700", ANY="2026", MES="10", CURS="ABC",
               DATA_INSC="2018-01-01 09:00:00", NOM="Synthetic", COGNOMS="Test",
               DNI="TEST", CORREU="test@example.invalid", ADRECA="Test",
               Codi_Postal="00000", Poblacio="Test", FACTURA_RELACIONADA=None,
               A_PAGAR="120.00", PAGAMENT="0.00", FRACCIONAT="0", FRACCIO="0",
               TIPUS_DESC="0", VALID_DESC="1", TIPUS_INSC=None)
    row["INSC CURS"] = "0"
    row.update(changes)
    return row


class PaymentReaders(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.sql = queries()

    def selected(self, query, rows):
        with sqlite3.connect(":memory:") as db:
            columns = enrollment().keys()
            db.execute("CREATE TABLE inscripcions (" + ",".join(
                f'"{c}" ' + ("INTEGER PRIMARY KEY" if c == "ID" else "TEXT")
                for c in columns) + ")")
            db.execute("CREATE TABLE recent_titulat (ID INTEGER, ID_INSC INTEGER, VALIDAT TEXT)")
            db.execute("CREATE TABLE curs (ANY TEXT, MES TEXT, CURS TEXT, NOM_CURS TEXT)")
            db.execute("INSERT INTO curs VALUES ('2026','10','ABC','Synthetic course')")
            insert = "INSERT INTO inscripcions (" + ",".join(f'"{c}"' for c in columns)
            insert += ") VALUES (" + ",".join("?" for _ in columns) + ")"
            db.executemany(insert, [tuple(row[c] for c in columns) for row in rows])
            # The real SELECTs now run with a connection that cannot mutate data.
            before = db.total_changes
            db.execute("PRAGMA query_only=ON")
            first = db.execute(query, ("700",)).fetchall()
            second = db.execute(query, ("700",)).fetchall()
            self.assertEqual(first, second, "Repeated payment reads must remain stable")
            self.assertEqual(before, db.total_changes, "Payment lookup cannot write")
            self.assertEqual(len(rows), db.execute("SELECT count(*) FROM inscripcions").fetchone()[0])
            return first

    def test_four_readers(self):
        base = enrollment()
        cases = [
            ("old-unpaid", [base], True, True),
            ("state-one", [enrollment(**{"INSC CURS": "1"})], True, True),
            ("state-M", [enrollment(**{"INSC CURS": "M"})], True, True),
            ("inactive", [enrollment(**{"INSC CURS": "2"})], False, False),
            ("missing", [], False, False),
            ("wrong-idpag", [enrollment(IDPAG="701")], False, False),
            ("active-sibling", [base, enrollment(ID=711)], False, False),
            ("inactive-sibling", [base, enrollment(ID=711, **{"INSC CURS": "2"})], False, False),
            ("taller-sibling", [base, enrollment(ID=711, TIPUS_INSC="T")], False, False),
            ("unrelated-idpag", [base, enrollment(ID=711, IDPAG="701")], True, True),
            ("taller-zero", [enrollment(TIPUS_INSC="T")], True, False),
            ("taller-one", [enrollment(TIPUS_INSC="T", **{"INSC CURS": "1"})], True, False),
            ("taller-M", [enrollment(TIPUS_INSC="T", **{"INSC CURS": "M"})], False, False),
        ]
        for reader, query in self.sql.items():
            for name, rows, selector_allowed, course_allowed in cases:
                with self.subTest(reader=reader, case=name):
                    expected = selector_allowed if reader == "selector" else course_allowed
                    selected = self.selected(query, rows)
                    self.assertEqual(int(expected), len(selected))
                    if expected and reader != "selector":
                        self.assertEqual(710, selected[0][0], "Preserve original enrollment ID")


if __name__ == "__main__":
    result = unittest.TextTestRunner().run(unittest.defaultTestLoader.loadTestsFromTestCase(PaymentReaders))
    if result.wasSuccessful():
        print("PASS 52 SQL scenarios; each SELECT repeated without writes (SQLite only)")
    sys.exit(0 if result.wasSuccessful() else 1)
