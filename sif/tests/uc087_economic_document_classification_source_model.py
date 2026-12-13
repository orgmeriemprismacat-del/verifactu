#!/usr/bin/env python3
"""UC087 economic identity source/model checks; no PHP/SQL/DB execution."""

import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
SOURCE = "sif/src/Repository/StudentEconomicReadRepository.php"
SERVICE = "sif/src/Service/StudentEconomicReadService.php"
FIXTURE = "sif/tests/run-uc087-economic-document-classification-no-db.php"
SELF = "sif/tests/uc087_economic_document_classification_source_model.py"
FIELDS = ("TIPUS_DOCUMENT", "PAIS_EMISSOR_DOCUMENT")
TYPES = {"DNI", "NIE", "PASSAPORT", "DOC_ID_ESTRANGER", "ALTRE_ACREDITATIU"}


class GuardFailure(Exception):
    def __init__(self, code):
        self.code = code


def classified(identity, kind=None, issuer=None, course="COURSE-A"):
    return {"ID": identity, "DNI": "AB-CD", "CURS": course,
            FIELDS[0]: kind, FIELDS[1]: issuer}


def schema_model(names):
    if names == []:
        return False
    if sorted(names) != sorted(FIELDS):
        raise GuardFailure(503)
    return True


def classification_model(anchor, rows):
    known = None
    for row in [anchor, *rows]:
        if any(field not in row for field in FIELDS):
            raise GuardFailure(503)
        kind, issuer = (row[field] for field in FIELDS)
        if kind is None and issuer is None:
            continue
        if not isinstance(kind, str) or kind not in TYPES or not isinstance(issuer, str) or not re.fullmatch(r"[A-Z]{2}", issuer):
            raise GuardFailure(409)
        pair = (kind, issuer)
        if known is not None and known != pair:
            raise GuardFailure(409)
        known = pair
    return [{key: value for key, value in row.items() if key not in FIELDS} for row in rows]


def identity_model(anchor, rows, names, basis="DNI", read_complete=True):
    if not read_complete:
        raise GuardFailure(503)
    if basis == "DNI" and schema_model(names):
        classification_model(anchor, rows)
        if anchor[FIELDS[0]] is not None:
            rows = [row for row in rows if row.get("DNI") == anchor.get("DNI")
                    and all(row[field] == anchor[field] for field in FIELDS)]
            if not any(row["ID"] == anchor["ID"] for row in rows):
                raise GuardFailure(409)
            return [{key: value for key, value in row.items() if key not in FIELDS} for row in rows]
    return [{key: value for key, value in anchor.items() if key not in FIELDS}]


class EconomicDocumentSourceModel(unittest.TestCase):
    def assert_rejected(self, code, anchor, rows):
        with self.assertRaises(GuardFailure) as failure:
            identity_model(anchor, rows, list(FIELDS))
        self.assertEqual(failure.exception.code, code)

    def test_conflicting_issuer_across_courses(self):
        self.assert_rejected(409, classified(1, "PASSAPORT", "FR"),
                             [classified(1, "PASSAPORT", "FR"),
                              classified(2, "PASSAPORT", "DE", "COURSE-B")])

    def test_conflicting_type_across_courses(self):
        self.assert_rejected(409, classified(1, "PASSAPORT", "FR"),
                             [classified(2, "DOC_ID_ESTRANGER", "FR", "COURSE-B")])

    def test_legacy_anchor_does_not_hide_two_conflicting_known_pairs(self):
        self.assert_rejected(409, classified(1),
                             [classified(2, "PASSAPORT", "FR"), classified(3, "PASSAPORT", "DE")])

    def test_anchor_is_checked_even_if_missing_from_returned_rows(self):
        self.assert_rejected(409, classified(1, "PASSAPORT", "FR"),
                             [classified(2, "PASSAPORT", "DE")])
        self.assert_rejected(409, classified(1, "PASSAPORT", None), [classified(2)])

    def test_legacy_only_typed_plus_legacy_and_identical_pairs(self):
        for anchor, rows in (
            (classified(1), [classified(1), classified(2)]),
            (classified(1), [classified(1), classified(2, "PASSAPORT", "FR")]),
            (classified(1, "PASSAPORT", "FR"), [classified(1, "PASSAPORT", "FR"), classified(2), classified(3, "PASSAPORT", "FR")]),
            (classified(1, "PASSAPORT", "FR"), [classified(1, "PASSAPORT", "FR"), classified(2, "PASSAPORT", "FR", "COURSE-B")]),
        ):
            with self.subTest(anchor=anchor, rows=rows):
                output = identity_model(anchor, rows, list(FIELDS))
                expected = ([anchor["ID"]] if anchor[FIELDS[0]] is None else
                            [row["ID"] for row in rows if all(row[field] == anchor[field] for field in FIELDS)])
                self.assertEqual([row["ID"] for row in output], expected)
                self.assertTrue(all(field not in row for row in output for field in FIELDS))

    def test_schema0_compatibility_and_email_name_independence(self):
        legacy = {"ID": 1, "DNI": "AB-CD"}
        self.assertEqual(identity_model(legacy, [legacy], []), [legacy])
        # EMAIL_NAME does not inspect physical classification, even when partial.
        self.assertEqual(identity_model(legacy, [legacy], [FIELDS[0]], basis="EMAIL_NAME"), [legacy])

    def test_partial_physical_schema_and_missing_selected_fields_fail_closed(self):
        for names in ([FIELDS[0]], [FIELDS[1]], [FIELDS[0], FIELDS[0]], [*FIELDS, FIELDS[0]]):
            with self.subTest(names=names), self.assertRaises(GuardFailure) as failure:
                schema_model(names)
            self.assertEqual(failure.exception.code, 503)
        self.assert_rejected(503, classified(1), [{"ID": 2, FIELDS[0]: None}])

    def test_partial_or_noncanonical_classification_is_not_legacy(self):
        for kind, issuer in (("PASSAPORT", None), (None, "FR"), ("", ""), ("passaport", "FR"),
                             ("PASSAPORT", "fr"), ("PASSAPORT", " FR"), ("UNKNOWN", "FR"),
                             ("PASSAPORT", "FRA")):
            with self.subTest(kind=kind, issuer=issuer):
                self.assert_rejected(409, classified(1), [classified(2, kind, issuer)])

    def test_guard_does_not_admit_or_reclassify_country_codes(self):
        # These are raw stored pairs; capture eligibility stays with its owner.
        row = classified(1, "PASSAPORT", "ZZ")
        self.assertEqual(classification_model(row, [row])[0]["DNI"], "AB-CD")
        for kind in TYPES:
            self.assertEqual(len(classification_model(classified(1, kind, "ES"), [])), 0)

    def test_failure_prevents_following_economic_queries(self):
        economic_queries = []
        try:
            identity_model(classified(1), [classified(2, "PASSAPORT", "FR"),
                                          classified(3, "PASSAPORT", "DE")], list(FIELDS))
            economic_queries.append("invoice/credit aggregation")
        except GuardFailure as error:
            self.assertEqual(error.code, 409)
        self.assertEqual(economic_queries, [])
        with self.assertRaises(GuardFailure) as failure:
            identity_model(classified(1), [classified(2)], list(FIELDS), read_complete=False)
        self.assertEqual(failure.exception.code, 503)

    def test_production_query_branch_and_constant_suffix(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        entry = code.split("public function findPersonEnrollmentSet(", 1)[1].split("public function findInvoiceUuidsForEnrollments(", 1)[0]
        self.assertIn("private const DOCUMENT_CLASSIFICATION_SELECT = ', TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT';", code)
        self.assertLess(entry.index("$anchor = $this->findEnrollment("), entry.index("WHERE BINARY DNI = BINARY ?"))
        self.assertIn("WHERE BINARY DNI = BINARY ?", entry)
        self.assertIn("ORDER BY ID ASC", entry)
        self.assertIn("($this->maxEnrollments + 1)", entry)
        self.assertIn("ENROLLMENT_ONLY", entry)
        self.assertNotIn("WHERE LOWER(TRIM(CORREU))", entry)
        self.assertIn("SHOW COLUMNS FROM inscripcions", code)
        self.assertNotRegex(code, r"SELECT\s+\*")

    def test_production_anchor_pair_set_and_output_stripping(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        self.assertIn("array_merge([$classifiedAnchor], $rows)", code)
        self.assertIn("unset($row['TIPUS_DOCUMENT'], $row['PAIS_EMISSOR_DOCUMENT']);", code)
        guard = code.split("private function assertNoDocumentClassificationConflict(", 1)[1].split("private function readIdentityRows(", 1)[0]
        self.assertIn("array_key_exists('TIPUS_DOCUMENT', $row)", guard)
        self.assertIn("array_key_exists('PAIS_EMISSOR_DOCUMENT', $row)", guard)
        self.assertIn("$type === null && $issuer === null", guard)
        self.assertIn("$known !== null && $known !== $pair", guard)
        self.assertIn("preg_match('/^[A-Z]{2}$/D', $issuer)", guard)
        self.assertNotRegex(guard, r"\b(?:trim|strtoupper|mb_strtoupper|strtolower)\(")
        self.assertNotIn("AeatRecipientCountryCatalog", code)
        self.assertNotRegex(code, r"\b(?:require|require_once)\s*\(")

    def test_production_reads_require_explicit_complete_status_and_cursor_close(self):
        code = (ROOT / SOURCE).read_text(encoding="utf-8")
        read = code.split("private function readIdentityRows(", 1)[1].split("private function positiveInts(", 1)[0]
        for text in ("$stmt->execute($params) !== true", "$stmt->fetchAll(\\PDO::FETCH_ASSOC)",
                     "$stmt->errorCode() !== '00000'", "($info[0] ?? null) !== '00000'",
                     "$closed = $stmt->closeCursor();", "$closed !== true", "catch (\\PDOException"):
            self.assertIn(text, read)
        self.assertEqual(read.count("$this->assertIdentityReadSucceeded($stmt);"), 2)

    def test_service_guard_still_precedes_economic_aggregation(self):
        service = (ROOT / SERVICE).read_text(encoding="utf-8")
        identity_read = service.index("$person = $this->reads->findPersonEnrollmentSet(")
        for method in ("findInvoiceUuidsForEnrollments", "findFundMovements", "findCredits"):
            self.assertLess(identity_read, service.index("$this->reads->" + method + "("))

    def test_prepared_native_fixture_has_no_real_database(self):
        fixture = (ROOT / FIXTURE).read_text(encoding="utf-8")
        self.assertIn("StudentEconomicReadRepository", fixture)
        self.assertIn("findPersonEnrollmentSet", fixture)
        self.assertIn("extends PDO", fixture)
        self.assertIn("errorCode", fixture)
        self.assertIn("closeCursor", fixture)
        self.assertNotIn("TestDatabase::fresh", fixture)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    output = io.StringIO()
    result = unittest.TextTestRunner(stream=output, verbosity=2).run(
        unittest.defaultTestLoader.loadTestsFromTestCase(EconomicDocumentSourceModel))
    print(output.getvalue(), end="")
    if args.evidence:
        evidence = {"scope": "Python source/model only; native PHP fixture prepared, not executed",
                    "tests_run": result.testsRun, "successful": result.wasSuccessful(),
                    "failures": len(result.failures), "errors": len(result.errors),
                    "native_php_node_sql_db_http_ddl_executed": False,
                    "sources": {path: hashlib.sha256((ROOT / path).read_bytes()).hexdigest()
                                for path in (SOURCE, SERVICE, FIXTURE, SELF)},
                    "output": output.getvalue()}
        args.evidence.parent.mkdir(parents=True, exist_ok=True)
        args.evidence.write_text(json.dumps(evidence, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    raise SystemExit(0 if result.wasSuccessful() else 1)
