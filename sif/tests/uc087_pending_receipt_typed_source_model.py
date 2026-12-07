#!/usr/bin/env python3
"""UC087 typed pending receipt source/models only; no PHP, SQL or DB execution."""

import argparse
import hashlib
import io
import json
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
WRITER = "web/inc/UC020bPendingEnrollmentWriter.php"
INTEGRITY = "sif/src/Service/SensitiveDiscountPendingReceiptIntegrity.php"
STAGER = "sif/src/Service/SensitiveDiscountPendingCommercialStager.php"
CHECKOUT = "sif/src/Service/SensitiveDiscountCheckoutProvenanceReader.php"
PARTY = "sif/src/Repository/CommercialOperationPartyRepository.php"
GUARD = "sif/src/Database/CommercialOperationPartyDocumentCapacityGuard.php"
SELF = "sif/tests/uc087_pending_receipt_typed_source_model.py"
SOURCES = (WRITER, INTEGRITY, STAGER, CHECKOUT, PARTY, GUARD, SELF,
           "sif/tests/run-uc020b-pending-receipt-integrity-pure.php",
           "sif/tests/run-uc020b-web-commercial-stager-fakepdo.php",
           "sif/tests/Support/Uc020bProjectionFlowPdo.php")
REQUEST = "a" * 64
FIELDS = ("TIPUS_DOCUMENT", "PAIS_EMISSOR_DOCUMENT")
TYPES = ("DNI", "NIE", "PASSAPORT", "DOC_ID_ESTRANGER", "ALTRE_ACREDITATIU")
FISCAL = {"PAYER", "BILLING_RECIPIENT", "BANK_PAYER", "INVOICE_PAYER",
          "INVOICE_RECIPIENT", "FISCAL_RECIPIENT"}


def source(path):
    return (ROOT / path).read_text(encoding="utf-8")


def encode(value):
    return json.dumps(value, ensure_ascii=False, separators=(",", ":")).encode()


def declaration(row):
    presence = [key in row for key in FIELDS]
    if not any(presence):
        return None
    if not all(presence):
        raise ValueError("partial declaration")
    kind, country = (row[key] for key in FIELDS)
    if kind is None and country is None:
        return None
    number = row["DNI"]
    if (kind not in TYPES or not isinstance(country, str)
            or not re.fullmatch(r"[A-Z]{2}", country)
            or (kind in ("DNI", "NIE") and country != "ES")
            or not isinstance(number, str) or not 3 <= len(number) <= 30
            or not re.fullmatch(r"[A-Z0-9][A-Z0-9 ./-]*[A-Z0-9]", number)):
        raise ValueError("noncanonical declaration")
    return {"number": number, "type": kind, "country": country}


def commitment(row):
    doc = declaration(row)
    number = row["DNI"]
    if doc is None and not re.fullmatch(r"[A-Z0-9-]{4,10}", number):
        raise ValueError("old format")
    academic = "uc107:reg:" + hashlib.sha256(
        encode(["web_dev", number, "COURSE_A", 2026, "O1"])).hexdigest()[:54]
    payload = {"academic_lock": academic, "request_hash": REQUEST,
               "course": "COURSE_A", "year": 2026, "edition": "O1",
               "type": 5, "gross": "100.00", "net": "80.00", "idpag": 901}
    if doc is not None:
        payload["academic_document"] = doc
    return academic, hashlib.sha256(encode(payload)).hexdigest(), payload


def row(number="12345678Z", kind=None, country=None, typed=False):
    result = {"DNI": number}
    if typed:
        result.update(dict(zip(FIELDS, (kind, country))))
    return result


def role_capacity(role, number, width, explicit_academic=False):
    if explicit_academic and (role in FISCAL or not re.fullmatch(r"[A-Z][A-Z0-9_]{1,29}", role)):
        raise ValueError("fiscal or invalid role")
    maximum = 30 if explicit_academic or role == "PARTICIPANT" else 20
    if len(number) > maximum or len(number) > width:
        raise ValueError("capacity")
    return number


class TypedPendingSourceModel(unittest.TestCase):
    def test_legacy_digest_remains_byte_exact(self):
        expected = commitment(row())
        absent = commitment(row(typed=True))
        self.assertEqual(expected, absent)
        self.assertNotIn("academic_document", expected[2])
        self.assertEqual(list(expected[2]), ["academic_lock", "request_hash", "course", "year",
                                           "edition", "type", "gross", "net", "idpag"])

    def test_type_and_issuer_are_bound_without_changing_academic_lock(self):
        variants = [commitment(row("AB1", kind, country, True)) for kind, country in
                    (("PASSAPORT", "FR"), ("PASSAPORT", "DE"), ("DOC_ID_ESTRANGER", "FR"))]
        self.assertEqual(len({item[0] for item in variants}), 1)
        self.assertEqual(len({item[1] for item in variants}), 3)

    def test_typed_row_cannot_reuse_old_digest(self):
        old = commitment(row())
        typed = commitment(row(kind="DNI", country="ES", typed=True))
        self.assertEqual(old[0], typed[0])
        self.assertNotEqual(old[1], typed[1])
        self.assertEqual(list(typed[2])[-1], "academic_document")
        self.assertEqual(list(typed[2]["academic_document"]), ["number", "type", "country"])

    def test_all_types_and_foreign_number_boundaries(self):
        for kind in TYPES:
            country = "ES" if kind in ("DNI", "NIE") else "FR"
            numbers = ("12345678Z",) if kind == "DNI" else (("X1234567L",) if kind == "NIE"
                      else ("AB1", "A" * 30, "AB /- C123"))
            for number in numbers:
                with self.subTest(kind=kind, number=number):
                    payload = commitment(row(number, kind, country, True))[2]
                    self.assertEqual(payload["academic_document"]["number"], number)

    def test_no_partial_or_noncanonical_downgrade(self):
        candidates = [{"DNI": "AB1", FIELDS[0]: None}, {"DNI": "AB1", FIELDS[1]: None}]
        for kind, country, number in (("PASSAPORT", None, "AB1"), (None, "FR", "AB1"),
                                     ("PASSAPORT", "fr", "AB1"), ("UNKNOWN", "FR", "AB1"),
                                     ("DNI", "FR", "12345678Z"), ("PASSAPORT", "FR", "ab1"),
                                     ("PASSAPORT", "FR", "A" * 31)):
            candidates.append(row(number, kind, country, True))
        for candidate in candidates:
            with self.subTest(candidate=candidate), self.assertRaises(ValueError):
                commitment(candidate)

    def test_explicit_academic_context_preserves_role_and_other_limits(self):
        number = "A" * 30
        self.assertEqual(role_capacity("BENEFICIARY", number, 30, True), number)
        for role in ("BENEFICIARY", *FISCAL):
            with self.subTest(role=role), self.assertRaises(ValueError):
                role_capacity(role, number, 30)
        for role in FISCAL:
            with self.subTest(role=role), self.assertRaises(ValueError):
                role_capacity(role, "12345678Z", 30, True)

    def test_capacity_failure_precedes_new_operation_and_missing_party(self):
        for existing in (False, True):
            writes = []
            try:
                role_capacity("BENEFICIARY", "A" * 30, 20, True)
                writes.append("participant" if existing else "operation")
            except ValueError:
                pass
            self.assertEqual(writes, [])

    def test_web_sif_ordered_commitment_contract(self):
        writer = source(WRITER)
        verifier = source(INTEGRITY)
        web = writer.split("$snapshot=[", 1)[1].split("$snapshot['academic_document']", 1)[0]
        sif = verifier.split("$quoteData = [", 1)[1].split("$quoteData['academic_document']", 1)[0]
        fields = ["academic_lock", "request_hash", "course", "year", "edition", "type", "gross", "net", "idpag"]
        for code in (web, sif):
            self.assertEqual(re.findall(r"'([a-z_]+)'\s*=>", code), fields)
        self.assertIn("'number'=>$student['number'],'type'=>$student['type'],'country'=>$student['country']", writer)
        self.assertIn("return ['number' => $number, 'type' => $type, 'country' => $country]", verifier)
        self.assertIn("JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR", writer)
        self.assertIn("JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR", verifier)
        self.assertIn("if (!$hasType && !$hasCountry) return null;", verifier)
        self.assertIn("if ($type === null && $country === null) return null;", verifier)
        self.assertIn("if (!$hasType || !$hasCountry)", verifier)

    def test_optional_fields_are_transported_without_referencing_old_schema(self):
        verifier = source(INTEGRITY)
        self.assertIn("if ($columns === []) return '';", verifier)
        self.assertIn("$names !== ['PAIS_EMISSOR_DOCUMENT', 'TIPUS_DOCUMENT']", verifier)
        self.assertIn("return ',TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT';", verifier)
        self.assertIn("$stmt->execute() !== true", verifier)
        self.assertEqual(verifier.count("self::assertMetadataReadSucceeded($stmt);"), 2)
        self.assertIn("$stmt->errorCode() !== '00000'", verifier)
        self.assertIn("$closed !== true", verifier)
        for path in (STAGER, CHECKOUT):
            code = source(path)
            self.assertIn("SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($web)", code)
            self.assertIn(".$documentColumns.' FROM inscripcions", code)

    def test_shared_repository_sql_and_ordinary_entry_preserved(self):
        code = source(PARTY)
        ordinary = code.split("public function insert(", 1)[1].split("public function insertAcademicBeneficiary(", 1)[0]
        academic = code.split("public function insertAcademicBeneficiary(", 1)[1].split("public static function assertAcademicBeneficiaryRole(", 1)[0]
        self.assertIn("::assertRoleValue($party['party_role'], $party['nif_cif'])", ordinary)
        self.assertIn("::assertRoleValue('PARTICIPANT', $party['nif_cif'])", academic)
        self.assertIn("::assertParticipantFits($db, $party['nif_cif'])", academic)
        self.assertEqual(code.count("INSERT INTO commercial_operation_party"), 1)
        self.assertIn("private function persist(", code)
        self.assertIn("CommercialPdoBoundary::run(", code)
        for role in FISCAL:
            self.assertIn("'" + role + "'", code)
        guard = source(GUARD)
        self.assertIn("$role === 'PARTICIPANT' ? 30 : 20", guard)

    def test_stage_capacity_and_role_proof_precede_operation(self):
        code = source(STAGER)
        role = code.index("::assertAcademicBeneficiaryRole(")
        branch = code.index("}else{", code.index("if($reused){"))
        capacity = code.index("::assertParticipantFits(", branch)
        insert = code.index("$this->operations->insert(", branch)
        self.assertLess(role, branch)
        self.assertLess(branch, capacity)
        self.assertLess(capacity, insert)
        self.assertIn("$this->parties->insertAcademicBeneficiary($sif,[", code)
        self.assertIn("strlen($nif)<3||strlen($nif)>30", code)
        self.assertIn("'fiscal_authorized'=>false", code)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--evidence", type=Path)
    args = parser.parse_args()
    output = io.StringIO()
    result = unittest.TextTestRunner(stream=output, verbosity=2).run(
        unittest.defaultTestLoader.loadTestsFromTestCase(TypedPendingSourceModel))
    print(output.getvalue(), end="")
    if args.evidence:
        evidence = {"scope": __doc__, "tests_run": result.testsRun,
                    "successful": result.wasSuccessful(), "failures": len(result.failures),
                    "errors": len(result.errors), "native_php_node_sql_db_http_ddl_executed": False,
                    "sources": {path: hashlib.sha256((ROOT / path).read_bytes()).hexdigest() for path in SOURCES},
                    "output": output.getvalue()}
        args.evidence.parent.mkdir(parents=True, exist_ok=True)
        args.evidence.write_text(json.dumps(evidence, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")
    raise SystemExit(0 if result.wasSuccessful() else 1)
