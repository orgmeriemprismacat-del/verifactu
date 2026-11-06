import copy
import csv
import hashlib
import io
import json
from pathlib import Path
import tempfile
import unittest

import prepare_uc011_payment_batches as tool

P = '11111111-1111-1111-1111-111111111111'
I = '22222222-2222-2222-2222-222222222222'
P2 = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa'


def fixture():
    contract = json.loads((tool.HERE / 'uc011_student_history_handoff_contract.json').read_text())
    def row(name, **values):
        return dict.fromkeys(contract['projections'][name]['columns'], '') | values
    return {
        'inscriptions': [row('inscriptions', ID='1', DNI='PRIVATE_TEST_ONLY', PAGAMENT='10.00', IDPAG='7')],
        'invoices': [row('invoices', UUID_FACTURA=I, TOTAL='10.00')],
        'relations': [row('relations', UUID_FACTURA=I, SOURCE_TYPE='INSCRIPCIO', SOURCE_ID='1', RELATION_TYPE='ORIGIN')],
        'payments': [row('payments', UUID_PAYMENT=P, TIPUS_MOVIMENT='CHARGE', ESTAT='CONFIRMED', SOURCE_CHANNEL='MIGRACIO', IMPORT='10.00')],
        'allocations': [row('allocations', ID='1', UUID_PAYMENT=P, UUID_FACTURA=I, IMPORT_ASSIGNAT='10.00', TIPUS_ASSIGNACIO='INVOICE_PAYMENT')]}


def handoff(root, data):
    root.mkdir()
    hashes = {}
    contract = json.loads((tool.HERE / 'uc011_student_history_handoff_contract.json').read_text())
    for name in tool.NAMES:
        buf = io.StringIO(newline='')
        writer = csv.DictWriter(buf, fieldnames=contract['projections'][name]['columns'])
        writer.writeheader()
        writer.writerows(data[name])
        raw = buf.getvalue().encode()
        (root / (name + '.csv')).write_bytes(raw)
        hashes[name] = tool.digest(raw)
    raw = tool.encoded({'contract': 'UC011-HISTORY-EXPORTS-V1', 'gestio_source_sha256': 'a'*64,
                        'sif_source_sha256': 'b'*64, 'sha256': hashes})
    (root / 'source-manifest.json').write_bytes(raw)
    return tool.digest(raw)


class PaymentBatchTests(unittest.TestCase):
    def test_exact_match_preserves_and_never_authorizes_new_payment(self):
        summary, groups = tool.reconcile(fixture())
        self.assertEqual(summary['enrollment_status_counts'], {'LEGACY_AMOUNT_MATCHES_EXISTING': 1})
        self.assertEqual(summary['new_payment_payload_count'], 0)
        self.assertFalse(summary['application_allowed'])
        self.assertFalse(groups['payments'][0]['bank_payment_proven'])
        self.assertNotIn('PRIVATE_TEST_ONLY', json.dumps(groups))

    def test_indicators_without_payment_do_not_become_transaction(self):
        data = fixture(); data['payments'] = []; data['allocations'] = []
        summary, groups = tool.reconcile(data)
        row = groups['enrollment-review'][0]
        self.assertEqual(row['status'], 'LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT')
        self.assertIsNone(row['missing_transaction_count'])
        self.assertIsNone(row['proposed_payment_amount_cents'])

    def test_shared_idpag_never_copies_payment(self):
        data = fixture(); data['inscriptions'].append(data['inscriptions'][0] | {'ID': '2'})
        summary, groups = tool.reconcile(data)
        self.assertEqual(summary['enrollment_status_counts']['LEGACY_AMOUNT_MATCHES_EXISTING'], 1)
        self.assertEqual(summary['enrollment_status_counts']['LEGACY_AMOUNT_WITHOUT_ATTRIBUTABLE_PAYMENT'], 1)

    def test_missing_movement_keeps_exact_invoice_origin_for_next_lot(self):
        data = fixture(); data['payments'] = []; data['allocations'] = []
        data['relations'].append(data['relations'][0] | {'SOURCE_TYPE': 'HISTORIC_WEB_FACTURES', 'SOURCE_ID': '900', 'RELATION_TYPE': 'HISTORIC_LINK'})
        summary, groups = tool.reconcile(data)
        origin = groups['enrollment-review'][0]['existing_invoice_origins'][0]
        self.assertEqual(origin['invoice_uuid'], I)
        self.assertEqual(origin['legacy_invoice_ids'], ['900'])
        self.assertFalse(groups['enrollment-review'][0]['new_payment_authorized'])

    def test_shared_invoice_is_not_distributed(self):
        data = fixture(); data['inscriptions'].append(data['inscriptions'][0] | {'ID': '2'})
        data['relations'].append(data['relations'][0] | {'SOURCE_ID': '2'})
        summary, groups = tool.reconcile(data)
        self.assertEqual(summary['allocations_with_review'], 1)
        self.assertTrue(all(r['existing_attributable_charge_cents'] == 0 for r in groups['enrollment-review']))

    def test_absent_origin_is_not_inferred_from_invoice_group(self):
        data = fixture(); data['relations'][0]['SOURCE_TYPE'] = 'HISTORIC_WEB_FACTURES'
        summary, groups = tool.reconcile(data)
        self.assertEqual(summary['allocation_review_codes']['NO_EXPLICIT_INSCRIPTION_ORIGIN'], 1)

    def test_overallocation_does_not_make_partial_match(self):
        data = fixture(); data['allocations'][0]['IMPORT_ASSIGNAT'] = '11.00'
        summary, groups = tool.reconcile(data)
        self.assertEqual(summary['payment_review_codes']['ALLOCATION_TOTAL_DIFFERS_FROM_PAYMENT'], 1)
        self.assertEqual(groups['enrollment-review'][0]['existing_attributable_charge_cents'], 0)

    def test_orphan_allocation_retained_for_review(self):
        data = fixture(); data['payments'] = []
        summary, groups = tool.reconcile(data)
        self.assertEqual(len(groups['allocations']), 1)
        self.assertIn('PAYMENT_NOT_FOUND', groups['allocations'][0]['review_codes'])

    def test_duplicate_canonical_allocation_id_is_blocked(self):
        data = fixture(); data['allocations'].append(data['allocations'][0] | {'ID': '0001'})
        with self.assertRaisesRegex(tool.Blocked, 'DUPLICATE'): tool.reconcile(data)

    def test_case_variant_payment_identity_is_blocked(self):
        data = fixture(); data['payments'][0]['UUID_PAYMENT'] = P2
        data['payments'].append(data['payments'][0] | {'UUID_PAYMENT': P2.upper()})
        with self.assertRaisesRegex(tool.Blocked, 'DUPLICATE'): tool.reconcile(data)

    def test_duplicate_origin_is_not_silently_collapsed(self):
        data = fixture(); data['relations'].append(copy.deepcopy(data['relations'][0]))
        summary, groups = tool.reconcile(data)
        self.assertEqual(summary['relation_review_codes']['DUPLICATE_INSCRIPTION_ORIGIN'], 1)
        self.assertEqual(groups['enrollment-review'][0]['existing_attributable_charge_cents'], 0)

    def test_two_payments_sum_once(self):
        data = fixture(); data['payments'][0]['IMPORT'] = '4.00'; data['allocations'][0]['IMPORT_ASSIGNAT'] = '4.00'
        data['payments'].append(data['payments'][0] | {'UUID_PAYMENT': P2, 'IMPORT': '6.00'})
        data['allocations'].append(data['allocations'][0] | {'ID': '2', 'UUID_PAYMENT': P2, 'IMPORT_ASSIGNAT': '6.00'})
        summary, groups = tool.reconcile(data)
        self.assertEqual(groups['enrollment-review'][0]['existing_attributable_charge_cents'], 1000)

    def test_refund_prevents_false_charge_match(self):
        data = fixture()
        data['payments'].append(data['payments'][0] | {'UUID_PAYMENT': P2, 'TIPUS_MOVIMENT': 'REFUND'})
        data['allocations'].append(data['allocations'][0] | {'ID': '2', 'UUID_PAYMENT': P2})
        summary, groups = tool.reconcile(data)
        self.assertEqual(groups['enrollment-review'][0]['status'], 'EXISTING_MOVEMENT_OR_ATTRIBUTION_REQUIRES_REVIEW')

    def test_exact_money_and_fractional_cents(self):
        self.assertEqual(tool.cents('9999999999.99'), 999999999999)
        self.assertEqual(tool.cents('-0.01'), -1)
        for value in ['1.001', 'NaN', '1e2', '10000000000.00', ' 1', '']:
            with self.subTest(value=value), self.assertRaises(tool.Blocked): tool.cents(value)

    def test_null_and_zero_remain_distinct(self):
        data = fixture(); data['payments'] = []; data['allocations'] = []
        data['inscriptions'][0].update(PAGAMENT='', DATA_PAG='2026-01-01')
        summary, groups = tool.reconcile(data)
        self.assertIsNone(groups['enrollment-review'][0]['legacy_payment_cents'])
        self.assertEqual(groups['enrollment-review'][0]['status'], 'LEGACY_DATE_WITHOUT_ATTRIBUTABLE_PAYMENT')

    def test_preparation_hashes_privacy_replay_and_no_overwrite(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp); pin = handoff(root/'input', fixture())
            a = tool.prepare(root/'input', root/'a', expected_manifest_sha256=pin, batch_size=1)
            b = tool.prepare(root/'input', root/'b', expected_manifest_sha256=pin, batch_size=1)
            self.assertEqual(a, b)
            for batch in a['batches']:
                p = root/'a'/batch['file']
                self.assertEqual(tool.digest(p.read_bytes()), batch['sha256'])
                self.assertEqual(p.stat().st_mode & 0o777, 0o600)
                self.assertNotIn('PRIVATE_TEST_ONLY', p.read_text())
            with self.assertRaises(tool.Blocked):
                tool.prepare(root/'input', root/'a', expected_manifest_sha256=pin)

    def test_tampered_input_never_publishes_manifest(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp); pin = handoff(root/'input', fixture())
            (root/'input'/'payments.csv').write_text('tampered')
            with self.assertRaisesRegex(tool.Blocked, 'CSV_HASH'):
                tool.prepare(root/'input', root/'output', expected_manifest_sha256=pin)
            self.assertFalse((root/'output').exists())

    def test_wrong_external_pin_and_symlink_blocked(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp); pin = handoff(root/'input', fixture())
            with self.assertRaisesRegex(tool.Blocked, 'MANIFEST_HASH'):
                tool.prepare(root/'input', root/'output', expected_manifest_sha256='0'*64)
            (root/'link').symlink_to(root/'input', target_is_directory=True)
            with self.assertRaisesRegex(tool.Blocked, 'SYMLINK'):
                tool.prepare(root/'link', root/'output', expected_manifest_sha256=pin)


if __name__ == '__main__': unittest.main()
