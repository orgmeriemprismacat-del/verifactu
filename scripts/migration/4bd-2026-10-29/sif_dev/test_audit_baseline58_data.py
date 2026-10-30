"""Offline predicate regressions; synthetic identities only, no DB or fiscal calls."""
from copy import deepcopy
from decimal import Decimal
import unittest
from audit_baseline58_data import evaluate

A = '11111111-1111-4111-8111-111111111111'
B = '22222222-2222-4222-8222-222222222222'
R = '33333333-3333-4333-8333-333333333333'

def fixture():
    return {
        'factura': [{'UUID_FACTURA': A, 'IDEMPOTENCY_KEY': 'SYNTHETIC-A',
            'EMESA_ABANS_COBRAMENT': Decimal(1), 'TIPUS_SERIE': 'A',
            'TIPUS_FACTURA': 'F1', 'ESTAT_FACTURA': 'MIGRATED'}],
        'fact_rels': [{'ID': Decimal(1), 'UUID_FACTURA': A, 'SOURCE_TYPE': 'INSCRIPCIO',
            'SOURCE_ID': Decimal(42), 'RELATION_TYPE': 'ORIGIN', 'VISIBLE_ALUMNE': Decimal(1)}],
        'invoice_before_payment_coverage': [{'ID': Decimal(1), 'SOURCE_TYPE': 'INSCRIPCIO',
            'SOURCE_ID': Decimal(42), 'UUID_FACTURA': A, 'IDEMPOTENCY_KEY': 'SYNTHETIC-A'}],
        'sif_version_state': [{'ID': Decimal(1), 'ACTIVE_UUID_VERSION': None, 'LOCK_VERSION': Decimal(0)}],
    }

class BaselineDataAudit(unittest.TestCase):
    def test_exact_claims_do_not_imply_collectability(self):
        data = fixture();before = deepcopy(data);report = evaluate(data)
        self.assertEqual(report['status'], 'PASS')
        self.assertEqual(report['uc004_before_payment_coverage']['exact_payload_matches'], 1)
        self.assertEqual(report['current_collection_contract_limits']['without_positive_fiscal_issue_order'], 1)
        self.assertEqual(report['current_collection_contract_limits']['state_not_ISSUED'], 1)
        self.assertFalse(report['current_collection_contract_limits']['collectability_or_permission_inferred'])
        self.assertEqual(data, before)

    def test_missing_claim_stays_review_without_backfill(self):
        data = fixture();data['invoice_before_payment_coverage'] = []
        r = evaluate(data)['uc004_before_payment_coverage']
        self.assertEqual((r['status'], r['missing_keys']), ('REVIEW', 1))
        self.assertEqual(data['invoice_before_payment_coverage'], [])

    def test_same_key_divergent_payload_is_not_overwritten(self):
        data = fixture();data['invoice_before_payment_coverage'][0]['IDEMPOTENCY_KEY'] = 'OTHER'
        r = evaluate(data)['uc004_before_payment_coverage']
        self.assertEqual((r['status'], r['divergent_keys']), ('REVIEW', 1))
        self.assertEqual(data['invoice_before_payment_coverage'][0]['IDEMPOTENCY_KEY'], 'OTHER')

    def test_duplicate_join_origins_are_not_silently_deduplicated(self):
        data = fixture();data['fact_rels'].append(dict(data['fact_rels'][0], ID=Decimal(2)))
        r = evaluate(data)['uc004_before_payment_coverage']
        self.assertEqual(r['canonical_sql_desired_rows'], 2)
        self.assertEqual((r['status'], r['ambiguous_desired_keys_before_unique_insert']), ('REVIEW', 1))

    def test_sql_nonnull_zero_origin_is_invalid_for_current_php(self):
        data = fixture();data['fact_rels'][0]['SOURCE_ID'] = Decimal(0)
        r = evaluate(data)['uc004_before_payment_coverage']
        self.assertEqual(r['canonical_sql_desired_rows'], 1)
        self.assertEqual((r['status'], r['invalid_desired_keys_for_current_php']), ('REVIEW', 1))

    def test_existing_claim_without_current_sql_origin_is_retained_for_review(self):
        data = fixture();data['factura'][0]['EMESA_ABANS_COBRAMENT'] = Decimal(0)
        r = evaluate(data)['uc004_before_payment_coverage']
        self.assertEqual((r['status'], r['unexpected_existing_rows']), ('REVIEW', 1))
        self.assertEqual(len(data['invoice_before_payment_coverage']), 1)

    def test_nonzero_direct_rectifies_visibility_is_divergent(self):
        data = fixture();data['fact_rels'].append({'UUID_FACTURA': A,
            'SOURCE_TYPE': 'RECTIFICATIVA', 'RELATION_TYPE': 'RECTIFIES', 'VISIBLE_ALUMNE': Decimal(1)})
        r = evaluate(data)['rectification_visibility']
        self.assertEqual((r['status'], r['divergent_nonzero_rows']), ('REVIEW', 1))

    def test_historical_link_is_not_blanket_hidden(self):
        data = fixture();data['fact_rels'].append({'UUID_FACTURA': A,
            'SOURCE_TYPE': 'HISTORIC_WEB_FACTURES', 'RELATION_TYPE': 'HISTORIC_LINK', 'VISIBLE_ALUMNE': Decimal(1)})
        r = evaluate(data)['rectification_visibility']
        self.assertEqual((r['status'], r['desired_hidden_rows']), ('PASS', 0))

    def test_hidden_orphan_is_not_accepted_as_valid_data(self):
        data = fixture();data['fact_rels'].append({'UUID_FACTURA': B,
            'SOURCE_TYPE': 'RECTIFICATIVA', 'RELATION_TYPE': 'RECTIFIES', 'VISIBLE_ALUMNE': Decimal(0)})
        r = evaluate(data)['rectification_visibility']
        self.assertEqual((r['status'], r['orphan_invoice_rows']), ('REVIEW', 1))

    def test_singleton_active_or_extra_row_never_creates_activation(self):
        data = fixture();data['sif_version_state'][0]['ACTIVE_UUID_VERSION'] = A
        r = evaluate(data)['uc010_singleton']
        self.assertEqual((r['status'], r['divergent_rows']), ('REVIEW', 1))
        self.assertTrue(r['no_singleton_insert_or_activation_executed'])

    def test_existing_many_to_many_rectification_graph_is_preserved(self):
        data = fixture()
        data['factura'].extend([dict(data['factura'][0], UUID_FACTURA=B, EMESA_ABANS_COBRAMENT=Decimal(0)),
            dict(data['factura'][0], UUID_FACTURA=R, EMESA_ABANS_COBRAMENT=Decimal(0))])
        data['factura_rectificacio'] = [
            {'UUID_FACTURA_RECTIFICATIVA': R, 'UUID_FACTURA_RECTIFICADA': A},
            {'UUID_FACTURA_RECTIFICATIVA': R, 'UUID_FACTURA_RECTIFICADA': B}]
        r = evaluate(data)['rectification_read_graph']
        self.assertEqual((r['status'], r['source_relation_edges'], r['distinct_rectifying_invoices']), ('PASS', 2, 1))
        self.assertEqual(r['nodes_with_multiple_original_invoices'], 1)
        self.assertEqual(r['resolved_ancestor_count_across_roots'], 2)
        self.assertFalse(r['student_or_actor_permissions_inferred'])
        self.assertEqual(evaluate(data)['rectification_visibility']['desired_hidden_rows'], 0)

    def test_fiscal_graph_orphan_and_cycle_stay_review(self):
        data = fixture();data['factura_rectificacio'] = [
            {'UUID_FACTURA_RECTIFICATIVA': A, 'UUID_FACTURA_RECTIFICADA': B}]
        self.assertEqual(evaluate(data)['rectification_read_graph']['status'], 'REVIEW')
        data['factura_rectificacio'] = [{'UUID_FACTURA_RECTIFICATIVA': A, 'UUID_FACTURA_RECTIFICADA': A}]
        self.assertEqual(evaluate(data)['rectification_read_graph']['status'], 'REVIEW')

if __name__ == '__main__': unittest.main()
