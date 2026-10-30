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

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sif-dump', required=True, type=Path)
    parser.add_argument('--expected-sha256', required=True)
    parser.add_argument('--report', required=True, type=Path)
    args = parser.parse_args()
    source = private_path(args.sif_dump)
    destination = private_path(args.report)
    if destination.exists(): raise ValueError('PRIVATE_OUTPUT_ALREADY_EXISTS')
    result = audit(source, args.expected_sha256)
    private_io.write(destination, json.dumps(result, ensure_ascii=False, indent=2)+'\n')
    print(json.dumps({'status':result['status'], 'uc004':result['uc004_before_payment_coverage'],
        'visibility':result['rectification_visibility'], 'singleton':result['uc010_singleton']},ensure_ascii=False))
    return 0 if result['status']=='PASS' else 2

if __name__ == '__main__': raise SystemExit(main())
