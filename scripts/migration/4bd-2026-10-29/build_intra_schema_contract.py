#!/usr/bin/env python3
"""Build INTRA incremental contract from pinned private physical DDL in a lab.

No source row data is executed; output contains only canonical desired metadata.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import additive_schema_runner as d
import dump_schema
import generate_private_commercial_delta as commercial
import private_io

HERE=Path(__file__).resolve().parent

def build(db,snapshot):
    pinned=json.loads((HERE/'source_snapshots_2026_10_29.json').read_text())['sources']['intra_dev']['sha256']
    if commercial.sha256(private_io.outside(snapshot))!=pinned:raise d.Stop('INTRA_SNAPSHOT_CHANGED')
    name=d.rows(db,'SELECT DATABASE() AS name',())[0]['name']
    if not name.startswith('migration_lab_') or not os.getenv('PRISMA_MIGRATION_DB_SOCKET'):raise d.Stop('LAB_ONLY')
    if d.rows(db,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()',()):raise d.Stop('LAB_NOT_EMPTY')
    for sql in dump_schema.extract(snapshot):
        with db.cursor() as cur:cur.execute(sql)
    ops=[]
    source='intranet/database/migrations/2026_10_29_000004_intra_dev_constraints_CANDIDATE.sql'
    raw=re.sub(r'(?m)^USE `intra_dev`;\s*$','',(d.REPO/source).read_text())
    for sql in d.statements(raw):
        table=re.match(r'^ALTER TABLE `?(\w+)`?',sql,re.I)[1]
        before=d.catalog(db,table)
        with db.cursor() as cur:cur.execute(sql)
        after=d.catalog(db,table)
        expected={'columns':[],'indexes':[],'checks':[x for x in after['checks'] if x not in before['checks']]}
        ops.append({'id':'checks:'+table,'kind':'ALTER','table':table,'source':source,
                    'source_sha256':commercial.sha256(d.REPO/source),'select_alter_table':True,'expected':expected})
    source='intranet/database/migrations/2026_10_29_000005_add_notification_source_version.sql'
    for sql in d.statements((d.REPO/source).read_text()):
        with db.cursor() as cur:cur.execute(sql)
    after=d.catalog(db,'notificacions')
    ops.append({'id':'alter:notification_source_version','kind':'ALTER','table':'notificacions','source':source,
        'source_sha256':commercial.sha256(d.REPO/source),'expected':{
            'columns':[x for x in after['columns'] if x['COLUMN_NAME']=='ORIGEN_UPDATED_AT'],
            'indexes':[x for x in after['indexes'] if x['INDEX_NAME']=='idx_intra_notif_source_version'],'checks':[]}})
    for filename in ('uc130_commercial_groups_mysql8.sql','uc130_owner_checkout_mysql8.sql',
                     'uc130_payment_handoff_mysql8.sql','uc130_uc107_association_mysql8.sql'):
        source='intranet/database/schema-candidates/'+filename
        for sql in d.statements((d.REPO/source).read_text()):
            found=re.match(r'^CREATE TABLE (\w+)',sql,re.I)
            if not found:raise d.Stop('UNEXPECTED_UC130_STATEMENT')
            table=found[1]
            with db.cursor() as cur:cur.execute(sql)
            ops.append({'id':'create:'+table,'kind':'CREATE','table':table,'source':source,
                'source_sha256':commercial.sha256(d.REPO/source),'expected':d.catalog(db,table),
                'optional_phase':'UC130','requires_dba_review':True,
                'inherits_database_collation':not bool(re.search(r'DEFAULT (?:CHARSET|CHARACTER SET)',sql,re.I))})
    if len(ops)!=15:raise d.Stop('EXPECTED_5_CORE_AND_10_OPTIONAL_UC130_OPERATIONS')
    return {'format':'PRISMA_ADDITIVE_SCHEMA_CONTRACT_V1','domain':'intra','generator':Path(__file__).name,
            'source_snapshot_sha256':pinned,'operations':ops}

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--schema',required=True)
    p.add_argument('--snapshot',type=Path,required=True);p.add_argument('--output',type=Path,required=True);a=p.parse_args()
    db=d.connection(a.schema)
    try:
        result=build(db,a.snapshot)
        with a.output.open('x') as out:json.dump(result,out,indent=2,ensure_ascii=False,sort_keys=True);out.write('\n')
        print(json.dumps({'operations':len(result['operations']),'sha256':d.digest(result)}))
    finally:db.close()
