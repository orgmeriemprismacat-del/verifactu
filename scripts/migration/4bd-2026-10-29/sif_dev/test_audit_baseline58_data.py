"""Offline predicate regressions; synthetic identities only, no DB or fiscal calls."""
from copy import deepcopy
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch
import audit_baseline58_data as auditor
from audit_baseline58_data import evaluate
from prepare_uc011_student_history_handoff import Stop as UnsupportedSnapshotContext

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

class PreservationAudit(unittest.TestCase):
    """Original cells are protected independently of newly added runtime cells."""

    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='prisma-preservation-')
        self.addCleanup(self.temporary.cleanup)
        self.root = Path(self.temporary.name)

    def dump(self, name, rows=(), *, table='sif_audit_event', primary=True,
             amount_type='decimal(8,4)', extra=False, omit=False, stamp_type='datetime(6)',
             mode='NO_AUTO_VALUE_ON_ZERO', timezone='+00:00'):
        lines = ['SET SQL_MODE = "' + mode + '";']
        if timezone is not None:
            lines.append("SET time_zone = '" + timezone + "';")
        # The unrelated table also makes an absent scoped table a real schema export.
        lines.extend(['CREATE TABLE `unrelated` (`ID` int NOT NULL);'])
        if not omit:
            columns = ['`ID` int NOT NULL', '`NOTE` varchar(50) DEFAULT NULL',
                       '`AMOUNT` ' + amount_type + ' NOT NULL', '`STAMP` ' + stamp_type + ' NOT NULL']
            if extra:
                columns.append('`NEW_RUNTIME` varchar(50) DEFAULT NULL')
            lines.append('CREATE TABLE `' + table + '` (\n  ' + ',\n  '.join(columns) + '\n);')
            if primary:
                lines.append('ALTER TABLE `' + table + '` ADD PRIMARY KEY (`ID`);')
            if rows:
                columns = '`ID`, `NOTE`, `AMOUNT`, `STAMP`' + (', `NEW_RUNTIME`' if extra else '')
                lines.append('INSERT INTO `' + table + '` (' + columns + ') VALUES\n' +
                             ',\n'.join('(' + ','.join(row) + ')' for row in rows) + ';')
        path = self.root / name
        path.write_text('\n'.join(lines) + '\n')
        return path

    @staticmethod
    def row(identity='1', note="'synthetic-private-note'", amount='1.0000', stamp="'2026-01-02 03:04:05.000000'"):
        return (identity, note, amount, stamp)

    def compare(self, original, current, tables=('sif_audit_event',)):
        return auditor.audit_preservation(original, hashlib.sha256(original.read_bytes()).hexdigest(),
            current, hashlib.sha256(current.read_bytes()).hexdigest(), tables=tables)

    def test_reordered_rows_ignore_only_new_runtime_columns(self):
        one, two = self.row(), self.row('2', "'second'")
        original = self.dump('source.sql', [one, two])
        current = self.dump('current.sql', [two + ("'new-only'",), one + ('NULL',)], extra=True)
        result = self.compare(original, current)
        self.assertEqual((result['status'], result['matching_rows']), ('PASS', 2))
        self.assertEqual(result['tables'][0]['current_added_columns_excluded'], ['NEW_RUNTIME'])
        self.assertFalse(result['sql_executed'])
        self.assertNotIn('synthetic-private-note', json.dumps(result))

    def test_same_primary_key_mutation_is_divergent_without_overwrite(self):
        original = self.dump('source.sql', [self.row()])
        current = self.dump('current.sql', [self.row(note="'changed'")])
        before = current.read_bytes()
        result = self.compare(original, current)
        self.assertEqual((result['status'], result['divergent_rows_with_declared_pk']), ('REVIEW', 1))
        self.assertEqual((result['missing_rows'], result['target_only_rows']), (0, 0))
        self.assertEqual(current.read_bytes(), before)

    def test_missing_and_target_only_keys_are_separate(self):
        result = self.compare(self.dump('source.sql', [self.row()]),
                              self.dump('current.sql', [self.row('2')]))
        self.assertEqual((result['missing_rows'], result['target_only_rows'],
                          result['divergent_rows_with_declared_pk']), (1, 1, 0))

    def test_duplicate_primary_key_never_falls_back_to_multiset(self):
        result = self.compare(self.dump('source.sql', [self.row()]),
                              self.dump('current.sql', [self.row(), self.row()]))
        table = result['tables'][0]
        self.assertEqual((result['status'], table['target_duplicate_primary_keys']), ('REVIEW', 1))
        self.assertEqual(table['comparison_method'], 'DECLARED_PRIMARY_KEY')
        self.assertEqual(table['matching_rows'], 0)

    def test_no_primary_key_preserves_duplicate_bag_multiplicity(self):
        original = self.dump('source.sql', [self.row(), self.row(), self.row('2')], primary=False)
        current = self.dump('current.sql', [self.row('2'), self.row(), self.row()], primary=False)
        self.assertEqual(self.compare(original, current)['matching_rows'], 3)
        changed = self.dump('changed.sql', [self.row(), self.row('3')], primary=False)
        result = self.compare(original, changed)
        self.assertEqual((result['missing_rows'], result['target_only_rows']), (2, 1))
        self.assertIsNone(result['tables'][0]['divergent_rows'])
        self.assertEqual(result['divergent_rows_with_declared_pk'], 0)
        self.assertTrue(result['comparison_counts_complete'])
        self.assertEqual(result['uncompared_table_count'], 0)

    def test_primary_key_drift_is_review_without_fallback(self):
        result = self.compare(self.dump('source.sql', [self.row()]),
                              self.dump('current.sql', [self.row()], primary=False))
        table = result['tables'][0]
        self.assertFalse(table['comparison_performed'])
        self.assertFalse(result['current_original_column_values_checked'])
        self.assertIn('PRIMARY_KEY_CHANGED_NO_MULTISET_FALLBACK', table['schema_review'])

    def test_type_drift_is_review_even_when_literals_match(self):
        result = self.compare(self.dump('source.sql', [self.row()]),
                              self.dump('current.sql', [self.row()], amount_type='decimal(9,4)'))
        self.assertIn('ORIGINAL_COLUMN_TYPE_CHANGED:AMOUNT', result['tables'][0]['schema_review'])
        self.assertFalse(result['tables'][0]['comparison_performed'])
        self.assertFalse(result['current_original_column_values_checked'])

    def test_missing_original_column_is_never_filled_with_a_default(self):
        original = self.dump('source.sql', [self.row()])
        current = self.dump('current.sql', [self.row()])
        current.write_text(current.read_text().replace('  `NOTE` varchar(50) DEFAULT NULL,\n', '')
                           .replace('`ID`, `NOTE`, `AMOUNT`', '`ID`, `AMOUNT`')
                           .replace("1,'synthetic-private-note',1.0000", '1,1.0000'))
        result = self.compare(original, current)
        self.assertIn('ORIGINAL_COLUMN_ABSENT:NOTE', result['tables'][0]['schema_review'])
        self.assertFalse(result['current_original_column_values_checked'])
        self.assertFalse(result['tables'][0]['original_cells_preserved'])
        self.assertIsNone(result['missing_rows'])
        self.assertIsNone(result['divergent_rows_with_declared_pk'])
        self.assertEqual(result['uncompared_table_count'], 1)

    def test_existing_empty_and_absent_target_do_not_imply_preserved_rows(self):
        original = self.dump('source.sql', [self.row()])
        for name, omit in [('empty.sql', False), ('absent.sql', True)]:
            with self.subTest(name=name):
                result = self.compare(original, self.dump(name, omit=omit))
                self.assertEqual(result['status'], 'REVIEW')
                self.assertEqual((result['source_rows'], result['destination_rows']), (1, 0))
                if omit:
                    self.assertIsNone(result['missing_rows'])
                    self.assertIsNone(result['matching_rows'])
                    self.assertFalse(result['comparison_counts_complete'])
                else:
                    self.assertEqual((result['missing_rows'], result['matching_rows']), (1, 0))
                    self.assertTrue(result['comparison_counts_complete'])

    def test_incompatible_schema_reports_unknown_counts_instead_of_false_zero(self):
        original = self.dump('source.sql', [self.row(), self.row('2')])
        examples = ({'primary': False}, {'amount_type': 'decimal(9,4)'}, {'omit': True})
        for i, options in enumerate(examples):
            with self.subTest(options=options):
                current = self.dump('current-'+str(i)+'.sql', [self.row()], **options)
                result = self.compare(original, current)
                table = result['tables'][0]
                self.assertEqual(result['source_rows'], 2)
                self.assertEqual(result['destination_rows'], 0 if options.get('omit') else 1)
                self.assertEqual(result['uncompared_table_count'], 1)
                self.assertFalse(result['comparison_counts_complete'])
                for name in ('matching_rows', 'missing_rows', 'target_only_rows', 'divergent_rows_with_declared_pk'):
                    self.assertIsNone(result[name], name)
                for name in ('matching_rows', 'missing_rows', 'target_only_rows', 'divergent_rows',
                             'source_duplicate_primary_keys', 'target_duplicate_primary_keys',
                             'source_invalid_primary_key_rows', 'target_invalid_primary_key_rows'):
                    self.assertIsNone(table[name], name)

    def test_one_uncompared_table_does_not_look_like_a_complete_aggregate(self):
        source_parts = [self.dump('a.sql', [self.row()]),
                        self.dump('b.sql', [self.row()], table='fiscal_queue')]
        current_parts = [self.dump('c.sql', [self.row()], amount_type='decimal(9,4)'), source_parts[1]]
        def combine(name, parts):
            path = self.root / name
            path.write_text(''.join(part.read_text().replace('CREATE TABLE `unrelated` (`ID` int NOT NULL);\n', '')
                                    for part in parts))
            return path
        result = self.compare(combine('source.sql', source_parts), combine('current.sql', current_parts),
                              tables=['sif_audit_event', 'fiscal_queue'])
        self.assertEqual((result['source_rows'], result['destination_rows']), (2, 2))
        self.assertEqual(result['uncompared_table_count'], 1)
        self.assertFalse(result['comparison_counts_complete'])
        self.assertIsNone(result['matching_rows'])
        self.assertEqual(next(row for row in result['tables'] if row['table'] == 'fiscal_queue')['matching_rows'], 1)

    def test_pinned_source_sha_is_required(self):
        original = self.dump('source.sql', [self.row()])
        with self.assertRaisesRegex(ValueError, 'PRESERVATION_SNAPSHOT_SHA_MISMATCH'):
            auditor.audit_preservation(original, '0' * 64, original,
                                       hashlib.sha256(original.read_bytes()).hexdigest(), tables=['sif_audit_event'])

    def test_midread_snapshot_mutation_is_rejected(self):
        original = self.dump('source.sql', [self.row()])
        current = self.dump('current.sql', [self.row()])
        real_index = auditor._preservation_index
        def mutate_after_read(path, *args):
            result = real_index(path, *args)
            if path == current:
                with current.open('a') as stream:
                    stream.write('-- concurrent export change\n')
            return result
        with patch.object(auditor, '_preservation_index', side_effect=mutate_after_read):
            with self.assertRaisesRegex(ValueError, 'PRESERVATION_INPUT_OR_CODE_CHANGED_DURING_AUDIT'):
                self.compare(original, current)

    def test_midread_code_pin_change_is_rejected(self):
        original = self.dump('source.sql', [self.row()])
        with patch.object(auditor, '_preservation_pins', side_effect=[{'contract': 'before'}, {'contract': 'after'}]):
            with self.assertRaisesRegex(ValueError, 'PRESERVATION_INPUT_OR_CODE_CHANGED_DURING_AUDIT'):
                self.compare(original, original)

    def test_scope_does_not_accept_invoice_or_unknown_table(self):
        for tables in (['factura'], ['not_a_table'], [], ['sif_audit_event', 'sif_audit_event']):
            with self.subTest(tables=tables):
                with self.assertRaisesRegex(ValueError, 'PRESERVATION_SCOPE_OUTSIDE'):
                    auditor._preservation_scope(tables)

    def test_both_canonical_normalizations_remain_explicit_review(self):
        for table in auditor.NORMALIZATION_CONTRACTS:
            with self.subTest(table=table):
                original = self.dump(table + '-source.sql', [self.row()], table=table)
                current = self.dump(table + '-current.sql', [self.row()], table=table)
                result = self.compare(original, current, tables=[table])
                entry = result['tables'][0]
                self.assertEqual((result['status'], result['matching_rows']), ('REVIEW', 1))
                self.assertEqual(result['canonical_normalization_table_count'], 1)
                self.assertFalse(entry['normalization_accepted_automatically'])
                self.assertEqual(entry['canonical_normalization_status'],
                                 'PRESERVATION_MATCHES_BUT_NORMALIZATION_STATE_NOT_VALIDATED')
                self.assertTrue(entry['normalization_contract']['sources'])
                self.assertTrue(entry['normalization_contract']['conditions'])

    def test_known_normalization_shape_is_never_automatically_accepted(self):
        examples = {
            'sif_declaration': ("`STATUS` varchar(20) NOT NULL", "'ACTIVE'", "'APPROVED'"),
            'sif_version_state': ("`LOCK_VERSION` bigint NOT NULL", '0', '1'),
        }
        for table, (column, before, after) in examples.items():
            with self.subTest(table=table):
                paths = []
                for name, value in [('source', before), ('current', after)]:
                    path = self.root / (table + '-' + name + '.sql')
                    field = column.split('`')[1]
                    path.write_text('SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";\n' +
                        'CREATE TABLE `' + table + '` (\n  `ID` int NOT NULL,\n  ' + column + '\n);\n' +
                        'ALTER TABLE `' + table + '` ADD PRIMARY KEY (`ID`);\n' +
                        'INSERT INTO `' + table + '` (`ID`, `' + field + '`) VALUES\n(1,' + value + ');\n')
                    paths.append(path)
                result = self.compare(*paths, tables=[table])
                entry = result['tables'][0]
                self.assertEqual((result['status'], entry['divergent_rows']), ('REVIEW', 1))
                self.assertFalse(entry['normalization_accepted_automatically'])
                self.assertFalse(entry['original_cells_preserved'])
                self.assertIn('CANONICAL_CONDITIONS_AND_EXECUTION_REQUIRE_REVIEW', entry['canonical_normalization_status'])

    def test_temporal_padding_is_exact_but_money_is_never_rounded(self):
        original = self.dump('source.sql', [self.row(stamp="'2026-01-02 03:04:05'")])
        current = self.dump('current.sql', [self.row()])
        self.assertEqual(self.compare(original, current)['status'], 'PASS')
        monetary = self.dump('money.sql', [self.row(amount='1.00')])
        self.assertEqual(self.compare(original, monetary)['divergent_rows_with_declared_pk'], 1)

    def test_timestamp_requires_explicit_utc_and_supported_sql_mode(self):
        original = self.dump('source.sql', [self.row()], stamp_type='timestamp(6)')
        for options in ({'timezone': None}, {'timezone': '+02:00'}, {'mode': 'NO_BACKSLASH_ESCAPES'}):
            with self.subTest(options=options):
                current = self.dump('current.sql', [self.row()], stamp_type='timestamp(6)', **options)
                with self.assertRaisesRegex((ValueError, UnsupportedSnapshotContext), 'PRESERVATION_TIMESTAMP_EXPORT_CONTEXT_UNPROVEN|HISTORY_HANDOFF_SQL_MODE_UNSUPPORTED'):
                    self.compare(original, current)

    def test_identical_bytes_at_distinct_paths_are_an_explicit_self_snapshot(self):
        original = self.dump('source.sql', [self.row()])
        copied = self.root / 'copied.sql'
        copied.write_bytes(original.read_bytes())
        result = self.compare(original, copied)
        self.assertEqual(result['status'], 'PASS')
        self.assertTrue(result['same_input_snapshot'])
        self.assertFalse(result['same_input_path'])
        self.assertFalse(result['current_export_freshness_or_hosting_verified'])
        self.assertFalse(result['all_data_migrated'])

    def test_distinct_exports_with_equal_rows_do_not_certify_freshness(self):
        original = self.dump('source.sql', [self.row()])
        current = self.dump('current.sql', [self.row()])
        current.write_text(current.read_text() + '-- separately delivered bytes\n')
        result = self.compare(original, current)
        self.assertEqual(result['status'], 'PASS')
        self.assertFalse(result['same_input_snapshot'])
        self.assertFalse(result['same_input_path'])
        self.assertFalse(result['current_export_freshness_or_hosting_verified'])

    def test_missing_sql_mode_context_is_rejected_before_value_comparison(self):
        original = self.dump('source.sql', [self.row()])
        current = self.dump('current.sql', [self.row()])
        current.write_text('\n'.join(current.read_text().splitlines()[1:]) + '\n')
        with self.assertRaisesRegex(ValueError, 'PRESERVATION_SQL_MODE_EXPORT_CONTEXT_UNPROVEN'):
            self.compare(original, current)

    def test_null_primary_key_is_invalid_and_never_row_identity(self):
        result = self.compare(self.dump('source.sql', [self.row()]),
                              self.dump('current.sql', [self.row(identity='NULL')]))
        self.assertEqual((result['status'], result['tables'][0]['target_invalid_primary_key_rows']), ('REVIEW', 1))
        self.assertFalse(result['row_ids_personal_fields_or_row_fingerprints_output'])

if __name__ == '__main__': unittest.main()
