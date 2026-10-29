#!/usr/bin/env python3
"""Opt-in replay using the user's SHA-pinned INTRA dumps, in local lab schemas.

No SQL against DEV/PROD. No row/identifier/credential output. RBAC preview only.
Inputs: PRISMA_TEST_INTRA_SOURCE, PRISMA_TEST_INTRA_TARGET, local DB_SOCKET.
"""
import json
import os
from pathlib import Path
import sys
import tempfile
import unittest
import uuid
from unittest.mock import patch
sys.path.insert(0,str(Path(__file__).resolve().parent))
import additive_schema_runner as d
import dump_schema
import prepare_four_db_migration as pipeline
import nonfiscal_batch_runner as batch
import generate_private_intra_delta as intra
sys.path.insert(0,str(Path(__file__).resolve().parents[1]))
import prepare_intra_rbac_backfill as rbac

ENABLED=all(os.getenv(k) for k in ('PRISMA_TEST_INTRA_SOURCE','PRISMA_TEST_INTRA_TARGET','PRISMA_MIGRATION_DB_SOCKET'))

@unittest.skipUnless(ENABLED,'private pinned INTRA dumps and local lab socket required')
class PrivateIntraMySQL(unittest.TestCase):
    def test_explicit_legacy_zero_date_policy_preserves_all_1896_rows(self):
        source=Path(os.environ['PRISMA_TEST_INTRA_SOURCE']);target=Path(os.environ['PRISMA_TEST_INTRA_TARGET'])
        inputs={'intranet_original':source,'intra_dev':target};pipeline.validate_inputs(inputs,'intra')
        schema='migration_lab_zero_'+uuid.uuid4().hex
        import pymysql
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(schema)+' CHARACTER SET utf8mb4')
        server.close();db=d.connection(schema);self.addCleanup(db.close)
        with db.cursor() as cur:cur.execute("SET SESSION time_zone='+00:00'")
        for sql in dump_schema.extract(target):
            with db.cursor() as cur:cur.execute(sql)
        with tempfile.TemporaryDirectory(prefix='prisma-private-zero-') as tmp:
            root=Path(tmp);report=pipeline.prepare(inputs,root/'pipeline','intra',100,zero_date_policy='preserve-legacy')
            self.assertEqual(report['nonfiscal_batches']['rows'],1896)
            bundle=root/'pipeline/batches';mapping={'intra_dev':schema}
            with patch.dict(os.environ,{'PRISMA_MIGRATION_DEV_APPROVED':'YES','PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES'}):
                result=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map=mapping)
            self.assertEqual(result['inserted'],1896)
            verified=batch.process(bundle,'verify',None,0,lab_schema_map=mapping)
            self.assertEqual(verified['already_present'],1896)
            print(json.dumps({'explicit_zero_date_policy':'preserve-legacy','applied':1896,'verified':1896,
                              'source_dates_not_replaced_with_null_or_current_date':True,'local_lab_only':True}))

    def test_full_private_preparation_apply_resume_verify_and_rbac_preview(self):
        source=Path(os.environ['PRISMA_TEST_INTRA_SOURCE'])
        target=Path(os.environ['PRISMA_TEST_INTRA_TARGET'])
        inputs={'intranet_original':source,'intra_dev':target}
        pipeline.validate_inputs(inputs,'intra')
        schema='migration_lab_private_'+uuid.uuid4().hex
        import pymysql
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(schema)+' CHARACTER SET utf8mb4')
        server.close();db=d.connection(schema);self.addCleanup(db.close)
        with db.cursor() as cur:cur.execute("SET SESSION time_zone='+00:00'")
        for statement in dump_schema.extract(target):
            with db.cursor() as cur:cur.execute(statement)
        self.assertEqual(len(d.rows(db,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()',())),17)
        import build_intra_schema_contract as structural_builder
        reference_schema='migration_lab_intra_ref_'+uuid.uuid4().hex
        server=pymysql.connect(unix_socket=os.environ['PRISMA_MIGRATION_DB_SOCKET'],user='root',autocommit=True)
        with server.cursor() as cur:cur.execute('CREATE DATABASE '+d.ident(reference_schema)+' CHARACTER SET utf8mb4')
        server.close();reference=d.connection(reference_schema)
        try:self.assertEqual(structural_builder.build(reference,target),d.load_contract('intra',include_optional=True))
        finally:reference.close()
        with tempfile.TemporaryDirectory(prefix='prisma-private-intra-') as tmp:
            root=Path(tmp);report=pipeline.prepare(inputs,root/'pipeline','intra',100)
            self.assertEqual(report['nonfiscal_batches']['rows'],1893)
            self.assertEqual(sum(v for k,v in report['intra_counts'].items() if k.endswith('zero_date_review')),3)
            bundle=root/'pipeline/batches';mapping={'intra_dev':schema}
            preview=batch.process(bundle,'dry-run',None,0,lab_schema_map=mapping)
            self.assertEqual((preview['missing'],preview['inserted'],preview['divergent']),(1893,0,0))
            with patch.dict(os.environ,{'PRISMA_MIGRATION_DEV_APPROVED':'YES','PRISMA_MIGRATION_REVIEWED_DATA_APPROVED':'YES'}):
                first=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',3,lab_schema_map=mapping)
                rest=batch.process(bundle,'apply','APPLY_REVIEWED_NONFISCAL_DEV_BATCHES',0,lab_schema_map=mapping)
            self.assertEqual(first['inserted']+rest['inserted'],1893)
            self.assertEqual(rest['resumed_verified_batches'],3)
            verified=batch.process(bundle,'verify',None,0,lab_schema_map=mapping)
            self.assertEqual((verified['already_present'],verified['inserted']),(1893,0))
            self.assertEqual(d.rows(db,"SELECT COUNT(*) AS n FROM usuaris WHERE PASSWORD<>''",())[0]['n'],0)
            self.assertEqual(d.rows(db,"SELECT COUNT(*) AS n FROM params WHERE VALOR<>''",())[0]['n'],0)
            # Regenerate from the read-back target: no duplicate inserts, no false password drift.
            lines=[]
            for table in sorted(intra.ALL):
                material=d.rows(db,'SELECT * FROM '+d.ident(table),())
                if not material:continue
                columns=list(material[0])
                lines.append('INSERT INTO '+d.ident(table)+' ('+', '.join(d.ident(c) for c in columns)+') VALUES')
                for index,row in enumerate(material):
                    lines.append('('+', '.join(db.escape(row[c]) for c in columns)+(');' if index==len(material)-1 else '),'))
            import private_io
            private_io.write(root/'readback.sql','\n'.join(lines)+'\n')
            regenerated=intra.build(source,root/'readback.sql',root/'regenerated')
            self.assertEqual(sum(v for k,v in regenerated['counts'].items() if k.endswith(':already_present')),1893)
            self.assertFalse(any(k.endswith(':existing_conflict_review') for k in regenerated['counts']))
            snapshot={'schema':'intra_dev'}
            columns={'rols':['ID','ROL'],'usuaris':['ID','ROLS'],
                'apartats':['ID','ROLS_VISUALITZAR','ROLS_EDITAR','ROLS_ENVIAR_MSG'],
                'funcionalitats':['ID','ROLS'],
                'intra_user_role':['USUARI_ID','ROL_ID'],
                'intra_apartat_permission':['ROL_ID','APARTAT_ID','PERMISSION'],
                'intra_role_permission':['ROL_ID','FUNCIONALITAT_ID','PERMISSION']}
            for table,cols in columns.items():
                snapshot[table]=d.rows(db,'SELECT '+','.join(d.ident(c) for c in cols)+' FROM '+d.ident(table),())
            summary,_,_=rbac.analyze(snapshot,allow_partial=True)
            self.assertEqual(summary['missing_rows'],{'intra_user_role':54,'intra_apartat_permission':596,'intra_role_permission':87})
            self.assertTrue(summary['role_catalog_names_pinned'])
            self.assertEqual(summary['role_catalog_names_not_configurable_count'],4)
            for table in ('intra_sif_action_journal','notificacions','notificacions_usuaris'):
                self.assertEqual(d.rows(db,'SELECT COUNT(*) AS n FROM '+d.ident(table),())[0]['n'],0)
            orphan_menu=d.rows(db,'SELECT COUNT(*) AS n FROM apartats c LEFT JOIN apartats p '
                'ON p.ID=c.ID_NIVELL_PARE WHERE c.ID_NIVELL_PARE>0 AND p.ID IS NULL',())[0]['n']
            orphan_entities=d.rows(db,'SELECT COUNT(*) AS n FROM entitats e WHERE e.ID_RESP>0 '
                'AND NOT EXISTS (SELECT 1 FROM entitats_resp r WHERE r.ID_RESP=e.ID_RESP)',())[0]['n']
            structural=d.load_contract('intra')
            structural_plan=d.plan(db,structural)
            self.assertFalse(structural_plan['review_required'])
            self.assertEqual(d.apply(db,structural,structural_plan)['applied'],5)
            self.assertEqual(d.apply(db,structural,d.plan(db,structural))['applied'],0)
            self.assertEqual(len(d.rows(db,"SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND CONSTRAINT_TYPE='CHECK'",())),5)
            optional=d.load_contract('intra',include_optional=True)
            optional_plan=d.plan(db,optional)
            with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':''}):
                with self.assertRaisesRegex(d.Stop,'DBA_REVIEW_REQUIRED'):d.apply(db,optional,optional_plan)
            with patch.dict(os.environ,{'PRISMA_MIGRATION_DBA_APPROVED':'YES'}):
                self.assertEqual(d.apply(db,optional,optional_plan)['applied'],10)
            self.assertEqual(d.apply(db,optional,d.plan(db,optional))['applied'],0)
            self.assertEqual(len(d.rows(db,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()',())),27)
            # No names, business payloads, identifiers, ACL strings or credential values.
            print(json.dumps({'private_intra_local_only':True,'initial_schema_tables':17,'final_schema_tables':27,'additive_core_operations':5,'optional_uc130_tables_tested':10,'prepared':1893,
                'applied':1893,'verified':verified['already_present'],'zero_dates_review':3,
                'resume_verified_batches':rest['resumed_verified_batches'],
                'rbac_missing_preview_only':summary['missing_rows'],
                'ambiguous_acl_fields':summary['ambiguous_field_count'],
                'orphan_menu_parent_rows':orphan_menu,'entities_without_responsible_history':orphan_entities,
                'fiscal_or_notification_events_created':0},sort_keys=True))

if __name__=='__main__':unittest.main()
