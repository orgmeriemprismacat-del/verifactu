#!/usr/bin/env python3
"""Prepare private UC011 payment work batches from the existing five-CSV handoff.

This consumer never creates monetary transactions or import-ready payloads.
Legacy enrollment totals are observations, not missing bank transactions.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import re

import private_io

FORMAT = 'PRISMA_UC011_PAYMENT_WORK_BATCHES_V1'
HERE = Path(__file__).resolve().parent
NAMES = ('inscriptions', 'invoices', 'relations', 'payments', 'allocations')
HEX = re.compile(r'[a-f0-9]{64}')
UUID = re.compile(r'[a-fA-F0-9]{8}(?:-[a-fA-F0-9]{4}){3}-[a-fA-F0-9]{12}')


class Blocked(ValueError):
    """Only stable, non-personal error codes may cross the CLI boundary."""


def digest(data):
    return hashlib.sha256(data).hexdigest()


def encoded(value):
    return (json.dumps(value, ensure_ascii=False, sort_keys=True,
                       separators=(',', ':')) + '\n').encode('utf8')


def private_path(raw):
    path = Path(raw).absolute()
    if any(p.is_symlink() for p in (path, *path.parents)):
        raise Blocked('SYMLINK_NOT_ALLOWED')
    return private_io.outside(path)


def cents(value):
    if not isinstance(value, str) or not re.fullmatch(r'-?(0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?', value):
        raise Blocked('INVALID_EXACT_MONEY')
    negative = value.startswith('-')
    whole, _, fraction = value.lstrip('-').partition('.')
    amount = int(whole) * 100 + int(fraction.ljust(2, '0'))
    return -amount if negative else amount


def positive_id(value):
    if not isinstance(value, str) or not re.fullmatch(r'[0-9]{1,20}', value):
        raise Blocked('INVALID_SOURCE_ID')
    result = int(value)
    if result < 1 or result > 9223372036854775807:
        raise Blocked('INVALID_SOURCE_ID')
    return str(result)


def unique(rows, key, kind):
    output, aliases = {}, set()
    for row in rows:
        raw = row[key]
        if kind == 'uuid':
            if UUID.fullmatch(raw) is None:
                raise Blocked('INVALID_UUID')
            canonical = raw.lower()
            identity = raw  # Never silently change stored UUID bytes.
        else:
            canonical = identity = positive_id(raw)
        if canonical in aliases:
            raise Blocked('DUPLICATE_SOURCE_IDENTITY')
        aliases.add(canonical)
        output[identity] = row
    return output


def reconcile(data):
    """No database, payer inference, new UUID, debt or balance calculation."""
    enrollments = unique(data['inscriptions'], 'ID', 'id')
    invoices = unique(data['invoices'], 'UUID_FACTURA', 'uuid')
    payments = unique(data['payments'], 'UUID_PAYMENT', 'uuid')
    allocations = unique(data['allocations'], 'ID', 'id')
    origins = defaultdict(set)
    origin_multiplicity = Counter()
    invoice_legacy_sources = defaultdict(set)
    invalid_origin_invoices = set()
    relation_issues = Counter()
    for row in data['relations']:
        invoice = row['UUID_FACTURA']
        if invoice not in invoices:
            relation_issues['RELATION_INVOICE_NOT_FOUND'] += 1
        if row['SOURCE_TYPE'] == 'HISTORIC_WEB_FACTURES' and row['RELATION_TYPE'] == 'HISTORIC_LINK':
            invoice_legacy_sources[invoice].add(positive_id(row['SOURCE_ID']))
        if row['SOURCE_TYPE'] == 'INSCRIPCIO' and row['RELATION_TYPE'] == 'ORIGIN':
            enrollment = positive_id(row['SOURCE_ID'])
            origins[invoice].add(enrollment)
            origin_multiplicity[(invoice, enrollment)] += 1
            if enrollment not in enrollments:
                invalid_origin_invoices.add(invoice)
                relation_issues['ORIGIN_ENROLLMENT_NOT_FOUND'] += 1
            if origin_multiplicity[(invoice, enrollment)] > 1:
                invalid_origin_invoices.add(invoice)
                relation_issues['DUPLICATE_INSCRIPTION_ORIGIN'] += 1

    enrollment_invoices = defaultdict(list)
    for invoice, members in sorted(origins.items()):
        for enrollment in sorted(members, key=int):
            enrollment_invoices[enrollment].append({
                'invoice_uuid': invoice,
                'legacy_invoice_ids': sorted(invoice_legacy_sources[invoice], key=int),
                'inscription_origin_count': len(members),
                'valid_explicit_origin': invoice in invoices and invoice not in invalid_origin_invoices})

    by_payment = defaultdict(list)
    allocation_records = []
    linked = defaultdict(list)
    enrollment_review = set()
    for identity, row in sorted(allocations.items(), key=lambda p: int(p[0])):
        payment, invoice = row['UUID_PAYMENT'], row['UUID_FACTURA']
        amount = cents(row['IMPORT_ASSIGNAT'])
        reasons = []
        if payment not in payments:
            reasons.append('PAYMENT_NOT_FOUND')
        if invoice not in invoices:
            reasons.append('INVOICE_NOT_FOUND')
        if row['TIPUS_ASSIGNACIO'] != 'INVOICE_PAYMENT':
            reasons.append('ALLOCATION_TYPE_REQUIRES_OWNER_REVIEW')
        if amount <= 0:
            reasons.append('NONPOSITIVE_ALLOCATION_REQUIRES_OWNER_REVIEW')
        candidates = sorted(origins[invoice], key=int)
        if not candidates:
            reasons.append('NO_EXPLICIT_INSCRIPTION_ORIGIN')
        elif len(candidates) != 1:
            reasons.append('SHARED_INVOICE_NO_INDIVIDUAL_ALLOCATION')
        if invoice in invalid_origin_invoices:
            reasons.append('INVALID_INSCRIPTION_ORIGIN')
        record = {'allocation_id': identity, 'payment_uuid': payment,
                  'invoice_uuid': invoice, 'amount_cents': amount,
                  'source_allocation_type': row['TIPUS_ASSIGNACIO'],
                  'enrollment_candidates': candidates,
                  'review_codes': reasons, 'action': 'PRESERVE_EXISTING_ALLOCATION',
                  'new_payment_authorized': False}
        allocation_records.append(record)
        by_payment[payment].append(record)
        if reasons:
            enrollment_review.update(candidates)

    payment_records = []
    for uuid, row in sorted(payments.items()):
        amount = cents(row['IMPORT'])
        members = by_payment[uuid]
        assigned = sum(item['amount_cents'] for item in members)
        reasons = []
        if row['TIPUS_MOVIMENT'] != 'CHARGE' or row['ESTAT'] != 'CONFIRMED':
            reasons.append('MOVEMENT_REQUIRES_OWNER_REVIEW')
        if amount <= 0:
            reasons.append('NONPOSITIVE_PAYMENT_REQUIRES_OWNER_REVIEW')
        if assigned != amount:
            reasons.append('ALLOCATION_TOTAL_DIFFERS_FROM_PAYMENT')
        if not members:
            reasons.append('NO_ALLOCATION')
        if any(item['review_codes'] for item in members):
            reasons.append('ALLOCATION_ATTRIBUTION_REQUIRES_REVIEW')
        payment_records.append({
            'payment_uuid': uuid, 'amount_cents': amount,
            'allocated_cents': assigned, 'source_channel': row['SOURCE_CHANNEL'],
            'movement_type': row['TIPUS_MOVIMENT'], 'source_status': row['ESTAT'],
            'source_date': row['DATA_MOVIMENT'], 'source_idpag': row['IDPAG'],
            'allocation_ids': [item['allocation_id'] for item in members],
            'review_codes': reasons, 'action': 'PRESERVE_EXISTING_PAYMENT',
            'bank_payment_proven': False, 'new_payment_authorized': False})
        # Count only an exact, entirely attributable CHARGE; never distribute
        # a group total, compensate/refund implicitly or partially accept it.
        if not reasons:
            for member in members:
                linked[member['enrollment_candidates'][0]].append(member)
        else:
            for member in members:
                enrollment_review.update(member['enrollment_candidates'])

    enrollment_records = []
    all_statuses = Counter()
    unattributed_origin_statuses = Counter()
    for identity, row in sorted(enrollments.items(), key=lambda p: int(p[0])):
        raw = row['PAGAMENT']
        observed = None if raw == '' else cents(raw)
        has_date = row['DATA_PAG'] not in ('', '0000-00-00', '0000-00-00 00:00:00')
        members = linked[identity]
        existing = sum(member['amount_cents'] for member in members)
        if identity in enrollment_review:
            status = 'EXISTING_MOVEMENT_OR_ATTRIBUTION_REQUIRES_REVIEW'
        elif members:
            status = ('LEGACY_AMOUNT_MATCHES_EXISTING' if observed == existing
                      else 'LEGACY_AMOUNT_DIFFERS_FROM_EXISTING')
        elif observed not in (None, 0):
            status = 'LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT'
        elif has_date:
            status = 'LEGACY_DATE_WITHOUT_ATTRIBUTABLE_PAYMENT'
        else:
            status = 'NO_PAYMENT_EVIDENCE_IN_SELECTED_FIELDS'
        all_statuses[status] += 1
        if status in ('LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT', 'LEGACY_DATE_WITHOUT_ATTRIBUTABLE_PAYMENT'):
            key = 'WITH_EXPLICIT_INVOICE_ORIGIN' if enrollment_invoices[identity] else 'WITHOUT_EXPLICIT_INVOICE_ORIGIN'
            unattributed_origin_statuses[status + ':' + key] += 1
        if status == 'NO_PAYMENT_EVIDENCE_IN_SELECTED_FIELDS':
            continue
        enrollment_records.append({
            'enrollment_id': identity, 'source_idpag': row['IDPAG'],
            'legacy_invoice_group_raw': row['FACTURA_RELACIONADA'],
            'existing_invoice_origins': enrollment_invoices[identity],
            'legacy_payment_raw': raw, 'legacy_payment_cents': observed,
            'legacy_payment_date_raw': row['DATA_PAG'],
            'existing_attributable_charge_cents': existing,
            'allocation_ids': [member['allocation_id'] for member in members],
            'status': status, 'action': 'RECONCILE_SOURCE_ONLY',
            'missing_transaction_count': None,
            'proposed_payment_amount_cents': None,
            'new_payment_authorized': False,
            'needed_evidence': [] if status == 'LEGACY_AMOUNT_MATCHES_EXISTING' else [
                'original_payment_identity_date_amount_and_payer',
                'explicit_invoice_and_enrollment_allocation',
                'current_target_duplicate_check']})
    summary = {
        'source_rows': {name: len(data[name]) for name in NAMES},
        'payment_count': len(payment_records), 'allocation_count': len(allocation_records),
        'payments_with_review': sum(bool(r['review_codes']) for r in payment_records),
        'allocations_with_review': sum(bool(r['review_codes']) for r in allocation_records),
        'payment_review_codes': dict(Counter(code for r in payment_records for code in r['review_codes'])),
        'allocation_review_codes': dict(Counter(code for r in allocation_records for code in r['review_codes'])),
        'relation_review_codes': dict(relation_issues),
        'enrollment_status_counts': dict(all_statuses),
        'unattributed_indicator_origin_counts': dict(unattributed_origin_statuses),
        'legacy_rows_are_not_transaction_counts': True,
        'new_payment_payload_count': 0, 'sql_statement_count': 0,
        'database_connections_made': False, 'application_allowed': False,
        'target_freshness_verified': False, 'bank_payment_proven': False,
        'global_migration_complete': False}
    return summary, {'payments': payment_records, 'allocations': allocation_records,
                     'enrollment-review': enrollment_records}


def prepare(handoff, out_private, *, expected_manifest_sha256, batch_size=1000):
    if type(batch_size) is not int or not 1 <= batch_size <= 5000:
        raise Blocked('INVALID_BATCH_SIZE')
    if not isinstance(expected_manifest_sha256, str) or HEX.fullmatch(expected_manifest_sha256) is None:
        raise Blocked('INVALID_MANIFEST_PIN')
    root, output = private_path(handoff), private_path(out_private)
    if output.exists() or root == output or root in output.parents:
        raise Blocked('NEW_OUTPUT_OUTSIDE_HANDOFF_REQUIRED')
    manifest_path = private_path(root / 'source-manifest.json')
    manifest_bytes = manifest_path.read_bytes()
    if len(manifest_bytes) > 100000 or digest(manifest_bytes) != expected_manifest_sha256:
        raise Blocked('SOURCE_MANIFEST_HASH_MISMATCH')
    manifest = json.loads(manifest_bytes)
    if manifest.get('contract') != 'UC011-HISTORY-EXPORTS-V1' or set(manifest.get('sha256', {})) != set(NAMES):
        raise Blocked('SOURCE_CONTRACT_MISMATCH')
    for key in ('gestio_source_sha256', 'sif_source_sha256'):
        if HEX.fullmatch(manifest.get(key, '')) is None:
            raise Blocked('SOURCE_HASH_REQUIRED')
    contract_bytes = (HERE / 'uc011_student_history_handoff_contract.json').read_bytes()
    contract = json.loads(contract_bytes)
    data = {}
    for name in NAMES:
        raw = private_path(root / (name + '.csv')).read_bytes()
        if len(raw) > 268435456 or digest(raw) != manifest['sha256'][name]:
            raise Blocked('SOURCE_CSV_HASH_MISMATCH')
        reader = csv.DictReader(io.StringIO(raw.decode('utf8'), newline=''))
        if reader.fieldnames != contract['projections'][name]['columns']:
            raise Blocked('SOURCE_CSV_HEADER_MISMATCH')
        rows = list(reader)
        if len(rows) > contract['projections'][name]['max_rows'] or any(
                None in row or any(value is None for value in row.values()) for row in rows):
            raise Blocked('SOURCE_CSV_SHAPE_MISMATCH')
        data[name] = rows
    summary, groups = reconcile(data)
    # No more source reads after this point: all consumed bytes were pinned.
    report = {'format': FORMAT, 'status': 'PAYMENT_WORK_BATCHES_PREPARED_REVIEW_REQUIRED',
              'source_manifest_sha256': expected_manifest_sha256,
              'source_sha256': {key: manifest[key] for key in ('gestio_source_sha256', 'sif_source_sha256')},
              'implementation_sha256': digest(Path(__file__).read_bytes()),
              'handoff_contract_sha256': digest(contract_bytes),
              'batch_size': batch_size, 'summary': summary, 'batches': []}
    private_io.directory(output)
    for group, rows in groups.items():
        for offset in range(0, len(rows), batch_size):
            selected = rows[offset:offset + batch_size]
            name = f'{group}-{offset // batch_size + 1:06d}.jsonl'
            payload = b''.join(encoded(row) for row in selected)
            private_io.write(output / name, payload.decode('utf8'))
            report['batches'].append({'file': name, 'rows': len(selected),
                                      'sha256': digest(payload), 'bytes': len(payload), 'kind': group})
    # This manifest is the final completeness marker; there is no execute mode.
    private_io.write(output / 'payment-work-manifest.json', encoded(report).decode('utf8'))
    return report


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--handoff', type=Path, required=True)
    parser.add_argument('--out-private', type=Path, required=True)
    parser.add_argument('--expected-manifest-sha256', required=True)
    parser.add_argument('--batch-size', type=int, default=1000)
    args = parser.parse_args(argv)
    try:
        report = prepare(args.handoff, args.out_private,
                         expected_manifest_sha256=args.expected_manifest_sha256,
                         batch_size=args.batch_size)
        print(json.dumps({'status': report['status'], 'summary': report['summary'],
                          'batch_count': len(report['batches'])}, sort_keys=True))
        return 0  # Successful preparation, explicitly NOT permission to import.
    except Exception:
        print('UC011_PAYMENT_BATCH_PREPARATION_BLOCKED')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
