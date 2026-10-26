#!/usr/bin/env python3
"""UC087 source/model checks only; never executes PHP, SQL or a database."""

from pathlib import Path
import re
import unittest


ROOT = Path(__file__).resolve().parents[2]


def source(path):
    return (ROOT / path).read_text(encoding="utf-8")


def storage_model(role, document, physical_width=None):
    """Independent character-capacity model; not a PHP/MySQL execution."""
    if document is None:
        return document
    if not isinstance(document, str):
        raise ValueError("not a string")
    document.encode("utf-8", errors="strict")
    maximum = 30 if role == "PARTICIPANT" else 20
    if len(document) > maximum:
        raise ValueError("role capacity")
    if physical_width is not None and len(document) > physical_width:
        raise ValueError("physical capacity")
    return document


def widening_model(metadata, no_backslash_escapes=False):
    """Model the candidate's supported metadata shape, never build/run DDL."""
    if metadata.get("engine") != "InnoDB" or metadata.get("type") != "varchar":
        raise ValueError("unsupported layout")
    if metadata.get("nullable") != "YES" or metadata.get("extra") != "":
        raise ValueError("unsupported attributes")
    for key in ("charset", "collation"):
        if not re.fullmatch(r"[A-Za-z0-9_]+", metadata.get(key, "")):
            raise ValueError("unsupported identifier")
    width = metadata.get("length", 0)
    if width < 1 or (width < 30 and no_backslash_escapes):
        raise ValueError("review required")
    return {**metadata, "length": max(30, width)}


class CapacitySourceModel(unittest.TestCase):
    def test_new_operation_hooks_precede_insert(self):
        for name in ("CoursePaymentCommercialStager", "UsocCommercialStager",
                     "PrismaStudentCourseCheckoutService", "GroupInvoiceCommercialStager"):
            with self.subTest(service=name):
                code = source(f"sif/src/Service/{name}.php")
                hook = code.index("CommercialOperationPartyDocumentCapacityGuard::assertParticipant")
                insert = code.index("$this->operations->insert(")
                self.assertLess(hook, insert)
                if name != "PrismaStudentCourseCheckoutService":
                    self.assertLess(code.index("if ($operation === null) {"), hook)

    def test_incomplete_replay_party_insert_is_also_guarded(self):
        code = source("sif/src/Repository/CommercialOperationPartyRepository.php")
        insert = code.index("INSERT INTO commercial_operation_party")
        self.assertLess(code.index("::assertRoleValue("), insert)
        self.assertLess(code.index("::assertParticipantFits("), insert)
        self.assertIn("$party['party_role'] === 'PARTICIPANT'", code)
        self.assertIn("$party['nif_cif'] !== null", code)
        self.assertIn("$party['nif_cif'],", code)

    def test_guard_is_capacity_only_and_select_only(self):
        code = source("sif/src/Database/CommercialOperationPartyDocumentCapacityGuard.php")
        self.assertIn("$role === 'PARTICIPANT' ? 30 : 20", code)
        self.assertIn("preg_match_all('/./us', $document)", code)
        self.assertIn("FROM information_schema.COLUMNS", code)
        self.assertIn("COLUMN_NAME = 'NIF_CIF'", code)
        self.assertIn("TABLE_SCHEMA = DATABASE()", code)
        self.assertIn("($column['IS_NULLABLE'] ?? null) !== 'YES'", code)
        self.assertIn("($column['EXTRA'] ?? null) !== ''", code)
        self.assertIn("$stmt->execute() !== true", code)
        self.assertIn("$stmt->errorCode() !== '00000'", code)
        self.assertIn("($info[0] ?? null) !== '00000'", code)
        self.assertEqual(code.count("self::assertReadSucceeded($stmt);"), 2)
        self.assertIn("$closed = $stmt->closeCursor();", code)
        self.assertIn("$closed !== true", code)
        self.assertNotRegex(code, r"\b(?:substr|mb_substr|hash|strtoupper|trim)\s*\(")
        self.assertNotRegex(code, r"\b(?:INSERT|UPDATE|ALTER|DELETE)\b[^\n]*['\"]")

    def test_role_capacity_and_unicode_characters(self):
        document = "ABCDEFGHIJKLMNOPQRSTUVWXY12345"
        self.assertEqual(storage_model("PARTICIPANT", document, 30), document)
        self.assertEqual(storage_model("PAYER", "é" * 20, 20), "é" * 20)
        self.assertEqual(storage_model("PARTICIPANT", "é" * 30, 30), "é" * 30)
        self.assertGreater(len(("é" * 20).encode("utf-8")), 20)
        for role, value, physical in (("PARTICIPANT", document, 20),
                                      ("PARTICIPANT", "A" * 31, 60),
                                      ("PAYER", "A" * 21, 30),
                                      ("BILLING_RECIPIENT", "é" * 21, 30)):
            with self.subTest(role=role, length=len(value)), self.assertRaises(ValueError):
                storage_model(role, value, physical)
        self.assertIsNone(storage_model("PARTICIPANT", None, 20))
        self.assertEqual(storage_model("PARTICIPANT", "12345678Z", 20), "12345678Z")

    def test_preflight_model_prevents_first_write(self):
        writes = []
        try:
            storage_model("PARTICIPANT", "A" * 30, 20)
            writes.append("commercial_operation")
        except ValueError:
            pass
        self.assertEqual(writes, [])
        with self.assertRaises(ValueError):
            storage_model("PARTICIPANT", "12345678Z", 8)

    def test_migration_only_widens_shared_column(self):
        sql = source("sif/database/migrations/2026_10_26_000002_uc087_academic_participant_capacity.sql")
        self.assertIn("PREPARED / NOT EXECUTED", sql)
        self.assertIn("GREATEST(30, @uc087_sif_party_length)", sql)
        self.assertIn("MAX(DATA_TYPE)", sql)  # no stale session metadata if absent
        for attribute in ("CHARACTER_SET_NAME", "COLLATION_NAME", "IS_NULLABLE",
                          "COLUMN_DEFAULT", "COLUMN_COMMENT", "EXTRA"):
            self.assertIn(attribute, sql)
        self.assertIn("NO_BACKSLASH_ESCAPES", sql)
        self.assertIn("THEN 'DO 0'", sql)
        self.assertNotRegex(sql, r"(?im)^\s*SELECT\s+@")
        self.assertNotRegex(sql, r"(?i)THEN\s+'SELECT\b")
        self.assertIn("UC087_SIF_PARTICIPANT_CAPACITY_ABORTED_REVIEW_SCHEMA", sql)
        self.assertEqual(re.findall(r"ALTER TABLE `([^`]+)`", sql), ["commercial_operation_party"])
        self.assertIn("MODIFY COLUMN `NIF_CIF`", sql)
        self.assertNotRegex(sql, r"(?im)^\s*(?:UPDATE|INSERT|DELETE|DROP)\s")

    def test_migration_metadata_model_never_narrows_or_reclassifies(self):
        metadata = {"engine": "InnoDB", "type": "varchar", "length": 20,
                    "nullable": "YES", "charset": "utf8mb4", "collation": "utf8mb4_bin",
                    "default": "O'Brian", "comment": "document's original value", "extra": ""}
        widened = widening_model(metadata)
        self.assertEqual(widened, {**metadata, "length": 30})
        self.assertEqual(widening_model({**metadata, "length": 60}), {**metadata, "length": 60})
        for modified in ({"engine": "MyISAM"}, {"type": "char"}, {"extra": "STORED GENERATED"},
                         {"nullable": "NO"}, {"charset": "unsafe`name"}, {"length": 0}):
            with self.subTest(modified=modified), self.assertRaises(ValueError):
                widening_model({**metadata, **modified})
        with self.assertRaises(ValueError):
            widening_model(metadata, no_backslash_escapes=True)

    def test_fiscal_limits_and_historical_schema_remain_separate(self):
        fiscal = source("sif/src/Service/FiscalRecipientIdentificationBoundary.php")
        self.assertIn("/^[A-Z0-9]{9}$/D", fiscal)
        self.assertIn("$length > 20", fiscal)
        self.assertIn("getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') !== '1'", fiscal)
        historical = source("sif/database/migrations/2026_09_16_000004_add_commercial_operation_and_fiscal_fields.sql")
        self.assertIn("NIF_CIF VARCHAR(20) NULL", historical)
        bootstrap = source("sif/database/bootstrap/sif_dev_full_2026-10-11.sql")
        self.assertIsNotNone(re.search(r"`?NIF_CIF`?\s+varchar\(20\)", bootstrap, flags=re.I))

    def test_pack_and_privacy_contracts_do_not_become_academic_fallbacks(self):
        pack = source("sif/src/Service/PackPaymentCommercialStager.php")
        self.assertIn("'party_role' => 'PAYER'", pack)
        self.assertNotIn("'party_role' => 'PARTICIPANT'", pack)
        restricted = source("sif/src/Service/DiscountEvidenceEnrollmentStager.php")
        self.assertIn("VALUES (?,?,?,NULL,?,?,?,?)", restricted)
        for parked in ("GiftEnrollmentStager", "NovicePromotionEnrollmentStager"):
            code = source(f"sif/src/Service/{parked}.php")
            self.assertNotIn("CommercialOperationPartyDocumentCapacityGuard", code)


if __name__ == "__main__":
    unittest.main(verbosity=2)
