"""UC087 readiness source contracts and an explicit metadata model only.

No PHP, PDO, SQL engine, database, HTTP or environment operation executes.
The prepared PHP fixture exercises the real inspector when native tests are
authorized separately; this model is not reported as that runtime evidence.
"""

import re
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
SOURCE = (ROOT / "web/inc/UC020bPendingSchemaReadiness.php").read_text()
GUARD = (ROOT / "web/inc/Uc087EnrollmentSchemaGuard.php").read_text()


def canonical_columns():
    return {
        "DNI": {"type": "varchar", "length": 30, "nullable": "NO", "extra": ""},
        "TIPUS_DOCUMENT": {"type": "varchar", "length": 24, "nullable": "YES", "extra": ""},
        "PAIS_EMISSOR_DOCUMENT": {"type": "char", "length": 2, "nullable": "YES", "extra": ""},
    }


def typed_shape(columns):
    expected = {
        "DNI": ({"varchar"}, 30, "NO"),
        "TIPUS_DOCUMENT": ({"varchar"}, 24, "YES"),
        "PAIS_EMISSOR_DOCUMENT": ({"char", "varchar"}, 2, "YES"),
    }
    for name, (types, minimum, nullable) in expected.items():
        column = columns.get(name)
        if not isinstance(column, dict):
            return False
        length = column.get("length")
        if not isinstance(length, (int, str)) or not re.fullmatch(r"[0-9]+", str(length)):
            return False
        extra = column.get("extra")
        if (column.get("type") not in types or int(length) < minimum
                or column.get("nullable") != nullable or not isinstance(extra, str)
                or "generated" in extra.lower()):
            return False
    return True


def modeled_gates(columns, legacy_pending=True, projection_receipt=True):
    optional_columns_consistent = ("TIPUS_DOCUMENT" in columns) == ("PAIS_EMISSOR_DOCUMENT" in columns)
    return {
        "pending": legacy_pending and typed_shape(columns),
        "legacy": legacy_pending,
        "projection": legacy_pending and optional_columns_consistent and projection_receipt,
        "payment": False, "migration": False, "deploy": False,
    }


def source_contract(source):
    return all(fragment in source for fragment in [
        "require_once __DIR__ . '/Uc087EnrollmentSchemaGuard.php';",
        "Uc087EnrollmentSchemaGuard::assertColumns($academicColumns);",
        "$pending = $legacyPending && $checks['inscripcions_typed_document_columns'];",
        "$projection = $legacyPending",
        "&& $checks['inscripcions_document_columns_consistent']",
        "'legacy_pending_schema_ready_for_deferred_tests' => $legacyPending",
    ]) and source.count("$this->read(") == 4


class PendingReadinessSourceModel(unittest.TestCase):
    def test_shared_guard_reused_and_phases_separate(self):
        self.assertTrue(source_contract(SOURCE))

    def test_metadata_query_contains_required_shape_fields(self):
        self.assertIn("SELECT TABLE_NAME,COLUMN_NAME,DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,EXTRA", SOURCE)
        self.assertIn("ctype_digit((string)$length)", SOURCE)

    def test_no_additional_sql_or_effects(self):
        self.assertEqual(SOURCE.count("$this->read("), 4)
        self.assertNotRegex(SOURCE, r"\b(?:INSERT INTO|UPDATE .* SET|DELETE FROM|ALTER TABLE|CREATE TABLE|GET_LOCK|FOR UPDATE)\b")

    def test_generated_contract_preserved(self):
        self.assertIn("stripos($extra, 'GENERATED') === false", GUARD)
        self.assertIn("isset($academicColumns[$canonicalColumn])", SOURCE)

    def test_full_shape_allows_diagnostics_only(self):
        gates = modeled_gates(canonical_columns())
        self.assertTrue(gates["pending"] and gates["legacy"] and gates["projection"])
        self.assertFalse(gates["payment"] or gates["migration"] or gates["deploy"])

    def test_missing_typed_migration_preserves_existing_projection(self):
        columns = {"DNI": canonical_columns()["DNI"]}
        self.assertEqual(modeled_gates(columns), {
            "pending": False, "legacy": True, "projection": True,
            "payment": False, "migration": False, "deploy": False,
        })

    def test_legacy_ten_character_number_blocks_only_new_admission(self):
        columns = canonical_columns(); columns["DNI"]["length"] = 10
        gates = modeled_gates(columns)
        self.assertFalse(gates["pending"])
        self.assertTrue(gates["legacy"] and gates["projection"])

    def test_each_missing_column_blocks_typed(self):
        for name in canonical_columns():
            with self.subTest(name=name):
                columns = canonical_columns(); del columns[name]
                self.assertFalse(typed_shape(columns))
                self.assertFalse(modeled_gates(columns, legacy_pending=name != "DNI")["projection"])

    def test_zero_optional_columns_preserves_old_projection(self):
        columns = {"DNI": canonical_columns()["DNI"]}
        columns["DNI"]["length"] = 20
        gates = modeled_gates(columns)
        self.assertTrue(gates["legacy"] and gates["projection"])
        self.assertFalse(gates["pending"])

    def test_one_optional_column_refuses_projection(self):
        for missing in ["TIPUS_DOCUMENT", "PAIS_EMISSOR_DOCUMENT"]:
            columns = canonical_columns(); del columns[missing]
            gates = modeled_gates(columns)
            self.assertTrue(gates["legacy"])
            self.assertFalse(gates["projection"] or gates["pending"])

    def test_both_optional_columns_preserve_projection_on_old_width(self):
        columns = canonical_columns(); columns["DNI"]["length"] = 20
        gates = modeled_gates(columns)
        self.assertTrue(gates["legacy"] and gates["projection"])
        self.assertFalse(gates["pending"])

    def test_each_short_width_blocks_typed(self):
        for name in canonical_columns():
            with self.subTest(name=name):
                columns = canonical_columns(); columns[name]["length"] -= 1
                self.assertFalse(typed_shape(columns))

    def test_wrong_nullable_blocks_typed(self):
        for name in canonical_columns():
            columns = canonical_columns()
            columns[name]["nullable"] = "YES" if name == "DNI" else "NO"
            self.assertFalse(typed_shape(columns))
            self.assertTrue(modeled_gates(columns)["projection"])

    def test_generated_shapes_block_typed(self):
        for name in canonical_columns():
            for extra in ["STORED GENERATED", "VIRTUAL GENERATED", "stored generated"]:
                columns = canonical_columns(); columns[name]["extra"] = extra
                self.assertFalse(typed_shape(columns))

    def test_unknown_shape_does_not_become_writable(self):
        for field in ["type", "length", "nullable", "extra"]:
            columns = canonical_columns(); del columns["DNI"][field]
            self.assertFalse(typed_shape(columns))

    def test_wider_nullable_issuer_and_numeric_metadata_strings(self):
        columns = canonical_columns()
        for column in columns.values():
            column["length"] = str(column["length"])
        columns["PAIS_EMISSOR_DOCUMENT"].update(type="varchar", length="3")
        self.assertTrue(typed_shape(columns))

    def test_base_transactional_readiness_still_required(self):
        gates = modeled_gates(canonical_columns(), legacy_pending=False)
        self.assertFalse(gates["pending"] or gates["legacy"] or gates["projection"])

    def test_missing_projection_receipt_does_not_block_admission(self):
        gates = modeled_gates(canonical_columns(), projection_receipt=False)
        self.assertTrue(gates["pending"] and gates["legacy"])
        self.assertFalse(gates["projection"])

    def test_negative_controls_detect_unsafe_phase_coupling(self):
        mutations = [
            SOURCE.replace("Uc087EnrollmentSchemaGuard::assertColumns($academicColumns);", ""),
            SOURCE.replace("$projection = $legacyPending", "$projection = $pending"),
            SOURCE.replace("$pending = $legacyPending && $checks['inscripcions_typed_document_columns'];", "$pending = $legacyPending;"),
            SOURCE.replace("&& $checks['inscripcions_document_columns_consistent']", ""),
        ]
        self.assertTrue(all(changed != SOURCE and not source_contract(changed) for changed in mutations))


if __name__ == "__main__":
    unittest.main()
