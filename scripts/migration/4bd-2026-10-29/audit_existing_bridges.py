"""Read-only aggregate verification of existing WEB/SIF projections.

Checks exact group/UUID pairs and explicit INSCRIPCIO references only. Does not
infer fiscal identity from an invoice number, IDPAG or group membership.
"""
import io
import zipfile
from collections import Counter
import generate_private_commercial_delta as source
from nonfiscal_batch_runner import decode_sql


def audit(web_dump,sif_zip):
    enrollment_ids=set();web_pairs=set();sif_pairs=set();sif_invoices=set();references=[];stats=Counter({key:0 for key in ('web_bridge_incomplete_rows','web_duplicate_group_uuid_pairs','sif_duplicate_invoice_uuid_rows','fact_rels_invoice_orphans','factura_linia_invoice_orphans','fact_rels_explicit_inscription_orphans','factura_linia_explicit_inscription_orphans')})
    for table,row in source.dump_rows(web_dump,{'inscripcions','fact_rels'}):
        if table=='inscripcions':
            ident=decode_sql(row['ID'])
            if ident in enrollment_ids:raise source.Stop('DUPLICATED_TARGET_ENROLLMENT_ID')
            enrollment_ids.add(ident);continue
        stats['web_bridge_rows']+=1
        group=decode_sql(row['FACTURA_RELACIONADA']);uuid=decode_sql(row['UUID_FACTURA'])
        if group is None or uuid is None:stats['web_bridge_incomplete_rows']+=1;continue
        pair=(group,uuid)
        if pair in web_pairs:stats['web_duplicate_group_uuid_pairs']+=1
        web_pairs.add(pair)
    with zipfile.ZipFile(sif_zip) as archive:
        names=[n for n in archive.namelist() if n.lower().endswith('.sql')]
        if len(names)!=1:raise source.Stop('EXPECTED_SINGLE_SIF_SQL_MEMBER')
        with archive.open(names[0]) as raw,io.TextIOWrapper(raw,encoding='utf8',errors='strict') as stream:
            for table,row in source.stream_dump_rows(stream,{'factura','fact_rels','factura_linia'}):
                uuid=decode_sql(row['UUID_FACTURA'])
                if table=='factura':
                    if uuid in sif_invoices:stats['sif_duplicate_invoice_uuid_rows']+=1
                    sif_invoices.add(uuid);continue
                if table=='fact_rels':
                    stats['sif_relation_rows']+=1
                    group=decode_sql(row.get('FACTURA_RELACIONADA','NULL'))
                    if group is not None and uuid is not None:sif_pairs.add((group,uuid))
                source_type=decode_sql(row.get('SOURCE_TYPE','NULL'))
                sid=decode_sql(row.get('SOURCE_ID','NULL'))
                references.append((table,uuid,source_type,sid))
    stats['web_target_enrollments']=len(enrollment_ids)
    stats['web_group_uuid_pairs']=len(web_pairs)
    stats['sif_group_uuid_pairs']=len(sif_pairs)
    stats['matched_group_uuid_pairs']=len(web_pairs&sif_pairs)
    stats['web_group_uuid_pairs_absent_in_sif_relations']=len(web_pairs-sif_pairs)
    stats['sif_group_uuid_pairs_absent_in_web']=len(sif_pairs-web_pairs)
    stats['web_bridge_uuid_absent_in_sif_invoice']=sum(uuid not in sif_invoices for _,uuid in web_pairs)
    for table,uuid,kind,sid in references:
        if uuid not in sif_invoices:stats[table+'_invoice_orphans']+=1
        if kind=='INSCRIPCIO':
            stats[table+'_explicit_inscription_refs']+=1
            if sid not in enrollment_ids:stats[table+'_explicit_inscription_orphans']+=1
    return {'format':'PRISMA_EXISTING_WEB_SIF_BRIDGES_V1','mode':'OFFLINE_SELECT_EQUIVALENT_AGGREGATES',
            'counts':dict(sorted(stats.items())),
            'source_sha256':{'web_dev':source.sha256(web_dump),'sif_dev':source.sha256(sif_zip)},
            'no_projection_rows_written':True,'not_an_invoice_material_reconciliation':True,
            'group_membership_does_not_prove_inscription_entitlement':True}
