"""Synthetic source-proof contracts; no personal data, SQL or database."""
import copy
from contextlib import redirect_stderr, redirect_stdout
import importlib.util
import io
from pathlib import Path
import sys
import unittest
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[1] / 'verify_4bd_reviewed_supplements.py'
sys.path.insert(0, str(SCRIPT.parent))
spec = importlib.util.spec_from_file_location('reviewed_supplements', SCRIPT)
verifier = importlib.util.module_from_spec(spec)
spec.loader.exec_module(verifier)


def fixture():
    row = dict(id=901, factura_relacionada=81, tipus='R', any=2024, ordre=1, num='R2024/1',
               data='2024-05-02 12:00:00', data_pagament='2024-05-02 11:59:00', num_comanda=None,
               generada=None, rao='Synthetic recipient', cif='TEST', adreca=None, cp=None,
               poblacio=None, concepte1='Synthetic course', concepte2='Synthetic detail',
               **{'import': '-30.00'}, entitat='Asso', forma_pagament='TPV', curs='TEST',
               hores=1, observacions='', E_FACT=0)
    parent = {**row, 'id': 900, 'num': 'A2024/1', 'tipus': 'A', 'import': '30.00',
              'data': '2024-05-01 10:00:01', 'data_pagament': '2024-05-01 10:00:00',
              'num_comanda': 1234}
    enrollment = {'ID': '700', 'MOTIU_BAIXA': 'Documented cancellation and agreed refund',
                  'FRACCIO': '(30 € 01/05/2024 10:00:00)', 'pag_observacions': 'Synthetic payment trace'}
    source = {'legacy_invoice_source': row, 'legacy_source_id': row['id'],
              'checks': {'all_contexts_document_refund_decision_or_action': False,
                         'one_explicit_SIF_original_identity': True},
              'blockers': ['all_contexts_document_refund_decision_or_action'],
              'original_context_reviews': [{'original_context': enrollment}],
              'parent_evidence': {'parent_source': parent, 'parent_SIF_header': {'UUID_FACTURA': 'synthetic-parent'}}}
    context = {'legacy_invoice_source': row, 'same_explicit_original_invoice_group_context': [
        {'original': {'row': enrollment, 'raw_SQL_literals': {'ID': '700', 'MOTIU_BAIXA': "'Synthetic source'"}}}]}
    review = {'format': 'PRISMA_C45_PRIVATE_SOURCE_REVIEWED_R_PREPARATION_V1',
              'source_case': copy.deepcopy(source), 'old_checks_preserved_unchanged': True,
              'source_original_all24_unchanged': copy.deepcopy(row),
              'source_raw_sql_literals': {'context': copy.deepcopy(context['same_explicit_original_invoice_group_context'][0]['original']['raw_SQL_literals'])},
              'application_allowed': False, 'ready_for_import': False,
              'independent_source_category_review': {'documented_cancellation_and_agreed_refund': True,
                  'exact_note': enrollment['MOTIU_BAIXA'], 'scope_policy': verifier.C41_POLICY,
                  'no_new_R1_category_approval_required': True, 'old_narrow_lexeme_audit_is_not_fiscal_policy': True},
              'chronology_fact': {'kind': 'DATED_FRACTION_PAID_EVENT', 'fraction_exact_amount_date_matches_original': True,
                  'only_dates_or_E_FACT_used': False, 'user_SI_from_C43_extended': False,
                  'bank_refund_execution_asserted': False, 'new_cash_event_created': False,
                  'source_fields_modified': False, 'original_enrollment_paid_before_R_issue': True,
                  'original_enrollment_FRACCIO': enrollment['FRACCIO'],
                  'original_enrollment_MOTIU_BAIXA': enrollment['MOTIU_BAIXA'],
                  'original_enrollment_pag_observacions': enrollment['pag_observacions'],
                  'parent_original_payment_document': {k: parent[k] for k in ('num_comanda', 'forma_pagament', 'data_pagament')} | {'amount': parent['import']}}}
    canonical = {'legacy_id': row['id'], 'num_visible': row['num'], 'type': 'R1', 'series': 'R',
                 'payment_status': 'UNKNOWN', 'actor_type': 'PROCESS', 'emesa_abans_cobrament': 0,
                 'issue_date': row['data'], 'payment_date': row['data_pagament'], 'E_FACT': 0,
                 'totals': {'total': row['import']}}
    normalizer = {'legacy_rectification_id': row['id'], 'evidence': {'rectification': {
        'original_legacy_id': parent['id'], 'original_uuid_factura': 'synthetic-parent',
        'original_num_visible': parent['num'], 'mode': 'DIFERENCIES', 'reason': 'WITHDRAWAL_WITH_DOCUMENTED_REFUND'}}}
    return [review, source, context, canonical, normalizer]


class SourceReviewContracts(unittest.TestCase):
    def reject(self, change, error):
        values = fixture()
        change(values)
        with self.assertRaisesRegex(verifier.GuardError, error):
            verifier.c45_source_case(*values)

    def test_reviewed_fraction_preserves_old_unqualified_lexeme_label(self):
        values = fixture()
        verifier.c45_source_case(*values)
        self.assertIs(values[0]['source_case']['checks']['all_contexts_document_refund_decision_or_action'], False)

    def test_approved_category_is_a_frozen_review_not_a_new_text_classifier(self):
        values = fixture()
        self.assertEqual(len(values[1]['legacy_invoice_source']), 24)
        verifier.c45_source_case(*values)

    def test_original_sql_integer_text_boundary_is_exact(self):
        values = fixture()
        values[2]['legacy_invoice_source'] = copy.deepcopy(values[2]['legacy_invoice_source'])
        values[2]['legacy_invoice_source']['hores'] = '1'
        verifier.c45_source_case(*values)
        values[2]['legacy_invoice_source']['hores'] = '01'
        with self.assertRaisesRegex(verifier.GuardError, 'ORIGINAL_INVOICE_CHANGED'):
            verifier.c45_source_case(*values)

    def test_text_and_null_do_not_use_numeric_equivalence(self):
        self.reject(lambda v: v[0]['source_original_all24_unchanged'].update(cp=0), 'ORIGINAL_INVOICE_CHANGED')

    def test_old_false_flag_cannot_be_silently_rewritten(self):
        self.reject(lambda v: v[0]['source_case']['checks'].update(all_contexts_document_refund_decision_or_action=True), 'ORIGINAL_REVIEW_CHANGED')

    def test_raw_context_literal_cannot_be_rewritten(self):
        self.reject(lambda v: v[0]['source_raw_sql_literals']['context'].update(ID='701'), 'ORIGINAL_CONTEXT_CHANGED')

    def test_unknown_chronology_does_not_pass(self):
        self.reject(lambda v: v[0]['chronology_fact'].update(original_enrollment_paid_before_R_issue=False), 'CHRONOLOGY_AUTHORITY')

    def test_c43_answer_cannot_be_extended(self):
        self.reject(lambda v: v[0]['chronology_fact'].update(user_SI_from_C43_extended=True), 'CHRONOLOGY_AUTHORITY')

    def test_dates_or_electronic_flag_alone_cannot_be_proof(self):
        self.reject(lambda v: v[0]['chronology_fact'].update(only_dates_or_E_FACT_used=True), 'CHRONOLOGY_AUTHORITY')

    def test_bank_refund_or_new_cash_assertion_does_not_pass(self):
        for flag in ('bank_refund_execution_asserted', 'new_cash_event_created', 'source_fields_modified'):
            with self.subTest(flag=flag):
                self.reject(lambda v: v[0]['chronology_fact'].update({flag: True}), 'CHRONOLOGY_AUTHORITY')

    def test_fraction_date_and_amount_must_match_the_original(self):
        self.reject(lambda v: v[0]['chronology_fact'].update(original_enrollment_FRACCIO='(30 € 02/05/2024)'), 'SOURCE_PAYMENT_FACT_CHANGED')

    def test_canonical_payment_status_remains_unknown(self):
        self.reject(lambda v: v[3].update(payment_status='PAID'), 'CANONICAL_SOURCE_VALUES')

    def test_original_and_mode_are_immutable(self):
        self.reject(lambda v: v[4]['evidence']['rectification'].update(original_legacy_id=999), 'REVIEWED_ORIGINAL_OR_MODE')
        self.reject(lambda v: v[4]['evidence']['rectification'].update(mode='SUBSTITUCIO'), 'REVIEWED_ORIGINAL_OR_MODE')

    def test_profile_rejects_unreviewed_fact_kind(self):
        self.reject(lambda v: v[0]['chronology_fact'].update(kind='GENERIC_NEGATIVE_AMOUNT'), 'UNREVIEWED_SOURCE_FACT_KIND')

    def test_source_review_cannot_grant_import_authority(self):
        self.reject(lambda v: v[0].update(ready_for_import=True), 'MUST_NOT_GRANT_AUTHORITY')

    def test_default_cli_protocol_stays_c44(self):
        with patch.object(verifier, 'verify_reviewed_supplements', return_value={'format': 'C44_SYNTHETIC'}) as run, redirect_stdout(io.StringIO()):
            result = verifier.main(['--kit-root', '/synthetic', '--expected-manifest-sha256', 'a' * 64,
                                    '--canonical-checkout', '/synthetic'])
        self.assertEqual(result, 0)
        run.assert_called_once()

    def test_c45_arguments_require_explicit_profile(self):
        with patch.object(verifier, 'verify_reviewed_supplements') as run, redirect_stderr(io.StringIO()):
            result = verifier.main(['--kit-root', '/synthetic', '--expected-manifest-sha256', 'a' * 64,
                                    '--canonical-checkout', '/synthetic', '--r10-root', '/synthetic-r10'])
        self.assertEqual(result, 2)
        run.assert_not_called()

    def test_c45_profile_requires_all_external_bindings(self):
        with patch.object(verifier, 'verify_c45_source_backed_r10') as run, redirect_stderr(io.StringIO()):
            result = verifier.main(['--profile', verifier.C45_PROFILE, '--kit-root', '/synthetic',
                                    '--expected-manifest-sha256', 'a' * 64, '--canonical-checkout', '/synthetic'])
        self.assertEqual(result, 2)
        run.assert_not_called()


if __name__ == '__main__':
    unittest.main()
