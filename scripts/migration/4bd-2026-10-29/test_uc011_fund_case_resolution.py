"""Historical fund consistency and negative admission boundaries, synthetic only."""
import copy
import json
import unittest

from prepare_uc011_payment_batches import Blocked
from resolve_uc011_fund_cases import FEE_CHECKED, FEE_PENDING, reconcile

P = '10000000-0000-4000-8000-000000000001'
I = '20000000-0000-4000-8000-000000000001'
M = ['30000000-0000-4000-8000-00000000000' + str(n) for n in (1, 2, 3)]


def fixture():
    legacy = {'inscripcions': [{'ID': '1'}, {'ID': '2'}]}
    sif = {'factura': [{'UUID_FACTURA': I, 'ESTAT_FACTURA': 'HISTORICAL'}],
        'factura_linia': [{'ID': '9', 'UUID_FACTURA': I}],
        'payment_transaction': [{'UUID_PAYMENT': P, 'IMPORT': '77.00',
            'TIPUS_MOVIMENT': 'CHARGE', 'ESTAT': 'CONFIRMED', 'SOURCE_CHANNEL': 'MIGRACIO'}],
        'payment_allocation': [{'ID': '5', 'UUID_PAYMENT': P, 'UUID_FACTURA': I, 'IMPORT_ASSIGNAT': '77.00'}],
        'enrollment_fund_movement': [], 'enrollment_fund_movement_provenance': [],
        'operational_event': [], 'sif_audit_event': []}
    for n, (kind, amount, origin, target, recorded) in enumerate([
        ('EXTERNAL_ALLOCATION', '77.00', None, '1', 'ROOT'),
        ('INTERNAL_TRANSFER', '58.00', '1', '2', 'TRANSFER'),
        ('NON_RETURN_EXIT', '19.00', '1', None, 'MANAGEMENT_FEE')]):
        sif['enrollment_fund_movement'].append(dict(ID=str(n + 1), UUID_MOVEMENT=M[n],
            IDEMPOTENCY_KEY='fund-' + str(n), MOVEMENT_TYPE=kind, IMPORT=amount,
            ID_INSC_ORIGEN=origin, ID_INSC_DESTI=target, CURRENCY='EUR',
            REVERSES_UUID_MOVEMENT=None, UUID_CREDIT=None,
            UUID_FACTURA=I if n == 0 else None, ID_FACTURA_LINIA='9' if n == 0 else None,
            UUID_PAYMENT=P if n == 0 else None))
        body = dict(uuid_movement=M[n], record_kind=recorded, source_enrollment_id=1,
            destination_enrollment_id=2, decision='DEC-DATA-HISTORICAL-CONFIRMED-TRANSFER-2026-10-15-01',
            new_bank_charge=False, free_credit_created=False, historical_execution_at=None,
            historical_execution_date_status='UNKNOWN_CONFIRMED_BY_OWNER',
            existing_receipt='77.00', internal_transfer='58.00', retained_management_fee='19.00')
        shared = dict(ID=str(n + 1), REASON_CODE='TEST_ONLY', CORRELATION_ID='synthetic',
                      BEFORE_HASH='a' * 64, AFTER_HASH='b' * 64)
        sif['operational_event'].append(dict(shared, OPERATION_TYPE='HISTORICAL_FUND_RECORDING',
            STATUS='RECORDED', UUID_PAYMENT=P, AFTER_SNAPSHOT_JSON=json.dumps(body)))
        sif['sif_audit_event'].append(dict(shared, ACTION='HISTORICAL_FUNDS_RECORDED',
            RESOURCE_TYPE='ENROLLMENT_FUND_MOVEMENT', RESOURCE_ID=M[n], RESULT='SUCCESS',
            CHANGESET_JSON=json.dumps(body)))
        if n:
            sif['enrollment_fund_movement_provenance'].append(dict(ID=str(n), UUID_MOVEMENT=M[n],
                UUID_SOURCE_MOVEMENT=M[0], IMPORT=amount, RELATION_TYPE='CONSUMES'))
    groups = {'existing-payment-provenance': [{'payment_uuid': P}], 'reconciled-differences': [
        dict(status=FEE_PENDING, enrollment_id='1', recorded_funded_charge_cents=7700, funded_allocation_ids=['5'],
            recorded_transfer_context=dict(recorded_target_enrollment_id='2',
                recorded_transfer_cents=5800, recorded_retained_fee_cents=1900,
                transfer_ledger_created=False))]}
    return legacy, sif, groups


class FundCaseResolutionTest(unittest.TestCase):
    def test_exact_existing_fee_ledger_closes_case_without_mutating_sources(self):
        data = fixture(); before = copy.deepcopy(data)
        summary, groups = reconcile(*data)
        self.assertEqual(data, before)
        self.assertEqual(summary['net_existing_enrollment_funds_cents'], 5800)
        self.assertEqual(summary['fee_cases_resolved_by_existing_ledger'], 1)
        self.assertEqual(groups['reconciled-differences'][0]['status'], FEE_CHECKED)
        self.assertIsNone(groups['reconciled-differences'][0]['existing_fund_ledger']['historical_execution_date'])
        self.assertFalse(summary['application_allowed'])
        self.assertEqual(summary['new_movement_payload_count'], 0)

    def test_missing_root_is_not_a_missing_bank_receipt_or_new_payment(self):
        l, s, g = fixture(); other = P[:-1] + '2'
        s['payment_transaction'].append(dict(s['payment_transaction'][0], UUID_PAYMENT=other))
        g['existing-payment-provenance'].append({'payment_uuid': other})
        summary, groups = reconcile(l, s, g)
        self.assertEqual(summary['existing_receipts_without_fund_roots'], 1)
        self.assertFalse(groups['missing-existing-fund-roots'][0]['missing_receipt'])
        self.assertFalse(groups['missing-existing-fund-roots'][0]['automatic_fund_root_authorized'])

    def reject(self, mutate, code):
        data = fixture(); mutate(*data)
        with self.assertRaisesRegex(Blocked, code): reconcile(*data)

    def test_missing_pair(self):
        self.reject(lambda l,s,g:s['sif_audit_event'].pop(), 'FUND_AUDIT_PAIR_INCOMPLETE')

    def test_duplicate_event(self):
        self.reject(lambda l,s,g:s['operational_event'].append(s['operational_event'][0]), 'FUND_EVENT_IDENTITY_OR_DUPLICATE')

    def test_divergent_audit_body(self):
        self.reject(lambda l,s,g:s['sif_audit_event'][0].update(CHANGESET_JSON='{}'), 'FUND_AUDIT_PAIR_DIFFERS')

    def test_divergent_audit_hash(self):
        self.reject(lambda l,s,g:s['sif_audit_event'][0].update(AFTER_HASH='c'*64), 'FUND_AUDIT_HASH_PAIR_DIFFERS')

    def test_unknown_type(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement'][1].update(MOVEMENT_TYPE='CREDIT_CREATE'), 'UNSUPPORTED_HISTORICAL_FUND_MOVEMENT')

    def test_orphan_enrollment(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement'][1].update(ID_INSC_DESTI='99'), 'FUND_ENROLLMENT_ORPHAN')

    def test_wrong_line(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement'][0].update(ID_FACTURA_LINIA='88'), 'FUND_LINE_IDENTITY_DIFFERS')

    def test_receipt_amount_differs(self):
        self.reject(lambda l,s,g:s['payment_transaction'][0].update(IMPORT='78.00'), 'FUND_ROOT_RECEIPT_DIFFERS')

    def test_invoice_allocation_differs(self):
        self.reject(lambda l,s,g:s['payment_allocation'][0].update(IMPORT_ASSIGNAT='76.00'), 'FUND_ROOT_INVOICE_ALLOCATION_DIFFERS')

    def test_inexact_money(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement'][0].update(IMPORT='77.001'), 'INVALID_EXACT_MONEY')

    def test_provenance_amount_differs(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement_provenance'][0].update(IMPORT='57.00'), 'FUND_CONSUMPTION_TOTAL_DIFFERS')

    def test_duplicate_provenance(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement_provenance'].append(dict(s['enrollment_fund_movement_provenance'][0],ID='3')), 'FUND_PROVENANCE_DUPLICATE_OR_TYPE')

    def test_provenance_orphan(self):
        self.reject(lambda l,s,g:s['enrollment_fund_movement_provenance'][0].update(UUID_SOURCE_MOVEMENT=P), 'FUND_PROVENANCE_ORPHAN_OR_SELF_REFERENCE')

    def test_fee_evidence_cannot_invent_an_execution_date(self):
        def change(l,s,g):
            body=json.loads(s['operational_event'][0]['AFTER_SNAPSHOT_JSON'])
            body['historical_execution_at']='2024-01-01'
            s['operational_event'][0]['AFTER_SNAPSHOT_JSON']=json.dumps(body)
            s['sif_audit_event'][0]['CHANGESET_JSON']=json.dumps(body)
        self.reject(change, 'FEE_CASE_PAIRED_EVIDENCE_DIFFERS')

    def test_fee_cannot_use_another_allocation_with_same_amount(self):
        self.reject(lambda l,s,g:g['reconciled-differences'][0].update(funded_allocation_ids=['6']),
                    'FEE_CASE_RECEIPT_OR_ROOT_PROVENANCE_DIFFERS')

    def test_circular_provenance_is_rejected(self):
        def change(l,s,g):
            g['reconciled-differences']=[]
            s['enrollment_fund_movement'][2].update(MOVEMENT_TYPE='INTERNAL_TRANSFER',
                ID_INSC_ORIGEN='2',ID_INSC_DESTI='1',IMPORT='58.00')
            s['enrollment_fund_movement_provenance'][0].update(UUID_SOURCE_MOVEMENT=M[2])
            s['enrollment_fund_movement_provenance'][1].update(UUID_SOURCE_MOVEMENT=M[1],IMPORT='58.00')
        self.reject(change, 'CYCLICAL_FUND_PROVENANCE')

    def test_consuming_more_than_source_cannot_be_hidden_by_other_income(self):
        def change(l,s,g):
            s['enrollment_fund_movement'][1]['IMPORT']='60.00'
            s['enrollment_fund_movement_provenance'][0]['IMPORT']='60.00'
        self.reject(change, 'FUND_SOURCE_OVERCONSUMED')


if __name__ == '__main__': unittest.main()
