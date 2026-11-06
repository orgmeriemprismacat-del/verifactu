#!/usr/bin/env python3
"""One offline preparation pipeline for pinned original dumps and private ETL.

Structure stays canonical SQL. Data uses deterministic generators, followed by
nonfiscal batches. Historical invoices are compared read-only and exported ONLY to the PR #870 review
contract; this pipeline never creates an invoice, payment, UUID or fiscal hash.
"""
from __future__ import annotations
import argparse
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import re
import stat
import sys
import sif_snapshot

import generate_private_commercial_delta as commercial
import generate_private_intra_delta as intra
import nonfiscal_batch_runner as batches
import private_io
import dump_schema
import audit_existing_bridges
import verify_uc011_handoff_schema as handoff_schema
import reconcile_nonfiscal_source_lineage as lineage
import build_table_migration_plan as table_plan
import prepare_commercial_history_review as commercial_history
import prepare_uc011_material_handoff as invoice_material
import export_intra_rbac_snapshot as current_rbac
import prepare_idpag_sequence_schema as idpag_schema
import prepare_private_divergence_dossier as divergence_dossier
import prepare_private_authoritative_updates as authoritative_updates
import reconcile_current_references as reference_diagnostics
import reconcile_current_copy_targets as copy_diagnostics
import collect_declared_fk_orphans as declared_fk
import prepare_uc011_rectification_handoff as rectification_handoff
import reconcile_administrative_invoice_history as administrative_history
import prepare_uc011_existing_lineage_projection as existing_lineage
import prepare_uc011_student_history_handoff as student_history
from sif_dev import audit_baseline58_data as baseline_data

HERE=Path(__file__).resolve().parent
REPO=HERE.parents[2]
POSTFLIGHT_PINS=HERE/'source_snapshots_2026_10_29.json'
POSTFLIGHT_TARGETS=frozenset({'web_dev','gestio_dev','intra_dev','sif_dev'})
PRESERVATION_ORIGINALS=frozenset({'sif_dev','web_dev'})
PUBLICATION_PROFILES={
    'preparation':('.preparation-report.pending','preparation_report.json'),
    'postflight':('.postflight-report.pending','postflight_report.json')}
UC011_COLUMNS={
 'legacy':('id','num','tipus','any','ordre'),
 'sif':('UUID_FACTURA','IDEMPOTENCY_KEY','NUM_VISIBLE','TIPUS_SERIE','ANY_FACT','NUM_SEQ',
        'ESTAT_FACTURA','ESTAT_AEAT','SOURCE_CHANNEL'),
 'claims':('SOURCE_TYPE','SOURCE_ID','UUID_FACTURA','IDEMPOTENCY_KEY'),
 'relations':('SOURCE_TYPE','SOURCE_ID','RELATION_TYPE','UUID_FACTURA')}
UC011_TABLES={'factura':'sif','historical_invoice_legacy_coverage':'claims','fact_rels':'relations'}


def web_data_execution_sequence():
    """Describe separate reviewed phases; never execute DDL or connect offline."""
    idpag_schema.canonical_create();idpag_schema.canonical_alter()
    return {
        'format':'PRISMA_WEB_DATA_EXECUTION_SEQUENCE_V1',
        'application_allowed':False,'no_connections_made':True,
        'live_target_schema_not_assumed_from_dump':True,
        'idpag_structure':{
            'runner':'prepare_idpag_sequence_schema.py',
            'reviewed_actions':['CREATE_TABLE','ADD_SINGLETON_CHECK','NONE'],
            'missing_table_policy':'CREATE_CANONICAL_EMPTY_TABLE_BEFORE_DATA',
            'divergent_table_policy':'REVIEW_WITHOUT_OVERWRITE',
            'counter_initialization_in_this_phase':False,
            'create_source':str(idpag_schema.CREATE_SOURCE.relative_to(REPO)),
            'create_source_sha256':idpag_schema.CREATE_SOURCE_SHA256,
            'check_source':str(idpag_schema.SOURCE.relative_to(REPO)),
            'check_source_sha256':idpag_schema.SOURCE_SHA256},
        'phases':[
            {'id':'live_schema_preflight','mode':'SELECT_ONLY',
             'requires':['current_target_metadata','review_existing_partial_changes']},
            {'id':'idpag_structure','runner':'prepare_idpag_sequence_schema.py',
             'after':['live_schema_preflight'],'requires':['fresh_reviewed_private_schema_plan',
                 'all_idpag_writers_quiesced'],'no_rows_written':True},
            {'id':'other_web_structure','runner':'additive_schema_runner.py --domain web',
             'after':['live_schema_preflight'],'requires':['fresh_reviewed_private_schema_plan']},
            {'id':'web_source_updates_dry_run','runner':'nonfiscal_batch_runner.py --mode dry-run --update-plan',
             'after':['idpag_structure','other_web_structure'],
             'optional_when_no_approved_conflicts':True},
            {'id':'web_source_updates_apply','runner':'nonfiscal_batch_runner.py --mode apply --update-plan',
             'after':['web_source_updates_dry_run'],
             'requires':['reviewed_source_authority_plan_and_external_sha256',
                         'exact_expected_before_or_already_after',
                         'approved_nonfiscal_source_columns_only'],
             'source_authority_decision':'C37','preserve_original_idpag':True,
             'optional_when_no_approved_conflicts':True},
            {'id':'web_source_updates_verify','runner':'nonfiscal_batch_runner.py --mode verify --update-plan',
             'after':['web_source_updates_apply'],
             'requires':['all_planned_updates_equal_authoritative_source'],
             'optional_when_no_approved_conflicts':True},
            {'id':'web_data_dry_run','runner':'nonfiscal_batch_runner.py --mode dry-run',
             'after':['web_source_updates_verify']},
            {'id':'web_data_apply','runner':'nonfiscal_batch_runner.py --mode apply',
             'after':['web_data_dry_run'],'requires':['reviewed_complete_web_batch_selection',
                 'no_unresolved_web_conflicts_or_exact_current_conflict_proof'],
             'conflict_review_runner':'snapshot_conflict_resolution.py',
             'preserve_original_idpag':True,'initial_conflict_index_immutable':True},
            {'id':'web_data_verify','runner':'nonfiscal_batch_runner.py --mode verify',
             'after':['web_data_apply'],'requires':['all_web_batches_verified',
                 'no_max_batches_limit','no_partial_web_table_selection',
                 'zero_missing_or_divergent_rows','fresh_target_reconciliation']},
            {'id':'fresh_idpag_highwater','runner':'finalize_web_data_migration.py',
             'reuses':'reconcile_idpag_highwater.py',
             'after':['web_data_verify'],'requires':['new_post_import_private_plan',
                 'all_idpag_writers_quiesced'],'monotonic_only':True,
             'verification_scope':'WEB_PACKAGE_ROWS_ONLY',
             'optional_additional_scope':'ALL_PINNED_WEB_COPY_CONFLICTS_INCLUDING_TABLES_WITHOUT_BATCHES',
             'outside_scope_conflicts_keep_global_review_required':True,
             'full_history_reconciliation_complete':False,
             'reserves_new_id':False,'enables_allocator':False}],
        'sif_boundary':{'included_in_nonfiscal_execution':False,
            'requires_canonical_schema_ledger_review':True,'manual_ledger_writes':False,
            'standalone_sql_errors_do_not_authorize_bypass':True},
        'dry_run_is_not_import_verification':True,
        'execution_is_not_performed_by_this_manifest':True}

def validate_inputs(inputs,scope):
    pinned=json.loads(POSTFLIGHT_PINS.read_text())['sources']
    required=set(pinned) if scope=='all' else {'intranet_original','intra_dev'}
    if set(inputs)!=required:raise commercial.Stop('SOURCE_FILE_SET_INCOMPLETE')
    hashes={}
    for name,path in inputs.items():
        private_io.outside(path)
        actual=commercial.sha256(path)
        accepted=[pinned[name],*pinned[name].get('accepted_alternatives',[])]
        if actual not in {record['sha256'] for record in accepted}:
            raise commercial.Stop('SOURCE_SNAPSHOT_SHA_MISMATCH:'+name)
        hashes[name]=actual
    return dict(sorted(hashes.items()))

def schema_summary(path):
    if path.suffix.lower()=='.zip':
        with sif_snapshot.open_sql(path) as stream:
            sql=list(table_plan.ddl_statements_from_stream(stream))
        if not sql:raise commercial.Stop('NO_DUMP_DDL_FOUND')
    else:sql=dump_schema.extract(path)
    tables=[]
    for statement in sql:
        match=re.match(r'^CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)',statement,re.I)
        if match:tables.append(match[1])
    if len(tables)!=len(set(tables)):raise commercial.Stop('DUPLICATED_SOURCE_TABLE_DDL')
    return {'table_count':len(tables),'tables':sorted(tables),'ddl_statement_count':len(sql)}


def prepare_reference_reports(inputs, hashes, output, generated=None,*,source_profile='current91-c43',source_profile_sha256=None):
    """Compose existing readers once; preserve their previous aggregate artifacts."""
    originals={name:inputs[name] for name in reference_diagnostics.ORIGINALS}
    targets={name:inputs[name] for name in ('web_dev','intra_dev','sif_dev')}
    profile_options={} if source_profile=='current91-c43' and source_profile_sha256 is None else \
        {'source_profile':source_profile,'source_profile_sha256':source_profile_sha256}
    report=reference_diagnostics.reconcile(originals,targets,
        {name:hashes[name] for name in targets},output/'reference_diagnostics.json',**profile_options)
    if generated is not None:generated.json('reference_diagnostics.json',report)
    reused=report['reused_aggregate_reports']
    source=reused['original_lineage']
    target=dict(reused['current_lineage'])
    target['status']='TARGET_TECHNICAL_LINEAGE_NOT_FISCAL_ACCEPTANCE'
    target['dump_sha256']={name:hashes[name] for name in ('web_dev','intra_dev')}
    bridge=reused['web_sif_bridges']
    if bridge is None:raise commercial.Stop('SIF_REFERENCE_AGGREGATE_REQUIRED_IN_FULL_PREPARATION')
    for name,value in (('source_lineage.json',source),('target_lineage.json',target),
                       ('existing_web_sif_bridges.json',bridge)):
        private_io.write(output/name,json.dumps(value,indent=2)+'\n')
        if generated is not None:generated.json(name,value,ensure_ascii=True)
    if generated is not None:generated.verify()
    return report,source,bridge


def prepare_divergence_review(inputs, output):
    """Provide actionable private differences, never a resolution or writer."""
    bundle=output/'batches'
    index=json.loads((bundle/'manifest.json').read_text())['unresolved_source_vs_dest_conflicts']
    scope=sorted(name for name,count in index.items() if count and
        name.rsplit('.',1)[1].lower()!='params' and
        name not in divergence_dossier.conflicts.NOT_COPY_AUTHORITY)
    if not scope:
        return {'status':'NOT_GENERATED_NO_COPY_CONFLICTS',
                'global_initial_conflict_rows':sum(index.values()),
                'configuration_and_outside_copy_domains_still_require_review':True,
                'full_package_certified_complete':False,'application_allowed':False}
    sources={name:inputs[name] for name in divergence_dossier.conflicts.INPUT_KEYS}
    report=divergence_dossier.build(bundle,sources,scope,output/'initial_divergence_review')
    return {'status':'GENERATED_PRIVATE_OWNER_REVIEW_NOT_RESOLUTION',**report}


def prepare_authoritative_updates(inputs, output):
    """Compose C37's private update producer; keep INSERT authority immutable."""
    bundle=output/'batches'
    index=json.loads((bundle/'manifest.json').read_text())['unresolved_source_vs_dest_conflicts']
    scope=sorted(name for name,count in index.items() if count and
                 name in authoritative_updates.ALLOWED_TABLES)
    if not scope:
        return {'status':'NOT_GENERATED_NO_APPROVED_COPY_CONFLICTS',
                'decision_id':authoritative_updates.DECISION_ID,
                'global_initial_conflict_rows':sum(index.values()),
                'prepared_update_rows':0,
                'unapproved_domains_still_require_review':True,
                'application_performed':False,'application_allowed':False,
                'no_connections_made':True}
    sources={name:inputs[name] for name in divergence_dossier.conflicts.INPUT_KEYS}
    report=authoritative_updates.build(bundle,sources,
        output/'authoritative_nonfiscal_updates',only_tables=scope)
    counts={name:index[name] for name in scope}
    if not isinstance(report,dict) or report.get('status')!='PREPARED_NOT_APPLIED' or \
            report.get('decision_id')!=authoritative_updates.DECISION_ID or \
            report.get('source_authority')!=authoritative_updates.SOURCE_AUTHORITY or \
            report.get('scoped_update_rows_by_table')!=counts or \
            report.get('scoped_update_rows')!=sum(counts.values()) or \
            report.get('global_initial_conflict_rows')!=sum(index.values()) or \
            report.get('outside_scope_initial_conflict_rows')!=sum(index.values())-sum(counts.values()) or \
            type(report.get('approved_changed_fields')) is not int or \
            report['approved_changed_fields']<sum(counts.values()) or \
            any(report.get(key) is not False for key in ('application_performed','live_verification_performed',
                'historical_reconciliation_complete')) or \
            any(report.get(key) is not True for key in ('no_connections_made',
                'external_reviewed_plan_sha256_required','source_reconstruction_required_at_load')) or \
            not isinstance(report.get('files_sha256'),dict) or \
            set(report['files_sha256'])!={authoritative_updates.PLAN_FILE}:
        raise commercial.Stop('AUTHORITATIVE_UPDATE_COMPOSITION_CHANGED')
    return report


def declared_fk_requirements(scope):
    """Describe a later read-only postflight; never collect from an offline run."""
    declared_fk._generator()
    return {'format':'PRISMA_DECLARED_FK_POSTFLIGHT_REQUIREMENTS_V1',
        'collector':'scripts/migration/4bd-2026-10-29/collect_declared_fk_orphans.py',
        'generator':'scripts/migration/4bd-2026-10-29/02_declared_fk_orphan_queries_readonly.sql',
        'generator_sha256':declared_fk.GENERATOR_SHA256,
        'target_schemas':['intra_dev'] if scope=='intra' else sorted(declared_fk.DEV_SCHEMAS),
        'requires':['explicit_actual_schema_and_server_uuid','dedicated_autocommit_connection',
                    'declared_writer_quiescence','visible_catalog_before_and_after',
                    'all_generated_counts_or_explicit_unknowns','sufficient_metadata_visibility'],
        'live_collection_performed':False,'physical_fk_orphan_counts':None,
        'schema_wide_fk_coverage_certified':False,
        'receipt_digest_is_not_server_signature':True,
        'full_reference_orphan_postflight_complete':False,'application_allowed':False}


def prepare_rectification_review(output, owner_checkout, owner_ref):
    if owner_ref!=invoice_material.REVIEWED_PDO_R_OWNER_REF:
        return {'status':'NOT_PREPARED_REVIEWED_R_BUILDER_PROFILE_NOT_SELECTED',
                'requires_owner_ref':invoice_material.REVIEWED_PDO_R_OWNER_REF,
                'owner_code_invoked_by_preparer':False,'ready_for_import':False,
                'application_allowed':False}
    if owner_checkout is None:
        raise commercial.Stop('UC011_R_REVIEW_OWNER_CHECKOUT_REQUIRED')
    report=rectification_handoff.prepare(output/'uc011_material_handoff',output/'uc011_review_csv',
        owner_checkout,owner_ref,output/'uc011_rectification_handoff')
    return {'status':'PREPARED_FOR_OWNER_R_BUILDER_REVIEW_ONLY',**report}


def prepare_administrative_history_review(inputs, hashes, output):
    report=administrative_history.reconcile(inputs['legacy_gestio'],inputs['gestio_dev'],
        hashes['gestio_dev'],output/'administrative_invoice_history',
        sif_snapshot_path=inputs['sif_dev'],expected_sif_sha256=hashes['sif_dev'])
    if report.get('source_sha256')!={'legacy_gestio':hashes['legacy_gestio']} or \
            report.get('target_export_sha256')!={'gestio_dev':hashes['gestio_dev']} or \
            report.get('archive_alias_explanations',{}).get('SIF_snapshot_sha256')!=hashes['sif_dev'] or \
            report.get('no_connections_made') is not True or any(report.get(key) is not False
                for key in ('application_allowed','sql_deltas_created','owner_writer_or_allowlists_changed')):
        raise commercial.Stop('ADMIN_HISTORY_REVIEW_COMPOSITION_CHANGED')
    return report


def preservation_postflight_requirements(hashes):
    """Describe protected existing cells; never label initial exports current."""
    profiles={}
    for name in sorted(PRESERVATION_ORIGINALS):
        tables=sorted(baseline_data.PRESERVATION_SCOPES[name])
        normalizations=sorted(set(tables)&set(baseline_data.NORMALIZATION_CONTRACTS))
        profiles[name]={'original_source_sha256':hashes[name], 'tables':tables,
            'table_count':len(tables),'strict_table_count':len(tables)-len(normalizations),
            'canonical_normalization_tables':normalizations,
            'current_snapshot_required_from_four_target_manifest':True,
            'external_manifest_sha256_required':True,
            'original_columns_only_preserved':True,
            'current_original_column_values_checked':False}
    return {'format':'PRISMA_EXISTING_DATA_PRESERVATION_REQUIREMENTS_V1',
        'status':'NOT_ASSESSED_CURRENT_TARGET_EXPORTS_REQUIRED','profiles':profiles,
        'source_pin_contract':'source_snapshots_2026_10_29.json',
        'source_pin_contract_sha256':commercial.sha256(POSTFLIGHT_PINS),
        'original_input_phase':'PINNED_ORIGINAL_EXPORTS_NOT_CURRENT_TARGET_VERIFICATION',
        'same_input_snapshot_is_only_self_assay':True,
        'canonical_normalizations_are_not_implicitly_accepted':True,
        'review_required':True,'application_allowed':False,'no_connections_made':True,
        'current_original_column_values_checked':False,'all_data_migrated':False}


def prepare_existing_lineage_review(inputs, hashes, output):
    report=existing_lineage.prepare(inputs['sif_dev'],output/'uc011_existing_lineage_projection')
    if report.get('source_sha256')!={'sif_dev':hashes['sif_dev']} or any(
            report.get(key) is not False for key in ('database_connections_made','owner_code_invoked',
                'consumer_selected_for_this_handoff','ready_for_import','application_allowed')):
        raise commercial.Stop('UC011_EXISTING_LINEAGE_COMPOSITION_CHANGED')
    return report


def _student_history_artifact_binding(report, hashes, output, implementation):
    """Qualify the existing producer's report/files, never parse source rows."""
    error='UC011_STUDENT_HISTORY_COMPOSITION_CHANGED'
    try:
        contract=student_history._contract()
        projections=contract['projections']
        expected_sources={name:hashes[name] for name in ('legacy_gestio','sif_dev')}
        coverage={name:{table:sorted(set(columns)) for table,columns in
                       student_history._requirements(projections,name).items()}
                  for name in expected_sources}
        if not isinstance(report,dict) or report.get('format')!=student_history.FORMAT or \
                report.get('source_sha256')!=expected_sources or \
                report.get('sif_source_kind')!='APPROVED_INITIAL_SNAPSHOT' or \
                report.get('owner_ref')!=contract['owner_ref'] or \
                report.get('schema_and_insert_column_coverage')!=coverage or \
                report.get('implementation_sha256')!=implementation or \
                student_history.implementation_hashes()!=implementation:
            raise commercial.Stop(error)
        false_flags=('source_freshness_or_server_identity_certified','simultaneous_snapshot_certified',
            'owner_preflight_executed','database_connections_made','owner_code_invoked',
            'selected_126b_profile_changed','existing_four_csv_or_descriptor_modified',
            'hmac_secret_accessed_or_generated','fiscal_payload_generated','payer_inferred',
            'payment_proven','ready_for_import','eligible_for_import','application_allowed',
            'historical_reconciliation_complete')
        true_flags=('all_source_rows_accounted_for','all_selected_multiplicities_preserved',
            'unselected_relation_rows_preserved_in_lossless_jsonl',
            'owner_source_contract_reviewed_not_selected','source_identity_review_required','material_review_required')
        if any(report.get(key) is not False for key in false_flags) or \
                any(report.get(key) is not True for key in true_flags) or \
                report.get('source_identity_validation_status')!='OWNER_PREFLIGHT_NOT_EXECUTED':
            raise commercial.Stop(error)
        counts=report.get('row_counts')
        if not isinstance(counts,dict) or set(counts)!=set(projections):raise commercial.Stop(error)
        fields={'source_rows','csv_rows','excluded_rows','duplicate_key_groups','duplicate_extra_rows'}
        for name,row in counts.items():
            if not isinstance(row,dict) or set(row)!=fields or \
                    any(type(value) is not int or value<0 for value in row.values()) or \
                    row['source_rows']!=row['csv_rows']+row['excluded_rows'] or \
                    row['source_rows']>projections[name]['max_rows'] or \
                    row['duplicate_key_groups']>row['duplicate_extra_rows'] or \
                    row['duplicate_extra_rows']>row['csv_rows'] or \
                    (name!='relations' and row['excluded_rows']):
                raise commercial.Stop(error)
        review=report.get('review_counts')
        if not isinstance(review,dict) or any(not isinstance(key,str) or
                re.fullmatch(r'[A-Z0-9_]{1,120}',key) is None or type(value) is not int or value<=0
                for key,value in review.items()):raise commercial.Stop(error)
        blocking=student_history._transport_blocking_counts(review)
        observations={key:value for key,value in review.items() if key in student_history.DNI_TRANSPORT_OBSERVATIONS}
        ready=not blocking
        status='PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED' if ready else 'REVIEW_NO_ACCEPTED_OWNER_MANIFEST'
        if report.get('transport_blocking_review_counts')!=blocking or \
                report.get('transport_observation_counts')!=observations or \
                report.get('owner_manifest_written') is not ready or \
                report.get('ready_for_owner_source_preflight') is not ready or \
                report.get('source_quality_review_required') is not bool(review) or \
                report.get('source_manifest_path')!=('source-manifest.json' if ready else None) or \
                report.get('status')!=status:
            raise commercial.Stop(error)
        for key in ('csv_null_encoding','sort_policy','date_policy','money_policy','relations_filter_policy'):
            if report.get(key)!=contract[key]:raise commercial.Stop(error)
        child=output/'uc011_student_history_handoff'
        private_io.outside(student_history._no_symlinks(child))
        directory_identity=student_history._identity(child,directory=True)
        names={name+'.csv' for name in projections}|{'source-literals.jsonl','owner-reader.json'}
        if ready:names.add('source-manifest.json')
        digests=report.get('files_sha256');sizes=report.get('files_bytes')
        if not isinstance(digests,dict) or set(digests)!=names or \
                not isinstance(sizes,dict) or set(sizes)!=names or \
                {path.name for path in child.iterdir()}!=names|{'handoff-report.json'}:
            raise commercial.Stop(error)
        for name,digest in digests.items():
            path=child/name
            student_history._identity(path)
            if not isinstance(digest,str) or re.fullmatch(r'[a-f0-9]{64}',digest) is None or \
                    commercial.sha256(path)!=digest or type(sizes[name]) is not int or \
                    path.stat().st_size!=sizes[name]:raise commercial.Stop(error)
        producer_report=child/'handoff-report.json'
        student_history._identity(producer_report)
        if json.loads(producer_report.read_text())!=report:raise commercial.Stop(error)
        descriptor=json.loads((child/'owner-reader.json').read_text())
        if not isinstance(descriptor,dict):raise commercial.Stop(error)
        expected_template=['php','{reviewed_owner_checkout}/'+contract['owner_reader'],
            *['--'+name+'={handoff_dir}/'+name+'.csv' for name in projections],
            '--manifest={handoff_dir}/source-manifest.json'] if ready else None
        if descriptor.get('owner_pr')!=870 or descriptor.get('owner_ref')!=contract['owner_ref'] or \
                descriptor.get('owner_reader')!=contract['owner_reader'] or \
                descriptor.get('owner_source_sha256')!=contract['owner_sources'] or \
                descriptor.get('reference_kind')!='REVIEWED_SOURCE_CONTRACT_NOT_CONSUMER_SELECTION' or \
                descriptor.get('source_manifest_path')!=('{handoff_dir}/source-manifest.json' if ready else None) or \
                descriptor.get('command_template')!=expected_template or \
                descriptor.get('owner_manifest_written') is not ready or \
                descriptor.get('ready_for_owner_source_preflight') is not ready or \
                any(descriptor.get(key) is not False for key in ('command_enabled','invocation_allowed',
                    'owner_preflight_executed','owner_code_invoked','selected_126b_profile_changed',
                    'ready_for_import','eligible_for_import','application_allowed')) or \
                any(descriptor.get(key) is not True for key in ('source_identity_review_required','material_review_required')):
            raise commercial.Stop(error)
        if ready:
            manifest=json.loads((child/'source-manifest.json').read_text())
            expected_manifest={'contract':contract['owner_contract'],
                'gestio_source_sha256':expected_sources['legacy_gestio'],
                'sif_source_sha256':expected_sources['sif_dev'],
                'sha256':{name:digests[name+'.csv'] for name in projections}}
            if manifest!=expected_manifest:raise commercial.Stop(error)
        return {'directory_identity':list(directory_identity),
                'artifacts_sha256':{**digests,'handoff-report.json':commercial.sha256(producer_report)}}
    except (OSError,ValueError,KeyError,TypeError,student_history.Stop):
        raise commercial.Stop(error) from None


def prepare_student_history_handoff(inputs, hashes, output):
    """Compose the unchanged five-CSV producer for the two approved originals."""
    implementation=student_history.implementation_hashes()
    report=student_history.prepare(inputs['legacy_gestio'],inputs['sif_dev'],
        output/'uc011_student_history_handoff',expected_gestio_sha256=hashes['legacy_gestio'],
        expected_sif_sha256=hashes['sif_dev'])
    binding=_student_history_artifact_binding(report,hashes,output,implementation)
    return {'producer_report':report,'artifact_binding':binding}


def verify_student_history_handoff_binding(handoff, hashes, output):
    current=_student_history_artifact_binding(handoff['producer_report'],hashes,output,
        handoff['producer_report']['implementation_sha256'])
    if current!=handoff['artifact_binding']:
        raise commercial.Stop('UC011_STUDENT_HISTORY_ARTIFACT_CHANGED_DURING_PREPARATION')


def prepare_registered_baseline_data_review(inputs, hashes):
    """Inspect the original SIF snapshot before creating any private dataset.

    REVIEW is an aggregate finding to retain, never permission to replay an
    old INSERT/UPDATE or change an invoice. Invalid provenance or an unsafe
    component result fails before the preparation output is created.
    """
    expected=hashes['sif_dev']
    report=baseline_data.audit(inputs['sif_dev'],expected)
    if not isinstance(report,dict):
        raise commercial.Stop('REGISTERED_BASELINE_DATA_REVIEW_COMPOSITION_CHANGED')
    components=('uc004_before_payment_coverage','rectification_visibility','uc010_singleton',
                'rectification_read_graph')
    pins={name:commercial.sha256(REPO/name) for name in baseline_data.CONTRACTS}
    counts=report.get('source_table_counts')
    if (report.get('format')!='PRISMA_BASELINE58_DATA_INVARIANTS_OFFLINE_V1'
        or report.get('source_sha256_before')!=expected
        or report.get('source_sha256_after')!=expected
        or report.get('contract_sources_sha256')!=pins
        or report.get('status') not in ('PASS','REVIEW')
        or not all(isinstance(report.get(key),dict)
                   and report[key].get('status') in ('PASS','REVIEW') for key in components)
        or (report['status']=='PASS')!=all(report[key]['status']=='PASS' for key in components)
        or not isinstance(counts,dict) or set(counts)!=set(baseline_data.FIELDS)
        or not all(type(count) is int and count>=0 for count in counts.values())
        or type(report.get('db_connections')) is not int or report['db_connections']!=0
        or any(report.get(key) is not False for key in (
            'sql_executed','source_or_target_rows_modified','invoice_payment_fiscal_services_invoked',
            'row_ids_personal_fields_or_data_fingerprints_output'))):
        raise commercial.Stop('REGISTERED_BASELINE_DATA_REVIEW_COMPOSITION_CHANGED')
    return report


def export_uc011(source,sif_zip,output,*,source_hashes=None):
    """Technical CSV inputs for the existing owner adapter, not a second comparator."""
    sources={'legacy_gestio':source,'sif_dev':sif_zip}
    provenance={name:commercial.sha256(path) for name,path in sources.items()}
    if source_hashes is not None:
        if set(source_hashes)!=set(sources) or any(
                not isinstance(value,str) or re.fullmatch(r'[a-f0-9]{64}',value) is None
                for value in source_hashes.values()):
            raise commercial.Stop('UC011_TECHNICAL_SOURCE_PROVENANCE_REQUIRED')
        if source_hashes!=provenance:
            raise commercial.Stop('UC011_TECHNICAL_SOURCE_SHA_MISMATCH')
    output=private_io.directory(output)
    handles={};writers={};counts={key:0 for key in UC011_COLUMNS}
    try:
        for key,columns in UC011_COLUMNS.items():
            path=output/(key+'.csv')
            fd=os.open(path,os.O_WRONLY|os.O_CREAT|os.O_EXCL,0o600)
            handles[key]=os.fdopen(fd,'w',encoding='utf8',newline='')
            writers[key]=csv.writer(handles[key]);writers[key].writerow(columns)
        def emit(key,record):
            columns=UC011_COLUMNS[key]
            if not set(columns).issubset(record):raise commercial.Stop('UC011_EXPORT_COLUMN_MISSING')
            values=[batches.decode_sql(record[c]) for c in columns]
            writers[key].writerow(['' if value is None else str(value) for value in values])
            counts[key]+=1
        for _,record in commercial.dump_rows(source,{'factures'}):emit('legacy',record)
        with sif_snapshot.open_sql(sif_zip) as stream:
            for table,record in commercial.stream_dump_rows(stream,set(UC011_TABLES)):
                emit(UC011_TABLES[table],record)
    finally:
        for stream in handles.values():stream.close()
    if any(commercial.sha256(path)!=provenance[name] for name,path in sources.items()):
        raise commercial.Stop('UC011_TECHNICAL_SOURCE_CHANGED_DURING_EXPORT')
    report={'format':'PRISMA_UC011_CSV_HANDOFF_V1','owner_pr':870,
        'adapter':'scripts/migration/build_uc011_target_review_bundle.py (PR #870 checkout)',
        'row_counts':counts,'ready_for_import':False,'fiscal_writes_allowed':False,
        'source_sha256':dict(sorted(provenance.items())),
        'implementation_sha256':{'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py':
                                 commercial.sha256(Path(__file__))},
        'files_sha256':{key:commercial.sha256(output/(key+'.csv')) for key in UC011_COLUMNS},
        'claim_absence_requires_owner_review':counts['claims']==0,
        'number_match_does_not_prove_material_reconciliation':True}
    private_io.write(output/'handoff.json',json.dumps(report,indent=2)+'\n')
    return report

def preparation_source_pins():
    """Return the shared offline tool and authority contract SHA closures."""
    # Pin the code and handoff contracts consumed by this run. Tests and
    # independent schema executors are not inputs to the offline data package;
    # the reviewed EXEC21–31 decisions are explicit authority contracts below.
    implementation_names=('prepare_four_db_migration.py','generate_private_commercial_delta.py',
        'generate_private_intra_delta.py','nonfiscal_batch_runner.py','private_io.py','dump_schema.py',
        'audit_existing_bridges.py','verify_uc011_handoff_schema.py',
        'reconcile_nonfiscal_source_lineage.py','sif_snapshot.py',
        'sif_dev/prepare_pending_migrations.py','sif_dev/audit_dump_ledger.py',
        'sif_dev/audit_baseline58_data.py',
        'build_table_migration_plan.py','additive_schema_runner.py',
        'prepare_commercial_history_review.py','prepare_uc011_material_handoff.py',
        'export_intra_rbac_snapshot.py','../prepare_intra_rbac_backfill.py',
        'prepare_idpag_sequence_schema.py','reconcile_idpag_highwater.py',
        'idpag_allocator_contract.py','finalize_web_data_migration.py',
        'snapshot_conflict_resolution.py','prepare_private_divergence_dossier.py',
        'prepare_private_authoritative_updates.py','source_authoritative_updates.py',
        'reconcile_current_references.py','reconcile_current_copy_targets.py','collect_declared_fk_orphans.py',
        'prepare_uc011_rectification_handoff.py',
        'reconcile_administrative_invoice_history.py','prepare_uc011_existing_lineage_projection.py',
        'prepare_uc011_student_history_handoff.py',
        '../../../sif/src/Database/SifUnregisteredDashboardSchemaGuard.php',
        '../../../sif/src/Database/DirectTriggerMetadataVisibility.php',
        '../../../sif/src/Database/Uc010MigrationSafetyGuard.php',
        '../../../sif/src/Database/MigrationRunner.php',
        '../../../sif/src/Database/StructureMigrationPlan.php',
        '../../../sif/scripts/apply-structure-migration-prefix.php',
        '../../../sif/src/Database/StructureAdditivePrefixGuard.php',
        '../../../sif/src/Database/UsocValidationSerializationSchemaInspector.php',
        '../../../sif/src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
        '../../../sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
        '../../../sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
        '../../../sif/src/Database/StructureCheckTransitionGuard.php',
        '../../../sif/src/Database/StructureIntermediatePrefixGuard.php',
        '../../../sif/src/Database/StructureRemainingPrefixGuard.php',
        '../../../sif/src/Database/StructureCanonicalCreateContract.php',
        '../../../sif/src/Database/Uc090ReviewerActionCapacityMigrationGuard.php',
        '../../../sif/src/Database/SifBaselineCheckReconciliationGuard.php',
        '../../../sif/src/Database/SifBaselineCheckContractManifest.php',
        '../../../sif/src/Database/MigrationReadOnlyPdo.php',
        '../../../sif/src/Database/Uc010MigrationReadinessInspector.php',
        '../../../sif/src/Repository/CommercialOperationRepository.php',
        '../../../sif/src/Exception/SifException.php',
        '../../../sif/src/Database/WebInvoiceRelationOutboxMigrationGuard.php',
        '../../../sif/src/Database/UsocFundScopeMigrationGuard.php',
        '../../../sif/src/Service/LateDiscountPostpaymentCaseAccess.php')
    # C43: pin the reviewed canonical UC011 runtime consumers and hold guard,
    # separately from the external126b profile used for offline projection.
    # Literal paths are a reviewed closure; no test report grants authority.
    c43_runtime_names=(
        '../../../sif/scripts/preview-uc011-rectification-candidates.php',
        '../../../sif/scripts/preview-uc011-target-reconciliation.php',
        '../../../sif/scripts/process-historical-invoice-migration.php',
        '../../../sif/scripts/uc011-historical-dev-trial.php',
        '../../../sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php',
        '../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php',
        '../../../sif/src/Repository/HistoricalInvoiceRectificationLinkRepository.php',
        '../../../sif/src/Service/HistoricalInvoiceDecimal.php',
        '../../../sif/src/Service/HistoricalInvoiceLegacyPayloadAdapter.php',
        '../../../sif/src/Service/HistoricalInvoiceMigrationPreflight.php',
        '../../../sif/src/Service/HistoricalInvoiceMigrationService.php',
        '../../../sif/src/Service/HistoricalInvoicePayloadBuilder.php',
        '../../../sif/src/Service/HistoricalInvoicePrivateInputGuard.php',
        '../../../sif/src/Service/HistoricalInvoiceStrictCount.php',
        '../../../sif/src/Service/HistoricalInvoiceTargetReconciliationIndex.php',
        '../../../sif/src/Service/HistoricalRectificationCandidateIndex.php',
        '../../../sif/src/Service/HistoricalRectificationEvidence.php',
        '../../../sif/scripts/preview-historical-invoice-migration.php',
        '../../../sif/src/Service/HistoricalInvoicePreviewSummary.php',
        '../../../sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
        '../../../sif/src/Service/HistoricalInvoiceCoexistencePermit.php',
        '../../../sif/src/Service/HistoricalInvoiceCoexistencePermitPreparation.php',
        '../../../sif/src/Contract/PayloadIdempotencyValidatorInterface.php',
        '../../../sif/src/Database/ConnectionFactory.php',
        '../../../sif/src/Database/TransactionRunner.php',
        '../../../sif/src/Domain/UuidGenerator.php',
        '../../../sif/src/Exception/SifException.php',
        '../../../sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php',
        '../../../sif/src/Repository/OperationalEventRepository.php',
        '../../../sif/src/Repository/SifAuditEventRepository.php',
        '../../../sif/src/Service/PayloadIdempotencyValidator.php',
        '../../../sif/src/Database/MigrationReadOnlyPdo.php',
        '../../../sif/src/Repository/CommercialOperationRepository.php',
        '../../../sif/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php',
        '../../../sif/src/Service/HistoricalInvoiceCoexistenceHold.php',
    )
    implementation_names=tuple(dict.fromkeys((*implementation_names,*c43_runtime_names)))
    tracked=[HERE/name for name in implementation_names]
    implementation={str(path.relative_to(HERE)):commercial.sha256(path) for path in tracked}
    contract_names=('web_schema_contract.json','intra_schema_contract.json','data_transformations.json',
                    'source_snapshots_2026_10_29.json','verified_pk_map.json','uc011_handoff_nonfiscal_contract.json',
                    'uc011_student_history_handoff_contract.json',
                    'reference_relationship_evidence.json','02_declared_fk_orphan_queries_readonly.sql',
                    'sif_dev/migration_ledger_gap_2026_10_28.json',
                    '../structure-2026-10-29/sif_dev/pending_baseline.json',
                    '../structure-2026-10-29/sif_dev/pending_current90.json',
                    '../structure-2026-10-29/sif_dev/pending_current91_c43.json',
                    '../../../sif/database/migrations/2026_11_04_000001_add_historical_invoice_coexistence_hold.sql',
                    '../../../sif/src/Database/structure-intermediate-prefix-contracts.json',
                    '../../../sif/src/Database/structure-remaining-prefix-contracts.json',
                    '../../../sif/src/Database/structure-canonical-parent-contracts.json',
                    '../../../sif/src/Database/sif-baseline-check-contracts.json',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-RECONCILIACIO-BASELINE-CHECKS-LAB-2026-10-30-21.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-GUARD-ORDINARI-I-POSTFLIGHT-PACK-2026-10-30-22.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-LECTURES-QUALIFICADES-I-DASHBOARD-2026-10-30-23.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-CONTRACTES-HISTORICS-I-POSTFLIGHT-INTRA-2026-10-30-24.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-COMPATIBILITAT-TRANSPORT-UC011-2026-10-30-25.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PREPARACIO-UC011-UNIFICADA-2026-10-30-26.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PREFLIGHT-COMPARTIT-I-REBUT-FINAL-2026-10-30-27.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRITAT-PAQUET-PREPARAT-2026-10-30-28.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-EQUIVALENCIA-TEMPORAL-CONCILIACIO-2026-10-30-29.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-POSTFLIGHT-OFFLINE-UNIFICAT-2026-10-31-30.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-TANCAMENT-PREPARACIO-I-LEDGER-WEB-2026-10-31-31.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-DESTINS-I-CONNEXIONS-2026-10-31-32.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-VERIFICACIO-PAQUET-PREPARAT-2026-11-01-33.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PLANS-ESTRUCTURALS-VINCULATS-SERVIDOR-2026-11-01-34.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-CONSOLIDACIO-CONTRACTE-UC011-2026-11-03-35.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PERFIL-GLOBAL-I-EXCLUSIO-REVISADA-2026-11-03-36.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PREVALENCA-ARXIUS-I-ACTUALITZACIO-NOFISCAL-2026-11-03-37.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-INTEGRACIO-MAIN-I-POSTFLIGHT-COMPLET-2026-11-04-39.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-QUARANTENA-ROLS-I-REVISIO-FACTURES-2026-11-04-40.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-COBERTURA-HISTORICA-I-ASSAIG-COMPLET-2026-11-04-41.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-ACLARIMENTS-EMISSOR-I-VINCULACIONS-2026-11-04-42.md',
                    '../../../00-control/01-governanca/EXEC-MIGRACIO-PERMIS-HISTORIC-ACOTAT-I-CRONOLOGIA-RECTIFICATIVES-2026-11-04-43.md',
                    '../../../web/database/migrations/2026_11_03_uc118_group_contact_document.sql',
                    *('../../../'+name for name in sorted({name for item in
                      baseline_data.NORMALIZATION_CONTRACTS.values() for name in item['sources']})),
                    *('../../../'+name for name in baseline_data.CONTRACTS
                      if (REPO/name).resolve() not in {path.resolve() for path in tracked}),
                    *(str(path.relative_to(HERE)) for path in sorted((HERE/'audit_components').glob('*.json'))))
    contracts={name:commercial.sha256(HERE/name) for name in contract_names}
    return implementation,contracts


def _classification_input_binding(scope, owner_checkout):
    """Re-resolve the classifier's actual inputs without rerunning its model."""
    names=table_plan.COMPONENTS if scope=='all' else ('intra.json',)
    components={};evidence={};canonical={}
    checkout=Path(owner_checkout) if owner_checkout is not None else None
    for name in names:
        path=HERE/'audit_components'/name
        components[name]=commercial.sha256(path)
        component=json.loads(path.read_text())
        references=set(table_plan.evidence_paths(component))|set(component.get('consumer_code_sha256',{}))
        for reference in sorted(references):
            clean,digest,authority=table_plan.resolve_evidence(reference,REPO,checkout)
            evidence[reference]={'path':clean,'sha256':digest,'authority':authority}
    for domain in ('intra',) if scope=='intra' else ('web','intra'):
        contract=json.loads((HERE/(domain+'_schema_contract.json')).read_text())
        for operation in contract['operations']:
            name=operation['source'];canonical[name]=commercial.sha256(REPO/name)
    if scope=='all':
        for directory in ('sif/database/migrations','gestio/database/migrations'):
            for path in sorted((REPO/directory).glob('*.sql')):
                canonical[str(path.relative_to(REPO))]=commercial.sha256(path)
    return {'components':components,'evidence':evidence,'canonical_sql':canonical}


def _source_identities(inputs):
    return {name:student_history._identity(path) for name,path in sorted(inputs.items())}


def invoice_preparation_preflight(scope, owner_checkout, owner_ref, owner=None,
                                  invoice_candidate_scope='administrative-missing'):
    """Qualify the opt-in archive source profile without producing or importing rows."""
    if invoice_candidate_scope not in ('administrative-missing','all-sif-id-gaps'):
        raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_UNKNOWN')
    if scope!='all':raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_ALL_SCOPE')
    if owner_checkout is None or owner_ref!=invoice_material.REVIEWED_PDO_R_OWNER_REF:
        raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_REVIEWED_OWNER_CHECKOUT')
    if owner is None:owner=invoice_material.owner_contract(owner_checkout,owner_ref)
    if owner.get('adapter',{}).get('owner_contract_status')!='REVIEWED_SOURCE_PROFILE_MATCH':
        raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_REVIEWED_OWNER_SOURCE')
    global_gaps=invoice_candidate_scope=='all-sif-id-gaps'
    result={'source_authority_profile':invoice_material.SOURCE_ARCHIVE_SIF_GAPS_PROFILE if global_gaps else invoice_material.SOURCE_ARCHIVE_PROFILE,
        'source_authority_decision':invoice_material.SOURCE_ARCHIVE_SIF_GAPS_DECISION if global_gaps else invoice_material.SOURCE_ARCHIVE_DECISION,
        'administrative_profile':administrative_history.COPY_FORMAT,
        'administrative_source_authority':administrative_history.COPY_AUTHORITY,
        'renderer':invoice_material._source_archive_renderer(),
        'owner_source_profile':owner,'owner_ref':owner_ref,
        'owner_code_invoked':False,'application_allowed':False,'ready_for_import':False}
    if global_gaps:result['invoice_candidate_scope']=invoice_candidate_scope
    return result


def verify_source_preflight(context, inputs, scope, owner_checkout=None, owner_ref=None):
    """Cheap closure rechecks; never repeat classification, baseline or ETL."""
    selected=context.get('current_source_profile')
    if selected is not None and table_plan.current_source_profile(selected['profile'],selected['sha256'])!=selected:
        raise commercial.Stop('C45_CURRENT_SOURCE_PROFILE_CHANGED')
    if preparation_source_pins()!=(context['implementation'],context['contracts']):
        raise commercial.Stop('PREPARATION_IMPLEMENTATION_CHANGED_DURING_RUN')
    if validate_inputs(inputs,scope)!=context['hashes'] or _source_identities(inputs)!=context['source_identities']:
        raise commercial.Stop('PREPARATION_SOURCE_CHANGED_DURING_RUN')
    if _classification_input_binding(scope,owner_checkout)!=context['classification_inputs']:
        raise commercial.Stop('PREPARATION_CLASSIFICATION_EVIDENCE_CHANGED')
    if scope=='all' and invoice_material.owner_contract(owner_checkout,owner_ref)!=context['owner_contract']:
        raise commercial.Stop('PREPARATION_OWNER_CONTRACT_CHANGED')
    if 'invoice_migration_preparation' in context and invoice_preparation_preflight(
            scope,owner_checkout,owner_ref,context['owner_contract'],
            context['invoice_migration_preparation'].get('invoice_candidate_scope','administrative-missing'))!=context['invoice_migration_preparation']:
        raise commercial.Stop('INVOICE_PREPARATION_SOURCE_PROFILE_CHANGED')


def source_preflight(inputs, scope='all', *, uc011_owner_checkout=None, uc011_owner_ref=None,
                     prepare_invoice_migration=False,invoice_candidate_scope='administrative-missing',
                     source_profile='current91-c43',source_profile_sha256=None):
    """Qualify original offline sources once, before creating any private output.

    The returned context is internal to this run. REVIEW remains a finding;
    no owner financial classifier, PHP, fiscal service, CSV producer or SQL is executed.
    """
    if type(prepare_invoice_migration) is not bool:
        raise commercial.Stop('INVOICE_PREPARATION_EXPLICIT_BOOLEAN_REQUIRED')
    if invoice_candidate_scope not in ('administrative-missing','all-sif-id-gaps'):
        raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_UNKNOWN')
    if invoice_candidate_scope!='administrative-missing' and not prepare_invoice_migration:
        raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_REQUIRES_INVOICE_PREPARATION')
    if scope not in ('all','intra'):raise commercial.Stop('UNKNOWN_PREPARATION_SCOPE')
    if prepare_invoice_migration and scope!='all':
        raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_ALL_SCOPE')
    source_binding=table_plan.current_source_profile(source_profile,source_profile_sha256)
    implementation,contracts=preparation_source_pins()
    hashes=validate_inputs(inputs,scope)
    identities=_source_identities(inputs)
    classification_inputs=_classification_input_binding(scope,uc011_owner_checkout)
    profile_options={} if source_binding is None else {'source_profile':source_profile,'source_profile_sha256':source_profile_sha256}
    classification=table_plan.build_from_inputs(inputs,scope,owner_checkout=uc011_owner_checkout,**profile_options)
    if classification['blocker_codes']:
        raise commercial.Stop('TABLE_CLASSIFICATION_OR_FIELD_MAPPING_BLOCKED')
    schemas={key:schema_summary(path) for key,path in inputs.items()}
    transformations=json.loads((HERE/'data_transformations.json').read_text())
    registered={rule['source'] for rule in transformations['source_table_rules']}
    for key,prefix in (('legacy_gestio','gestio'),('intranet_original','intranet_prisma')):
        if key in schemas and any(prefix+'.'+table not in registered for table in schemas[key]['tables']):
            raise commercial.Stop('UNMAPPED_SOURCE_TABLE_REVIEW_REQUIRED')
    requirements={}
    if scope=='all':
        history_contract=student_history._contract()
        requirements={name:student_history._requirements(history_contract['projections'],name)
                      for name in ('legacy_gestio','sif_dev')}
    projections={name:commercial.validate_dump_projection(path,requirements.get(name))['required_column_coverage']
                 for name,path in inputs.items()}
    baseline_review=prepare_registered_baseline_data_review(inputs,hashes) if scope=='all' else None
    owner=None;sequence=None
    if scope=='all':
        sequence=web_data_execution_sequence()
        owner=invoice_material.owner_contract(uc011_owner_checkout,uc011_owner_ref)
        proof=handoff_schema.verify({'gestio':inputs['legacy_gestio'],'intranet_prisma':inputs['intranet_original'],
                                    'web_dev':inputs['web_dev'],'intra_dev':inputs['intra_dev']})
    else:
        contract=json.loads((HERE/'uc011_handoff_nonfiscal_contract.json').read_text())
        subset={'source_to_target':[r for r in contract['source_to_target'] if r['source'].startswith('intranet_prisma.')]}
        inspected={'intranet_prisma':handoff_schema.inspect_ddl(inputs['intranet_original']),
                   'intra_dev':handoff_schema.inspect_ddl(inputs['intra_dev'])}
        checked=handoff_schema.check_contract(subset,inspected)
        proof={'scope':'INTRA_SUBSET_ONLY','blocker_codes':checked['blockers'],'review_codes':checked['review'],
               'relationships_checked':len(checked['checked']),'ready_for_economic_migration':False}
    if proof['blocker_codes']:raise commercial.Stop('HANDOFF_SCHEMA_CONTRACT_INCOMPATIBLE')
    context={'implementation':implementation,'contracts':contracts,'hashes':hashes,
             'source_identities':identities,'classification_inputs':classification_inputs,
             'classification':classification,'schemas':schemas,'projection_coverage':projections,
             'baseline_review':baseline_review,'owner_contract':owner,'handoff_proof':proof,
             'web_execution_sequence':sequence}
    if source_binding is not None:context['current_source_profile']=source_binding
    if prepare_invoice_migration:
        context['invoice_migration_preparation']=invoice_preparation_preflight(
            scope,uc011_owner_checkout,uc011_owner_ref,owner,invoice_candidate_scope)
    verify_source_preflight(context,inputs,scope,uc011_owner_checkout,uc011_owner_ref)
    return context


def source_preflight_summary(context, scope):
    """Public CLI output contains fixed codes/counts, never input paths or data."""
    reviews=[]
    coverage=context['classification'].get('target_table_coverage')
    if coverage and not coverage['complete_target_disposition']:
        reviews.append('TARGET_TABLE_POPULATION_POLICY_REVIEW_REQUIRED')
    if context['classification'].get('review_codes'):reviews.append('TABLE_MODEL_REVIEW_REQUIRED')
    if context['handoff_proof'].get('review_codes'):reviews.append('HANDOFF_SCHEMA_REVIEW_REQUIRED')
    baseline=context['baseline_review'];owner=context['owner_contract']
    if baseline is not None and baseline['status']=='REVIEW':reviews.append('REGISTERED_BASELINE_DATA_REVIEW_REQUIRED')
    if owner is not None and owner['adapter']['owner_contract_status']!='REVIEWED_SOURCE_PROFILE_MATCH':
        reviews.append('UC011_OWNER_SOURCE_PROFILE_REVIEW_REQUIRED')
    result={'ok':True,'status':'SOURCE_PREFLIGHT_REVIEW' if reviews else 'SOURCE_PREFLIGHT_QUALIFIED',
            'scope':scope,'source_count':len(context['hashes']),
            'physical_table_count':sum(item['table_count'] for item in context['schemas'].values()),
            'runtime_pin_count':len(context['implementation']),'contract_pin_count':len(context['contracts']),
            'target_table_coverage_counts':None if coverage is None else coverage['counts'],
            'review_codes':reviews,'private_output_created':False,'row_deltas_generated':False,
            'no_sql_executed':True,'no_connections_made':True,'owner_code_invoked':False,
            'application_allowed':False,'full_package_certified_complete':False}
    if 'invoice_migration_preparation' in context:
        profile=context['invoice_migration_preparation']
        result['invoice_migration_preparation']={
            key:profile[key] for key in ('source_authority_profile','source_authority_decision',
                'administrative_profile','owner_ref','application_allowed','ready_for_import')}
        if 'invoice_candidate_scope' in profile:
            result['invoice_migration_preparation']['invoice_candidate_scope']=profile['invoice_candidate_scope']
    if 'current_source_profile' in context:result['current_source_profile']=context['current_source_profile']
    return result


class GeneratedOutputBinding:
    """Bind this preparation's declared outputs, never generate or interpret data.

    Identities remain in memory; the report contains only relative names, bytes
    and SHA256. Large private JSONL/SQL artifacts are hashed as streams.
    """
    def __init__(self, root, *, publication_profile='preparation'):
        if publication_profile not in PUBLICATION_PROFILES:
            raise commercial.Stop('UNAPPROVED_PUBLICATION_PROFILE')
        self.publication_profile=publication_profile
        self.root=Path(root);self.files={};self.directories={}
        self.directory('')

    def _path(self, relative):
        if not isinstance(relative,str) or '\\' in relative:
            raise commercial.Stop('UNSAFE_GENERATED_OUTPUT_PATH')
        path=Path(relative)
        if path.is_absolute() or any(part in ('.','..') for part in relative.split('/')):
            if relative!='':raise commercial.Stop('UNSAFE_GENERATED_OUTPUT_PATH')
        return self.root/path

    def directory(self, relative):
        path=self._path(relative)
        try:
            identity=student_history._identity(path,directory=True)
        except (OSError,ValueError,student_history.Stop):
            raise commercial.Stop('GENERATED_OUTPUT_DIRECTORY_CHANGED') from None
        if relative in self.directories and self.directories[relative]!=identity:
            raise commercial.Stop('GENERATED_OUTPUT_DIRECTORY_CHANGED')
        self.directories[relative]=identity

    def _inspect(self, relative, *, retain=False):
        path=self._path(relative)
        if not relative:raise commercial.Stop('GENERATED_OUTPUT_FILE_REQUIRED')
        try:
            parent=Path(relative).parent
            for item in reversed([parent,*parent.parents]):
                name='' if item==Path('.') else item.as_posix()
                self.directory(name)
            before=student_history._identity(path)
            info=path.lstat()
            if not stat.S_ISREG(info.st_mode) or info.st_nlink!=1:
                raise commercial.Stop('GENERATED_OUTPUT_FILE_UNSAFE')
            digest=hashlib.sha256();parts=[];size=0
            fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW)
            with os.fdopen(fd,'rb') as handle:
                opened=os.fstat(handle.fileno())
                if (opened.st_dev,opened.st_ino)!=(info.st_dev,info.st_ino):
                    raise commercial.Stop('GENERATED_OUTPUT_FILE_CHANGED')
                for block in iter(lambda:handle.read(1024*1024),b''):
                    digest.update(block);size+=len(block)
                    if retain:parts.append(block)
                after=os.fstat(handle.fileno())
            if student_history._identity(path)!=before or after.st_nlink!=1 or \
                    (after.st_dev,after.st_ino,after.st_size,after.st_mtime_ns,after.st_ctime_ns)!=before:
                raise commercial.Stop('GENERATED_OUTPUT_FILE_CHANGED')
            return digest.hexdigest(),size,before,b''.join(parts) if retain else None
        except (OSError,ValueError,student_history.Stop):
            raise commercial.Stop('GENERATED_OUTPUT_FILE_CHANGED') from None

    def file(self, relative, expected_sha256, expected_bytes=None):
        if relative in self.files or not isinstance(expected_sha256,str) or \
                re.fullmatch(r'[a-f0-9]{64}',expected_sha256) is None:
            raise commercial.Stop('INVALID_GENERATED_OUTPUT_DECLARATION')
        digest,size,identity,_=self._inspect(relative)
        if digest!=expected_sha256 or (expected_bytes is not None and
                (type(expected_bytes) is not int or expected_bytes!=size)):
            raise commercial.Stop('GENERATED_OUTPUT_DECLARED_BYTES_DIFFER')
        self.files[relative]={'sha256':digest,'bytes':size,'identity':identity}

    def json(self, relative, value, *, ensure_ascii=False, compact=False):
        options={'ensure_ascii':ensure_ascii}
        options.update({'separators':(',',':')} if compact else {'indent':2})
        data=(json.dumps(value,**options)+'\n').encode('utf8')
        self.file(relative,batches.sha(data),len(data))

    def read(self, relative):
        if relative not in self.files:raise commercial.Stop('UNBOUND_GENERATED_OUTPUT')
        digest,size,identity,data=self._inspect(relative,retain=True)
        if {'sha256':digest,'bytes':size,'identity':identity}!=self.files[relative]:
            raise commercial.Stop('GENERATED_OUTPUT_CHANGED')
        return data

    def verify(self, *, publication=False):
        try:
            actual_files=set();actual_directories={''}
            for current,dirs,files in os.walk(self.root,followlinks=False):
                for name in dirs:
                    path=Path(current)/name;relative=path.relative_to(self.root).as_posix()
                    if path.is_symlink():raise commercial.Stop('GENERATED_OUTPUT_DIRECTORY_CHANGED')
                    actual_directories.add(relative)
                for name in files:
                    relative=(Path(current)/name).relative_to(self.root).as_posix()
                    if publication and relative in PUBLICATION_PROFILES[self.publication_profile]:
                        continue
                    actual_files.add(relative)
            if actual_files!=set(self.files) or actual_directories!=set(self.directories):
                raise commercial.Stop('GENERATED_OUTPUT_SET_CHANGED')
            for relative,identity in self.directories.items():
                if student_history._identity(self._path(relative),directory=True)!=identity:
                    raise commercial.Stop('GENERATED_OUTPUT_DIRECTORY_CHANGED')
            for relative,expected in self.files.items():
                digest,size,identity,_=self._inspect(relative)
                if {'sha256':digest,'bytes':size,'identity':identity}!=expected:
                    raise commercial.Stop('GENERATED_OUTPUT_CHANGED')
        except (OSError,ValueError,student_history.Stop):
            raise commercial.Stop('GENERATED_OUTPUT_CHANGED') from None

    def report(self):
        return {'files':{name:{key:item[key] for key in ('sha256','bytes')}
                         for name,item in sorted(self.files.items())},
                'directories':sorted(name for name in self.directories if name),
                'scope':'ALL_GENERATED_OUTPUTS_EXCLUDING_THIS_FINAL_REPORT',
                'application_allowed':False}


def capture_hash_outputs(binding, directory, report, report_name, *, compact=False):
    """Use an existing producer's declared file hashes and returned report."""
    hashes=report.get('files_sha256');sizes=report.get('files_bytes',{})
    if not isinstance(hashes,dict) or not isinstance(sizes,dict):
        raise commercial.Stop('GENERATED_PRODUCER_FILE_DECLARATIONS_REQUIRED')
    for name,digest in hashes.items():
        binding.file(directory+'/'+name,digest,sizes.get(name))
    binding.json(directory+'/'+report_name,report,compact=compact)
    binding.verify()


def capture_delta_outputs(binding, directory, report, report_name, *, commercial_stage=False):
    hashes=report.get('sql_files_sha256')
    if not isinstance(hashes,dict):raise commercial.Stop('GENERATED_DELTA_DECLARATIONS_REQUIRED')
    binding.directory(directory)
    if commercial_stage:
        for name in ('web_dev','gestio_dev'):binding.directory(directory+'/'+name)
    for name,digest in hashes.items():binding.file(directory+'/'+name,digest)
    binding.json(directory+'/'+report_name,report)
    binding.verify()


def capture_material_outputs(binding, report):
    directory='uc011_material_handoff'
    binding.file(directory+'/manifest.json',report['manifest_sha256'])
    manifest=json.loads(binding.read(directory+'/manifest.json'))
    for item in manifest['files']:
        binding.file(directory+'/'+item['file'],item['sha256'],item['bytes'])
    binding.verify()


def _invoice_preparation_json(raw):
    def unique(pairs):
        document={}
        for key,value in pairs:
            if key in document:raise commercial.Stop('INVOICE_PREPARATION_DUPLICATE_JSON_KEY')
            document[key]=value
        return document
    return json.loads(raw,object_pairs_hook=unique)


def capture_administrative_copy_outputs(binding, report, inputs, hashes, reconciliation, batch_size):
    """Bind the separate administrative profile; leave generic batches unchanged."""
    directory='administrative_missing_copy'
    false_fields=('existing_rows_may_be_overwritten','SIF_connection_or_import_authorized',
                  'fiscal_or_material_approval_granted','application_allowed')
    totals=reconciliation.get('totals',{})
    expected_counts={key:totals.get(source) for key,source in (
        ('source_rows','source_rows'),('initial_destination_rows','destination_rows'),
        ('initial_matching_rows','matching_rows'),('initial_missing_rows','missing_rows'),
        ('preserved_initial_divergent_rows','divergent_rows'),('initial_target_only_rows','target_only_rows'))}
    if report.get('format')!=administrative_history.COPY_FORMAT or \
            report.get('status')!='PREPARED_RAW_ADMINISTRATIVE_COPY_NOT_EXECUTED' or \
            report.get('target')!='gestio_dev.factures' or \
            report.get('source_authority')!=administrative_history.COPY_AUTHORITY or \
            report.get('source_sha256')!={name:hashes[name] for name in ('legacy_gestio','gestio_dev')} or \
            report.get('implementation_sha256')!=administrative_history._copy_implementation() or \
            report.get('counts')!=expected_counts or \
            any(type(value) is not int or value<0 for value in expected_counts.values()) or \
            any(report.get(key) is not False for key in false_fields) or \
            report.get('no_connections_made') is not True:
        raise commercial.Stop('ADMIN_COPY_PREPARATION_COMPOSITION_CHANGED')
    files=report.get('files_sha256');sizes=report.get('files_bytes')
    if not isinstance(files,dict) or not isinstance(sizes,dict) or set(files)!=set(sizes) or \
            any(type(size) is not int or size<0 for size in sizes.values()) or \
            files.get('manifest.json')!=report.get('manifest_sha256'):
        raise commercial.Stop('ADMIN_COPY_PREPARATION_FILE_DECLARATIONS_CHANGED')
    for name,digest in files.items():binding.file(directory+'/'+name,digest,sizes[name])
    manifest=_invoice_preparation_json(binding.read(directory+'/manifest.json'))
    source_names=('legacy_gestio','gestio_dev')
    if manifest.get('format')!=administrative_history.COPY_FORMAT or \
            manifest.get('status')!='PREPARED_NOT_EXECUTED' or \
            manifest.get('decision_id')!=administrative_history.COPY_DECISION or \
            manifest.get('source_authority')!=administrative_history.COPY_AUTHORITY or \
            manifest.get('source_sha256')!={name:hashes[name] for name in source_names} or \
            manifest.get('source_paths')!={name:str(Path(inputs[name]).resolve()) for name in source_names} or \
            manifest.get('implementation_sha256')!=administrative_history._copy_implementation() or \
            manifest.get('counts')!=expected_counts or manifest.get('batch_size')!=batch_size or \
            manifest.get('copy_columns')!=list(administrative_history.COPY_COLUMNS) or \
            manifest.get('copy_primary_key')!=['id'] or \
            manifest.get('unresolved_source_vs_dest_conflicts')!={} or \
            manifest.get('fresh_hosting_export_or_server_identity_verified') is not False or \
            any(manifest.get(key) is not False for key in false_fields):
        raise commercial.Stop('ADMIN_COPY_PREPARATION_MANIFEST_CHANGED')
    batches=manifest.get('batches');total=0;declared={'manifest.json'}
    if not isinstance(batches,list) or type(report.get('batches')) is not int or len(batches)!=report['batches']:
        raise commercial.Stop('ADMIN_COPY_PREPARATION_BATCH_COUNTS_CHANGED')
    for number,item in enumerate(batches,1):
        name=f'gestio_dev/factures/batch-{number:05}.jsonl'
        if item.get('id')!=number or item.get('schema')!='gestio_dev' or item.get('table')!='factures' or \
                item.get('kind')!='REVIEW' or item.get('file')!=name or item.get('sha256')!=files.get(name) or \
                type(item.get('rows')) is not int or not 1<=item['rows']<=batch_size or \
                item.get('unresolved_snapshot_conflicts')!=0:
            raise commercial.Stop('ADMIN_COPY_PREPARATION_BATCH_SCOPE_CHANGED')
        if binding.read(directory+'/'+name).count(b'\n')!=item['rows']:
            raise commercial.Stop('ADMIN_COPY_PREPARATION_BATCH_COUNTS_CHANGED')
        total+=item['rows'];declared.add(name)
    if set(files)!=declared or total!=manifest.get('total_rows') or total!=expected_counts['initial_missing_rows']:
        raise commercial.Stop('ADMIN_COPY_PREPARATION_BATCH_COUNTS_CHANGED')
    binding.verify()


def _bound_administrative_missing_invoice_ids(binding, reconciliation):
    case=reconciliation['private_review_jsonl'];name='administrative_invoice_history/'+case['file']
    ids=set()
    for raw in binding.read(name).splitlines():
        row=_invoice_preparation_json(raw)
        if row.get('review_kind')!='ORIGINAL_ID_ABSENT_IN_TARGET':continue
        key=row.get('raw_pk',{})
        if set(key)!={'id'} or not isinstance(key['id'],str) or re.fullmatch(r'[1-9][0-9]*',key['id']) is None or int(key['id']) in ids:
            raise commercial.Stop('SOURCE_ARCHIVE_ADMINISTRATIVE_ID_SCOPE_CHANGED')
        ids.add(int(key['id']))
    if len(ids)!=reconciliation['totals']['missing_rows']:
        raise commercial.Stop('SOURCE_ARCHIVE_ADMINISTRATIVE_ID_SCOPE_CHANGED')
    return ids


def _bound_sif_invoice_id_gaps(binding, hashes):
    """Reuse the producer's pure selector on these already-bound four CSVs."""
    name='uc011_review_csv/handoff.json';binding.read(name)
    selected=invoice_material._archive_sif_id_gaps(binding.root/'uc011_review_csv',
        binding.files[name]['sha256'],hashes['legacy_gestio'])
    expected={name,*('uc011_review_csv/'+part+'.csv' for part in ('legacy','sif','claims','relations'))}
    observed=set()
    for path,digest in selected['bound'].items():
        try:relative=path.relative_to(binding.root).as_posix()
        except ValueError:raise commercial.Stop('SOURCE_ARCHIVE_TECHNICAL_BINDING_CHANGED') from None
        if relative not in expected or binding.files.get(relative,{}).get('sha256')!=digest:
            raise commercial.Stop('SOURCE_ARCHIVE_TECHNICAL_BINDING_CHANGED')
        binding.read(relative);observed.add(relative)
    if observed!=expected or selected['descriptor']['technical_source_sha256']!={
            name:hashes[name] for name in ('legacy_gestio','sif_dev')}:
        raise commercial.Stop('SOURCE_ARCHIVE_TECHNICAL_BINDING_CHANGED')
    return selected


def capture_source_archive_outputs(binding, report, hashes, material_report, reconciliation, profile):
    """Bind source-derived builder inputs without asserting import eligibility."""
    directory='invoice_source_archive_candidates';filename='source-archive-candidates-report.json'
    if report.get('report_file')!=filename:
        raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_REPORT_CHANGED')
    binding.file(directory+'/'+filename,report.get('report_sha256'))
    document=_invoice_preparation_json(binding.read(directory+'/'+filename))
    for key,value in report.items():
        if key not in ('report_file','report_sha256') and document.get(key)!=value:
            raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_DESCRIPTOR_CHANGED')
    false_fields=('ready_for_import','fully_reconciled','application_allowed','owner_PHP_executed_by_generator',
        'legacy_PHP_executed','new_parallel_fiscal_importer','reviewer_or_human_approval_invented',
        'new_fiscal_record_or_hash_created','source_rows_modified','AEAT_cause_code_invented',
        'country_province_email_or_inscription_links_inferred')
    admin_path='administrative_invoice_history/'+administrative_history.REPORT_FILE
    if document.get('format')!=invoice_material.SOURCE_ARCHIVE_FORMAT or \
            document.get('status')!='PREPARED_SOURCE_ARCHIVE_CANDIDATES_NOT_IMPORT_APPROVAL' or \
            document.get('source_authority_profile')!=profile['source_authority_profile'] or \
            document.get('source_authority_decision')!=profile['source_authority_decision'] or \
            document.get('source_sha256')!=hashes['legacy_gestio'] or \
            document.get('material_manifest_sha256')!=material_report['manifest_sha256'] or \
            document.get('administrative_report_sha256')!=binding.files[admin_path]['sha256'] or \
            document.get('missing_case_index_sha256')!=reconciliation['private_review_jsonl']['sha256'] or \
            document.get('source_rows_in_material')!=reconciliation['totals']['source_rows'] or \
            document.get('renderer')!=profile['renderer'] or \
            document.get('owner_source_profile')!=profile['owner_source_profile'] or \
            document.get('implementation_sha256')!=invoice_material.implementation_hashes() or \
            type(document.get('database_connections')) is not int or document['database_connections']!=0 or \
            any(document.get(key) is not False for key in false_fields):
        raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_COMPOSITION_CHANGED')
    counts={key:document.get(key) for key in ('selected_missing_rows','ordinary_candidate_rows',
        'review_rows','rectification_review_rows','ordinary_review_rows')}
    administrative_ids=_bound_administrative_missing_invoice_ids(binding,reconciliation)
    global_gaps=profile.get('invoice_candidate_scope','administrative-missing')=='all-sif-id-gaps'
    selection=_bound_sif_invoice_id_gaps(binding,hashes) if global_gaps else None
    wanted=selection['wanted'] if selection is not None else administrative_ids
    original_sources={};excluded_ids=set();exclusion_policy=None
    if global_gaps:
        exclusion_policy=invoice_material._archive_sif_exclusion_policy()
        if document.get('approved_exclusion_policy')!=exclusion_policy:
            raise commercial.Stop('SOURCE_ARCHIVE_SIF_EXCLUSION_POLICY_CHANGED')
        counts['excluded_from_SIF_rows']=document.get('excluded_from_SIF_rows')
        manifest=_invoice_preparation_json(binding.read('uc011_material_handoff/manifest.json'))
        for entry in manifest['files']:
            if entry['kind']!='ORIGINAL_ADAPTER_ARGUMENTS':continue
            name='uc011_material_handoff/'+entry['file']
            if binding.files.get(name,{}).get('sha256')!=entry['sha256']:
                raise commercial.Stop('SOURCE_ARCHIVE_ORIGINAL_MATERIAL_BINDING_CHANGED')
            for raw in binding.read(name).splitlines():
                original=_invoice_preparation_json(raw).get('source',{});ident=original.get('legacy_id')
                if type(ident) is not int or ident not in wanted:continue
                if ident in original_sources:
                    raise commercial.Stop('SOURCE_ARCHIVE_ORIGINAL_MATERIAL_ID_DUPLICATED')
                original_sources[ident]=original
        if set(original_sources)!=wanted:
            raise commercial.Stop('SOURCE_ARCHIVE_ORIGINAL_MATERIAL_SCOPE_CHANGED')
        excluded_ids={ident for ident,original in original_sources.items()
                      if invoice_material._archive_sif_excluded(original['invoice'])}
        if counts['excluded_from_SIF_rows']!=len(excluded_ids):
            raise commercial.Stop('SOURCE_ARCHIVE_SIF_EXCLUSION_COUNT_CHANGED')
    elif any(key in document for key in ('excluded_from_SIF_rows','approved_exclusion_policy')):
        raise commercial.Stop('SOURCE_ARCHIVE_UNREQUESTED_SIF_EXCLUSION_POLICY')
    selection_descriptor=None
    if selection is not None:
        selection_descriptor=selection['descriptor']|{
            'administrative_missing_ids_in_scope':len(wanted&administrative_ids),
            'identity_gaps_outside_administrative_missing':len(wanted-administrative_ids),
            'approved_exclusions_or_existing_number_aliases_not_automatically_imported':True}
        if document.get('SIF_identity_gap_selection')!=selection_descriptor:
            raise commercial.Stop('SOURCE_ARCHIVE_SIF_ID_GAP_SELECTION_CHANGED')
    elif 'SIF_identity_gap_selection' in document:
        raise commercial.Stop('SOURCE_ARCHIVE_UNREQUESTED_SIF_ID_GAP_SELECTION')
    if any(type(value) is not int or value<0 for value in counts.values()) or \
            counts['selected_missing_rows']!=len(wanted) or \
            counts['ordinary_candidate_rows']+counts['review_rows']+counts.get('excluded_from_SIF_rows',0)!=counts['selected_missing_rows'] or \
            counts['rectification_review_rows']+counts['ordinary_review_rows']!=counts['review_rows']:
        raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_COUNTS_CHANGED')
    expected={
        'source-archive-candidates.jsonl':('SOURCE_DERIVED_CANONICAL_BUILDER_INPUT',counts['ordinary_candidate_rows']),
        'source-archive-review.jsonl':('ORIGINAL_REVIEW_ONLY_NO_DEFAULT_RECTIFICATION',counts['review_rows'])}
    if global_gaps:expected['source-archive-exclusions.jsonl']=(
        'APPROVED_SIF_EXCLUSION_KEEP_GESTIO',counts['excluded_from_SIF_rows'])
    for number in range(1,counts['ordinary_candidate_rows']+1):
        expected[f'payload-inputs/case-{number:05}.json']=('SOURCE_DERIVED_CANONICAL_BUILDER_INPUT_FILE',1)
    files=document.get('files')
    if not isinstance(files,list) or len(files)!=len(expected):
        raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_FILES_CHANGED')
    observed=set()
    for item in files:
        name=item.get('file');kind,count=expected.get(name,(None,None))
        if name in observed or kind is None or item.get('kind')!=kind or \
                type(item.get('bytes')) is not int or item['bytes']<0 or \
                type(item.get('records')) is not int or item['records']!=count:
            raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_FILES_CHANGED')
        observed.add(name);binding.file(directory+'/'+name,item.get('sha256'),item.get('bytes'))
        if name.endswith('.jsonl') and binding.read(directory+'/'+name).count(b'\n')!=count:
            raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_COUNTS_CHANGED')
    candidates=binding.read(directory+'/source-archive-candidates.jsonl').splitlines()
    for number,raw in enumerate(candidates,1):
        row=_invoice_preparation_json(raw);name=f'payload-inputs/case-{number:05}.json'
        if row.get('candidate_input_file')!=name or not isinstance(row.get('candidate_input'),dict) or \
                _invoice_preparation_json(binding.read(directory+'/'+name))!=row['candidate_input']:
            raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_FLAT_PAYLOAD_CHANGED')
    seen=set();rectifications=0;excluded_seen=set()
    cohorts=[('source-archive-candidates.jsonl','candidate'),('source-archive-review.jsonl','review')]
    if global_gaps:cohorts.append(('source-archive-exclusions.jsonl','exclusion'))
    for filename,kind in cohorts:
        for raw in binding.read(directory+'/'+filename).splitlines():
            row=_invoice_preparation_json(raw);original=row.get('source',{});ident=original.get('legacy_id')
            if type(ident) is not int or ident not in wanted or ident in seen or \
                    type(original.get('invoice',{}).get('id')) is not int or original['invoice']['id']!=ident or \
                    row.get('source_authority_profile')!=profile['source_authority_profile'] or \
                    row.get('target_presence_requires_existing_owner_preflight') is not True or \
                    any(row.get(key) is not False for key in ('reviewer_or_human_approval_invented',
                        'new_fiscal_eligibility_asserted','ready_for_import','fully_reconciled','application_allowed')):
                raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_EXACT_ID_SCOPE_CHANGED')
            if global_gaps and original!=original_sources[ident]:
                raise commercial.Stop('SOURCE_ARCHIVE_ORIGINAL_SOURCE_CELLS_CHANGED')
            if global_gaps and (ident in excluded_ids)!=(kind=='exclusion'):
                raise commercial.Stop('SOURCE_ARCHIVE_SIF_EXCLUSION_PARTITION_CHANGED')
            if kind=='exclusion':
                if row.get('status')!='EXCLUDED_FROM_SIF_KEEP_GESTIO' or \
                        row.get('exclusion_code')!=exclusion_policy['code'] or \
                        row.get('exclusion_authority_decision')!=exclusion_policy['authority_decision'] or \
                        row.get('exclusion_authority_sha256')!=exclusion_policy['authority_sha256'] or \
                        row.get('gestio_custody_action')!='PRESERVE_ORIGINAL_RECORD_WITH_EXISTING_ADMINISTRATIVE_MIGRATOR':
                    raise commercial.Stop('SOURCE_ARCHIVE_SIF_EXCLUSION_AUTHORITY_CHANGED')
                excluded_seen.add(ident)
            if (kind!='candidate' and any(key in row for key in ('candidate_input','candidate_input_file'))) or \
                    (kind=='candidate' and (type(row.get('candidate_input',{}).get('legacy_id')) is not int or
                                     row['candidate_input']['legacy_id']!=ident)):
                raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_EXACT_ID_SCOPE_CHANGED')
            seen.add(ident)
            if kind=='review':rectifications+=original['invoice'].get('tipus')=='R'
    if seen!=wanted or excluded_seen!=excluded_ids or rectifications!=counts['rectification_review_rows']:
        raise commercial.Stop('SOURCE_ARCHIVE_PREPARATION_EXACT_ID_SCOPE_CHANGED')
    binding.verify()
    return selection_descriptor


def prepare_invoice_migration_artifacts(inputs, hashes, output, generated, reports, profile, batch_size,
                                       owner_checkout, owner_ref):
    """Compose existing producers only; never run PHP, connect or import."""
    generated.verify()
    copy=administrative_history.prepare_missing_copy(inputs['legacy_gestio'],inputs['gestio_dev'],
        hashes['gestio_dev'],output/'administrative_missing_copy',batch_size)
    capture_administrative_copy_outputs(generated,copy,inputs,hashes,reports['administrative_history'],batch_size)
    admin_path='administrative_invoice_history/'+administrative_history.REPORT_FILE
    technical_options={}
    if profile.get('invoice_candidate_scope')=='all-sif-id-gaps':
        name='uc011_review_csv/handoff.json';generated.read(name)
        technical_options={'technical_handoff_dir':output/'uc011_review_csv',
            'expected_technical_handoff_sha256':generated.files[name]['sha256']}
    candidates=invoice_material.prepare_source_archive_candidates(output/'uc011_material_handoff',
        reports['invoice_material']['manifest_sha256'],output/admin_path,generated.files[admin_path]['sha256'],
        output/'invoice_source_archive_candidates',owner_checkout=owner_checkout,owner_ref=owner_ref,
        source_authority_profile=profile['source_authority_profile'],**technical_options)
    selection=capture_source_archive_outputs(generated,candidates,hashes,reports['invoice_material'],
        reports['administrative_history'],profile)
    reports['administrative_missing_copy']=copy;reports['source_archive_candidates']=candidates
    if selection is not None:reports['source_archive_selection']=selection


def capture_rectification_outputs(binding, report):
    """The parent status labels composition; it is not in the producer file."""
    status=report.get('status')
    if status=='NOT_PREPARED_REVIEWED_R_BUILDER_PROFILE_NOT_SELECTED':
        if (binding.root/'uc011_rectification_handoff').exists():
            raise commercial.Stop('UNEXPECTED_RECTIFICATION_OUTPUT')
    elif status=='PREPARED_FOR_OWNER_R_BUILDER_REVIEW_ONLY':
        producer_report={key:value for key,value in report.items() if key!='status'}
        capture_hash_outputs(binding,'uc011_rectification_handoff',producer_report,'handoff-report.json')
    else:
        raise commercial.Stop('RECTIFICATION_COMPOSITION_STATUS_CHANGED')


def capture_batch_outputs(binding, reports, counts, batch_size):
    """Reuse the runner's pure SQL/token and selection readers, without a DB.

    prepare() returns counts rather than a manifest digest. Compare the fresh
    manifest/JSONL with the already-bound generator SQL before accepting it.
    """
    path=binding.root/'batches/manifest.json'
    if path.is_symlink():raise commercial.Stop('GENERATED_BATCH_MANIFEST_UNSAFE')
    raw=path.read_bytes();manifest=json.loads(raw)
    if manifest.get('format')!='PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1' or \
            manifest.get('status')!='PREPARED_NOT_EXECUTED' or \
            manifest.get('uc011_data_migrated') is not False or \
            manifest.get('no_implicit_permissions') is not True or manifest.get('batch_size')!=batch_size:
        raise commercial.Stop('GENERATED_BATCH_MANIFEST_CHANGED')
    items=manifest.get('batches');batches.select_batches(items,None)
    sources={};candidates=[];expected={};authority={}
    for stage,directory in (('commercial','commercial'),('intra','intra')):
        if stage not in reports:continue
        report=reports[stage]
        for name,digest in report['sql_files_sha256'].items():
            relative=directory+'/'+name
            if name.endswith('_CANDIDATE.sql'):candidates.append(relative);continue
            sources[relative]=digest
        if stage=='commercial':
            for name,stats in report['by_table'].items():
                count=stats.get('changed_existing',0)+stats.get('source_columns_absent_in_target_review',0)
                if type(count) is not int or count<0:raise commercial.Stop('GENERATED_BATCH_AUTHORITY_INVALID')
                if count:authority[name]=count
        else:
            for label,count in report['counts'].items():
                if label.endswith(':existing_conflict_review') and count:
                    if type(count) is not int or count<0:raise commercial.Stop('GENERATED_BATCH_AUTHORITY_INVALID')
                    authority['intra_dev.'+label.split(':',1)[0]]=count
    excluded=[Path(relative).name for relative in sorted(candidates)]
    if manifest.get('source_file_sha256')!=sources or \
            manifest.get('excluded_review_candidate_files')!=excluded or \
            manifest.get('unresolved_source_vs_dest_conflicts')!=authority:
        raise commercial.Stop('GENERATED_BATCH_PROVENANCE_CHANGED')
    mapping=batches.key_map(HERE)
    for relative in sorted(sources):
        binding.read('deltas/'+relative)
        for schema,table,columns,primary,values,_ in batches.source_records(binding.root/'deltas'/relative,mapping):
            expected.setdefault((schema,table),[]).append({'columns':columns,'pk':primary,'values':values})
    expected_items=[]
    for (schema,table),rows in sorted(expected.items()):
        for offset in range(0,len(rows),batch_size):
            chunk=rows[offset:offset+batch_size]
            payload=''.join(json.dumps(row,ensure_ascii=False,separators=(',',':'))+'\n' for row in chunk)
            expected_items.append({'id':len(expected_items)+1,'schema':schema,'table':table,
                'kind':'REVIEW' if (schema,table) in batches.SENSITIVE else 'CORE',
                'file':f'{schema}/{table}/batch-{offset//batch_size+1:05}.jsonl',
                'sha256':batches.sha(payload.encode('utf8')),'rows':len(chunk),
                'unresolved_snapshot_conflicts':authority.get(schema+'.'+table,0)})
    total=sum(len(rows) for rows in expected.values())
    if not isinstance(counts,dict) or set(counts)!={'batches','rows','targets'} or \
            any(type(value) is not int or value<0 for value in counts.values()) or \
            items!=expected_items or manifest.get('total_rows')!=total or counts!={
            'batches':len(items),'rows':total,'targets':len(expected)}:
        raise commercial.Stop('GENERATED_BATCH_CONTENT_DIFFERS_FROM_SOURCE')
    wanted={'format':'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1','status':'PREPARED_NOT_EXECUTED',
        'source_file_sha256':{key:sources[key] for key in sorted(sources)},
        'total_rows':total,'batch_size':batch_size,'batches':expected_items,
        'excluded_review_candidate_files':excluded,
        'unresolved_source_vs_dest_conflicts':authority,'uc011_data_migrated':False,'no_implicit_permissions':True}
    if manifest!=wanted:raise commercial.Stop('GENERATED_BATCH_MANIFEST_CHANGED')
    binding.json('batches/manifest.json',wanted,ensure_ascii=True)
    for item in expected_items:
        relative='batches/'+item['file']
        binding.file(relative,item['sha256'])
    binding.verify()


def publish_preparation_report(output, summary, guard, *, publication_profile='preparation'):
    """Publish a complete owned marker, then recheck source and child closure."""
    if publication_profile not in PUBLICATION_PROFILES:
        raise commercial.Stop('UNAPPROVED_PUBLICATION_PROFILE')
    output=Path(output);identity=student_history._identity(output,directory=True)
    directory_fd=os.open(output,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW)
    pending,final=PUBLICATION_PROFILES[publication_profile]
    data=(json.dumps(summary,indent=2,ensure_ascii=False)+'\n').encode('utf8')
    owned=None;owned_fd=None;published=False
    def directory_guard():
        info=os.fstat(directory_fd)
        if (info.st_dev,info.st_ino)!=identity or student_history._identity(output,directory=True)!=identity:
            raise commercial.Stop('PREPARATION_OUTPUT_DIRECTORY_CHANGED')
    def marker_guard(name):
        directory_guard()
        info=os.stat(name,dir_fd=directory_fd,follow_symlinks=False)
        if not stat.S_ISREG(info.st_mode) or (info.st_dev,info.st_ino)!=owned:
            raise commercial.Stop('PREPARATION_REPORT_IDENTITY_CHANGED')
        fd=os.open(name,os.O_RDONLY|os.O_NOFOLLOW,dir_fd=directory_fd)
        with os.fdopen(fd,'rb') as handle:
            current=os.fstat(handle.fileno())
            if (current.st_dev,current.st_ino)!=owned or handle.read()!=data:
                raise commercial.Stop('PREPARATION_REPORT_CONTENT_CHANGED')
    try:
        directory_guard()
        owned_fd=os.open(pending,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600,dir_fd=directory_fd)
        with os.fdopen(os.dup(owned_fd),'wb') as handle:
            info=os.fstat(handle.fileno());owned=(info.st_dev,info.st_ino)
            handle.write(data)
        marker_guard(pending);guard();marker_guard(pending)
        os.link(pending,final,src_dir_fd=directory_fd,dst_dir_fd=directory_fd,follow_symlinks=False)
        published=True
        marker_guard(final)
        os.unlink(pending,dir_fd=directory_fd)
        guard();marker_guard(final)
    except BaseException:
        # The held descriptors retain the original directory and file inode
        # even if their names are replaced. Withdraw only our exact marker;
        # never follow the replacement path or unlink a foreign inode.
        if published:
            try:
                directory_info=os.fstat(directory_fd)
                if (directory_info.st_dev,directory_info.st_ino)!=identity:
                    raise commercial.Stop('PREPARATION_OUTPUT_DIRECTORY_CHANGED')
                info=os.stat(final,dir_fd=directory_fd,follow_symlinks=False)
                if stat.S_ISREG(info.st_mode) and (info.st_dev,info.st_ino)==owned:
                    os.unlink(final,dir_fd=directory_fd)
            except (OSError,ValueError,commercial.Stop,student_history.Stop):pass
        raise
    finally:
        if owned_fd is not None:os.close(owned_fd)
        os.close(directory_fd)


def capture_target_coverage(generated, classification, output):
    """Bind the existing planner's complete metadata inventory and count SQL.

    These are reviewed preparation artifacts. Never infer population or an
    empty-state policy from the catalogue, and never execute the emitted SQL.
    """
    coverage=classification.get('target_table_coverage')
    if not isinstance(coverage,dict) or coverage.get('format')!='PRISMA_TARGET_TABLE_COVERAGE_V1' or \
            coverage.get('complete_target_inventory') is not True or \
            any(coverage.get(key) is not False for key in
                ('all_data_migrated','row_counts_collected','application_allowed')):
        raise commercial.Stop('TARGET_TABLE_COVERAGE_CONTRACT_REQUIRED')
    schemas=sorted(coverage['counts']['by_schema'])
    if not schemas or not set(schemas).issubset(POSTFLIGHT_TARGETS):
        raise commercial.Stop('TARGET_TABLE_COVERAGE_SCHEMA_OUT_OF_SCOPE')
    rendered={schema:table_plan.render_target_counts_sql(classification,schema) for schema in schemas}
    private_io.directory(output/'target_coverage');generated.directory('target_coverage')
    name='target_coverage/target_table_coverage.json'
    private_io.write(output/name,json.dumps(coverage,indent=2,ensure_ascii=False)+'\n')
    generated.json(name,coverage)
    for schema,sql in rendered.items():
        name='target_coverage/'+schema+'_exact_counts_readonly.sql'
        private_io.write(output/name,sql)
        raw=sql.encode('utf8');generated.file(name,hashlib.sha256(raw).hexdigest(),len(raw))
    generated.verify()
    return coverage


def prepare(inputs,output,scope='all',batch_size=100,zero_date_policy='review',*,
            uc011_owner_checkout=None,uc011_owner_ref=None,prepare_invoice_migration=False,
            invoice_candidate_scope='administrative-missing',source_profile='current91-c43',source_profile_sha256=None):
    if zero_date_policy not in ('review','preserve-legacy'):raise commercial.Stop('UNAPPROVED_ZERO_DATE_POLICY')
    if type(prepare_invoice_migration) is not bool:
        raise commercial.Stop('INVOICE_PREPARATION_EXPLICIT_BOOLEAN_REQUIRED')
    if invoice_candidate_scope not in ('administrative-missing','all-sif-id-gaps'):
        raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_UNKNOWN')
    if invoice_candidate_scope!='administrative-missing' and not prepare_invoice_migration:
        raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_REQUIRES_INVOICE_PREPARATION')
    if prepare_invoice_migration and scope!='all':
        raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_ALL_SCOPE')
    private_io.outside(output)
    if output.exists():raise commercial.Stop('PRIVATE_OUTPUT_ALREADY_EXISTS')
    invoice_options={'prepare_invoice_migration':True} if prepare_invoice_migration else {}
    if source_profile!='current91-c43' or source_profile_sha256 is not None:
        invoice_options.update(source_profile=source_profile,source_profile_sha256=source_profile_sha256)
    if invoice_candidate_scope!='administrative-missing':invoice_options['invoice_candidate_scope']=invoice_candidate_scope
    context=source_preflight(inputs,scope,uc011_owner_checkout=uc011_owner_checkout,
                             uc011_owner_ref=uc011_owner_ref,**invoice_options)
    implementation=context['implementation'];contracts=context['contracts']
    hashes=context['hashes'];classification=context['classification'];schemas=context['schemas']
    baseline_review=context['baseline_review'];proof=context['handoff_proof']
    output=private_io.directory(output);deltas=private_io.directory(output/'deltas')
    generated=GeneratedOutputBinding(output);generated.directory('deltas')
    private_io.write(output/'table_migration_plan.json',json.dumps(classification,indent=2,ensure_ascii=False)+'\n')
    generated.json('table_migration_plan.json',classification)
    target_coverage=capture_target_coverage(generated,classification,output)
    reports={}
    if baseline_review is not None:
        reports['registered_baseline_data']=baseline_review
        private_io.write(output/'sif_registered_baseline58_data_review.json',
            json.dumps(baseline_review,indent=2)+'\n')
        generated.json('sif_registered_baseline58_data_review.json',baseline_review,ensure_ascii=True)
    reports['fk_requirements']=declared_fk_requirements(scope)
    private_io.write(output/'declared_fk_postflight_requirements.json',
        json.dumps(reports['fk_requirements'],indent=2)+'\n')
    generated.json('declared_fk_postflight_requirements.json',reports['fk_requirements'],ensure_ascii=True)
    if scope=='all':
        reports['preservation_requirements']=preservation_postflight_requirements(hashes)
        private_io.write(output/'preservation_postflight_requirements.json',
            json.dumps(reports['preservation_requirements'],indent=2)+'\n')
        generated.json('preservation_postflight_requirements.json',reports['preservation_requirements'],ensure_ascii=True)
        reports['web_execution_sequence']=context['web_execution_sequence']
        private_io.write(output/'web_data_execution_sequence.json',
            json.dumps(reports['web_execution_sequence'],indent=2)+'\n')
        generated.json('web_data_execution_sequence.json',reports['web_execution_sequence'],ensure_ascii=True)
    private_io.write(output/'uc011_handoff_schema_proof.json',json.dumps(proof,indent=2)+'\n')
    generated.json('uc011_handoff_schema_proof.json',proof,ensure_ascii=True)
    if proof['blocker_codes']:raise commercial.Stop('HANDOFF_SCHEMA_CONTRACT_INCOMPATIBLE')
    if scope=='all':
        reports['commercial']=commercial.build(inputs['legacy_gestio'],inputs['web_dev'],inputs['gestio_dev'],
                                              deltas/'commercial',HERE/'verified_pk_map.json',allow_zero_dates=zero_date_policy=='preserve-legacy')
        capture_delta_outputs(generated,'deltas/commercial',reports['commercial'],'delta_report.json',commercial_stage=True)
        reports['administrative_history']=prepare_administrative_history_review(inputs,hashes,output)
        admin=reports['administrative_history'];case=admin['private_review_jsonl']
        generated.file('administrative_invoice_history/'+case['file'],case['sha256'],case['bytes'])
        generated.json('administrative_invoice_history/'+administrative_history.REPORT_FILE,admin)
        generated.verify()
        reference_options={} if source_profile=='current91-c43' and source_profile_sha256 is None else \
            {'source_profile':source_profile,'source_profile_sha256':source_profile_sha256}
        reports['references'],reports['lineage'],reports['bridges']=prepare_reference_reports(inputs,hashes,output,generated,**reference_options)
        reports['uc011']=export_uc011(inputs['legacy_gestio'],inputs['sif_dev'],output/'uc011_review_csv',
            source_hashes={name:hashes[name] for name in ('legacy_gestio','sif_dev')})
        for name,digest in reports['uc011']['files_sha256'].items():
            generated.file('uc011_review_csv/'+name+'.csv',digest)
        generated.json('uc011_review_csv/handoff.json',reports['uc011'],ensure_ascii=True)
        generated.verify()
        reports['student_history_handoff']=prepare_student_history_handoff(inputs,hashes,output)
        capture_hash_outputs(generated,'uc011_student_history_handoff',
            reports['student_history_handoff']['producer_report'],'handoff-report.json',compact=True)
        reports['invoice_material']=invoice_material.prepare(inputs['legacy_gestio'],output/'uc011_material_handoff',batch_size,
            owner_checkout=uc011_owner_checkout,owner_ref=uc011_owner_ref)
        capture_material_outputs(generated,reports['invoice_material'])
        if prepare_invoice_migration:
            prepare_invoice_migration_artifacts(inputs,hashes,output,generated,reports,
                context['invoice_migration_preparation'],batch_size,uc011_owner_checkout,uc011_owner_ref)
        reports['rectification_handoff']=prepare_rectification_review(output,uc011_owner_checkout,uc011_owner_ref)
        capture_rectification_outputs(generated,reports['rectification_handoff'])
        reports['existing_lineage_projection']=prepare_existing_lineage_review(inputs,hashes,output)
        capture_hash_outputs(generated,'uc011_existing_lineage_projection',reports['existing_lineage_projection'],'manifest.json')
        reports['commercial_history_source']=commercial_history.prepare(inputs['legacy_gestio'],output/'commercial_history_source')
        capture_hash_outputs(generated,'commercial_history_source',reports['commercial_history_source'],'review_report.json')
        reports['commercial_history_target']=commercial_history.prepare(inputs['web_dev'],output/'commercial_history_target',snapshot_key='web_dev')
        capture_hash_outputs(generated,'commercial_history_target',reports['commercial_history_target'],'review_report.json')
        sys.path.insert(0,str(HERE/'sif_dev'))
        from prepare_pending_migrations import prepare as prepare_sif
        reports['sif_plan']=prepare_sif(REPO,inputs['sif_dev'],output/'sif_pending_plan.json',
            review_profile='current91-c43')
        generated.json('sif_pending_plan.json',reports['sif_plan'])
        generated.verify()
    reports['intra']=intra.build(inputs['intranet_original'],inputs['intra_dev'],deltas/'intra',allow_zero_dates=zero_date_policy=='preserve-legacy')
    capture_delta_outputs(generated,'deltas/intra',reports['intra'],'review_report.json')
    reports['rbac_target']=current_rbac.export_snapshot(inputs['intra_dev'],output/'current_target_rbac_snapshot.json',
        hashes['intra_dev'],report_path=output/'current_target_rbac_provenance.json')
    generated.file('current_target_rbac_snapshot.json',reports['rbac_target']['snapshot_sha256'])
    generated.json('current_target_rbac_provenance.json',reports['rbac_target'])
    generated.verify()
    reports['batches']=batches.prepare(deltas,output/'batches',HERE,batch_size)
    capture_batch_outputs(generated,reports,reports['batches'],batch_size)
    if scope=='all':
        reports['divergence_dossier']=prepare_divergence_review(inputs,output)
        dossier=reports['divergence_dossier']
        if dossier['status']=='GENERATED_PRIVATE_OWNER_REVIEW_NOT_RESOLUTION':
            generated.file('initial_divergence_review/'+dossier['data_file'],dossier['data_file_sha256'])
            child_summary={key:value for key,value in dossier.items() if key!='status'}
            generated.json('initial_divergence_review/dossier_summary.json',child_summary)
        elif dossier['status']!='NOT_GENERATED_NO_COPY_CONFLICTS' or (output/'initial_divergence_review').exists():
            raise commercial.Stop('UNEXPECTED_DIVERGENCE_OUTPUT')
        reports['authoritative_updates']=prepare_authoritative_updates(inputs,output)
        updates=reports['authoritative_updates']
        if updates['status']=='PREPARED_NOT_APPLIED':
            capture_hash_outputs(generated,'authoritative_nonfiscal_updates',updates,'summary.json')
        elif updates['status']!='NOT_GENERATED_NO_APPROVED_COPY_CONFLICTS' or \
                (output/'authoritative_nonfiscal_updates').exists():
            raise commercial.Stop('UNEXPECTED_AUTHORITATIVE_UPDATE_OUTPUT')
        verify_student_history_handoff_binding(reports['student_history_handoff'],hashes,output)
    generated.verify()
    verify_source_preflight(context,inputs,scope,uc011_owner_checkout,uc011_owner_ref)
    summary={'format':'PRISMA_FOUR_DB_PREPARATION_V1','scope':scope,
        'source_sha256':hashes,'physical_schema_inventory':schemas,'zero_date_policy':zero_date_policy,
        'implementation_sha256':implementation,
        'contract_sha256':contracts,
        'nonfiscal_batches':reports['batches'],
        'batch_manifest_sha256':generated.files['batches/manifest.json']['sha256'],
        'generated_artifacts':generated.report(),
        'table_classification_counts':classification['counts'],
        'target_table_coverage_counts':target_coverage['counts'],
        'complete_target_inventory':target_coverage['complete_target_inventory'],
        'complete_target_population_policy_coverage':target_coverage['complete_target_disposition'],
        'all_target_data_migrated':False,
        'classification_before_row_preparation':True,
        'full_package_certified_complete':False,
        'scope_exclusions':['gestio.intranet'],
        'classification_and_tests_are_not_zero_error_certification':True,
        'declared_fk_postflight_requirements':reports['fk_requirements'],
        'current_target_rbac_export':reports['rbac_target'],
        'rbac_target_export_phase':'PINNED_PRE_APPLICATION_SNAPSHOT_NOT_POST_COPY_GRANT_AUTHORITY',
        'rbac_handoff':reports['intra']['rbac_handoff'],
        'intra_counts':reports['intra']['counts'],
        'intra_source_rows':reports['intra']['source_rows_by_table'],
        'intra_destination_rows':reports['intra']['destination_rows_by_table'],
        'handoff_schema_proof':proof,
        'uc011_owner_pr':870,'student_payments_and_fiscal_records_excluded':True,
        'student_payments_and_fiscal_records_excluded_scope':'NONFISCAL_WRITES_NOT_PRIVATE_READ_ONLY_PROJECTIONS',
        'administrative_remuneration_copies_may_be_present':scope=='all',
        'application_allowed':False,'no_connections_made':True,
        'pending_phases':['review_source_and_target_divergences','schema_plan_and_owner_review',
                          'prepare_missing_idpag_structure_before_web_batches',
                          'dry_run_batches','apply_nonfiscal_batches_after_authorization',
                          'verify_and_reexport_target','check_idpag_highwater_before_allocator_cutover',
                          'review_rbac_split_from_actual_target',
                          'UC011_administrative_history_copy_review',
                          'UC011_existing_lineage_owner_consumer_review',
                          'UC011_owner_material_reconciliation']}
    if scope=='all':
        summary['existing_data_preservation_postflight_requirements']=reports['preservation_requirements']
        summary['pending_phases'].append('compare_protected_original_sif_and_web_cells_with_current_exports')
        summary['sif_registered_baseline58_data_review']=reports['registered_baseline_data']
        summary['sif_registered_baseline58_data_input_phase']='PINNED_ORIGINAL_SIF_DUMP_NOT_CURRENT_LAB_OR_HOSTING'
        summary['registered_baseline_data_review_before_private_output']=True
        summary['registered_baseline_historical_dml_replayed']=False
        if reports['registered_baseline_data']['status']=='REVIEW':
            summary['pending_phases'].append('review_original_sif_registered_baseline_data_invariants')
        summary['web_data_execution_sequence']=reports['web_execution_sequence']
        summary['initial_divergence_dossier']=reports['divergence_dossier']
        summary['authoritative_nonfiscal_updates']=reports['authoritative_updates']
        summary['source_authority_decision']='C37'
        summary['source_authority_scope']='APPROVED_NONFISCAL_COPY_FIELDS_ONLY'
        summary['authoritative_updates_applied']=False
        if reports['authoritative_updates']['status']=='PREPARED_NOT_APPLIED':
            summary['pending_phases'].extend([
                'review_authoritative_update_plan_and_external_sha256',
                'dry_run_then_apply_authoritative_updates_after_authorization',
                'verify_authoritative_updates_before_original_insert_batches'])
        summary['reference_diagnostics']=reports['references']
        summary['reference_input_phase']='PINNED_INITIAL_SNAPSHOT_BASELINE_NOT_POST_COPY_LIVE_ACCEPTANCE'
        summary['commercial_source_rows']=reports['commercial']['source_rows_by_table']
        summary['commercial_destination_rows']=reports['commercial']['destination_rows_by_table']
        summary['commercial_counts']=reports['commercial']['by_table']
        summary['administrative_invoice_history_reconciliation']=reports['administrative_history']
        summary['administrative_invoice_history_input_phase']='PINNED_INITIAL_DESTINATION_NOT_LIVE_POSTFLIGHT'
        summary['existing_bridge_counts']=reports['bridges']['counts']
        summary['uc011_csv_counts']=reports['uc011']['row_counts']
        summary['uc011_student_history_handoff']=reports['student_history_handoff']['producer_report']
        summary['uc011_student_history_handoff_artifact_binding']=reports['student_history_handoff']['artifact_binding']
        summary['uc011_student_history_handoff_input_phase']='PINNED_INITIAL_GESTIO_AND_SIF_SNAPSHOTS_NOT_CURRENT_TARGET'
        summary['uc011_student_history_handoff_contract']={
            'owner_pr':870,
            'source_contract_ref':reports['student_history_handoff']['producer_report']['owner_ref'],
            'source_contract_selected_as_invoice_runtime':False,
            'selected_invoice_runtime_ref_unchanged':reports['invoice_material']['owner_adapter'].get('owner_ref'),
            'selected_126b_profile_changed':False}
        summary['pending_phases'].extend(['UC011_student_history_identity_review','UC011_student_history_material_review'])
        if not reports['student_history_handoff']['producer_report']['ready_for_owner_source_preflight']:
            summary['pending_phases'].append('UC011_student_history_transport_review')
        summary['uc011_material_handoff']=reports['invoice_material']
        if prepare_invoice_migration:
            summary['administrative_missing_invoice_copy']=reports['administrative_missing_copy']
            summary['uc011_source_archive_candidates']=reports['source_archive_candidates']
            summary['invoice_migration_preparation_input_phase']='PINNED_ORIGINALS_AND_INITIAL_TARGETS_NOT_LIVE_POSTFLIGHT'
            summary['invoice_migration_preparation_is_not_import_approval']=True
            if invoice_candidate_scope=='all-sif-id-gaps':
                summary['invoice_candidate_scope']=invoice_candidate_scope
                summary['SIF_invoice_identity_gap_selection']=reports['source_archive_selection']
            summary['pending_phases'].extend([
                'dry_run_administrative_missing_copy_with_explicit_profile_and_fresh_target_guards',
                'apply_administrative_missing_copy_only_after_authorization',
                'qualify_source_archive_candidates_with_existing_owner_builder',
                'UC011_source_archive_target_reconciliation_and_import_gates',
                'UC011_source_archive_remaining_source_fields_review'])
        summary['uc011_rectification_handoff']=reports['rectification_handoff']
        summary['uc011_existing_lineage_projection']=reports['existing_lineage_projection']
        summary['commercial_history_source']=reports['commercial_history_source']
        summary['commercial_history_target']=reports['commercial_history_target']
        summary['sif_pending_migrations']=reports['sif_plan']['pending_migration_count']
        summary['sif_structure_prefix_handoff']={
            'canonical_runner':'sif/src/Database/MigrationRunner.php',
            'canonical_entrypoint':'sif/scripts/apply-structure-migration-prefix.php',
            'reviewed_source_plan':'sif_pending_plan.json',
            'reviewed_source_plan_sha256':generated.files['sif_pending_plan.json']['sha256'],
            'source_plan_first_candidates':[
                {'migration_file':row['migration_file'],'sha256':row['sha256']}
                for row in reports['sif_plan']['files'][:90]],
            'maximum_implemented_recovery_prefix':90,
            'commercial_creations_qualification_decision':'EXEC-MIGRACIO-CREACIONS-COMERCIALS-LAB-2026-10-29-19',
            'commercial_create_tables':11,
            'commercial_backfill_or_payment_verification_performed':False,
            'unsupported_next_original_step':None,
            'first_unsupported_requested_prefix':91,
            'original_pending_files':88,
            'reviewed_capacity_extension_step':89,
            'registered_baseline_check_reconciliation_step':90,
            'baseline_check_reconciliation_decision':'EXEC-MIGRACIO-RECONCILIACIO-BASELINE-CHECKS-LAB-2026-10-30-21',
            'registered_baseline_ledger_is_not_physical_check_equivalence':True,
            'baseline_check_reconciliation_add_only':True,
            'baseline_check_reconciliation_does_not_certify_global_source_data':True,
            'registered_baseline_data_review_status':reports['registered_baseline_data']['status'],
            'registered_baseline_data_review_replays_historical_dml':False,
            'maximum_with_only_exec17_transitions':20,
            'maximum_without_trigger_replacement':14,
            'implemented_scope':'FIRST_NINETY_LAB_ONLY_EMPTY_GOVERNANCE_PREFIX',
            'additive_dashboard_qualification_decision':'EXEC-MIGRACIO-ADDITIUS-I-DASHBOARD-LAB-2026-10-29-18',
            'legacy_dashboard25_noop_does_not_certify_eight_checks':True,
            'dashboard88_requires_closed_eight_check_postflight':True,
            'historical_recipient_hash_nulls_preserved_without_backfill':True,
            'prefix_above14_isolated_lab_only':True,
            'trigger_replacement_decision':'EXEC-MIGRACIO-TRANSICIONS-TRIGGERS-LAB-2026-10-29-17',
            'trigger_replacement_steps':[15,16,18],
            'check_transition_decision':'EXEC-MIGRACIO-TRANSICIONS-CHECK-LAB-2026-10-30-20',
            'check_replacement_steps':[38,78,80,84,85,86,87],
            'check_replacement_names':['chk_withdrawn_auth_state','chk_uc090_review_action'],
            'check_replacement_isolated_lab_only':True,
            'drop_table_or_truncate_allowed':False,
            'missing_registered_predecessor_auto_recovery':False,
            'declaration_history_required_empty':True,
            'declaration_normalization_update_executed':False,
            'includes_qualified_technical_identity_backfill':True,
            'invoice_importer_or_fiscal_writer_included':False,
            'runtime_qualification_required':True,
            'live_target_preflight_performed':False,
            'requires_fresh_private_prefix_review_on_current_target':True,
            'ordinary_migrate_does_not_use_this_mode':True,
            'seeds_executed':False,'canonical_runner_invoked':False,
            'all_pending_files_supported':True,'application_allowed':False}
        # The legacy recovery boundary remains90. Source149 is a distinct,
        # additive, same-runner phase after exact148 registration; it never
        # activates the hold or imports invoices from this offline pipeline.
        if reports['sif_plan'].get('review_profile')=='current91-c43':
            hold_source=reports['sif_plan']['files'][-1]
            summary['sif_structure_prefix_handoff']['historical_coexistence_hold_extension']={
                'review_profile':'current91-c43',
                'source_step':91,'canonical_source_count':149,
                'migration_file':hold_source['migration_file'],
                'sha256':hold_source['sha256'],
                'required_predecessor_registered_count':148,
                'execution_selector':'--coexistence-hold-schema',
                'same_canonical_runner_and_ledger':True,
                'creates_empty_inactive_table_only':True,
                'hold_activated':False,'invoice_import_executed':False,
                'fiscal_counter_modified':False,'application_allowed':False}
        summary['uc011_controlled_runtime_selection']={
            'owner_pr':870,'reviewed_owner_source_ref':'06d895f0591be9dc1a13e9455b9e2ff03b95c571',
            'selection':'C43_SELECTIVE_OWNER_SOURCES_AND_MAIN_HARDENED_COMMON_SUPPORT',
            'offline_projection_profile_ref':uc011_owner_ref,
            'preparation_and_runtime_profiles_are_distinct':True,
            'source_promotion_record':'documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation43-uc011-source-promotion-verification.json',
            'coexistence_permit_preparation_is_separate_existing_CLI':True,
            'hold_activated_by_pipeline':False,'historical_import_executed':False,
            'runtime_readiness_certified':False,'hosting_verified':False}
        summary['uc011_implementation_limits']={
            'owner_pr':870,
            'adapter_source_sha256':reports['invoice_material']['owner_adapter']['source_sha256'],
            'owner_ref':reports['invoice_material']['owner_adapter'].get('owner_ref'),
            'owner_contract_status':reports['invoice_material']['owner_contract_status'],
            'owner_capabilities':reports['invoice_material']['owner_capabilities'],
            'reviewed_source_is_not_runtime_integration_proof':True,
            'material_conciliation_complete':False,
            'historical_import_executed':False}
    if 'current_source_profile' in context:summary['current_source_profile']=context['current_source_profile']
    def final_guard():
        verify_source_preflight(context,inputs,scope,uc011_owner_checkout,uc011_owner_ref)
        if scope=='all':
            verify_student_history_handoff_binding(reports['student_history_handoff'],hashes,output)
        generated.verify(publication=True)
    publish_preparation_report(output,summary,final_guard)
    return summary

def _postflight_file(path):
    """Keep the approved input inode, including manifest files, outside Git."""
    raw=Path(path).absolute()
    if any(item.is_symlink() for item in (raw,*raw.parents)):
        raise commercial.Stop('POSTFLIGHT_INPUT_LINK_REFUSED')
    path=private_io.outside(raw)
    info=path.lstat()
    if not stat.S_ISREG(info.st_mode) or info.st_nlink!=1:
        raise commercial.Stop('POSTFLIGHT_REGULAR_SINGLE_LINK_INPUT_REQUIRED')
    return path,student_history._identity(path)


def _postflight_json(pairs):
    result={}
    for key,value in pairs:
        if key in result:raise commercial.Stop('POSTFLIGHT_DUPLICATE_MANIFEST_KEY')
        result[key]=value
    return result


def load_current_targets_manifest(path, expected_sha256):
    """Read external current-export pins without adopting them as old snapshots."""
    if not isinstance(expected_sha256,str) or re.fullmatch(r'[a-f0-9]{64}',expected_sha256) is None:
        raise commercial.Stop('POSTFLIGHT_EXTERNAL_MANIFEST_SHA_REQUIRED')
    path,identity=_postflight_file(path)
    if path.stat().st_size>1024*1024:
        raise commercial.Stop('POSTFLIGHT_MANIFEST_TOO_LARGE')
    raw=path.read_bytes()
    if batches.sha(raw)!=expected_sha256 or student_history._identity(path)!=identity:
        raise commercial.Stop('POSTFLIGHT_MANIFEST_SHA_OR_IDENTITY_DIFFERS')
    manifest=json.loads(raw,object_pairs_hook=_postflight_json)
    laboratory=isinstance(manifest,dict) and manifest.get('format')=='PRISMA_CURRENT_TARGET_EXPORTS_V2'
    top_keys={'format','targets','context'} if laboratory else {'format','targets'}
    if not isinstance(manifest,dict) or set(manifest)!=top_keys or \
            manifest['format'] not in ('PRISMA_CURRENT_TARGET_EXPORTS_V1','PRISMA_CURRENT_TARGET_EXPORTS_V2') or \
            not isinstance(manifest['targets'],dict) or set(manifest['targets'])!=POSTFLIGHT_TARGETS:
        raise commercial.Stop('POSTFLIGHT_CURRENT_TARGET_MANIFEST_INCOMPLETE')
    if laboratory and manifest['context']!={'kind':'ISOLATED_LABORATORY'}:
        raise commercial.Stop('POSTFLIGHT_LABORATORY_CONTEXT_INVALID')
    targets={};hashes={};seen={identity[:2]};physical={};server_uuids={};bindings=set()
    for name,record in sorted(manifest['targets'].items()):
        record_keys={'path','sha256','source_schema','server_uuid'} if laboratory else {'path','sha256'}
        if not isinstance(record,dict) or set(record)!=record_keys or \
                not isinstance(record['path'],str) or not record['path'] or '\\' in record['path']:
            raise commercial.Stop('POSTFLIGHT_CURRENT_TARGET_RECORD_INVALID')
        if laboratory:
            schema=record['source_schema'];server_uuid=record['server_uuid']
            if not isinstance(schema,str) or re.fullmatch(r'migration_lab_[A-Za-z0-9_]+',schema) is None or \
                    not isinstance(server_uuid,str) or \
                    re.fullmatch(r'[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',server_uuid) is None:
                raise commercial.Stop('POSTFLIGHT_LABORATORY_PHYSICAL_BINDING_INVALID')
            binding=(server_uuid,schema)
            if binding in bindings:
                raise commercial.Stop('POSTFLIGHT_DISTINCT_PHYSICAL_BINDINGS_REQUIRED')
            bindings.add(binding);physical[name]=schema;server_uuids[name]=server_uuid
        relative=Path(record['path'])
        if relative.is_absolute() or any(part in ('','.','..') for part in record['path'].split('/')):
            raise commercial.Stop('POSTFLIGHT_CURRENT_TARGET_PATH_INVALID')
        target,target_identity=_postflight_file(path.parent/relative)
        wanted=record['sha256']
        if not isinstance(wanted,str) or re.fullmatch(r'[a-f0-9]{64}',wanted) is None or \
                commercial.sha256(target)!=wanted or student_history._identity(target)!=target_identity:
            raise commercial.Stop('POSTFLIGHT_CURRENT_TARGET_SHA_OR_IDENTITY_DIFFERS')
        if target_identity[:2] in seen:
            raise commercial.Stop('POSTFLIGHT_DISTINCT_INPUT_FILES_REQUIRED')
        if laboratory:
            # Read the actual dump declaration; a logical label is no substitute
            # for the physical schema of this isolated export.
            current_rbac.source_schema(target,physical[name])
            if commercial.sha256(target)!=wanted or student_history._identity(target)!=target_identity:
                raise commercial.Stop('POSTFLIGHT_CURRENT_TARGET_SHA_OR_IDENTITY_DIFFERS')
        seen.add(target_identity[:2]);targets[name]=target;hashes[name]=wanted
    result={'targets':targets,'hashes':hashes,'manifest_path':path,'manifest_sha256':expected_sha256}
    if laboratory:
        if commercial.sha256(path)!=expected_sha256 or student_history._identity(path)!=identity:
            raise commercial.Stop('POSTFLIGHT_MANIFEST_SHA_OR_IDENTITY_DIFFERS')
        result['source_context']={'kind':'ISOLATED_LABORATORY','mappings':physical,
            'source_server_uuids':server_uuids,
            'physical_binding_metadata':'DECLARED_IN_EXTERNALLY_HASHED_MANIFEST',
            'dump_schema_declarations_checked':True,
            'server_identity_certified':False,'freshness_certified':False,
            'hosting_verified':False,'application_authorized':False}
    return result


def _postflight_input_binding(originals, current_targets, expected_current_sha256,
                              current_manifest, expected_manifest_sha256):
    if set(originals)!=copy_diagnostics.ORIGINALS or set(current_targets)!=POSTFLIGHT_TARGETS or \
            set(expected_current_sha256)!=POSTFLIGHT_TARGETS:
        raise commercial.Stop('POSTFLIGHT_COMPLETE_FOUR_TARGET_SET_REQUIRED')
    if current_manifest is None or expected_manifest_sha256 is None:
        raise commercial.Stop('POSTFLIGHT_MANIFEST_PATH_AND_SHA_REQUIRED_TOGETHER')
    paths={};identities={};hashes={};source_context=None
    original_pins=json.loads(POSTFLIGHT_PINS.read_text())['sources']
    for name,raw in sorted({**originals,**current_targets}.items()):
        path,identity=_postflight_file(raw)
        actual=commercial.sha256(path)
        accepted=({record['sha256'] for record in
                   (original_pins[name],*original_pins[name].get('accepted_alternatives',[]))}
                  if name in originals else {expected_current_sha256[name]})
        if not all(isinstance(value,str) and re.fullmatch(r'[a-f0-9]{64}',value)
                   for value in accepted) or actual not in accepted or student_history._identity(path)!=identity:
            raise commercial.Stop('POSTFLIGHT_INPUT_SHA_OR_IDENTITY_DIFFERS')
        paths[name]=path;identities[name]=identity;hashes[name]=actual
    if current_manifest is not None:
        manifest=load_current_targets_manifest(current_manifest,expected_manifest_sha256)
        if manifest['targets']!={name:paths[name] for name in POSTFLIGHT_TARGETS} or \
                manifest['hashes']!=dict(expected_current_sha256):
            raise commercial.Stop('POSTFLIGHT_MANIFEST_AND_CURRENT_INPUTS_DIFFER')
        paths['current_manifest'],identities['current_manifest']=_postflight_file(manifest['manifest_path'])
        hashes['current_manifest']=manifest['manifest_sha256']
        source_context=manifest.get('source_context')
    if len({identity[:2] for identity in identities.values()})!=len(identities):
        raise commercial.Stop('POSTFLIGHT_DISTINCT_INPUT_FILES_REQUIRED')
    return paths,hashes,identities,source_context


def _postflight_preservation_binding(originals, paths, hashes, identities):
    """Add versioned baselines without weakening the existing 2+4 input guard."""
    if originals is None:return {}
    if not isinstance(originals,dict) or set(originals)!=PRESERVATION_ORIGINALS:
        raise commercial.Stop('POSTFLIGHT_PRESERVATION_ORIGINALS_INCOMPLETE')
    pins=json.loads(POSTFLIGHT_PINS.read_text())['sources']
    bound={}
    for name,raw in sorted(originals.items()):
        path,identity=_postflight_file(raw)
        actual=commercial.sha256(path)
        accepted={item['sha256'] for item in (pins[name],*pins[name].get('accepted_alternatives',[]))}
        if actual not in accepted or student_history._identity(path)!=identity:
            raise commercial.Stop('POSTFLIGHT_PRESERVATION_ORIGINAL_SHA_OR_IDENTITY_DIFFERS')
        aliases={key for key,value in identities.items() if value[:2]==identity[:2]}
        # A reviewed original may be the current export of that same schema for
        # an explicit self-assay. Cross-schema, legacy and manifest aliases fail.
        if aliases and aliases!={name}:
            raise commercial.Stop('POSTFLIGHT_PRESERVATION_CROSS_SCOPE_ALIAS_REFUSED')
        key='preservation_original_'+name
        paths[key]=path;hashes[key]=actual;identities[key]=identity;bound[name]=key
    return bound


def _postflight_preservation_reports(bound, paths, hashes):
    """Compose existing comparators; missing baselines are unknown, never PASS."""
    reports={}
    for name in sorted(PRESERVATION_ORIGINALS):
        fmt=('PRISMA_EXISTING_SIF_PRESERVATION_POSTFLIGHT_V1' if name=='sif_dev'
             else 'PRISMA_EXISTING_WEB_PRESERVATION_POSTFLIGHT_V1')
        if name not in bound:
            reports[name]={'format':fmt,'logical_schema':name,
                'status':'NOT_ASSESSED_ORIGINAL_BASELINE_REQUIRED',
                'strict_preservation_status':'NOT_ASSESSED',
                'required_tables':sorted(baseline_data.PRESERVATION_SCOPES[name]),
                'source_sha256':None,'current_sha256':hashes[name],
                'current_original_column_values_checked':False,'same_input_snapshot':None,
                'same_input_path':None,'comparison_counts_complete':False,
                'uncompared_table_count':len(baseline_data.PRESERVATION_SCOPES[name]),
                'review_required':True,'original_baseline_supplied':False,
                'current_export_freshness_or_hosting_verified':False,
                'row_ids_personal_fields_or_row_fingerprints_output':False,
                'source_or_target_rows_modified':False,'sql_executed':False,'db_connections':0,
                'application_allowed':False,'all_data_migrated':False}
            continue
        key=bound[name]
        reader=(baseline_data.audit_preservation if name=='sif_dev'
                else audit_existing_bridges.audit_preservation)
        report=reader(paths[key],hashes[key],paths[name],hashes[name])
        scope=set(baseline_data.PRESERVATION_SCOPES[name])
        normalizations=scope&set(baseline_data.NORMALIZATION_CONTRACTS)
        if not isinstance(report,dict) or report.get('format')!=fmt or \
                report.get('logical_schema')!=name or \
                report.get('source_sha256')!=hashes[key] or report.get('current_sha256')!=hashes[name] or \
                report.get('same_input_snapshot') is not (hashes[key]==hashes[name]) or \
                report.get('same_input_path') is not (paths[key]==paths[name]) or \
                report.get('contract_sources_sha256')!=baseline_data._preservation_pins() or \
                not isinstance(report.get('tables'),list) or \
                len(report['tables'])!=len(scope) or \
                {row.get('table') for row in report['tables'] if isinstance(row,dict)}!=scope or \
                report.get('table_count')!=len(scope) or \
                report.get('strict_table_count')!=len(scope)-len(normalizations) or \
                report.get('canonical_normalization_table_count')!=len(normalizations) or \
                report.get('canonical_normalization_review_required') is not bool(normalizations) or \
                report.get('status') not in ('PASS','REVIEW') or \
                report.get('strict_preservation_status') not in ('PASS','REVIEW') or \
                type(report.get('current_original_column_values_checked')) is not bool or \
                type(report.get('db_connections')) is not int or report['db_connections']!=0 or \
                any(report.get(flag) is not False for flag in ('current_export_freshness_or_hosting_verified',
                    'row_ids_personal_fields_or_row_fingerprints_output','source_or_target_rows_modified',
                    'sql_executed','application_allowed','all_data_migrated')):
            raise commercial.Stop('POSTFLIGHT_PRESERVATION_COMPOSITION_CHANGED')
        if any(type(row.get('comparison_performed')) is not bool for row in report['tables']):
            raise commercial.Stop('POSTFLIGHT_PRESERVATION_COMPOSITION_CHANGED')
        uncompared=sum(not row['comparison_performed'] for row in report['tables'])
        if type(report.get('uncompared_table_count')) is not int or \
                report['uncompared_table_count']!=uncompared or \
                report.get('comparison_counts_complete') is not (uncompared==0) or \
                report['current_original_column_values_checked'] is not (uncompared==0):
            raise commercial.Stop('POSTFLIGHT_PRESERVATION_COMPOSITION_CHANGED')
        reports[name]={**report,'original_baseline_supplied':True,'review_required':True}
    return reports


def _postflight_rbac(snapshot, exported):
    """Call only the existing strict analyzer; its exceptions may contain IDs."""
    report={'format':'PRISMA_CURRENT_RBAC_POSTFLIGHT_V1',
        'exported_rows':exported['rows_exported'],'analysis_mode':'STRICT',
        'known_role_subset_or_partial_analysis_used':False,
        'permission_meaning_review_required':True,'authorization_applied':False,
        'grant_sql_emitted':False,'review_required':True,'application_allowed':False}
    try:
        data=current_rbac.rbac.load_snapshot(snapshot)
        summary,missing,_=current_rbac.rbac.analyze(data)
    except current_rbac.rbac.ReviewRequired:
        report.update({'status':'RBAC_REVIEW_REQUIRED','summary':None,'missing_rows':None,
                       'unknown_counts_are_not_zero':True})
    else:
        safe_keys=('source_rows','existing_rows','expected_rows','missing_rows','ambiguous_field_count',
                   'normalized_empty_acl_field_count','nonempty_string_actor_roles_verified')
        report.update({'status':'RBAC_STRICT_ANALYSIS_PREPARED_REVIEW_REQUIRED',
                       'summary':{key:summary[key] for key in safe_keys if key in summary},
                       'missing_rows':{name:len(rows) for name,rows in missing.items()},
                       'unknown_counts_are_not_zero':False})
    return report


def postflight(originals,current_targets,expected_current_sha256,out_private,
               zero_date_policy='review',*,intra_as_of=None,current_manifest=None,
               expected_manifest_sha256=None,preservation_originals=None,
               source_profile='current91-c43',source_profile_sha256=None):
    """Compose existing offline postflights against one explicitly pinned set.

    Publication is a bound REVIEW report, never acceptance of a server, schema,
    permission, historical invoice or fiscal import. Older callers may omit
    preservation_originals; both protected scopes then remain NOT_ASSESSED.
    """
    if zero_date_policy not in ('review','preserve-legacy'):
        raise commercial.Stop('UNAPPROVED_ZERO_DATE_POLICY')
    source_binding=table_plan.current_source_profile(source_profile,source_profile_sha256)
    paths,hashes,identities,source_context=_postflight_input_binding(originals,current_targets,
        expected_current_sha256,current_manifest,expected_manifest_sha256)
    context_binding=json.dumps(source_context,sort_keys=True,separators=(',',':'))
    intra_physical_schema=(source_context['mappings']['intra_dev'] if source_context is not None
                           else 'intra_dev')
    preservation_binding=_postflight_preservation_binding(preservation_originals,paths,hashes,identities)
    originals={name:paths[name] for name in copy_diagnostics.ORIGINALS}
    targets={name:paths[name] for name in POSTFLIGHT_TARGETS}
    implementation,contracts=preparation_source_pins()
    reference_options={} if source_binding is None else {'source_profile':source_profile,'source_profile_sha256':source_profile_sha256}
    evidence=reference_diagnostics._source_evidence(**reference_options)
    # Reuse physical projection checks before creating any private output.
    copy_diagnostics._projection_coverage(paths)
    for name in ('legacy_gestio','web_dev'):
        reference_diagnostics._require_columns(paths[name],
            {table:lineage.TECHNICAL_FIELDS[table] for table in lineage.TABLES_WEB})
    for name in ('intranet_original','intra_dev'):
        reference_diagnostics._require_columns(paths[name],{'motiu_canvi':lineage.TECHNICAL_FIELDS['motiu_canvi']})
    reference_diagnostics._require_columns(paths['web_dev'],
        {'fact_rels':('FACTURA_RELACIONADA','SIF_UUID_FACTURA')})
    reference_diagnostics._require_columns(paths['sif_dev'],{
        'factura':('UUID_FACTURA',),
        'fact_rels':('UUID_FACTURA','FACTURA_RELACIONADA','SOURCE_TYPE','SOURCE_ID'),
        'factura_linia':('UUID_FACTURA','SOURCE_TYPE','SOURCE_ID')})
    columns,_=administrative_history._contract()
    for name in ('legacy_gestio','gestio_dev'):
        administrative_history._coverage(paths[name],columns,original=name=='legacy_gestio')
    current_rbac.source_schema(paths['intra_dev'],intra_physical_schema)
    current_rbac.verify_physical_shape(paths['intra_dev'])
    if intra_as_of is not None:
        lineage.intra_entity_temporal_diagnostics(paths['intra_dev'],intra_as_of)
    output=Path(out_private).absolute()
    if any(item.is_symlink() for item in (output,*output.parents)):
        raise commercial.Stop('POSTFLIGHT_OUTPUT_LINK_REFUSED')
    output=private_io.outside(output)
    if output.exists():raise commercial.Stop('POSTFLIGHT_OUTPUT_MUST_BE_NEW')
    def input_guard():
        if source_binding is not None and table_plan.current_source_profile(source_profile,source_profile_sha256)!=source_binding:
            raise commercial.Stop('C45_POSTFLIGHT_SOURCE_PROFILE_CHANGED')
        if json.dumps(source_context,sort_keys=True,separators=(',',':'))!=context_binding:
            raise commercial.Stop('POSTFLIGHT_SOURCE_CONTEXT_CHANGED')
        for name,path in paths.items():
            checked,identity=_postflight_file(path)
            if checked!=path or identity!=identities[name] or commercial.sha256(path)!=hashes[name]:
                raise commercial.Stop('POSTFLIGHT_INPUT_CHANGED')
        if preparation_source_pins()!=(implementation,contracts) or \
                reference_diagnostics._source_evidence(**reference_options)!=evidence:
            raise commercial.Stop('POSTFLIGHT_IMPLEMENTATION_OR_EVIDENCE_CHANGED')
    input_guard()
    output=private_io.directory(output)
    generated=GeneratedOutputBinding(output,publication_profile='postflight')
    preservation=_postflight_preservation_reports(preservation_binding,paths,hashes)
    for name,report in preservation.items():
        filename=('sif' if name=='sif_dev' else 'web')+'_existing_data_preservation.json'
        private_io.write(output/filename,json.dumps(report,indent=2)+'\n')
        generated.json(filename,report,ensure_ascii=True)
    input_guard();generated.verify()
    def copied_output(stage,report):
        generated.directory('copies')
        if stage=='commercial':
            capture_delta_outputs(generated,'copies/commercial_diagnostic',report,
                                  'delta_report.json',commercial_stage=True)
        elif stage=='intra':
            capture_delta_outputs(generated,'copies/intra_diagnostic',report,'review_report.json')
        elif stage=='report':
            generated.json('copies/copy_reconciliation.json',report)
            generated.verify()
        else:raise commercial.Stop('POSTFLIGHT_UNKNOWN_COPY_OUTPUT')
    copies=copy_diagnostics.reconcile(originals,
        {name:targets[name] for name in copy_diagnostics.TARGETS},
        {name:hashes[name] for name in copy_diagnostics.TARGETS},output/'copies',
        zero_date_policy,on_output=copied_output)
    input_guard();generated.verify()
    references=reference_diagnostics.reconcile(originals,
        {name:targets[name] for name in ('web_dev','intra_dev','sif_dev')},
        {name:hashes[name] for name in ('web_dev','intra_dev','sif_dev')},
        output/'references.json',intra_as_of=intra_as_of,**reference_options)
    generated.json('references.json',references);input_guard();generated.verify()
    administrative=administrative_history.reconcile(paths['legacy_gestio'],paths['gestio_dev'],
        hashes['gestio_dev'],output/'administrative_history',
        sif_snapshot_path=paths['sif_dev'],expected_sif_sha256=hashes['sif_dev'])
    generated.directory('administrative_history')
    cases=administrative['private_review_jsonl']
    generated.file('administrative_history/'+cases['file'],cases['sha256'],cases['bytes'])
    generated.json('administrative_history/'+administrative_history.REPORT_FILE,administrative)
    input_guard();generated.verify()
    rbac_export_options={'report_path':output/'current_target_rbac_provenance.json'}
    if source_context is not None:
        rbac_export_options['physical_schema']=intra_physical_schema
    exported=current_rbac.export_snapshot(paths['intra_dev'],output/'current_target_rbac_snapshot.json',
        hashes['intra_dev'],**rbac_export_options)
    generated.file('current_target_rbac_snapshot.json',exported['snapshot_sha256'])
    generated.json('current_target_rbac_provenance.json',exported)
    rbac=_postflight_rbac(output/'current_target_rbac_snapshot.json',exported)
    private_io.write(output/'rbac_postflight.json',json.dumps(rbac,indent=2)+'\n')
    generated.json('rbac_postflight.json',rbac)
    fk=declared_fk_requirements('all')
    private_io.write(output/'declared_fk_postflight_requirements.json',json.dumps(fk,indent=2)+'\n')
    generated.json('declared_fk_postflight_requirements.json',fk)
    input_guard();generated.verify()
    if any(value.get('no_connections_made') is not True for value in
            (copies,references,administrative)) or references.get('review_required') is not True or \
            administrative.get('review_required') is not True or any(
                value.get('application_allowed') is not False for value in (copies,references,administrative,rbac,fk)) or \
            administrative.get('sql_deltas_created') is not False or \
            administrative.get('owner_writer_or_allowlists_changed') is not False or \
            administrative.get('archive_alias_explanations',{}).get('SIF_snapshot_sha256')!=hashes['sif_dev'] or \
            exported.get('no_database_connection') is not True or \
            exported.get('grant_sql_emitted') is not False or exported.get('authorization_applied') is not False:
        raise commercial.Stop('POSTFLIGHT_CHILD_REVIEW_OR_EXECUTION_BOUNDARY_CHANGED')
    report={'format':'PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1','mode':'postflight','scope':'all',
        'status':'POSTFLIGHT_PREPARED_REVIEW_REQUIRED','source_sha256':
            {name:hashes[name] for name in sorted(originals)},
        'current_target_sha256':{name:hashes[name] for name in sorted(POSTFLIGHT_TARGETS)},
        'current_target_manifest_sha256':hashes.get('current_manifest'),
        'preservation_original_sha256':{name:hashes[key] for name,key in preservation_binding.items()},
        'existing_data_preservation':preservation,
        'all_original_preservation_scopes_assessed':all(
            report['current_original_column_values_checked'] for report in preservation.values()),
        'implementation_sha256':implementation,'contract_sha256':contracts,
        'relationship_evidence':evidence,'zero_date_policy':zero_date_policy,
        'intra_as_of':intra_as_of,'copies':copies,'references':references,
        'administrative_history':administrative,'rbac_export':exported,'rbac':rbac,
        'declared_fk_postflight_requirements':fk,'generated_artifacts':generated.report(),
        'review_required':True,'valid_review_is_not_cutover_acceptance':True,
        'same_pinned_export_set_used_by_all_children':True,
        'freshness_or_target_server_identity_verified':False,
        'physical_fk_orphan_counts':None,'schema_readiness_certified':False,
        'full_reference_orphan_postflight_complete':False,'rbac_permissions_reviewed':False,
        'historical_reconciliation_complete':False,'fiscal_import_authorized':False,
        'ready_for_cutover':False,'full_package_certified_complete':False,
        'application_allowed':False,'no_connections_made':True,
        'owner_code_invoked':False,'grant_sql_emitted':False,'scope_exclusions':['gestio.intranet'],
        'copy_deltas_are_private_diagnostics_not_execution_authority':True}
    if source_context is not None:
        report['source_context']=source_context
    if source_binding is not None:report['current_source_profile']=source_binding
    def final_guard():
        input_guard();generated.verify(publication=True)
    publish_preparation_report(output,report,final_guard,publication_profile='postflight')
    return report


def verify_prepared_package(prepared_dir, expected_report_sha256,*,source_profile='current91-c43',source_profile_sha256=None):
    """Verify a pristine transferred preparation using its external report hash.

    Reuse the generation-time artifact binder and batch readers. This reads no
    original dumps, opens no DB, emits no files and grants no application or
    historical-data authority. Journals created by later execution are not part
    of this pristine package; the existing batch verifier owns that phase.
    """
    try:
        return _verify_prepared_package(prepared_dir,expected_report_sha256,
            source_profile=source_profile,source_profile_sha256=source_profile_sha256)
    except Exception:
        # Underlying filesystem/parser exceptions may contain private paths or
        # row content. The public API and CLI expose a fixed error only.
        raise commercial.Stop('PREPARED_PACKAGE_VERIFICATION_BLOCKED') from None


def _verify_prepared_package(prepared_dir, expected_report_sha256,*,source_profile='current91-c43',source_profile_sha256=None):
    source_binding=table_plan.current_source_profile(source_profile,source_profile_sha256)
    if not isinstance(expected_report_sha256,str) or batches.HEX.fullmatch(expected_report_sha256) is None:
        raise commercial.Stop('PREPARED_PACKAGE_EXTERNAL_REPORT_HASH_REQUIRED')
    raw_root=Path(prepared_dir).absolute()
    student_history._identity(raw_root,directory=True)
    root=private_io.outside(raw_root)
    if stat.S_IMODE(root.stat().st_mode)!=0o700:
        raise commercial.Stop('PREPARED_PACKAGE_PRIVATE_DIRECTORY_REQUIRED')
    pending,marker=PUBLICATION_PROFILES['preparation']
    def no_pending():
        if os.path.lexists(root/pending):
            raise commercial.Stop('PREPARED_PACKAGE_PENDING_PUBLICATION')
    no_pending()
    report_path=root/marker
    info=report_path.lstat()
    if not stat.S_ISREG(info.st_mode) or info.st_nlink!=1 or \
            stat.S_IMODE(info.st_mode)!=0o600 or info.st_size>16*1024*1024:
        raise commercial.Stop('PREPARED_PACKAGE_PRIVATE_REPORT_REQUIRED')
    binding=GeneratedOutputBinding(root)
    digest,_,report_identity,raw=binding._inspect(marker,retain=True)
    if digest!=expected_report_sha256:
        raise commercial.Stop('PREPARED_PACKAGE_EXTERNAL_REPORT_HASH_DIFFERS')
    def unique(pairs):
        result={}
        for key,value in pairs:
            if key in result:raise commercial.Stop('PREPARED_PACKAGE_DUPLICATE_JSON_KEY')
            result[key]=value
        return result
    report=json.loads(raw,object_pairs_hook=unique)
    if not isinstance(report,dict) or report.get('format')!='PRISMA_FOUR_DB_PREPARATION_V1' or \
            report.get('scope') not in ('all','intra') or \
            report.get('application_allowed') is not False or \
            report.get('no_connections_made') is not True or \
            report.get('full_package_certified_complete') is not False:
        raise commercial.Stop('PREPARED_PACKAGE_PREPARATION_REPORT_REQUIRED')
    pins=preparation_source_pins()
    if report.get('current_source_profile')!=source_binding:
        raise commercial.Stop('PREPARED_PACKAGE_CURRENT_SOURCE_PROFILE_DIFFERS')
    if (report.get('implementation_sha256'),report.get('contract_sha256'))!=pins:
        raise commercial.Stop('PREPARED_PACKAGE_CURRENT_SOURCE_PINS_DIFFER')
    source_pins=json.loads((HERE/'source_snapshots_2026_10_29.json').read_text())['sources']
    required=set(source_pins) if report['scope']=='all' else {'intranet_original','intra_dev'}
    origins=report.get('source_sha256')
    if not isinstance(origins,dict) or set(origins)!=required or any(
            origins[name] not in {item['sha256'] for item in
                (source_pins[name],*source_pins[name].get('accepted_alternatives',[]))}
            for name in required):
        raise commercial.Stop('PREPARED_PACKAGE_ORIGINAL_SOURCE_PINS_DIFFER')
    declared=report.get('generated_artifacts')
    if not isinstance(declared,dict) or set(declared)!={'files','directories','scope','application_allowed'} or \
            declared['scope']!='ALL_GENERATED_OUTPUTS_EXCLUDING_THIS_FINAL_REPORT' or \
            declared['application_allowed'] is not False or \
            not isinstance(declared['files'],dict) or not declared['files'] or \
            not isinstance(declared['directories'],list):
        raise commercial.Stop('PREPARED_PACKAGE_ARTIFACT_INVENTORY_REQUIRED')
    def relative_name(name):
        path=binding._path(name)
        if not name or Path(name).as_posix()!=name or name in PUBLICATION_PROFILES['preparation']:
            raise commercial.Stop('PREPARED_PACKAGE_NONCANONICAL_PATH')
        return path
    directories=declared['directories']
    if any(not isinstance(name,str) for name in directories) or len(directories)!=len(set(directories)):
        raise commercial.Stop('PREPARED_PACKAGE_DUPLICATED_DIRECTORY')
    for name in sorted(directories,key=lambda value:(value.count('/'),value)):
        path=relative_name(name)
        if stat.S_IMODE(path.lstat().st_mode)!=0o700:
            raise commercial.Stop('PREPARED_PACKAGE_PRIVATE_DIRECTORY_REQUIRED')
        binding.directory(name)
    for name,item in sorted(declared['files'].items()):
        path=relative_name(name)
        if not isinstance(item,dict) or set(item)!={'sha256','bytes'} or \
                type(item['bytes']) is not int or item['bytes']<0 or \
                stat.S_IMODE(path.lstat().st_mode)!=0o600:
            raise commercial.Stop('PREPARED_PACKAGE_PRIVATE_ARTIFACT_REQUIRED')
        binding.file(name,item['sha256'],item['bytes'])
    if binding.report()!=declared:
        raise commercial.Stop('PREPARED_PACKAGE_DIRECTORY_INVENTORY_DIFFERS')
    binding.verify(publication=True)
    manifest_name='batches/manifest.json'
    if manifest_name not in declared['files']:
        raise commercial.Stop('PREPARED_PACKAGE_BATCH_MANIFEST_REQUIRED')
    manifest_raw=binding.read(manifest_name)
    manifest=json.loads(manifest_raw,object_pairs_hook=unique)
    if not isinstance(manifest,dict) or manifest.get('format')!='PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1' or \
            manifest.get('status')!='PREPARED_NOT_EXECUTED' or \
            manifest.get('uc011_data_migrated') is not False or \
            manifest.get('no_implicit_permissions') is not True or \
            batches.sha(manifest_raw)!=report.get('batch_manifest_sha256'):
        raise commercial.Stop('PREPARED_PACKAGE_BATCH_MANIFEST_DIFFERS')
    items=manifest.get('batches')
    if not isinstance(items,list) or len(items)>10000:
        raise commercial.Stop('PREPARED_PACKAGE_BATCH_INDEX_INVALID')
    selected,selection=batches.select_batches(items,None)
    mapping=batches.key_map(HERE)
    for item in selected:
        schema,table=item['schema'],item['table']
        if type(item['id']) is not int or type(item['rows']) is not int or \
                (schema,table) in batches.EXCLUDED or table not in mapping.get(schema,{}) or \
                (report['scope']=='intra' and schema!='intra_dev') or \
                item.get('kind')!=('REVIEW' if (schema,table) in batches.SENSITIVE else 'CORE'):
            raise commercial.Stop('PREPARED_PACKAGE_BATCH_TARGET_OUT_OF_SCOPE')
        name='batches/'+item['file']
        relative_name(name)
        if name not in declared['files'] or item.get('sha256')!=declared['files'][name]['sha256']:
            raise commercial.Stop('PREPARED_PACKAGE_BATCH_BYTES_NOT_BOUND')
        payload=binding.read(name).decode('utf8')
        records=[json.loads(line,object_pairs_hook=unique) for line in payload.splitlines() if line.strip()]
        if len(records)!=item['rows']:
            raise commercial.Stop('PREPARED_PACKAGE_BATCH_ROW_COUNT_DIFFERS')
        for row in records:
            if not isinstance(row,dict) or set(row)!={'columns','pk','values'} or \
                    not isinstance(row['columns'],list) or not isinstance(row['values'],list) or \
                    len(row['columns'])!=len(row['values']) or len(row['columns'])!=len(set(row['columns'])) or \
                    row['pk']!=mapping[schema][table] or not set(row['pk']).issubset(row['columns']):
                raise commercial.Stop('PREPARED_PACKAGE_BATCH_RECORD_LAYOUT_DIFFERS')
            for column in row['columns']:batches.safe_identifier(column)
            if any(not isinstance(value,str) for value in row['values']) or any(
                    row['values'][row['columns'].index(key)]=='NULL' for key in row['pk']):
                raise commercial.Stop('PREPARED_PACKAGE_BATCH_SCALAR_LAYOUT_DIFFERS')
    counts={'batches':len(items),'rows':selection['selected_row_count'],
            'targets':len(selection['selected_tables'])}
    reported_counts=report.get('nonfiscal_batches')
    if not isinstance(reported_counts,dict) or set(reported_counts)!=set(counts) or \
            any(type(value) is not int for value in reported_counts.values()) or reported_counts!=counts or \
            type(manifest.get('total_rows')) is not int or manifest['total_rows']!=counts['rows']:
        raise commercial.Stop('PREPARED_PACKAGE_BATCH_COUNTS_DIFFER')
    web_binding_checked=False
    if report['scope']=='all' and any(item['schema']=='web_dev' for item in items):
        import finalize_web_data_migration as finalizer
        finalizer.package_binding(root/'batches',report_path)
        web_binding_checked=True
    no_pending()
    if preparation_source_pins()!=pins:
        raise commercial.Stop('PREPARED_PACKAGE_SOURCE_CHANGED_DURING_VERIFICATION')
    if source_binding is not None and table_plan.current_source_profile(source_profile,source_profile_sha256)!=source_binding:
        raise commercial.Stop('C45_PACKAGE_SOURCE_PROFILE_CHANGED')
    binding.verify(publication=True)
    final_digest,_,final_identity,final_raw=binding._inspect(marker,retain=True)
    if (final_digest,final_identity,final_raw)!=(digest,report_identity,raw) or \
            stat.S_IMODE(report_path.stat().st_mode)!=0o600 or any(
                stat.S_IMODE((root/name).stat().st_mode)!=0o700 for name in ('',*directories)):
        raise commercial.Stop('PREPARED_PACKAGE_CHANGED_DURING_VERIFICATION')
    no_pending()
    return {'ok':True,'status':'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED',
        'scope':report['scope'],'verified_files':len(declared['files']),
        'verified_directories':len(directories),'batches':counts['batches'],'rows':counts['rows'],
        'targets':counts['targets'],'external_report_anchor_verified':True,
        'current_runtime_pin_count':len(pins[0]),'current_contract_pin_count':len(pins[1]),
        'web_package_binding_checked':web_binding_checked,
        'no_connections_made':True,'no_files_written':True,'owner_code_invoked':False,
        'application_allowed':False,'all_data_migrated':False,
        'runtime_readiness_certified':False,'full_package_certified_complete':False}


def main(argv=None):
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--source-dir',type=Path)
    p.add_argument('--out-private',type=Path)
    p.add_argument('--scope',choices=('all','intra'),default='all')
    p.add_argument('--batch-size',type=int,default=100)
    p.add_argument('--mode',choices=('preflight','prepare','postflight','verify-package'),default='prepare')
    p.add_argument('--source-profile',choices=('current91-c43','current91-c45','current91-c46','current91-c50','current91-c51'),default='current91-c43')
    p.add_argument('--source-profile-sha256')
    p.add_argument('--prepared-dir',type=Path)
    p.add_argument('--expected-report-sha256')
    p.add_argument('--current-targets-manifest',type=Path)
    p.add_argument('--current-targets-manifest-sha256')
    p.add_argument('--intra-as-of',help='Explicit DATETIME literal; no current-time or timezone inference')
    p.add_argument('--zero-date-policy',choices=('review','preserve-legacy'),default='review')
    p.add_argument('--uc011-owner-checkout',type=Path,
                   help='Reviewed PR #870 checkout for evidence files not yet in main; never executes owner code')
    p.add_argument('--uc011-owner-ref',help='Full reviewed owner commit SHA; unreviewed refs retain UNKNOWN capabilities')
    p.add_argument('--prepare-invoice-migration',action='store_true',
                   help='Opt-in original GESTIO archive preparation; all scope and reviewed owner required; no import')
    p.add_argument('--invoice-candidate-scope',choices=('administrative-missing','all-sif-id-gaps'),
                   default='administrative-missing',
                   help='Original invoice selection for opt-in preparation only; SIF ID gaps are not import eligibility')
    cli=sys.argv[1:] if argv is None else list(argv)
    a=p.parse_args(cli)
    try:
        source_options={} if a.source_profile=='current91-c43' and a.source_profile_sha256 is None else \
            {'source_profile':a.source_profile,'source_profile_sha256':a.source_profile_sha256}
        candidate_scope_explicit=any(token.split('=',1)[0]=='--invoice-candidate-scope' for token in cli)
        if candidate_scope_explicit and (not a.prepare_invoice_migration or a.mode not in ('prepare','preflight') or a.scope!='all'):
            raise commercial.Stop('INVOICE_CANDIDATE_SCOPE_REQUIRES_ALL_SCOPE_INVOICE_PREPARATION')
        if a.prepare_invoice_migration and (a.mode not in ('prepare','preflight') or a.scope!='all'):
            raise commercial.Stop('INVOICE_PREPARATION_REQUIRES_ALL_SCOPE_PREPARE_OR_PREFLIGHT')
        if a.mode=='verify-package':
            allowed={'--mode','--prepared-dir','--expected-report-sha256','--source-profile','--source-profile-sha256'}
            if any(token.startswith('--') and token.split('=',1)[0] not in allowed for token in cli) or \
                    a.prepared_dir is None or a.expected_report_sha256 is None:
                raise commercial.Stop('VERIFY_PACKAGE_REQUIRES_ONLY_PREPARED_INPUT_AND_EXTERNAL_HASH')
            print(json.dumps(verify_prepared_package(a.prepared_dir,a.expected_report_sha256,**source_options)));return 0
        if a.source_dir is None or a.out_private is None or \
                a.prepared_dir is not None or a.expected_report_sha256 is not None:
            raise commercial.Stop('PREPARATION_SOURCE_OUTPUT_OR_MODE_ARGUMENTS_INVALID')
        if a.mode=='postflight' and (a.scope!='all' or a.current_targets_manifest is None or
                a.current_targets_manifest_sha256 is None or a.uc011_owner_checkout is not None or
                a.uc011_owner_ref is not None):
            raise commercial.Stop('POSTFLIGHT_REQUIRES_ALL_SCOPE_AND_EXTERNAL_MANIFEST_ONLY')
        if a.mode!='postflight' and any(value is not None for value in
                (a.current_targets_manifest,a.current_targets_manifest_sha256,a.intra_as_of)):
            raise commercial.Stop('CURRENT_TARGET_ARGUMENTS_REQUIRE_POSTFLIGHT_MODE')
        pinned=json.loads(POSTFLIGHT_PINS.read_text())['sources']
        names=set(pinned) if a.scope=='all' else {'intranet_original','intra_dev'}
        inputs={}
        for name in sorted(names):
            candidates=[a.source_dir/record['filename'] for record in [pinned[name],*pinned[name].get('accepted_alternatives',[])]]
            existing=[path for path in candidates if path.is_file()]
            if len(existing)>1:raise commercial.Stop('AMBIGUOUS_SOURCE_DELIVERY:'+name)
            inputs[name]=existing[0] if existing else candidates[0]
        if a.mode=='postflight':
            current=load_current_targets_manifest(a.current_targets_manifest,a.current_targets_manifest_sha256)
            # Retain the six-source delivery contract. The two legacy sources
            # feed copy/reference readers; original SIF/WEB are preservation
            # baselines, and all current data comes from the same four targets.
            validate_inputs(inputs,'all')
            report=postflight({name:inputs[name] for name in copy_diagnostics.ORIGINALS},
                current['targets'],current['hashes'],a.out_private,a.zero_date_policy,
                intra_as_of=a.intra_as_of,current_manifest=current['manifest_path'],
                expected_manifest_sha256=current['manifest_sha256'],
                preservation_originals={name:inputs[name] for name in PRESERVATION_ORIGINALS},**source_options)
            print(json.dumps({'ok':True,'status':report['status'],'scope':report['scope'],
                              'review_required':True,'application_allowed':False,
                              'ready_for_cutover':False}));return 2
        if a.mode=='preflight':
            invoice_options={'prepare_invoice_migration':True} if a.prepare_invoice_migration else {}
            invoice_options.update(source_options)
            if a.invoice_candidate_scope!='administrative-missing':invoice_options['invoice_candidate_scope']=a.invoice_candidate_scope
            context=source_preflight(inputs,a.scope,uc011_owner_checkout=a.uc011_owner_checkout,
                                     uc011_owner_ref=a.uc011_owner_ref,**invoice_options)
            print(json.dumps(source_preflight_summary(context,a.scope)));return 0
        invoice_options={'prepare_invoice_migration':True} if a.prepare_invoice_migration else {}
        invoice_options.update(source_options)
        if a.invoice_candidate_scope!='administrative-missing':invoice_options['invoice_candidate_scope']=a.invoice_candidate_scope
        report=prepare(inputs,a.out_private,a.scope,a.batch_size,a.zero_date_policy,
            uc011_owner_checkout=a.uc011_owner_checkout,uc011_owner_ref=a.uc011_owner_ref,**invoice_options)
        print(json.dumps({'ok':True,'status':'PREPARED_NOT_APPLIED','scope':report['scope'],
                          **report['nonfiscal_batches'],'full_package_certified_complete':False,
                          'ready_for_deployment':False}));return 0
    except Exception:
        code=('PREPARED_PACKAGE_VERIFICATION_BLOCKED' if a.mode=='verify-package' else
              'POSTFLIGHT_BLOCKED_REVIEW_PRIVATE_INPUTS' if a.mode=='postflight' else
              'PREPARATION_BLOCKED_REVIEW_PRIVATE_INPUTS')
        print(json.dumps({'ok':False,'code':code}),file=sys.stderr);return 2
if __name__=='__main__':raise SystemExit(main())
