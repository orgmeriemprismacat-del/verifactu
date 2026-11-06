"""Unified offline postflight: real child reconcilers and synthetic exports only.

Only the original-snapshot pin file is substituted for synthetic originals.
The SQL parsers, row comparators, relationship evidence and RBAC analyzer run
normally. No database, grant generator, owner runtime or live FK collector runs.
"""
from contextlib import ExitStack, redirect_stderr, redirect_stdout
import copy
import hashlib
import io
import json
import os
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import prepare_four_db_migration as pipeline
import reconcile_current_copy_targets as copies
import reconcile_current_references as references
import reconcile_administrative_invoice_history as administrative
import finalize_web_data_migration as finalizer
from test_reconcile_nonfiscal_source_lineage import source as lineage_fixture


def digest(path):
    return hashlib.sha256(Path(path).read_bytes()).hexdigest()


def _merge_columns(target, additions):
    for table, columns in additions.items():
        target[table] = list(dict.fromkeys([*target.get(table, ()), *columns]))


def _dump(path, tables, records, *, schema, primary=None, intra=False):
    """Render complete synthetic CREATE/INSERT exports; never execute SQL."""
    output = ['-- Database: `' + schema + '`\n', 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";\n']
    for table, columns in sorted(tables.items()):
        output.append('CREATE TABLE `' + table + '` (\n')
        definitions = []
        for column in columns:
            # The canonical RBAC adapter requires these physical types; other
            # fixture columns use text without authorizing type coercion.
            integer = intra and column not in pipeline.current_rbac.TEXT_FIELDS \
                and column not in ('PASSWORD', 'VALOR', 'NOM', 'DATAI', 'DATAF')
            definitions.append('  `' + column + '` ' + ('int' if integer else 'varchar(200)') + ' NULL')
        output.append(',\n'.join(definitions) + '\n) ENGINE=InnoDB;\n')
        if primary and table in primary:
            output.append('ALTER TABLE `' + table + '`\n  ADD PRIMARY KEY (' +
                          ','.join('`' + column + '`' for column in primary[table]) + ');\n')
        rows = records.get(table, [])
        if rows:
            output.append('INSERT INTO `' + table + '` (' +
                          ', '.join('`' + column + '`' for column in columns) + ') VALUES\n')
            for index, row in enumerate(rows):
                output.append('(' + ', '.join(row.get(column, 'NULL') for column in columns) +
                              (');\n' if index == len(rows) - 1 else '),\n'))
    path.write_text(''.join(output), encoding='utf8')
    path.chmod(0o600)


def make_fixture(root):
    """Shared real-child fixture for tests and independent private replay."""
    ownership = json.loads(copies.PK_MAP.read_text())['target_primary_keys']
    web = {table: list(columns) for table, columns in ownership['web_dev'].items()}
    admin = {table: list(columns) for table, columns in ownership['gestio_dev'].items()
             if table not in copies.commercial.LEGACY_OUT_OF_SCOPE}
    _merge_columns(web, {table: references.lineage.TECHNICAL_FIELDS[table]
                         for table in references.lineage.TABLES_WEB})
    _merge_columns(web, {'inscripcions': ('NOM',), 'params': ('VALOR',),
                         'fact_rels': ('FACTURA_RELACIONADA', 'SIF_UUID_FACTURA')})
    admin['factures'] = list(administrative.material.INVOICE_COLUMNS)
    legacy = copy.deepcopy(web)
    _merge_columns(legacy, admin)
    internal = {table: ['ID'] for table in copies.intra.ALL}
    _merge_columns(internal, pipeline.current_rbac.TABLES)
    _merge_columns(internal, {'usuaris': ('PASSWORD',), 'params': ('VALOR',),
                              'motiu_canvi': references.lineage.TECHNICAL_FIELDS['motiu_canvi']})
    _merge_columns(internal, references.lineage.INTRA_ENTITY_FIELDS)
    fiscal = {'factura': ['UUID_FACTURA'],
              'fact_rels': ['UUID_FACTURA', 'FACTURA_RELACIONADA', 'SOURCE_TYPE', 'SOURCE_ID'],
              'factura_linia': ['UUID_FACTURA', 'SOURCE_TYPE', 'SOURCE_ID']}
    _merge_columns(fiscal, administrative.ALIAS_COLUMNS)
    academic = lineage_fixture()
    for row in academic['inscripcions']:
        row['NOM'] = "'PRIVATE_SYNTHETIC_STUDENT'"
    academic['params'] = [{'ID': '91', 'VALOR': "'PRIVATE_SYNTHETIC_CONFIG'"}]
    invoice = {column: 'NULL' for column in administrative.material.INVOICE_COLUMNS}
    invoice.update(id='81', num="'ARCHIVE/81'", **{'import': '10.00'})
    academic['factures'] = [invoice]
    intra_rows = {'rols': [{'ID': '0'}],
        'usuaris': [{'ID': '7', 'ROLS': "'0'", 'PASSWORD': "'PRIVATE_SYNTHETIC_PASSWORD'"}],
        'apartats': [{'ID': '11', 'ROLS_VISUALITZAR': "'0'", 'ROLS_EDITAR': "''", 'ROLS_ENVIAR_MSG': 'NULL'}],
        'funcionalitats': [{'ID': '12', 'ROLS': "'0'"}],
        'params': [{'ID': '9', 'VALOR': "'PRIVATE_SYNTHETIC_CONFIG'"}],
        'motiu_canvi': [{'ID': '8', 'ID_INSC': '1'}],
        'entitats': [{'ID': '21', 'ID_RESP': '7'}],
        'entitats_resp': [{'ID': '22', 'ID_RESP': '7',
                          'DATAI': "'2026-01-01 00:00:00'", 'DATAF': 'NULL'}]}
    canonical_names = json.loads((pipeline.HERE / 'source_snapshots_2026_10_29.json').read_text())['sources']
    originals = {key: root / canonical_names[key]['filename']
                 for key in ('legacy_gestio', 'intranet_original')}
    targets = {key: root / ('current_' + key + '.sql')
               for key in ('web_dev', 'gestio_dev', 'intra_dev', 'sif_dev')}
    _dump(originals['legacy_gestio'], legacy, academic, schema='gestio')
    _dump(targets['web_dev'], web, academic, schema='web_dev')
    _dump(targets['gestio_dev'], admin, academic, schema='gestio_dev')
    _dump(originals['intranet_original'], internal, intra_rows, schema='intranet_prisma', intra=True)
    current_intra = copy.deepcopy(intra_rows)
    current_intra['usuaris'][0]['PASSWORD'] = "''"
    current_intra['params'][0]['VALOR'] = "''"
    _dump(targets['intra_dev'], internal, current_intra, schema='intra_dev',
          primary=pipeline.current_rbac.PRIMARY, intra=True)
    _dump(targets['sif_dev'], fiscal, {}, schema='sif_dev')
    pins = root / 'synthetic_original_pins.json'
    pins.write_text(json.dumps({'sources': {key: {'filename': path.name, 'sha256': digest(path)}
                                           for key, path in originals.items()}}))
    pins.chmod(0o600)
    manifest = root / 'current_targets.json'
    manifest.write_text(json.dumps({'format': 'PRISMA_CURRENT_TARGET_EXPORTS_V1',
        'targets': {key: {'path': path.name, 'sha256': digest(path)} for key, path in targets.items()}}))
    manifest.chmod(0o600)
    return {'originals': originals, 'targets': targets, 'pins': pins, 'manifest': manifest,
            'tables': {'web': web, 'admin': admin, 'legacy': legacy, 'intra': internal},
            'academic': academic, 'intra_rows': current_intra}


class UnifiedCurrentPostflight(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.fixture = make_fixture(self.root)
        self.stack = self.enterContext(ExitStack())
        for module, attr in ((pipeline, 'POSTFLIGHT_PINS'), (copies, 'PINS'),
                             (references, 'PINS'), (administrative, 'PINS')):
            self.stack.enter_context(patch.object(module, attr, self.fixture['pins']))
        # Fail closed if this offline workflow reaches an execution interface.
        for owner, name in ((pipeline.batches, 'process'), (pipeline.declared_fk, 'collect'),
                            (pipeline.current_rbac.rbac, 'generate_sql')):
            self.stack.enter_context(patch.object(owner, name,
                side_effect=AssertionError('Execution forbidden in offline postflight')))
        self.stack.enter_context(patch.object(socket.socket, 'connect',
            side_effect=AssertionError('No sockets in offline postflight')))
        self.stack.enter_context(patch.object(socket, 'create_connection',
            side_effect=AssertionError('No sockets in offline postflight')))
        self.out = self.root / 'postflight'

    def run_postflight(self, **kwargs):
        # Current PHP evidence must be selected explicitly. The immutable C43
        # checkout has no source overlay and retains the previous default tests.
        source_profile=next(path for path in (pipeline.table_plan.CURRENT_C51_PROFILE_FILE,pipeline.table_plan.CURRENT_C50_PROFILE_FILE,
            pipeline.table_plan.CURRENT_C46_PROFILE_FILE,pipeline.table_plan.CURRENT_C45_PROFILE_FILE) if path.is_file())
        if source_profile.is_file():
            kwargs.setdefault('source_profile',json.loads(source_profile.read_text())['profile'])
            kwargs.setdefault('source_profile_sha256',digest(source_profile))
        return pipeline.postflight(self.fixture['originals'], self.fixture['targets'],
            {key: digest(path) for key, path in self.fixture['targets'].items()}, self.out,
            current_manifest=self.fixture['manifest'],
            expected_manifest_sha256=digest(self.fixture['manifest']), **kwargs)

    def repin_manifest(self):
        data = json.loads(self.fixture['manifest'].read_text())
        for key, path in self.fixture['targets'].items():
            data['targets'][key]['sha256'] = digest(path)
        self.fixture['manifest'].write_text(json.dumps(data))

    def test_real_children_compose_all_four_targets_without_execution_or_go(self):
        before = {name: digest(path) for name, path in
                  {**self.fixture['originals'], **self.fixture['targets']}.items()}
        report = self.run_postflight()
        self.assertEqual(report['format'], 'PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1')
        self.assertTrue(report['review_required'])
        self.assertTrue(report['copies']['all_copied_rows_reconciled'])
        self.assertGreater(report['copies']['totals']['matching_rows'], 0)
        self.assertEqual(report['copies']['totals']['missing_rows'], 0)
        self.assertEqual(report['administrative_history']['totals']['matching_rows'], 1)
        self.assertTrue(report['administrative_history']['review_required'])
        self.assertTrue(report['references']['review_required'])
        self.assertEqual(report['references']['current_web_sif_references']['status'],
                         'EXPLICIT_REFERENCE_DIAGNOSTIC_PREPARED')
        self.assertEqual(report['references']['intra_entity_temporal_references']['status'],
                         'NOT_ASSESSED_EXPLICIT_AS_OF_REQUIRED')
        self.assertEqual(report['rbac']['status'], 'RBAC_STRICT_ANALYSIS_PREPARED_REVIEW_REQUIRED')
        self.assertGreater(sum(report['rbac']['missing_rows'].values()), 0)
        for name in ('application_allowed', 'ready_for_cutover', 'historical_reconciliation_complete'):
            self.assertIs(report[name], False)
        self.assertTrue(report['no_connections_made'])
        self.assertFalse(report['declared_fk_postflight_requirements']['full_reference_orphan_postflight_complete'])
        self.assertEqual(before, {name: digest(path) for name, path in
                                 {**self.fixture['originals'], **self.fixture['targets']}.items()})
        marker = self.out / 'postflight_report.json'
        self.assertEqual(marker.stat().st_mode & 0o777, 0o600)
        self.assertFalse((self.out / 'preparation_report.json').exists())
        self.assertFalse((self.out / '.postflight-report.pending').exists())
        self.assertFalse((self.out / 'batches').exists())
        self.assertEqual(json.loads(marker.read_text()), report)
        for name, item in report['generated_artifacts']['files'].items():
            self.assertEqual(digest(self.out / name), item['sha256'])
            self.assertEqual((self.out / name).stat().st_size, item['bytes'])

    def test_present_row_real_difference_and_target_only_row_are_retained(self):
        current = copy.deepcopy(self.fixture['academic'])
        current['inscripcions'][0]['NOM'] = "'PRIVATE_TARGET_CHANGED'"
        current['inscripcions'].append(dict(current['inscripcions'][0], ID='3'))
        target = self.fixture['targets']['web_dev']
        _dump(target, self.fixture['tables']['web'], current, schema='web_dev')
        self.repin_manifest()
        before = target.read_bytes()
        report = self.run_postflight()
        self.assertEqual(report['copies']['totals']['divergent_rows'], 1)
        self.assertEqual(report['copies']['totals']['target_only_rows'], 1)
        self.assertEqual(report['copies']['totals']['missing_rows'], 0)
        self.assertFalse(report['copies']['all_copied_rows_reconciled'])
        self.assertTrue(report['review_required'])
        self.assertEqual(target.read_bytes(), before)

    def test_strict_unknown_rbac_tokens_return_generic_review_without_ids(self):
        rows = copy.deepcopy(self.fixture['intra_rows'])
        rows['usuaris'][0]['ROLS'] = "'0||987654321'"
        _dump(self.fixture['targets']['intra_dev'], self.fixture['tables']['intra'], rows,
              schema='intra_dev', primary=pipeline.current_rbac.PRIMARY, intra=True)
        self.repin_manifest()
        report = self.run_postflight()
        self.assertEqual(report['rbac']['status'], 'RBAC_REVIEW_REQUIRED')
        self.assertIsNone(report['rbac']['summary'])
        self.assertIsNone(report['rbac']['missing_rows'])
        self.assertNotIn('987654321', json.dumps(report['rbac']))
        self.assertTrue(report['review_required'])

    def test_explicit_temporal_as_of_reuses_diagnostic_without_timezone_inference(self):
        report = self.run_postflight(intra_as_of='2026-10-31 12:00:00')
        temporal = report['references']['intra_entity_temporal_references']
        self.assertEqual(temporal['status'], 'PHP_REFERENCE_DIAGNOSTIC_PREPARED_REVIEW_ONLY')
        self.assertEqual(temporal['as_of_literal'], '2026-10-31 12:00:00')
        self.assertEqual(temporal['timezone_authority'], 'NOT_ASSERTED_DATETIME_LITERAL_COMPARISON')
        self.assertIsNone(report['references']['physical_fk_orphan_counts'])

    def test_manifest_requires_exact_four_target_set_and_explicit_hashes(self):
        original = json.loads(self.fixture['manifest'].read_text())
        variants = []
        missing = copy.deepcopy(original); del missing['targets']['sif_dev']; variants.append(missing)
        extra = copy.deepcopy(original); extra['unexpected'] = True; variants.append(extra)
        bad = copy.deepcopy(original); bad['targets']['web_dev']['sha256'] = 'bad'; variants.append(bad)
        extra_target = copy.deepcopy(original); extra_target['targets']['other'] = {}; variants.append(extra_target)
        for data in variants:
            with self.subTest(data=data):
                self.fixture['manifest'].write_text(json.dumps(data))
                with self.assertRaises(Exception):
                    pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
                self.assertFalse(self.out.exists())

    def test_manifest_wrong_external_digest_and_duplicate_json_key_block(self):
        with self.assertRaises(Exception):
            pipeline.load_current_targets_manifest(self.fixture['manifest'], '0' * 64)
        data = self.fixture['manifest'].read_text()
        self.fixture['manifest'].write_text(data.replace('"format":', '"format":"ignored","format":', 1))
        with self.assertRaises(Exception):
            pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
        self.assertFalse(self.out.exists())

    def test_manifest_absolute_and_parent_traversal_paths_block(self):
        original = json.loads(self.fixture['manifest'].read_text())
        for value in ('../current_web_dev.sql', str(self.fixture['targets']['web_dev'])):
            with self.subTest(value=value):
                changed = copy.deepcopy(original)
                changed['targets']['web_dev']['path'] = value
                self.fixture['manifest'].write_text(json.dumps(changed))
                with self.assertRaises(Exception):
                    pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
                self.assertFalse(self.out.exists())

    def test_symlink_and_hardlinked_current_exports_block_before_output(self):
        original = json.loads(self.fixture['manifest'].read_text())
        target = self.fixture['targets']['web_dev']
        for kind in ('symlink', 'hardlink'):
            with self.subTest(kind=kind):
                alias = self.root / ('alias-' + kind + '.sql')
                if kind == 'symlink': alias.symlink_to(target)
                else: os.link(target, alias)
                changed = copy.deepcopy(original)
                changed['targets']['web_dev']['path'] = alias.name
                self.fixture['manifest'].write_text(json.dumps(changed))
                try:
                    with self.assertRaises(Exception):
                        pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
                finally:
                    alias.unlink()
                self.assertFalse(self.out.exists())

    def test_changed_original_bytes_are_not_adopted(self):
        with self.fixture['originals']['legacy_gestio'].open('a') as stream:
            stream.write('-- changed original\n')
        with self.assertRaises(Exception): self.run_postflight()
        self.assertFalse(self.out.exists())

    def test_api_also_requires_external_manifest_and_sha(self):
        hashes = {key: digest(path) for key, path in self.fixture['targets'].items()}
        with self.assertRaises(Exception):
            pipeline.postflight(self.fixture['originals'], self.fixture['targets'], hashes, self.out)
        self.assertFalse(self.out.exists())

    def test_same_input_file_for_two_target_roles_is_rejected(self):
        data = json.loads(self.fixture['manifest'].read_text())
        data['targets']['sif_dev'] = dict(data['targets']['web_dev'])
        self.fixture['manifest'].write_text(json.dumps(data))
        with self.assertRaises(Exception):
            pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
        self.assertFalse(self.out.exists())

    def test_manifest_and_api_current_targets_must_agree(self):
        changed = dict(self.fixture['targets'])
        extra = self.root / 'alternate_web.sql'
        extra.write_bytes(changed['web_dev'].read_bytes())
        changed['web_dev'] = extra
        with self.assertRaises(Exception):
            pipeline.postflight(self.fixture['originals'], changed,
                {key: digest(path) for key, path in changed.items()}, self.out,
                current_manifest=self.fixture['manifest'],
                expected_manifest_sha256=digest(self.fixture['manifest']))
        self.assertFalse(self.out.exists())

    def test_partial_current_export_is_fatal_without_success_marker(self):
        target = self.fixture['targets']['sif_dev']
        target.write_text('-- incomplete SIF export\n')
        self.repin_manifest()
        with self.assertRaises(Exception): self.run_postflight()
        self.assertFalse((self.out / 'postflight_report.json').exists())

    def test_input_mutation_between_real_children_leaves_partial_without_final_marker(self):
        real = administrative.reconcile
        def changed(*args, **kwargs):
            report = real(*args, **kwargs)
            path = self.fixture['targets']['web_dev']
            path.write_text(path.read_text() + '-- changed after comparison\n')
            return report
        with patch.object(administrative, 'reconcile', side_effect=changed), self.assertRaises(Exception):
            self.run_postflight()
        self.assertTrue(self.out.exists())
        self.assertFalse((self.out / 'postflight_report.json').exists())

    def test_early_bound_commercial_delta_change_is_not_rehashed_as_authority(self):
        real = copies.reconcile
        changed = []
        def reconcile(*args, **kwargs):
            callback = kwargs['on_output']
            def mutate(stage, report):
                callback(stage, report)
                if stage == 'commercial':
                    # The valid control has no missing commercial rows; mutate
                    # its producer report after that report has been bound.
                    path = next(self.out.rglob('commercial_diagnostic/delta_report.json'))
                    path.write_text(path.read_text() + ' ')
                    changed.append(path)
            kwargs['on_output'] = mutate
            return real(*args, **kwargs)
        with patch.object(copies, 'reconcile', side_effect=reconcile), self.assertRaises(Exception):
            self.run_postflight()
        self.assertEqual(len(changed), 1)
        self.assertTrue(changed[0].exists())
        self.assertFalse((self.out / 'postflight_report.json').exists())

    def test_late_artifact_mutation_withdraws_only_owned_final_marker(self):
        real = pipeline.publish_preparation_report
        mutated = []
        def publish(output, summary, guard, **kwargs):
            calls = 0
            def checked():
                nonlocal calls
                calls += 1
                if calls == 2:
                    name = next(iter(summary['generated_artifacts']['files']))
                    path = Path(output) / name
                    path.write_bytes(path.read_bytes() + b' ')
                    mutated.append(path)
                return guard()
            return real(output, summary, checked, **kwargs)
        with patch.object(pipeline, 'publish_preparation_report', side_effect=publish), self.assertRaises(Exception):
            self.run_postflight()
        self.assertEqual(len(mutated), 1)
        self.assertTrue(mutated[0].exists())
        self.assertFalse((self.out / 'postflight_report.json').exists())

    def test_postflight_marker_profile_preserves_default_preparation_behavior(self):
        for profile, name, pending in (('preparation', 'preparation_report.json', '.preparation-report.pending'),
                                       ('postflight', 'postflight_report.json', '.postflight-report.pending')):
            with self.subTest(profile=profile):
                root = pipeline.private_io.directory(self.root / profile)
                binding = pipeline.GeneratedOutputBinding(root, publication_profile=profile)
                report = {'format': 'TEST_' + profile, 'generated_artifacts': binding.report()}
                pipeline.publish_preparation_report(root, report,
                    lambda: binding.verify(publication=True), publication_profile=profile)
                self.assertTrue((root / name).is_file())
                self.assertFalse((root / pending).exists())
                self.assertEqual(json.loads((root / name).read_text()), report)
        with self.assertRaises(Exception):
            pipeline.GeneratedOutputBinding(self.root, publication_profile='../foreign')

    def test_existing_foreign_postflight_marker_or_pending_is_not_overwritten(self):
        for name in ('postflight_report.json', '.postflight-report.pending'):
            with self.subTest(name=name):
                root = pipeline.private_io.directory(self.root / ('foreign-' + name))
                marker = root / name
                marker.write_text('FOREIGN_MARKER')
                before = marker.read_bytes()
                with self.assertRaises(Exception):
                    pipeline.publish_preparation_report(root, {'ok': True}, lambda: None,
                                                        publication_profile='postflight')
                self.assertEqual(marker.read_bytes(), before)

    def test_postflight_report_cannot_authorize_the_existing_web_finalizer(self):
        from test_web_data_finalization import fixture_package
        root = self.root / 'existing-web-package'
        root.mkdir(mode=0o700)
        bundle = fixture_package(root)
        # The actual existing preparation fixture is a valid pure control.
        control = finalizer.package_binding(bundle)
        self.assertEqual(control['web_row_count'], 3)
        report = self.run_postflight()
        with self.assertRaisesRegex(finalizer.Stop, 'PREPARATION_REPORT_NOT_BOUND'):
            finalizer.package_binding(bundle, self.out / 'postflight_report.json')
        # Even a matching batch digest does not change the postflight format
        # into preparation/application authority.
        forged = dict(report, batch_manifest_sha256=control['batch_manifest_sha256'])
        path = self.root / 'postflight-with-batch-digest.json'
        path.write_text(json.dumps(forged))
        with self.assertRaisesRegex(finalizer.Stop, 'PREPARATION_REPORT_NOT_BOUND'):
            finalizer.package_binding(bundle, path)

    def test_current_manifest_loader_returns_only_explicit_bound_exports(self):
        result = pipeline.load_current_targets_manifest(self.fixture['manifest'], digest(self.fixture['manifest']))
        self.assertEqual(result['targets'], self.fixture['targets'])
        self.assertEqual(result['hashes'], {key: digest(path) for key, path in self.fixture['targets'].items()})
        self.assertEqual(result['manifest_path'], self.fixture['manifest'])
        self.assertEqual(result['manifest_sha256'], digest(self.fixture['manifest']))

    def test_cli_reports_review_as_exit_two_without_private_values(self):
        from test_preservation_pipeline_integration import add_baselines
        add_baselines(self.fixture,self.root)
        args = ['prepare_four_db_migration.py', '--mode', 'postflight', '--source-dir', str(self.root),
            '--out-private', str(self.out), '--current-targets-manifest', str(self.fixture['manifest']),
            '--current-targets-manifest-sha256', digest(self.fixture['manifest'])]
        source_profile=next(path for path in (pipeline.table_plan.CURRENT_C51_PROFILE_FILE,pipeline.table_plan.CURRENT_C50_PROFILE_FILE,
            pipeline.table_plan.CURRENT_C46_PROFILE_FILE,pipeline.table_plan.CURRENT_C45_PROFILE_FILE) if path.is_file())
        if source_profile.is_file():args+=['--source-profile',json.loads(source_profile.read_text())['profile'],'--source-profile-sha256',digest(source_profile)]
        stdout, stderr = io.StringIO(), io.StringIO()
        with patch.object(sys, 'argv', args), redirect_stdout(stdout), redirect_stderr(stderr):
            code = pipeline.main()
        self.assertEqual(code, 2)
        self.assertTrue((self.out / 'postflight_report.json').is_file(), stderr.getvalue())
        self.assertTrue(json.loads(stdout.getvalue())['review_required'])
        self.assertEqual(stderr.getvalue(), '')
        for forbidden in ('PRIVATE_SYNTHETIC', str(self.root), 'ARCHIVE/81'):
            self.assertNotIn(forbidden, stdout.getvalue())

    def test_cli_missing_manifest_is_generic_fatal_and_creates_no_output(self):
        stdout, stderr = io.StringIO(), io.StringIO()
        with patch.object(sys, 'argv', ['prepare_four_db_migration.py', '--mode', 'postflight',
                '--source-dir', str(self.root), '--out-private', str(self.out)]), \
                redirect_stdout(stdout), redirect_stderr(stderr):
            code = pipeline.main()
        self.assertEqual(code, 2)
        self.assertFalse(self.out.exists())
        self.assertNotIn(str(self.root), stdout.getvalue() + stderr.getvalue())
        self.assertNotIn('PRIVATE_SYNTHETIC', stdout.getvalue() + stderr.getvalue())

    def test_cli_rejects_partial_scope_or_owner_runtime_arguments(self):
        base = ['prepare_four_db_migration.py', '--mode', 'postflight', '--source-dir', str(self.root),
            '--out-private', str(self.out), '--current-targets-manifest', str(self.fixture['manifest']),
            '--current-targets-manifest-sha256', digest(self.fixture['manifest'])]
        for extra in (['--scope', 'intra'], ['--uc011-owner-ref', 'a' * 40]):
            with self.subTest(extra=extra):
                stdout, stderr = io.StringIO(), io.StringIO()
                with patch.object(sys, 'argv', base + extra), redirect_stdout(stdout), redirect_stderr(stderr):
                    code = pipeline.main()
                self.assertEqual(code, 2)
                self.assertFalse(self.out.exists())
                self.assertNotIn(str(self.root), stdout.getvalue() + stderr.getvalue())


if __name__ == '__main__':
    unittest.main()
