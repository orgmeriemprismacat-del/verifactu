"""UC087/UC020b source contracts and explicit hash models, never PHP/SQL runtime.

Run with Python only. Prepared PHP fake-PDO tests exercise the real methods when
native execution is separately authorized; these checks do not replace them.
"""
from __future__ import annotations

import copy
import hashlib
import json
from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]
WRITER = (ROOT / "web/inc/UC020bPendingEnrollmentWriter.php").read_text()
DISPATCH = (ROOT / "web/ajax/enviarInscripcio.php").read_text()
JS = (ROOT / "web/js1619773569/mostrarInscripcions.min.js").read_text()


def method(source: str, name: str) -> str:
    match = re.search(r"    private (?:static )?function " + name + r"\(", source)
    assert match is not None, name
    following = re.search(r"\n    private (?:static )?function ", source[match.start() + 1 :])
    end = match.start() + 1 + following.start() if following else source.rfind("\n}")
    return source[match.start() : end]


def fingerprint(document: dict | None = None, **changes: object) -> str:
    """Independent ASCII snapshot model of the documented ordered JSON contract."""
    snapshot = {
        "academic_lock": "uc107:reg:" + "a" * 54,
        "request_hash": "b" * 64,
        "course": "COURSE_A",
        "year": 2026,
        "edition": "O1",
        "type": 5,
        "gross": "100.00",
        "net": "80.00",
        "idpag": 901,
    }
    snapshot.update(changes)
    if document is not None:
        snapshot["academic_document"] = document
    return hashlib.sha256(json.dumps(snapshot, separators=(",", ":"), ensure_ascii=True).encode()).hexdigest()


class PendingDocumentSource(unittest.TestCase):
    def test_existing_document_and_schema_boundaries_are_reused(self):
        self.assertIn("Uc087EnrollmentDocumentInput::fromRequest($posted)", WRITER)
        self.assertIn("Uc087EnrollmentSchemaGuard::assertColumns($columns)", WRITER)
        self.assertIn("require_once __DIR__ . '/Uc087EnrollmentSchemaGuard.php';", WRITER)

    def test_typed_schema_preflight_precedes_mutex_and_allocator(self):
        self.assertLess(WRITER.index("$this->assertTypedDocumentSchema();"), WRITER.index("SELECT GET_LOCK("))
        self.assertLess(WRITER.index("$this->assertTypedDocumentSchema();"), WRITER.index("$idpag=($this->reserveIdpag)();"))
        for name in ("COLUMN_NAME", "DATA_TYPE", "CHARACTER_MAXIMUM_LENGTH", "IS_NULLABLE", "EXTRA"):
            self.assertIn(name, method(WRITER, "assertTypedDocumentSchema"))

    def test_legacy_has_safe_optional_column_read_and_no_new_admission(self):
        self.assertIn("$documentColumns=$this->legacyDocumentColumnSuffix();", WRITER)
        probe = method(WRITER, "legacyDocumentColumnSuffix")
        self.assertIn("if ($rows===[])return '';", probe)
        self.assertIn("if ($names!==['PAIS_EMISSOR_DOCUMENT','TIPUS_DOCUMENT'])", probe)
        self.assertIn("$closed!==true", probe)
        self.assertEqual(probe.count("$this->assertDocumentMetadataReadState($stmt);"), 2)
        self.assertIn("$legacyReceipts=$this->all('SELECT * FROM uc020b_pending_enrollment_request WHERE REQUEST_HASH=? LIMIT 2'", WRITER)
        self.assertLess(WRITER.index("if (count($legacyReceipts)!==1)"), WRITER.index("SELECT GET_LOCK("))
        self.assertLess(WRITER.index("if ($student===null)throw new RuntimeException('UC087_PENDING_DOCUMENT_FIELDS_REQUIRED',422);"), WRITER.index("$idpag=($this->reserveIdpag)();"))

    def test_number_and_classification_are_one_atomic_insert(self):
        self.assertIn("DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,POBLACIO,TELEFON", WRITER)
        self.assertIn("$first,$last,$email,$dni,$student['type'],$student['country'],", WRITER)
        self.assertIn("A_PAGAR,USUARI,IDPAG,PAGAMENT,TIPUS_DESC,VALID_DESC)", WRITER)
        self.assertIn("0,?,0.00,?,0)", WRITER)
        values = re.search(r"\.'(VALUES \([^']+\))'\);", WRITER)
        self.assertIsNotNone(values)
        self.assertEqual(values.group(1).count("?"), 14)

    def test_typed_replay_never_reclassifies_historical_row(self):
        replay = method(WRITER, "samePending")
        self.assertIn("($row['TIPUS_DOCUMENT']??null)===$student['type']", replay)
        self.assertIn("($row['PAIS_EMISSOR_DOCUMENT']??null)===$student['country']", replay)
        self.assertNotRegex(WRITER, r"UPDATE\s+inscripcions")
        self.assertIn("$row['TIPUS_DOCUMENT']===null && $row['PAIS_EMISSOR_DOCUMENT']===null", replay)
        self.assertIn("!array_key_exists('TIPUS_DOCUMENT',$row) && !array_key_exists('PAIS_EMISSOR_DOCUMENT',$row)", replay)

    def test_typed_digest_appends_exact_classification(self):
        self.assertIn("$snapshot['academic_document']=[", WRITER)
        self.assertIn("'number'=>$student['number'],'type'=>$student['type'],'country'=>$student['country']", WRITER)
        self.assertLess(WRITER.index("'net'=>$quote['net'],'idpag'=>$idpag"), WRITER.index("$snapshot['academic_document']"))
        self.assertIn("if ($student!==null) {\n                        $snapshot['academic_document']", WRITER)

    def test_raw_post_and_owner_activation_boundary_remain(self):
        self.assertNotRegex(WRITER, r"\$posted\s*\[[^\]]+\]\s*=(?!=)")
        self.assertNotRegex(DISPATCH, r"\$_POST\s*\[[^\]]+\]\s*=(?!=)")
        for guard in ("WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED", "getenv('SIF_ENV') === 'development'", "getenv('WEB_DB_NAME') === 'web_dev'", "=== 'web-dev.prisma.cat'"):
            self.assertIn(guard, DISPATCH)
        self.assertIn("PublicWebMutationAuthorization::assertSameOriginAjax();", DISPATCH)
        self.assertEqual(DISPATCH.count("UC020bSensitiveDiscountAdmission::rejectionStatus("), 2)

    def test_owner_quote_lock_commit_and_sentinel_methods_are_unchanged(self):
        # Frozen owner methods at reconciled main 06c9a716af24384281356eb73e72f05a9827fc52.
        expected = {
            "authoritativeQuote": "81f1af22bf9e5596481d2fde675d00a0f9c4bcb5411361c3e3040623fdd56858",
            "assertTransactionalSchema": "309994416759a9a4ae11ef2eb8e7a1c3f9d2eab921f57e91b2a75c5225dc5c30",
            "assertNamedLock": "ca155f92149079a961d90bd71b81a82d3fcfd8405bb36ad4e674ba045429f58e",
            "field": "47eef75b57491ffb4843d455278e8ae3c17047f84e8174eadc653ea59d1534d8",
            "one": "fcf1dc6b91d763f68c2f0e81061de3fcf5a4c4064adf4847b3d522c3f75f5ab1",
            "all": "60f1cb86e8c820ec0c1390f5cc9807683c6369919ef898b06f52b9bc0b8f83c5",
            "query": "32454efcc0de7ad4af2a542d003c22671ae02c5ea8bbda26c2ff3e4ccf4d97bb",
            "assertReadState": "42cdc129771cd6afb62cb6db99094dffe83de8663c3715cec54073f7918a45f2",
            "commitConfirmed": "21ada6783c23ca7ba08e2c097232f3a11444f49a647e6489b8ac90fc6eb0fbb1",
            "result": "da6a58784309893a745189f48007f1a045a677ae9e7f85815a2801a651a4ed16",
        }
        for name, digest in expected.items():
            with self.subTest(name=name):
                self.assertEqual(hashlib.sha256(method(WRITER, name).encode()).hexdigest(), digest)

    def test_pending_json_precedes_upload_and_normal_confirmation(self):
        pending = JS.index("pendingResponse.status === 'PENDING_SIF'")
        self.assertLess(pending, JS.index("const receiptToken = String(msg).trim();"))
        self.assertLess(pending, JS.index("await uc116Uploader("))
        self.assertIn("$('#modalSuccessBody').text(", JS)
        for key in ("paymentEnabled", "placeReserved", "sifCaseCreated", "notificationSent"):
            self.assertIn("pendingResponse." + key + " === false", JS)


class PendingDocumentHashModel(unittest.TestCase):
    def test_legacy_and_typed_receipts_are_distinct(self):
        student = {"number": "12345678Z", "type": "DNI", "country": "ES"}
        self.assertNotEqual(fingerprint(), fingerprint(student))
        self.assertEqual(fingerprint(), fingerprint(None))

    def test_every_academic_classification_changes_the_receipt(self):
        student = {"number": "AB.CD/12-34", "type": "PASSAPORT", "country": "FR"}
        for changed in ({**student, "number": "ABCD1234"}, {**student, "type": "DOC_ID_ESTRANGER"}, {**student, "country": "DE"}):
            self.assertNotEqual(fingerprint(student), fingerprint(changed))

    def test_long_and_short_foreign_numbers_remain_complete(self):
        for number in ("ABC", "A" * 30, "AA  BB-1", "AB.CD/12-34"):
            student = {"number": number, "type": "ALTRE_ACREDITATIU", "country": "FR"}
            original = copy.deepcopy(student)
            self.assertEqual(fingerprint(student), fingerprint(original))
            self.assertEqual(student, original)
            self.assertNotEqual(fingerprint(student), fingerprint({**student, "number": number[:-1]}))

    def test_money_idpag_and_scope_commitments_are_preserved(self):
        student = {"number": "Z1234567R", "type": "NIE", "country": "ES"}
        for changes in ({"idpag": 902}, {"gross": "99.00"}, {"net": "79.00"}, {"course": "COURSE_B"}, {"year": 2027}, {"edition": "O2"}, {"type": 6}):
            self.assertNotEqual(fingerprint(student), fingerprint(student, **changes))


if __name__ == "__main__":
    unittest.main(verbosity=2)
