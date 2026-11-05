#!/usr/bin/env python3
"""Plan/reconcile the existing WEB IDPAG high-water mark after historical imports.

No ID is reserved, no enrollment/group is changed and no allocator is activated.
The write is the exact monotonic INSERT from the existing canonical migration,
under the same named lock used by WEB and INTRANET PHP allocators. All writers,
including uncoordinated legacy writers/import jobs, must be quiesced first.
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
from idpag_allocator_contract import ALLOCATOR_LOCK

SOURCE=ddl.REPO/'web/database/migrations/2026_10_14_idpag_sequence.sql'
SOURCE_SHA256='a75af80d4ce14f0fab54ae480bcbc085721792b450059534efc25f56886d29f0'
PHP_INT_MAX=(1 << 63)-1
class Stop(RuntimeError):pass


def canonical_insert():
    raw=SOURCE.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=SOURCE_SHA256:raise Stop('CANONICAL_IDPAG_SOURCE_CHANGED')
    active='\n'.join(line for line in raw.decode('utf8').splitlines() if not line.lstrip().startswith('--'))
    found=re.findall(r'(?ms)^INSERT INTO idpag_sequence\b.*?;',active)
    if len(found)!=1 or 'LAST_INSERT_ID' in found[0] or re.search(r'LAST_IDPAG\s*\+\s*1',found[0]):
        raise Stop('CANONICAL_IDPAG_OPERATION_UNVERIFIED')
    return found[0]


def _type(value):return re.sub(r'\(\d+\)','',value.lower())


def inspect_sequence(db):
    physical=ddl.catalog(db,'idpag_sequence')
    issues=[];counter=None
    if physical is None:
        return None,None,['IDPAG_SEQUENCE_MISSING_APPLY_CANONICAL_DDL_SEPARATELY']
    columns=ddl.column_map(physical)
    if physical['table']['ENGINE']!='InnoDB' or set(columns)!={'ID','LAST_IDPAG'}:
        issues.append('IDPAG_SEQUENCE_SCHEMA_DIFF')
    for name,wanted in (('ID','tinyint unsigned'),('LAST_IDPAG','bigint unsigned')):
        col=columns.get(name,{})
        if _type(col.get('COLUMN_TYPE',''))!=wanted or col.get('IS_NULLABLE')!='NO' or col.get('EXTRA')!='':
            issues.append('IDPAG_SEQUENCE_COLUMN_DIFF:'+name)
    primary=[r for r in physical['indexes'] if r['INDEX_NAME']=='PRIMARY']
    if len(primary)!=1 or primary[0]['COLUMN_NAME']!='ID' or primary[0]['NON_UNIQUE']!=0:
        issues.append('IDPAG_SEQUENCE_PRIMARY_DIFF')
    checks=[r for r in physical['checks'] if r['CONSTRAINT_NAME']=='chk_idpag_sequence_singleton']
    if len(checks)!=1 or checks[0]['ENFORCED']!='YES' or \
       re.sub(r'[\s`()]+','',checks[0]['CHECK_CLAUSE']).lower()!='id=1':
        issues.append('IDPAG_SEQUENCE_SINGLETON_CHECK_DIFF')
    triggers=ddl.rows(db,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
                        "WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='idpag_sequence'",())
    if triggers:issues.append('IDPAG_SEQUENCE_UNREVIEWED_TRIGGERS')
    if issues:return physical,None,issues
    rows=ddl.rows(db,'SELECT ID,LAST_IDPAG FROM idpag_sequence ORDER BY ID LIMIT 2',())
    if len(rows)>1 or (rows and rows[0]['ID']!=1):issues.append('IDPAG_SEQUENCE_NOT_SINGLETON')
    elif rows:counter=int(rows[0]['LAST_IDPAG'])
    return physical,counter,issues


def plan(db):
    canonical_insert()
    identity=ddl.target_identity(db);schema=identity['schema']
    if schema!='web_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):
        raise Stop('IDPAG_TARGET_SCHEMA_NOT_APPROVED')
    physical,counter,issues=inspect_sequence(db)
    counts={};maximums={};sources={}
    for table in ('inscripcions','respGrups'):
        catalog=ddl.catalog(db,table);sources[table]=ddl.digest(catalog)
        columns=ddl.column_map(catalog) if catalog else {}
        if not re.fullmatch(r'(?:tinyint|smallint|mediumint|int|bigint)(?: unsigned)?',_type(columns.get('IDPAG',{}).get('COLUMN_TYPE',''))):
            issues.append('IDPAG_SOURCE_SCHEMA_DIFF:'+table);continue
        row=ddl.rows(db,'SELECT COUNT(*) AS row_count,COALESCE(MAX(IDPAG),0) AS max_idpag,'
            'COALESCE(SUM(IDPAG<0),0) AS negative_idpags FROM '+ddl.ident(table),())[0]
        counts[table]=int(row['row_count']);maximums[table]=int(row['max_idpag'])
        if int(row['negative_idpags']):issues.append('IDPAG_NEGATIVE_SOURCE_VALUES:'+table)
    required=max([0,*maximums.values()]);target=max(counter or 0,required)
    if target>=PHP_INT_MAX:issues.append('IDPAG_ALLOCATOR_CAPACITY_REVIEW')
    state='REVIEW' if issues else ('PENDING' if counter is None or counter<required else 'ALREADY_AHEAD')
    body={'format':'PRISMA_IDPAG_HIGHWATER_PLAN_V2','schema':schema,'target_identity':identity,'canonical_source_sha256':SOURCE_SHA256,
          'row_counts':counts,'source_max_idpag':maximums,'sequence_current':counter,
          'minimum_highwater':required,'target_highwater':target,'state':state,
          'review_codes':sorted(set(issues)),'source_schema_sha256':sources,
          'sequence_schema_sha256':ddl.digest(physical),'no_id_reserved':True}
    return {**body,'plan_sha256':ddl.digest(body)}


def apply(db,reviewed,*,writers_quiesced=False):
    if writers_quiesced is not True:raise Stop('ALL_IDPAG_WRITERS_MUST_BE_QUIESCED')
    identity=ddl.reviewed_target_identity(db,reviewed,'PRISMA_IDPAG_HIGHWATER_PLAN_V2')
    if identity['schema']!='web_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',identity['schema']):
        raise Stop('IDPAG_TARGET_SCHEMA_NOT_APPROVED')
    from pymysql.constants.SERVER_STATUS import SERVER_STATUS_IN_TRANS
    session=ddl.rows(db,'SELECT @@SESSION.autocommit AS autocommit',())[0]
    if session['autocommit']!=1 or db.server_status & SERVER_STATUS_IN_TRANS:
        raise Stop('IDPAG_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION')
    if ddl.rows(db,'SELECT GET_LOCK(%s,0) AS locked',(ALLOCATOR_LOCK,))[0]['locked']!=1:
        raise Stop('IDPAG_ALLOCATOR_LOCKED')
    try:
        current=plan(db)
        if current!=reviewed:raise Stop('IDPAG_REVIEWED_PLAN_CHANGED')
        if current['state']=='REVIEW':raise Stop('IDPAG_HIGHWATER_REVIEW_REQUIRED')
        if current['state']=='ALREADY_AHEAD':
            return {'updated':False,'no_id_reserved':True,'postflight':current}
        with db.cursor() as cur:cur.execute(canonical_insert())
        after=plan(db)
        if after['target_identity']!=identity or after['state']!='ALREADY_AHEAD' or after['sequence_current']!=current['target_highwater'] or \
           after['row_counts']!=current['row_counts'] or after['source_max_idpag']!=current['source_max_idpag']:
            raise Stop('IDPAG_POSTFLIGHT_REVIEW_REQUIRED')
        return {'updated':True,'no_id_reserved':True,'postflight':after}
    finally:ddl.rows(db,'SELECT RELEASE_LOCK(%s) AS released',(ALLOCATOR_LOCK,))


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--mode',choices=('plan','apply'),required=True)
    p.add_argument('--schema',required=True);p.add_argument('--private-plan',type=Path,required=True)
    p.add_argument('--confirm');a=p.parse_args();db=None
    try:
        if a.schema!='web_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',a.schema):raise Stop('IDPAG_TARGET_SCHEMA_NOT_APPROVED')
        path=ddl.private_path(a.private_plan)
        if a.mode=='apply' and (a.confirm!='APPLY_REVIEWED_IDPAG_HIGHWATER' or os.getenv('PRISMA_MIGRATION_IDPAG_WRITERS_QUIESCED')!='YES'):
            raise Stop('IDPAG_REVIEW_AND_QUIESCENCE_REQUIRED')
        db=ddl.connection(a.schema)
        if a.mode=='plan':
            result=plan(db)
            flags=os.O_WRONLY|os.O_CREAT|os.O_EXCL
            with os.fdopen(os.open(path,flags,0o600),'w',encoding='utf8') as out:json.dump(result,out,indent=2);out.write('\n')
            print(json.dumps({'ok':result['state']!='REVIEW','state':result['state'],
                'no_id_reserved':True}));return 2 if result['state']=='REVIEW' else 0
        result=apply(db,json.loads(path.read_text()),writers_quiesced=True)
        print(json.dumps({'ok':True,'updated':result['updated'],'state':result['postflight']['state'],
                          'no_id_reserved':True}));return 0
    except Exception:
        print(json.dumps({'ok':False,'code':'IDPAG_HIGHWATER_BLOCKED_REVIEW_REQUIRED'}),file=sys.stderr);return 2
    finally:
        if db is not None:db.close()
if __name__=='__main__':raise SystemExit(main())
