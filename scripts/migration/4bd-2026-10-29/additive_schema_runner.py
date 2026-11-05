#!/usr/bin/env python3
"""Plan/apply additive WEB/INTRA DDL from pinned canonical SQL; never edit a ledger.

Existing objects must match the reference contract in full. Partial or divergent
objects are REVIEW, not silently repaired. MySQL DDL implicitly commits.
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
from nonfiscal_batch_runner import decode_sql, Stop as ScalarStop

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
CONTRACT=HERE/'web_schema_contract.json'
IDENT=re.compile(r'^[A-Za-z_][A-Za-z0-9_]{0,63}$')
SERVER_UUID=re.compile(r'[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}\Z')
PLAN_FORMAT='PRISMA_ADDITIVE_SCHEMA_PLAN_V2'
REQUEST_LEDGER_SOURCE='web/database/schema-candidates/uc125_subscription_request_ledger_mysql8_candidate.sql'
REQUEST_LEDGER_SOURCE_SHA256='8e9cb4b506d04cdb32d78731641cc3fbbacb706d76c5332aa5f10ffed6531a42'
REQUEST_LEDGER_SELECTOR='UC125_REQUEST_LEDGER_V1'
REQUEST_LEDGER_PREREQUISITE='UC125_EXISTING_MAILING_V1'
GROUP_CONTACT_SOURCE='web/database/migrations/2026_11_03_uc118_group_contact_document.sql'
GROUP_CONTACT_SOURCE_SHA256='1a32711e2498fc53eecd72907c3585de9039f2fafb0638457fb4ab08e8562774'
GROUP_CONTACT_SELECTOR='UC118_GROUP_CONTACT_DOCUMENT_V1'
class Stop(RuntimeError):pass

def digest(value):
    return hashlib.sha256(json.dumps(value,sort_keys=True,separators=(',',':'),ensure_ascii=False).encode()).hexdigest()

def target_identity(db):
    """Bind a plan to the actual MySQL server and schema, never credentials."""
    observed=rows(db,'SELECT DATABASE() AS schema_name, @@server_uuid AS server_uuid',())
    if not isinstance(observed,(list,tuple)) or len(observed)!=1 or \
            not isinstance(observed[0],dict) or set(observed[0])!={'schema_name','server_uuid'}:
        raise Stop('TARGET_SERVER_IDENTITY_UNAVAILABLE')
    schema=observed[0]['schema_name'];server_uuid=observed[0]['server_uuid']
    if not isinstance(schema,str) or IDENT.fullmatch(schema) is None or \
            not isinstance(server_uuid,str) or SERVER_UUID.fullmatch(server_uuid) is None:
        raise Stop('TARGET_SERVER_IDENTITY_UNAVAILABLE')
    return {'schema':schema,'server_uuid':server_uuid.lower()}

def reviewed_target_identity(db,reviewed,expected_format):
    """Reject unbound historical plans or another endpoint before taking locks."""
    if not isinstance(reviewed,dict) or reviewed.get('format')!=expected_format:
        raise Stop('REVIEWED_TARGET_PLAN_REQUIRES_REPLAN')
    expected=reviewed.get('target_identity')
    if not isinstance(expected,dict) or set(expected)!={'schema','server_uuid'} or \
            not isinstance(expected['schema'],str) or IDENT.fullmatch(expected['schema']) is None or \
            expected['schema']!=reviewed.get('schema') or \
            not isinstance(expected['server_uuid'],str) or SERVER_UUID.fullmatch(expected['server_uuid']) is None or \
            expected['server_uuid']!=expected['server_uuid'].lower():
        raise Stop('REVIEWED_TARGET_PLAN_REQUIRES_REPLAN')
    current=target_identity(db)
    if current!=expected:raise Stop('REVIEWED_TARGET_SERVER_IDENTITY_CHANGED')
    return current

def ident(value):
    if not IDENT.fullmatch(value):raise Stop('INVALID_IDENTIFIER')
    return '`'+value+'`'

def statements(sql):
    """Restricted SQL tokenizer: quotes, escaped/doubled quotes, comments."""
    result=[];part=[];quote=None;i=0;delimiter=';'
    while i<len(sql):
        c=sql[i]
        command=re.match(r'DELIMITER[ \t]+(\$\$|;)[ \t]*(?:\r?\n|$)',sql[i:],re.I) if not quote and not ''.join(part).strip() else None
        if command:
            delimiter=command[1];i+=len(command[0]);continue
        if quote:
            part.append(c)
            if c=='\\' and i+1<len(sql):i+=1;part.append(sql[i])
            elif c==quote:
                if i+1<len(sql) and sql[i+1]==quote:i+=1;part.append(sql[i])
                else:quote=None
        elif c in "'\"`":quote=c;part.append(c)
        elif sql[i:i+2]=='--' and (i+2==len(sql) or sql[i+2].isspace()):
            end=sql.find('\n',i);i=len(sql) if end<0 else end;part.append(' ')
        elif sql[i:i+2]=='/*':
            end=sql.find('*/',i+2)
            if end<0 or sql[i:i+3]=='/*!':raise Stop('UNSUPPORTED_SQL_COMMENT')
            i=end+1;part.append(' ')
        elif sql.startswith(delimiter,i):
            text=''.join(part).strip()
            if text:result.append(text)
            part=[];i+=len(delimiter)-1
        else:part.append(c)
        i+=1
    if quote or ''.join(part).strip():raise Stop('UNTERMINATED_SQL')
    for text in result:
        if re.match(r'(?:DROP|TRUNCATE|DELETE|INSERT|UPDATE|REPLACE|GRANT|USE|DELIMITER)\b',text,re.I):
            raise Stop('NON_ADDITIVE_STATEMENT_REFUSED')
    return result

def rows(db,query,args):
    with db.cursor() as cur:cur.execute(query,args);return list(cur.fetchall())

def catalog(db,table):
    args=(table,)
    tables=rows(db,'SELECT ENGINE,TABLE_COLLATION,CREATE_OPTIONS FROM information_schema.TABLES '
                'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',args)
    if not tables:return None
    columns=rows(db,'SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,CHARACTER_SET_NAME,'
        'COLLATION_NAME,GENERATION_EXPRESSION FROM information_schema.COLUMNS '
        'WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s ORDER BY ORDINAL_POSITION',args)
    indexes=rows(db,'SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,COLLATION,SUB_PART,INDEX_TYPE,'
        'IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() '
        'AND TABLE_NAME=%s ORDER BY INDEX_NAME,SEQ_IN_INDEX',args)
    fks=rows(db,"SELECT k.CONSTRAINT_NAME,k.ORDINAL_POSITION,k.COLUMN_NAME,"
        "IF(k.REFERENCED_TABLE_SCHEMA=DATABASE(),'$SELF',k.REFERENCED_TABLE_SCHEMA) AS REFERENCED_SCHEMA,"
        'k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE '
        'FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r '
        'ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME '
        'AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=%s '
        'ORDER BY k.CONSTRAINT_NAME,k.ORDINAL_POSITION',args)
    checks=rows(db,"SELECT t.CONSTRAINT_NAME,c.CHECK_CLAUSE,t.ENFORCED FROM information_schema.TABLE_CONSTRAINTS t "
        'JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA '
        "AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.TABLE_SCHEMA=DATABASE() AND t.TABLE_NAME=%s "
        "AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.CONSTRAINT_NAME",args)
    return {'table':tables[0],'columns':columns,'indexes':indexes,'foreign_keys':fks,'checks':checks}

def source_sql(operation):
    path=REPO/operation['source']
    if hashlib.sha256(path.read_bytes()).hexdigest()!=operation['source_sha256']:
        raise Stop('CANONICAL_SOURCE_CHANGED')
    raw=re.sub(r'(?m)^USE `(?:web_dev|intra_dev|gestio_dev)`;[ \t]*$', '',path.read_text())
    sql=statements(raw)
    selector=operation.get('source_literal_selector')
    if selector==GROUP_CONTACT_SELECTOR:
        return group_contact_source_sql(operation,sql)
    if selector is not None:
        # The reviewed upstream candidate is the single DDL source. Select its
        # one CREATE literal; never execute its SET/PREPARE/EXECUTE wrapper.
        if selector!=REQUEST_LEDGER_SELECTOR or operation['source']!=REQUEST_LEDGER_SOURCE or \
                operation['source_sha256']!=REQUEST_LEDGER_SOURCE_SHA256 or \
                operation['kind']!='CREATE' or operation['table']!='subscriptors' or \
                operation.get('id')!='create:subscriptors' or \
                operation.get('prerequisite')!=REQUEST_LEDGER_PREREQUISITE or \
                operation.get('requires_dba_review')is not True or \
                operation.get('new_empty_model')is not True or \
                operation.get('historical_data_write_allowed')is not False:
            raise Stop('UNAPPROVED_CREATE_LITERAL_SELECTOR')
        choices=[text for text in sql if text.startswith('SET @uc125_request_ledger_candidate_ddl = CASE')]
        if len(choices)!=1:raise Stop('REQUEST_LEDGER_CANDIDATE_SELECTOR_CHANGED')
        literals=re.findall(r"\bTHEN\s+('(?:[^'\\]|\\.|'')*')\s+ELSE\b",choices[0],re.S)
        if len(literals)!=1:raise Stop('REQUEST_LEDGER_CREATE_LITERAL_AMBIGUOUS')
        try:literal=decode_sql(literals[0])
        except ScalarStop:raise Stop('REQUEST_LEDGER_CREATE_LITERAL_INVALID') from None
        if not isinstance(literal,str) or not re.match(r'^CREATE TABLE `subscriptors`\s*\(',literal):
            raise Stop('REQUEST_LEDGER_CREATE_LITERAL_INVALID')
        sql=statements(literal+';')
    if operation.get('select_alter_table'):
        sql=[s for s in sql if re.match(r'^ALTER TABLE `?'+re.escape(operation['table'])+r'`?\s',s,re.I)]
        if len(sql)!=1:raise Stop('CANONICAL_ALTER_AMBIGUOUS')
    if operation['kind'] in ('CREATE','TRIGGER'):
        pattern=r'^CREATE TABLE (?:IF NOT EXISTS )?`?'+re.escape(operation['table'])+r'`?\s*\('
        if operation['kind']=='TRIGGER':pattern=r'^CREATE TRIGGER `?'+re.escape(operation['object_name'])+r'`?\s'
        sql=[s for s in sql if re.match(pattern,s,re.I)]
        if len(sql)!=1:raise Stop('CANONICAL_CREATE_AMBIGUOUS')
    return sql

def group_contact_operation(expected):
    """One canonical atomic ALTER: widen DNI and add two nullable declarations."""
    return {'id':'alter:uc118_group_contact_document','kind':'ALTER','table':'respGrups',
            'source':GROUP_CONTACT_SOURCE,'source_sha256':GROUP_CONTACT_SOURCE_SHA256,
            'source_literal_selector':GROUP_CONTACT_SELECTOR,'dni_guard':True,
            'requires_dba_review':True,'historical_data_write_allowed':False,
            'inherit_column_collation':[],'expected':expected}


def group_contact_source_sql(operation,sql):
    """Select only reviewed metadata and CONCAT; never run the source wrapper.

    The canonical wrapper accepts the hosting's real WEB names. The existing
    runner has its own strict WEB/LAB identity gate. Selecting its expression
    preserves the exact canonical ALTER without weakening either schema gate
    or executing SET/PREPARE/EXECUTE from an uploaded SQL wrapper.
    """
    if operation.get('source')!=GROUP_CONTACT_SOURCE or \
            operation.get('source_sha256')!=GROUP_CONTACT_SOURCE_SHA256 or \
            operation.get('id')!='alter:uc118_group_contact_document' or \
            operation.get('kind')!='ALTER' or operation.get('table')!='respGrups' or \
            operation.get('dni_guard') is not True or \
            operation.get('requires_dba_review') is not True or \
            operation.get('historical_data_write_allowed') is not False:
        raise Stop('UNAPPROVED_GROUP_CONTACT_SELECTOR')
    metadata=[text for text in sql if text.startswith("SELECT MAX(CASE WHEN COLUMN_NAME='DNI'")
              and 'INTO @uc118_contact_dni_type,' in text
              and "TABLE_NAME='respGrups'" in text]
    choices=[text for text in sql if text.startswith('SET @uc118_contact_ddl = CASE')]
    if len(metadata)!=1 or len(choices)!=1:
        raise Stop('GROUP_CONTACT_CANONICAL_SELECTOR_CHANGED')
    expressions=re.findall(r"\bTHEN\s+(CONCAT\(.*?\))\s+ELSE\s+'UC118_CONTACT_SCHEMA_MIGRATION_ABORTED_RUN_PREFLIGHT'",
                           choices[0],re.S)
    if len(expressions)!=1:
        raise Stop('GROUP_CONTACT_CANONICAL_ALTER_AMBIGUOUS')
    return [metadata[0],'SELECT '+expressions[0]+' AS prisma_group_contact_ddl']


def execution_sql(db,operation,actual):
    """Return executable DDL through the same runner and reviewed source pins."""
    source=source_sql(operation)
    if operation.get('source_literal_selector')!=GROUP_CONTACT_SELECTOR:
        return source
    if state(operation,actual)!='PENDING':
        raise Stop('GROUP_CONTACT_EXECUTION_REQUIRES_QUALIFIED_PENDING_STATE')
    mode=rows(db,'SELECT @@SESSION.sql_mode AS sql_mode',())
    if len(mode)!=1 or not isinstance(mode[0].get('sql_mode'),str) or \
            'NO_BACKSLASH_ESCAPES' in mode[0]['sql_mode'].split(','):
        raise Stop('GROUP_CONTACT_SQL_MODE_REQUIRES_REVIEW')
    if rows(db,source[0],()):raise Stop('GROUP_CONTACT_METADATA_QUERY_RETURNED_ROWS')
    generated=rows(db,source[1],())
    if len(generated)!=1 or set(generated[0])!={'prisma_group_contact_ddl'}:
        raise Stop('GROUP_CONTACT_CANONICAL_ALTER_MISSING')
    sql=generated[0]['prisma_group_contact_ddl']
    if not isinstance(sql,str) or not sql.startswith('ALTER TABLE `respGrups` MODIFY COLUMN `DNI` VARCHAR('):
        raise Stop('GROUP_CONTACT_CANONICAL_ALTER_INVALID')
    result=statements(sql+';')
    if len(result)!=1 or physical(db,operation)!=actual:
        raise Stop('GROUP_CONTACT_METADATA_CHANGED_BEFORE_ALTER')
    return result


def group_contact_preserved(operation,before,after):
    """The ALTER may only widen DNI and add the two declared NULL columns."""
    if before is None or after is None:return False
    for key in ('table','indexes','foreign_keys','checks','uc118_dni_comment','uc118_dni_foreign_keys'):
        if before.get(key)!=after.get(key):return False
    added={'TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT'}
    previous=copy.deepcopy(before['columns'])
    current=[column for column in after['columns'] if column['COLUMN_NAME'] not in added]
    old_dni=next((column for column in previous if column['COLUMN_NAME']=='DNI'),None)
    if old_dni is None:return False
    width=re.fullmatch(r'varchar\(([1-9][0-9]*)\)',old_dni.get('COLUMN_TYPE',''))
    if width is None:return False
    old_dni['COLUMN_TYPE']='varchar('+str(max(30,int(width[1])))+')'
    return current==previous


def request_ledger_operation(expected):
    """A new empty request ledger, never recovered original/history evidence."""
    return {'id':'create:subscriptors','kind':'CREATE','table':'subscriptors',
            'source':REQUEST_LEDGER_SOURCE,'source_sha256':REQUEST_LEDGER_SOURCE_SHA256,
            'source_literal_selector':REQUEST_LEDGER_SELECTOR,
            'prerequisite':REQUEST_LEDGER_PREREQUISITE,
            'new_empty_model':True,'historical_data_write_allowed':False,
            'requires_dba_review':True,'expected':expected,
            'inherits_database_collation':False}

def prerequisite_state(db,operation):
    """Qualify the candidate's existing-mailing precondition, without row data."""
    requirement=operation.get('prerequisite')
    if requirement is None:return None
    if requirement!=REQUEST_LEDGER_PREREQUISITE or \
            operation.get('source_literal_selector')!=REQUEST_LEDGER_SELECTOR or \
            operation.get('id')!='create:subscriptors':
        raise Stop('UNAPPROVED_SCHEMA_PREREQUISITE')
    table=rows(db,"SELECT TABLE_TYPE FROM information_schema.TABLES "
                  "WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s",('mailing',))
    column=rows(db,"SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,IS_NULLABLE,EXTRA "
                   "FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() "
                   "AND TABLE_NAME=%s AND COLUMN_NAME=%s",('mailing','mail'))
    qualified=(len(table)==1 and table[0].get('TABLE_TYPE')=='BASE TABLE' and len(column)==1)
    if qualified:
        value=column[0];capacity=value.get('CHARACTER_MAXIMUM_LENGTH')
        qualified=(value.get('DATA_TYPE')=='varchar' and type(capacity)is int and capacity>=100
                   and value.get('IS_NULLABLE')=='NO' and value.get('EXTRA')=='')
    # A table with extra triggers is not the empty-model CREATE we reviewed.
    # No trigger body, subscriber row or mailbox value is returned.
    mailing_compatible=bool(qualified)
    triggers=rows(db,"SELECT TRIGGER_NAME FROM information_schema.TRIGGERS "
                    "WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=%s",
                    (operation['table'],))
    if triggers:qualified=False
    return {'contract':requirement,'state':'SATISFIED' if qualified else 'REVIEW',
            'mailing_base_and_mail_column_compatible':mailing_compatible,
            'observed_target_trigger_count':len(triggers),
            'target_trigger_visibility_certified':False,
            'does_not_validate_consent_or_existing_rows':True}

def load_contract(domain='web',include_optional=False):
    if domain not in ('web','intra'):raise Stop('UNKNOWN_SCHEMA_DOMAIN')
    contract=json.loads((HERE/(domain+'_schema_contract.json')).read_text())
    if contract.get('format')!='PRISMA_ADDITIVE_SCHEMA_CONTRACT_V1' or contract.get('domain')!=domain:raise Stop('INVALID_SCHEMA_CONTRACT')
    for op in contract['operations']:source_sql(op)
    if not include_optional:
        contract={**contract,'operations':[op for op in contract['operations'] if not op.get('optional_phase')]}
    return contract

def column_map(value):return {c['COLUMN_NAME']:c for c in value['columns']}

def state(operation,actual):
    if operation['kind']=='TRIGGER':
        if actual is None:return 'PENDING'
        return 'ALREADY_PRESENT' if actual==operation['expected'] else 'REVIEW'
    if operation['kind']=='CREATE':
        if actual is None:return 'PENDING'
        return 'ALREADY_PRESENT' if actual==operation['expected'] else 'REVIEW'
    if actual is None:return 'REVIEW'
    expected=copy.deepcopy(operation['expected']);columns=column_map(actual)
    for col in expected['columns']:
        if col['COLUMN_NAME'] in operation.get('inherit_column_collation',[]):
            col['COLLATION_NAME']=actual['table']['TABLE_COLLATION']
            col['CHARACTER_SET_NAME']=actual['table']['TABLE_COLLATION'].split('_',1)[0]
    if operation.get('source_literal_selector')==GROUP_CONTACT_SELECTOR:
        if not isinstance(actual.get('uc118_dni_comment'),str) or not isinstance(actual.get('uc118_dni_foreign_keys'),list):return 'REVIEW'
        dni=columns.get('DNI',{})
        if not all(isinstance(dni.get(k),str) and IDENT.fullmatch(dni[k]) for k in ('CHARACTER_SET_NAME','COLLATION_NAME')) or dni.get('GENERATION_EXPRESSION')!='':return 'REVIEW'
    if operation.get('dni_guard'):
        dni=columns.get('DNI',{})
        if actual['table']['ENGINE']!='InnoDB' or not re.fullmatch(r'varchar\([1-9][0-9]*\)',dni.get('COLUMN_TYPE','')) \
           or dni.get('IS_NULLABLE')!='NO' or dni.get('EXTRA')!='':return 'REVIEW'
    kinds=(('columns','COLUMN_NAME'),('indexes','INDEX_NAME'),('checks','CONSTRAINT_NAME'))
    present=[]
    for kind,key in kinds:
        for wanted in expected[kind]:
            found=[item for item in actual[kind] if item[key]==wanted[key] and
                   (kind!='indexes' or item['SEQ_IN_INDEX']==wanted['SEQ_IN_INDEX'])]
            if found and found!=[wanted]:return 'REVIEW'
            present.append(bool(found))
        # A same-named index with extra/missing parts must not pass subset checks.
        if kind=='indexes':
            for name in {x[key] for x in expected[kind]}:
                found=[x for x in actual[kind] if x[key]==name]
                wanted=[x for x in expected[kind] if x[key]==name]
                if found and found!=wanted:return 'REVIEW'
                if not found:
                    # An equivalent existing index under another name needs DBA
                    # review; do not add a duplicate or pretend the named contract
                    # has been satisfied. Covering indexes may have extra suffixes.
                    shape=('COLUMN_NAME','COLLATION','SUB_PART','INDEX_TYPE','EXPRESSION')
                    expected_parts=[tuple(part.get(k) for k in shape) for part in wanted]
                    for alias in {x[key] for x in actual[kind] if x[key]!=name}:
                        parts=sorted((x for x in actual[kind] if x[key]==alias),key=lambda x:x['SEQ_IN_INDEX'])
                        if [tuple(part.get(k) for k in shape) for part in parts[:len(wanted)]]==expected_parts:
                            return 'REVIEW'
    if present and all(present):
        if operation.get('dni_guard') and int(columns['DNI']['COLUMN_TYPE'][8:-1])<30:return 'REVIEW'
        return 'ALREADY_PRESENT'
    if any(present):return 'REVIEW'
    if operation.get('source_literal_selector')==GROUP_CONTACT_SELECTOR and actual['uc118_dni_foreign_keys']:
        # Do not remove/recreate foreign keys to force a referenced DNI ALTER.
        return 'REVIEW'
    return 'PENDING'

def physical(db,op):
    if op['kind']!='TRIGGER':
        actual=catalog(db,op['table'])
        if actual is not None and op.get('source_literal_selector')==GROUP_CONTACT_SELECTOR:
            comments=rows(db,'SELECT COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND COLUMN_NAME=%s',('respGrups','DNI'))
            actual['uc118_dni_comment']=comments[0]['COLUMN_COMMENT'] if len(comments)==1 else None
            actual['uc118_dni_foreign_keys']=rows(db,"SELECT TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION,COLUMN_NAME,REFERENCED_TABLE_SCHEMA,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_NAME IS NOT NULL AND ((TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND COLUMN_NAME=%s) OR (REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=%s AND REFERENCED_COLUMN_NAME=%s)) ORDER BY TABLE_SCHEMA,TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION",('respGrups','DNI','respGrups','DNI'))
        return actual
    data=rows(db,'SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,ACTION_TIMING,EVENT_MANIPULATION,'
        'ACTION_STATEMENT,SQL_MODE,CHARACTER_SET_CLIENT,COLLATION_CONNECTION '
        'FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=%s',(op['object_name'],))
    return data[0] if data else None

def object_key(op):return op['id'] if op['kind']=='TRIGGER' else op['table']

def constraint_owners(db):
    # MySQL FK and CHECK names each have a schema-wide namespace. PRIMARY and
    # UNIQUE/index names have table-local namespaces and must not be mixed in.
    return {(r['CONSTRAINT_TYPE'],r['CONSTRAINT_NAME'].casefold()):r['TABLE_NAME']
            for r in rows(db,"SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE "
                "FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() "
                "AND CONSTRAINT_TYPE IN ('FOREIGN KEY','CHECK')",())}

def constraint_collisions(operation,owners):
    expected=operation.get('expected',{})
    names={(kind,c['CONSTRAINT_NAME']) for kind,key in (('FOREIGN KEY','foreign_keys'),('CHECK','checks'))
           for c in expected.get(key,[])}
    return [{'type':kind,'name':name,'existing_table':owners[(kind,name.casefold())]}
            for kind,name in sorted(names)
            if (kind,name.casefold()) in owners and owners[(kind,name.casefold())]!=operation['table']]

def plan(db,contract):
    identity=target_identity(db);schema=identity['schema']
    if schema!=contract['domain']+'_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):
        raise Stop('TARGET_SCHEMA_NOT_APPROVED')
    environment=rows(db,'SELECT @@character_set_database AS charset,@@collation_database AS collation,@@SESSION.sql_mode AS sql_mode,@@character_set_client AS client_charset,@@collation_connection AS connection_collation',())[0]
    owners=constraint_owners(db)
    result=[]
    for op in contract['operations']:
        actual=physical(db,op)
        status=state(op,actual)
        prerequisite=prerequisite_state(db,op)
        if prerequisite is not None and prerequisite['state']!='SATISFIED':status='REVIEW'
        collisions=constraint_collisions(op,owners)
        if collisions:status='REVIEW'
        if status=='PENDING' and op.get('source_literal_selector')==GROUP_CONTACT_SELECTOR and 'NO_BACKSLASH_ESCAPES' in environment['sql_mode'].split(','):status='REVIEW'
        if status=='PENDING' and op.get('inherits_database_collation') and environment['collation']!=op['expected']['table']['TABLE_COLLATION']:status='REVIEW'
        if status=='PENDING' and op['kind']=='TRIGGER' and (environment['sql_mode']!=op['expected']['SQL_MODE'] or environment['client_charset']!=op['expected']['CHARACTER_SET_CLIENT'] or environment['connection_collation']!=op['expected']['COLLATION_CONNECTION']):status='REVIEW'
        item={'id':op['id'],'table':op['table'],'state':status,
              'physical_sha256':digest(actual),'constraint_collisions':collisions}
        if prerequisite is not None:item['prerequisite']=prerequisite
        result.append(item)
    body={'format':PLAN_FORMAT,'schema':schema,'target_identity':identity,'contract_sha256':digest(contract),
          'operations':result,'review_required':any(x['state']=='REVIEW' for x in result)}
    return {**body,'plan_sha256':digest(body)}

def apply(db,contract,reviewed):
    identity=reviewed_target_identity(db,reviewed,PLAN_FORMAT);schema=identity['schema']
    if schema!=contract['domain']+'_dev' and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema):
        raise Stop('TARGET_SCHEMA_NOT_APPROVED')
    lock='prisma:'+contract['domain']+'-ddl:'+hashlib.sha256(str(schema).encode()).hexdigest()[:32]
    if rows(db,'SELECT GET_LOCK(%s,0) AS locked',(lock,))[0]['locked']!=1:raise Stop('DDL_LOCKED')
    try:
        current=plan(db,contract)
        if current!=reviewed:raise Stop('REVIEWED_PLAN_CHANGED')
        if current['review_required']:raise Stop('DIVERGENT_OR_PARTIAL_SCHEMA')
        if any(op.get('requires_dba_review') and item['state']=='PENDING' for op,item in zip(contract['operations'],current['operations'])) and os.getenv('PRISMA_MIGRATION_DBA_APPROVED')!='YES':raise Stop('DBA_REVIEW_REQUIRED')
        applied=0;skipped=0
        known={object_key(op):item['physical_sha256'] for op,item in zip(contract['operations'],current['operations'])}
        for op,item in zip(contract['operations'],current['operations']):
            actual=physical(db,op)
            if digest(actual)!=known[object_key(op)]:raise Stop('SCHEMA_CHANGED_DURING_APPLY')
            prerequisite=prerequisite_state(db,op)
            if prerequisite!=item.get('prerequisite') or \
                    (prerequisite is not None and prerequisite['state']!='SATISFIED'):
                raise Stop('SCHEMA_PREREQUISITE_CHANGED_DURING_APPLY')
            if item['state']=='ALREADY_PRESENT':skipped+=1;continue
            for sql in execution_sql(db,op,actual):
                with db.cursor() as cur:cur.execute(sql)
            saved=physical(db,op)
            if state(op,saved)!='ALREADY_PRESENT':raise Stop('DDL_POSTFLIGHT_FAILED')
            if op.get('source_literal_selector')==GROUP_CONTACT_SELECTOR and not group_contact_preserved(op,actual,saved):
                raise Stop('GROUP_CONTACT_ORIGINAL_METADATA_CHANGED')
            known[object_key(op)]=digest(saved)
            applied+=1
        after=plan(db,contract)
        if after['target_identity']!=identity:raise Stop('TARGET_SERVER_IDENTITY_CHANGED_DURING_APPLY')
        if after['review_required'] or any(item['state']!='ALREADY_PRESENT' for item in after['operations']):
            raise Stop('DDL_POSTFLIGHT_FAILED')
        return {'applied':applied,'already_present':skipped,'postflight':after}
    finally:rows(db,'SELECT RELEASE_LOCK(%s) AS released',(lock,))

def private_path(path):
    path=path.resolve()
    if path==REPO or REPO in path.parents:raise Stop('PRIVATE_PATH_INSIDE_REPOSITORY')
    return path

def connection(schema):
    import pymysql
    if schema not in ('web_dev','intra_dev') and not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema or ''):raise Stop('TARGET_SCHEMA_NOT_APPROVED')
    socket=os.getenv('PRISMA_MIGRATION_DB_SOCKET')
    kwargs={'database':schema,'charset':'utf8mb4','autocommit':True,
            'cursorclass':pymysql.cursors.DictCursor,'connect_timeout':8}
    if socket:
        if not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema):raise Stop('SOCKET_FOR_LAB_ONLY')
        kwargs.update(unix_socket=socket,user='root')
    else:
        for field,env in [('host','HOST'),('user','USER'),('password','PASSWORD')]:
            value=os.getenv('PRISMA_MIGRATION_DB_'+env)
            if not value:raise Stop('MISSING_PRIVATE_DB_CREDENTIALS')
            kwargs[field]=value
        kwargs['port']=int(os.getenv('PRISMA_MIGRATION_DB_PORT','3306'))
    return pymysql.connect(**kwargs)

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--mode',choices=('plan','apply'),required=True)
    p.add_argument('--schema',required=True)
    p.add_argument('--domain',choices=('web','intra'),default='web')
    p.add_argument('--include-optional',action='store_true')
    p.add_argument('--private-plan',type=Path,required=True)
    p.add_argument('--confirm')
    a=p.parse_args();db=None
    try:
        contract=load_contract(a.domain,a.include_optional);path=private_path(a.private_plan)
        if a.mode=='apply' and (a.confirm!='APPLY_REVIEWED_ADDITIVE_DDL' or
                os.getenv('PRISMA_MIGRATION_DDL_APPROVED')!='YES'):raise Stop('DDL_APPLY_APPROVAL_REQUIRED')
        db=connection(a.schema)
        if a.mode=='plan':
            result=plan(db,contract)
            with path.open('x',encoding='utf8') as out:
                os.chmod(path,0o600);json.dump(result,out,indent=2);out.write('\n')
            print(json.dumps({'ok':not result['review_required'],'plan_sha256':result['plan_sha256'],
                             'states':{s:sum(x['state']==s for x in result['operations'])
                                       for s in ('PENDING','ALREADY_PRESENT','REVIEW')}}))
            return 2 if result['review_required'] else 0
        result=apply(db,contract,json.loads(path.read_text()))
        print(json.dumps({'ok':True,'applied':result['applied'],'already_present':result['already_present']}));return 0
    except Exception:
        print(json.dumps({'ok':False,'code':'DDL_BLOCKED_REVIEW_REQUIRED'}),file=sys.stderr);return 2
    finally:
        if db is not None:db.close()
if __name__=='__main__':raise SystemExit(main())
