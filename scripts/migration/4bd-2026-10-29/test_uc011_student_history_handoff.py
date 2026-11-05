"""Exact private transport for an existing UC011 reader, never owner execution."""
from contextlib import contextmanager
import csv
import hashlib
import io
import json
import os
from pathlib import Path
import stat
import tempfile
import unittest
from unittest.mock import patch
import zipfile

import prepare_uc011_student_history_handoff as handoff


UUID = '11111111-2222-3333-4444-555555555555'
PAYMENT = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'
PRIVATE_DNI = '12345678Z'


def quoted(value):
    return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"


def tables():
    return {
        'inscriptions': [dict(zip(
            ['ID', 'DNI', 'DATA_INSC', 'CURS', 'ANY', 'MES', 'TIPUS_INSC', 'A_PAGAR',
             'PAGAMENT', 'DATA PAG', 'FRACCIONAT', 'FRACCIO', 'IDPAG', 'FACTURA_RELACIONADA', 'DATA_BAIXA'],
            ['1', quoted(PRIVATE_DNI), "'2020-01-01'", "'COURSE'", '2020', '1', "'C'", '10.2300',
             '0.0000', "'0000-00-00 00:00:00'", '0', '0', '123', '10', 'NULL']))],
        'invoices': [{'UUID_FACTURA': quoted(UUID), 'NUM_VISIBLE': "'A2020/1'", 'TOTAL': '10.2300',
                      'ESTAT_FACTURA': "'HISTORICAL'", 'ESTAT_AEAT': "'NO_VERIFACTU'",
                      'SOURCE_CHANNEL': "'MIGRACIO'", 'DATA_EMISSIO': "'2020-01-01'"}],
        'relations': [{'ID': '1', 'UUID_FACTURA': quoted(UUID), 'SOURCE_TYPE': "'INSCRIPCIO'",
                       'SOURCE_ID': '1', 'RELATION_TYPE': "'ORIGIN'", 'FACTURA_RELACIONADA': '10'}],
        'payments': [{'UUID_PAYMENT': quoted(PAYMENT), 'TIPUS_MOVIMENT': "'CHARGE'", 'ESTAT': "'CONFIRMED'",
                      'SOURCE_CHANNEL': "'MIGRACIO'", 'IMPORT': '10.2300', 'DATA_MOVIMENT': "'2020-01-02'", 'IDPAG': '123'}],
        'allocations': [{'ID': '1', 'UUID_PAYMENT': quoted(PAYMENT), 'UUID_FACTURA': quoted(UUID),
                         'IMPORT_ASSIGNAT': '10.2300', 'TIPUS_ASSIGNACIO': "'INVOICE'"}],
    }


def dump(data, origin, *, mode='NO_AUTO_VALUE_ON_ZERO'):
    specs = handoff._contract()['projections']
    result = 'SET SQL_MODE = "' + mode + '";\n'
    for name, spec in specs.items():
        if spec['source'] != origin:
            continue
        fields = list(data[name][0]) if data[name] else list(handoff._requirements({name: spec}, origin)[spec['table']])
        result += 'CREATE TABLE `' + spec['table'] + '` (\n'
        result += ',\n'.join('  `' + field + '` varchar(255) DEFAULT NULL' for field in fields)
        result += '\n) ENGINE=InnoDB;\n'
        if data[name]:
            result += 'INSERT INTO `' + spec['table'] + '` (' + ', '.join('`' + field + '`' for field in fields) + ') VALUES\n'
            result += '\n'.join('(' + ', '.join(row[field] for field in fields) + (');' if i == len(data[name]) - 1 else '),')
                                for i, row in enumerate(data[name])) + '\n'
    return result


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


@contextmanager
def fixture(data=None, *, archive=False, mode='NO_AUTO_VALUE_ON_ZERO'):
    with tempfile.TemporaryDirectory(prefix='uc011-history-handoff-') as folder:
        root = Path(folder)
        data = tables() if data is None else data
        gestio = root / 'gestio.sql'
        sif = root / 'sif.sql'
        gestio.write_text(dump(data, 'legacy_gestio', mode=mode))
        sif.write_text(dump(data, 'sif_dev'))
        if archive:
            archive_path = root / 'sif.zip'
            with zipfile.ZipFile(archive_path, 'w') as archive_file:
                archive_file.write(sif, 'nested/sif.sql')
            sif = archive_path
        pins = root / 'pins.json'
        pins.write_text(json.dumps({'sources': {'legacy_gestio': {'sha256': sha(gestio)},
                                              'sif_dev': {'sha256': sha(sif)}}}))
        with patch.object(handoff, 'PINS', pins):
            yield root, gestio, sif, root / 'output'


def prepare(g, s, out, **kwargs):
    return handoff.prepare(g, s, out, expected_gestio_sha256=sha(g), expected_sif_sha256=sha(s), **kwargs)


def csv_rows(out, name):
    with (out / (name + '.csv')).open(newline='') as stream:
        reader = csv.DictReader(stream)
        return reader.fieldnames, list(reader)


class StudentHistoryHandoffTests(unittest.TestCase):
    def test_current_reviewed_owner_contract_is_sha_pinned_and_private_schema_ready(self):
        """C27: one owner-reviewed publisher, no stale SHA at the transport gate."""
        contract = handoff._contract()
        self.assertEqual(handoff.source.sha256(handoff.CONTRACT), handoff.CONTRACT_SHA256)
        self.assertEqual(handoff.CONTRACT_SHA256,
                         '9c25f611df62441d67cd5f27fe4b19dffc90d356aeb89105af0fc0e072cd7d9e')
        self.assertEqual(contract['owner_ref'], 'afcda2321e1a1b2d790e2f6aedf0957366f70140')
        expected = contract['owner_sources']['sif/src/Service/HistoricalStudentPrivateBatchPairPublisher.php']
        self.assertEqual(expected['git_blob'], '9ee246b45c9692d484b02efa7879f087195d0b6c')
        self.assertEqual(expected['sha256'], '983b006b2fedca37321320e69c3537bf642a634db210f322f03de5a00c74a7ad')
        self.assertEqual(len(contract['owner_sources']), 9)
        for gate in ('consumer_selected', 'consumer_executed', 'ready_for_import',
                     'application_allowed', 'bank_payment_proven', 'historical_reconciliation_complete'):
            self.assertIs(contract['gates'][gate], False)

    def test_exact_five_csv_owner_manifest_and_all_gates_closed(self):
        with fixture() as (_, g, s, out):
            report = prepare(g, s, out)
            specs = handoff._contract()['projections']
            manifest = json.loads((out / 'source-manifest.json').read_text())
            self.assertEqual(set(manifest), {'contract', 'gestio_source_sha256', 'sif_source_sha256', 'sha256'})
            self.assertEqual(manifest['contract'], 'UC011-HISTORY-EXPORTS-V1')
            self.assertEqual(set(manifest['sha256']), set(specs))
            for name, spec in specs.items():
                self.assertEqual(csv_rows(out, name)[0], spec['columns'])
                self.assertEqual(manifest['sha256'][name], sha(out / (name + '.csv')))
            self.assertEqual(manifest['gestio_source_sha256'], sha(g))
            self.assertEqual(manifest['sif_source_sha256'], sha(s))
            for flag in ('owner_code_invoked', 'selected_126b_profile_changed', 'database_connections_made',
                         'hmac_secret_accessed_or_generated', 'ready_for_import', 'application_allowed', 'payment_proven'):
                self.assertIs(report[flag], False)
            desc = json.loads((out / 'owner-reader.json').read_text())
            self.assertIs(desc['invocation_allowed'], False)
            self.assertIs(desc['command_enabled'], False)
            self.assertEqual(stat.S_IMODE(out.stat().st_mode), 0o700)
            for path in out.iterdir():
                self.assertEqual(stat.S_IMODE(path.stat().st_mode), 0o600)
            self.assertNotIn(PRIVATE_DNI, (out / 'handoff-report.json').read_text())
            self.assertNotIn(UUID, (out / 'owner-reader.json').read_text())

    def test_null_empty_zero_dates_and_decimal_scale_are_preserved(self):
        data = tables()
        data['inscriptions'][0]['DATA_INSC'] = "''"
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            row = csv_rows(out, 'inscriptions')[1][0]
            self.assertEqual(row['DATA_PAG'], '0000-00-00 00:00:00')
            self.assertEqual(row['DATA_BAIXA'], '')
            self.assertEqual(row['DATA_INSC'], '')
            self.assertEqual(row['A_PAGAR'], '10.23')
            self.assertEqual(row['PAGAMENT'], '0')
            original = json.loads((out / 'source-literals.jsonl').read_text().splitlines()[0])['source_sql_literals']
            self.assertEqual(original['DATA_BAIXA'], 'NULL')
            self.assertEqual(original['DATA_INSC'], "''")
            self.assertEqual(original['A_PAGAR'], '10.2300')
            self.assertEqual(report['exact_value_money_normalization_counts']['inscriptions.A_PAGAR'], 1)
            self.assertEqual(report['null_counts']['inscriptions.DATA_BAIXA'], 1)
            self.assertEqual(report['empty_string_counts']['inscriptions.DATA_INSC'], 1)

    def test_sql_zip_same_projection_without_assuming_container_hash_equivalence(self):
        with fixture(archive=True) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertEqual(report['source_sha256']['sif_dev'], sha(s))
            self.assertEqual(len(csv_rows(out, 'payments')[1]), 1)

    def test_repeat_into_new_directory_is_deterministic_existing_output_is_rejected(self):
        with fixture() as (root, g, s, out):
            prepare(g, s, out)
            prepare(g, s, root / 'repeat')
            for path in out.iterdir():
                self.assertEqual(path.read_bytes(), (root / 'repeat' / path.name).read_bytes())
            with self.assertRaises(handoff.Stop):
                prepare(g, s, out)

    def test_original_gestio_requires_approved_pin(self):
        with fixture() as (_, g, s, out):
            with self.assertRaisesRegex(handoff.Stop, 'ORIGINAL_GESTIO'):
                handoff.prepare(g, s, out, expected_gestio_sha256='0' * 64, expected_sif_sha256=sha(s))
            self.assertFalse(out.exists())

    def test_current_sif_requires_matching_external_pin_and_never_certifies_freshness(self):
        with fixture() as (_, g, s, out):
            data = json.loads(handoff.PINS.read_text())
            data['sources']['sif_dev']['sha256'] = 'a' * 64
            handoff.PINS.write_text(json.dumps(data))
            with self.assertRaisesRegex(handoff.Stop, 'APPROVED_SIF'):
                prepare(g, s, out)
            with self.assertRaisesRegex(handoff.Stop, 'CURRENT_SIF'):
                prepare(g, s, out, current_sif_sha256='b' * 64)
            report = prepare(g, s, out, current_sif_sha256=sha(s))
            self.assertEqual(report['sif_source_kind'], 'EXTERNAL_CURRENT_EXPORT')
            self.assertIs(report['source_freshness_or_server_identity_certified'], False)

    def test_audited_unicode_and_trim_observations_preserve_rows_and_allow_source_manifest(self):
        # EXEC25 / exact a44 owner SourcePreflight qualifies PHP grouping.
        # The C24 test required no manifest only while this contract was unqualified.
        data = tables()
        data['inscriptions'] += [{**data['inscriptions'][0], 'ID': '2', 'DNI': quoted('é12345')},
                                 {**data['inscriptions'][0], 'ID': '3', 'DNI': quoted('abc123\t')}]
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertEqual(report['status'], 'PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED')
            self.assertEqual(report['review_counts']['DNI_NONASCII_SQL_ORDER_UNQUALIFIED'], 1)
            self.assertEqual(report['review_counts']['DNI_SQL_PHP_TRIM_DIFFERENCE'], 1)
            self.assertEqual(len(csv_rows(out, 'inscriptions')[1]), 3)
            self.assertEqual(set(r['DNI'] for r in csv_rows(out, 'inscriptions')[1]), {PRIVATE_DNI, 'é12345', 'abc123\t'})
            self.assertTrue((out / 'source-manifest.json').exists())
            self.assertEqual(report['transport_observation_counts'], report['review_counts'])
            self.assertEqual(report['transport_blocking_review_counts'], {})
            self.assertIs(report['ready_for_owner_source_preflight'], True)
            self.assertIs(report['source_quality_review_required'], True)
            self.assertIs(report['source_identity_review_required'], True)
            self.assertIs(report['material_review_required'], True)
            self.assertIs(report['owner_preflight_executed'], False)
            self.assertEqual(report['source_identity_validation_status'], 'OWNER_PREFLIGHT_NOT_EXECUTED')
            desc = json.loads((out / 'owner-reader.json').read_text())
            self.assertIsNotNone(desc['command_template'])
            self.assertEqual(desc['source_manifest_path'], '{handoff_dir}/source-manifest.json')
            self.assertIs(desc['invocation_allowed'], False)
            self.assertIs(desc['command_enabled'], False)
            for gate in ('ready_for_import', 'eligible_for_import', 'application_allowed'):
                self.assertIs(desc[gate], False)
                self.assertIs(report[gate], False)

    def test_ascii_php_group_order_and_numeric_ids_preserve_source_spelling(self):
        data = tables()
        data['inscriptions'] = [{**data['inscriptions'][0], 'ID': '10', 'DNI': "' abc123 '"},
                                {**data['inscriptions'][0], 'ID': '2', 'DNI': "'ABC123'"}]
        with fixture(data) as (_, g, s, out):
            prepare(g, s, out)
            rows = csv_rows(out, 'inscriptions')[1]
            self.assertEqual([r['ID'] for r in rows], ['2', '10'])
            self.assertEqual([r['DNI'] for r in rows], ['ABC123', ' abc123 '])

    def test_duplicate_numeric_keys_are_preserved_and_withhold_owner_manifest(self):
        data = tables()
        data['inscriptions'].append({**data['inscriptions'][0], 'ID': "'0001'"})
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertEqual(report['row_counts']['inscriptions']['duplicate_key_groups'], 1)
            self.assertEqual(len(csv_rows(out, 'inscriptions')[1]), 2)
            self.assertFalse((out / 'source-manifest.json').exists())
            self.assertIs(report['ready_for_owner_source_preflight'], False)
            self.assertIn('DUPLICATE_SOURCE_KEYS_ALL_ROWS_PRESERVED', report['transport_blocking_review_counts'])

    def test_relation_filter_preserves_excluded_rows_in_lossless_sidecar(self):
        data = tables()
        data['relations'].append({**data['relations'][0], 'ID': '2', 'SOURCE_TYPE': "'RECTIFICATIVA'"})
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertEqual(len(csv_rows(out, 'relations')[1]), 1)
            self.assertEqual(report['row_counts']['relations']['excluded_rows'], 1)
            raw = [json.loads(line) for line in (out / 'source-literals.jsonl').read_text().splitlines()]
            excluded = [r for r in raw if not r['included_in_owner_csv']]
            self.assertEqual(excluded[0]['source_sql_literals']['SOURCE_TYPE'], "'RECTIFICATIVA'")

    def test_potential_case_padspace_or_unicode_sql_matches_never_silently_disappear(self):
        for token in ("'inscripcio'", "'INSCRIPCIO '", "'İNSCRIPCIO'"):
            with self.subTest(token=token):
                data = tables()
                data['relations'][0]['SOURCE_TYPE'] = token
                with fixture(data) as (_, g, s, out):
                    with self.assertRaisesRegex(handoff.Stop, 'COLLATION_UNSUPPORTED'):
                        prepare(g, s, out)
                    self.assertFalse(out.exists())

    def test_unknown_escapes_and_sql_modes_block_before_output(self):
        data = tables()
        data['inscriptions'][0]['CURS'] = "'x\\q'"
        with fixture(data) as (_, g, s, out):
            with self.assertRaisesRegex(handoff.Stop, 'ESCAPE_UNSUPPORTED'):
                prepare(g, s, out)
            self.assertFalse(out.exists())
        with fixture(mode='NO_BACKSLASH_ESCAPES') as (_, g, s, out):
            with self.assertRaisesRegex(handoff.Stop, 'SQL_MODE_UNSUPPORTED'):
                prepare(g, s, out)
            self.assertFalse(out.exists())

    def test_expression_instead_of_scalar_is_rejected(self):
        data = tables()
        data['payments'][0]['IMPORT'] = 'NOW()'
        with fixture(data) as (_, g, s, out):
            with self.assertRaises(source_errors()):
                prepare(g, s, out)
            self.assertFalse(out.exists())

    def test_incomplete_columns_or_undeclared_unrelated_table_are_rejected(self):
        for mutation in ('missing', 'unrelated', 'duplicate_create'):
            with self.subTest(mutation=mutation), fixture() as (_, g, s, out):
                text = s.read_text()
                if mutation == 'missing':
                    text = text.replace('`DATA_EMISSIO` varchar', '`OTHER` varchar')
                elif mutation == 'unrelated':
                    text += 'INSERT INTO `unknown` (`ID`) VALUES\n(1);\n'
                else:
                    text += 'CREATE TABLE `factura` (\n  `ID` int\n) ENGINE=InnoDB;\n'
                s.write_text(text)
                pin = json.loads(handoff.PINS.read_text())
                pin['sources']['sif_dev']['sha256'] = sha(s)
                handoff.PINS.write_text(json.dumps(pin))
                with self.assertRaises(source_errors()):
                    prepare(g, s, out)
                self.assertFalse(out.exists())

    def test_symlink_input_output_or_output_ancestor_is_rejected(self):
        with fixture() as (root, g, s, out):
            link = root / 'link.sql'
            link.symlink_to(g)
            with self.assertRaises(handoff.Stop):
                prepare(link, s, out)
            parent = root / 'link-dir'
            parent.symlink_to(root, target_is_directory=True)
            with self.assertRaises(handoff.Stop):
                prepare(g, s, parent / 'new-output')
            self.assertFalse(out.exists())

    def test_source_or_code_drift_during_read_does_not_publish_output(self):
        with fixture() as (_, g, s, out):
            original = handoff.source.stream_dump_rows

            def changed(*args, **kwargs):
                yield from original(*args, **kwargs)
                g.write_text(g.read_text() + '\n')

            with patch.object(handoff.source, 'stream_dump_rows', changed):
                with self.assertRaisesRegex(handoff.Stop, 'SOURCE_OR_CODE_CHANGED'):
                    prepare(g, s, out)
            self.assertFalse(out.exists())

    def test_byte_limits_block_before_private_output(self):
        with fixture() as (_, g, s, out), patch.object(handoff, 'MAX_LITERAL_BYTES', 2):
            with self.assertRaisesRegex(handoff.Stop, 'BYTE_LIMIT'):
                prepare(g, s, out)
            self.assertFalse(out.exists())

    def test_source_drift_during_publication_never_leaves_an_accepted_manifest(self):
        with fixture() as (_, g, s, out):
            original = handoff.source.sha256
            changed = False

            def changing_hash(path):
                nonlocal changed
                if Path(path) == g and out.exists() and not changed:
                    changed = True
                    g.write_text(g.read_text() + '\n')
                return original(path)

            with patch.object(handoff.source, 'sha256', changing_hash):
                with self.assertRaisesRegex(handoff.Stop, 'SOURCE_OR_CODE_CHANGED'):
                    prepare(g, s, out)
            self.assertFalse((out / 'source-manifest.json').exists())

    def test_contract_drift_is_rejected_before_output(self):
        with fixture() as (_, g, s, out), patch.object(handoff, 'CONTRACT_SHA256', '0' * 64):
            with self.assertRaisesRegex(handoff.Stop, 'CONTRACT_CHANGED'):
                prepare(g, s, out)
            self.assertFalse(out.exists())

    def test_source_change_after_atomic_owner_manifest_invalidates_own_marker(self):
        with fixture() as (_, g, s, out):
            original = handoff.source.sha256
            changed = False

            def changing_hash(path):
                nonlocal changed
                if Path(path) == g and (out / 'source-manifest.json').exists() and not changed:
                    changed = True
                    g.write_text(g.read_text() + '\n')
                return original(path)

            with patch.object(handoff.source, 'sha256', changing_hash):
                with self.assertRaisesRegex(handoff.Stop, 'SOURCE_OR_CODE_CHANGED'):
                    prepare(g, s, out)
            self.assertTrue(changed)
            self.assertFalse((out / 'source-manifest.json').exists())

    def test_atomic_marker_link_failure_cannot_publish_accepted_inputs(self):
        with fixture() as (_, g, s, out), patch.object(handoff.os, 'link', side_effect=OSError('SYNTHETIC_IO_FAILURE')):
            with self.assertRaises(OSError):
                prepare(g, s, out)
            self.assertFalse((out / 'source-manifest.json').exists())
            self.assertFalse((out / 'handoff-report.json').exists())

    def test_fractional_cent_malformed_nonfinite_and_huge_amounts_preserve_value_in_review(self):
        for amount in ('10.231', "'NaN'", "'Infinity'", "'1e99999999'", "' 10.23 '"):
            with self.subTest(amount=amount):
                data = tables()
                data['payments'][0]['IMPORT'] = amount
                with fixture(data) as (_, g, s, out):
                    report = prepare(g, s, out)
                    self.assertFalse(report['owner_manifest_written'])
                    self.assertFalse(report['ready_for_owner_source_preflight'])
                    self.assertTrue(report['transport_blocking_review_counts'])
                    self.assertEqual(csv_rows(out, 'payments')[1][0]['IMPORT'], handoff._cell(amount))
                    self.assertFalse((out / 'source-manifest.json').exists())

    def test_bounded_numeric_exponents_expand_without_float_or_rounding(self):
        data = tables()
        data['payments'][0]['IMPORT'] = "'1.02300e1'"
        with fixture(data) as (_, g, s, out):
            s.write_text(s.read_text().replace('`IMPORT` varchar(255)', '`IMPORT` decimal(12,2)'))
            pin = json.loads(handoff.PINS.read_text())
            pin['sources']['sif_dev']['sha256'] = sha(s)
            handoff.PINS.write_text(json.dumps(pin))
            report = prepare(g, s, out)
            self.assertTrue(report['owner_manifest_written'])
            self.assertEqual(csv_rows(out, 'payments')[1][0]['IMPORT'], '10.23')

    def test_exponents_in_text_columns_are_review_without_guessing_numeric_authority(self):
        data = tables()
        data['payments'][0]['IMPORT'] = "'1e1'"
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertFalse(report['owner_manifest_written'])
            self.assertEqual(csv_rows(out, 'payments')[1][0]['IMPORT'], '1e1')

    def test_only_two_qualified_observation_codes_are_nonblocking_unknown_codes_still_block(self):
        review = {'DNI_NONASCII_SQL_ORDER_UNQUALIFIED': 5, 'DNI_SQL_PHP_TRIM_DIFFERENCE': 1,
                  'DNI_UNKNOWN_FUTURE_REVIEW': 1, 'UNKNOWN_FUTURE_REVIEW': 1,
                  'SOURCE_MONEY_FRACTIONAL_CENT_REQUIRES_REVIEW': 2,
                  'DUPLICATE_SOURCE_KEYS_ALL_ROWS_PRESERVED': 1}
        self.assertEqual(handoff._transport_blocking_counts(review),
                         {'DNI_UNKNOWN_FUTURE_REVIEW': 1, 'UNKNOWN_FUTURE_REVIEW': 1,
                          'SOURCE_MONEY_FRACTIONAL_CENT_REQUIRES_REVIEW': 2,
                          'DUPLICATE_SOURCE_KEYS_ALL_ROWS_PRESERVED': 1})
        qualified_codes = {'DNI_NONASCII_SQL_ORDER_UNQUALIFIED', 'DNI_SQL_PHP_TRIM_DIFFERENCE'}
        self.assertEqual(handoff.DNI_TRANSPORT_OBSERVATIONS, qualified_codes)
        self.assertEqual(set(handoff._contract()['transport_qualification']['nonblocking_observation_codes']),
                         qualified_codes)

    def test_identity_observation_does_not_hide_a_duplicate_source_transport_block(self):
        data = tables()
        data['inscriptions'][0]['DNI'] = quoted('é12345')
        data['inscriptions'].append({**data['inscriptions'][0]})
        with fixture(data) as (_, g, s, out):
            report = prepare(g, s, out)
            self.assertEqual(report['transport_observation_counts']['DNI_NONASCII_SQL_ORDER_UNQUALIFIED'], 2)
            self.assertEqual(report['transport_blocking_review_counts'], {'DUPLICATE_SOURCE_KEYS_ALL_ROWS_PRESERVED': 1})
            self.assertFalse(report['ready_for_owner_source_preflight'])
            self.assertFalse((out / 'source-manifest.json').exists())

    def test_cli_zero_means_prepared_source_inputs_with_identity_review_not_import(self):
        from contextlib import redirect_stdout
        data = tables()
        data['inscriptions'][0]['DNI'] = quoted('é12345')
        with fixture(data) as (_, g, s, out):
            stream = io.StringIO()
            with redirect_stdout(stream):
                code = handoff.main(['--gestio-dump', str(g), '--sif-snapshot', str(s),
                                     '--expected-gestio-sha256', sha(g), '--expected-sif-sha256', sha(s),
                                     '--out-private', str(out)])
            report = json.loads(stream.getvalue())
            self.assertEqual(code, 0)
            self.assertEqual(report['status'], 'PREPARED_OWNER_SOURCE_INPUTS_DATA_REVIEW_REQUIRED')
            self.assertTrue(report['ready_for_owner_source_preflight'])
            self.assertTrue(report['source_identity_review_required'])
            self.assertFalse(report['ready_for_import'])

    def test_cli_two_still_blocks_fractional_cent_even_with_identity_observation(self):
        from contextlib import redirect_stdout
        data = tables()
        data['inscriptions'][0]['DNI'] = quoted('é12345')
        data['payments'][0]['IMPORT'] = '10.231'
        with fixture(data) as (_, g, s, out):
            stream = io.StringIO()
            with redirect_stdout(stream):
                code = handoff.main(['--gestio-dump', str(g), '--sif-snapshot', str(s),
                                     '--expected-gestio-sha256', sha(g), '--expected-sif-sha256', sha(s),
                                     '--out-private', str(out)])
            report = json.loads(stream.getvalue())
            self.assertEqual(code, 2)
            self.assertFalse(report['ready_for_owner_source_preflight'])
            self.assertFalse((out / 'source-manifest.json').exists())


def source_errors():
    return (handoff.Stop, handoff.source.Stop, handoff.schema.Stop, handoff.scalar.Stop)


if __name__ == '__main__':
    unittest.main()
