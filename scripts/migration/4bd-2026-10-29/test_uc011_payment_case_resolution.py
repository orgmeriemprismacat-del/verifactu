"""Synthetic regressions for historical document origins versus funded enrolments."""
import copy
import json
import unittest
from decimal import Decimal

from resolve_uc011_payment_cases import Blocked, FAMILY, FEE, resolve

P = '10000000-0000-4000-8000-000000000001'
I = '20000000-0000-4000-8000-000000000001'


def fixture(origin='1', funded='1', amount='80.00'):
    enrollments = [dict(ID='1', IDPAG='11', FACTURA_RELACIONADA='7', PAGAMENT=amount,
                        DATA_BAIXA=None, FRACCIO=None, TIPUS_INSC='I', **{'DATA PAG': '2024-01-01'})]
    original = dict(id='9', factura_relacionada='7', tipus='A', num_comanda='1234567890',
                    **{'import': amount, 'forma_pagament': 'tpv'})
    note = dict(evidence_kind='LEGACY_AUTHORIZED_TPV_EMAIL_AND_INVOICE_AND_BALANCE',
                enrollment_id=int(funded), legacy_invoice_id=9, new_bank_charge=False,
                gmail_message_ids=['abc123'], email_body_sha256=['a' * 64])
    if funded != '1':
        enrollments[0].update(PAGAMENT='0.00', DATA_BAIXA='2024-01-02')
        enrollments.append(dict(enrollments[0], ID=funded, PAGAMENT=amount, DATA_BAIXA=None))
        note.update(evidence_kind=FAMILY, reconciliation_context={
            'group': '7', 'group_invoice_ids': ['9'], 'group_total': amount,
            'current_funded_enrollment': funded, 'historical_enrollments_preserved': True,
            'zero_balance_legacy_enrollments': ['1']})
    legacy = {'inscripcions': enrollments, 'factures': [original]}
    payment = dict(UUID_PAYMENT=P, IDEMPOTENCY_KEY='HISTORIC_TPV|DS_ORDER:1234567890',
                   DS_ORDER='1234567890', IMPORT=amount, IDPAG='11', TIPUS_MOVIMENT='CHARGE',
                   ESTAT='CONFIRMED', METODE='REDSYS', SOURCE_CHANNEL='MIGRACIO', NOTES=json.dumps(note))
    relations = [dict(UUID_FACTURA=I, SOURCE_TYPE='HISTORIC_WEB_FACTURES', SOURCE_ID='9', RELATION_TYPE='HISTORIC_LINK')]
    if origin:
        relations.append(dict(UUID_FACTURA=I, SOURCE_TYPE='INSCRIPCIO', SOURCE_ID=origin, RELATION_TYPE='ORIGIN'))
    sif = {'payment_transaction': [payment], 'payment_allocation': [
        dict(ID='5', UUID_PAYMENT=P, UUID_FACTURA=I, IMPORT_ASSIGNAT=amount, TIPUS_ASSIGNACIO='INVOICE_PAYMENT')],
        'factura': [dict(UUID_FACTURA=I, TOTAL=amount, ESTAT_FACTURA='HISTORICAL')],
        'factura_linia': [dict(UUID_FACTURA=I, TOTAL=amount, SOURCE_TYPE='HISTORIC_WEB_FACTURES', SOURCE_ID='9')],
        'fact_rels': relations}
    money = int(Decimal(amount) * 100)
    work = {'payments': [dict(payment_uuid=P, amount_cents=money)],
            'allocations': [dict(allocation_id='5', payment_uuid=P, invoice_uuid=I, amount_cents=money,
                                enrollment_candidates=[origin] if origin else [])],
            'enrollment-review': []}
    return legacy, sif, work


def difference(work, paid=0):
    work['enrollment-review'].append(dict(enrollment_id='1', legacy_payment_cents=paid,
        existing_attributable_charge_cents=8000, allocation_ids=['5'],
        status='LEGACY_AMOUNT_DIFFERS_FROM_EXISTING'))


class PaymentCaseResolutionTest(unittest.TestCase):
    def test_installments_with_distinct_document_origins_sum_once(self):
        legacy, sif, work = fixture(funded='2', amount='40.00')
        legacy['inscripcions'][1]['PAGAMENT'] = '80.00'
        legacy['factures'].append(dict(legacy['factures'][0], id='10', num_comanda='1234567891'))
        p2, i2 = P[:-1] + '2', I[:-1] + '2'
        note = json.loads(sif['payment_transaction'][0]['NOTES'])
        note['reconciliation_context'].update(group_invoice_ids=['9', '10'], group_total='80.00')
        sif['payment_transaction'][0]['NOTES'] = json.dumps(note)
        note2 = dict(note, legacy_invoice_id=10)
        sif['payment_transaction'].append(dict(sif['payment_transaction'][0], UUID_PAYMENT=p2,
            DS_ORDER='1234567891', IDEMPOTENCY_KEY='HISTORIC_TPV|DS_ORDER:1234567891', NOTES=json.dumps(note2)))
        sif['payment_allocation'].append(dict(sif['payment_allocation'][0], ID='6', UUID_PAYMENT=p2, UUID_FACTURA=i2))
        sif['factura'].append(dict(sif['factura'][0], UUID_FACTURA=i2))
        sif['factura_linia'].append(dict(sif['factura_linia'][0], UUID_FACTURA=i2, SOURCE_ID='10'))
        sif['fact_rels'].extend([dict(sif['fact_rels'][0], UUID_FACTURA=i2, SOURCE_ID='10'),
                                dict(sif['fact_rels'][1], UUID_FACTURA=i2, SOURCE_ID='2')])
        work['payments'].append(dict(payment_uuid=p2, amount_cents=4000))
        work['allocations'].append(dict(work['allocations'][0], allocation_id='6', payment_uuid=p2,
                                        invoice_uuid=i2, enrollment_candidates=['2']))
        work['enrollment-review'] = [dict(enrollment_id='2', legacy_payment_cents=8000,
            existing_attributable_charge_cents=4000, allocation_ids=['6'], status='LEGACY_AMOUNT_DIFFERS_FROM_EXISTING')]
        summary, groups = resolve(legacy, sif, work)
        result = groups['reconciled-differences'][0]
        self.assertEqual(result['status'], 'EXPLAINED_ALL_EXISTING_INSTALLMENTS')
        self.assertEqual(result['recorded_funded_charge_cents'], 8000)
        self.assertEqual(set(result['funded_allocation_ids']), {'5', '6'})
        self.assertEqual(summary['existing_payments_crosschecked'], 2)

    def test_recovers_missing_origin_from_explicit_provenance(self):
        data = fixture(origin=None)
        before = copy.deepcopy(data)
        summary, groups = resolve(*data)
        self.assertEqual(summary['missing_origins_with_explicit_recorded_enrollment'], 1)
        self.assertEqual(groups['resolved-missing-origins'][0]['recorded_funded_enrollment_id'], '1')
        self.assertFalse(summary['application_allowed'])
        self.assertEqual(data, before)

    def test_cancelled_origin_is_not_a_missing_refund(self):
        data = fixture(funded='2')
        difference(data[2])
        summary, groups = resolve(*data)
        self.assertEqual(groups['reconciled-differences'][0]['status'],
                         'EXPLAINED_CANCELLED_ORIGIN_AND_CURRENT_FUNDED_ENROLLMENT')
        self.assertEqual(summary['new_payment_payload_count'], 0)

    def test_keeps_unfunded_current_total_in_review(self):
        data = fixture(funded='2')
        data[0]['inscripcions'][1]['PAGAMENT'] = '90.00'
        difference(data[2])
        _, groups = resolve(*data)
        self.assertEqual(groups['reconciled-differences'][0]['status'], 'REVIEW_REQUIRED')

    def test_idpag_alone_does_not_resolve_wrong_note_identity(self):
        data = fixture()
        n = json.loads(data[1]['payment_transaction'][0]['NOTES'])
        n['enrollment_id'] = 99
        data[1]['payment_transaction'][0]['NOTES'] = json.dumps(n)
        with self.assertRaisesRegex(Blocked, 'NOTE_IDENTITY_NOT_FOUND'):
            resolve(*data)

    def test_foreign_family_rejected(self):
        data = fixture()
        data[0]['inscripcions'][0]['FACTURA_RELACIONADA'] = '8'
        with self.assertRaisesRegex(Blocked, 'EXPLICIT_ENROLLMENT_CROSSCHECK_FAILED'):
            resolve(*data)

    def test_partial_family_context_rejected(self):
        data = fixture(funded='2')
        data[0]['factures'].append(dict(data[0]['factures'][0], id='10'))
        with self.assertRaisesRegex(Blocked, 'COMPLETE_FAMILY_MISMATCH'):
            resolve(*data)

    def test_current_funding_claim_requires_complete_context(self):
        data = fixture(funded='2')
        n = json.loads(data[1]['payment_transaction'][0]['NOTES'])
        n.pop('reconciliation_context')
        data[1]['payment_transaction'][0]['NOTES'] = json.dumps(n)
        with self.assertRaisesRegex(Blocked, 'CURRENT_FUNDING_CONTEXT_REQUIRED'):
            resolve(*data)

    def test_zero_row_must_be_cancelled(self):
        data = fixture(funded='2')
        data[0]['inscripcions'][0]['DATA_BAIXA'] = None
        with self.assertRaisesRegex(Blocked, 'CANCELLED_ENROLLMENT_CONTEXT_MISMATCH'):
            resolve(*data)

    def test_unexplained_document_origin_conflict_rejected(self):
        data = fixture(origin='3')
        with self.assertRaisesRegex(Blocked, 'UNEXPLAINED_ORIGIN_CONFLICT'):
            resolve(*data)

    def test_original_invoice_order_must_match(self):
        data = fixture()
        data[0]['factures'][0]['num_comanda'] = '999'
        with self.assertRaisesRegex(Blocked, 'PAYMENT_ORDER_MISMATCH_OR_DUPLICATE'):
            resolve(*data)

    def test_amount_disagreement_does_not_generate_difference_payment(self):
        data = fixture()
        data[1]['payment_allocation'][0]['IMPORT_ASSIGNAT'] = '79.00'
        with self.assertRaisesRegex(Blocked, 'SIF_ALLOCATION_MISMATCH'):
            resolve(*data)

    def test_refund_and_nonconfirmed_payment_are_not_counted_as_charges(self):
        for field, value in [('TIPUS_MOVIMENT', 'REFUND'), ('ESTAT', 'PENDING')]:
            with self.subTest(field=field):
                data = fixture()
                data[1]['payment_transaction'][0][field] = value
                with self.assertRaisesRegex(Blocked, 'UNSUPPORTED_EXISTING_PAYMENT'):
                    resolve(*data)

    def test_duplicate_note_keys_rejected(self):
        data = fixture()
        data[1]['payment_transaction'][0]['NOTES'] = '{"enrollment_id":1,"enrollment_id":2}'
        with self.assertRaisesRegex(Blocked, 'DUPLICATE_JSON_KEY'):
            resolve(*data)

    def test_missing_receipt_references_rejected(self):
        data = fixture()
        n = json.loads(data[1]['payment_transaction'][0]['NOTES'])
        n['email_body_sha256'] = []
        data[1]['payment_transaction'][0]['NOTES'] = json.dumps(n)
        with self.assertRaisesRegex(Blocked, 'MIGRATION_RECEIPT_REFERENCE_MISSING'):
            resolve(*data)

    def test_stale_work_allocation_rejected(self):
        data = fixture()
        data[2]['allocations'][0]['amount_cents'] = 7999
        with self.assertRaisesRegex(Blocked, 'WORK_ROW_DIFFERS_FROM_SNAPSHOT'):
            resolve(*data)

    def test_fee_note_does_not_create_transfer_or_claim_original_decision_verified(self):
        data = fixture(amount='80.00')
        old = data[0]['inscripcions'][0]
        old['PAGAMENT'] = '20.00'
        data[0]['inscripcions'].append(dict(old, ID='2', PAGAMENT='60.00', FACTURA_RELACIONADA=None))
        n = json.loads(data[1]['payment_transaction'][0]['NOTES'])
        n.update(evidence_kind=FEE, reconciliation_context=dict(confirmed_retained_management_fee='20.00',
            confirmed_transfer='60.00', documented_charge='80.00', target_enrollment_id='2',
            transfer_ledger_not_created=True, user_decision='UNRECOVERED_REFERENCE'))
        data[1]['payment_transaction'][0]['NOTES'] = json.dumps(n)
        difference(data[2], 2000)
        summary, groups = resolve(*data)
        self.assertEqual(groups['reconciled-differences'][0]['status'],
                         'EXPLAINED_RECORDED_TRANSFER_FEE_PENDING_DECISION_SOURCE_AND_LEDGER')
        self.assertFalse(groups['reconciled-differences'][0]['new_payment_authorized'])
        self.assertEqual(summary['sql_statement_count'], 0)

    def test_admin_annotation_is_not_bank_evidence_and_shared_rows_are_grouped(self):
        for label, kind, expected in [('marco pagat per certificat', 'G', 'ADMINISTRATIVE_PAID_ANNOTATION_RECEIPT_UNPROVEN'),
                                       ('', 'G', 'GROUP_RECEIPT_REQUIRED'), ('', 'P', 'PACK_RECEIPT_REQUIRED'),
                                       ('', 'I', 'INDIVIDUAL_RECEIPT_REQUIRED')]:
            with self.subTest(expected=expected):
                data = fixture()
                data[0]['inscripcions'].append(dict(data[0]['inscripcions'][0], ID='2', FRACCIO=label, TIPUS_INSC=kind))
                data[2]['enrollment-review'] = [dict(enrollment_id='2', legacy_payment_cents=8000,
                    status='LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT',
                    existing_invoice_origins=[{'legacy_invoice_ids': ['9']}])]
                summary, groups = resolve(*data)
                self.assertEqual(groups['remaining-receipt-cases'][0]['category'], expected)
                self.assertFalse(groups['remaining-receipt-cases'][0]['bank_payment_proven'])
                self.assertEqual(summary['missing_payment_family_counts'], {expected: 1})


if __name__ == '__main__':
    unittest.main()
