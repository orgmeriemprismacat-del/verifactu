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
