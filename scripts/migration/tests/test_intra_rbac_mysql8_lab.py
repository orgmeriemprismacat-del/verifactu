#!/usr/bin/env python3
"""Opt-in real MySQL 8 test of RBAC ROLLBACK simulation, never real INTRA_DEV.

Only uses a fresh migration_lab_intra_rbac_* database on a local Unix socket.
Requires PRISMA_RBAC_MYSQL_LAB_SOCKET + PRISMA_RBAC_LAB_CONFIRMED=YES,
plus the exact PRISMA_RBAC_LAB_SERVER_UUID. UUID checked before CREATE.
No production users, credentials, grants, deployments or runtime activation.
Creates uniquely named lab schemas; intentionally never DROP/TRUNCATEs.
"""
from __future__ import annotations
import importlib.util
import os
from pathlib import Path
import re
import unittest
import uuid

from scripts.migration.tests.test_intra_rbac_lab_schema import owner, snapshot

SOCKET=os.getenv("PRISMA_RBAC_MYSQL_LAB_SOCKET","")
EXPECTED_UUID=os.getenv("PRISMA_RBAC_LAB_SERVER_UUID","")
ENABLED=(bool(SOCKET) and SOCKET.startswith("/") and
         bool(re.fullmatch(r"[a-f0-9-]{36}",EXPECTED_UUID)) and
         os.getenv("PRISMA_RBAC_LAB_CONFIRMED")=="YES")

@unittest.skipUnless(ENABLED,"local disposable MySQL8 socket + explicit lab confirmation required")
class RealMySQL8RollbackLab(unittest.TestCase):
    def setUp(self):
        try:
            import pymysql
        except ImportError:
            self.skipTest("PyMySQL missing")
        self.pymysql=pymysql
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
        schema=[
            # The source columns mirror the required fields and role lengths
            # of the original intra_dev dump (not an empty ID-only fixture).
            ("CREATE TABLE rols (ID INT PRIMARY KEY, ROL VARCHAR(20) NOT NULL, "
             "ANTIBUG TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP "
             "ON UPDATE CURRENT_TIMESTAMP)"),
            ("CREATE TABLE usuaris (ID INT PRIMARY KEY, USUARI VARCHAR(102) NOT NULL, "
             "PASSWORD VARCHAR(200) NOT NULL DEFAULT '', ROLS VARCHAR(50) NULL, "
             "NOM VARCHAR(50) NOT NULL, MENU_EXT INT NOT NULL DEFAULT 0)"),
            ("CREATE TABLE apartats (ID INT PRIMARY KEY, ICONA VARCHAR(60) NOT NULL, "
             "NOM VARCHAR(100) NOT NULL, URL VARCHAR(100) NOT NULL, "
             "ROLS_VISUALITZAR VARCHAR(20) NOT NULL DEFAULT '1', "
             "ROLS_EDITAR VARCHAR(20) NOT NULL DEFAULT '1', "
             "ROLS_ENVIAR_MSG VARCHAR(20) NOT NULL DEFAULT '1', "
             "ORDRE INT NOT NULL)"),
            ("CREATE TABLE funcionalitats (ID INT PRIMARY KEY, "
             "ID_APARTAT_FUNCIO INT NOT NULL, ROLS VARCHAR(12) NOT NULL, "
             "ORDRE INT NOT NULL)"),
            ("CREATE TABLE intra_user_role (USUARI_ID INT NOT NULL, ROL_ID INT NOT NULL, "
             "ASSIGNED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), "
             "PRIMARY KEY (USUARI_ID,ROL_ID), "
             "FOREIGN KEY (USUARI_ID) REFERENCES usuaris(ID), "
             "FOREIGN KEY (ROL_ID) REFERENCES rols(ID))"),
            ("CREATE TABLE intra_apartat_permission (ROL_ID INT NOT NULL, APARTAT_ID INT NOT NULL, "
             "PERMISSION VARCHAR(24) NOT NULL, "
             "CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), "
             "PRIMARY KEY (ROL_ID,APARTAT_ID,PERMISSION), "
             "FOREIGN KEY (ROL_ID) REFERENCES rols(ID), "
             "FOREIGN KEY (APARTAT_ID) REFERENCES apartats(ID))"),
            ("CREATE TABLE intra_role_permission (ROL_ID INT NOT NULL, FUNCIONALITAT_ID INT NOT NULL, "
             "PERMISSION VARCHAR(24) NOT NULL, "
             "CREATED_AT DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), "
             "PRIMARY KEY (ROL_ID,FUNCIONALITAT_ID,PERMISSION), "
             "FOREIGN KEY (ROL_ID) REFERENCES rols(ID), "
             "FOREIGN KEY (FUNCIONALITAT_ID) REFERENCES funcionalitats(ID))"),
        ]
        with self.db.cursor() as cur:
            for ddl in schema: cur.execute(ddl)
            cur.executemany("INSERT INTO rols(ID,ROL) VALUES (%s,%s)",
                            [(0,'ROL_ZERO'),(1,'ROL_ONE')])
            cur.execute("INSERT INTO usuaris(ID,USUARI,PASSWORD,ROLS,NOM,MENU_EXT) "
                        "VALUES (7,'fake-user','','0|1','Synthetic',0)")
            cur.execute("INSERT INTO apartats(ID,ICONA,NOM,URL,ROLS_VISUALITZAR,"
                        "ROLS_EDITAR,ROLS_ENVIAR_MSG,ORDRE) "
                        "VALUES (2,'icon','Synthetic','/test','1','0','',1)")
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
