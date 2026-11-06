#!/usr/bin/env python3
"""Prepare/apply/verify resumable, private non-fiscal MySQL 8 batches.

No MySQL connection in prepare. Apply needs explicit approval and PyMySQL.
All row data lives outside Git, never appears in logs or stdout.
Input SQL must be produced by the pinned 4bd private delta generators.
"""
from __future__ import annotations

import argparse
import datetime as dt
from decimal import Decimal, InvalidOperation
import hashlib
import json
import os
from pathlib import Path
import re
import stat
import sys

ROOT = Path(__file__).resolve().parents[3]
ALLOWED_SCHEMAS = frozenset(('web_dev', 'gestio_dev', 'intra_dev'))
EXCLUDED = frozenset({
    ('gestio_dev', 'factures'),
    ('gestio_dev', 'intranet'), ('web_dev', 'intranet'), ('intra_dev', 'intranet'),
    ('gestio_dev', 'legacy_facts_rels_snapshot'),
    ('web_dev', 'fact_rels'), ('web_dev', 'web_sif_resource_link'),
    ('web_dev', 'web_sif_integration_outbox'),
    ('intra_dev', 'intra_user_role'), ('intra_dev', 'intra_role_permission'),
    ('intra_dev', 'intra_apartat_permission'),
    ('intra_dev', 'intra_sif_action_journal'),
    ('intra_dev', 'notificacions'), ('intra_dev', 'notificacions_usuaris'),
})
SENSITIVE = frozenset({
    ('web_dev', 'inscripcions'), ('web_dev', 'descomptes'),
    ('web_dev', 'descomptes_grup'), ('web_dev', 'preu'),
    ('web_dev', 'promocions'), ('web_dev', 'regal'),
    ('web_dev', 'vals'), ('web_dev', 'packs'), ('web_dev', 'respGrups'),
    ('web_dev', 'honoraris'),
    ('gestio_dev', 'cobraments'), ('gestio_dev', 'dates_cobraments'),
    ('gestio_dev', 'bestretes'),
    ('intra_dev', 'usuaris'), ('intra_dev', 'params'),
    ('intra_dev', 'rols'), ('intra_dev', 'apartats'),
    ('intra_dev', 'funcionalitats'), ('intra_dev', 'entitats_resp'),
})
IDENT = re.compile(r'^[A-Za-z_0-9][A-Za-z_0-9 ]{0,63}$', re.ASCII)
COLS = re.compile(r'\x60([^\x60]+)\x60')
INSERT = re.compile(
    r'^INSERT INTO \x60(?P<table>[A-Za-z_][A-Za-z_0-9]*)\x60 '
    r'\((?P<columns>[^\r\n]+)\)\r?\nSELECT '
    r'(?P<values>[^\r\n]*) FROM DUAL WHERE NOT EXISTS \(\r?\n'
    r' SELECT 1 FROM \x60(?P=table)\x60 AS t WHERE '
    r'(?P<guard>[^\r\n]+)\);$', re.MULTILINE)
USE = re.compile(r'^USE \x60(?P<schema>[a-z_]+)\x60;$', re.MULTILINE)
NUM = re.compile(r'^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[Ee][-+]?[0-9]+)?$')
HEX = re.compile(r'^[0-9a-f]{64}$')
SERVER_UUID = re.compile(r'[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}\Z')
SCHEMA_DB_PREFIXES = {
    'web_dev': 'PRISMA_MIGRATION_WEB_DB_',
    'gestio_dev': 'PRISMA_MIGRATION_GESTIO_DB_',
    'intra_dev': 'PRISMA_MIGRATION_INTRA_DB_',
}

# Approved GESTIO administration, not student payment events. Refuse a
# same-named table with another shape rather than classify by its name alone.
ADMINISTRATIVE_LEGACY_COLUMNS = {
    'bestretes': ('ID','CURS','AUTOR','DESCRIPCIO','QUANTITAT','DATA_PAG','PAGAT'),
    'cobraments': ('ID','DNI_TUTOR','ROL','ANY','CURS','MES','DATES','ALUMNES','IMPORT',
                  'IRPF','APAGAR','GESTIONAT','PAGAT','BESTRETA','APAGAR_REAL','OBSERVACIONS'),
    'dates_cobraments': ('ID','HORES','1T','2T','3T','4T','curs_escolar'),
}

class Stop(RuntimeError):
    pass

def administrative_shape(schema,table,columns):
    if schema!='gestio_dev' or table not in ADMINISTRATIVE_LEGACY_COLUMNS:return False
    if len(columns)!=len(set(columns)) or set(columns)!=set(ADMINISTRATIVE_LEGACY_COLUMNS[table]):
        raise Stop('ADMINISTRATIVE_TABLE_SHAPE_REQUIRES_REVIEW')
    return True

def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()

def safe_identifier(s: str) -> str:
    if not isinstance(s, str) or not IDENT.fullmatch(s):
        raise Stop('INVALID_IDENTIFIER')
    return chr(96) + s + chr(96)

TRIGGER_GUARD_POLICY = 'PRISMA_NONFISCAL_TRIGGER_ABSENCE_V1'

def runtime_trigger_absence(cur, schema, table, *, administrative=False):
    """Qualify direct metadata visibility before treating no triggers as absent.

    Caller must already hold the target table's metadata lock in its batch
    transaction. This is the same conservative direct-grant contract used by
    SIF's DirectTriggerMetadataVisibility, adapted to this existing cursor.
    Roles, wildcard schema grants and unknown grant metadata are not proof.
    No grants or trigger definitions are returned in public batch receipts.
    """
    safe_identifier(schema);safe_identifier(table)
    cur.execute('SELECT CURRENT_USER() AS account, @@partial_revokes AS partial_revokes, '
                'DATABASE() AS schema_name')
    account=cur.fetchone()
    if not isinstance(account,dict) or set(account)!={'account','partial_revokes','schema_name'} or \
       account['schema_name']!=schema or not isinstance(account['account'],str):
        raise Stop('RUNTIME_TRIGGER_VISIBILITY_IDENTITY_UNKNOWN')
    username,separator,host=account['account'].rpartition('@')
    if not separator or not re.fullmatch(r'[A-Za-z0-9_.-]+',username) or \
       not re.fullmatch(r'[A-Za-z0-9_.:%-]+',host) or \
       type(account['partial_revokes']) not in (int,str) or \
       account['partial_revokes'] not in (0,1,'0','1'):
        raise Stop('RUNTIME_TRIGGER_VISIBILITY_IDENTITY_UNKNOWN')
    grantee="'"+username+"'@'"+host+"'"
    cur.execute("SELECT 'GLOBAL' AS GRANT_SCOPE,NULL AS TABLE_NAME "
        "FROM information_schema.USER_PRIVILEGES "
        "WHERE BINARY GRANTEE=BINARY %s AND PRIVILEGE_TYPE='TRIGGER' "
        "UNION ALL SELECT 'SCHEMA' AS GRANT_SCOPE,NULL AS TABLE_NAME "
        "FROM information_schema.SCHEMA_PRIVILEGES "
        "WHERE BINARY GRANTEE=BINARY %s AND BINARY TABLE_SCHEMA=BINARY DATABASE() "
        "AND PRIVILEGE_TYPE='TRIGGER' "
        "UNION ALL SELECT 'TABLE' AS GRANT_SCOPE,TABLE_NAME "
        "FROM information_schema.TABLE_PRIVILEGES "
        "WHERE BINARY GRANTEE=BINARY %s AND BINARY TABLE_SCHEMA=BINARY DATABASE() "
        "AND BINARY TABLE_NAME=BINARY %s AND PRIVILEGE_TYPE='TRIGGER'",
        (grantee,grantee,grantee,table))
    grants=cur.fetchall()
    if not isinstance(grants,(list,tuple)):raise Stop('RUNTIME_TRIGGER_VISIBILITY_GRANTS_UNKNOWN')
    covered=False
    normalized=[]
    for grant in grants:
        if not isinstance(grant,dict) or set(grant)!={'GRANT_SCOPE','TABLE_NAME'}:
            raise Stop('RUNTIME_TRIGGER_VISIBILITY_GRANTS_UNKNOWN')
        scope,name=grant['GRANT_SCOPE'],grant['TABLE_NAME']
        if scope in ('GLOBAL','SCHEMA') and name is None:
            if scope=='SCHEMA' or int(account['partial_revokes'])==0:covered=True
        elif scope=='TABLE' and name==table:covered=True
        else:raise Stop('RUNTIME_TRIGGER_VISIBILITY_GRANTS_UNKNOWN')
        if (scope,name) in normalized:raise Stop('RUNTIME_TRIGGER_VISIBILITY_GRANTS_UNKNOWN')
        normalized.append((scope,name))
    if not covered:raise Stop('RUNTIME_TRIGGER_METADATA_VISIBILITY_NOT_QUALIFIED')
    cur.execute('SELECT TRIGGER_NAME,EVENT_MANIPULATION,ACTION_TIMING '
                'FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=%s '
                'AND EVENT_OBJECT_TABLE=%s ORDER BY TRIGGER_NAME',(schema,table))
    triggers=cur.fetchall()
    if not isinstance(triggers,(list,tuple)):raise Stop('RUNTIME_TRIGGER_CATALOG_UNKNOWN')
    if triggers:
        raise Stop('ADMINISTRATIVE_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW' if administrative else
                   'TARGET_TABLE_RUNTIME_TRIGGERS_REQUIRE_REVIEW')
    # Kept only in memory for the before/after equality check. Account/grants
    # and their fingerprint are not added to a batch result or journal.
    return {'policy':TRIGGER_GUARD_POLICY,'schema':schema,'table':table,
            'proof_sha256':sha(json.dumps({'account':account,'grants':sorted(normalized)},
                                         sort_keys=True,separators=(',',':')).encode()),
            'visible_trigger_count':0}

def outside_repo(path: Path, must_exist: bool = False) -> Path:
    p = path.resolve()
    if p == ROOT or ROOT in p.parents:
        raise Stop('PRIVATE_PATH_INSIDE_REPOSITORY')
    if must_exist and not p.is_file():
        raise Stop('PRIVATE_INPUT_NOT_REGULAR')
    return p

def tokens(expr: str) -> list[str]:
    """MySQL scalar CSV, without calling a SQL evaluator."""
    fields, start, quoted, escaped = [], 0, False, False
    for i, c in enumerate(expr):
        if quoted:
            if escaped: escaped = False
            elif c == '\\': escaped = True
            elif c == "'": quoted = False
        elif c == "'": quoted = True
        elif c == ',': fields.append(expr[start:i].strip()); start = i + 1
    fields.append(expr[start:].strip())
    if quoted or not fields or any(not x for x in fields):
        raise Stop('UNBALANCED_SQL_VALUES')
    for x in fields:
        if x == 'NULL' or NUM.fullmatch(x): continue
        if len(x) < 2 or x[0] != "'" or x[-1] != "'":
            raise Stop('NON_LITERAL_SQL_VALUE')
        decode_sql(x)
    return fields

def decode_sql(raw: str):
    if raw == 'NULL': return None
    if NUM.fullmatch(raw):
        try: return Decimal(raw)
        except InvalidOperation: raise Stop('INVALID_DECIMAL')
    if not raw.startswith("'") or not raw.endswith("'"):
        raise Stop('INVALID_SQL_STRING')
    value = raw[1:-1]
    result, i = [], 0
    escapes = {'0': '\0', 'n': '\n', 'r': '\r', 't': '\t',
               'b': '\b', 'Z': '\x1a', "'": "'", '"': '"', '\\': '\\'}
    while i < len(value):
        c = value[i]
        if c == '\\':
            if i + 1 >= len(value): raise Stop('TRAILING_ESCAPE')
            i += 1; result.append(escapes.get(value[i], value[i]))
        elif c == "'":
            if i + 1 < len(value) and value[i+1] == "'":
                result.append("'"); i += 1
            else: raise Stop('UNESCAPED_QUOTE')
        else: result.append(c)
        i += 1
    return ''.join(result)

def key_map(directory: Path) -> dict[str, dict[str, list[str]]]:
    content = json.loads(directory.joinpath('verified_pk_map.json').read_text())
    mapping = content['target_primary_keys']
    mapping['intra_dev'] = {name: ['ID'] for name in (
        'rols','apartats','funcionalitats','codis_errors_intranet',
        'entitats','entitats_resp','pendents','xarxes_dates',
        'motiu_canvi','usuaris','params')}
    return mapping

def source_records(path: Path, mapping: dict):
    raw = outside_repo(path, True).read_text(encoding='utf8')
    use = USE.findall(raw)
    if len(use) != 1 or use[0] not in ALLOWED_SCHEMAS:
        raise Stop('TARGET_SCHEMA_UNVERIFIED')
    schema = use[0]
    found = list(INSERT.finditer(raw))
    if raw.count('INSERT INTO ') != len(found):
        raise Stop('UNRECOGNIZED_OR_TRUNCATED_SQL_INSERT')
    source_hash = sha(raw.encode())
    for match in found:
        name = match['table']
        if (schema,name) in EXCLUDED:
            raise Stop('FISCAL_OR_RUNTIME_TABLE_NOT_ALLOWED')
        pk = mapping.get(schema,{}).get(name)
        if not pk: raise Stop('MISSING_PHYSICAL_PK_CONTRACT:'+schema+'.'+name)
        colstr = match['columns']
        cols = COLS.findall(colstr)
        if not cols or len(cols) != len(set(cols)) or \
                ', '.join(safe_identifier(x) for x in cols) != colstr:
            raise Stop('INVALID_COLUMN_NAMES')
        vals = tokens(match['values'])
        if len(vals) != len(cols) or not set(pk).issubset(cols):
            raise Stop('VALUES_OR_PK_SHAPE')
        fields = dict(zip(cols, vals))
        administrative_shape(schema,name,cols)
        expected = ' AND '.join('t.'+safe_identifier(k)+' = '+fields[k] for k in pk)
        if match['guard'] != expected or any(fields[k] == 'NULL' for k in pk):
            raise Stop('UNVERIFIED_OR_NULL_SOURCE_PK')
        if schema == 'intra_dev' and name == 'usuaris' and fields.get('PASSWORD') != "''":
            raise Stop('CREDENTIAL_VALUE_NOT_INERT')
        if schema == 'intra_dev' and name == 'params' and fields.get('VALOR') != "''":
            raise Stop('CONFIG_VALUE_NOT_INERT')
        yield schema,name,cols,pk,vals,source_hash

def prepare(source_dir: Path, output: Path, directory: Path, batch_size: int):
    if not 1 <= batch_size <= 1000: raise Stop('BATCH_SIZE_OUT_OF_RANGE')
    source_dir = outside_repo(source_dir)
    dest = outside_repo(output)
    if dest.exists(): raise Stop('PRIVATE_OUTPUT_ALREADY_EXISTS')
    mapping = key_map(directory)
    pending,seen,source_files = {},set(),{}
    inputs = sorted(p for p in source_dir.rglob('*.sql') if p.is_file())
    # Verify the private generator's own SHA evidence against the repository.
    baseline_path = directory / 'source_snapshots_2026_10_29.json'
    if not baseline_path.is_file(): raise Stop('PINNED_SOURCE_HASH_MANIFEST_MISSING')
    pinned = json.loads(baseline_path.read_text())['sources']
    commercial = sorted(source_dir.rglob('delta_report.json'))
    intranet = sorted(source_dir.rglob('review_report.json'))
    if not commercial and not intranet:
        raise Stop('PRIVATE_DELTA_PROVENANCE_REPORT_MISSING')
    if len(commercial)>1 or len(intranet)>1: raise Stop('AMBIGUOUS_SOURCE_REPORT')
    unresolved_table_conflicts={}
    if commercial:
        report=json.loads(commercial[0].read_text())
        by_table=report.get('by_table',{})
        if not isinstance(by_table,dict):
            raise Stop('COMMERCIAL_CONFLICT_REPORT_MISSING')
        for name,stats in by_table.items():
            if not isinstance(stats,dict):
                raise Stop('INVALID_COMMERCIAL_CONFLICT_REPORT')
            missing_columns=stats.get('source_columns_absent_in_target_review',0)
            if not isinstance(missing_columns,int) or missing_columns<0:raise Stop('INVALID_COMMERCIAL_SCHEMA_CONFLICT_COUNT')
            count=stats.get('changed_existing',0)
            if isinstance(count,int):count+=missing_columns
            if not isinstance(count,int) or count<0:
                raise Stop('INVALID_COMMERCIAL_CONFLICT_COUNT')
            if count>0:unresolved_table_conflicts[name]=count
        for key in ('legacy_gestio','web_dev','gestio_dev'):
            original=pinned[key]
            if report.get('input_sha256',{}).get(original['filename'])!=original['sha256']:
                raise Stop('COMMERCIAL_DUMP_PROVENANCE_MISMATCH')
    if intranet:
        report=json.loads(intranet[0].read_text())
        intra_counts=report.get('counts',{})
        if not isinstance(intra_counts,dict):
            raise Stop('INTRA_CONFLICT_REPORT_MISSING')
        for label,count in intra_counts.items():
            if label.endswith(':existing_conflict_review'):
                name='intra_dev.'+label.split(':',1)[0]
                if not isinstance(count,int) or count<0:
                    raise Stop('INVALID_INTRA_CONFLICT_COUNT')
                if count>0:unresolved_table_conflicts[name]=count
        if report.get('source_sha256')!=pinned['intranet_original']['sha256'] or \
           report.get('target_sha256')!=pinned['intra_dev']['sha256']:
            raise Stop('INTRA_DUMP_PROVENANCE_MISMATCH')
    trusted_sql={}
    for report_path in commercial+intranet:
        report=json.loads(report_path.read_text(encoding='utf8'))
        hashes=report.get('sql_files_sha256')
        if not isinstance(hashes,dict):
            raise Stop('SOURCE_SQL_SHA_MANIFEST_MISSING')
        for relative,digest in hashes.items():
            candidate=(report_path.parent/relative).resolve()
            if not HEX.fullmatch(digest) or source_dir not in candidate.parents or \
                candidate in trusted_sql or candidate.is_symlink():
                raise Stop('UNSAFE_OR_DUPLICATE_SOURCE_SQL_SHA')
            trusted_sql[candidate]=digest
    if set(trusted_sql)!=set(x.resolve() for x in inputs):
        raise Stop('SOURCE_SQL_FILE_SET_DIFFERS_FROM_REPORT')
    skipped=[]
    for file in inputs:
        if file.is_symlink():raise Stop('SOURCE_SQL_SYMLINK_REFUSED')
        if sha(file.read_bytes())!=trusted_sql[file.resolve()]:
            raise Stop('SOURCE_SQL_SHA_MISMATCH')
        if file.name.endswith('_CANDIDATE.sql'):
            skipped.append(file.name)
            continue
        for schema,table,cols,pk,vals,file_hash in source_records(file,mapping):
            name=schema+'.'+table
            key=tuple(vals[cols.index(x)] for x in pk)
            if (name,key) in seen: raise Stop('DUPLICATE_SOURCE_PRIMARY_KEY')
            seen.add((name,key))
            if name not in pending:pending[name]=[]
            if pending[name] and (pending[name][0]['columns'] != cols or pending[name][0]['pk'] != pk):
                raise Stop('COLUMN_LAYOUT_CHANGED_IN_SOURCE')
            pending[name].append({'columns':cols,'pk':pk,'values':vals})
        if sha(file.read_bytes())!=trusted_sql[file.resolve()]:
            raise Stop('SOURCE_SQL_CHANGED_DURING_PREPARATION')
        source_files[str(file.relative_to(source_dir))]=trusted_sql[file.resolve()]
    dest.mkdir(parents=True,mode=0o700)
    batches=[]
    for name,rows in sorted(pending.items()):
        schema,table=name.split('.',1)
        for off in range(0,len(rows),batch_size):
            slice_rows=rows[off:off+batch_size]
            batch_id=len(batches)+1
            relative=f'{schema}/{table}/batch-{(off//batch_size)+1:05}.jsonl'
            path=dest/relative;path.parent.mkdir(parents=True,exist_ok=True)
            payload=''.join(json.dumps(x,ensure_ascii=False,separators=(',',':'))+'\n' for x in slice_rows)
            with path.open('x',encoding='utf8') as out:out.write(payload)
            os.chmod(path,0o600)
            batches.append({'id':batch_id,'schema':schema,'table':table,
                'kind':'REVIEW' if (schema,table) in SENSITIVE else 'CORE',
                'file':relative,'sha256':sha(payload.encode()),
                'rows':len(slice_rows),
                'unresolved_snapshot_conflicts':unresolved_table_conflicts.get(name,0)})
    manifest={'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1',
      'status':'PREPARED_NOT_EXECUTED','source_file_sha256':source_files,
      'total_rows':len(seen),'batch_size':batch_size,'batches':batches,
      'excluded_review_candidate_files':skipped,
      'unresolved_source_vs_dest_conflicts':unresolved_table_conflicts,
      'uc011_data_migrated':False,'no_implicit_permissions':True}
    (dest/'manifest.json').write_text(json.dumps(manifest,indent=2)+'\n',encoding='utf8')
    os.chmod(dest/'manifest.json',0o600)
    return {'batches':len(batches),'rows':len(seen),'targets':len(pending)}

def time_microseconds(value):
    """Normalize MySQL TIME exactly, including negative and >24-hour values."""
    if isinstance(value, dt.timedelta):
        return ((value.days * 86400 + value.seconds) * 1000000 + value.microseconds)
    if isinstance(value, dt.time):
        if value.tzinfo is not None:raise ValueError('TIME_WITH_ZONE_NOT_SUPPORTED')
        return ((value.hour * 3600 + value.minute * 60 + value.second) * 1000000 + value.microsecond)
    if not isinstance(value, str):raise ValueError('INVALID_TIME_LITERAL')
    match=re.fullmatch(r'(-?)(\d{1,3}):([0-5]\d):([0-5]\d)(?:\.(\d{1,6}))?',value)
    if not match or int(match[2])>838:raise ValueError('INVALID_TIME_LITERAL')
    amount=((int(match[2])*3600 + int(match[3])*60 + int(match[4]))*1000000
            + int((match[5] or '').ljust(6,'0') or '0'))
    return -amount if match[1] else amount

def temporal_match(actual, expected):
    """Compare typed temporal values without losing microseconds or UTC semantics.

    PyMySQL returns DATETIME/TIMESTAMP as naive datetime and TIME as timedelta.
    Zero microseconds may be rendered without a fraction by Python, while dumps
    retain .000000. Plain VARCHAR strings deliberately keep byte comparisons.
    """
    try:
        if isinstance(actual,dt.datetime):
            if isinstance(expected,str):
                if not re.fullmatch(r'\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?',expected):return False
                expected=dt.datetime.fromisoformat(expected)
            return (isinstance(expected,dt.datetime) and actual.tzinfo is None
                    and expected.tzinfo is None and actual==expected)
        if isinstance(actual,dt.date):
            if isinstance(expected,str):
                if not re.fullmatch(r'\d{4}-\d{2}-\d{2}',expected):return False
                expected=dt.date.fromisoformat(expected)
            return type(expected) is dt.date and actual==expected
        if isinstance(actual,(dt.time,dt.timedelta)):
            return time_microseconds(actual)==time_microseconds(expected)
    except (ValueError,TypeError,OverflowError):
        return False
    return False

def contextual_date_match(actual,expected,metadata):
    """Normalize zero-date fractions only when the physical SQL type proves it.

    Invalid/zero dates are returned as strings by PyMySQL. Matching their exact
    prefix and padded fractional value preserves them without treating arbitrary
    date-looking VARCHAR values as temporal data.
    """
    dtype=str(metadata.get('DATA_TYPE','')).lower()
    if dtype=='date':
        if isinstance(actual,str):
            return (isinstance(expected,str) and
                    re.fullmatch(r'\d{4}-\d{2}-\d{2}',actual) is not None and actual==expected)
        return type(actual) is dt.date and temporal_match(actual,expected)
    precision=metadata.get('DATETIME_PRECISION')
    if type(precision) is not int or not 0<=precision<=6:return False
    scale=10**(6-precision)
    if isinstance(actual,dt.datetime):
        return actual.microsecond%scale==0 and temporal_match(actual,expected)
    if not isinstance(actual,str) or not isinstance(expected,str):return False
    pattern=r'(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?'
    stored=re.fullmatch(pattern,actual);wanted=re.fullmatch(pattern,expected)
    if not stored or not wanted or stored[1]!=wanted[1]:return False
    stored_us=int((stored[2] or '').ljust(6,'0') or '0')
    wanted_us=int((wanted[2] or '').ljust(6,'0') or '0')
    return stored_us==wanted_us and stored_us%scale==0 and wanted_us%scale==0

def verify_row_match(actual: dict, columns: list[str], expected: list, column_types=None):
    """Fail closed if MySQL normalizations are not demonstrably equivalent."""
    for col,value in zip(columns,expected):
        old=actual.get(col)
        if old is None and value is None: continue
        if old is None or value is None: return False
        metadata=(column_types or {}).get(col,{})
        if str(metadata.get('DATA_TYPE','')).lower() in ('date','datetime','timestamp'):
            if not contextual_date_match(old,value,metadata):return False
        elif isinstance(old,(int,float,Decimal)) and isinstance(value,Decimal):
            if Decimal(str(old)) != value: return False
        elif isinstance(old,(dt.datetime,dt.date,dt.time,dt.timedelta)):
            if not temporal_match(old,value): return False
        elif isinstance(old,(bytes,bytearray)):
            if old != str(value).encode('utf8'): return False
        elif str(old) != str(value): return False
    return True

def journal(path: Path,record: dict):
    # No PK, SQL literals, customer names or credentials in logs.
    line=json.dumps(record,sort_keys=True,separators=(',',':'))+'\n'
    with path.open('a',encoding='utf8') as out:
        out.write(line);out.flush();os.fsync(out.fileno())
    os.chmod(path,0o600)

def select_batches(batches, only_tables):
    """Select complete tables without editing the immutable package or authority index."""
    known=set();ids=set()
    for item in batches:
        if not isinstance(item,dict) or not isinstance(item.get('id'),int) or item['id'] in ids:
            raise Stop('DUPLICATED_OR_INVALID_BATCH_ID')
        ids.add(item['id'])
        schema=item.get('schema');table=item.get('table');rows=item.get('rows')
        if schema not in ALLOWED_SCHEMAS or not isinstance(table,str) or not IDENT.fullmatch(table):
            raise Stop('INVALID_BATCH_TARGET')
        if not isinstance(rows,int) or rows<1:raise Stop('INVALID_BATCH_ROW_COUNT')
        known.add(schema+'.'+table)
    if only_tables is None:
        chosen=known
    else:
        if not isinstance(only_tables,(list,tuple,set,frozenset)) or not only_tables or \
           any(not isinstance(name,str) for name in only_tables):
            raise Stop('INVALID_TABLE_SELECTION')
        chosen=set(only_tables)
        if not chosen.issubset(known):raise Stop('SELECTED_TABLE_NOT_IN_PACKAGE')
    selected=[item for item in batches if item['schema']+'.'+item['table'] in chosen]
    selected_ids={item['id'] for item in selected}
    excluded=[item for item in batches if item['id'] not in selected_ids]
    report={'selection_applied':only_tables is not None,'selected_tables':sorted(chosen),
            'selected_batch_count':len(selected),'selected_row_count':sum(item['rows'] for item in selected),
            'excluded_batch_count':len(excluded),'excluded_row_count':sum(item['rows'] for item in excluded)}
    return selected,report


def load_conflict_review(bundle, path=None, expected_sha256=None):
    """A reviewed reconstruction contract, never a trusted resolved=true flag."""
    if path is None and expected_sha256 is None:return None
    if path is None or expected_sha256 is None:raise Stop('CONFLICT_REVIEW_PATH_AND_SHA_REQUIRED')
    import snapshot_conflict_resolution as conflicts
    try:
        return conflicts.load_review(path,expected_sha256,bundle)
    except (conflicts.Stop,conflicts.commercial.Stop,OSError,ValueError,KeyError,TypeError):
        raise Stop('SNAPSHOT_CONFLICT_REVIEW_BLOCKED') from None


def load_source_update_plan(bundle, path=None, expected_sha256=None):
    if path is None and expected_sha256 is None:return None
    if path is None or expected_sha256 is None:raise Stop('SOURCE_UPDATE_PATH_AND_SHA_REQUIRED')
    import source_authoritative_updates as updates
    try:
        return updates.load(path,expected_sha256,bundle)
    except (RuntimeError,OSError,ValueError,KeyError,TypeError):
        raise Stop('SOURCE_UPDATE_PLAN_BLOCKED') from None


def check_source_update_plan(plan):
    try:plan.assert_unchanged()
    except (RuntimeError,OSError,ValueError):
        raise Stop('SOURCE_UPDATE_PLAN_CHANGED_DURING_EXECUTION') from None


def load_administrative_copy_plan(bundle, expected_manifest_sha256):
    """Use the existing invoice comparator's reconstructed, separate profile.

    Generic nonfiscal manifests and their invoice exclusion remain unchanged.
    The loader must qualify every batch and record, not merely a selection.
    """
    if not isinstance(expected_manifest_sha256,str) or HEX.fullmatch(expected_manifest_sha256) is None:
        raise Stop('ADMINISTRATIVE_COPY_EXTERNAL_MANIFEST_SHA_REQUIRED')
    import reconcile_administrative_invoice_history as administrative
    try:
        return administrative.load_missing_copy_bundle(bundle,expected_manifest_sha256)
    except (RuntimeError,OSError,ValueError,KeyError,TypeError):
        raise Stop('ADMINISTRATIVE_COPY_SOURCE_RECONSTRUCTION_BLOCKED') from None


def check_administrative_copy_plan(plan):
    try:plan.assert_unchanged()
    except (RuntimeError,OSError,ValueError,KeyError,TypeError):
        raise Stop('ADMINISTRATIVE_COPY_PLAN_CHANGED_DURING_EXECUTION') from None


def administrative_copy_journal(path, record):
    """Append the separate profile journal without following links."""
    if not hasattr(os,'O_NOFOLLOW'):
        raise Stop('ADMINISTRATIVE_COPY_SECURE_JOURNAL_UNAVAILABLE')
    fd=os.open(path,os.O_WRONLY|os.O_APPEND|os.O_CREAT|os.O_NOFOLLOW,0o600)
    try:
        metadata=os.fstat(fd)
        if not stat.S_ISREG(metadata.st_mode) or metadata.st_nlink!=1 or stat.S_IMODE(metadata.st_mode)!=0o600:
            raise Stop('ADMINISTRATIVE_COPY_JOURNAL_UNSAFE')
        raw=(json.dumps(record,sort_keys=True,separators=(',',':'))+'\n').encode('utf8')
        with os.fdopen(fd,'ab') as stream:
            fd=None
            stream.write(raw);stream.flush();os.fsync(stream.fileno())
    finally:
        if fd is not None:os.close(fd)


def source_update_row(cur, table, record, mode, column_types, physical_columns, automatic_columns):
    """CAS against the reviewed before image; preserve every other live field."""
    cols=record['columns'];pk=record['pk'];changed=record['update_columns']
    before=[decode_sql(value) for value in record['before_values']]
    after=[decode_sql(value) for value in record['after_values']]
    lookup=tuple(before[cols.index(column)] for column in pk)
    key_sql=' AND '.join(safe_identifier(column)+'=%s' for column in pk)
    query='SELECT * FROM '+safe_identifier(table)+' WHERE '+key_sql+(' FOR UPDATE' if mode=='apply' else '')
    cur.execute(query,lookup)
    current=cur.fetchone()
    if current is None:
        if mode=='dry-run':return 'missing'
        raise Stop('SOURCE_UPDATE_ROW_ABSENT')
    if set(current)!=set(physical_columns):raise Stop('SOURCE_UPDATE_FULL_ROW_LAYOUT_DIFFERENT')
    if verify_row_match(current,cols,after,column_types):return 'already'
    if not verify_row_match(current,cols,before,column_types):
        if mode=='dry-run':return 'divergent'
        raise Stop('SOURCE_UPDATE_BEFORE_IMAGE_CHANGED')
    if mode=='verify':raise Stop('SOURCE_UPDATE_NOT_YET_APPLIED')
    if mode=='dry-run':return 'pending'
    assignments=[safe_identifier(column)+'=%s' for column in changed]
    # MySQL otherwise modifies ON UPDATE timestamps even when omitted from SET.
    assignments += [safe_identifier(column)+'='+safe_identifier(column)
                    for column in automatic_columns if column not in changed]
    parameters=tuple(after[cols.index(column)] for column in changed)+lookup
    cur.execute('UPDATE '+safe_identifier(table)+' SET '+','.join(assignments)+' WHERE '+key_sql,parameters)
    if cur.rowcount!=1:raise Stop('SOURCE_UPDATE_COUNT_DIFFERENT')
    cur.execute(query,lookup)
    saved=cur.fetchone()
    if saved is None or set(saved)!=set(current) or not verify_row_match(
            saved,changed,[after[cols.index(column)] for column in changed],column_types) or any(
                saved[column]!=value for column,value in current.items() if column not in changed):
        raise Stop('SOURCE_UPDATE_FULL_READBACK_DIFFERENT')
    return 'updated'


def database_routes(schemas, *, lab_schema_map=None, environment=None):
    """Resolve every selected endpoint before connecting; never publish profiles.

    Both hosting profile forms require HOST, USER, PASSWORD and SERVER_UUID;
    PORT defaults to3306. Any scoped prefix selects this mode for all schemas, with
    no field or schema fallback to the legacy shared profile. The environment
    is captured once so later batches keep the same reviewed route.
    """
    env = dict(os.environ if environment is None else environment)
    selected = set(schemas)
    if not selected or not selected.issubset(ALLOWED_SCHEMAS):
        raise Stop('INVALID_SELECTED_DATABASE_SCHEMAS')
    scoped = any(name.startswith(prefix) for name in env
                 for prefix in SCHEMA_DB_PREFIXES.values())
    socket = env.get('PRISMA_MIGRATION_DB_SOCKET')
    if scoped and (socket or lab_schema_map is not None):
        raise Stop('SCOPED_DATABASE_PROFILES_CANNOT_MIX_WITH_LAB_SOCKET')

    def port(raw):
        if not isinstance(raw, str) or re.fullmatch(r'[0-9]{1,5}', raw) is None or \
                not 1 <= int(raw) <= 65535:
            raise Stop('INVALID_PRIVATE_DB_PORT')
        return int(raw)

    if scoped:
        supported = {'HOST', 'USER', 'PASSWORD', 'PORT', 'SERVER_UUID'}
        if any(name[len(prefix):] not in supported for name in env
               for prefix in SCHEMA_DB_PREFIXES.values() if name.startswith(prefix)):
            raise Stop('SCOPED_DATABASE_PROFILE_FIELD_UNSUPPORTED')
        routes = {}
        for schema in sorted(selected):
            prefix = SCHEMA_DB_PREFIXES[schema]
            fields = {name: env.get(prefix + name) for name in ('HOST', 'USER', 'PASSWORD', 'SERVER_UUID')}
            if any(not isinstance(value, str) or not value for value in fields.values()):
                raise Stop('SCOPED_DATABASE_PROFILE_INCOMPLETE')
            if SERVER_UUID.fullmatch(fields['SERVER_UUID']) is None:
                raise Stop('SCOPED_DATABASE_SERVER_UUID_INVALID')
            routes[schema] = {'host': fields['HOST'], 'user': fields['USER'],
                              'password': fields['PASSWORD'],
                              'port': port(env.get(prefix + 'PORT', '3306')),
                              'expected_server_uuid': fields['SERVER_UUID'].lower()}
        return routes

    host = env.get('PRISMA_MIGRATION_DB_HOST', '')
    user = env.get('PRISMA_MIGRATION_DB_USER', '')
    password = env.get('PRISMA_MIGRATION_DB_PASSWORD', '')
    if lab_schema_map is not None:
        if not socket or not isinstance(lab_schema_map, dict) or not lab_schema_map or \
                any(key not in ALLOWED_SCHEMAS or not isinstance(value, str) or
                    re.fullmatch(r'migration_lab_[A-Za-z0-9_]+', value) is None
                    for key, value in lab_schema_map.items()) or not selected.issubset(lab_schema_map):
            raise Stop('INVALID_LOCAL_LAB_SCHEMA_MAP')
        user = 'root'
        password = ''
    elif socket:
        raise Stop('SOCKET_REQUIRES_EXPLICIT_LAB_SCHEMA_MAP')
    elif not host or not user or not password:
        raise Stop('MISSING_PRIVATE_DB_CREDENTIALS')
    expected_server_uuid = None
    if lab_schema_map is None:
        server_uuid = env.get('PRISMA_MIGRATION_DB_SERVER_UUID')
        if not isinstance(server_uuid, str) or not server_uuid:
            raise Stop('GLOBAL_DATABASE_SERVER_UUID_REQUIRED')
        if SERVER_UUID.fullmatch(server_uuid) is None:
            raise Stop('GLOBAL_DATABASE_SERVER_UUID_INVALID')
        expected_server_uuid = server_uuid.lower()
    shared = {'host': host or 'localhost', 'user': user, 'password': password,
              'port': port(env.get('PRISMA_MIGRATION_DB_PORT', '3306')),
              'expected_server_uuid': expected_server_uuid}
    if lab_schema_map is not None:
        shared['unix_socket'] = socket
    return {schema: dict(shared) for schema in sorted(selected)}


def process(bundle: Path, mode: str, confirmation: str | None, max_batches: int, *,
            lab_schema_map=None, only_tables=None, conflict_review=None,
            expected_conflict_review_sha256=None, update_plan=None,
            expected_update_plan_sha256=None, administrative_copy=False,
            expected_administrative_manifest_sha256=None):
    if administrative_copy:
        raw_bundle=Path(bundle).absolute()
        if any(path.is_symlink() for path in (raw_bundle,*raw_bundle.parents)):
            raise Stop('ADMINISTRATIVE_COPY_BUNDLE_SYMLINK_REFUSED')
    bundle=outside_repo(bundle)
    manifest_path=bundle/'manifest.json'
    if manifest_path.is_symlink():raise Stop('BATCH_MANIFEST_SYMLINK_REFUSED')
    manifest_raw=manifest_path.read_bytes()
    manifest_sha256=sha(manifest_raw)
    copy_plan=None
    if type(administrative_copy) is not bool or \
            administrative_copy != (expected_administrative_manifest_sha256 is not None):
        raise Stop('ADMINISTRATIVE_COPY_FLAG_AND_EXTERNAL_SHA_REQUIRED')
    if administrative_copy:
        if any(value is not None for value in (conflict_review,expected_conflict_review_sha256,
                                               update_plan,expected_update_plan_sha256)):
            raise Stop('ADMINISTRATIVE_COPY_CANNOT_MIX_WITH_OTHER_OPERATIONS')
        copy_plan=load_administrative_copy_plan(bundle,expected_administrative_manifest_sha256)
        manifest=copy_plan.manifest
        if manifest.get('format')!='PRISMA_ADMINISTRATIVE_INVOICE_COPY_BATCHES_V1':
            raise Stop('ADMINISTRATIVE_COPY_PROFILE_REQUIRED')
        check_administrative_copy_plan(copy_plan)
    else:
        manifest=json.loads(manifest_raw)
        if manifest.get('format')!='PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1':
            raise Stop('INVALID_PACKAGE_MANIFEST')
    batches=manifest.get('batches')
    if not isinstance(batches,list) or len(batches)>10000:
        raise Stop('INVALID_BATCH_INDEX')
    if administrative_copy and any(not isinstance(item,dict) or
            item.get('schema')!='gestio_dev' or item.get('table')!='factures' or
            item.get('kind')!='REVIEW' for item in batches):
        raise Stop('ADMINISTRATIVE_COPY_TARGET_OUT_OF_SCOPE')
    updating=update_plan is not None or expected_update_plan_sha256 is not None
    expected_confirmation='APPLY_REVIEWED_NONFISCAL_SOURCE_UPDATES' if updating else 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES'
    if administrative_copy:expected_confirmation='APPLY_REVIEWED_ADMINISTRATIVE_INVOICE_COPY'
    if mode=='apply' and confirmation!=expected_confirmation:
        raise Stop('EXPLICIT_APPLY_CONFIRMATION_REQUIRED')
    if mode not in ('verify','apply','dry-run'):raise Stop('MODE_NOT_SUPPORTED')
    if mode=='apply' and os.getenv('PRISMA_MIGRATION_DEV_APPROVED')!='YES':
        raise Stop('DEV_MIGRATION_APPROVAL_ENV_REQUIRED')
    if administrative_copy and mode=='apply' and \
            os.getenv('PRISMA_MIGRATION_ADMINISTRATIVE_INVOICE_COPY_APPROVED')!='YES':
        raise Stop('ADMINISTRATIVE_INVOICE_COPY_APPROVAL_ENV_REQUIRED')
    if administrative_copy and mode=='apply' and \
            os.getenv('PRISMA_MIGRATION_FACTURES_WRITERS_QUIESCED')!='YES':
        raise Stop('ADMINISTRATIVE_INVOICE_COPY_WRITERS_QUIESCENCE_REQUIRED')
    if max_batches < 0:raise Stop('INVALID_BATCH_LIMIT')
    authority_index=manifest.get('unresolved_source_vs_dest_conflicts',{})
    if not isinstance(authority_index,dict) or any(not isinstance(k,str) or type(v) is not int or v<0
            for k,v in authority_index.items()):raise Stop('INVALID_PACKAGE_AUTHORITY_INDEX')
    if updating and (conflict_review is not None or expected_conflict_review_sha256 is not None):
        raise Stop('SOURCE_UPDATE_AND_CONFLICT_REVIEW_ARE_DISTINCT_OPERATIONS')
    source_updates=load_source_update_plan(bundle,update_plan,expected_update_plan_sha256)
    if source_updates is not None:
        batches=[]
        for name,records in source_updates.grouped_records().items():
            schema,table=name.split('.',1)
            payload=json.dumps(records,ensure_ascii=False,separators=(',',':')).encode()
            batches.append({'id':len(batches)+1,'schema':schema,'table':table,
                'kind':'REVIEW' if (schema,table) in SENSITIVE else 'CORE',
                'sha256':sha(payload),'rows':len(records),'_update_records':records,
                'unresolved_snapshot_conflicts':authority_index.get(name,0)})
    selected,selection=select_batches(batches,only_tables)
    resolution=load_conflict_review(bundle,conflict_review,expected_conflict_review_sha256)
    if resolution is not None and resolution.binding['batch_manifest_sha256']!=manifest_sha256:
        raise Stop('CONFLICT_REVIEW_BATCH_MANIFEST_DIFFERS')
    if manifest_path.read_bytes()!=manifest_raw:
        raise Stop('BATCH_MANIFEST_CHANGED_DURING_REVIEW')
    if not batches:
        if copy_plan is not None:check_administrative_copy_plan(copy_plan)
        return {'mode':mode,'batches_verified':0,'new_batches':0,'resumed_verified_batches':0,
                'inserted':0,'already_present':0,'missing':0,'divergent':0,
                'review_required':any(authority_index.values()),'all_batches_visited':True,
                'all_selected_batches_visited':True,'no_rows_in_package':True,
                'target_identity':{},
                'initial_snapshot_conflict_rows':sum(authority_index.values()),
                'verified_matching_snapshot_conflict_rows':0,
                'selected_unresolved_snapshot_conflict_rows':0,
                'selected_review_required':False,
                'conflict_review':None if resolution is None else resolution.binding,
                'unresolved_snapshot_conflict_rows':sum(authority_index.values()),
                **({'operation':'ADMINISTRATIVE_INVOICE_COPY_V1','administrative_copy':copy_plan.binding,
                    'sif_data_modified':False,'fiscal_import_authorized':False} if copy_plan is not None else {}),
                **selection}
    routes=database_routes({item['schema'] for item in selected},lab_schema_map=lab_schema_map)
    try:import pymysql
    except ImportError:raise Stop('PYMYSQL_REQUIRED_ONLY_FOR_MYSQL_MODE')
    journal_path=bundle/('source_update_execution_log.jsonl' if updating else 'batch_execution_log.jsonl')
    if administrative_copy:
        journal_path=bundle/'administrative_invoice_copy_execution_log.jsonl'
        if os.path.lexists(journal_path):
            metadata=journal_path.lstat()
            if not stat.S_ISREG(metadata.st_mode) or metadata.st_nlink!=1 or stat.S_IMODE(metadata.st_mode)!=0o600:
                raise Stop('ADMINISTRATIVE_COPY_JOURNAL_UNSAFE')
    write_journal=administrative_copy_journal if administrative_copy else journal
    done=0; inserted=0; skipped=0; new_batches=0; resumed=0; missing=0; divergent=0
    updated=0;pending_updates=0
    committed={}
    administrative_batch_hashes={item['id']:item['sha256'] for item in batches} if administrative_copy else {}
    if journal_path.is_file():
        for line in journal_path.read_text(encoding='utf8').splitlines():
            status=json.loads(line)
            if administrative_copy:
                if not isinstance(status,dict) or status.get('operation')!='ADMINISTRATIVE_INVOICE_COPY_V1' or \
                        status.get('administrative_manifest_sha256')!=manifest_sha256 or \
                        type(status.get('batch_id')) is not int or \
                        status['batch_id'] not in administrative_batch_hashes or \
                        status.get('sha256')!=administrative_batch_hashes[status['batch_id']] or \
                        status.get('status') not in ('DRY_RUN','RESUME_VERIFIED','VERIFIED','COMMITTED','REVIEW_REQUIRED'):
                    raise Stop('ADMINISTRATIVE_COPY_JOURNAL_BINDING_DIFFERS')
            if updating and (status.get('operation')!='SOURCE_UPDATE_V1' or
                            status.get('update_plan_sha256')!=source_updates.binding['plan_sha256']):continue
            if status.get('status') in ('COMMITTED','RESUME_VERIFIED'):
                key=status.get('batch_id')
                if key in committed and committed[key]!=status.get('sha256'):
                    raise Stop('CONFLICTING_PRIVATE_JOURNAL_HASH')
                committed[key]=status.get('sha256')
    approved_targets=key_map(Path(__file__).resolve().parent)
    if administrative_copy:approved_targets={'gestio_dev':{'factures':['id']}}
    visited=set();target_identity={};verified_conflicts={}
    for item in selected:
        if copy_plan is not None:check_administrative_copy_plan(copy_plan)
        if source_updates is not None:check_source_update_plan(source_updates)
        if manifest_path.is_symlink() or manifest_path.read_bytes()!=manifest_raw:
            raise Stop('BATCH_MANIFEST_CHANGED_DURING_EXECUTION')
        if item.get('id') in visited or not isinstance(item.get('id'),int):
            raise Stop('DUPLICATED_BATCH_ID')
        visited.add(item['id'])
        if max_batches and new_batches>=max_batches:break
        schema=item['schema'];table=item['table']
        if schema not in ALLOWED_SCHEMAS or ((schema,table) in EXCLUDED and not administrative_copy) or \
           table not in approved_targets.get(schema,{}):
            raise Stop('BATCH_TARGET_OUT_OF_SCOPE')
        classification='REVIEW' if (schema,table) in SENSITIVE else 'CORE'
        if administrative_copy:classification='REVIEW'
        if item.get('kind')!=classification:raise Stop('BATCH_CLASSIFICATION_TAMPERED')
        prior=committed.get(item['id'])
        if prior and prior!=item['sha256']:raise Stop('JOURNAL_PACKAGE_SHA_MISMATCH')
        effective='verify' if prior and mode!='dry-run' else mode
        count=item.get('unresolved_snapshot_conflicts',0)
        conflict_index=manifest.get('unresolved_source_vs_dest_conflicts',{})
        if not isinstance(conflict_index,dict) or not isinstance(count,int) or count<0:
            raise Stop('BATCH_CONFLICT_COUNT_TAMPERED')
        if count != conflict_index.get(schema+'.'+table,0):
            raise Stop('BATCH_CONFLICT_COUNT_TAMPERED')
        if not updating and effective=='apply' and count>0 and (resolution is None or schema+'.'+table not in resolution.tables):
            raise Stop('UNRESOLVED_TABLE_AUTHORITY_CONFLICTS')
        if effective=='apply' and item.get('kind')=='REVIEW' and \
            os.getenv('PRISMA_MIGRATION_REVIEWED_DATA_APPROVED')!='YES':
            raise Stop('SENSITIVE_NONFISCAL_REVIEW_APPROVAL_REQUIRED')
        if updating:records=item['_update_records']
        else:
            relative=Path(item['file'])
            source=(bundle/relative).resolve()
            if relative.is_absolute() or bundle not in source.parents or source.is_symlink():
                raise Stop('UNSAFE_BATCH_PATH')
            if not source.is_file() or not HEX.fullmatch(item.get('sha256','')) or \
               sha(source.read_bytes())!=item['sha256']:
                raise Stop('BATCH_CONTENT_SHA_MISMATCH')
            records=[json.loads(line) for line in source.read_text().splitlines() if line.strip()]
        if len(records)!=item['rows']:raise Stop('BATCH_ROW_COUNT_MISMATCH')
        if copy_plan is not None:
            try:
                for record in records:copy_plan.validate_record(record)
            except (RuntimeError,OSError,ValueError,KeyError,TypeError):
                raise Stop('ADMINISTRATIVE_COPY_RECORD_RECONSTRUCTION_DIFFERS') from None
        target_schema=lab_schema_map.get(schema) if lab_schema_map is not None else schema
        if not target_schema:raise Stop('MISSING_LAB_SCHEMA_MAPPING')
        db=None;lock_acquired=False
        lock_name='prisma:nf:'+hashlib.sha256((target_schema+'.'+table).encode()).hexdigest()[:30]
        try:
            # phpMyAdmin exports use SET time_zone='+00:00'. A same-session
            # readback alone cannot detect a TIMESTAMP shifted by a local zone.
            route=routes[schema]
            # Own this connection's import policy in DEV as in LAB. Session
            # settings from PDO/phpMyAdmin do not reach a new PyMySQL session.
            # Exact historic-copy policy preserves zero IDs and zero dates;
            # strict conversion and the read-back guards below stay enabled.
            connection_options={'init_command':
                "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', time_zone='+00:00'"}
            if lab_schema_map is not None:
                connection_options['unix_socket']=route['unix_socket']
            if administrative_copy:
                connection_options['init_command']+=", transaction_isolation='REPEATABLE-READ'"
            db=pymysql.connect(host=route['host'],port=route['port'],
                user=route['user'],password=route['password'],database=target_schema,autocommit=False,
                charset='utf8mb4',cursorclass=pymysql.cursors.DictCursor,
                connect_timeout=8,read_timeout=30,write_timeout=30,**connection_options)
            with db.cursor() as cur:
                cur.execute('SELECT DATABASE() AS name, @@server_uuid AS server_uuid, @@SESSION.sql_mode AS mode, '
                            '@@SESSION.foreign_key_checks AS fk, @@SESSION.unique_checks AS uq, '
                            '@@SESSION.time_zone AS tz')
                session=cur.fetchone()
                if session['name']!=target_schema or session['fk']!=1 or session['uq']!=1 or session['tz']!='+00:00' or \
                    not {'STRICT_ALL_TABLES','NO_AUTO_VALUE_ON_ZERO'}.issubset(set(session['mode'].split(','))):
                    raise Stop('DATABASE_SESSION_GUARDS_MISSING')
                server_uuid=session.get('server_uuid')
                if not isinstance(server_uuid,str) or SERVER_UUID.fullmatch(server_uuid) is None:
                    raise Stop('TARGET_SERVER_IDENTITY_UNAVAILABLE')
                identity={'schema':target_schema,'server_uuid':server_uuid.lower()}
                if schema in target_identity and target_identity[schema]!=identity:
                    raise Stop('TARGET_SERVER_IDENTITY_CHANGED')
                if route['expected_server_uuid'] is not None and \
                        server_uuid.lower()!=route['expected_server_uuid']:
                    raise Stop('TARGET_SERVER_IDENTITY_DIFFERS_FROM_PROFILE')
                if administrative_copy:
                    cur.execute('SELECT @@SESSION.transaction_isolation AS isolation_level')
                    isolation=cur.fetchone()
                    if not isinstance(isolation,dict) or isolation!={'isolation_level':'REPEATABLE-READ'}:
                        raise Stop('ADMINISTRATIVE_COPY_TRANSACTION_ISOLATION_UNPROVEN')
                target_identity[schema]=identity
                cur.execute('SELECT GET_LOCK(%s,0) AS locked',(lock_name,))
                if cur.fetchone()['locked']!=1:raise Stop('CONCURRENT_MIGRATION_LOCKED')
                lock_acquired=True
                # Open the approved target in an explicit transaction before
                # trusting metadata. Its MDL blocks concurrent ALTER/trigger DDL
                # until COMMIT/ROLLBACK, including on an empty target table.
                db.begin()
                cur.execute('SELECT '+','.join(safe_identifier(c) for c in approved_targets[schema][table])+
                            ' FROM '+safe_identifier(table)+' LIMIT 0')
                if cur.fetchall():raise Stop('TARGET_METADATA_LOCK_READ_RETURNED_ROWS')
                cur.execute('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=%s '
                            'AND TABLE_NAME=%s',(target_schema,table))
                row=cur.fetchone()
                if not row or row['ENGINE']!='InnoDB':raise Stop('TARGET_TABLE_NOT_INNODB')
                if administrative_copy:
                    cur.execute('SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION, COLUMN_DEFAULT, '
                                'IS_NULLABLE, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS '
                                'WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s',(target_schema,table))
                else:
                    cur.execute('SELECT COLUMN_NAME, DATA_TYPE, DATETIME_PRECISION FROM information_schema.COLUMNS '
                                'WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s',(target_schema,table))
                schema_columns=cur.fetchall()
                physical={x['COLUMN_NAME'] for x in schema_columns}
                column_types={x['COLUMN_NAME']:x for x in schema_columns}
                if copy_plan is not None:
                    if len(physical)!=len(schema_columns):
                        raise Stop('ADMINISTRATIVE_COPY_COLUMN_METADATA_AMBIGUOUS')
                    try:copy_plan.validate_metadata(column_types)
                    except (RuntimeError,OSError,ValueError,KeyError,TypeError):
                        raise Stop('ADMINISTRATIVE_COPY_COLUMN_METADATA_DIFFERS') from None
                automatic_columns=[]
                if updating:
                    cur.execute('SELECT COLUMN_NAME, EXTRA, GENERATION_EXPRESSION FROM information_schema.COLUMNS '
                                'WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s',(target_schema,table))
                    writable=cur.fetchall()
                    automatic_columns=[x['COLUMN_NAME'] for x in writable if 'on update' in (x.get('EXTRA') or '').lower()]
                    generated={x['COLUMN_NAME'] for x in writable if x.get('GENERATION_EXPRESSION')}
                if schema=='gestio_dev' and table in ADMINISTRATIVE_LEGACY_COLUMNS:
                    administrative_shape(schema,table,list(physical))
                trigger_proof=runtime_trigger_absence(cur,target_schema,table,
                    administrative=schema=='gestio_dev' and table in ADMINISTRATIVE_LEGACY_COLUMNS)
                cur.execute("SELECT COLUMN_NAME FROM information_schema.STATISTICS "
                  "WHERE TABLE_SCHEMA=%s AND TABLE_NAME=%s AND INDEX_NAME='PRIMARY' "
                  "ORDER BY SEQ_IN_INDEX",(target_schema,table))
                primary=[r['COLUMN_NAME'] for r in cur.fetchall()]
                for record in records:
                    cols=record['columns'];pk=record['pk']
                    values=record['before_values'] if updating else record['values']
                    if len(cols)!=len(set(cols)) or len(values)!=len(cols):
                        raise Stop('INVALID_RECORD_LAYOUT')
                    fields=dict(zip(cols,values))
                    if updating and set(record['update_columns']) & generated:
                        raise Stop('SOURCE_UPDATE_GENERATED_COLUMN_PROTECTED')
                    administrative_shape(schema,table,cols)
                    if schema=='intra_dev' and table=='usuaris' and fields.get('PASSWORD')!="''":
                        raise Stop('CREDENTIAL_VALUE_NOT_INERT')
                    if schema=='intra_dev' and table=='params' and fields.get('VALOR')!="''":
                        raise Stop('CONFIG_VALUE_NOT_INERT')
                    if any(fields.get(k)=='NULL' for k in pk):
                        raise Stop('NULL_SOURCE_PK')
                    if primary!=pk or pk!=approved_targets[schema][table]:
                        raise Stop('PHYSICAL_PRIMARY_KEY_DIFFERENT')
                    if not isinstance(cols,list) or not isinstance(pk,list) or \
                        not set(cols).issubset(physical) or not set(pk).issubset(cols):
                        raise Stop('TARGET_COLUMN_OR_PK_DRIFT')
                if resolution is not None and schema+'.'+table in resolution.tables:
                    proof=resolution.verify_table(cur,schema,table,identity,lock_rows=effective=='apply')
                    if proof.get('initial_conflict_rows')!=count or proof.get('matching_conflict_rows')!=count or \
                       proof.get('target')!=identity:
                        raise Stop('SNAPSHOT_CONFLICT_PROOF_INCOMPLETE')
                    verified_conflicts[schema+'.'+table]=count
                if manifest_path.is_symlink() or manifest_path.read_bytes()!=manifest_raw:
                    raise Stop('BATCH_MANIFEST_CHANGED_BEFORE_ROW_EXECUTION')
                if copy_plan is not None:check_administrative_copy_plan(copy_plan)
                current_inserted=0;current_skipped=0;current_missing=0;current_divergent=0
                current_updated=0;current_pending=0
                for record in records:
                    if updating:
                        outcome=source_update_row(cur,table,record,effective,column_types,physical,automatic_columns)
                        if outcome=='updated':current_updated+=1
                        elif outcome=='already':current_skipped+=1
                        elif outcome=='pending':current_pending+=1
                        elif outcome=='missing':missing+=1;current_missing+=1
                        elif outcome=='divergent':divergent+=1;current_divergent+=1
                        continue
                    cols=record['columns'];pk=record['pk']
                    values=[decode_sql(x) for x in record['values']]
                    lookup={key:values[cols.index(key)] for key in pk}
                    if administrative_copy:
                        row_values=dict(zip(cols,values))
                        cur.execute('SELECT `id` FROM `factures` WHERE `id`<>%s AND `entitat`=%s '
                            'AND (`num`=%s OR (`tipus`=%s AND `any`=%s AND `ordre`=%s)) '
                            'LIMIT 1'+(' FOR UPDATE' if effective=='apply' else ''),
                            (row_values['id'],row_values['entitat'],row_values['num'],
                             row_values['tipus'],row_values['any'],row_values['ordre']))
                        if cur.fetchone() is not None:
                            if effective=='dry-run':
                                divergent+=1;current_divergent+=1
                                continue
                            raise Stop('ADMINISTRATIVE_INVOICE_NUMBER_OR_SEQUENCE_OCCUPIED')
                    key_sql=' AND '.join(safe_identifier(k)+'=%s' for k in pk)
                    select='SELECT '+', '.join(safe_identifier(x) for x in cols)+ \
                        ' FROM '+safe_identifier(table)+' WHERE '+key_sql+(' FOR UPDATE' if effective=='apply' else '')
                    cur.execute(select,tuple(lookup.values()))
                    found=cur.fetchone()
                    if found is not None:
                        if not verify_row_match(found,cols,values,column_types):
                            if effective=='dry-run':
                                divergent+=1;current_divergent+=1
                                continue
                            raise Stop('EXISTING_ROW_DIVERGENT')
                        current_skipped+=1
                    elif effective=='dry-run':missing+=1;current_missing+=1
                    elif effective=='verify':raise Stop('BATCH_ROW_NOT_YET_APPLIED')
                    else:
                        ins='INSERT INTO '+safe_identifier(table)+' ('+','.join(safe_identifier(k) for k in cols)+\
                            ') VALUES ('+','.join(['%s']*len(cols))+')'
                        cur.execute(ins,tuple(values))
                        if cur.rowcount!=1:raise Stop('UNEXPECTED_INSERT_COUNT')
                        # Verify exact stored values in the same transaction.
                        cur.execute(select,tuple(lookup.values()))
                        saved=cur.fetchone()
                        if saved is None or not verify_row_match(saved,cols,values,column_types):
                            raise Stop('INSERT_READBACK_DIFFERENT')
                        current_inserted+=1
                if runtime_trigger_absence(cur,target_schema,table,
                    administrative=schema=='gestio_dev' and table in ADMINISTRATIVE_LEGACY_COLUMNS)!=trigger_proof:
                    raise Stop('RUNTIME_TRIGGER_VISIBILITY_CHANGED_DURING_BATCH')
                if source_updates is not None:
                    check_source_update_plan(source_updates)
                    if manifest_path.is_symlink() or manifest_path.read_bytes()!=manifest_raw:
                        raise Stop('BATCH_MANIFEST_CHANGED_BEFORE_COMMIT')
                if copy_plan is not None:check_administrative_copy_plan(copy_plan)
                if effective=='apply':db.commit()
                else:db.rollback()
                if prior:resumed+=1
                elif effective=='apply':new_batches+=1
                inserted+=current_inserted;skipped+=current_skipped;done+=1
                updated+=current_updated;pending_updates+=current_pending
                if updating:verified_conflicts[schema+'.'+table]=current_updated+current_skipped
                write_journal(journal_path,{'batch_id':item['id'],'schema':schema,'table':table,
                    'sha256':item['sha256'],'status':'DRY_RUN' if mode=='dry-run' else ('RESUME_VERIFIED' if prior else ('VERIFIED' if mode=='verify' else 'COMMITTED')),
                    'inserted':current_inserted,'already_present':current_skipped,
                    'missing':current_missing,'divergent':current_divergent,
                    **({'operation':'SOURCE_UPDATE_V1','update_plan_sha256':source_updates.binding['plan_sha256'],
                        'updated':current_updated,'pending_updates':current_pending} if updating else {}),
                    **({'operation':'ADMINISTRATIVE_INVOICE_COPY_V1',
                        'administrative_manifest_sha256':manifest_sha256} if administrative_copy else {}),
                    'runtime_trigger_guard':TRIGGER_GUARD_POLICY,
                    'runtime_trigger_visibility_qualified':True,'runtime_triggers_observed':0,
                    'conflict_review_sha256':None if resolution is None else resolution.binding['review_sha256'],
                    'verified_matching_snapshot_conflicts':verified_conflicts.get(schema+'.'+table,0),
                    'at':dt.datetime.now(dt.timezone.utc).isoformat()})
        except Exception as exc:
            if db is not None:db.rollback()
            code=exc.args[0] if isinstance(exc,Stop) else 'MYSQL_BATCH_FAILURE'
            write_journal(journal_path,{'batch_id':item['id'],'schema':schema,'table':table,
                    'sha256':item['sha256'],'status':'REVIEW_REQUIRED',
                    **({'operation':'SOURCE_UPDATE_V1','update_plan_sha256':source_updates.binding['plan_sha256']} if updating else {}),
                    **({'operation':'ADMINISTRATIVE_INVOICE_COPY_V1',
                        'administrative_manifest_sha256':manifest_sha256} if administrative_copy else {}),
                    'error_code':str(code)[:80],
                    'at':dt.datetime.now(dt.timezone.utc).isoformat()})
            raise Stop('BATCH_FAILED_REVIEW_PRIVATE_LOG') from None
        finally:
            if db is not None:
                try:
                    if lock_acquired:
                        with db.cursor() as cur:cur.execute('SELECT RELEASE_LOCK(%s)',(lock_name,))
                finally:db.close()
    remaining={name:count-verified_conflicts.get(name,0) for name,count in authority_index.items()}
    selected_remaining=sum(remaining.get(name,0) for name in selection['selected_tables'])
    return {'mode':mode,'batches_verified':done,'new_batches':new_batches,
            'resumed_verified_batches':resumed,'inserted':inserted,
            'already_present':skipped,'missing':missing,'divergent':divergent,
            **({'operation':'SOURCE_UPDATE_V1','updated':updated,'pending_updates':pending_updates,
                'update_plan':source_updates.binding} if updating else {}),
            **({'operation':'ADMINISTRATIVE_INVOICE_COPY_V1','administrative_copy':copy_plan.binding,
                'sif_data_modified':False,'fiscal_import_authorized':False} if copy_plan is not None else {}),
            'review_required':divergent>0 or any(remaining.values()),
            'initial_snapshot_conflict_rows':sum(authority_index.values()),
            'verified_matching_snapshot_conflict_rows':sum(verified_conflicts.values()),
            'unresolved_snapshot_conflict_rows':sum(remaining.values()),
            'selected_unresolved_snapshot_conflict_rows':selected_remaining,
            'selected_review_required':divergent>0 or selected_remaining>0,
            'conflict_review':None if resolution is None else resolution.binding,
            'all_batches_visited':done==len(batches),
            'target_identity':target_identity,
            'all_selected_batches_visited':done==len(selected),**selection}

def main(argv=None):
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--mode',choices=('prepare','apply','verify','dry-run'),required=True)
    p.add_argument('--private-sql-dir',type=Path)
    p.add_argument('--bundle',type=Path)
    p.add_argument('--out-private',type=Path)
    p.add_argument('--batch-size',type=int,default=100)
    p.add_argument('--max-batches',type=int,default=0)
    p.add_argument('--execute',action='store_true')
    p.add_argument('--confirm')
    p.add_argument('--lab-prefix',help='Local Unix-socket lab only; never a hosting schema')
    p.add_argument('--only-table',action='append',dest='only_tables',
                   help='Select a complete logical schema.table from the package; repeat for several tables')
    p.add_argument('--conflict-review',type=Path,
                   help='Private reviewed reconstruction plan; each old conflicting row is checked again live')
    p.add_argument('--expected-conflict-review-sha256')
    p.add_argument('--update-plan',type=Path,
                   help='Private reconstructed source-priority UPDATE plan; distinct from missing-row INSERT batches')
    p.add_argument('--expected-update-plan-sha256')
    p.add_argument('--administrative-invoice-copy',action='store_true',
                   help='Use only the separately reconstructed GESTIO invoice-copy profile')
    p.add_argument('--expected-administrative-manifest-sha256',
                   help='Required external SHA256 for every administrative-copy execution mode')
    a=p.parse_args(argv)
    try:
        if a.mode=='prepare':
            if a.administrative_invoice_copy or a.expected_administrative_manifest_sha256 is not None:
                raise Stop('ADMINISTRATIVE_COPY_REQUIRES_PREPARED_COPY_BUNDLE')
            if a.only_tables:raise Stop('TABLE_SELECTION_ONLY_FOR_EXECUTION_MODES')
            if a.conflict_review or a.expected_conflict_review_sha256:raise Stop('CONFLICT_REVIEW_ONLY_FOR_EXECUTION_MODES')
            if a.update_plan or a.expected_update_plan_sha256:raise Stop('SOURCE_UPDATE_ONLY_FOR_EXECUTION_MODES')
            if not a.private_sql_dir or not a.out_private:raise Stop('PREPARE_SOURCE_AND_OUTPUT_REQUIRED')
            result=prepare(a.private_sql_dir,a.out_private,Path(__file__).resolve().parent,a.batch_size)
        else:
            if not a.bundle:raise Stop('PRIVATE_BATCH_PACKAGE_REQUIRED')
            if a.mode=='apply' and not a.execute:raise Stop('APPLY_REQUIRES_EXECUTE_FLAG')
            mapping=None
            if a.lab_prefix:
                if not re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',a.lab_prefix):raise Stop('INVALID_LAB_PREFIX')
                mapping={s:a.lab_prefix+'_'+s.removesuffix('_dev') for s in ALLOWED_SCHEMAS}
            result=process(a.bundle,a.mode,a.confirm,a.max_batches,lab_schema_map=mapping,only_tables=a.only_tables,
                           conflict_review=a.conflict_review,
                           expected_conflict_review_sha256=a.expected_conflict_review_sha256,
                           update_plan=a.update_plan,expected_update_plan_sha256=a.expected_update_plan_sha256,
                           administrative_copy=a.administrative_invoice_copy,
                           expected_administrative_manifest_sha256=a.expected_administrative_manifest_sha256)
        ok=not result.get('review_required',False)
        print(json.dumps({'ok':ok,**result},sort_keys=True));return 0 if ok else 2
    except (Stop,OSError,ValueError,KeyError,json.JSONDecodeError):
        print(json.dumps({'ok':False,'code':'MIGRATION_BLOCKED_REVIEW_PRIVATE_LOG'}),file=sys.stderr)
        return 2

if __name__=='__main__':raise SystemExit(main())
