"""Offline consistency of the existing historical fund ledger, never a writer.

The supported snapshot contains external allocations, transfers and retained
fees. Unknown movement types stop the analysis. Net enrollment funds are not
free student credit, a bank statement, or permission to create any movement.
"""
from collections import Counter, defaultdict
import copy
import re

from prepare_uc011_payment_batches import cents, positive_id, unique
from resolve_uc011_payment_cases import decode_json, require

TABLES = ('enrollment_fund_movement', 'enrollment_fund_movement_provenance',
          'operational_event', 'sif_audit_event')
TYPES = {'EXTERNAL_ALLOCATION', 'INTERNAL_TRANSFER', 'NON_RETURN_EXIT'}
EVENT_ACTIONS = {'HISTORICAL_FUND_ATTRIBUTION': 'HISTORICAL_FUND_ATTRIBUTED',
                 'HISTORICAL_FUND_RECORDING': 'HISTORICAL_FUNDS_RECORDED'}
FEE_PENDING = 'EXPLAINED_RECORDED_TRANSFER_FEE_PENDING_DECISION_SOURCE_AND_LEDGER'
FEE_CHECKED = 'EXPLAINED_EXISTING_TRANSFER_FEE_LEDGER_AND_PAIRED_AUDIT'


def reconcile(legacy, sif, payment_groups):
    """Check a closed, pinned snapshot; do not change inputs or grant admission."""
    require(all(table in sif for table in TABLES), 'FUND_SOURCE_TABLE_SET_REQUIRED')
    movements = unique(sif['enrollment_fund_movement'], 'UUID_MOVEMENT', 'uuid')
    unique(sif['enrollment_fund_movement'], 'ID', 'id')
    provenance = unique(sif['enrollment_fund_movement_provenance'], 'ID', 'id')
    enrollments = unique(legacy['inscripcions'], 'ID', 'id')
    invoices = unique(sif['factura'], 'UUID_FACTURA', 'uuid')
    lines = unique(sif['factura_linia'], 'ID', 'id')
    payments = unique(sif['payment_transaction'], 'UUID_PAYMENT', 'uuid')
    require(bool(movements) or not payments, 'EMPTY_OR_ABSENT_HISTORICAL_FUND_LEDGER')
    require(len({r['IDEMPOTENCY_KEY'] for r in movements.values()}) == len(movements)
            and all(r['IDEMPOTENCY_KEY'] for r in movements.values()), 'FUND_IDEMPOTENCY_COLLISION')
    roots, balances, by_origin = defaultdict(list), defaultdict(int), defaultdict(list)
    incoming, consumed, parents = defaultdict(int), defaultdict(int), defaultdict(list)
    events, audits = {}, {}
    for event in sif['operational_event']:
        if event['OPERATION_TYPE'] not in EVENT_ACTIONS:
            continue
        body = decode_json(event['AFTER_SNAPSHOT_JSON'])
        uuid = body.get('uuid_movement')
        require(uuid in movements and uuid not in events, 'FUND_EVENT_IDENTITY_OR_DUPLICATE')
        events[uuid] = (event, body)
    for audit in sif['sif_audit_event']:
        if audit['ACTION'] not in EVENT_ACTIONS.values():
            continue
        uuid = audit['RESOURCE_ID']
        require(uuid in movements and uuid not in audits, 'FUND_AUDIT_IDENTITY_OR_DUPLICATE')
        audits[uuid] = audit
    require(set(events) == set(audits) == set(movements), 'FUND_AUDIT_PAIR_INCOMPLETE')
    for uuid, row in movements.items():
        kind, amount = row['MOVEMENT_TYPE'], cents(row['IMPORT'])
        origin, target = row['ID_INSC_ORIGEN'], row['ID_INSC_DESTI']
        require(kind in TYPES and amount > 0 and row['CURRENCY'] == 'EUR'
                and row['REVERSES_UUID_MOVEMENT'] is None and row['UUID_CREDIT'] is None,
                'UNSUPPORTED_HISTORICAL_FUND_MOVEMENT')
        for enrollment in (origin, target):
            require(enrollment is None or positive_id(enrollment) in enrollments,
                    'FUND_ENROLLMENT_ORPHAN')
        event, body = events[uuid]
        audit = audits[uuid]
        require(event['STATUS'] == 'RECORDED' and audit['RESULT'] == 'SUCCESS'
                and audit['RESOURCE_TYPE'] == 'ENROLLMENT_FUND_MOVEMENT'
                and audit['ACTION'] == EVENT_ACTIONS[event['OPERATION_TYPE']]
                and event['REASON_CODE'] == audit['REASON_CODE']
                and event['CORRELATION_ID'] == audit['CORRELATION_ID']
                and body == decode_json(audit['CHANGESET_JSON']), 'FUND_AUDIT_PAIR_DIFFERS')
        for field in ('BEFORE_HASH', 'AFTER_HASH'):
            require(isinstance(event[field], str) and re.fullmatch('[a-f0-9]{64}', event[field])
                    and event[field] == audit[field], 'FUND_AUDIT_HASH_PAIR_DIFFERS')
        invoice = row['UUID_FACTURA']
        if invoice is not None:
            require(invoice in invoices and invoices[invoice]['ESTAT_FACTURA'] == 'HISTORICAL',
                    'FUND_INVOICE_ORPHAN_OR_NOT_HISTORICAL')
        if row['ID_FACTURA_LINIA'] is not None:
            line = lines.get(row['ID_FACTURA_LINIA'])
            require(line is not None and line['UUID_FACTURA'] == invoice, 'FUND_LINE_IDENTITY_DIFFERS')
        if kind == 'EXTERNAL_ALLOCATION':
            require(origin is None and target is not None and invoice is not None
                    and row['ID_FACTURA_LINIA'] is not None, 'FUND_ROOT_SCOPE_INVALID')
            payment = payments.get(row['UUID_PAYMENT'])
            require(payment is not None and payment['TIPUS_MOVIMENT'] == 'CHARGE'
                    and payment['ESTAT'] == 'CONFIRMED' and payment['SOURCE_CHANNEL'] == 'MIGRACIO'
                    and cents(payment['IMPORT']) == amount, 'FUND_ROOT_RECEIPT_DIFFERS')
            require(event['UUID_PAYMENT'] == row['UUID_PAYMENT'], 'FUND_ROOT_EVENT_RECEIPT_DIFFERS')
            roots[row['UUID_PAYMENT']].append(row)
            balances[target] += amount
        else:
            require(origin is not None and row['UUID_PAYMENT'] is None, 'FUND_EXIT_SCOPE_INVALID')
            require((kind == 'INTERNAL_TRANSFER' and target is not None and target != origin)
                    or (kind == 'NON_RETURN_EXIT' and target is None), 'FUND_EXIT_DESTINATION_INVALID')
            balances[origin] -= amount
            by_origin[origin].append(row)
            if target is not None:
                balances[target] += amount
    require(all(len(rows) == 1 for rows in roots.values()), 'MULTIPLE_FUND_ROOTS_FOR_RECEIPT')
    allocation_totals = defaultdict(int)
    for row in sif['payment_allocation']:
        allocation_totals[(row['UUID_PAYMENT'], row['UUID_FACTURA'])] += cents(row['IMPORT_ASSIGNAT'])
    for payment, rows in roots.items():
        row = rows[0]
        require(allocation_totals[(payment, row['UUID_FACTURA'])] == cents(row['IMPORT']),
                'FUND_ROOT_INVOICE_ALLOCATION_DIFFERS')
    edge_keys = set()
    for edge in provenance.values():
        consumer, source = edge['UUID_MOVEMENT'], edge['UUID_SOURCE_MOVEMENT']
        require(consumer in movements and source in movements and consumer != source,
                'FUND_PROVENANCE_ORPHAN_OR_SELF_REFERENCE')
        identity = (consumer, source)
        require(identity not in edge_keys and edge['RELATION_TYPE'] == 'CONSUMES',
                'FUND_PROVENANCE_DUPLICATE_OR_TYPE')
        edge_keys.add(identity)
        child, parent = movements[consumer], movements[source]
        amount = cents(edge['IMPORT'])
        require(amount > 0 and child['MOVEMENT_TYPE'] != 'EXTERNAL_ALLOCATION'
                and parent['MOVEMENT_TYPE'] in {'EXTERNAL_ALLOCATION', 'INTERNAL_TRANSFER'}
                and parent['ID_INSC_DESTI'] == child['ID_INSC_ORIGEN'], 'FUND_PROVENANCE_SCOPE_DIFFERS')
        incoming[consumer] += amount
        consumed[source] += amount
        parents[consumer].append(source)
    # Iterative topological traversal rejects circular funding without recursion limits.
    indegree = {u: len(parents[u]) for u in movements}
    children = defaultdict(list)
    for child, sources in parents.items():
        for source in sources:
            children[source].append(child)
    queue = [u for u, n in indegree.items() if n == 0]
    visited = 0
    while queue:
        source = queue.pop()
        visited += 1
        for child in children[source]:
            indegree[child] -= 1
            if indegree[child] == 0:
                queue.append(child)
    require(visited == len(movements), 'CYCLICAL_FUND_PROVENANCE')
    for uuid, row in movements.items():
        amount = cents(row['IMPORT'])
        require(incoming[uuid] == (0 if row['MOVEMENT_TYPE'] == 'EXTERNAL_ALLOCATION' else amount),
                'FUND_CONSUMPTION_TOTAL_DIFFERS')
        require(consumed[uuid] <= amount, 'FUND_SOURCE_OVERCONSUMED')
    require(all(value >= 0 for value in balances.values()), 'NEGATIVE_ENROLLMENT_FUNDS')
    groups = copy.deepcopy(payment_groups)
    bindings = {row['payment_uuid']: row for row in groups['existing-payment-provenance']}
    require(set(bindings) == set(payments), 'FUND_PAYMENT_RECONCILIATION_SCOPE_DIFFERS')
    gaps = [dict(bindings[u], status='EXISTING_RECEIPT_WITHOUT_FUND_ROOT',
                 missing_receipt=False, new_payment_authorized=False,
                 automatic_fund_root_authorized=False) for u in sorted(set(payments) - set(roots))]
    checked_fee_cases = 0
    for case in groups['reconciled-differences']:
        if case['status'] != FEE_PENDING:
            continue
        origin = case['enrollment_id']
        context = case['recorded_transfer_context']
        target = context['recorded_target_enrollment_id']
        matches = [rows[0] for rows in roots.values() if rows[0]['ID_INSC_DESTI'] == origin]
        exits = by_origin[origin]
        require(len(matches) == 1 and len(exits) == 2, 'FEE_CASE_EXACT_LEDGER_SCOPE_REQUIRED')
        root = matches[0]
        transfer = [r for r in exits if r['MOVEMENT_TYPE'] == 'INTERNAL_TRANSFER' and r['ID_INSC_DESTI'] == target]
        fee = [r for r in exits if r['MOVEMENT_TYPE'] == 'NON_RETURN_EXIT']
        require(len(transfer) == len(fee) == 1, 'FEE_CASE_MOVEMENT_TYPES_DIFFER')
        transfer, fee = transfer[0], fee[0]
        selected_allocations = [r for r in sif['payment_allocation']
                                if r['ID'] in case['funded_allocation_ids']]
        require(len(selected_allocations) == 1
                and selected_allocations[0]['UUID_PAYMENT'] == root['UUID_PAYMENT']
                and selected_allocations[0]['UUID_FACTURA'] == root['UUID_FACTURA']
                and parents[transfer['UUID_MOVEMENT']] == [root['UUID_MOVEMENT']]
                and parents[fee['UUID_MOVEMENT']] == [root['UUID_MOVEMENT']],
                'FEE_CASE_RECEIPT_OR_ROOT_PROVENANCE_DIFFERS')
        require(cents(root['IMPORT']) == case['recorded_funded_charge_cents']
                and cents(transfer['IMPORT']) == context['recorded_transfer_cents']
                and cents(fee['IMPORT']) == context['recorded_retained_fee_cents']
                and cents(root['IMPORT']) == cents(transfer['IMPORT']) + cents(fee['IMPORT']),
                'FEE_CASE_AMOUNTS_DIFFER')
        for row, kind in ((root, 'ROOT'), (transfer, 'TRANSFER'), (fee, 'MANAGEMENT_FEE')):
            body = events[row['UUID_MOVEMENT']][1]
            require(body.get('record_kind') == kind and str(body.get('source_enrollment_id')) == origin
                    and str(body.get('destination_enrollment_id')) == target
                    and body.get('decision') == 'DEC-DATA-HISTORICAL-CONFIRMED-TRANSFER-2026-10-15-01'
                    and body.get('new_bank_charge') is False and body.get('free_credit_created') is False
                    and body.get('historical_execution_at') is None
                    and body.get('historical_execution_date_status') == 'UNKNOWN_CONFIRMED_BY_OWNER'
                    and cents(body['existing_receipt']) == cents(root['IMPORT'])
                    and cents(body['internal_transfer']) == cents(transfer['IMPORT'])
                    and cents(body['retained_management_fee']) == cents(fee['IMPORT']),
                    'FEE_CASE_PAIRED_EVIDENCE_DIFFERS')
        case['previous_status'] = case['status']
        case['status'] = FEE_CHECKED
        case['earlier_payment_note_context'] = case.pop('recorded_transfer_context')
        case['existing_fund_ledger'] = {'movement_uuids': [r['UUID_MOVEMENT'] for r in (root, transfer, fee)],
            'paired_audit_verified_in_pinned_snapshot': True, 'historical_execution_date': None,
            'recorded_decision_evidence_recovered': True, 'canonical_decision_document_recovered': False,
            'existing_transfer_ledger_present': True, 'current_hosting_verified': False,
            'new_movement_created': False}
        checked_fee_cases += 1
    groups['existing-fund-balances'] = [dict(enrollment_id=id, net_existing_fund_cents=value,
        free_credit_inferred=False, new_balance_authorized=False) for id, value in sorted(balances.items(), key=lambda x: int(x[0]))]
    groups['missing-existing-fund-roots'] = gaps
    groups['existing-fund-ledger-bindings'] = [dict(movement_uuid=u, movement_type=r['MOVEMENT_TYPE'],
        amount_cents=cents(r['IMPORT']), source_movement_uuids=sorted(parents[u]),
        operational_event_id=events[u][0]['ID'], audit_event_id=audits[u]['ID']) for u, r in movements.items()]
    return {'existing_fund_movements_checked': len(movements),
        'existing_fund_provenance_edges_checked': len(provenance),
        'movement_types': dict(Counter(r['MOVEMENT_TYPE'] for r in movements.values())),
        'existing_receipts_with_fund_roots': len(roots), 'existing_receipts_without_fund_roots': len(gaps),
        'funded_enrollments': len(balances), 'net_existing_enrollment_funds_cents': sum(balances.values()),
        'fee_cases_resolved_by_existing_ledger': checked_fee_cases,
        'audit_payload_pairs_verified': True, 'all_audit_payload_semantics_revalidated': False,
        'current_target_verified': False, 'new_balance_payload_count': 0,
        'new_movement_payload_count': 0, 'application_allowed': False}, groups
