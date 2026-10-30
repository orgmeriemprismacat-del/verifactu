#!/usr/bin/env python3
"""Prepare private technical review cohorts for preserved commercial history.

This is an offline SELECT-equivalent diagnostic. It never writes SQL, prices,
markers, snapshots, payments, fiscal records or permissions. Snapshot absence
where the canonical migration says NO historic backfill is a preservation policy;
current PAY eligibility is a separate owner review, never certified by this tool.
"""
from __future__ import annotations
import argparse
from collections import Counter, defaultdict
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import re
import sys

import generate_private_commercial_delta as source
from nonfiscal_batch_runner import decode_sql, Stop as ScalarStop
import private_io
import reconcile_current_references as reference_diagnostics

HERE=Path(__file__).resolve().parent
ALLOWED_SNAPSHOTS=frozenset(('legacy_gestio','web_dev'))
ACTIVE=frozenset(('0','1','M'))
PACK_MARKERS=('PACK_ORDINAL','PACK_BASE','PACK_DISCOUNT','PACK_DISCOUNT_PCT','PACK_TOTAL')
PROOFS={
 'course_enrollment_pricing_snapshot':'promotion',
 'course_enrollment_temporal_snapshot':'temporal',
 'course_enrollment_stacked_coupon_snapshot':'stacked_coupon',
 'usoc_affiliate_enrollment_price_snapshot':'affiliate',
 'usoc_enrollment_contract_quote':'contract_quote',
}
SELECTED=frozenset({'inscripcions','curs','packs','info_pack','respGrups',*PROOFS})
REQUIRED_COLUMNS={
 'inscripcions':frozenset(('ID','IDPAG','ANY','MES','CURS','Grup','TIPUS_INSC',
     'INSC CURS','TIPUS_DESC','VALID_DESC','OBSERVACIONS','A_PAGAR','PAGAMENT')),
 'curs':frozenset(('ID_CURS','ANY','MES','CURS','GTAF')),
 'packs':frozenset(('ID','ID_PACK','ID_CURS')),
 'info_pack':frozenset(('ID','ID_PACK')),
 'respGrups':frozenset(('ID','IDPAG')),
}
IMPLEMENTATION=('prepare_commercial_history_review.py','generate_private_commercial_delta.py',
                'nonfiscal_batch_runner.py','private_io.py','reconcile_current_references.py',
                'audit_existing_bridges.py','reconcile_nonfiscal_source_lineage.py','sif_snapshot.py')

class Stop(RuntimeError):pass

def literal(row,field,default=None):
    raw=row.get(field)
    if raw is None:return default
    try:return decode_sql(raw)
    except ScalarStop:raise Stop('INVALID_TECHNICAL_SQL_LITERAL') from None

def integer(value,*,nullable=True):
    if value is None and nullable:return None
    if isinstance(value,Decimal) and value.is_finite() and value==value.to_integral_value():return int(value)
    if isinstance(value,int) and not isinstance(value,bool):return value
    if isinstance(value,str) and re.fullmatch(r'[0-9]{1,20}',value):return int(value)
    raise Stop('INVALID_TECHNICAL_INTEGER')

def code(value):
    if value is None:return None
    text=str(value)
    if len(text)>100 or re.fullmatch(r'[A-Za-z0-9_./: +\-]*',text) is None:
        # Never leak an unexpected personal/free-text value via a code field.
        return None
    return text

def edition(row):
    return (integer(literal(row,'ANY')),code(literal(row,'MES')),code(literal(row,'CURS')))

def declared_rows(path,physical):
    """Reuse dump grammars; an ignored renamed INSERT is not an empty table."""
    with path.open('r',encoding='utf8',errors='strict',newline='') as stream:
        def checked_lines():
            for line in stream:
                header=source.HEADER.fullmatch(line.rstrip('\r\n'))
                if header:
                    table=header.group(1)
                    if table not in physical:
                        raise Stop('COMMERCIAL_REVIEW_INSERT_TABLE_WITHOUT_DDL')
                    if not set(source.IDENT.findall(header.group(2))).issubset(physical[table]):
                        raise Stop('COMMERCIAL_REVIEW_INSERT_HEADER_DIFFERS_FROM_DDL')
                yield line
        yield from source.stream_dump_rows(checked_lines(),SELECTED)

def pack_evidence(observations):
    """Read only known marker tokens, never retain or output the free-text notes."""
    values={};pack_ids=[];pack_token_present=False
    for token in re.split(r'\s+',str(observations or '').strip()):
        parts=token.split('|',1)
        if len(parts)!=2:continue
        name,value=parts[0].strip().upper(),parts[1].strip()
        if name=='PACK':
            pack_token_present=True
            # packIdFromInscriptions explodes all separators and reads its
            # second segment; historical tokens may have additional fields.
            identifier=token.split('|')[1]
            if re.fullmatch(r'[1-9][0-9]{0,18}',identifier):pack_ids.append(int(identifier))
        if name in PACK_MARKERS:values[name]=value
    present=[name for name in PACK_MARKERS if name in values]
    valid=True
    for name,value in values.items():
        if name=='PACK_ORDINAL':valid &= re.fullmatch(r'[1-9][0-9]{0,8}',value) is not None
        else:valid &= re.fullmatch(r'[0-9]{1,12}(?:\.[0-9]{1,2})?',value) is not None
    amounts_consistent=False
    if valid and all(name in values for name in ('PACK_BASE','PACK_DISCOUNT','PACK_TOTAL')):
        amounts_consistent=Decimal(values['PACK_BASE'])-Decimal(values['PACK_DISCOUNT'])==Decimal(values['PACK_TOTAL'])
    return {'pack_id':pack_ids[0] if pack_ids else None,'pack_marker_token_present':pack_token_present,
            'pack_id_ambiguous':len(set(pack_ids))>1,
            'marker_names_present':present,
            'complete_exact_marker_shape':len(present)==len(PACK_MARKERS) and valid and amounts_consistent}

def prepare(dump_path,out_private,*,snapshot_key='legacy_gestio',snapshot_manifest=None,
            expected_current_sha256=None):
    if snapshot_key not in ALLOWED_SNAPSHOTS:raise Stop('COMMERCIAL_REVIEW_SNAPSHOT_NOT_ALLOWED')
    if expected_current_sha256 is not None:
        if snapshot_key!='web_dev':raise Stop('COMMERCIAL_REVIEW_CURRENT_EXPORT_WEB_ONLY')
        if not isinstance(expected_current_sha256,str) or re.fullmatch(r'[a-f0-9]{64}',expected_current_sha256) is None:
            raise Stop('COMMERCIAL_REVIEW_CURRENT_EXPORT_EXPLICIT_SHA_REQUIRED')
    path=private_io.outside(dump_path);output=private_io.outside(out_private)
    if not path.is_file():raise Stop('PRIVATE_SOURCE_NOT_REGULAR')
    if output.exists():raise Stop('PRIVATE_OUTPUT_ALREADY_EXISTS')
    if snapshot_manifest is None:manifest=json.loads((HERE/'source_snapshots_2026_10_29.json').read_text())
    elif isinstance(snapshot_manifest,dict):manifest=snapshot_manifest
    else:manifest=json.loads(Path(snapshot_manifest).read_text())
    wanted=manifest.get('sources',{}).get(snapshot_key)
    if not isinstance(wanted,dict):raise Stop('PINNED_SOURCE_ENTRY_MISSING')
    digest=source.sha256(path)
    accepted={expected_current_sha256} if expected_current_sha256 is not None else \
        {item['sha256'] for item in [wanted,*wanted.get('accepted_alternatives',[])]}
    if digest not in accepted:
        raise Stop('COMMERCIAL_REVIEW_SOURCE_SHA_MISMATCH')
    implementations={name:source.sha256(HERE/name) for name in IMPLEMENTATION}
    # Reuse the existing DDL/header coverage checker. An omitted or renamed
    # packs table/ID_CURS must not look like an authoritative zero-match result.
    requirements=dict(REQUIRED_COLUMNS)
    physical=source.dump_column_types(path)
    for table in PROOFS:
        if table in physical:requirements[table]=frozenset(('ID_INSC','IDPAG'))
    try:coverage=reference_diagnostics._require_columns(path,requirements)
    except reference_diagnostics.Stop:
        raise Stop('COMMERCIAL_REVIEW_DDL_OR_HEADER_COVERAGE_INCOMPLETE') from None
    all_ids=set();enrollment_rows=0;records=[];active_families=defaultdict(Counter)
    courses=Counter();course_scopes=defaultdict(list);headers=Counter();responsibles=Counter()
    course_identifiers=defaultdict(list);components=defaultdict(list);component_rows=0
    proof_rows={kind:defaultdict(list) for kind in PROOFS.values()}
    for table,row in declared_rows(path,physical):
        if table=='inscripcions':
            ident=integer(literal(row,'ID'),nullable=False)
            if ident<=0 or ident in all_ids:raise Stop('DUPLICATED_OR_NONPOSITIVE_ENROLLMENT_ID')
            all_ids.add(ident);enrollment_rows+=1
            idpag=integer(literal(row,'IDPAG'));kind=code(literal(row,'TIPUS_INSC'))
            state=code(literal(row,'INSC CURS'));discount=integer(literal(row,'TIPUS_DESC'))
            validation=integer(literal(row,'VALID_DESC'))
            active=state in ACTIVE
            if active and idpag and idpag>0:active_families[idpag][kind]+=1
            cohorts=[]
            if kind=='P':cohorts.append('PACK')
            if kind=='G':cohorts.append('GRUP')
            if discount==4:cohorts.append('USOC')
            if discount is not None and 11<=discount<=99:cohorts.append('TEMPORAL_PROMOTION')
            if not cohorts:continue
            raw_model=literal(row,'USOC_PAYMENT_MODEL')
            model=raw_model if raw_model in ('AFFILIATE_DISCOUNT','ENTITY_FINANCING') else None
            due,paid=literal(row,'A_PAGAR'),literal(row,'PAGAMENT')
            amount_valid=all(isinstance(v,Decimal) and v.is_finite() and v>=0
                             and v.as_tuple().exponent>=-2 for v in (due,paid))
            records.append({'source_table':'inscripcions','source_id':ident,'idpag':idpag,
                'course_year':edition(row)[0],'course_month':edition(row)[1],'course_code':edition(row)[2],
                'classroom_code':code(literal(row,'Grup')),'enrollment_kind':kind,
                'legacy_enrollment_state':state,'active_in_reader_scope':active,
                'discount_type':discount,'discount_validation':validation,'cohorts':cohorts,
                'usoc_model':model,'usoc_model_unrecognized':raw_model not in (None,'','AFFILIATE_DISCOUNT','ENTITY_FINANCING'),
                'pack_evidence':pack_evidence(literal(row,'OBSERVACIONS')) if kind=='P' else None,
                '_amount_valid':amount_valid,'_overpaid':amount_valid and paid>due})
        elif table=='curs':
            key=edition(row);courses[key]+=1;course_scopes[key].append(bool(str(literal(row,'GTAF') or '').strip()))
            # ID_CURS is VARCHAR identity: keep leading zeroes and letters.
            course_identifiers[key].append(code(literal(row,'ID_CURS')))
        elif table=='packs':
            component_rows+=1
            pair=(integer(literal(row,'ID_PACK'),nullable=False),code(literal(row,'ID_CURS')))
            components[pair].append(integer(literal(row,'ID'),nullable=False))
        elif table=='info_pack':headers[integer(literal(row,'ID_PACK'))]+=1
        elif table=='respGrups':responsibles[integer(literal(row,'IDPAG'))]+=1
        else:
            proof_rows[PROOFS[table]][integer(literal(row,'ID_INSC'))].append(integer(literal(row,'IDPAG')))
    cohort_counts=Counter();active_counts=Counter();reason_counts=Counter()
    component_counts=Counter();active_component_counts=Counter()
    for record in records:
        reasons=[];idpag=record['idpag'];ident=record['source_id']
        if not idpag or idpag<=0:reasons.append('POSITIVE_IDPAG_REQUIRED_FOR_OPERATIONAL_USE')
        key=(record['course_year'],record['course_month'],record['course_code'])
        count=courses[key];record['course_candidate_count']=count
        if count==0:reasons.append('COURSE_EDITION_CANDIDATE_ABSENT')
        elif count>1:reasons.append('COURSE_EDITION_CANDIDATE_AMBIGUOUS')
        record['proof_presence']={name:('ABSENT' if not values.get(ident) else 'PRESENT_UNVERIFIED') for name,values in proof_rows.items()}
        for name,values in proof_rows.items():
            if values.get(ident) and (len(values[ident])!=1 or values[ident][0]!=idpag):
                reasons.append(name.upper()+'_PROOF_IDENTITY_REVIEW')
        if 'PACK' in record['cohorts']:
            p=record['pack_evidence'];record['pack_header_candidate_count']=headers[p['pack_id']] if p['pack_id'] else 0
            if not p['pack_marker_token_present']:reasons.append('ORIGINAL_PACK_MARKER_ABSENT')
            elif p['pack_id'] is None:reasons.append('ORIGINAL_PACK_MARKER_ID_REQUIRES_REVIEW')
            elif headers[p['pack_id']]!=1:reasons.append('PACK_HEADER_CANDIDATE_ABSENT_OR_AMBIGUOUS')
            if p['pack_id_ambiguous']:reasons.append('ORIGINAL_PACK_MARKER_AMBIGUOUS')
            if not p['complete_exact_marker_shape']:reasons.append('ORIGINAL_PACK_PRICE_MARKERS_INCOMPLETE_OR_INVALID')
            else:reasons.append('EXISTING_PACK_MARKERS_REQUIRE_OWNER_VALIDATION')
            record['pack_course_id']=None
            record['pack_component_candidate_count']=None
            record['pack_component_candidate_ids']=None
            if count!=1:
                component_status='UNQUALIFIED_COURSE_EDITION'
                reasons.append('PACK_COMPONENT_LOOKUP_REQUIRES_UNIQUE_COURSE_EDITION')
            elif course_identifiers[key][0] is None:
                component_status='UNQUALIFIED_COURSE_IDENTIFIER'
                reasons.append('PACK_COMPONENT_COURSE_ID_REQUIRES_REVIEW')
            elif p['pack_id'] is None or p['pack_id_ambiguous']:
                component_status='UNQUALIFIED_PACK_MARKER'
                reasons.append('PACK_COMPONENT_LOOKUP_REQUIRES_UNAMBIGUOUS_PACK_MARKER')
            else:
                record['pack_course_id']=course_identifiers[key][0]
                candidate_ids=components[(p['pack_id'],record['pack_course_id'])]
                record['pack_component_candidate_count']=len(candidate_ids)
                record['pack_component_candidate_ids']=sorted(candidate_ids)
                if not candidate_ids:
                    component_status='LITERAL_COMPONENT_CANDIDATE_ABSENT'
                    reasons.append('PACK_COMPONENT_CANDIDATE_ABSENT')
                elif len(candidate_ids)>1:
                    component_status='LITERAL_COMPONENT_PAIR_REPEATED'
                    reasons.append('PACK_COMPONENT_PAIR_REPEATED')
                else:component_status='ONE_LITERAL_COMPONENT_CANDIDATE_REQUIRES_OWNER_REVIEW'
            record['pack_component_reference_status']=component_status
            record['pack_component_reference_class']='LITERAL_CANDIDATE_ONLY_NOT_PHYSICAL_FK'
            component_counts[component_status]+=1
            if record['active_in_reader_scope']:active_component_counts[component_status]+=1
            reasons.append('DO_NOT_RECONSTRUCT_PACK_PRICE_FROM_CURRENT_CATALOG')
        if 'GRUP' in record['cohorts']:
            record['responsible_candidate_count']=responsibles[idpag]
            if responsibles[idpag]!=1:reasons.append('GROUP_RESPONSIBLE_ABSENT_OR_AMBIGUOUS')
            if record['active_in_reader_scope'] and any(kind!='G' for kind in active_families[idpag]):
                reasons.append('GROUP_IDPAG_MIXED_ACTIVE_ENROLLMENT_TYPES')
            if record['active_in_reader_scope'] and not record['_amount_valid']:reasons.append('GROUP_PARTICIPANT_AMOUNT_REVIEW')
            if record['active_in_reader_scope'] and record['_overpaid']:reasons.append('GROUP_PARTICIPANT_OVERPAID_REVIEW')
            if count==1 and not course_scopes[key][0]:reasons.append('GROUP_COURSE_PAYMENT_SCOPE_ABSENT')
            reasons.append('GROUP_MEMBERSHIP_DOES_NOT_PROVE_FISCAL_OR_FUND_OWNERSHIP')
        if 'USOC' in record['cohorts']:
            if record['discount_validation']!=1:reasons.append('USOC_VALIDATION_NOT_CONFIRMED')
            if record['usoc_model'] is None:reasons.append('USOC_CHANNEL_OR_AGREEMENT_CLASSIFICATION_REQUIRED')
            elif record['usoc_model']=='AFFILIATE_DISCOUNT':reasons.append('ORIGINAL_AFFILIATE_PRICE_PROOF_REQUIRES_OWNER_VALIDATION')
            else:reasons.append('ORIGINAL_APPROVED_CONTRACT_QUOTE_REQUIRES_OWNER_VALIDATION')
            reasons.append('NO_USOC_MODEL_OR_FINANCING_FROM_TIPUS_DESC_ALONE')
        if 'TEMPORAL_PROMOTION' in record['cohorts']:
            reasons.append('ORIGINAL_TEMPORAL_RULE_AND_PRICE_PROOF_REQUIRES_OWNER_VALIDATION')
            reasons.append('NO_HISTORICAL_SNAPSHOT_OR_COUPON_CLAIM_SYNTHESIS')
        for cohort in record['cohorts']:
            cohort_counts[cohort]+=1
            if record['active_in_reader_scope']:active_counts[cohort]+=1
        record.pop('_amount_valid');record.pop('_overpaid')
        record['required_review_codes']=sorted(set(reasons));reason_counts.update(record['required_review_codes'])
        record['ready_operational']=False;record['historical_writes_allowed']=False
    payload=''.join(json.dumps(record,sort_keys=True,ensure_ascii=False,separators=(',',':'))+'\n'
                    for record in sorted(records,key=lambda r:r['source_id']))
    final_digest=source.sha256(path)
    if final_digest!=digest:raise Stop('COMMERCIAL_REVIEW_SOURCE_CHANGED_DURING_RUN')
    if any(source.sha256(HERE/name)!=value for name,value in implementations.items()):
        raise Stop('COMMERCIAL_REVIEW_CODE_CHANGED_DURING_RUN')
    report={'format':'PRISMA_COMMERCIAL_HISTORY_REVIEW_V1','snapshot_key':snapshot_key,
        'source_sha256':digest,'implementation_sha256':implementations,
        'source_sha256_before':digest,'source_sha256_after':final_digest,
        'input_phase':('EXTERNALLY_PINNED_CURRENT_WEB_EXPORT' if expected_current_sha256 is not None
                       else 'PINNED_INITIAL_SNAPSHOT_NOT_POST_COPY_ACCEPTANCE'),
        'current_web_export_external_sha_supplied':expected_current_sha256 is not None,
        'required_column_coverage':coverage,
        'enrollment_rows_scanned':enrollment_rows,'review_rows':len(records),
        'cohort_counts':dict(sorted(cohort_counts.items())),
        'active_cohort_counts':dict(sorted(active_counts.items())),
        'required_review_counts':dict(sorted(reason_counts.items())),
        'pack_component_rows_scanned':component_rows,
        'pack_component_reference_counts':dict(sorted(component_counts.items())),
        'active_pack_component_reference_counts':dict(sorted(active_component_counts.items())),
        'pack_component_reference_scope':'Exact literal candidates per preserved enrollment/pack/course; not physical FK, payment eligibility or permission to repair history.',
        'complete_pack_marker_shapes':sum(bool(r['pack_evidence'] and r['pack_evidence']['complete_exact_marker_shape']) for r in records),
        'files_sha256':{'cohorts.jsonl':hashlib.sha256(payload.encode()).hexdigest()},
        'ready_operational':False,'historical_writes_allowed':False,'no_database_connection':True,
        'no_snapshot_marker_price_or_payment_created':True,
        'absence_policy':'NO historic backfill tables remain unfilled; cohort review concerns any future operational reuse of preserved legacy records, not authority to reconstruct history.'}
    private_io.directory(output);private_io.write(output/'cohorts.jsonl',payload)
    private_io.write(output/'review_report.json',json.dumps(report,indent=2,ensure_ascii=False)+'\n')
    return report

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--dump',type=Path,required=True);p.add_argument('--out-private',type=Path,required=True)
    p.add_argument('--current-web-sha256',help='External SHA pin for a current WEB export; requires --snapshot-key web_dev')
    p.add_argument('--snapshot-key',choices=sorted(ALLOWED_SNAPSHOTS),default='legacy_gestio');a=p.parse_args()
    try:
        report=prepare(a.dump,a.out_private,snapshot_key=a.snapshot_key,
                       expected_current_sha256=a.current_web_sha256)
        print(json.dumps({'ok':True,'mode':'PRIVATE_REVIEW_ONLY','rows':report['review_rows'],
                          'cohort_counts':report['cohort_counts'],'ready_operational':False}));return 0
    except Exception:
        print(json.dumps({'ok':False,'code':'COMMERCIAL_HISTORY_REVIEW_BLOCKED'}),file=sys.stderr);return 2
if __name__=='__main__':raise SystemExit(main())
