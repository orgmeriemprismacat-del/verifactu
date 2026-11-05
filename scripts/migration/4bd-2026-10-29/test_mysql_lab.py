#!/usr/bin/env python3
"""Real MySQL 8 tests, opt-in local Docker container with networking disabled.

Run with PRISMA_MYSQL_LAB_CONTAINER=<container> python3 this_file.py -v.
Only fresh migration_lab_* schemas; no DROP/TRUNCATE, credentials or fiscal calls.
"""
import json
import os
from pathlib import Path
import re
import subprocess
import unittest
import uuid

ROOT=Path(__file__).resolve().parent
CONTAINER=os.getenv('PRISMA_MYSQL_LAB_CONTAINER')
DOCKER=['docker','--host=unix:///var/run/docker.sock']
ENV={k:v for k,v in os.environ.items() if k not in (
    'DOCKER_HOST','DOCKER_CONTEXT','DOCKER_TLS','DOCKER_TLS_VERIFY','DOCKER_CERT_PATH')}

@unittest.skipUnless(CONTAINER,'opt-in isolated MySQL lab required')
class MySQLLab(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        inspect=subprocess.run(DOCKER+['inspect',CONTAINER],env=ENV,capture_output=True,text=True,check=True)
        info=json.loads(inspect.stdout)[0]
        if info['HostConfig']['NetworkMode']!='none':
            raise RuntimeError('LAB_CONTAINER_MUST_HAVE_NETWORK_NONE')
        version=cls.sql('SELECT VERSION();').strip()
        if not version.startswith('8.'):
            raise RuntimeError('MYSQL_8_REQUIRED')

    @staticmethod
    def sql(sql,check=True):
        # No unremapped source/destination schema may reach the database.
        active='\n'.join(line for line in sql.splitlines() if not line.lstrip().startswith('--'))
        if re.search(r'\b(?:web_dev|gestio_dev|intra_dev|sif_dev|factures|intranet_prisma)\b',active,re.I):
            raise RuntimeError('NON_LAB_SCHEMA_REFUSED')
        if re.search(r'\b(?:DROP|TRUNCATE)\b',active,re.I):
            raise RuntimeError('DESTRUCTIVE_SQL_REFUSED')
        result=subprocess.run(DOCKER+['exec','-i',CONTAINER,'mysql','-uroot','--batch','--skip-column-names'],
                              input=sql,env=ENV,capture_output=True,text=True)
        if check and result.returncode:
            raise AssertionError(result.stderr)
        return result.stdout if check else result

    def setUp(self):
        self.schema='migration_lab_'+uuid.uuid4().hex
        self.sql('CREATE DATABASE `'+self.schema+'` CHARACTER SET utf8mb4;')

    def compiled(self,name,check=True):
        sql=(ROOT/'web_dev'/name).read_text().replace('USE `web_dev`;',f'USE `{self.schema}`;')
        return self.sql(sql,check)

    def test_rebuild_21_tables_and_constraints(self):
        for name in ('01_additive_new_tables_core.sql','02_additive_new_tables_commercial.sql',
                     '03_additive_group_quote_snapshot.sql'):
            self.compiled(name)
        count=self.sql(f"SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='{self.schema}';")
        self.assertEqual(count.strip(),'21')
        self.sql(f'USE `{self.schema}`;'+(ROOT/'01_schema_catalog_readonly.sql').read_text())
        result=self.sql(f"USE `{self.schema}`; INSERT INTO course_enrollment_pricing_snapshot "
            "(ID_INSC,IDPAG,BASE_AMOUNT,DISCOUNT_AMOUNT,NET_AMOUNT,DISCOUNT_KIND,DISCOUNT_CODE,DISCOUNT_MODE) "
            "VALUES (1,99,100,20,90,'UNIQUE','synthetic','AMOUNT');",False)
        self.assertNotEqual(result.returncode,0)
        self.assertIn('3819',result.stderr)

    def test_incremental_columns_preserve_existing_identity(self):
        self.sql(f"""USE `{self.schema}`;
CREATE TABLE inscripcions (ID INT PRIMARY KEY, DNI VARCHAR(10) NOT NULL, ENTITAT INT, IDPAG BIGINT) ENGINE=InnoDB;
CREATE TABLE descomptes (ID INT PRIMARY KEY, ID_PREU INT, TIPUS INT) ENGINE=InnoDB;
CREATE TABLE web_sif_integration_outbox (ID INT PRIMARY KEY) ENGINE=InnoDB;
INSERT INTO inscripcions VALUES (77,'SYNTHETIC',0,9001),(78,'TEST',0,9001);
""")
        self.compiled('04_additive_columns.sql')
        self.assertEqual(self.sql(f'USE `{self.schema}`; SELECT ID,IDPAG FROM inscripcions ORDER BY ID;').strip(),
                         '77\t9001\n78\t9001')
        self.assertEqual(self.sql(f'USE `{self.schema}`; SELECT COUNT(*) FROM inscripcions WHERE USOC_PAYMENT_MODEL IS NULL AND TIPUS_DOCUMENT IS NULL;').strip(),'2')
        # Raw snapshot SQL must fail closed on replay; it must never be retried blindly.
        replay=self.compiled('04_additive_columns.sql',False)
        self.assertNotEqual(replay.returncode,0)
        self.assertIn('1060',replay.stderr)

    def dashboard_without_checks(self):
        migrations=ROOT.parents[2]/'sif/database/migrations'
        original=(migrations/'2026_10_11_000001_add_sif_panel_dashboard.sql').read_text()
        original='\n'.join(line for line in original.splitlines()
                           if not re.match(r'\s*CONSTRAINT chk_',line))
        original=re.sub(r',\s*\) ENGINE',r'\n) ENGINE',original)
        self.sql(f'USE `{self.schema}`;'+original)
        return (migrations/'2026_10_29_000001_reconcile_existing_dashboard_checks.sql').read_text()

    def test_sif_dashboard_check_backfill_and_replay(self):
        correction=self.dashboard_without_checks()
        for _ in range(2):self.sql(f'USE `{self.schema}`;'+correction)
        count=self.sql(f"SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='{self.schema}' AND CONSTRAINT_TYPE='CHECK';")
        self.assertEqual(count.strip(),'8')

    def test_sif_dashboard_invalid_existing_data_rejected(self):
        correction=self.dashboard_without_checks()
        self.sql(f"USE `{self.schema}`; INSERT INTO sif_panel_notification "
                 "(UUID_NOTIFICATION,EVENT_KEY,SOURCE_COMPONENT,CATEGORY,SEVERITY,STATUS,TITLE,SUMMARY) "
                 "VALUES ('synthetic','synthetic','lab','lab','INVALID','ACTIVE','lab','lab');")
        result=self.sql(f'USE `{self.schema}`;'+correction,False)
        self.assertNotEqual(result.returncode,0)
        self.assertIn('3819',result.stderr)
        self.assertEqual(self.sql(f'USE `{self.schema}`; SELECT SEVERITY FROM sif_panel_notification;').strip(),'INVALID')

    def test_generated_delta_replay_never_overwrites(self):
        import generate_private_commercial_delta as generator
        self.sql(f'USE `{self.schema}`; CREATE TABLE inscripcions (ID INT PRIMARY KEY,NOM VARCHAR(80)) ENGINE=InnoDB;')
        delta=generator.sql_insert('inscripcions',{'ID':'42','NOM':"'Synthetic'"},['ID'])
        for _ in range(2):self.sql(f'USE `{self.schema}`;'+delta)
        self.sql(f"USE `{self.schema}`; UPDATE inscripcions SET NOM='Divergent' WHERE ID=42;")
        self.sql(f'USE `{self.schema}`;'+delta)
        self.assertEqual(self.sql(f'USE `{self.schema}`; SELECT COUNT(*),MIN(NOM) FROM inscripcions;').strip(),'1\tDivergent')

if __name__=='__main__':unittest.main()
