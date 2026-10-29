#!/usr/bin/env python3
"""Offline regression of the SHA-pinned INTRA_DEV DDL contract.

Only CREATE/ALTER definitions are parsed; no database or private rows accessed.
Set PRISMA_RBAC_LAB_DDL_DUMP to the private source file outside GitHub.
"""
from __future__ import annotations
import hashlib
import os
from pathlib import Path
import re
import sys
import unittest

HERE = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(HERE / "4bd-2026-10-29"))
import dump_schema

PIN = "e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1"
SOURCE = os.getenv("PRISMA_RBAC_LAB_DDL_DUMP", "")


@unittest.skipUnless(SOURCE, "private pinned INTRA_DEV DDL snapshot not supplied")
class PhysicalIntraDDL(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.source = Path(SOURCE).resolve()
        if not cls.source.is_file() or hashlib.sha256(cls.source.read_bytes()).hexdigest() != PIN:
            raise RuntimeError("INTRA_DDL_PIN_MISMATCH_REVIEW_REQUIRED")
        cls.statements = dump_schema.extract(cls.source)
        cls.create = {
            match.group(1): ddl for ddl in cls.statements
            if (match := re.match(r"^CREATE TABLE `([a-z0-9_]+)`", ddl))
        }

    def test_exact_seventeen_source_tables(self):
        self.assertEqual(len(self.create), 17)
        for name in ("rols", "usuaris", "apartats", "funcionalitats",
                     "intra_user_role", "intra_apartat_permission", "intra_role_permission"):
            self.assertIn(name, self.create)

    def test_migration_only_reads_physical_structure(self):
        self.assertTrue(self.statements)
        for sql in self.statements:
            self.assertRegex(sql, r"^(?:CREATE TABLE|ALTER TABLE)\b")
            self.assertNotRegex(sql, r"(?i)\b(?:INSERT|TRUNCATE|DROP)\b")

    def test_apartats_timestamp_has_no_default(self):
        definition = self.create["apartats"]
        self.assertRegex(definition, r"`ANTIBUG`\s+timestamp\s+NOT NULL\s+ON UPDATE CURRENT_TIMESTAMP")
        self.assertNotRegex(definition, r"`ANTIBUG`\s+timestamp\s+NOT NULL\s+DEFAULT")

    def test_legacy_role_field_lengths_are_preserved(self):
        self.assertRegex(self.create["usuaris"], r"`ROLS`\s+varchar\(50\)")
        self.assertRegex(self.create["funcionalitats"], r"`ROLS`\s+varchar\(12\)")
        for role_column in ("ROLS_VISUALITZAR", "ROLS_EDITAR", "ROLS_ENVIAR_MSG"):
            self.assertRegex(self.create["apartats"], rf"`{role_column}`\s+varchar\(20\)")

    def test_normalized_pk_and_foreign_keys_present(self):
        joined = "\n".join(self.statements)
        for columns in ("(`USUARI_ID`,`ROL_ID`)",
                        "(`ROL_ID`,`APARTAT_ID`,`PERMISSION`)",
                        "(`ROL_ID`,`FUNCIONALITAT_ID`,`PERMISSION`)"):
            self.assertIn("ADD PRIMARY KEY " + columns, joined)
        for name in ("fk_intra_user_role_user", "fk_intra_user_role_role",
                     "fk_intra_apartat_perm_resource", "fk_intra_apartat_perm_rol",
                     "fk_intra_permission_function", "fk_intra_permission_role"):
            self.assertIn("ADD CONSTRAINT `" + name + "`", joined)

    def test_lab_rechecks_ddl_sha_after_extraction(self):
        lab = (HERE / "tests" / "test_intra_rbac_mysql8_lab.py").read_text()
        self.assertIn("PINNED_LAB_DDL_CHANGED_DURING_EXTRACTION", lab)
        self.assertIn("REVIEWED_DDL_PIN", lab)
        self.assertIn("len(ddl_statements)!=52", lab)
        self.assertIn("hashlib.sha256(source.read_bytes())", lab)

    def test_mysql_lab_uses_pinned_ddl_and_supplies_timestamp(self):
        lab = (HERE / "tests" / "test_intra_rbac_mysql8_lab.py").read_text()
        self.assertIn("dump_schema.extract(source)", lab)
        self.assertIn("ORDRE,ANTIBUG)", lab)
        self.assertIn("PINNED_INTRA_DDL_TABLE_COUNT_DIFF", lab)
        self.assertIn("finally:", lab)
        self.assertIn("self.db.rollback()", lab)


if __name__ == "__main__":
    unittest.main()
