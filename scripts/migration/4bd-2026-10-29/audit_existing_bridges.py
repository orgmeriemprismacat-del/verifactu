"""Read-only aggregate verification of existing WEB/SIF projections.

Checks exact group/UUID pairs and explicit INSCRIPCIO references. Separately
counts ENROLLMENT candidates used by the student-economic reader; this is
not a global alias, physical FK, invoice entitlement or writer contract.
"""
from sif_snapshot import open_sql
from collections import Counter
from decimal import Decimal
import re
import generate_private_commercial_delta as source
from nonfiscal_batch_runner import decode_sql

ENROLLMENT_READER_METRICS = ('candidate_refs', 'valid_refs', 'matched_refs',
    'orphan_refs', 'source_id_review', 'source_type_review')


def audit_preservation(original_web, expected_original_sha256, current_web,
                       expected_current_sha256):
    """Preserve supplied WEB resource links and the existing state shadow.

    Reuse the same pinned original-column comparator as SIF. This deliberately
    does not interpret the resource kind, create links, reconcile UUID targets,
    promote WEB.estat to master data or validate current hosting. Those scopes
    remain separate from exact preservation of cells already in the export.
    """
    from sif_dev.audit_baseline58_data import audit_preservation as compare
    result = compare(original_web, expected_original_sha256, current_web,
                     expected_current_sha256, logical_schema='web_dev')
    result['existing_reference_audit_required_separately'] = True
    result['web_estat_master_authority_inferred'] = False
    result['resource_link_entitlement_or_fiscal_truth_inferred'] = False
    return result


def canonical_enrollment_id(value):
    """Only enrollment integer identity, matching the canonical PHP reader.

    UUID, group, course and payment identities must not use this conversion.
    Text with leading zeroes is review data, not an alias accepted implicitly.
    """
    if isinstance(value, bool):
        return None
    if isinstance(value, Decimal):
        if not value.is_finite() or value < 1 or value > 2**63 - 1 or value != value.to_integral_value():
            return None
        result = int(value)
    elif isinstance(value, int):
        result = value
    elif isinstance(value, str) and len(value) <= 19 and re.fullmatch(r'[1-9][0-9]*', value):
        result = int(value)
    else:
        return None
    return result if 0 < result <= 2**63 - 1 else None


def audit(web_dump,sif_zip):
    enrollment_ids=set();web_pairs=set();sif_pairs=set();sif_invoices=set();references=[];stats=Counter({key:0 for key in ('web_bridge_incomplete_rows','web_duplicate_group_uuid_pairs','sif_duplicate_invoice_uuid_rows','fact_rels_invoice_orphans','factura_linia_invoice_orphans','fact_rels_explicit_inscription_orphans','factura_linia_explicit_inscription_orphans')})
    for table,row in source.dump_rows(web_dump,{'inscripcions','fact_rels'}):
        if table=='inscripcions':
            ident=canonical_enrollment_id(decode_sql(row['ID']))
            if ident is None:raise source.Stop('INVALID_TARGET_ENROLLMENT_ID')
            if ident in enrollment_ids:raise source.Stop('DUPLICATED_TARGET_ENROLLMENT_ID')
            enrollment_ids.add(ident);continue
        stats['web_bridge_rows']+=1
        if not {'FACTURA_RELACIONADA','SIF_UUID_FACTURA'}.issubset(row):
            raise source.Stop('WEB_BRIDGE_PHYSICAL_COLUMNS_MISSING')
        group=decode_sql(row['FACTURA_RELACIONADA']);uuid=decode_sql(row['SIF_UUID_FACTURA'])
        if group is None or uuid is None:stats['web_bridge_incomplete_rows']+=1;continue
        pair=(group,uuid)
        if pair in web_pairs:stats['web_duplicate_group_uuid_pairs']+=1
        web_pairs.add(pair)
    with open_sql(sif_zip) as stream:
        for table,row in source.stream_dump_rows(stream,{'factura','fact_rels','factura_linia'}):
            uuid=decode_sql(row['UUID_FACTURA'])
            if table=='factura':
                if uuid in sif_invoices:stats['sif_duplicate_invoice_uuid_rows']+=1
                sif_invoices.add(uuid);continue
            if table=='fact_rels':
                stats['sif_relation_rows']+=1
                group=decode_sql(row.get('FACTURA_RELACIONADA','NULL'))
                if group is not None and uuid is not None:sif_pairs.add((group,uuid))
            raw_source_type=decode_sql(row.get('SOURCE_TYPE','NULL'))
            source_type=raw_source_type.strip().upper() if isinstance(raw_source_type,str) else raw_source_type
            sid=decode_sql(row.get('SOURCE_ID','NULL'))
            references.append((table,uuid,source_type,sid,raw_source_type))
    stats['web_target_enrollments']=len(enrollment_ids)
    stats['web_group_uuid_pairs']=len(web_pairs)
    stats['sif_group_uuid_pairs']=len(sif_pairs)
    stats['matched_group_uuid_pairs']=len(web_pairs&sif_pairs)
    stats['web_group_uuid_pairs_absent_in_sif_relations']=len(web_pairs-sif_pairs)
    stats['sif_group_uuid_pairs_absent_in_web']=len(sif_pairs-web_pairs)
    stats['web_bridge_uuid_absent_in_sif_invoice']=sum(uuid not in sif_invoices for _,uuid in web_pairs)
    for table,uuid,kind,sid,raw_kind in references:
        if uuid not in sif_invoices:stats[table+'_invoice_orphans']+=1
        if kind=='INSCRIPCIO':
            stats[table+'_explicit_inscription_refs']+=1
            canonical=canonical_enrollment_id(sid)
            if canonical is None:
                stats[table+'_invalid_inscription_source_id_review']+=1
                continue
            stats[table+'_valid_explicit_inscription_refs']+=1
            if canonical not in enrollment_ids:stats[table+'_explicit_inscription_orphans']+=1
        elif kind=='ENROLLMENT':
            prefix=table+'_enrollment_reader_'
            stats[prefix+'candidate_refs']+=1
            # The evidenced SQL uses UPPER, without TRIM. Padded tags are
            # review candidates only, never accepted by Python coercion.
            if raw_kind!=raw_kind.strip():
                stats[prefix+'source_type_review']+=1
                continue
            canonical=canonical_enrollment_id(sid)
            if canonical is None:
                stats[prefix+'source_id_review']+=1
                continue
            stats[prefix+'valid_refs']+=1
            stats[prefix+('matched_refs' if canonical in enrollment_ids else 'orphan_refs')]+=1
    for table in ('fact_rels','factura_linia'):
        stats.setdefault(table+'_invalid_inscription_source_id_review',0)
        for metric in ENROLLMENT_READER_METRICS:
            stats.setdefault(table+'_enrollment_reader_'+metric,0)
    return {'format':'PRISMA_EXISTING_WEB_SIF_BRIDGES_V1','mode':'OFFLINE_SELECT_EQUIVALENT_AGGREGATES',
            'legacy_mode_name_is_not_mysql_equivalence_proof':True,
            'counts':dict(sorted(stats.items())),
            'source_sha256':{'web_dev':source.sha256(web_dump),'sif_dev':source.sha256(sif_zip)},
            'comparison_policy_version':3,
            'inscription_comparison_policy_unchanged':True,
            'enrollment_id_policy':'CANONICAL_POSITIVE_PHP_SIGNED_64BIT_INTEGER',
            'invalid_source_id_review_reason':'INVALID_SOURCE_ID_REVIEW',
            'invalid_source_ids_are_review_not_absent_enrollments':True,
            'uuid_group_and_payment_ids_are_not_normalized':True,
            'source_type_aliases_not_assessed':[],
            'source_type_scope':['INSCRIPCIO','ENROLLMENT'],
            'source_types_outside_scope_not_assessed':True,
            'enrollment_reader_reference_scope':{
                'classification':'READER_CANDIDATE_REFERENCE_ONLY',
                'reference_evidence_id':'student_economic_enrollment_reader',
                'global_alias_equivalence_asserted':False,
                'relation_type_or_channel_filter_applied':False,
                'padded_source_tags_require_review_without_id_match':True,
                'mysql_type_or_collation_equivalence_asserted':False,
                'invoice_entitlement_or_import_authorization_inferred':False},
            'no_projection_rows_written':True,'not_an_invoice_material_reconciliation':True,
            'application_allowed':False,'full_reference_orphan_postflight_complete':False,
            'group_membership_does_not_prove_inscription_entitlement':True}
