#!/usr/bin/env python3
"""Rebuild structural contract in a FRESH migration_lab_* schema, without row data.

Uses original canonical SQL and never edits it. Output contains schema only.
Only laboratory schemas on a local Unix socket are accepted.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import additive_schema_runner as ddl

HERE=Path(__file__).resolve().parent

def execute_statement(db,sql):
    with db.cursor() as cur:cur.execute(sql)

def execute(db,sql):
    for text in ddl.statements(sql):
        with db.cursor() as cur:cur.execute(text)

def build(db):
    schema=ddl.rows(db,'SELECT DATABASE() AS name',())[0]['name']
    if not schema.startswith('migration_lab_') or not os.getenv('PRISMA_MIGRATION_DB_SOCKET'):
        raise ddl.Stop('CONTRACT_REBUILD_REQUIRES_LOCAL_LAB')
    if ddl.rows(db,'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()',()):
        raise ddl.Stop('REFERENCE_SCHEMA_NOT_EMPTY')
    execute(db,"""CREATE TABLE inscripcions (ID INT PRIMARY KEY,DNI VARCHAR(10) NOT NULL,ENTITAT INT,IDPAG BIGINT) ENGINE=InnoDB;
CREATE TABLE descomptes_grup (ID INT PRIMARY KEY,ID_PREU INT,NUM_ALUMN_MIN INT,NUM_ALUMN_MAX INT,DATAI DATE,DATAF DATE) ENGINE=InnoDB;
CREATE TABLE descomptes (ID INT PRIMARY KEY,ID_PREU INT,TIPUS INT) ENGINE=InnoDB;
CREATE TABLE web_sif_integration_outbox (ID INT PRIMARY KEY) ENGINE=InnoDB;
CREATE TABLE mailing (mail VARCHAR(100) NOT NULL) ENGINE=InnoDB;
CREATE TABLE respGrups (ID INT PRIMARY KEY,DNI VARCHAR(10) NOT NULL,IDPAG BIGINT) ENGINE=InnoDB;""")
    operations=[]
    for filename in ('01_additive_new_tables_core.sql','02_additive_new_tables_commercial.sql',
                     '03_additive_group_quote_snapshot.sql'):
        sql=(HERE/'web_dev'/filename).read_text()
        sections=re.split(r'(?m)^-- ===== ([^|]+) \| source blob [a-f0-9]+ =====\s*$',sql)
        for pos in range(1,len(sections),2):
            source='web/database/migrations/'+sections[pos].strip()
            for statement in ddl.statements(sections[pos+1]):
                match=re.match(r'^CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)`?\s*\(',statement,re.I)
                if not match:
                    trigger=re.match(r'^CREATE TRIGGER (\w+)\s+BEFORE (?:UPDATE|DELETE) ON (\w+)',statement,re.I)
                    if trigger:
                        execute_statement(db,statement)
                        op={'id':'trigger:'+trigger[1],'kind':'TRIGGER','table':trigger[2],
                            'object_name':trigger[1],'source':source,
                            'source_sha256':hashlib.sha256((ddl.REPO/source).read_bytes()).hexdigest(),
                            'requires_dba_review':True}
                        op['expected']=ddl.physical(db,op);operations.append(op)
                    continue
                name=match[1]
                execute_statement(db,statement)
                operations.append({'id':'create:'+name,'kind':'CREATE','table':name,'source':source,
                                   'source_sha256':hashlib.sha256((ddl.REPO/source).read_bytes()).hexdigest(),
                                   'expected':ddl.catalog(db,name),
                                   'inherits_database_collation':not bool(re.search(r'DEFAULT (?:CHARSET|CHARACTER SET)',statement,re.I))})
    specs=[('inscripcions','2026_10_15_usoc_payment_model.sql',['USOC_PAYMENT_MODEL'],[],[],False),
           ('descomptes','2026_10_16_usoc_financing_discount_tariff.sql',
            ['USOC_PAYMENT_MODEL','USOC_COURSE_YEAR','USOC_CONTRACT_REF','USOC_APPROVAL_REF','USOC_APPROVED_BY'],
            ['idx_usoc_financing_tariff'],[],False),
           ('inscripcions','2026_10_24_uc087_student_document_type.sql',
            ['TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'],[],[],True),
           ('web_sif_integration_outbox','2026_10_26_uc111_outbox_commercial_snapshot.sql',
            ['SOURCE_SNAPSHOT_JSON'],[],['chk_web_sif_source_snapshot_json'],False)]
    for table,filename,columns,indexes,checks,dni in specs:
        source='web/database/migrations/'+filename
        execute(db,(ddl.REPO/source).read_text())
        physical=ddl.catalog(db,table)
        expected={k:[r for r in physical[k] if r[field] in names] for k,field,names in (
            ('columns','COLUMN_NAME',columns),('indexes','INDEX_NAME',indexes),('checks','CONSTRAINT_NAME',checks))}
        operations.append({'id':'alter:'+filename,'kind':'ALTER','table':table,'source':source,
                           'source_sha256':hashlib.sha256((ddl.REPO/source).read_bytes()).hexdigest(),
                           'expected':expected,'dni_guard':dni,
                           'inherit_column_collation':[c['COLUMN_NAME'] for c in expected['columns'] if c['CHARACTER_SET_NAME']] if table in ('inscripcions','descomptes') and not dni else []})
    source='web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql'
    for statement in ddl.statements((ddl.REPO/source).read_text()):
        trigger=re.match(r'^CREATE TRIGGER (\w+)\s+BEFORE (?:UPDATE|DELETE) ON (\w+)',statement,re.I)
        if not trigger:continue
        execute_statement(db,statement)
        op={'id':'trigger:'+trigger[1],'kind':'TRIGGER','table':trigger[2],
            'object_name':trigger[1],'source':source,
            'source_sha256':hashlib.sha256((ddl.REPO/source).read_bytes()).hexdigest(),
            'requires_dba_review':True}
        op['expected']=ddl.physical(db,op);operations.append(op)
    source='web/database/migrations/2026_10_24_uc091_group_tier_lookup_index.sql'
    execute(db,(ddl.REPO/source).read_text())
    physical=ddl.catalog(db,'descomptes_grup')
    operations.append({'id':'alter:uc091_group_tier_lookup','kind':'ALTER','table':'descomptes_grup',
        'source':source,'source_sha256':hashlib.sha256((ddl.REPO/source).read_bytes()).hexdigest(),
        'expected':{'columns':[],'checks':[],'indexes':[x for x in physical['indexes']
                    if x['INDEX_NAME']=='ix_uc091_group_tier_lookup']},'requires_dba_review':True,'inherit_column_collation':[]})
    operation=ddl.request_ledger_operation(None)
    for statement in ddl.source_sql(operation):execute_statement(db,statement)
    operation['expected']=ddl.catalog(db,'subscriptors');operations.append(operation)
    # The new main UC118 migration is one atomic ALTER, not three partial steps.
    # Discover its two-column reference from the canonical expression itself.
    operation=ddl.group_contact_operation({'columns':[{'COLUMN_NAME':'TIPUS_DOCUMENT'},
        {'COLUMN_NAME':'PAIS_EMISSOR_DOCUMENT'}],'indexes':[],'checks':[]})
    before=ddl.physical(db,operation)
    for statement in ddl.execution_sql(db,operation,before):execute_statement(db,statement)
    physical=ddl.physical(db,operation)
    operation['expected']={'columns':[column for column in physical['columns']
        if column['COLUMN_NAME'] in ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')],
        'indexes':[],'checks':[]}
    if ddl.state(operation,physical)!='ALREADY_PRESENT' or not ddl.group_contact_preserved(operation,before,physical):
        raise ddl.Stop('GROUP_CONTACT_REFERENCE_POSTFLIGHT_FAILED')
    operations.append(operation)
    if len(operations)!=36:raise ddl.Stop('EXPECTED_36_ADDITIVE_OPERATIONS')
    return {'format':'PRISMA_ADDITIVE_SCHEMA_CONTRACT_V1','domain':'web','generator':Path(__file__).name,
            'operations':operations}

if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--schema',required=True)
    p.add_argument('--output',type=Path,required=True);a=p.parse_args()
    db=ddl.connection(a.schema)
    try:
        result=build(db)
        with a.output.open('x') as out:json.dump(result,out,indent=2,ensure_ascii=False,sort_keys=True);out.write('\n')
        print(json.dumps({'operations':len(result['operations']),'sha256':ddl.digest(result)}))
    finally:db.close()
