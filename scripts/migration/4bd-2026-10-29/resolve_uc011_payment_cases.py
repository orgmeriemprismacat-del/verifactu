#!/usr/bin/env python3
"""Resolve existing payment work cases against pinned original snapshots, offline.

Invoice ORIGIN identifies the historical inscription, not necessarily the current
funded inscription after a course change. Preserve both, and count each existing
payment once. NOTES is existing migration provenance, never new bank evidence.
No database, monetary payload, balance seed, ORIGIN rewrite or execution mode.
"""
from __future__ import annotations

import argparse
from collections import Counter, defaultdict
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import re
import zipfile

import private_io
from prepare_uc011_payment_batches import (
    Blocked, FORMAT as WORK_FORMAT, HEX, cents, digest, encoded, positive_id,
    private_path, unique,
)

FORMAT = 'PRISMA_UC011_EXISTING_PAYMENT_CASE_RESOLUTION_V1'
FAMILY = 'LEGACY_COMPLETE_FAMILY_CURRENT_FUNDED_ENROLLMENT'
PARTIAL = 'LEGACY_DOCUMENTED_CHARGE_WITH_UNPAID_CONTRACT_BALANCE'
FEE = 'LEGACY_RECEIPT_USER_CONFIRMED_TRANSFER_FEE'
KINDS = {FAMILY, PARTIAL, FEE,
         'LEGACY_AUTHORIZED_TPV_EMAIL_AND_INVOICE_AND_BALANCE',
         'LEGACY_AUTHORIZED_TPV_EMAIL_AND_INSTALLMENT_INVOICES_AND_FULL_BALANCE',
         'LEGACY_RECEIPT_RECIPIENT_STUDENT_SEPARATED',
         'LEGACY_RECEIPT_WITH_EMPTY_ENROLLMENT_DATE',
         'LEGACY_RECEIPT_DATE_EMAIL_INVOICE_DISCORDANT_BALANCE_DATE'}


def require(condition, code):
    if not condition:
        raise Blocked(code)


def pairs_unique(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, 'DUPLICATE_JSON_KEY')
        result[key] = value
    return result


def decode_json(data):
    return json.loads(data, object_pairs_hook=pairs_unique)


def file_hash(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def verify_pin(path, expected):
    require(isinstance(expected, str) and HEX.fullmatch(expected), 'INVALID_SOURCE_PIN')
    require(file_hash(path) == expected, 'SOURCE_HASH_MISMATCH')


def read_work(path, expected):
    verify_pin(path, expected)
    data = {'payments': [], 'allocations': [], 'enrollment-review': []}
    with zipfile.ZipFile(path) as archive:
        names = archive.namelist()
        require(len(names) == len(set(names)), 'DUPLICATE_ZIP_MEMBER')
        require(sum(r.file_size for r in archive.infolist()) <= 268435456,
                'WORK_ARCHIVE_TOO_LARGE')
        manifest = decode_json(archive.read('payment-work-manifest.json'))
        require(manifest['format'] == WORK_FORMAT, 'WORK_FORMAT_MISMATCH')
        seen = set()
        for batch in manifest['batches']:
            name, kind = batch['file'], batch['kind']
            require(kind in data and re.fullmatch(r'[a-z-]+-[0-9]{6}\.jsonl', name),
                    'INVALID_WORK_BATCH')
            require(name not in seen, 'DUPLICATE_WORK_BATCH')
            seen.add(name)
            raw = archive.read(name)
            require(len(raw) == batch['bytes'] and digest(raw) == batch['sha256'],
                    'WORK_BATCH_HASH_MISMATCH')
            rows = [decode_json(line) for line in raw.splitlines()]
            require(len(rows) == batch['rows'], 'WORK_BATCH_COUNT_MISMATCH')
            data[kind].extend(rows)
        for kind, key in [('payments', 'payment_uuid'), ('allocations', 'allocation_id'),
                          ('enrollment-review', 'enrollment_id')]:
            unique(data[kind], key, 'uuid' if kind == 'payments' else 'id')
        require(len(data['payments']) == manifest['summary']['payment_count'] and
                len(data['allocations']) == manifest['summary']['allocation_count'],
                'WORK_SOURCE_COUNT_MISMATCH')
    verify_pin(path, expected)
    return manifest, data


def read_dump(path, tables):
    # Use the existing SQL parser; do not execute or reinterpret SQL as code.
    from generate_private_commercial_delta import stream_dump_rows
    from nonfiscal_batch_runner import decode_sql
    from sif_snapshot import open_sql
    result = {table: [] for table in tables}
    with open_sql(path) as stream:
        for table, raw in stream_dump_rows(stream, set(tables)):
            row = {key: decode_sql(value) for key, value in raw.items()}
            result[table].append({key: str(value) if isinstance(value, (int, Decimal))
                                  else value for key, value in row.items()})
    return result


def resolve(legacy, sif, work):
    enrollments = unique(legacy['inscripcions'], 'ID', 'id')
    originals = unique(legacy['factures'], 'id', 'id')
    invoices = unique(sif['factura'], 'UUID_FACTURA', 'uuid')
    payments = unique(sif['payment_transaction'], 'UUID_PAYMENT', 'uuid')
    allocations = unique(sif['payment_allocation'], 'ID', 'id')
    wp = unique(work['payments'], 'payment_uuid', 'uuid')
    wa = unique(work['allocations'], 'allocation_id', 'id')
    require(set(wp) == set(payments) and set(wa) == set(allocations), 'WORK_PAYMENT_SET_DIFFERS')
    families, relations, lines, by_payment = (defaultdict(list) for _ in range(4))
    for row in originals.values():
        families[str(row['factura_relacionada'])].append(row)
    for row in sif['fact_rels']:
        relations[row['UUID_FACTURA']].append(row)
    for row in sif['factura_linia']:
        lines[row['UUID_FACTURA']].append(row)
    for row in allocations.values():
        by_payment[row['UUID_PAYMENT']].append(row)
    by_enrollment, binding_by_allocation, notes_by_payment = defaultdict(list), {}, {}
    bindings, orders = [], set()
    for identity, payment in sorted(payments.items()):
        note = decode_json(payment['NOTES'])
        require(note.get('evidence_kind') in KINDS and note.get('new_bank_charge') is False,
                'UNQUALIFIED_MIGRATION_NOTES')
        messages, hashes = note.get('gmail_message_ids'), note.get('email_body_sha256')
        require(isinstance(messages, list) and messages and isinstance(hashes, list)
                and len(messages) == len(hashes)
                and all(isinstance(v, str) and re.fullmatch(r'[a-f0-9]+', v) for v in messages)
                and all(isinstance(v, str) and HEX.fullmatch(v) for v in hashes),
                'MIGRATION_RECEIPT_REFERENCE_MISSING')
        target = positive_id(str(note['enrollment_id']))
        source = positive_id(str(note['legacy_invoice_id']))
        require(target in enrollments and source in originals, 'NOTE_IDENTITY_NOT_FOUND')
        enrollment, original = enrollments[target], originals[source]
        amount = cents(payment['IMPORT'])
        require(amount > 0 and (payment['TIPUS_MOVIMENT'], payment['ESTAT'],
                payment['SOURCE_CHANNEL'], payment['METODE']) ==
                ('CHARGE', 'CONFIRMED', 'MIGRACIO', 'REDSYS'), 'UNSUPPORTED_EXISTING_PAYMENT')
        order = payment['DS_ORDER']
        require(isinstance(order, str) and re.fullmatch(r'[0-9]+', order)
                and order not in orders and original['num_comanda'] == order
                and payment['IDEMPOTENCY_KEY'] == 'HISTORIC_TPV|DS_ORDER:' + order,
                'PAYMENT_ORDER_MISMATCH_OR_DUPLICATE')
        orders.add(order)
        require(original['tipus'] == 'A' and cents(original['import']) == amount,
                'LEGACY_INVOICE_AMOUNT_MISMATCH')
        require(str(enrollment['IDPAG']) == str(payment['IDPAG'])
                and str(enrollment['FACTURA_RELACIONADA']) == str(original['factura_relacionada']),
                'EXPLICIT_ENROLLMENT_CROSSCHECK_FAILED')
        group = str(original['factura_relacionada'])
        context = note.get('reconciliation_context', {})
        if note['evidence_kind'] in {FAMILY, PARTIAL,
                'LEGACY_RECEIPT_DATE_EMAIL_INVOICE_DISCORDANT_BALANCE_DATE'}:
            require(isinstance(context, dict) and all(k in context for k in (
                'group', 'group_invoice_ids', 'group_total', 'current_funded_enrollment',
                'historical_enrollments_preserved', 'zero_balance_legacy_enrollments')),
                'CURRENT_FUNDING_CONTEXT_REQUIRED')
        if 'group' in context:
            family = families[group]
            require(str(context['group']) == group
                    and len(context['group_invoice_ids']) == len(family)
                    and set(map(str, context['group_invoice_ids'])) == {r['id'] for r in family}
                    and cents(context['group_total']) == sum(cents(r['import']) for r in family),
                    'COMPLETE_FAMILY_MISMATCH')
        if 'current_funded_enrollment' in context:
            require(str(context['current_funded_enrollment']) == target
                    and context.get('historical_enrollments_preserved') is True,
                    'CURRENT_ENROLLMENT_CONTEXT_MISMATCH')
            for old_id in context['zero_balance_legacy_enrollments']:
                old = enrollments.get(str(old_id))
                require(old is not None and str(old_id) != target
                        and cents(old['PAGAMENT']) == 0
                        and str(old['FACTURA_RELACIONADA']) == group
                        and old.get('DATA_BAIXA') not in (None, '', '0000-00-00 00:00:00', '0000-00-00'),
                        'CANCELLED_ENROLLMENT_CONTEXT_MISMATCH')
        require(len(by_payment[identity]) == 1, 'PAYMENT_NOT_SINGLE_ALLOCATION')
        allocation = by_payment[identity][0]
        aid, invoice_id = allocation['ID'], allocation['UUID_FACTURA']
        invoice = invoices.get(invoice_id)
        require(invoice is not None and invoice['ESTAT_FACTURA'] == 'HISTORICAL'
                and cents(invoice['TOTAL']) == amount
                and allocation['TIPUS_ASSIGNACIO'] == 'INVOICE_PAYMENT'
                and cents(allocation['IMPORT_ASSIGNAT']) == amount, 'SIF_ALLOCATION_MISMATCH')
        ir = relations[invoice_id]
        historical = [r for r in ir if (r['SOURCE_TYPE'], r['RELATION_TYPE']) ==
                      ('HISTORIC_WEB_FACTURES', 'HISTORIC_LINK')]
        require(len(historical) == 1 and historical[0]['SOURCE_ID'] == source,
                'HISTORIC_INVOICE_LINK_MISMATCH')
        il = lines[invoice_id]
        require(len(il) == 1 and il[0]['SOURCE_TYPE'] == 'HISTORIC_WEB_FACTURES'
                and il[0]['SOURCE_ID'] == source and cents(il[0]['TOTAL']) == amount,
                'HISTORIC_INVOICE_LINE_MISMATCH')
        origins = sorted({r['SOURCE_ID'] for r in ir if
                          (r['SOURCE_TYPE'], r['RELATION_TYPE']) == ('INSCRIPCIO', 'ORIGIN')}, key=int)
        old_allowed = set(map(str, context.get('zero_balance_legacy_enrollments', [])))
        require(all(e == target or e in old_allowed for e in origins), 'UNEXPLAINED_ORIGIN_CONFLICT')
        require(wp[identity]['amount_cents'] == amount
                and wa[aid]['payment_uuid'] == identity and wa[aid]['invoice_uuid'] == invoice_id
                and wa[aid]['amount_cents'] == amount and wa[aid]['enrollment_candidates'] == origins,
                'WORK_ROW_DIFFERS_FROM_SNAPSHOT')
        binding = {'payment_uuid': identity, 'allocation_id': aid, 'invoice_uuid': invoice_id,
                   'legacy_invoice_id': source, 'document_origin_enrollment_ids': origins,
                   'recorded_funded_enrollment_id': target, 'existing_charge_cents': amount,
                   'evidence_kind': note['evidence_kind'], 'notes_sha256': digest(payment['NOTES'].encode()),
                   'status': 'EXISTING_PROVENANCE_CROSSCHECKED',
                   'action': 'PRESERVE_EXISTING_PAYMENT_AND_DOCUMENT_ORIGINS',
                   'new_payment_authorized': False, 'application_allowed': False}
        bindings.append(binding)
        binding_by_allocation[aid] = binding
        notes_by_payment[identity] = note
        by_enrollment[target].append(binding)

    def funded_total(enrollment_id):
        return sum(r['existing_charge_cents'] for r in by_enrollment[enrollment_id])

    missing_origins = [b for b in bindings if not b['document_origin_enrollment_ids']]
    differences, missing, groups = [], [], defaultdict(list)
    for row in work['enrollment-review']:
        eid = row['enrollment_id']
        enrollment = enrollments[eid]
        require(row['legacy_payment_cents'] == cents(enrollment['PAGAMENT']),
                'WORK_ENROLLMENT_AMOUNT_MISMATCH')
        if row['status'] == 'LEGACY_AMOUNT_DIFFERS_FROM_EXISTING':
            members = [binding_by_allocation[a] for a in row['allocation_ids']]
            require(members and sum(r['existing_charge_cents'] for r in members) ==
                    row['existing_attributable_charge_cents'], 'PRIOR_DIFFERENCE_MISMATCH')
            zero_context = all(eid in set(map(str, notes_by_payment[b['payment_uuid']].get(
                'reconciliation_context', {}).get('zero_balance_legacy_enrollments', [])))
                and funded_total(b['recorded_funded_enrollment_id']) == cents(
                    enrollments[b['recorded_funded_enrollment_id']]['PAGAMENT']) for b in members)
            status = 'REVIEW_REQUIRED'
            recorded_transfer_context = None
            if row['legacy_payment_cents'] == 0 and funded_total(eid) == 0 and zero_context:
                status = 'EXPLAINED_CANCELLED_ORIGIN_AND_CURRENT_FUNDED_ENROLLMENT'
            elif row['legacy_payment_cents'] > 0 and funded_total(eid) == row['legacy_payment_cents']:
                status = 'EXPLAINED_ALL_EXISTING_INSTALLMENTS'
            elif len(members) == 1 and members[0]['evidence_kind'] == FEE:
                # A stored decision reference is not proof that a transfer was executed.
                q = notes_by_payment[members[0]['payment_uuid']]['reconciliation_context']
                retained, transferred = cents(q['confirmed_retained_management_fee']), cents(q['confirmed_transfer'])
                destination = enrollments.get(str(q['target_enrollment_id']))
                if (destination is not None and cents(q['documented_charge']) ==
                        members[0]['existing_charge_cents'] == retained + transferred
                        and retained == row['legacy_payment_cents']
                        and cents(destination['PAGAMENT']) == transferred
                        and q.get('transfer_ledger_not_created') is True):
                    status = 'EXPLAINED_RECORDED_TRANSFER_FEE_PENDING_DECISION_SOURCE_AND_LEDGER'
                    recorded_transfer_context = {
                        'recorded_decision_reference': q.get('user_decision'),
                        'recorded_decision_source_recovered': False,
                        'recorded_target_enrollment_id': str(q['target_enrollment_id']),
                        'recorded_transfer_cents': transferred, 'recorded_retained_fee_cents': retained,
                        'transfer_ledger_created': False, 'new_transfer_authorized': False}
            differences.append({'enrollment_id': eid, 'status': status,
                                'legacy_payment_cents': row['legacy_payment_cents'],
                                'previous_origin_charge_cents': row['existing_attributable_charge_cents'],
                                'recorded_funded_charge_cents': funded_total(eid),
                                'document_origin_allocation_ids': row['allocation_ids'],
                                'funded_allocation_ids': [b['allocation_id'] for b in by_enrollment[eid]],
                                'recorded_transfer_context': recorded_transfer_context,
                                'new_payment_authorized': False, 'application_allowed': False})
        elif row['status'] == 'LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT' and row['existing_invoice_origins']:
            require(funded_total(eid) == 0, 'PREVIOUS_MISSING_PAYMENT_HAS_EXPLICIT_PROVENANCE')
            group = str(enrollment['FACTURA_RELACIONADA'])
            kind = enrollment['TIPUS_INSC']
            if 'marco pagat' in (enrollment.get('FRACCIO') or '').lower():
                category = 'ADMINISTRATIVE_PAID_ANNOTATION_RECEIPT_UNPROVEN'
            elif kind in ('G', 'P'):
                category = 'GROUP_RECEIPT_REQUIRED' if kind == 'G' else 'PACK_RECEIPT_REQUIRED'
            else:
                category = 'INDIVIDUAL_RECEIPT_REQUIRED'
            docs = [originals[v] for origin in row['existing_invoice_origins'] for v in origin['legacy_invoice_ids']]
            require(docs and all(str(d['factura_relacionada']) == group for d in docs),
                    'MISSING_CASE_FAMILY_MISMATCH')
            result = {'enrollment_id': eid, 'legacy_invoice_group': group, 'category': category,
                      'legacy_payment_cents': row['legacy_payment_cents'],
                      'source_invoice_ids': sorted({d['id'] for d in docs}, key=int),
                      'source_payment_method_labels': sorted({d['forma_pagament'] for d in docs}),
                      'source_payment_date': enrollment.get('DATA PAG'),
                      'bank_payment_proven': False, 'new_payment_authorized': False,
                      'application_allowed': False}
            missing.append(result)
            groups[(category, group)].append(eid)
    categories = Counter(r['category'] for r in missing)
    summary = {'existing_payments_crosschecked': len(bindings),
               'missing_origins_with_explicit_recorded_enrollment': len(missing_origins),
               'difference_cases': len(differences),
               'difference_statuses': dict(Counter(r['status'] for r in differences)),
               'missing_payment_cases': len(missing), 'missing_payment_categories': dict(categories),
               'missing_payment_family_counts': dict(Counter(k[0] for k in groups)),
               'new_payment_payload_count': 0, 'sql_statement_count': 0,
               'database_connections_made': False, 'application_allowed': False,
               'target_freshness_verified': False, 'bank_receipts_revalidated': False,
               'global_migration_complete': False}
    family_cases = []
    for key, ids in sorted(groups.items()):
        source_docs = sorted(families[key[1]], key=lambda r: int(r['id']))
        family_cases.append({'category': key[0], 'legacy_invoice_group': key[1],
            'enrollment_ids': sorted(ids, key=int), 'new_payment_authorized': False,
            'invoice_totals_are_not_bank_receipts': True,
            'source_invoices': [{'legacy_invoice_id': d['id'], 'number': d.get('num'),
                'amount_cents': cents(d['import']), 'invoice_date': d.get('data'),
                'recorded_payment_date': d.get('data_pagament'),
                'recorded_payment_method': d['forma_pagament'], 'recorded_order': d['num_comanda']}
                for d in source_docs],
            'needed_evidence': ['original_receipt_identity_amount_date',
                                'payer_and_explicit_allocations', 'current_target_duplicate_check']})
    return summary, {'existing-payment-provenance': bindings,
                     'resolved-missing-origins': missing_origins,
                     'reconciled-differences': differences, 'remaining-receipt-cases': missing,
                     'remaining-receipt-families': family_cases}


def prepare(work_zip, gestio, sif_zip, output, *, work_sha256, gestio_sha256, sif_zip_sha256,
            include_fund_ledger=False):
    work_zip, gestio, sif_zip, output = map(private_path, (work_zip, gestio, sif_zip, output))
    require(not output.exists(), 'NEW_PRIVATE_OUTPUT_REQUIRED')
    manifest, work = read_work(work_zip, work_sha256)
    verify_pin(gestio, gestio_sha256)
    verify_pin(sif_zip, sif_zip_sha256)
    require(manifest['source_sha256']['gestio_source_sha256'] == gestio_sha256, 'WORK_GESTIO_PIN_DIFFERS')
    with zipfile.ZipFile(sif_zip) as archive:
        names = archive.namelist()
        require(len(names) == 1 and names[0].endswith('.sql'), 'SINGLE_SIF_SQL_REQUIRED')
        with archive.open(names[0]) as stream:
            require(hashlib.file_digest(stream, 'sha256').hexdigest() ==
                    manifest['source_sha256']['sif_source_sha256'], 'WORK_SIF_SQL_PIN_DIFFERS')
    legacy = read_dump(gestio, ('inscripcions', 'factures'))
    tables = ('factura', 'factura_linia', 'fact_rels', 'payment_transaction', 'payment_allocation')
    if include_fund_ledger:
        import resolve_uc011_fund_cases as fund_cases
        tables += fund_cases.TABLES
    sif = read_dump(sif_zip, tables)
    summary, groups = resolve(legacy, sif, work)
    if include_fund_ledger:
        funds, groups = fund_cases.reconcile(legacy, sif, groups)
        summary['existing_fund_ledger'] = funds
        summary['difference_statuses'] = dict(Counter(row['status'] for row in groups['reconciled-differences']))
    verify_pin(gestio, gestio_sha256)
    verify_pin(sif_zip, sif_zip_sha256)
    report = {'format': FORMAT, 'summary': summary, 'files': [],
              'source_sha256': {'work_zip': work_sha256, 'gestio': gestio_sha256, 'sif_zip': sif_zip_sha256},
              'implementation_sha256': digest(Path(__file__).read_bytes())}
    if include_fund_ledger:
        report['fund_implementation_sha256'] = digest(Path(fund_cases.__file__).read_bytes())
    private_io.directory(output)
    for name, rows in groups.items():
        raw = b''.join(encoded(row) for row in rows)
        filename = name + '.jsonl'
        private_io.write(output / filename, raw.decode('utf8'))
        report['files'].append({'file': filename, 'rows': len(rows), 'sha256': digest(raw)})
    private_io.write(output / 'payment-resolution-manifest.json', encoded(report).decode('utf8'))
    return report


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    for flag in ('work-zip', 'gestio', 'sif-zip', 'out-private'):
        parser.add_argument('--' + flag, type=Path, required=True)
    for flag in ('work-sha256', 'gestio-sha256', 'sif-zip-sha256'):
        parser.add_argument('--' + flag, required=True)
    parser.add_argument('--include-fund-ledger', action='store_true',
                        help='Also reconcile existing fund movements, provenance and paired audit offline.')
    args = parser.parse_args(argv)
    try:
        result = prepare(args.work_zip, args.gestio, args.sif_zip, args.out_private,
                         work_sha256=args.work_sha256, gestio_sha256=args.gestio_sha256,
                         sif_zip_sha256=args.sif_zip_sha256, include_fund_ledger=args.include_fund_ledger)
        print(json.dumps(result['summary'], sort_keys=True))
        return 0
    except Exception:
        print('UC011_PAYMENT_CASE_RESOLUTION_BLOCKED')
        return 2


if __name__ == '__main__':
    raise SystemExit(main())
