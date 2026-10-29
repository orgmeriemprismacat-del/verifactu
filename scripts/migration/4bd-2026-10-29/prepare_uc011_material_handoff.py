#!/usr/bin/env python3
"""Prepare immutable private source arrays for the existing UC011 owner adapter.

This is an offline evidence handoff, not a fiscal payload builder or importer.
Every item remains REVIEW_REQUIRED and contains the original invoice/relations
plus an empty evidence object. No fiscal lines, parties, payments or documents
are inferred. Repeating preparation verifies exact bytes without overwriting.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
import hashlib
import json
from pathlib import Path
import re
import sys

import generate_private_commercial_delta as source
from nonfiscal_batch_runner import decode_sql
import private_io

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
SNAPSHOTS=HERE/'source_snapshots_2026_10_29.json'
OWNER_ADAPTER=REPO/'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php'
FORMAT='PRISMA_UC011_MATERIAL_HANDOFF_V1'
INVOICE_COLUMNS=('id','factura_relacionada','tipus','any','ordre','num','data','data_pagament',
    'num_comanda','generada','rao','cif','adreca','cp','poblacio','concepte1','concepte2',
    'import','entitat','forma_pagament','curs','hores','observacions','E_FACT')
LINK_COLUMNS=('ID','FACTURA_RELACIONADA','TIPUS','ANY','ORDRE','ENTITAT','FORMA_PAGAMENT',
              'OBS','ESTAT','E_FACT')
EVIDENCE_GROUPS=('original_invoice_verified','non_verifactu_verified','fiscal_details_verified',
    'reviewer_id','review_reference','emesa_abans_cobrament','issuer_mapping_verified',
    'issuer_legacy_entity','fiscal_type','issuer','billing','totals','lines')

class Stop(RuntimeError):
    pass


def json_text(value):
    return json.dumps(value,ensure_ascii=False,sort_keys=True,separators=(',',':'))+'\n'


def sha_bytes(value):
    return hashlib.sha256(value).hexdigest()


def decoded(record):
    result={}
    for key,raw in record.items():
        value=decode_sql(raw)
        # Source numeric literals keep decimal precision; textual zeroes stay
        # textual. IDs exported as integer SQL literals retain integer shape.
        if raw=='NULL':result[key]=None
        elif re.fullmatch(r'-?\d+',raw):result[key]=int(raw)
        elif not raw.startswith("'"):result[key]=str(value)
        else:result[key]=value
    return result


def rows(path):
    for table,raw in source.dump_rows(path,{'factures','facts_rels'}):
        expected=INVOICE_COLUMNS if table=='factures' else LINK_COLUMNS
        if set(raw)!=set(expected):raise Stop('SOURCE_MATERIAL_COLUMN_SET_CHANGED')
        values=decoded(raw)
        yield table,{key:values[key] for key in expected}


def join_key(row,*,link=False):
    fields=('TIPUS','ANY','ORDRE','ENTITAT') if link else ('tipus','any','ordre','entitat')
    series,year,order,entity=(row[key] for key in fields)
    # Same technical components used by the owner's SELECT/strcasecmp checks.
    # This only gathers original relation candidates, never establishes an
    # invoice claim, tax interpretation or entitlement.
    return (str(series).strip().upper() if series is not None else None,
            year,order,str(entity).strip().upper() if entity is not None else None)


def evidence_contract():
    return {'format':'PRISMA_UC011_REQUIRED_ORIGINAL_EVIDENCE_V1',
      'adapter':{'class':'Prisma\\Sif\\Service\\HistoricalInvoiceLegacyPayloadAdapter',
        'method':'prepare','arguments':['invoice','links','evidence'],
        'source_path':'sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php',
        'source_sha256':source.sha256(OWNER_ADAPTER),'owner_pr':870},
      'required_evidence_groups':list(EVIDENCE_GROUPS),
      'requirements':{
        'original_invoice_verified':'Explicit independently reviewed original document proof; no generated flag.',
        'non_verifactu_verified':'Explicit historical non-VERIFACTU proof; never inferred from date/number.',
        'fiscal_details_verified':'Explicit original fiscal/line/tax review.',
        'reviewer_id':'Original review actor, nonblank; not filled by the exporter.',
        'review_reference':'Documentary reference, nonblank; not a source-group guess.',
        'emesa_abans_cobrament':'Explicit binary evidence independent of E_FACT.',
        'issuer_mapping_verified':'Explicit reviewed mapping from legacy entity code to original issuer.',
        'issuer_legacy_entity':'Must agree with source invoice.entitat.',
        'fiscal_type':'Explicit reviewed fiscal type; R-series remains blocked by current adapter.',
        'issuer':'Original reviewed issuer object, including nif/name.',
        'billing':'Original reviewed billing object, including name/nif; original nonblank cif must agree.',
        'totals':'Original reviewed fiscal totals; source import alone does not establish tax/base/discount.',
        'lines':'Original structured fiscal lines and allocations; never inferred from concept text or student count.'},
      'optional_conditional_evidence':{
        'verified_inscription_ids':'Explicit per-document enrollment proof; empty source group does not supply it.',
        'per_document_inscriptions_verified':'Required true if verified inscription IDs are supplied.',
        'document':'Verified original document metadata/bytes only; no PDF rendering or guessed path/hash.'},
      'source_field_semantics':{
        'E_FACT':'Electronic-document flag, never invoice-before-payment evidence.',
        'data_pagament':'Preserved original metadata. Owner adapter currently omits payment_date forwarding; no CHARGE inferred.',
        'num_comanda':'Original legacy order integer, not a signed Redsys intent/notification.',
        'concepte1/concepte2':'Unmodified original text, not automatically parsed into fiscal lines.',
        'import':'Original exported decimal literal retained as text; never binary floating-point conversion.'},
      'material_evidence_file':'Evidence must be supplied and reviewed separately; immutable source bundle remains unchanged.',
      'ready_for_import':False,'fiscal_payload_generated':False}


def implementation_hashes():
    paths=(Path(__file__),HERE/'generate_private_commercial_delta.py',
           HERE/'nonfiscal_batch_runner.py',HERE/'private_io.py')
    return {str(path.relative_to(REPO)):source.sha256(path) for path in paths}


def _emit(output,name,text,files,*,existing,records,kind):
    data=text.encode('utf8');path=output/name
    if existing:
        if not path.is_file() or path.is_symlink() or path.read_bytes()!=data:
            raise Stop('EXISTING_MATERIAL_ARTIFACT_DIFFERS')
    else:
        private_io.write(path,text)
    files.append({'file':name,'sha256':sha_bytes(data),'bytes':len(data),'records':records,'kind':kind})


def prepare(source_dump, out_private, batch_size=100):
    source_dump=private_io.outside(Path(source_dump))
    output=private_io.outside(Path(out_private))
    if not source_dump.is_file():raise Stop('PRIVATE_SOURCE_FILE_REQUIRED')
    if not 1<=batch_size<=1000:raise Stop('MATERIAL_BATCH_SIZE_OUT_OF_RANGE')
    pin=json.loads(SNAPSHOTS.read_text())['sources']['legacy_gestio']
    input_hash=source.sha256(source_dump)
    if input_hash!=pin['sha256']:raise Stop('SOURCE_SNAPSHOT_SHA_MISMATCH')
    code_hashes=implementation_hashes()
    contract=evidence_contract();contract_text=json_text(contract)
    existing=output.exists()
    if existing:
        if not output.is_dir() or not (output/'manifest.json').is_file():
            raise Stop('EXISTING_MATERIAL_BUNDLE_INCOMPLETE')
    else:output=private_io.directory(output)

    invoices=Counter();documents=Counter();relations=defaultdict(list);all_relations=[]
    count_invoices=0
    for table,row in rows(source_dump):
        if table=='factures':
            invoices[row['id']]+=1;documents[join_key(row)]+=1;count_invoices+=1
        else:
            key=join_key(row,link=True)
            relations[key].append(row);all_relations.append((key,row))
    if count_invoices==0:raise Stop('NO_SOURCE_INVOICE_ROWS')
    files=[]
    _emit(output,'evidence-required.json',contract_text,files,existing=existing,records=1,kind='ADAPTER_EVIDENCE_CONTRACT')
    codes=Counter();batch=[];emitted=0;batch_no=0;matched=Counter()
    for table,row in rows(source_dump):
        if table!='factures':continue
        key=join_key(row);links=relations.get(key,[])
        review=['MATERIAL_EVIDENCE_NOT_PROVIDED']
        if not links:review.append('ORIGINAL_RELATION_ROWS_NOT_FOUND')
        else:matched[key]+=1
        if invoices[row['id']]!=1:review.append('SOURCE_INVOICE_ID_DUPLICATED')
        if documents[key]!=1:review.append('SOURCE_DOCUMENT_COMPONENTS_DUPLICATED')
        relation_ids=[link['ID'] for link in links]
        if len(relation_ids)!=len(set(relation_ids)):
            review.append('ORIGINAL_RELATION_IDS_DUPLICATED')
        codes.update(review)
        item={'format':FORMAT,'source':{'legacy_id':row['id'],'invoice':row,'links':links},
          'adapter_arguments':{'invoice':'source.invoice','links':'source.links','evidence':'evidence'},
          'evidence':{},'evidence_requirements':{name:'NOT_PROVIDED_REQUIRES_REVIEW' for name in EVIDENCE_GROUPS},
          'conditional_requirements':'evidence-required.json#optional_conditional_evidence',
          'review_codes':review,'status':'REVIEW_REQUIRED','ready_for_import':False,
          'eligible_for_import':False,'fully_reconciled':False,'fiscal_payload_generated':False,
          'owner_adapter_validation':'NOT_RUN_MATERIAL_EVIDENCE_MISSING'}
        batch.append(json_text(item));emitted+=1
        if len(batch)==batch_size:
            batch_no+=1
            _emit(output,f'items/batch-{batch_no:05}.jsonl',''.join(batch),files,
                  existing=existing,records=len(batch),kind='ORIGINAL_ADAPTER_ARGUMENTS')
            batch=[]
    if batch:
        batch_no+=1
        _emit(output,f'items/batch-{batch_no:05}.jsonl',''.join(batch),files,
              existing=existing,records=len(batch),kind='ORIGINAL_ADAPTER_ARGUMENTS')
    unmatched=[{'source_link':row,'status':'REVIEW_REQUIRED','review_code':'ORIGINAL_RELATION_WITHOUT_SOURCE_INVOICE'}
               for key,row in all_relations if not matched[key]]
    _emit(output,'unmatched-original-relations.jsonl',''.join(json_text(row) for row in unmatched),files,
          existing=existing,records=len(unmatched),kind='ORIGINAL_UNMATCHED_RELATIONS')
    if emitted!=count_invoices:raise Stop('SOURCE_INVOICE_COUNT_CHANGED')
    if source.sha256(source_dump)!=input_hash:raise Stop('SOURCE_CHANGED_DURING_MATERIAL_PREPARATION')
    if code_hashes!=implementation_hashes() or source.sha256(OWNER_ADAPTER)!=contract['adapter']['source_sha256']:
        raise Stop('IMPLEMENTATION_CHANGED_DURING_MATERIAL_PREPARATION')
    manifest={'format':FORMAT,'status':'REVIEW_REQUIRED_NOT_IMPORTABLE','owner_pr':870,
      'source_sha256':input_hash,'source_tables':['gestio.factures','gestio.facts_rels'],
      'source_column_contract':{'factures':list(INVOICE_COLUMNS),'facts_rels':list(LINK_COLUMNS)},
      'implementation_sha256':code_hashes,'owner_adapter':contract['adapter'],
      'evidence_contract_sha256':sha_bytes(contract_text.encode()),'batch_size':batch_size,
      'source_invoice_rows':count_invoices,'source_relation_rows':len(all_relations),
      'unmatched_original_relation_rows':len(unmatched),'material_items':emitted,'item_batches':batch_no,
      'status_counts':{'REVIEW_REQUIRED':emitted},'review_code_counts':dict(sorted(codes.items())),
      'files':files,'ready_for_import':False,'eligible_for_import':False,'fully_reconciled':False,
      'fiscal_payload_generated':False,'database_connections_made':False,'invoice_payment_aeat_fiscal_hash_writes':0}
    manifest_text=json_text(manifest)
    if existing:
        if (output/'manifest.json').is_symlink() or (output/'manifest.json').read_text()!=manifest_text:
            raise Stop('EXISTING_MATERIAL_MANIFEST_DIFFERS')
        expected={row['file'] for row in files}|{'manifest.json'}
        actual={str(path.relative_to(output)) for path in output.rglob('*') if path.is_file() or path.is_symlink()}
        if actual!=expected:raise Stop('UNEXPECTED_MATERIAL_ARTIFACT')
    else:private_io.write(output/'manifest.json',manifest_text)
    return {'format':FORMAT,'status':'EXISTING_PACKAGE_VERIFIED' if existing else 'PREPARED_REVIEW_ONLY',
      'source_sha256':input_hash,'source_invoice_rows':count_invoices,'source_relation_rows':len(all_relations),
      'unmatched_original_relation_rows':len(unmatched),'material_items':emitted,'item_batches':batch_no,
      'status_counts':manifest['status_counts'],'review_code_counts':manifest['review_code_counts'],
      'manifest_sha256':sha_bytes(manifest_text.encode()),'evidence_contract_sha256':manifest['evidence_contract_sha256'],
      'owner_adapter':contract['adapter'],'ready_for_import':False,'fiscal_payload_generated':False,
      'database_connections_made':False,'invoice_payment_aeat_fiscal_hash_writes':0}


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--source-dump',type=Path,required=True)
    parser.add_argument('--out-private',type=Path,required=True)
    parser.add_argument('--batch-size',type=int,default=100)
    args=parser.parse_args()
    try:
        print(json.dumps({'ok':True,**prepare(args.source_dump,args.out_private,args.batch_size)},sort_keys=True))
        return 0
    except Exception as exc:
        code=str(exc) if isinstance(exc,Stop) else 'MATERIAL_HANDOFF_BLOCKED_REVIEW_PRIVATE_INPUTS'
        print(json.dumps({'ok':False,'code':code,'ready_for_import':False}),file=sys.stderr)
        return 2


if __name__=='__main__':raise SystemExit(main())
