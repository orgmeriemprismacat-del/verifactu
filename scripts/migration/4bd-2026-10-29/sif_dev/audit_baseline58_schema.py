#!/usr/bin/env python3
"""Reproduce the baseline58 schema audit using SELECT-only isolated lab metadata.

The symbolic model reuses the existing balanced parser and lexical exporter;
conditional historical RENAME/DROP/DML are never executed. Read a pinned
private SIF snapshot to identify its58registered sources, compare physical
columns/PK/index/FK/defaults and the versioned53-CHECK catalogue. This is not a
migration executor, ledger adoption, data repair or hosting certification.

Example arguments: --checkout PATH --sif-dump PATH --expected-source-sha256 SHA
--socket PATH --expected-server-uuid UUID --schema migration_lab_NAME
--stage initial|post89 --out-private PATH
"""
from __future__ import annotations
from collections import Counter
from datetime import datetime, timezone
from decimal import Decimal
from pathlib import Path
import argparse
import hashlib
import importlib.util
import json
import os
import re
import stat
import sys

HERE = Path(__file__).resolve().parent
OWN_REPO = HERE.parents[3]
sys.path.insert(0, str(HERE.parent))
import additive_schema_runner as ddl
import build_table_migration_plan as parser
import private_io
import sif_snapshot


def load(name, path):
    spec = importlib.util.spec_from_file_location(name, path)
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module

# A comparison checkout is data. Never execute its Python tools.
EXPORTER_PATH = OWN_REPO / 'scripts/migration/structure-2026-10-29/sif_dev/export_structure_sources.py'
exporter = load('baseline58_owned_lexical_exporter', EXPORTER_PATH)
LEDGER_AUDITOR_PATH = HERE / 'audit_dump_ledger.py'
ledger_auditor = load('baseline58_owned_ledger_reader', LEDGER_AUDITOR_PATH)


def sha(path):
    return sif_snapshot.sha256(path)


def literal(text):
    if text.upper()=='NULL': return None
    if text.startswith("'"):
        return re.sub(r'\\(.)',lambda m:{'n':'\n','r':'\r','t':'\t','0':'\0','Z':'\x1a'}.get(m[1],m[1]),text[1:-1].replace("''","'"))
    return text
def typ(text):
    text=re.sub(r'\s+',' ',text.lower().strip()).replace('integer','int')
    return re.sub(r'\b(bigint|int|smallint|mediumint)\(\d+\)',r'\1',text)
def source_ref(path,block,checkout):return {'path':str(path.relative_to(checkout)),'sha256':sha(path),'lines':[block['line_start'],block['line_end']]}

def column(name,definition,table,origin):
    m=parser.column_definition(name,definition,origin=origin)
    masked=parser.mask_literals(definition)
    default=re.search(r'\bDEFAULT\b',masked,re.I);value=None
    if default:
        tail=definition[default.end():].lstrip()
        value=literal(re.match(r"'(?:\\.|''|[^'\\])*'|\"(?:\\.|\"\"|[^\"\\])*\"|[^\s,]+",tail,re.S)[0])
    charset=re.search(r'\bCHARACTER\s+SET\s+(\w+)',definition,re.I)
    coll=re.search(r'\bCOLLATE\s+(\w+)',definition,re.I)
    text=m['data_type'] in ('char','varchar','text','mediumtext','longtext','enum','set','tinytext')
    extra=[]
    if m['auto_increment']:extra.append('auto_increment')
    if value is not None and re.match(r'^CURRENT_TIMESTAMP(?:\(\d*\))?$',str(value),re.I):extra.append('DEFAULT_GENERATED')
    update=re.search(r'\bON\s+UPDATE\s+(CURRENT_TIMESTAMP(?:\(\d*\))?)',masked,re.I)
    if update:extra.append('on update '+update[1].upper().replace('CURRENT_TIMESTAMP()','CURRENT_TIMESTAMP'))
    comment=re.search(r"\bCOMMENT\s+('(?:\\.|''|[^'\\])*')",definition,re.I)
    return {'name':name,'type':typ(m['type']),'nullable':m['nullable'],'default':value,
        'extra':' '.join(extra),'charset':(charset[1] if charset else table['charset']) if text else None,
        'collation':(coll[1] if coll else table['collation']) if text else None,
        'comment':literal(comment[1]) if comment else '', 'origin':origin, 'raw_definition':definition}

def key_parts(text):
    out=[]
    for item in parser.split_items(text):
        m=re.fullmatch(r'`?(\w+)`?(?:\((\d+)\))?(?:\s+(ASC|DESC))?',item.strip(),re.I)
        if not m:raise ValueError('UNSUPPORTED_INDEX_PART: '+item)
        out.append({'column':m[1],'prefix':int(m[2]) if m[2] else None,'direction':'D'if(m[3]or'ASC').upper()=='DESC'else'A'})
    return out
def index_clause(item,origin):
    m=re.match(r'^(PRIMARY\s+KEY|UNIQUE(?:\s+(?:KEY|INDEX))?|KEY|INDEX)\s*(?:`?(\w+)`?\s*)?\(',item,re.I)
    if not m:return None
    start=item.find('(',m.start());end=parser.close_parenthesis(item,start)
    kind=m[1].upper();name='PRIMARY'if kind.startswith('PRIMARY')else m[2]
    parts=key_parts(item[start+1:end]);name=name or parts[0]['column']
    return {'name':name,'unique':kind.startswith(('PRIMARY','UNIQUE')),'parts':parts,'visible':not bool(re.search(r'\bINVISIBLE\b',item[end+1:],re.I)),'origin':origin}
def foreign_clause(item,origin):
    m=re.match(r'^CONSTRAINT\s+`?(\w+)`?\s+FOREIGN\s+KEY\s*\(',item,re.I)
    if not m:return None
    start=item.find('(',m.end()-1);end=parser.close_parenthesis(item,start)
    tail=item[end+1:].lstrip();p=re.match(r'REFERENCES\s+`?(\w+)`?\s*\(',tail,re.I)
    if not p:raise ValueError('FK_PARENT_UNSUPPORTED '+item)
    s=tail.find('(',p.end()-1);e=parser.close_parenthesis(tail,s);attrs=tail[e+1:]
    rules={}
    for rule in ['UPDATE','DELETE']:
        found=re.search(r'\bON\s+'+rule+r'\s+(NO\s+ACTION|RESTRICT|CASCADE|SET\s+NULL)',attrs,re.I)
        rules[rule]=re.sub(r'\s+',' ',found[1].upper())if found else'NO ACTION'
    return {'name':m[1],'columns':parser.key_columns(item[start+1:end]),'parent':p[1],
        'parent_columns':parser.key_columns(tail[s+1:e]),'update':rules['UPDATE'],'delete':rules['DELETE'],'origin':origin}

def put_column(table,name,definition,origin,replace=False):
    if name in table['columns']and not replace:raise ValueError('DUPLICATE_SOURCE_ADD '+name)
    c=column(name,definition,table,origin)
    if re.search(r'\bPRIMARY\s+KEY\b',parser.mask_literals(definition),re.I):
        c['nullable']=False;table['indexes']['PRIMARY']={'name':'PRIMARY','unique':True,'parts':[{'column':name,'prefix':None,'direction':'A'}],'visible':True,'origin':origin}
    elif re.search(r'\bUNIQUE(?:\s+KEY)?\b',parser.mask_literals(definition),re.I):
        table['indexes'][name]={'name':name,'unique':True,'parts':[{'column':name,'prefix':None,'direction':'A'}],'visible':True,'origin':origin}
    table['columns'][name]=c
    if re.search(r'\bFIRST\s*$',definition,re.I):
        table['columns']={name:c,**{k:v for k,v in table['columns'].items()if k!=name}}
    after=re.search(r'\bAFTER\s+`?(\w+)`?\s*$',definition,re.I)
    if after:
        new={}
        for k,v in table['columns'].items():
            if k==name:continue
            new[k]=v
            if k==after[1]:new[name]=c
        if name not in new:raise ValueError('AFTER_TARGET_ABSENT '+after[1])
        table['columns']=new
def put_clause(table,item,origin):
    idx=index_clause(item,origin)
    if idx:
        table['indexes'][idx['name']]=idx
        if idx['name']=='PRIMARY':
            for part in idx['parts']:table['columns'][part['column']]['nullable']=False
        return
    fk=foreign_clause(item,origin)
    if fk:table['foreign'][fk['name']]=fk;return
    if re.match(r'^CONSTRAINT\s+\w+\s+CHECK\s*\(',item,re.I):return
    if re.match(r'^CHECK\s*\(',item,re.I):return
    raise ValueError('UNSUPPORTED_TABLE_CLAUSE '+item[:130])

def model_sources(paths,checkout):
    tables={};events=[];unsupported=[];skipped=[]
    for path in paths:
        raw=path.read_text();blocks=exporter.ddl_blocks(raw)
        if path.name=='2026_06_19_000004_harden_redsys_notifications.sql':
            literals=[]
            for m in re.finditer(r"'((?:[^'\\]|\\.|'')*)'",raw):
                if re.match(r'^ALTER TABLE ',m[1],re.I):literals.append({'sql':m[1]+';','line_start':raw[:m.start()].count('\n')+1,'line_end':raw[:m.end()].count('\n')+1,'prepared_literal':True})
            if len(literals)!=4:raise ValueError('CLOSED_FOUR_PREPARED_ALTERS_CHANGED')
            blocks.extend(literals)
        if path.name=='2026_10_04_000034_prepare_course_change_event_legacy.sql':
            if 'course_change_event'in tables and'UUID_CHANGE'in tables['course_change_event']['columns']and'UUID_EVENT'not in tables['course_change_event']['columns']and'course_change_event_legacy_20260915'not in tables:
                tables['course_change_event_legacy_20260915']=tables.pop('course_change_event')
                for t in tables.values():
                    for fk in t['foreign'].values():
                        if fk['parent']=='course_change_event':fk['parent']='course_change_event_legacy_20260915'
                events.append({'source':str(path.relative_to(checkout)),'kind':'CLOSED_PREPARED_RENAME_MODEL_ONLY','executed':False})
        for block in sorted(blocks,key=lambda b:b['line_start']):
            sql=exporter.code_mask(block['sql'],strings=False).strip().rstrip(';').strip();origin=source_ref(path,block,checkout)
            try:
                create=parser.table_name(sql,'CREATE');alter=parser.table_name(sql,'ALTER')
                if create:
                    name=create[1]
                    if name in tables:
                        if re.match(r'CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS',sql,re.I):skipped.append({'table':name,'origin':origin,'reason':'FIRST_CREATE_REMAINS_PHYSICAL_MODEL'});continue
                        raise ValueError('DUPLICATE_CREATE '+name)
                    start=sql.find('(',create.end());end=parser.close_parenthesis(sql,start);attrs=sql[end+1:]
                    collation=re.search(r'COLLATE\s*=?\s*(\w+)',attrs,re.I);charset=re.search(r'(?:CHARSET|CHARACTER\s+SET)\s*=?\s*(\w+)',attrs,re.I)
                    tables[name]={'columns':{},'indexes':{},'foreign':{},'charset':charset[1]if charset else None,'collation':collation[1]if collation else None,'origin':origin}
                    t=tables[name]
                    for item in parser.split_items(sql[start+1:end]):
                        c=parser.COLUMN.match(item)
                        if c and(c[1]or c[2]).upper()not in parser.NON_COLUMNS:put_column(t,c[1]or c[2],c[3],origin)
                        else:put_clause(t,item,origin)
                    events.append({'kind':'CREATE_TABLE','table':name,'origin':origin})
                elif alter:
                    name=alter[1]
                    if name not in tables:raise ValueError('ALTER_WITHOUT_CREATE '+name)
                    t=tables[name]
                    for action in parser.split_items(sql[alter.end():]):
                        if re.match(r'^DROP\s+CHECK\s+',action,re.I):continue
                        m=re.match(r'^(ADD|MODIFY)\s+(?:COLUMN\s+)?(.+)$',action,re.I|re.S)
                        if not m:raise ValueError('UNSUPPORTED_ALTER_ACTION '+action[:130])
                        c=parser.COLUMN.match(m[2])
                        if c and(c[1]or c[2]).upper()not in parser.NON_COLUMNS:
                            cname=c[1]or c[2]
                            if block.get('prepared_literal')and cname in t['columns']:continue
                            put_column(t,cname,c[3],origin,replace=m[1].upper()=='MODIFY')
                        else:put_clause(t,m[2],origin)
                    events.append({'kind':'ALTER_TABLE','table':name,'origin':origin})
                else:
                    m=re.match(r'^CREATE\s+(UNIQUE\s+)?INDEX\s+(\w+)\s+ON\s+(\w+)\s*(\(.+)$',sql,re.I|re.S)
                    if not m:raise ValueError('UNSUPPORTED_DDL '+sql[:130])
                    idx=index_clause(('UNIQUE KEY 'if m[1]else'KEY ')+m[2]+m[4],origin);tables[m[3]]['indexes'][idx['name']]=idx
                    events.append({'kind':'CREATE_INDEX','table':m[3],'origin':origin})
            except Exception as error:unsupported.append({'origin':origin,'error':str(error)})
    return tables,events,unsupported,skipped

def equal_default(expected,actual,type_name):
    if expected is None or actual is None:return expected is actual
    if re.match(r'^(?:bigint|int|tinyint|smallint|mediumint|decimal|float|double)',type_name):
        try:return Decimal(str(expected))==Decimal(str(actual))
        except Exception:return False
    return str(expected).lower().replace('current_timestamp()','current_timestamp')==str(actual).lower().replace('current_timestamp()','current_timestamp') if str(expected).upper().startswith('CURRENT_TIMESTAMP') else str(expected)==str(actual)

def compare(model,physical):
    findings=[];equal=Counter();extra=[]
    for name,t in model.items():
        actual=physical['tables'].get(name)
        if actual is None:findings.append({'kind':'MISSING_TABLE','table':name,'origin':t['origin']});continue
        if actual['table']['ENGINE']!='InnoDB':findings.append({'kind':'ENGINE_DRIFT','table':name,'actual':actual['table']['ENGINE'],'origin':t['origin']})
        ac={x['COLUMN_NAME']:x for x in actual['columns']}
        for cname,c in t['columns'].items():
            a=ac.get(cname)
            if a is None:findings.append({'kind':'MISSING_COLUMN','table':name,'column':cname,'origin':c['origin']});continue
            differences={}
            checks={'type':(c['type'],typ(a['COLUMN_TYPE'])),'nullable':(c['nullable'],a['IS_NULLABLE']=='YES'),
                'extra':(c['extra'].lower(),a['EXTRA'].lower()),'charset':(c['charset'],a['CHARACTER_SET_NAME']),
                'collation':(c['collation'],a['COLLATION_NAME']),'comment':(c['comment'],a.get('COLUMN_COMMENT',''))}
            for field,(expected,got)in checks.items():
                if expected!=got:differences[field]={'expected':expected,'actual':got}
            if not equal_default(c['default'],a['COLUMN_DEFAULT'],c['type']):differences['default']={'expected':c['default'],'actual':a['COLUMN_DEFAULT']}
            if differences:findings.append({'kind':'COLUMN_DEFINITION_DRIFT','table':name,'column':cname,'differences':differences,'origin':c['origin']})
            else:equal['columns']+=1
        ai={}
        for row in actual['indexes']:
            idx=ai.setdefault(row['INDEX_NAME'],{'unique':not row['NON_UNIQUE'],'parts':[],'visible':row['IS_VISIBLE']=='YES','index_type':row['INDEX_TYPE']})
            idx['parts'].append({'column':row['COLUMN_NAME'],'prefix':row['SUB_PART'],'direction':row['COLLATION']})
        for iname,index in t['indexes'].items():
            wanted={k:index[k]for k in['unique','parts','visible']};wanted['index_type']='BTREE'
            if ai.get(iname)!=wanted:
                aliases=[key for key,value in ai.items()if value==wanted]
                findings.append({'kind':'EXPLICIT_INDEX_DRIFT'if iname in ai else'EXPLICIT_INDEX_MISSING_OR_ALIASED','table':name,'index':iname,'expected':wanted,'actual':ai.get(iname),'equivalent_aliases':aliases,'origin':index['origin']})
            else:equal['explicit_indexes']+=1
        af={}
        for row in actual['foreign_keys']:
            fk=af.setdefault(row['CONSTRAINT_NAME'],{'columns':[],'parent':row['REFERENCED_TABLE_NAME'],'parent_columns':[],'update':row['UPDATE_RULE'],'delete':row['DELETE_RULE'],'same_schema':row['REFERENCED_SCHEMA']=='$SELF','match_option':row['MATCH_OPTION']})
            fk['columns'].append(row['COLUMN_NAME']);fk['parent_columns'].append(row['REFERENCED_COLUMN_NAME'])
        for fname,fk in t['foreign'].items():
            wanted={k:fk[k]for k in['columns','parent','parent_columns','update','delete']};wanted['same_schema']=True;wanted['match_option']='NONE'
            if af.get(fname)!=wanted:findings.append({'kind':'FOREIGN_KEY_DRIFT'if fname in af else'FOREIGN_KEY_MISSING','table':name,'foreign_key':fname,'expected':wanted,'actual':af.get(fname),'origin':fk['origin']})
            else:equal['foreign_keys']+=1
        leftovers={'table':name,'columns':sorted(set(ac)-set(t['columns'])),'indexes':sorted(set(ai)-set(t['indexes'])),'foreign_keys':sorted(set(af)-set(t['foreign']))}
        if any(leftovers[x]for x in['columns','indexes','foreign_keys']):extra.append(leftovers)
        if list(t['columns'])!=[r['COLUMN_NAME']for r in actual['columns']if r['COLUMN_NAME']in t['columns']]:
            findings.append({'kind':'BASELINE_RELATIVE_COLUMN_ORDER_DRIFT','table':name,'expected':list(t['columns']),'actual':[r['COLUMN_NAME']for r in actual['columns']if r['COLUMN_NAME']in t['columns']]})
        if t['collation']!=actual['table']['TABLE_COLLATION']:
            findings.append({'kind':'TABLE_DEFAULT_COLLATION_DRIFT','table':name,'expected':t['collation'],'actual':actual['table']['TABLE_COLLATION'],'origin':t['origin']})
    return {'findings':findings,'findings_by_kind':dict(Counter(x['kind']for x in findings)),'exact_model_objects':dict(equal),'extra_physical_objects_in_baseline_tables':extra,'extra_physical_tables':sorted(set(physical['tables'])-set(model))}


def require_select(sql):
    """Enforce the audit boundary, including SELECT ... INTO file writes."""
    text = sql.decode('utf8') if isinstance(sql, bytes) else sql
    if not isinstance(text, str):
        raise ValueError('SELECT_ONLY_AUDIT_REFUSED_NONSELECT')
    masked = exporter.code_mask(text)
    if (not re.match(r'^\s*SELECT\b', masked, re.I) or ';' in masked
        or re.search(r'\bINTO\s+(?:OUTFILE|DUMPFILE)\b', masked, re.I)):
        raise ValueError('SELECT_ONLY_AUDIT_REFUSED_NONSELECT')


def private_path(path):
    path = private_io.outside(path)
    if any((parent / '.git').exists() for parent in (path, *path.parents)):
        raise private_io.PrivatePathError('PRIVATE_PATH_INSIDE_ANY_GIT_CHECKOUT')
    return path


def validate_request(schema, expected_uuid, socket, stage):
    # Run before opening the dump or constructing any database connection.
    if not isinstance(schema, str) or re.fullmatch(r'migration_lab_[A-Za-z0-9_]{1,50}', schema) is None:
        raise ValueError('ISOLATED_MIGRATION_LAB_SCHEMA_REQUIRED')
    if not isinstance(expected_uuid, str) or re.fullmatch(r'[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}', expected_uuid) is None:
        raise ValueError('EXPLICIT_SERVER_UUID_REQUIRED')
    if stage not in ('initial', 'post89'):
        raise ValueError('EXPLICIT_INITIAL_OR_POST89_STAGE_REQUIRED')
    socket = Path(socket)
    if not socket.is_absolute() or not socket.exists() or not stat.S_ISSOCK(socket.stat().st_mode):
        raise ValueError('EXPLICIT_EXISTING_UNIX_SOCKET_REQUIRED')
    return socket.resolve(), expected_uuid.lower()


def connection_class():
    # The dependency is only required by the opt-in native inspection, not by
    # the offline model and request-boundary tests.
    import pymysql

    class SelectOnlyConnection(pymysql.connections.Connection):
        def __init__(self, *args, **kwargs):
            self.select_count = self.refused_sql_count = 0
            super().__init__(*args, **kwargs)

        def set_character_set(self, charset, collation=None):
            # Database and charset are already negotiated in the handshake.
            # Avoid PyMySQL's post-handshake SET NAMES; autocommit=None below
            # also prevents an initialization SET AUTOCOMMIT statement.
            info = pymysql.charset.charset_by_name(charset)
            self.charset, self.encoding, self.collation = charset, info.encoding, collation

        def query(self, sql, *args, **kwargs):
            try:
                require_select(sql)
            except ValueError:
                self.refused_sql_count += 1
                raise
            self.select_count += 1
            return super().query(sql, *args, **kwargs)

    return SelectOnlyConnection


def fetch_metadata(schema, socket, expected_uuid, stage, user='root', password=''):
    socket, expected_uuid = validate_request(schema, expected_uuid, socket, stage)
    import pymysql
    db = connection_class()(unix_socket=str(socket), user=user, password=password,
        database=schema, charset='utf8mb4', autocommit=None, cursorclass=pymysql.cursors.DictCursor)
    try:
        context = ddl.rows(db, 'SELECT @@server_uuid AS uuid,VERSION() AS version,@@skip_networking AS isolated,DATABASE() AS selected_schema,@@character_set_connection AS charset', [])[0]
        if context != {'uuid': expected_uuid, 'version': '8.0.40', 'isolated': 1, 'selected_schema': schema, 'charset': 'utf8mb4'}:
            raise ValueError('ISOLATED_MYSQL8040_LAB_IDENTITY_CHANGED')
        names = ddl.rows(db, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME", [])
        tables = {row['TABLE_NAME']: ddl.catalog(db, row['TABLE_NAME']) for row in names}
        comments = ddl.rows(db, 'SELECT TABLE_NAME,COLUMN_NAME,COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()', [])
        for row in comments:
            for col in tables[row['TABLE_NAME']]['columns']:
                if col['COLUMN_NAME'] == row['COLUMN_NAME']:
                    col['COLUMN_COMMENT'] = row['COLUMN_COMMENT']
                    break
        options = ddl.rows(db, 'SELECT TABLE_NAME,CONSTRAINT_NAME,MATCH_OPTION FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()', [])
        option_map = {(row['TABLE_NAME'], row['CONSTRAINT_NAME']): row['MATCH_OPTION'] for row in options}
        for name, table in tables.items():
            for fk in table['foreign_keys']:
                fk['MATCH_OPTION'] = option_map[(name, fk['CONSTRAINT_NAME'])]
        ledger = ddl.rows(db, 'SELECT MIGRATION_FILE,SHA256 FROM sif_schema_migration ORDER BY MIGRATION_FILE', []) if 'sif_schema_migration' in tables else []
        counts = {'tables': len(tables), 'columns': sum(len(t['columns']) for t in tables.values()),
            'indexes': sum(len({x['INDEX_NAME'] for x in t['indexes']}) for t in tables.values()),
            'index_parts': sum(len(t['indexes']) for t in tables.values()),
            'foreign_keys': sum(len({x['CONSTRAINT_NAME'] for x in t['foreign_keys']}) for t in tables.values()),
            'checks': sum(len(t['checks']) for t in tables.values())}
        return {'schema': schema, 'context': context, 'counts': counts, 'tables': tables,
            'ledger': ledger, 'select_queries': db.select_count, 'refused_nonselect_queries': db.refused_sql_count}
    finally:
        db.close()


def native_clause(value):
    # Match the closed baseline guard: decode one native quote-boundary
    # serialization layer. Repeated decoding could erase a literal trailing
    # backslash and adopt a different CHECK. The53 source clauses contain none.
    if not isinstance(value, str):
        raise ValueError('CHECK_CLAUSE_NOT_VISIBLE')
    value = value.replace("\\'", "'")
    if '\\' in value:
        raise ValueError('UNSUPPORTED_CHECK_QUOTE_SERIALIZATION')
    return value


def check_gaps(manifest, physical):
    actual = {}
    for table, spec in physical['tables'].items():
        for row in spec['checks']:
            actual.setdefault(row['CONSTRAINT_NAME'], []).append((table, row))
    missing, exact, divergent = [], [], []
    for check in manifest['checks']:
        found = actual.get(check['name'], [])
        item = {'table': check['table'], 'name': check['name'], 'source': check['final_producer']}
        if not found:
            missing.append(item)
        elif (len(found) == 1 and found[0][0] == check['table'] and found[0][1]['ENFORCED'] == 'YES'
            and native_clause(found[0][1]['CHECK_CLAUSE']) == native_clause(check['native_check_clause'])):
            exact.append(item)
        else:
            divergent.append(item)
    return {'expected_names': len(manifest['checks']), 'missing_count': len(missing),
        'exact_enforced_count': len(exact), 'divergent_count': len(divergent),
        'missing': missing, 'exact_enforced': exact, 'divergent': divergent,
        'existing_row_predicates_evaluated': False, 'add_check_or_data_repair_authorized': False}


def classify(comparison, physical, stage, checkout):
    retained, unspecified, successors, unexplained = [], [], [], []
    ledger = {r['MIGRATION_FILE']: r['SHA256'] for r in physical['ledger']}
    for finding in comparison['findings']:
        if finding['kind'] == 'TABLE_DEFAULT_COLLATION_DRIFT':
            if finding['expected'] is None:
                unspecified.append(finding)
            elif (finding['expected'], finding['actual']) == ('utf8mb4_unicode_ci', 'utf8mb4_0900_ai_ci'):
                retained.append(finding)
            else:
                unexplained.append(finding)
            continue
        if (finding['kind'] == 'COLUMN_DEFINITION_DRIFT' and finding['table'] == 'internal_api_request'
            and finding['differences'] == {'collation': {'expected': None, 'actual': 'utf8mb4_0900_ai_ci'}}):
            unspecified.append(finding)
            continue
        key = (finding['table'], finding.get('column'))
        source = None
        if stage == 'post89' and finding['kind'] == 'COLUMN_DEFINITION_DRIFT':
            if key == ('sif_declaration', 'STATUS') and finding['differences'] == {'default': {'expected': 'ACTIVE', 'actual': 'APPROVED'}}:
                source = '2026_10_08_000003_normalize_uc010_declaration_status.sql'
            elif key == ('commercial_operation_party', 'NIF_CIF') and finding['differences'] == {'type': {'expected': 'varchar(20)', 'actual': 'varchar(30)'}}:
                source = '2026_10_26_000002_uc087_academic_participant_capacity.sql'
        if source is not None and ledger.get(source) == sha(checkout / 'sif/database/migrations' / source):
            successors.append({**finding, 'registered_successor_source': source})
        else:
            unexplained.append(finding)
    return {'retained_table_default_profiles': retained, 'source_unspecified_profiles': unspecified,
        'registered_column_successors': successors, 'unexplained_findings': unexplained,
        'retention_is_not_identical_canonical_table_default': True, 'automatic_repair_performed': False}


def audit(checkout, source, expected_source_sha256, socket, expected_uuid, schema, stage, user='root', password=''):
    socket, expected_uuid = validate_request(schema, expected_uuid, socket, stage)
    checkout = Path(checkout).resolve()
    source = private_path(source)
    if re.fullmatch(r'[a-f0-9]{64}', expected_source_sha256) is None or sha(source) != expected_source_sha256:
        raise ValueError('PINNED_SIF_SOURCE_SHA_MISMATCH')
    if not (checkout / 'AGENTS.md').is_file():
        raise ValueError('EXPLICIT_PROJECT_CHECKOUT_REQUIRED')
    original_ledger, source_tables, source_columns, _ = ledger_auditor.read_export_details(source)
    if len(original_ledger) != 58:
        raise ValueError('ORIGINAL58_LEDGER_REQUIRED')
    paths = []
    for name, digest in sorted(original_ledger.items()):
        path = checkout / 'sif/database/migrations' / name
        if path.is_symlink() or not path.is_file() or sha(path) != digest:
            raise ValueError('BASELINE_CANONICAL_SOURCE_IDENTITY_OR_SHA_CHANGED')
        paths.append(path)
    model, events, unsupported, skipped = model_sources(paths, checkout)
    if unsupported:
        raise ValueError('BASELINE_SYMBOLIC_MODEL_HAS_UNSUPPORTED_DDL')
    manifest_path = checkout / 'sif/src/Database/sif-baseline-check-contracts.json'
    manifest = json.loads(manifest_path.read_text())
    if (manifest.get('format') != 'PRISMA_CLOSED_BASELINE_CHECK_RECONCILIATION_V1'
        or sorted(manifest.get('original58_baseline_sources', [])) != sorted(original_ledger)
        or len(manifest.get('checks', [])) != 53):
        raise ValueError('VERSIONED_BASELINE_CHECK_CATALOGUE_REQUIRED')
    pins = {str(p): sha(p) for p in [*paths, manifest_path, Path(__file__).resolve(),
        EXPORTER_PATH, LEDGER_AUDITOR_PATH, Path(ddl.__file__), Path(parser.__file__), Path(sif_snapshot.__file__)]}
    for name, digest in manifest['source_files_sha256'].items():
        if re.fullmatch(r'[A-Za-z0-9_-]+\.sql', name) is None:
            raise ValueError('INVALID_CATALOGUE_SOURCE_NAME')
        path = checkout / 'sif/database/migrations' / name
        if path.is_symlink() or sha(path) != digest:
            raise ValueError('CHECK_CATALOGUE_CANONICAL_SOURCE_SHA_CHANGED')
        pins[str(path)] = digest
    physical = fetch_metadata(schema, socket, expected_uuid, stage, user, password)
    comparison = compare(model, physical)
    classification = classify(comparison, physical, stage, checkout)
    checks = check_gaps(manifest, physical)
    if sha(source) != expected_source_sha256 or any(sha(p) != digest for p,digest in pins.items()):
        raise ValueError('AUDIT_SOURCE_OR_CODE_CHANGED_DURING_READ')
    review = bool(classification['unexplained_findings'] or checks['missing_count'] or checks['divergent_count'])
    return {'format': 'PRISMA_BASELINE58_SCHEMA_AUDIT_V1', 'status': 'REVIEW' if review else 'AUDITED_BASELINE_CONTRACTS',
        'completed_at_utc': datetime.now(timezone.utc).isoformat(), 'stage': stage,
        'source_sha256_before_after': expected_source_sha256,
        'original_ledger_sources': original_ledger, 'source_table_count': len(source_tables),
        'source_column_count': sum(len(v) for v in source_columns.values()),
        'model_counts': {'tables': len(model), 'columns': sum(len(t['columns']) for t in model.values()),
            'primary_keys': sum('PRIMARY' in t['indexes'] for t in model.values()),
            'explicit_indexes': sum(len(t['indexes']) for t in model.values()),
            'foreign_keys': sum(len(t['foreign']) for t in model.values())},
        'model_events': events, 'unsupported_ddl_count': 0, 'ignored_later_if_not_exists_creates': skipped,
        'physical': physical, 'comparison': comparison, 'classification': classification, 'baseline_checks': checks,
        'source_code_sha256_before_after': pins, 'all_source_and_code_pins_unchanged': True,
        'db_sql_writes': 0, 'business_rows_read_from_db': 0, 'historical_ddl_or_dml_executed': False,
        'application_allowed': False, 'ledger_adoption_allowed': False,
        'limits': ['This is a symbolic baseline58 model and genuine SELECT metadata, not a fresh execution of historical DDL.',
            'CHECK presence/clause/enforcement is checked. Existing row predicates belong to the canonical reconciliation guard.',
            'Retained table-default differences are reported; columns are compared independently and no collation conversion runs.',
            'No AUTO_INCREMENT next-counter, whole95-data/custody/financial or current-hosting certification.']}


def main():
    args_parser = argparse.ArgumentParser(description=__doc__)
    args_parser.add_argument('--checkout', required=True, type=Path)
    args_parser.add_argument('--sif-dump', required=True, type=Path)
    args_parser.add_argument('--expected-source-sha256', required=True)
    args_parser.add_argument('--socket', required=True, type=Path)
    args_parser.add_argument('--expected-server-uuid', required=True)
    args_parser.add_argument('--schema', required=True)
    args_parser.add_argument('--stage', required=True, choices=['initial', 'post89'])
    args_parser.add_argument('--out-private', required=True, type=Path)
    args_parser.add_argument('--user', default='root')
    args_parser.add_argument('--password-env')
    args = args_parser.parse_args()
    try:
        validate_request(args.schema, args.expected_server_uuid, args.socket, args.stage)
        destination = private_path(args.out_private)
        if destination.exists():
            raise ValueError('PRIVATE_OUTPUT_ALREADY_EXISTS')
        password = ''
        if args.password_env:
            if re.fullmatch(r'[A-Z][A-Z0-9_]*', args.password_env) is None or args.password_env not in os.environ:
                raise ValueError('EXPLICIT_PASSWORD_ENV_UNAVAILABLE')
            password = os.environ[args.password_env]
        report = audit(args.checkout, args.sif_dump, args.expected_source_sha256, args.socket,
            args.expected_server_uuid, args.schema, args.stage, args.user, password)
        private_io.write(destination, json.dumps(report, ensure_ascii=False, indent=2) + '\n')
        print(json.dumps({'status': report['status'], 'stage': args.stage, 'model_counts': report['model_counts'],
            'physical_counts': report['physical']['counts'], 'unexplained_findings': len(report['classification']['unexplained_findings']),
            'retained_table_default_profiles': len(report['classification']['retained_table_default_profiles']),
            'source_unspecified_profiles': len(report['classification']['source_unspecified_profiles']),
            'registered_column_successors': len(report['classification']['registered_column_successors']),
            'baseline_check_missing': report['baseline_checks']['missing_count'],
            'baseline_check_divergent': report['baseline_checks']['divergent_count'],
            'sql_writes': 0}, ensure_ascii=False))
        return 2 if report['status'] == 'REVIEW' else 0
    except Exception as error:
        # Never print driver exceptions containing credentials or private row data.
        print(json.dumps({'status': 'BLOCKED', 'error_type': type(error).__name__,
            'reason': str(error) if isinstance(error, (ValueError, private_io.PrivatePathError)) else 'AUDIT_INPUT_OR_METADATA_UNAVAILABLE'}))
        return 3


if __name__ == '__main__':
    raise SystemExit(main())
