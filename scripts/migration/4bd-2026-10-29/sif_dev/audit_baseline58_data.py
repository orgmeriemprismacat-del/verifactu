#!/usr/bin/env python3
"""Audit three baseline data invariants offline; never replay their DML.

Read a pinned private SQL/ZIP using the existing dump reader and scalar
decoder. Emit aggregates only. UC004 inscription claims are distinct from
UC011 legacy-invoice identity claims. No invoice/payment/fiscal service runs.
"""
from __future__ import annotations
import argparse
from collections import Counter, defaultdict
from datetime import datetime, timezone
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import re
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[3]
sys.path.insert(0, str(HERE.parent))
import generate_private_commercial_delta as source_reader
from nonfiscal_batch_runner import decode_sql
import private_io
import sif_snapshot

UUID = re.compile(r'^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$', re.I)
FIELDS = {
    'factura': ('UUID_FACTURA', 'IDEMPOTENCY_KEY', 'EMESA_ABANS_COBRAMENT',
        'TIPUS_SERIE', 'TIPUS_FACTURA', 'ESTAT_FACTURA'),
    'fact_rels': ('ID', 'UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID', 'RELATION_TYPE', 'VISIBLE_ALUMNE'),
    'invoice_before_payment_coverage': ('ID', 'SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA', 'IDEMPOTENCY_KEY'),
    'sif_version_state': ('ID', 'ACTIVE_UUID_VERSION', 'LOCK_VERSION'),
    'sif_version': ('ID', 'STATUS'),
    'sif_version_activation': ('ID',),
    'sif_declaration': ('ID', 'STATUS'),
    'factura_rectificacio': ('UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'),
    'factura_registres': ('UUID_FACTURA', 'FISCAL_ORDER'),
}
CONTRACTS = (
    'sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql',
    'sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql',
    'sif/database/migrations/2026_10_04_000035_harden_rectification_visibility.sql',
    'sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php',
    'sif/src/Service/HistoricalInvoiceMigrationService.php',
    'sif/src/Service/CourseBeforePaymentCollectionGuard.php',
    'sif/src/Service/InvoiceBeforePaymentCommandService.php',
    'sif/src/Service/ManualRectificationPayloadBuilder.php',
    'sif/src/Repository/InvoiceReadRepository.php',
    'sif/src/Repository/UsocStudentInvoiceLinkRepository.php',
    'sif/src/Service/HistoricalInvoicePayloadBuilder.php',
    'sif/src/Service/FactRelationAuditPolicy.php',
    'sif/src/Database/Uc010MigrationSafetyGuard.php',
    'scripts/migration/4bd-2026-10-29/sif_dev/audit_baseline58_data.py',
    'scripts/migration/4bd-2026-10-29/generate_private_commercial_delta.py',
    'scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py',
    'scripts/migration/4bd-2026-10-29/sif_snapshot.py',
)

def sql_token(value):
    """The compared namespace tokens are ASCII; MySQL's PAD SPACE/case rules."""
    return value.rstrip(' ').upper() if isinstance(value, str) else value

def uuid_key(value):
    return value.rstrip(' ').lower() if isinstance(value, str) else value

def integer(value):
    if isinstance(value, bool): return None
    if isinstance(value, int): return value
    if isinstance(value, Decimal) and value == value.to_integral_value(): return int(value)
    if isinstance(value, str) and value.isascii() and value.isdigit(): return int(value)
    return None

def evaluate(rows):
    invoices = defaultdict(list)
    for row in rows.get('factura', []): invoices[uuid_key(row.get('UUID_FACTURA'))].append(row)
    desired = defaultdict(list)
    eligible_relations = 0
    before_invoice_ids = {uuid_key(row.get('UUID_FACTURA')) for row in rows.get('factura', [])
        if integer(row.get('EMESA_ABANS_COBRAMENT')) == 1}
    origin_counts = Counter()
    for row in rows.get('fact_rels', []):
        if (sql_token(row.get('SOURCE_TYPE')) == 'INSCRIPCIO'
            and sql_token(row.get('RELATION_TYPE')) == 'ORIGIN'
            and row.get('SOURCE_ID') is not None):
            for invoice in invoices.get(uuid_key(row.get('UUID_FACTURA')), []):
                if integer(invoice.get('EMESA_ABANS_COBRAMENT')) == 1:
                    eligible_relations += 1
                    origin_counts[uuid_key(invoice['UUID_FACTURA'])] += 1
                    desired[('INSCRIPCIO', integer(row['SOURCE_ID']))].append(
                        (invoice['UUID_FACTURA'], invoice.get('IDEMPOTENCY_KEY')))
    existing = defaultdict(list)
    invalid_claims = 0
    orphan_claims = 0
    for row in rows.get('invoice_before_payment_coverage', []):
        sid = integer(row.get('SOURCE_ID'))
        existing[(sql_token(row.get('SOURCE_TYPE')), sid)].append(
            (row.get('UUID_FACTURA'), row.get('IDEMPOTENCY_KEY')))
        invalid_claims += int(sid is None or sid <= 0
            or sql_token(row.get('SOURCE_TYPE')) != 'INSCRIPCIO'
            or not isinstance(row.get('UUID_FACTURA'), str)
            or UUID.fullmatch(row['UUID_FACTURA']) is None
            or not isinstance(row.get('IDEMPOTENCY_KEY'), str) or row['IDEMPOTENCY_KEY'] == '')
        orphan_claims += int(uuid_key(row.get('UUID_FACTURA')) not in invoices)
    exact = missing = divergent = 0
    for key, wanted in desired.items():
        actual = existing.get(key, [])
        if not actual: missing += 1
        elif len(wanted) == len(actual) == 1 and wanted == actual: exact += 1
        else: divergent += 1
    unexpected = sum(len(v) for k,v in existing.items() if k not in desired)
    invalid_desired_keys = sum(k[1] is None or k[1] <= 0 for k in desired)
    ambiguous_desired_keys = sum(len(v) > 1 for v in desired.values())
    duplicate_existing_keys = sum(len(v) > 1 for v in existing.values())
    before_without_origin = len(before_invoice_ids - set(origin_counts))
    duplicate_invoice_uuids = sum(len(v) > 1 for v in invoices.values())
    coverage = {
        'canonical_sql_desired_rows': eligible_relations, 'desired_unique_keys': len(desired),
        'present_rows': len(rows.get('invoice_before_payment_coverage', [])), 'present_unique_keys': len(existing),
        'matching_keys': len(set(desired) & set(existing)), 'exact_payload_matches': exact,
        'missing_keys': missing, 'divergent_keys': divergent, 'unexpected_existing_rows': unexpected,
        'invalid_existing_rows': invalid_claims, 'orphan_invoice_claims': orphan_claims,
        'invalid_desired_keys_for_current_php': invalid_desired_keys,
        'ambiguous_desired_keys_before_unique_insert': ambiguous_desired_keys,
        'duplicate_existing_keys': duplicate_existing_keys, 'duplicate_invoice_uuids': duplicate_invoice_uuids,
        'before_payment_invoice_count': len(before_invoice_ids),
        'before_payment_invoices_without_inscription_origin': before_without_origin,
        'payload_fields_compared': ['SOURCE_TYPE', 'SOURCE_ID', 'UUID_FACTURA', 'IDEMPOTENCY_KEY'],
        'creation_timestamps_or_ids_reconstructed': False,
        'status': 'PASS' if not any([missing, divergent, unexpected, invalid_claims, orphan_claims,
            invalid_desired_keys, ambiguous_desired_keys, duplicate_existing_keys, duplicate_invoice_uuids,
            before_without_origin]) else 'REVIEW',
        'not_uc011_legacy_identity_coverage': True,
    }
    visibility_rows = [row for row in rows.get('fact_rels', [])
        if sql_token(row.get('SOURCE_TYPE')) == 'RECTIFICATIVA'
        and sql_token(row.get('RELATION_TYPE')) == 'RECTIFIES']
    visible_divergent = sum(integer(r.get('VISIBLE_ALUMNE')) not in (None, 0) for r in visibility_rows)
    visibility_invalid = sum(integer(r.get('VISIBLE_ALUMNE')) not in (0, 1) for r in visibility_rows)
    visibility = {
        'total_fact_rels_rows': len(rows.get('fact_rels', [])), 'desired_hidden_rows': len(visibility_rows),
        'present_eligible_rows': len(visibility_rows),
        'conforming_hidden_rows': sum(integer(r.get('VISIBLE_ALUMNE')) == 0 for r in visibility_rows),
        'missing_rows': 0, 'divergent_nonzero_rows': visible_divergent, 'invalid_visibility_rows': visibility_invalid,
        'orphan_invoice_rows': sum(uuid_key(r.get('UUID_FACTURA')) not in invoices for r in visibility_rows),
        'all_relation_visibility_invalid_rows': sum(integer(r.get('VISIBLE_ALUMNE')) not in (0, 1) for r in rows.get('fact_rels', [])),
        'interpretation': 'RECTIFIES is fiscal lineage, not an enrollment visibility grant; other relation types are retained.',
        'no_fact_rels_update_executed': True,
    }
    visibility['status'] = 'PASS' if not any(visibility[field] for field in [
        'divergent_nonzero_rows', 'invalid_visibility_rows', 'orphan_invoice_rows',
        'all_relation_visibility_invalid_rows']) else 'REVIEW'
    states = rows.get('sif_version_state', [])
    one = [r for r in states if integer(r.get('ID')) == 1]
    singleton = {
        'desired_rows': 1, 'present_rows': len(states), 'missing_rows': int(not one),
        'divergent_rows': sum(r.get('ACTIVE_UUID_VERSION') is not None or integer(r.get('LOCK_VERSION')) != 0 for r in one),
        'invalid_extra_rows': sum(integer(r.get('ID')) != 1 for r in states) + max(len(one)-1, 0),
        'source_version_rows': len(rows.get('sif_version', [])),
        'source_activation_rows': len(rows.get('sif_version_activation', [])),
        'source_declaration_rows': len(rows.get('sif_declaration', [])),
        'canonical_inactive_state_matches': len(states) == len(one) == 1
            and one[0].get('ACTIVE_UUID_VERSION') is None and integer(one[0].get('LOCK_VERSION')) == 0,
        'no_singleton_insert_or_activation_executed': True,
    }
    singleton['status'] = 'PASS' if singleton['canonical_inactive_state_matches'] else 'REVIEW'
    issue_orders = defaultdict(list)
    for row in rows.get('factura_registres', []): issue_orders[uuid_key(row.get('UUID_FACTURA'))].append(integer(row.get('FISCAL_ORDER')))
    rectified = {uuid_key(r.get('UUID_FACTURA_RECTIFICADA')) for r in rows.get('factura_rectificacio', [])}
    candidates = [r for r in rows.get('factura', []) if uuid_key(r.get('UUID_FACTURA')) in before_invoice_ids]
    collection = {
        'before_payment_invoice_count': len(candidates),
        'without_positive_fiscal_issue_order': sum(not any(isinstance(x,int) and x>0 for x in issue_orders[uuid_key(r['UUID_FACTURA'])]) for r in candidates),
        'series_not_A': sum(r.get('TIPUS_SERIE') != 'A' for r in candidates),
        'type_not_F1': sum(r.get('TIPUS_FACTURA') != 'F1' for r in candidates),
        'state_not_ISSUED': sum(r.get('ESTAT_FACTURA') != 'ISSUED' for r in candidates),
        'has_rectification': sum(uuid_key(r['UUID_FACTURA']) in rectified for r in candidates),
        'collectability_or_permission_inferred': False,
        'fiscal_record_or_hash_backfill_allowed': False,
        'owner_gate': 'UC004/UC014 collection and UC011 historical owner; claims prevent duplicate issuance but do not authorize historical collection.',
    }
    # The existing read model follows the dedicated UUID graph; absence of a
    # direct RECTIFIES fact_rels row does not mean the historical graph is lost.
    parents = defaultdict(list)
    pairs = Counter()
    for row in rows.get('factura_rectificacio', []):
        child, parent = (uuid_key(row.get(field)) for field in
            ['UUID_FACTURA_RECTIFICATIVA', 'UUID_FACTURA_RECTIFICADA'])
        parents[child].append(parent)
        pairs[(child,parent)] += 1
    relations = defaultdict(list)
    for row in rows.get('fact_rels', []): relations[uuid_key(row.get('UUID_FACTURA'))].append(row)
    ancestor_total = resolved_rows = origin_rows = nodes_without_origin = cyclic_nodes = 0
    for child in parents:
        known, frontier, ancestors = {child}, [child], []
        while frontier:
            next_level = []
            for node in frontier:
                for parent in parents.get(node, []):
                    if parent == child: cyclic_nodes += 1
                    if parent not in known:
                        known.add(parent);ancestors.append(parent);next_level.append(parent)
            frontier = next_level
        ancestor_total += len(ancestors)
        inherited = [relation for ancestor in ancestors for relation in relations[ancestor]
            if sql_token(relation.get('RELATION_TYPE')) != 'RECTIFIES']
        resolved_rows += len(inherited)
        explicit_origins = sum(sql_token(relation.get('SOURCE_TYPE')) == 'INSCRIPCIO'
            and sql_token(relation.get('RELATION_TYPE')) == 'ORIGIN'
            and (integer(relation.get('SOURCE_ID')) or 0) > 0 for relation in inherited)
        origin_rows += explicit_origins
        nodes_without_origin += int(explicit_origins == 0)
    read_graph = {
        'source_relation_edges': len(rows.get('factura_rectificacio', [])),
        'distinct_rectifying_invoices': len(parents),
        'nodes_with_multiple_original_invoices': sum(len(set(v)) > 1 for v in parents.values()),
        'duplicate_identical_edge_rows': sum(max(n-1,0) for n in pairs.values()),
        'orphan_invoice_edge_endpoints': sum(child not in invoices or parent not in invoices for child,parent in pairs),
        'cyclic_root_encounters': cyclic_nodes, 'resolved_ancestor_count_across_roots': ancestor_total,
        'inherited_non_rectifies_relation_rows': resolved_rows,
        'inherited_explicit_inscription_origin_rows': origin_rows,
        'rectifying_nodes_without_inherited_inscription_origin': nodes_without_origin,
        'direct_rectifies_fact_rels_rows': sum(sql_token(r.get('RELATION_TYPE')) == 'RECTIFIES' for r in rows.get('fact_rels', [])),
        'direct_visibility_predicate_can_be_empty_with_existing_fiscal_graph': True,
        'read_model': 'InvoiceReadRepository::rectifiedAncestorUuids/findResolvedRelations',
        'student_or_actor_permissions_inferred': False,
        'owner_gate': 'UC011/UC044 preserve the existing UUID graph and qualify missing enrollment evidence; do not synthesize visibility grants.',
    }
    read_graph['status'] = 'PASS' if not read_graph['orphan_invoice_edge_endpoints'] and not cyclic_nodes else 'REVIEW'
    return {'uc004_before_payment_coverage': coverage, 'rectification_visibility': visibility,
        'uc010_singleton': singleton, 'current_collection_contract_limits': collection,
        'rectification_read_graph': read_graph,
        'status': 'PASS' if all(x['status']=='PASS' for x in [coverage,visibility,singleton,read_graph]) else 'REVIEW'}

def private_path(path):
    path = private_io.outside(path)
    if any((parent/'.git').exists() for parent in (path, *path.parents)):
        raise private_io.PrivatePathError('PRIVATE_PATH_INSIDE_ANY_GIT_CHECKOUT')
    return path

def audit(path, expected):
    path = private_path(path)
    before = sif_snapshot.sha256(path)
    if re.fullmatch(r'[a-f0-9]{64}', expected) is None or before != expected:
        raise ValueError('PINNED_SIF_SOURCE_SHA_MISMATCH')
    pins = {str(p): sif_snapshot.sha256(REPO/p) for p in CONTRACTS}
    projected = defaultdict(list)
    with sif_snapshot.open_sql(path) as stream:
        for table,row in source_reader.stream_dump_rows(stream, set(FIELDS)):
            if any(field not in row for field in FIELDS[table]):
                raise ValueError('REQUIRED_BASELINE_SOURCE_FIELD_MISSING')
            projected[table].append({field:decode_sql(row[field]) for field in FIELDS[table]})
    result = evaluate(projected)
    after = sif_snapshot.sha256(path)
    if before != after or any(sif_snapshot.sha256(REPO/p) != digest for p,digest in pins.items()):
        raise ValueError('AUDIT_SOURCE_OR_CONTRACT_CHANGED_DURING_READ')
    return {'format':'PRISMA_BASELINE58_DATA_INVARIANTS_OFFLINE_V1',
        'completed_at_utc':datetime.now(timezone.utc).isoformat(), 'source_sha256_before':before,
        'source_sha256_after':after, 'contract_sources_sha256':pins,
        'reader':'generate_private_commercial_delta.stream_dump_rows',
        'scalar_decoder':'nonfiscal_batch_runner.decode_sql',
        'source_table_counts':{table:len(projected[table]) for table in FIELDS}, **result,
        'db_connections':0, 'sql_executed':False, 'source_or_target_rows_modified':False,
        'invoice_payment_fiscal_services_invoked':False,
        'row_ids_personal_fields_or_data_fingerprints_output':False,
        'scope':'Original pinned SIF snapshot only; no claims about unloaded lab tables or current hosting.'}


# Existing SIF tables whose historic cells have no legacy import authority.
# This is a read-only comparison scope, never permission to import or empty one.
PRESERVATION_TABLES = frozenset('''
academic_economic_state_event academic_reconciliation_item address_validation_case
aeat_submission_attempt aeat_worker_state backup_restore_evidence billing_profile_history
capacity_reservation commercial_operation_line commercial_operation_party
communication_consent communication_consent_event course_change_economic_movement
course_change_enrollment_lock course_change_event course_change_fiscal_effect
course_change_phase_event credit_balance discount_evidence discount_validation
document_job edition_lifecycle_event edition_operation_impact electronic_invoice_delivery
enrollment_cancellation_case enrollment_cancellation_case_revision enrollment_cancellation_event
enrollment_fund_movement_provenance enrollment_import_item enrollment_import_run
errors_verifactu external_identity_link fact_rels_context factura_registre_control
fiscal_chain_state fiscal_document_access fiscal_export fiscal_export_access fiscal_queue
fiscal_sequence identity_conflict_case internal_api_request invoice_before_payment_coverage
master_data_change_request notification_delivery_attempt notification_outbox
novice_promotion_application novice_promotion_application_transfer novice_promotion_code_outbox
novice_promotion_derived_application novice_promotion_derived_balance novice_promotion_email_challenge
novice_promotion_grant novice_promotion_root_refund_recovery novice_promotion_root_refund_review
novice_promotion_verified_recipient operation_line_invoice_link operational_event payment_action_event
payment_external_receipt_claim payment_link personal_data_change_request reconciliation_item
reconciliation_run redsys_callback_queue sif_audit_event sif_dashboard_alert_rule
sif_dashboard_user_preference sif_declaration sif_incident_action sif_panel_notification
sif_panel_notification_target sif_panel_notification_user_state sif_version sif_version_activation
sif_version_state usoc_financing_case usoc_lifecycle_execution usoc_validation_decision
'''.split())
NORMALIZATION_CONTRACTS = {
    'sif_declaration': {
        'sources': ('sif/database/migrations/2026_10_08_000003_normalize_uc010_declaration_status.sql',),
        'conditions': ('Only STATUS=ACTIVE becomes APPROVED; all other original cells require preservation.',
                       'Canonical execution and UC010 immutability/preflight evidence are required; equality is not substituted by a guessed status.'),
    },
    'sif_version_state': {
        'sources': ('sif/database/migrations/2026_10_04_000002_harden_uc010_singleton_state.sql',
                    'sif/database/migrations/2026_10_08_000011_normalize_uc010_legacy_active_lock.sql'),
        'conditions': ('ID=1 and NULL pointer may adopt exactly one already ACTIVE version.',
                       'LOCK_VERSION=0 may become 1 only with non-NULL pointer and no activation journal.',
                       'These conditions are not activation authority or automatic acceptance; canonical execution evidence is required.'),
    },
}
PRESERVATION_SCOPES = {'sif_dev': PRESERVATION_TABLES,
                       'web_dev': frozenset(('web_sif_resource_link', 'estat'))}


def _preservation_scope(tables, logical_schema='sif_dev'):
    allowed = PRESERVATION_SCOPES.get(logical_schema)
    if allowed is None:
        raise ValueError('PRESERVATION_LOGICAL_SCHEMA_OUTSIDE_REVIEWED_SCOPE')
    chosen = sorted(allowed) if tables is None else list(tables)
    if not chosen or any(not isinstance(x, str) for x in chosen) or \
            len(chosen) != len(set(chosen)) or not set(chosen).issubset(allowed):
        raise ValueError('PRESERVATION_SCOPE_OUTSIDE_EXISTING_SIF_TABLES')
    return sorted(chosen)


def _preservation_pins():
    paths = set(CONTRACTS) | {
        'scripts/migration/4bd-2026-10-29/build_table_migration_plan.py',
        'scripts/migration/4bd-2026-10-29/additive_schema_runner.py',
        'scripts/migration/4bd-2026-10-29/prepare_uc011_student_history_handoff.py',
        'scripts/migration/4bd-2026-10-29/private_io.py',
        'scripts/migration/4bd-2026-10-29/audit_existing_bridges.py',
        *[path for item in NORMALIZATION_CONTRACTS.values() for path in item['sources']],
    }
    return {name: sif_snapshot.sha256(REPO/name) for name in sorted(paths)}


def _preservation_cell(literal, metadata):
    """Use the existing temporal equivalence predicate, never monetary rounding.

    Hashes stay in memory; reports contain no row keys, values or fingerprints.
    Other literals retain exact spelling. This is stricter than MySQL coercion.
    """
    dtype = metadata.get('DATA_TYPE')
    if dtype in ('date', 'datetime', 'timestamp') and literal != 'NULL':
        value = decode_sql(literal)
        candidate = value
        if isinstance(value, str) and dtype in ('datetime', 'timestamp'):
            match = re.fullmatch(r'(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?', value)
            if match:
                candidate = match[1] + '.' + (match[2] or '').ljust(6, '0')
        if isinstance(value, str) and source_reader._temporal_literals_match(
                literal, "'" + candidate + "'", metadata, metadata):
            return ('EXACT_DECLARED_TEMPORAL', dtype, candidate)
    return ('EXACT_SQL_LITERAL', literal)


def _preservation_digest(row, columns, metadata):
    values = [_preservation_cell(row[column], metadata[column]) for column in columns]
    encoded = json.dumps(values, ensure_ascii=False, separators=(',', ':')).encode()
    return hashlib.sha256(encoded).digest()


def _preservation_read(path, scope):
    """Reuse the schema inspector, projection validator and streaming row parser."""
    import build_table_migration_plan as schema_reader
    catalog = schema_reader.inventory(path)['tables']
    projection = source_reader.validate_dump_projection(path, {
        table: list(catalog[table]['columns']) for table in scope if table in catalog})
    metadata = projection['column_metadata']
    return catalog, metadata


def _preservation_index(path, scope, original_catalog, actual_catalog, metadata):
    # Keep hashes per declared key; do not retain large event/JSON payloads.
    indexes = {table: {'rows': 0, 'invalid_pk_rows': 0,
                      'by_key': defaultdict(Counter), 'bag': Counter()} for table in scope}
    from prepare_uc011_student_history_handoff import _mode_lines
    context = {'UTC': False, 'SQL_MODE': False}
    native_zone_phase = 'NONE'

    def executable_context_lines(stream):
        # Both mode and timezone evidence must ignore inert block comments.
        # Replace only whole comment lines in the in-memory reader, retaining
        # line boundaries. The pinned export and all row literals stay intact.
        inert_open = False
        for line in stream:
            text = line.strip()
            if inert_open or (text.startswith('/*') and not text.startswith('/*!')):
                end = text.find('*/', 0 if inert_open else 2)
                if end == -1:
                    inert_open = True
                else:
                    inert_open = False
                    tail = text[end + 2:].strip()
                    if tail not in ('', ';') and not tail.startswith(('--', '#')):
                        raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
                yield '\n'
                continue
            yield line
        if inert_open:
            raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')

    def checked_context(stream):
        nonlocal native_zone_phase
        for line in _mode_lines(executable_context_lines(stream)):
            text = line.strip()
            if re.match(r'^\s*SET\s+SQL_MODE\s*=', line, re.I):
                context['SQL_MODE'] = True
            # Closed metadata emitted by the official mysqldump 8.0.40
            # --tz-utc exporter. Saving an unknown connection value is not
            # UTC evidence; only this exact SET qualifies the enclosed rows.
            if text == '/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;':
                if native_zone_phase != 'NONE':
                    raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
                native_zone_phase = 'SAVED'
                context['UTC'] = False
            elif text == "/*!40103 SET TIME_ZONE='+00:00' */;":
                if native_zone_phase != 'SAVED':
                    raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
                native_zone_phase = 'UTC'
                context['UTC'] = True
            elif text == '/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;':
                if native_zone_phase != 'UTC':
                    raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
                native_zone_phase = 'RESTORED'
                # The previous server connection zone is deliberately unknown.
                # A later plain UTC declaration may establish new evidence.
                context['UTC'] = False
            elif re.fullmatch(r'\s*SET\s+(?:SESSION\s+)?time_zone\s*=\s*([\'\"])\+00:00\1\s*;\s*', line, re.I):
                if native_zone_phase in ('SAVED', 'UTC'):
                    raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
                context['UTC'] = True
            else:
                # Keep namespace words in rows, quoted columns and inert
                # comments as data. Unknown, split or displaced timezone SETs
                # must not retain an earlier UTC proof by being ignored.
                row_or_comment = text.startswith(('(', '`', '--', '#')) or \
                    re.match(r'^INSERT\s+INTO\b', text, re.I) or \
                    re.fullmatch(r'/\*(?!!)(?:(?!\*/).)*\*/', text)
                if not row_or_comment and (
                        re.search(r'\bSET\b.*\b(?:OLD_)?TIME_ZONE\b', text, re.I) or
                        re.match(r'^(?:@{0,2}(?:(?:SESSION|GLOBAL)\.)?|'
                                 r'(?:SESSION|GLOBAL)\s+)(?:OLD_)?TIME_ZONE\b', text, re.I)):
                    raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
            yield line
        if native_zone_phase in ('SAVED', 'UTC'):
            raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')

    with sif_snapshot.open_sql(path) as stream:
        for table, row in source_reader.stream_dump_rows(checked_context(stream), set(scope)):
            if not context['SQL_MODE']:
                raise ValueError('PRESERVATION_SQL_MODE_EXPORT_CONTEXT_UNPROVEN')
            if table not in actual_catalog:
                raise ValueError('PRESERVATION_INSERT_WITHOUT_DECLARED_TABLE')
            entry = indexes[table]
            entry['rows'] += 1
            if entry['rows'] > 2_000_000:
                raise ValueError('PRESERVATION_ROW_LIMIT_EXCEEDED')
            if not set(actual_catalog[table]['columns']).issubset(row):
                raise ValueError('PRESERVATION_INCOMPLETE_ROW_PROJECTION')
            original = original_catalog.get(table)
            if original is None or not set(original['columns']).issubset(row):
                continue  # Schema review is reported; never invent omitted/default cells.
            columns = list(original['columns'])
            primary = original['primary_key']
            if any(metadata[table][column]['DATA_TYPE'] == 'timestamp' for column in columns) and not context['UTC']:
                raise ValueError('PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN')
            digest = _preservation_digest(row, columns, metadata[table])
            if primary:
                if any(row[column] == 'NULL' for column in primary):
                    entry['invalid_pk_rows'] += 1
                    continue
                key = _preservation_digest(row, primary, metadata[table])
                entry['by_key'][key][digest] += 1
            else:
                entry['bag'][digest] += 1
    return indexes


def _preservation_comparison(table, original, current, before, after, source_metadata, target_metadata):
    schema_review = []
    if current is None:
        schema_review.append('CURRENT_TABLE_ABSENT')
    else:
        if original['primary_key'] != current['primary_key']:
            schema_review.append('PRIMARY_KEY_CHANGED_NO_MULTISET_FALLBACK')
        for name, column in original['columns'].items():
            if name not in current['columns']:
                schema_review.append('ORIGINAL_COLUMN_ABSENT:' + name)
            elif column['type'] != current['columns'][name]['type']:
                schema_review.append('ORIGINAL_COLUMN_TYPE_CHANGED:' + name)
            elif column['data_type'] in ('date', 'datetime', 'timestamp') and any(
                    metadata.get(name, {}).get('TEMPORAL_DECLARATION_VALID') is not True
                    for metadata in (source_metadata, target_metadata)):
                schema_review.append('TEMPORAL_DECLARATION_UNPROVEN:' + name)
    result = {'table': table, 'source_rows': before['rows'], 'destination_rows': after['rows'],
              'original_columns_compared': list(original['columns']),
              'current_added_columns_excluded': sorted(set(current['columns']) - set(original['columns'])) if current else [],
              'comparison_method': 'DECLARED_PRIMARY_KEY' if original['primary_key'] else 'MULTISET_WITHOUT_DECLARED_PRIMARY_KEY',
              'schema_review': schema_review, 'matching_rows': 0, 'missing_rows': 0,
              'divergent_rows': 0 if original['primary_key'] else None, 'target_only_rows': 0,
              'source_duplicate_primary_keys': 0, 'target_duplicate_primary_keys': 0,
              'source_invalid_primary_key_rows': before['invalid_pk_rows'],
              'target_invalid_primary_key_rows': after['invalid_pk_rows'],
              'comparison_performed': not schema_review,
              'normalization_contract': NORMALIZATION_CONTRACTS.get(table),
              'original_cells_preserved': False,
              'normalization_accepted_automatically': False}
    if schema_review:
        # Physical row totals remain known; a schema mismatch prevents proving
        # row identity or original-cell equality. Unknown is never a zero count.
        for name in ('matching_rows', 'missing_rows', 'divergent_rows', 'target_only_rows',
                     'source_duplicate_primary_keys', 'target_duplicate_primary_keys',
                     'source_invalid_primary_key_rows', 'target_invalid_primary_key_rows'):
            result[name] = None
        result['status'] = 'REVIEW'
        return result
    if original['primary_key']:
        for name, entry in [('source', before), ('target', after)]:
            result[name + '_duplicate_primary_keys'] = sum(sum(bag.values()) > 1 for bag in entry['by_key'].values())
        for key, source_bag in before['by_key'].items():
            target_bag = after['by_key'].get(key)
            if target_bag is None:
                result['missing_rows'] += sum(source_bag.values())
            elif sum(source_bag.values()) == sum(target_bag.values()) == 1:
                result['matching_rows' if source_bag == target_bag else 'divergent_rows'] += 1
        result['target_only_rows'] = sum(sum(bag.values()) for key, bag in after['by_key'].items()
                                         if key not in before['by_key'])
    else:
        result['matching_rows'] = sum((before['bag'] & after['bag']).values())
        result['missing_rows'] = sum((before['bag'] - after['bag']).values())
        result['target_only_rows'] = sum((after['bag'] - before['bag']).values())
    problems = any(result.get(name) for name in ('missing_rows', 'divergent_rows', 'target_only_rows',
        'source_duplicate_primary_keys', 'target_duplicate_primary_keys',
        'source_invalid_primary_key_rows', 'target_invalid_primary_key_rows'))
    result['original_cells_preserved'] = not problems
    if table in NORMALIZATION_CONTRACTS:
        result['canonical_normalization_status'] = (
            'PRESERVATION_MATCHES_BUT_NORMALIZATION_STATE_NOT_VALIDATED' if not problems
            else 'ORIGINAL_CELLS_DIFFER_CANONICAL_CONDITIONS_AND_EXECUTION_REQUIRE_REVIEW')
    result['status'] = 'REVIEW' if problems or table in NORMALIZATION_CONTRACTS else 'PASS'
    return result


def audit_preservation(original_path, expected_original_sha256, current_path,
                       expected_current_sha256, *, tables=None, logical_schema='sif_dev'):
    """Compare protected original cells from two reviewed exports; no DB connection.

    Added runtime columns are excluded explicitly. The two UC010 tables remain
    separate canonical-normalization reviews even when their snapshots match.
    No guessed fiscal state, activation, INSERT/UPDATE or acceptance is emitted.
    """
    scope = _preservation_scope(tables, logical_schema)
    paths = [private_path(path) for path in (original_path, current_path)]
    expected = [expected_original_sha256, expected_current_sha256]
    if any(not isinstance(value, str) or not re.fullmatch(r'[a-f0-9]{64}', value) for value in expected):
        raise ValueError('PRESERVATION_EXTERNAL_SNAPSHOT_SHA_REQUIRED')
    before_hashes = [sif_snapshot.sha256(path) for path in paths]
    if before_hashes != expected:
        raise ValueError('PRESERVATION_SNAPSHOT_SHA_MISMATCH')
    pins = _preservation_pins()
    catalogs, metadata = [], []
    for path in paths:
        catalog, columns = _preservation_read(path, scope)
        catalogs.append(catalog)
        metadata.append(columns)
    if any(table not in catalogs[0] for table in scope):
        raise ValueError('PRESERVATION_ORIGINAL_TABLE_ABSENT')
    indexes = [_preservation_index(paths[0], scope, catalogs[0], catalogs[0], metadata[0])]
    # A same-export baseline receipt has no independent destination evidence;
    # report that explicitly and avoid decoding the very same rows twice.
    indexes.append(indexes[0] if paths[0] == paths[1] else
                   _preservation_index(paths[1], scope, catalogs[0], catalogs[1], metadata[1]))
    reports = [_preservation_comparison(table, catalogs[0][table], catalogs[1].get(table),
        indexes[0][table], indexes[1][table], metadata[0].get(table, {}), metadata[1].get(table, {}))
        for table in scope]
    if before_hashes != [sif_snapshot.sha256(path) for path in paths] or pins != _preservation_pins():
        raise ValueError('PRESERVATION_INPUT_OR_CODE_CHANGED_DURING_AUDIT')
    strict = [row for row in reports if row['table'] not in NORMALIZATION_CONTRACTS]
    normalized = [row for row in reports if row['table'] in NORMALIZATION_CONTRACTS]
    uncompared = sum(not row['comparison_performed'] for row in reports)
    complete = uncompared == 0
    return {'format': ('PRISMA_EXISTING_SIF_PRESERVATION_POSTFLIGHT_V1' if logical_schema == 'sif_dev'
                       else 'PRISMA_EXISTING_WEB_PRESERVATION_POSTFLIGHT_V1'),
        'logical_schema': logical_schema,
        'status': 'PASS' if all(row['status'] == 'PASS' for row in reports) else 'REVIEW',
        'strict_preservation_status': 'PASS' if all(row['status'] == 'PASS' for row in strict) else 'REVIEW',
        'source_sha256': expected_original_sha256, 'current_sha256': expected_current_sha256,
        'contract_sources_sha256': pins, 'tables': reports,
        'table_count': len(scope), 'strict_table_count': len(strict), 'canonical_normalization_table_count': len(normalized),
        'canonical_normalization_review_required': bool(normalized),
        'source_rows': sum(row['source_rows'] for row in reports),
        'destination_rows': sum(row['destination_rows'] for row in reports),
        'matching_rows': sum(row['matching_rows'] for row in reports) if complete else None,
        'missing_rows': sum(row['missing_rows'] for row in reports) if complete else None,
        'divergent_rows_with_declared_pk': sum(row['divergent_rows'] or 0 for row in reports) if complete else None,
        'target_only_rows': sum(row['target_only_rows'] for row in reports) if complete else None,
        'uncompared_table_count': uncompared,
        'comparison_counts_complete': complete,
        'current_original_column_values_checked': complete,
        'new_columns_are_not_legacy_authority': True,
        'same_input_snapshot': before_hashes[0] == before_hashes[1],
        'same_input_path': paths[0] == paths[1],
        'current_export_freshness_or_hosting_verified': False,
        'row_ids_personal_fields_or_row_fingerprints_output': False,
        'source_or_target_rows_modified': False, 'sql_executed': False, 'db_connections': 0,
        'application_allowed': False, 'all_data_migrated': False}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sif-dump', required=True, type=Path)
    parser.add_argument('--expected-sha256', required=True)
    parser.add_argument('--report', required=True, type=Path)
    parser.add_argument('--current-snapshot', type=Path,
                        help='Optional reviewed current SIF export for original-cell preservation postflight')
    parser.add_argument('--expected-current-sha256')
    parser.add_argument('--preserve-table', action='append', dest='preserve_tables')
    args = parser.parse_args()
    source = private_path(args.sif_dump)
    destination = private_path(args.report)
    if destination.exists(): raise ValueError('PRIVATE_OUTPUT_ALREADY_EXISTS')
    if bool(args.current_snapshot) != bool(args.expected_current_sha256):
        raise ValueError('PRESERVATION_CURRENT_SNAPSHOT_AND_SHA_REQUIRED_TOGETHER')
    if args.preserve_tables and not args.current_snapshot:
        raise ValueError('PRESERVATION_TABLE_SELECTION_REQUIRES_CURRENT_SNAPSHOT')
    if args.current_snapshot:
        result = audit_preservation(source, args.expected_sha256, args.current_snapshot,
                                    args.expected_current_sha256, tables=args.preserve_tables)
    else:
        result = audit(source, args.expected_sha256)
    private_io.write(destination, json.dumps(result, ensure_ascii=False, indent=2)+'\n')
    if args.current_snapshot:
        print(json.dumps({key: result[key] for key in ('status', 'strict_preservation_status',
            'table_count', 'source_rows', 'destination_rows', 'matching_rows', 'missing_rows',
            'divergent_rows_with_declared_pk', 'target_only_rows', 'canonical_normalization_review_required',
            'sql_executed', 'db_connections')}, ensure_ascii=False))
    else:
        print(json.dumps({'status':result['status'], 'uc004':result['uc004_before_payment_coverage'],
            'visibility':result['rectification_visibility'], 'singleton':result['uc010_singleton']},ensure_ascii=False))
    return 0 if result['status']=='PASS' else 2

if __name__ == '__main__': raise SystemExit(main())
