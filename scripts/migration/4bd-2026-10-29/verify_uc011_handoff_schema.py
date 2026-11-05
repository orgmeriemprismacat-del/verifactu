#!/usr/bin/env python3
"""Read-only UC011 handoff schema proof against four pinned SQL dumps.

No database connections, no personal row reads and no personal output.
Only enumerates CREATE-column names, inline/ALTER PRIMARY KEY and dump SHA.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import sys

ROOT=Path(__file__).resolve().parents[3]
FOLDER=Path(__file__).resolve().parent
CREATE=re.compile(r'^CREATE TABLE \x60([A-Za-z_][A-Za-z_0-9]*)\x60 \($')
ALTER=re.compile(r'^ALTER TABLE \x60([A-Za-z_][A-Za-z_0-9]*)\x60$')
COLUMN=re.compile(r'^\s*\x60([^\x60]+)\x60\s+')
PRIMARY=re.compile(r'\bADD PRIMARY KEY\s*\(([^)]+)\)',re.I)
INLINE_PRIMARY=re.compile(r'^\s*PRIMARY KEY\s*\(([^)]+)\)(?:\s+USING\s+(?:BTREE|HASH))?\s*,?\s*$',re.I)
PRIMARY_COMPONENTS=re.compile(r'\s*`[^`]+`(?:\s+(?:ASC|DESC))?(?:\s*,\s*`[^`]+`(?:\s+(?:ASC|DESC))?)*\s*',re.I)
QUOTED=re.compile(r'\x60([^\x60]+)\x60')
SOURCE_FILES={'gestio':'legacy_gestio','intranet_prisma':'intranet_original'}
TARGET_FILES={'web_dev':'web_dev','intra_dev':'intra_dev'}

class Stop(Exception):
    pass

def checksum(path):
    h=hashlib.sha256()
    with path.open('rb') as f:
        for part in iter(lambda:f.read(1024*1024),b''):
            h.update(part)
    return h.hexdigest()

def private(path):
    p=path.resolve()
    if p==ROOT or ROOT in p.parents or not p.is_file():
        raise Stop('DUMP_NOT_PRIVATE_OR_NOT_REGULAR')
    return p

def inspect_ddl(path):
    fields,keys={},{}
    in_create=None;in_alter=None
    with path.open('r',encoding='utf-8',errors='strict') as fh:
        for line in fh:
            stripped=line.rstrip('\r\n')
            create=CREATE.fullmatch(stripped)
            if create:
                name=create[1]
                if name in fields:raise Stop('DUPLICATED_CREATE_'+name)
                fields[name]=set()
                in_create=name;in_alter=None
                continue
            if in_create is not None:
                if stripped.startswith(') '):
                    in_create=None
                else:
                    col=COLUMN.match(stripped)
                    if col:fields[in_create].add(col[1])
                    inline=INLINE_PRIMARY.fullmatch(stripped)
                    if inline:
                        if in_create in keys:raise Stop('DUPLICATED_PRIMARY_DECLARATION')
                        if not PRIMARY_COMPONENTS.fullmatch(inline[1]):raise Stop('PRIMARY_COLUMN_SYNTAX')
                        components=QUOTED.findall(inline[1])
                        if not components or len(components)!=len(set(components)):
                            raise Stop('PRIMARY_COLUMN_SYNTAX')
                        keys[in_create]=components
                    elif re.match(r'^\s*PRIMARY\s+KEY\b',stripped,re.I):
                        raise Stop('PRIMARY_COLUMN_SYNTAX')
                continue
            alter=ALTER.fullmatch(stripped)
            if alter:
                in_alter=alter[1]
                continue
            if in_alter is not None:
                pk=PRIMARY.search(stripped)
                if pk:
                    if not PRIMARY_COMPONENTS.fullmatch(pk[1]):raise Stop('PRIMARY_COLUMN_SYNTAX')
                    components=QUOTED.findall(pk[1])
                    if not components or len(components)!=len(set(components)):raise Stop('PRIMARY_COLUMN_SYNTAX')
                    if in_alter in keys and keys[in_alter]!=components:
                        raise Stop('DUPLICATED_PRIMARY_DECLARATION')
                    keys[in_alter]=components
                if ';' in stripped:in_alter=None
    if in_create is not None or in_alter is not None:raise Stop('UNTERMINATED_DDL_DEFINITION')
    if not fields:raise Stop('NO_CREATE_DEFINITIONS')
    if any(table not in fields or not set(columns).issubset(fields[table]) for table,columns in keys.items()):
        raise Stop('PRIMARY_COLUMN_NOT_DECLARED')
    return fields,keys

def check_contract(contract,ddl):
    failures=[];reviews=[];checked=[]
    for rel in contract['source_to_target']:
        origin=rel['source']
        source_schema,source_table=origin.split('.',1)
        fields,keys=ddl[source_schema]
        columns=fields.get(source_table)
        if columns is None:
            failures.append('SOURCE_TABLE_MISSING:'+origin)
            continue
        needed=set(rel.get('fields',[]))
        for name in sorted(needed-columns):
            failures.append('SOURCE_FIELD_MISSING:'+origin+'.'+name)
        origin_pk=rel.get('source_pk',[])
        if origin_pk:
            if source_table=='facts_rels':
                # No populated legacy invoice links in reviewed source dump;
                # do not assert a primary key that the DDL may not define.
                if keys.get(source_table)!=origin_pk:
                    reviews.append('UC011_LINK_SOURCE_PK_NOT_DECLARED')
            elif keys.get(source_table)!=origin_pk:
                failures.append('SOURCE_PK_DIFF:'+origin)
        dest=rel.get('destination','')
        if dest.startswith(('UC011_','gestio_dev.legacy_facts_rels')):
            checked.append({'source':origin,'target':dest,'status':'UC011_REVIEW_ONLY'})
            continue
        target_schema,target_table=dest.split('.',1)
        tf,tk=ddl[target_schema]
        if target_table not in tf:
            failures.append('TARGET_TABLE_MISSING:'+dest)
        else:
            for name in sorted(needed-tf[target_table]):
                # For a legacy key transfer target must have equivalent original fields.
                failures.append('TARGET_FIELD_MISSING:'+dest+'.'+name)
            for name in sorted(set(rel.get('nullable_target_fields',[]))-tf[target_table]):
                failures.append('TARGET_MODERN_FIELD_MISSING:'+dest+'.'+name)
            expected_pk=rel.get('destination_pk',origin_pk)
            if expected_pk and tk.get(target_table)!=expected_pk:
                failures.append('TARGET_PK_DIFF:'+dest)
        checked.append({'source':origin,'target':dest,'status':'SOURCE_AND_TARGET_DDL_CHECKED'})
    return {'checked':checked,'review':reviews,'blockers':failures}

def verify(paths):
    pinned=json.loads((FOLDER/'source_snapshots_2026_10_29.json').read_text())['sources']
    contract=json.loads((FOLDER/'uc011_handoff_nonfiscal_contract.json').read_text())
    if contract.get('readiness')!='SOURCES_MAPPED_NOT_FISCALLY_RECONCILED':
        raise Stop('HANDOFF_READINESS_UNAUTHORIZED')
    snapshots={};manifest_sha={}
    for schema,ref in {**SOURCE_FILES,**TARGET_FILES}.items():
        path=private(paths[schema])
        before=checksum(path)
        if before!=pinned[ref]['sha256']:
            raise Stop('PINNED_SOURCE_DUMP_SHA_DIFF:'+schema)
        snapshots[schema]=inspect_ddl(path)
        if checksum(path)!=before:raise Stop('DUMP_CHANGED_DURING_PROOF')
        manifest_sha[schema]=before
    result=check_contract(contract,snapshots)
    return {
      'format':'PRISMA_UC011_HANDOFF_DDL_PROOF_V1',
      'status':'SCHEMA_PROOF_INCOMPLETE' if result['blockers']
               else 'SOURCE_SCHEMA_PRESERVED_NOT_FISCAL_PROOF',
      'source_dump_sha256':manifest_sha,
      'relationships_checked':len(result['checked']),
      'review_codes':result['review'],
      'blocker_codes':result['blockers'],
      'no_rows_or_personal_fields_exported':True,
      'no_database_connection':True,
      'ready_for_economic_migration':False,
    }

def main(argv=None):
    parser=argparse.ArgumentParser(description=__doc__)
    for schema in (*SOURCE_FILES,*TARGET_FILES):
        parser.add_argument('--'+schema.replace('_','-'),type=Path,required=True)
    parser.add_argument('--out-private',type=Path,required=True)
    args=parser.parse_args(argv)
    try:
        paths={schema:getattr(args,schema) for schema in (*SOURCE_FILES,*TARGET_FILES)}
        output=args.out_private.resolve()
        if output==ROOT or ROOT in output.parents or output.exists() or not output.parent.is_dir():
            raise Stop('PRIVATE_OUTPUT_REQUIRED')
        result=verify(paths)
        with os.fdopen(os.open(output,os.O_CREAT|os.O_EXCL|os.O_WRONLY,0o600),
                       'w',encoding='utf8') as target:
            json.dump(result,target,ensure_ascii=False,sort_keys=True,indent=2)
            target.write('\n')
        print(json.dumps({'status':result['status'],
                          'relationships_checked':result['relationships_checked'],
                          'blocker_count':len(result['blocker_codes']),
                          'review_count':len(result['review_codes'])}))
        return 2 if result['blocker_codes'] else 0
    except (Stop,OSError,ValueError,KeyError,UnicodeError):
        print(json.dumps({'ok':False,'code':'HANDOFF_SOURCE_SCHEMA_REVIEW_REQUIRED'}),
              file=sys.stderr)
        return 2
if __name__=='__main__':raise SystemExit(main())
