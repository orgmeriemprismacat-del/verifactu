#!/usr/bin/env python3
"""Opt-in real MySQL 8 test of RBAC ROLLBACK simulation, never real INTRA_DEV.

Only uses a fresh migration_lab_intra_rbac_* database on a local Unix socket.
Recreates exact CREATE/ALTER DDL from the SHA-pinned private INTRA dump, not data.
Requires PRISMA_RBAC_MYSQL_LAB_SOCKET + PRISMA_RBAC_LAB_CONFIRMED=YES,
plus the exact PRISMA_RBAC_LAB_SERVER_UUID and PRISMA_RBAC_LAB_DDL_DUMP/
PRISMA_RBAC_LAB_DDL_SHA256. UUID checked before CREATE.
No production users, credentials, grants, deployments or runtime activation.
Creates uniquely named lab schemas; intentionally never DROP/TRUNCATEs.
"""
from __future__ import annotations
import hashlib
import importlib.util
import os
from pathlib import Path
import re
import sys
import unittest
import uuid

from scripts.migration.tests.test_intra_rbac_lab_schema import owner, snapshot
# Reuse #1410's DDL-only parser; it ignores all dump data statements.
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "4bd-2026-10-29"))
import dump_schema

SOCKET=os.getenv("PRISMA_RBAC_MYSQL_LAB_SOCKET","")
EXPECTED_UUID=os.getenv("PRISMA_RBAC_LAB_SERVER_UUID","")
SCHEMA_DUMP=os.getenv("PRISMA_RBAC_LAB_DDL_DUMP","")
SCHEMA_DIGEST=os.getenv("PRISMA_RBAC_LAB_DDL_SHA256","")
REVIEWED_DDL_PIN="e21f61a4d37be82d3fa4234082ce04ea0a9c37dfd74c5e36867322024c2b22f1"
ENABLED=(bool(SOCKET) and SOCKET.startswith("/") and
         bool(re.fullmatch(r"[a-f0-9-]{36}",EXPECTED_UUID)) and
         bool(SCHEMA_DUMP) and bool(re.fullmatch(r"[a-f0-9]{64}",SCHEMA_DIGEST)) and
         os.getenv("PRISMA_RBAC_LAB_CONFIRMED")=="YES")

@unittest.skipUnless(ENABLED,"local disposable MySQL8 socket + explicit lab confirmation required")
class RealMySQL8RollbackLab(unittest.TestCase):
    def setUp(self):
        try:
            import pymysql
        except ImportError:
            self.skipTest("PyMySQL missing")
        self.pymysql=pymysql
        source=Path(SCHEMA_DUMP).resolve()
        if not source.is_file():
            raise RuntimeError("PINNED_LAB_DDL_SOURCE_NOT_FOUND")
        if SCHEMA_DIGEST!=REVIEWED_DDL_PIN:
            raise RuntimeError("LAB_DDL_NOT_REVIEWED_PIN_REFUSE_CREATE")
        if hashlib.sha256(source.read_bytes()).hexdigest()!=SCHEMA_DIGEST:
            raise RuntimeError("PINNED_LAB_DDL_SHA_MISMATCH")
        # Preserves indexes, foreign keys and field defaults, without rows.
        ddl_statements=dump_schema.extract(source)
        # A reviewed input must not change during DDL extraction.
        if hashlib.sha256(source.read_bytes()).hexdigest()!=REVIEWED_DDL_PIN:
            raise RuntimeError("PINNED_LAB_DDL_CHANGED_DURING_EXTRACTION")
        if len(ddl_statements)!=52 or len([x for x in ddl_statements if x.lstrip().upper().startswith("CREATE TABLE")])!=17:
            raise RuntimeError("PINNED_INTRA_DDL_TABLE_COUNT_DIFF")
        self.dbname="migration_lab_intra_rbac_"+uuid.uuid4().hex[:12]
        self.assertRegex(self.dbname, r"^migration_lab_intra_rbac_[a-f0-9]{12}$")
        self.admin=pymysql.connect(unix_socket=SOCKET,user="root",autocommit=True)
        with self.admin.cursor() as cur:
            cur.execute("SELECT VERSION()")
            version=str(cur.fetchone()[0])
            if "8.0." not in version or "MariaDB" in version:
                self.skipTest("requires MySQL8.0, never MariaDB or production")
            cur.execute("SELECT @@server_uuid")
            actual_uuid=str(cur.fetchone()[0]).lower()
            if actual_uuid!=EXPECTED_UUID.lower():
                self.admin.close()
                raise RuntimeError("LAB_SERVER_UUID_MISMATCH_REFUSE_CREATE")
            cur.execute("CREATE DATABASE "+self.dbname+" CHARACTER SET utf8mb4 COLLATE utf8mb4_bin")
        self.db=pymysql.connect(unix_socket=SOCKET,user="root",database=self.dbname,
                                charset="utf8mb4",autocommit=False)
        with self.db.cursor() as cur:
            cur.execute("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'")
            cur.execute("SET SESSION time_zone='+00:00'")
        # Exact structure from the pinned private dump: no hardcoded DDL shortcut.
        with self.db.cursor() as cur:
            for ddl in ddl_statements: cur.execute(ddl)
            cur.executemany("INSERT INTO rols(ID,ROL) VALUES (%s,%s)",
                            [(0,'ROL_ZERO'),(1,'ROL_ONE')])
            cur.execute("INSERT INTO usuaris(ID,USUARI,PASSWORD,ROLS,NOM,MENU_EXT) "
                        "VALUES (7,'fake-user','','0|1','Synthetic',0)")
            # The physical target has ANTIBUG TIMESTAMP NOT NULL without DEFAULT.
            cur.execute("INSERT INTO apartats(ID,ICONA,NOM,URL,ROLS_VISUALITZAR,"
                        "ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE,ANTIBUG) "
                        "VALUES (2,'icon','Synthetic','/test','1','0','',1,'2026-10-29 00:00:00')")
            cur.execute("INSERT INTO funcionalitats(ID,ID_APARTAT_FUNCIO,ROLS,ORDRE) "
                        "VALUES (3,2,'1',1)")
        self.db.commit()

    def tearDown(self):
        # No DROP/TRUNCATE in this suite. A disposable lab is cleaned up
        # externally by its owner after retaining/verifying the test evidence.
        if hasattr(self,"db"): self.db.close()
        if hasattr(self,"admin"): self.admin.close()

    def candidate(self, include_functions=False):
        data=snapshot()
        info,missing,source=owner.analyze(data)
        return owner.generate_sql(missing,source,info["snapshot_sha256"],data,
            lab_schema=self.dbname,include_function_read_candidate=include_functions)

    def run_rollback(self, candidate):
        # Known output format only: strip comments BEFORE splitting statements.
        # Never interpret or run a candidate without a terminal ROLLBACK.
        self.assertIn("ROLLBACK;",candidate)
        without_comments="\n".join(line for line in candidate.splitlines()
                                    if not line.lstrip().startswith("--"))
        statements=[x.strip() for x in without_comments.split(";") if x.strip()]
        self.assertEqual(statements[-1],"ROLLBACK")
        output=None
        try:
            with self.db.cursor() as cur:
                for stmt in statements:
                    cur.execute(stmt)
                    if " AS simulation_status" in stmt:
                        columns=[col[0] for col in cur.description]
                        output=dict(zip(columns,cur.fetchone()))
        finally:
            # A test failure must never leave a provisional grant transaction open.
            self.db.rollback()
        self.assertIsNotNone(output,"SQL simulation did not return a status")
        return output

    def table_count(self,table):
        self.assertIn(table,owner.TARGET_NAMES)
        with self.db.cursor() as cur:
            cur.execute("SELECT COUNT(*) FROM "+table)
            return int(cur.fetchone()[0])

    def test_synthetic_candidate_inserts_then_rolls_back(self):
        status=self.run_rollback(self.candidate())
        self.assertEqual(status["simulation_status"],"REVIEW_UNAPPROVED_FUNCTION_READ")
        self.assertEqual(int(status["expected_insertions"]),4)
        self.assertEqual(int(status["inserted_for_simulation"]),4)
        for table in owner.TARGET_NAMES:self.assertEqual(self.table_count(table),0)

    def test_mysql8_accent_insensitive_role_name_never_matches_binary_alias(self):
        # Synthetic demonstration of the original recipient-selection risk:
        # utf8mb4_unicode_ci equates accented and unaccented names, whereas
        # the approved exact role-label policy compares bytewise uppercase.
        with self.db.cursor() as cur:
            cur.execute(
                "SELECT "
                "(_utf8mb4'SECRETARÍA' COLLATE utf8mb4_unicode_ci = "
                " _utf8mb4'SECRETARIA' COLLATE utf8mb4_unicode_ci) AS legacy_match, "
                "(CAST(UPPER(_utf8mb4'SECRETARÍA' COLLATE utf8mb4_unicode_ci) AS BINARY) = "
                " CAST(UPPER(_utf8mb4'SECRETARIA' COLLATE utf8mb4_unicode_ci) AS BINARY)) "
                "AS strict_match"
            )
            legacy_match, strict_match = cur.fetchone()
        self.assertEqual((int(legacy_match), int(strict_match)), (1, 0))

    def test_ascii_only_catalog_guard_rejects_multibyte_names(self):
        # MySQL8 real SQL (opt-in lab only): UTF-8 bytes differ from codepoints
        # for any non-ASCII catalog role; ordinary ASCII remains authorized.
        with self.db.cursor() as cur:
            cur.execute(
                "SELECT "
                "(OCTET_LENGTH(_utf8mb4'SECRETARIA') = CHAR_LENGTH(_utf8mb4'SECRETARIA')) AS ascii_name, "
                "(OCTET_LENGTH(_utf8mb4'SECRETARÍA') = CHAR_LENGTH(_utf8mb4'SECRETARÍA')) AS accented_name"
            )
            plain, accented = cur.fetchone()
        self.assertEqual((int(plain), int(accented)), (1, 0))

    def test_concurrent_grant_drift_fails_and_rolls_back(self):
        with self.db.cursor() as cur:
            cur.execute("INSERT INTO intra_user_role(USUARI_ID,ROL_ID) VALUES (7,1)")
        self.db.commit()
        status=self.run_rollback(self.candidate())
        self.assertEqual(status["simulation_status"],"REVIEW_SNAPSHOT_DRIFT")
        self.assertGreater(int(status["zero_insertions_require_review"]),0)
        self.assertEqual(self.table_count("intra_user_role"),1)
        self.assertEqual(self.table_count("intra_apartat_permission"),0)
        self.assertEqual(self.table_count("intra_role_permission"),0)

    def test_optional_function_read_is_rollback_only(self):
        status=self.run_rollback(self.candidate(include_functions=True))
        self.assertEqual(status["simulation_status"],"REVIEW_UNAPPROVED_FUNCTION_READ")
        self.assertEqual(int(status["expected_insertions"]),5)
        for table in owner.TARGET_NAMES:self.assertEqual(self.table_count(table),0)

if __name__=="__main__":
    unittest.main()
