#!/usr/bin/env python3
"""Prepare/convert only GESTIO estat's legacy engine, preserving metadata and rows.

Plan reads only. Apply requires a reviewed private plan and all writers quiesced.
DDL implicitly commits; a failed postflight requires review, never reverse DDL.
"""
from __future__ import annotations
import argparse
import copy
import hashlib
import json
import os
from pathlib import Path
import re
import sys

import additive_schema_runner as ddl
import private_io

SOURCE=ddl.REPO/'gestio/database/migrations/2026_10_29_estat_transactional_engine.sql'
SOURCE_SHA256='45c9230695be59b5e6398ed94a6bd9df8099c74ebe3522c07d9cf245c23f56f8'
CONTRACT=Path(__file__).with_name('gestio_estat_engine_contract.json')
class Stop(RuntimeError):pass


def canonical_alter():
    raw=SOURCE.read_bytes()
    if hashlib.sha256(raw).hexdigest()!=SOURCE_SHA256:raise Stop('ESTAT_CANONICAL_SOURCE_CHANGED')
    sql=ddl.statements(raw.decode('utf8'))
    if sql!=['ALTER TABLE estat ENGINE=InnoDB']:raise Stop('ESTAT_ENGINE_OPERATION_UNVERIFIED')
    return sql[0]


def schema_issues(physical,triggers,inbound):
    if physical is None:return ['ESTAT_TABLE_MISSING_REVIEW_REQUIRED']
    expected=json.loads(CONTRACT.read_text())['expected']
    comparable=copy.deepcopy(physical)
    issues=[]
    if comparable['table']['ENGINE'] not in ('MyISAM','InnoDB'):issues.append('ESTAT_UNREVIEWED_ENGINE')
    comparable['table']['ENGINE']='InnoDB'
    if comparable!=expected:issues.append('ESTAT_PHYSICAL_SCHEMA_DIFF')
    if triggers:issues.append('ESTAT_UNREVIEWED_TRIGGERS')
    if inbound:issues.append('ESTAT_UNREVIEWED_INBOUND_FOREIGN_KEYS')
    return issues


def row_proof(db):
    """One aggregate hash, no per-person values/identifiers are returned or logged."""
    import pymysql
    h=hashlib.sha256();count=zero_dates=0
    with db.cursor(pymysql.cursors.SSDictCursor) as cur:
        cur.execute('SELECT * FROM estat ORDER BY ID')
        for row in cur:
            encoded=json.dumps(row,sort_keys=True,ensure_ascii=False,separators=(',',':'),default=str).encode('utf8')
            h.update(len(encoded).to_bytes(8,'big'));h.update(encoded)
            count+=1
            date_parts=str(row['DATA']).split('-')
            if len(date_parts)==3 and any(part and set(part)=={'0'} for part in date_parts):zero_dates+=1
    return {'row_count':count,'rows_sha256':h.hexdigest(),'zero_dates':zero_dates}


def extra_metadata(db):
    table=ddl.rows(db,'SELECT AUTO_INCREMENT,TABLE_COMMENT FROM information_schema.TABLES '
        "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat'",())
    columns=ddl.rows(db,'SELECT COLUMN_NAME,COLUMN_COMMENT FROM information_schema.COLUMNS '
        "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='estat' ORDER BY ORDINAL_POSITION",())
    return ddl.digest({'table':table,'column_comments':columns})


def plan(db,zero_date_policy='review'):
    canonical_alter()
    if zero_date_policy not in ('review','preserve-legacy'):raise Stop('ESTAT_ZERO_DATE_POLICY_UNREVIEWED')
    identity=ddl.target_identity(db);schema=identity['schema']
    if schema!='gestio_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):
        raise Stop('ESTAT_TARGET_SCHEMA_NOT_APPROVED')
    physical=ddl.catalog(db,'estat')
    triggers=ddl.rows(db,'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS '
        "WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='estat'",())
    inbound=ddl.rows(db,'SELECT CONSTRAINT_SCHEMA,TABLE_NAME,CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE '
        "WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME='estat'",())
    issues=schema_issues(physical,triggers,inbound)
    proof={'row_count':None,'rows_sha256':None,'zero_dates':None}
    extra=None
    if not issues:
        proof=row_proof(db);extra=extra_metadata(db)
        if proof['zero_dates'] and zero_date_policy!='preserve-legacy':issues.append('ESTAT_ZERO_DATES_NEED_EXPLICIT_PRESERVATION_POLICY')
    body={'format':'PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V2','schema':schema,'target_identity':identity,
        'source_sha256':SOURCE_SHA256,'contract_sha256':hashlib.sha256(CONTRACT.read_bytes()).hexdigest(),
        'physical_sha256':ddl.digest(physical),'preserved_metadata_sha256':extra,
        **proof,'zero_date_policy':zero_date_policy,
        'state':'REVIEW' if issues else ('ALREADY_PRESENT' if physical['table']['ENGINE']=='InnoDB' else 'PENDING'),
        'review_codes':sorted(set(issues)),'no_data_dml':True}
    return {**body,'plan_sha256':ddl.digest(body)}


def apply(db,reviewed,*,writers_quiesced=False):
    if writers_quiesced is not True:raise Stop('ALL_ESTAT_WRITERS_MUST_BE_QUIESCED')
    identity=ddl.reviewed_target_identity(db,reviewed,'PRISMA_GESTIO_ESTAT_ENGINE_PLAN_V2')
    schema=identity['schema']
    if schema!='gestio_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema):
        raise Stop('ESTAT_TARGET_SCHEMA_NOT_APPROVED')
    from pymysql.constants.SERVER_STATUS import SERVER_STATUS_IN_TRANS
    if ddl.rows(db,'SELECT @@SESSION.autocommit AS a',())[0]['a']!=1 or db.server_status & SERVER_STATUS_IN_TRANS:
        raise Stop('ESTAT_REQUIRES_DEDICATED_AUTOCOMMIT_SESSION')
    lock='prisma:gestio-estat-engine:'+hashlib.sha256(str(schema).encode()).hexdigest()[:24]
    if ddl.rows(db,'SELECT GET_LOCK(%s,0) AS locked',(lock,))[0]['locked']!=1:raise Stop('ESTAT_ENGINE_LOCKED')
    try:
        current=plan(db,reviewed.get('zero_date_policy','review'))
        if current!=reviewed:raise Stop('ESTAT_REVIEWED_PLAN_CHANGED')
        if current['state']=='REVIEW':raise Stop('ESTAT_SCHEMA_OR_DATA_REVIEW_REQUIRED')
        if current['state']=='ALREADY_PRESENT':return {'applied':False,'postflight':current}
        # External writers must already be quiesced. The table lock also closes
        # the fingerprint-to-DDL gap for clients that ignore the advisory lock.
        with db.cursor() as cur:cur.execute('LOCK TABLES estat WRITE')
        try:
            if ddl.digest(ddl.catalog(db,'estat'))!=current['physical_sha256'] or row_proof(db)!={k:current[k] for k in ('row_count','rows_sha256','zero_dates')} or extra_metadata(db)!=current['preserved_metadata_sha256']:
                raise Stop('ESTAT_CHANGED_BEFORE_DDL')
            with db.cursor() as cur:
                if current['zero_dates']:
                    cur.execute("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'")
                cur.execute(canonical_alter())
            after=plan(db,current['zero_date_policy'])
            if after['target_identity']!=identity or after['state']!='ALREADY_PRESENT' or any(after[k]!=current[k] for k in ('row_count','rows_sha256','preserved_metadata_sha256')):
                raise Stop('ESTAT_ENGINE_POSTFLIGHT_REVIEW_REQUIRED')
            return {'applied':True,'postflight':after}
        finally:
            with db.cursor() as cur:cur.execute('UNLOCK TABLES')
    finally:ddl.rows(db,'SELECT RELEASE_LOCK(%s) AS released',(lock,))


def connection(schema):
    import pymysql
    if schema!='gestio_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):raise Stop('ESTAT_TARGET_SCHEMA_NOT_APPROVED')
    sock=os.getenv('PRISMA_MIGRATION_DB_SOCKET')
    options={'database':schema,'charset':'utf8mb4','autocommit':True,'cursorclass':pymysql.cursors.DictCursor,'connect_timeout':8}
    if sock:
        if not schema.startswith('migration_lab_'):raise Stop('SOCKET_FOR_LAB_ONLY')
        options.update(unix_socket=sock,user='root')
    else:
        for field,env in [('host','HOST'),('user','USER'),('password','PASSWORD')]:
            value=os.getenv('PRISMA_MIGRATION_DB_'+env)
            if not value:raise Stop('MISSING_PRIVATE_DB_CREDENTIALS')
            options[field]=value
        options['port']=int(os.getenv('PRISMA_MIGRATION_DB_PORT','3306'))
    db=pymysql.connect(**options)
    with db.cursor() as cur:cur.execute("SET SESSION time_zone='+00:00'")
    return db


def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--mode',choices=('plan','apply'),required=True);p.add_argument('--schema',required=True)
    p.add_argument('--private-plan',type=Path,required=True);p.add_argument('--confirm')
    p.add_argument('--zero-date-policy',choices=('review','preserve-legacy'),default='review')
    a=p.parse_args();db=None
    try:
        path=private_io.outside(a.private_plan)
        if a.mode=='apply' and (a.confirm!='APPLY_REVIEWED_ESTAT_ENGINE' or os.getenv('PRISMA_MIGRATION_ESTAT_WRITERS_QUIESCED')!='YES' or os.getenv('PRISMA_MIGRATION_DDL_APPROVED')!='YES'):
            raise Stop('ESTAT_DDL_REVIEW_AND_QUIESCENCE_REQUIRED')
        db=connection(a.schema)
        if a.mode=='plan':
            result=plan(db,a.zero_date_policy);private_io.write(path,json.dumps(result,indent=2)+'\n')
            print(json.dumps({'ok':result['state']!='REVIEW','state':result['state'],'rows':result['row_count'],'no_data_dml':True}));return 2 if result['state']=='REVIEW' else 0
        result=apply(db,json.loads(path.read_text()),writers_quiesced=True)
        print(json.dumps({'ok':True,'applied':result['applied'],'state':result['postflight']['state'],'no_data_dml':True}));return 0
    except Exception:
        print(json.dumps({'ok':False,'code':'ESTAT_ENGINE_BLOCKED_REVIEW_REQUIRED'}),file=sys.stderr);return 2
    finally:
        if db is not None:db.close()
if __name__=='__main__':raise SystemExit(main())
