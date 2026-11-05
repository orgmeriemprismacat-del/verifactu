#!/usr/bin/env python3
"""Aggregate-only academic lineage validation on two frozen original dumps.

Read-only: no live database, invoice, payments, new IDs, personal data output.
Runs on private dumps; exports no customer field or row identifier.
"""
from __future__ import annotations
import argparse
import hashlib
import json
import os
from pathlib import Path
import sys
from collections import Counter
from datetime import datetime
import re

import generate_private_commercial_delta as dump
from generate_private_commercial_delta import dump_rows, sha256, Stop, ZERO_DATE
from nonfiscal_batch_runner import decode_sql, Stop as ScalarStop

ROOT = Path(__file__).resolve().parents[3]
TABLES_WEB={'inscripcions','curs','cursos','packs','info_pack','respGrups',
            'preu','descomptes','descomptes_grup','recent_titulat'}
TABLES_INTRA={'motiu_canvi'}
TECHNICAL_FIELDS={
 'inscripcions':('ID','IDPAG','ANY','MES','CURS','DATA_BAIXA',
                 'MOTIU_BAIXA','FACTURA_RELACIONADA','TIPUS_INSC'),
 'curs':('ID_CURS','ANY','MES','CURS','ID_PREU'),
 'cursos':('id_Curs','ANY','MES','CURS','ID_PREU'),
 'packs':('ID','ID_PACK','ID_CURS'),
 'info_pack':('ID','ID_PACK','ID_PREU'),
 'respGrups':('ID','IDPAG'),
 'preu':('ID',),
 'descomptes':('ID','ID_PREU'),
 'descomptes_grup':('ID','ID_PREU'),
 'recent_titulat':('ID','ID_INSC'),
 'motiu_canvi':('ID','ID_INSC')
}
INTRA_ENTITY_FIELDS = {'entitats': ('ID', 'ID_RESP'),
                       'entitats_resp': ('ID', 'ID_RESP', 'DATAI', 'DATAF')}
DATETIME_LITERAL = re.compile(r'[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?\Z')


def _datetime_literal(value):
    """A MySQL DATETIME literal, without a timezone or inferred conversion."""
    if not isinstance(value, str) or not DATETIME_LITERAL.fullmatch(value):
        raise Stop('INTRA_ENTITY_EXPLICIT_DATETIME_LITERAL_REQUIRED')
    try:
        result = datetime.fromisoformat(value)
    except ValueError:
        raise Stop('INTRA_ENTITY_INVALID_DATETIME_LITERAL') from None
    if result.year < 1000:
        raise Stop('INTRA_ENTITY_INVALID_DATETIME_LITERAL')
    return result


def intra_entity_temporal_diagnostics(path, as_of_literal):
    """Aggregate the existing UC023 reader candidates, without repairing history.

    ID_RESP identifies a group of preserved versions, not a unique physical row.
    Both interval endpoints are inclusive, exactly as the canonical reader.
    Invalid windows leave full-population counts unqualified (None); qualified
    subsets are named separately and cannot silently turn unknown data into 0.
    """
    as_of = _datetime_literal(as_of_literal)
    before = sha256(path)
    directory = Path(__file__).resolve().parent
    code = [Path(__file__), *[directory / name for name in
        ('generate_private_commercial_delta.py', 'nonfiscal_batch_runner.py',
         'private_io.py', 'sif_snapshot.py')]]
    implementation = {item.name: sha256(item) for item in code}
    rows = {name: [] for name in INTRA_ENTITY_FIELDS}
    for table, row in dump.checked_dump_rows(path, set(INTRA_ENTITY_FIELDS), INTRA_ENTITY_FIELDS):
        rows[table].append({field: row[field] for field in INTRA_ENTITY_FIELDS[table]})
    entities = unique_id(rows['entitats'], 'ID', 'entitats')
    versions = unique_id(rows['entitats_resp'], 'ID', 'entitats_resp')
    counts = Counter({name: 0 for name in (
        'entity_rows', 'responsible_version_rows', 'responsible_group_values',
        'multiversion_group_values', 'entity_group_id_review_rows',
        'responsible_group_id_review_rows', 'invalid_window_rows', 'reversed_window_rows',
        'unqualified_window_group_values', 'entity_missing_group_rows',
        'entity_unqualified_window_rows')})
    groups, invalid_groups = {}, set()

    def group_id(raw):
        try:
            value = positive_id(raw, 'entity_temporal.ID_RESP', nullable=True)
        except Stop:
            return None
        return value if value is not None and 0 < value <= 2**31 - 1 else None

    for row in versions.values():
        counts['responsible_version_rows'] += 1
        group = group_id(row['ID_RESP'])
        if group is None:
            counts['responsible_group_id_review_rows'] += 1
        else:
            groups.setdefault(group, [])
        try:
            start = _datetime_literal(decode_sql(row['DATAI']))
            raw_end = decode_sql(row['DATAF'])
            end = None if raw_end is None else _datetime_literal(raw_end)
        except (Stop, ScalarStop):
            counts['invalid_window_rows'] += 1
            if group is not None:
                invalid_groups.add(group)
            continue
        if end is not None and end < start:
            counts['reversed_window_rows'] += 1
            if group is not None:
                invalid_groups.add(group)
            continue
        if group is not None:
            groups[group].append((start, end))
    group_versions = Counter(group_id(row['ID_RESP']) for row in versions.values())
    counts['responsible_group_values'] = len(groups)
    counts['multiversion_group_values'] = sum(n > 1 for group, n in group_versions.items() if group is not None)
    counts['unqualified_window_group_values'] = len(invalid_groups)
    qualified = {'entity_no_active_candidate_rows': 0, 'entity_one_active_candidate_rows': 0,
                 'entity_multiple_active_candidate_rows': 0}
    for row in entities.values():
        counts['entity_rows'] += 1
        group = group_id(row['ID_RESP'])
        if group is None:
            counts['entity_group_id_review_rows'] += 1
            continue
        if group not in groups:
            counts['entity_missing_group_rows'] += 1
        if group in invalid_groups:
            counts['entity_unqualified_window_rows'] += 1
            continue
        active = sum(start <= as_of and (end is None or end >= as_of)
                     for start, end in groups.get(group, []))
        label = 'no' if active == 0 else 'one' if active == 1 else 'multiple'
        qualified['entity_' + label + '_active_candidate_rows'] += 1
    entity_complete = not (counts['entity_group_id_review_rows'] or counts['responsible_group_id_review_rows'] or
                           counts['entity_unqualified_window_rows'])
    full = dict(counts)
    full.update({name: value if entity_complete else None for name, value in qualified.items()})
    pairs = {'strict_overlap_pairs': 0, 'inclusive_boundary_touch_pairs': 0}
    for intervals in groups.values():
        for position, (start, end) in enumerate(intervals):
            for other_start, other_end in intervals[position + 1:]:
                low, high = max(start, other_start), min(end or datetime.max, other_end or datetime.max)
                if low < high:
                    pairs['strict_overlap_pairs'] += 1
                elif low == high:
                    pairs['inclusive_boundary_touch_pairs'] += 1
    interval_complete = not (counts['invalid_window_rows'] or counts['reversed_window_rows'] or
                             counts['responsible_group_id_review_rows'])
    full.update({name: value if interval_complete else None for name, value in pairs.items()})
    after = sha256(path)
    if after != before:
        raise Stop('INTRA_ENTITY_INPUT_CHANGED_DURING_DIAGNOSTIC')
    if any(sha256(item) != implementation[item.name] for item in code):
        raise Stop('INTRA_ENTITY_IMPLEMENTATION_CHANGED_DURING_DIAGNOSTIC')
    anomalies = ('entity_group_id_review_rows', 'responsible_group_id_review_rows',
                 'invalid_window_rows', 'reversed_window_rows', 'entity_missing_group_rows',
                 'entity_unqualified_window_rows', 'entity_no_active_candidate_rows',
                 'entity_multiple_active_candidate_rows', 'strict_overlap_pairs',
                 'inclusive_boundary_touch_pairs')
    return {'format': 'PRISMA_INTRA_ENTITY_TEMPORAL_CANDIDATES_V1',
        'classification': 'PHP_REFERENCE_DIAGNOSTIC_NOT_PHYSICAL_FK',
        'reference_evidence_id': 'billing_entity_temporal_responsible',
        'as_of_literal': as_of_literal, 'timezone_authority': 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON',
        'interval_endpoints': 'INCLUSIVE', 'source_sha256_before': before, 'source_sha256_after': after,
        'implementation_sha256': implementation, 'counts': full,
        'qualified_entity_active_candidate_counts': qualified,
        'qualified_interval_pair_counts': pairs,
        'entity_active_counts_complete': entity_complete, 'interval_pair_counts_complete': interval_complete,
        'anomalies_observed': any(full.get(name) for name in anomalies) or not (entity_complete and interval_complete),
        'review_required': True, 'history_writes_allowed': False, 'fiscal_entitlement_inferred': False,
        'contains_personal_data': False, 'no_database_connection': True}
def only_technical(table,row):
    # Never retain names, DNI, addresses, passwords or payment details.
    return {col:row.get(col) for col in TECHNICAL_FIELDS[table]}

def positive_id(value, where, nullable=False):
    if value is None or value in ('NULL',"''"):
        if nullable:return None
        raise Stop('EMPTY_TECHNICAL_ID:'+where)
    text=str(value)
    if not text.isdigit():raise Stop('INVALID_TECHNICAL_ID:'+where)
    return int(text)

def course_id(value, where, nullable=False):
    """Preserve the VARCHAR(15) identity, including leading zeroes and letters.

    phpMyAdmin quotes these fields even when all characters are digits. They
    are distinct from the integer enrollment, group and payment identifiers.
    """
    if value is None or value in ('NULL', "''"):
        if nullable:return None
        raise Stop('EMPTY_TECHNICAL_ID:'+where)
    try:
        decoded=decode_sql(str(value))
    except ScalarStop:
        raise Stop('INVALID_COURSE_ID:'+where) from None
    text=str(decoded)
    if not text or len(text)>15 or any(ord(c)<32 for c in text):
        raise Stop('INVALID_COURSE_ID:'+where)
    return text

def checked_file(filename, wanted):
    path=filename.resolve()
    if path==ROOT or ROOT in path.parents or not path.is_file():
        raise Stop('PRIVATE_DUMP_PATH_REQUIRED')
    if sha256(path)!=wanted:raise Stop('PINNED_SOURCE_DUMP_CHANGED')
    return path

def unique_id(rows,key,kind,converter=positive_id):
    result={}
    for row in rows:
        identifier=converter(row.get(key),kind+'.'+key)
        if identifier in result:raise Stop('DUPLICATED_SOURCE_PRIMARY:'+kind)
        result[identifier]=row
    return result

def build(gestio_path,intra_path):
    data={name:[] for name in TABLES_WEB}
    for name,row in dump_rows(gestio_path,TABLES_WEB):
        data[name].append(only_technical(name,row))
    enrollments=unique_id(data['inscripcions'],'ID','inscripcions')
    catalog=unique_id(data['curs'],'ID_CURS','curs',course_id)
    canonical_editions=Counter(tuple(row.get(k) for k in ('ANY','MES','CURS'))
                               for row in catalog.values())
    editions=set()
    edition_ids=set()
    for row in data['cursos']:
        key=(course_id(row.get('id_Curs'),'cursos.id_Curs'),
             row.get('ANY'),row.get('MES'),row.get('CURS'))
        if key in edition_ids:raise Stop('DUPLICATED_EDITION_COMPOSITE')
        edition_ids.add(key)
        editions.add(key[1:])
    packs=unique_id(data['packs'],'ID','packs')
    groups=unique_id(data['respGrups'],'ID','respGrups')
    counters=Counter()
    counters['canonical_curs_edition_duplicate_values']=sum(n>1 for n in canonical_editions.values())
    legacy_editions=Counter(tuple(row.get(k) for k in ('ANY','MES','CURS'))
                            for row in data['cursos'])
    counters['legacy_cursos_edition_duplicate_values']=sum(n>1 for n in legacy_editions.values())
    idpags=set()
    for record in enrollments.values():
        counters['enrollments']+=1
        ident=positive_id(record.get('IDPAG'),'inscripcions.IDPAG',nullable=True)
        if ident:
            idpags.add(ident)
            counters['enrollments_with_positive_idpag']+=1
        else:counters['enrollments_without_positive_idpag']+=1
        edition=(record.get('ANY'),record.get('MES'),record.get('CURS'))
        if edition not in editions:counters['edition_candidate_not_found']+=1
        # Canonical PHP consumers join curs, whereas cursos may have several
        # classroom rows for one edition. Keep both diagnostics independent.
        if not canonical_editions[edition]:counters['canonical_curs_edition_candidate_not_found']+=1
        elif canonical_editions[edition]>1:counters['canonical_curs_edition_ambiguous_enrollments']+=1
        if ZERO_DATE.fullmatch(record.get('DATA_BAIXA') or ''):
            counters['cancellation_zero_date_sentinel_rows']+=1
        elif record.get('DATA_BAIXA') not in (None,'NULL',"''"):
            counters['cancellation_date_present']+=1
            if record.get('MOTIU_BAIXA') in (None,'NULL',"''"):
                counters['cancellation_reason_blank']+=1
        if record.get('FACTURA_RELACIONADA') not in (None,'NULL','0',"''"):
            counters['has_legacy_invoice_group_reference']+=1
    idpag_multiplicity=Counter(positive_id(x.get('IDPAG'),'inscripcions.IDPAG',True)
                               for x in enrollments.values())
    counters['shared_idpag_values']=sum(1 for k,n in idpag_multiplicity.items() if k and n>1)
    counters['shared_idpag_enrollment_rows']=sum(n for k,n in idpag_multiplicity.items() if k and n>1)
    pack_headers=Counter(positive_id(row.get('ID_PACK'),'info_pack.ID_PACK')
                         for row in data['info_pack'])
    counters['pack_header_rows']=len(data['info_pack'])
    counters['pack_header_duplicate_business_id_values']=sum(n>1 for n in pack_headers.values())
    component_pairs=Counter()
    for row in packs.values():
        counters['pack_membership_rows']+=1
        linked=course_id(row.get('ID_CURS'),'packs.ID_CURS',nullable=True)
        if linked not in catalog:counters['pack_course_catalog_candidate_not_found']+=1
        header=positive_id(row.get('ID_PACK'),'packs.ID_PACK',nullable=True)
        if header not in pack_headers:counters['pack_header_candidate_not_found']+=1
        component_pairs[(header,linked)]+=1
    counters['pack_component_repeated_pair_extra_rows']=sum(n-1 for n in component_pairs.values() if n>1)
    group_idpags=Counter(positive_id(row.get('IDPAG'),'respGrups.IDPAG',True)
                         for row in groups.values())
    counters['group_contact_duplicate_idpag_values']=sum(n>1 for n in group_idpags.values())
    for row in groups.values():
        counters['group_contact_rows']+=1
        ident=positive_id(row.get('IDPAG'),'respGrups.IDPAG',nullable=True)
        if not ident or ident not in idpags:
            counters['group_idpag_enrollment_candidate_not_found']+=1
    for row in enrollments.values():
        if row.get('TIPUS_INSC')=="'G'":
            group=positive_id(row.get('IDPAG'),'inscripcions.IDPAG',True)
            if not group_idpags[group]:counters['historical_group_enrollment_contact_absent_rows']+=1
            elif group_idpags[group]>1:counters['historical_group_enrollment_contact_ambiguous_rows']+=1
    prices=unique_id(data['preu'],'ID','preu')
    for table in ('curs','cursos','info_pack','descomptes','descomptes_grup'):
        for row in data[table]:
            price=positive_id(row.get('ID_PREU'),table+'.ID_PREU',True)
            if price and price not in prices:counters[table+'_price_candidate_not_found']+=1
    for row in data['recent_titulat']:
        linked=positive_id(row.get('ID_INSC'),'recent_titulat.ID_INSC',True)
        if linked not in enrollments:counters['recent_titulat_enrollment_candidate_not_found']+=1
    change_rows=(only_technical(table,row)
                 for table,row in dump_rows(intra_path,TABLES_INTRA))
    changes=unique_id(change_rows,'ID','motiu_canvi')
    for row in changes.values():
        counters['historical_course_change_rows']+=1
        old=positive_id(row.get('ID_INSC'),'motiu_canvi.ID_INSC',True)
        if old not in enrollments:counters['course_change_source_enrollment_absent']+=1
    return {
        'format':'PRISMA_NONFISCAL_LINEAGE_AGGREGATE_V1',
        'status':'SOURCE_ONLY_NOT_TARGET_ACCEPTANCE',
        'dump_sha256':{'legacy_gestio':sha256(gestio_path),
                        'intranet_original':sha256(intra_path)},
        'counts':dict(sorted(counters.items())),
        'source_pk_unique':True,
        'source_edition_composite_unique':True,
        'curs_and_cursos_are_independent_preserved_source_models':True,
        'relationship_anomalies_are_review_only_no_fk_or_repair_inferred':True,
        'idpag_is_not_unique_by_design':True,
        'unknown_edition_is_review_not_economic_action':True,
        'course_change_destinations_not_in_source':True,
        'not_a_fiscal_or_money_reconciliation':True,
        'missing_target_pk_check_required':True,
        'contains_personal_data':False,
    }

def main(argv=None):
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--gestio',type=Path,required=True)
    p.add_argument('--intranet',type=Path,required=True)
    p.add_argument('--out-private',type=Path,required=True)
    a=p.parse_args(argv)
    try:
        pinned=json.loads((Path(__file__).parent/'source_snapshots_2026_10_29.json').read_text())['sources']
        gestio=checked_file(a.gestio,pinned['legacy_gestio']['sha256'])
        intra=checked_file(a.intranet,pinned['intranet_original']['sha256'])
        output=a.out_private.resolve()
        if output==ROOT or ROOT in output.parents or output.exists() or not output.parent.is_dir():
            raise Stop('OUTPUT_MUST_BE_NEW_AND_PRIVATE')
        result=build(gestio,intra)
        flags=os.O_WRONLY|os.O_CREAT|os.O_EXCL
        fd=os.open(output,flags,0o600)
        with os.fdopen(fd,'w',encoding='utf8') as stream:
            json.dump(result,stream,ensure_ascii=False,sort_keys=True,indent=2)
            stream.write('\n')
        print(json.dumps({'ok':True,'status':'SOURCE_AGGREGATE_PREPARED',
                          'source_rows':result['counts'].get('enrollments',0),
                          'course_changes':result['counts'].get('historical_course_change_rows',0)}))
        return 0
    except (Stop,OSError,ValueError,KeyError,UnicodeError):
        print(json.dumps({'ok':False,'code':'SOURCE_LINEAGE_REVIEW_REQUIRED'}),file=sys.stderr)
        return 2

if __name__=='__main__':raise SystemExit(main())
