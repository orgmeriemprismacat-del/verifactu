#!/usr/bin/env python3
"""Add only the missing canonical IDPAG singleton CHECK after explicit preflight.

Existing counters and enrollment/group IDs are never changed. This separate
schema phase precedes reconcile_idpag_highwater.py; it does not reserve an ID.
All WEB/INTRANET/import writers must be quiesced before applying DDL.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import sys

import additive_schema_runner as ddl
from reconcile_idpag_highwater import ALLOCATOR_LOCK

SOURCE=ddl.REPO/'web/database/migrations/2026_10_29_idpag_sequence_singleton_guard.sql'
SOURCE_SHA256='1700401972377855c1614862c92d3e16f67be947c95ec9a063eaf25a75a6b1e9'
CHECK_NAME='chk_idpag_sequence_singleton'
class Stop(RuntimeError):pass


def canonical_alter():
    raw=SOURCE.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=SOURCE_SHA256:raise Stop('CANONICAL_IDPAG_SCHEMA_SOURCE_CHANGED')
    sql=ddl.statements(raw.decode('utf8'))
    if len(sql)!=1 or re.sub(r'\s+',' ',sql[0]).strip()!= \
       'ALTER TABLE idpag_sequence ADD CONSTRAINT chk_idpag_sequence_singleton CHECK (ID = 1)':
        raise Stop('CANONICAL_IDPAG_SCHEMA_OPERATION_UNVERIFIED')
    return sql[0]


def schema_issues(physical,triggers):
    """Only a physically canonical two-column singleton may receive this CHECK."""
    if physical is None:return ['IDPAG_SEQUENCE_MISSING_APPLY_CANONICAL_DDL_SEPARATELY']
    issues=[]
    if physical['table']['ENGINE']!='InnoDB' or physical['table']['CREATE_OPTIONS']!='':
        issues.append('IDPAG_SEQUENCE_TABLE_DIFF')
    expected=[]
    for name,kind in (('ID','tinyint unsigned'),('LAST_IDPAG','bigint unsigned')):
        expected.append({'COLUMN_NAME':name,'COLUMN_TYPE':kind,'IS_NULLABLE':'NO',
            'COLUMN_DEFAULT':None,'EXTRA':'','CHARACTER_SET_NAME':None,
            'COLLATION_NAME':None,'GENERATION_EXPRESSION':''})
    actual=[{**c,'COLUMN_TYPE':re.sub(r'\(\d+\)','',c['COLUMN_TYPE'].lower())}
            for c in physical['columns']]
    if actual!=expected:issues.append('IDPAG_SEQUENCE_COLUMN_DIFF')
    primary=[{'INDEX_NAME':'PRIMARY','NON_UNIQUE':0,'SEQ_IN_INDEX':1,
        'COLUMN_NAME':'ID','COLLATION':'A','SUB_PART':None,'INDEX_TYPE':'BTREE',
        'IS_VISIBLE':'YES','EXPRESSION':None}]
    if physical['indexes']!=primary:issues.append('IDPAG_SEQUENCE_INDEX_DIFF')
    if physical['foreign_keys']:issues.append('IDPAG_SEQUENCE_FOREIGN_KEY_DIFF')
    checks=physical['checks']
    if checks and (len(checks)!=1 or checks[0]['CONSTRAINT_NAME']!=CHECK_NAME or
        checks[0]['ENFORCED']!='YES' or
        re.sub(r'[\s`()]+','',checks[0]['CHECK_CLAUSE']).lower()!='id=1'):
        issues.append('IDPAG_SEQUENCE_CHECK_DIFF')
    if triggers:issues.append('IDPAG_SEQUENCE_UNREVIEWED_TRIGGERS')
    return issues


def plan(db):
    canonical_alter()
    schema=ddl.rows(db,'SELECT DATABASE() AS name',())[0]['name']
    if schema!='web_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):
        raise Stop('IDPAG_TARGET_SCHEMA_NOT_APPROVED')
    physical=ddl.catalog(db,'idpag_sequence')
    triggers=ddl.rows(db,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
        "WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='idpag_sequence'",())
    issues=schema_issues(physical,triggers)
    owners=ddl.constraint_owners(db)
    if ('CHECK',CHECK_NAME.casefold()) in owners and owners[('CHECK',CHECK_NAME.casefold())]!='idpag_sequence':
        issues.append('IDPAG_SEQUENCE_CHECK_NAME_COLLISION')
    data=[]
    if not issues:
        data=ddl.rows(db,'SELECT ID,LAST_IDPAG FROM idpag_sequence ORDER BY ID LIMIT 2',())
        if len(data)>1 or any(row['ID']!=1 for row in data):issues.append('IDPAG_SEQUENCE_NOT_SINGLETON')
    state='REVIEW' if issues else ('ALREADY_PRESENT' if physical['checks'] else 'PENDING')
    body={'format':'PRISMA_IDPAG_SINGLETON_SCHEMA_PLAN_V1','schema':schema,
        'source_sha256':SOURCE_SHA256,'physical_sha256':ddl.digest(physical),
        'row_count':len(data),'counter_rows_sha256':ddl.digest(data),'state':state,
        'review_codes':sorted(set(issues)),'no_id_reserved':True}
    return {**body,'plan_sha256':ddl.digest(body)}


def apply(db,reviewed,*,writers_quiesced=False):
    if writers_quiesced is not True:raise Stop('ALL_IDPAG_WRITERS_MUST_BE_QUIESCED')
    from pymysql.constants.SERVER_STATUS import SERVER_STATUS_IN_TRANS
    if ddl.rows(db,'SELECT @@SESSION.autocommit AS a',())[0]['a']!=1 or db.server_status & SERVER_STATUS_IN_TRANS:
        raise Stop('IDPAG_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION')
    if ddl.rows(db,'SELECT GET_LOCK(%s,0) AS locked',(ALLOCATOR_LOCK,))[0]['locked']!=1:
        raise Stop('IDPAG_ALLOCATOR_LOCKED')
    try:
        current=plan(db)
        if current!=reviewed:raise Stop('IDPAG_SCHEMA_REVIEWED_PLAN_CHANGED')
        if current['state']=='REVIEW':raise Stop('IDPAG_SCHEMA_REVIEW_REQUIRED')
        if current['state']=='ALREADY_PRESENT':
            return {'applied':False,'no_id_reserved':True,'postflight':current}
        with db.cursor() as cur:cur.execute(canonical_alter())
        after=plan(db)
        if after['state']!='ALREADY_PRESENT' or after['counter_rows_sha256']!=current['counter_rows_sha256'] or \
           after['row_count']!=current['row_count']:
            raise Stop('IDPAG_SCHEMA_POSTFLIGHT_REVIEW_REQUIRED')
        return {'applied':True,'no_id_reserved':True,'postflight':after}
    finally:ddl.rows(db,'SELECT RELEASE_LOCK(%s) AS released',(ALLOCATOR_LOCK,))


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--mode',choices=('plan','apply'),required=True)
    parser.add_argument('--schema',required=True)
    parser.add_argument('--private-plan',type=Path,required=True)
    parser.add_argument('--confirm')
    args=parser.parse_args();db=None
    try:
        path=ddl.private_path(args.private_plan)
        if args.mode=='apply' and (args.confirm!='APPLY_REVIEWED_IDPAG_SINGLETON_CHECK' or
            os.getenv('PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED')!='YES'):
            raise Stop('IDPAG_SCHEMA_REVIEW_AND_QUIESCENCE_REQUIRED')
        db=ddl.connection(args.schema)
        if args.mode=='plan':
            result=plan(db)
            with os.fdopen(os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600),'w',encoding='utf8') as out:
                json.dump(result,out,indent=2);out.write('\n')
            print(json.dumps({'ok':result['state']!='REVIEW','state':result['state'],'no_id_reserved':True}))
            return 2 if result['state']=='REVIEW' else 0
        result=apply(db,json.loads(path.read_text()),writers_quiesced=True)
        print(json.dumps({'ok':True,'applied':result['applied'],'state':result['postflight']['state'],'no_id_reserved':True}))
        return 0
    except Exception:
        print(json.dumps({'ok':False,'code':'IDPAG_SINGLETON_SCHEMA_BLOCKED_REVIEW_REQUIRED'}),file=sys.stderr)
        return 2
    finally:
        if db is not None:db.close()
if __name__=='__main__':raise SystemExit(main())
