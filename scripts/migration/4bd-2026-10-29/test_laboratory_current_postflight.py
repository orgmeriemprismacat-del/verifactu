"""Explicit isolated-lab exports through the existing offline postflight.

Synthetic physical dump declarations exercise real parsers and reconcilers.
Manifest metadata never certifies a server or authorizes a database action.
"""
from contextlib import ExitStack
import copy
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
from test_unified_current_postflight import make_fixture, digest


class LaboratoryCurrentPostflight(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.root = Path(temporary.name)
        self.fixture = make_fixture(self.root)
        self.out = self.root / 'postflight'
        # These tests vary the target-export manifest, while PHP evidence comes
        # from this checkout. Qualify its named source overlay explicitly; the
        # immutable C43 checkout retains the original no-overlay default.
        self.source_options = {}
        self.source_binding = None
        for source_profile in (pipeline.table_plan.CURRENT_C51_PROFILE_FILE,pipeline.table_plan.CURRENT_C50_PROFILE_FILE,
                               pipeline.table_plan.CURRENT_C46_PROFILE_FILE,
                               pipeline.table_plan.CURRENT_C45_PROFILE_FILE):
            if source_profile.is_file():
                profile = json.loads(source_profile.read_text())['profile']
                profile_sha256 = digest(source_profile)
                self.source_options = {'source_profile': profile,
                                       'source_profile_sha256': profile_sha256}
                self.source_binding = pipeline.table_plan.current_source_profile(
                    profile, profile_sha256)
                break
        self.stack = self.enterContext(ExitStack())
        for module, attr in ((pipeline, 'POSTFLIGHT_PINS'),
                             (pipeline.copy_diagnostics, 'PINS'),
                             (pipeline.reference_diagnostics, 'PINS'),
                             (pipeline.administrative_history, 'PINS')):
            self.stack.enter_context(patch.object(module, attr, self.fixture['pins']))
        for owner, name in ((pipeline.batches, 'process'),
                            (pipeline.declared_fk, 'collect'),
                            (pipeline.current_rbac.rbac, 'generate_sql')):
            self.stack.enter_context(patch.object(owner, name,
                side_effect=AssertionError('Execution forbidden in offline laboratory postflight')))
        self.stack.enter_context(patch.object(socket.socket, 'connect',
            side_effect=AssertionError('No sockets in offline laboratory postflight')))
        self.stack.enter_context(patch.object(socket, 'create_connection',
            side_effect=AssertionError('No sockets in offline laboratory postflight')))

    def laboratory_manifest(self, *, native_header=False, same_schema=False):
        previous = json.loads(self.fixture['manifest'].read_text())
        records = {}
        for number, (name, path) in enumerate(sorted(self.fixture['targets'].items()), 1):
            physical = 'migration_lab_shared' if same_schema else 'migration_lab_fixture_' + name
            header = ('-- Host: localhost    Database: ' + physical + '\n'
                      if native_header else '-- Database: `' + physical + '`\n')
            original = '-- Database: `' + name + '`\n'
            path.write_text(path.read_text().replace(original, header))
            records[name] = {**previous['targets'][name], 'sha256': digest(path),
                'source_schema': physical,
                'server_uuid': (f'0000000{number}-1111-4111-8111-111111111111' if same_schema
                                else '11111111-1111-4111-8111-111111111111')}
        result = {'format': 'PRISMA_CURRENT_TARGET_EXPORTS_V2',
            'context': {'kind': 'ISOLATED_LABORATORY'}, 'targets': records}
        self.write_manifest(result)
        return result

    def write_manifest(self, value):
        self.fixture['manifest'].write_text(json.dumps(value))

    def load(self):
        return pipeline.load_current_targets_manifest(self.fixture['manifest'],
            digest(self.fixture['manifest']))

    def run_postflight(self):
        return pipeline.postflight(self.fixture['originals'], self.fixture['targets'],
            {name: digest(path) for name, path in self.fixture['targets'].items()}, self.out,
            current_manifest=self.fixture['manifest'],
            expected_manifest_sha256=digest(self.fixture['manifest']), **self.source_options)

    def test_v1_keeps_exact_loader_and_default_report_shape(self):
        bound = self.load()
        self.assertEqual(set(bound), {'targets', 'hashes', 'manifest_path', 'manifest_sha256'})
        with patch.object(pipeline.current_rbac, 'export_snapshot',
                          wraps=pipeline.current_rbac.export_snapshot) as export:
            report = self.run_postflight()
        self.assertNotIn('source_context', report)
        self.assertEqual(report.get('current_source_profile'), self.source_binding)
        self.assertNotIn('physical_schema', export.call_args.kwargs)
        self.assertEqual(report['rbac_export']['physical_source_schema'], 'intra_dev')

    def test_v1_rejects_new_record_or_context_fields(self):
        original = json.loads(self.fixture['manifest'].read_text())
        variants = []
        changed = copy.deepcopy(original)
        changed['context'] = {'kind': 'ISOLATED_LABORATORY'}
        variants.append(changed)
        changed = copy.deepcopy(original)
        changed['targets']['web_dev']['source_schema'] = 'migration_lab_web'
        variants.append(changed)
        for variant in variants:
            with self.subTest(variant=variant):
                self.write_manifest(variant)
                with self.assertRaises(pipeline.commercial.Stop):
                    self.load()
        self.assertFalse(self.out.exists())

    def test_v2_checks_all_declarations_and_forwards_actual_intra_schema(self):
        manifest = self.laboratory_manifest()
        with patch.object(pipeline.current_rbac, 'source_schema',
                          wraps=pipeline.current_rbac.source_schema) as declarations, \
                patch.object(pipeline.current_rbac, 'export_snapshot',
                             wraps=pipeline.current_rbac.export_snapshot) as export:
            report = self.run_postflight()
        self.assertEqual(report.get('current_source_profile'), self.source_binding)
        for name, record in manifest['targets'].items():
            self.assertIn(((self.fixture['targets'][name], record['source_schema']), {}),
                          [(call.args, call.kwargs) for call in declarations.call_args_list])
        physical = manifest['targets']['intra_dev']['source_schema']
        self.assertEqual(export.call_args.kwargs['physical_schema'], physical)
        self.assertEqual(report['rbac_export']['physical_source_schema'], physical)
        context = report['source_context']
        self.assertEqual(context['kind'], 'ISOLATED_LABORATORY')
        self.assertEqual(context['mappings'],
                         {key: value['source_schema'] for key, value in manifest['targets'].items()})
        self.assertEqual(context['source_server_uuids'],
                         {key: value['server_uuid'] for key, value in manifest['targets'].items()})
        self.assertEqual(context['physical_binding_metadata'], 'DECLARED_IN_EXTERNALLY_HASHED_MANIFEST')
        for flag in ('server_identity_certified', 'freshness_certified',
                     'hosting_verified', 'application_authorized'):
            self.assertIs(context[flag], False)
        for flag in ('freshness_or_target_server_identity_verified', 'application_allowed',
                     'ready_for_cutover', 'fiscal_import_authorized', 'rbac_permissions_reviewed'):
            self.assertIs(report[flag], False)
        self.assertTrue(report['review_required'])
        self.assertEqual(json.loads((self.out / 'postflight_report.json').read_text()), report)

    def test_v2_accepts_intact_native_mysql_host_database_declarations(self):
        manifest = self.laboratory_manifest(native_header=True)
        bound = self.load()
        self.assertEqual(bound['source_context']['mappings'],
                         {name: record['source_schema'] for name, record in manifest['targets'].items()})

    def test_v2_exact_top_context_target_and_record_keys_required(self):
        original = self.laboratory_manifest()
        variants = []
        for key in ('context', 'targets'):
            changed = copy.deepcopy(original); del changed[key]; variants.append(changed)
        changed = copy.deepcopy(original); changed['extra'] = True; variants.append(changed)
        for context in ({'kind': 'CURRENT_HOSTING'}, {'kind': 'ISOLATED_LABORATORY', 'certified': True},
                        'ISOLATED_LABORATORY', None):
            changed = copy.deepcopy(original); changed['context'] = context; variants.append(changed)
        changed = copy.deepcopy(original); del changed['targets']['sif_dev']; variants.append(changed)
        changed = copy.deepcopy(original); changed['targets']['production'] = {}; variants.append(changed)
        for key in ('path', 'sha256', 'source_schema', 'server_uuid'):
            changed = copy.deepcopy(original); del changed['targets']['web_dev'][key]; variants.append(changed)
        changed = copy.deepcopy(original); changed['targets']['web_dev']['approved'] = True; variants.append(changed)
        for index, variant in enumerate(variants):
            with self.subTest(index=index):
                self.write_manifest(variant)
                with self.assertRaises(pipeline.commercial.Stop):
                    self.load()
        self.assertFalse(self.out.exists())

    def test_v2_unsafe_physical_schema_or_noncanonical_uuid_rejected(self):
        original = self.laboratory_manifest()
        for field, values in (
            ('source_schema', ('web_dev', 'sif_dev', 'production', 'migration_lab_',
                               'migration_lab_bad-name', 'migration_lab_a;USE web_dev', '', None)),
            ('server_uuid', ('11111111111141118111111111111111',
                             '{11111111-1111-4111-8111-111111111111}',
                             'AAAAAAAA-1111-4111-8111-111111111111',
                             '11111111-1111-4111-8111-111111111111 ', '', None))):
            for value in values:
                with self.subTest(field=field, value=value):
                    changed = copy.deepcopy(original); changed['targets']['web_dev'][field] = value
                    self.write_manifest(changed)
                    with self.assertRaisesRegex(pipeline.commercial.Stop, 'PHYSICAL_BINDING_INVALID'):
                        self.load()

    def test_v2_different_servers_can_declare_same_physical_schema(self):
        manifest = self.laboratory_manifest(same_schema=True)
        bound = self.load()
        self.assertEqual(len(set(bound['source_context']['source_server_uuids'].values())), 4)
        self.assertEqual(set(bound['source_context']['mappings'].values()), {'migration_lab_shared'})
        self.assertEqual(len(manifest['targets']), 4)

    def test_v2_duplicate_physical_binding_or_inode_rejected(self):
        original = self.laboratory_manifest()
        changed = copy.deepcopy(original)
        changed['targets']['web_dev']['source_schema'] = changed['targets']['gestio_dev']['source_schema']
        self.write_manifest(changed)
        with self.assertRaisesRegex(pipeline.commercial.Stop, 'DISTINCT_PHYSICAL_BINDINGS_REQUIRED'):
            self.load()
        changed = copy.deepcopy(original)
        for key in ('path', 'sha256'):
            changed['targets']['web_dev'][key] = changed['targets']['gestio_dev'][key]
        self.write_manifest(changed)
        with self.assertRaisesRegex(pipeline.commercial.Stop, 'DISTINCT_INPUT_FILES_REQUIRED'):
            self.load()

    def test_v2_symlinks_hardlinks_and_traversal_paths_rejected(self):
        original = self.laboratory_manifest()
        target = self.fixture['targets']['web_dev']
        for kind in ('symlink', 'hardlink', 'traversal'):
            alias = self.root / ('alias_' + kind + '.sql')
            changed = copy.deepcopy(original)
            if kind == 'symlink': alias.symlink_to(target)
            elif kind == 'hardlink': os.link(target, alias)
            changed['targets']['web_dev']['path'] = '../' + target.name if kind == 'traversal' else alias.name
            self.write_manifest(changed)
            try:
                with self.subTest(kind=kind), self.assertRaises(pipeline.commercial.Stop):
                    self.load()
            finally:
                if alias.exists() or alias.is_symlink(): alias.unlink()

    def test_v2_each_actual_dump_declaration_is_required_and_exact(self):
        manifest = self.laboratory_manifest()
        for name, path in self.fixture['targets'].items():
            original = path.read_bytes()
            for declaration in ('-- no schema declaration\n', '-- Database: `migration_lab_other`\n'):
                with self.subTest(name=name, declaration=declaration):
                    path.write_text(declaration + original.decode().split('\n', 1)[1])
                    manifest['targets'][name]['sha256'] = digest(path)
                    self.write_manifest(manifest)
                    with self.assertRaisesRegex(pipeline.current_rbac.Stop, 'SOURCE_SCHEMA_DECLARATION'):
                        self.load()
            path.write_bytes(original)
            manifest['targets'][name]['sha256'] = digest(path)
        self.assertFalse(self.out.exists())

    def test_v2_context_or_export_drift_requires_new_external_hash(self):
        manifest = self.laboratory_manifest()
        previous = digest(self.fixture['manifest'])
        manifest['targets']['web_dev']['server_uuid'] = '22222222-1111-4111-8111-111111111111'
        self.write_manifest(manifest)
        with self.assertRaisesRegex(pipeline.commercial.Stop, 'MANIFEST_SHA_OR_IDENTITY_DIFFERS'):
            pipeline.load_current_targets_manifest(self.fixture['manifest'], previous)
        path = self.fixture['targets']['web_dev']
        path.write_bytes(path.read_bytes() + b'-- separately changed export\n')
        with self.assertRaisesRegex(pipeline.commercial.Stop, 'TARGET_SHA_OR_IDENTITY_DIFFERS'):
            self.load()

    def test_v2_late_manifest_context_drift_prevents_publication(self):
        manifest = self.laboratory_manifest()
        original = pipeline._postflight_rbac
        def change_after_export(*args):
            report = original(*args)
            manifest['targets']['web_dev']['server_uuid'] = '22222222-1111-4111-8111-111111111111'
            self.write_manifest(manifest)
            return report
        with patch.object(pipeline, '_postflight_rbac', side_effect=change_after_export):
            with self.assertRaisesRegex(pipeline.commercial.Stop, 'POSTFLIGHT_INPUT_CHANGED'):
                self.run_postflight()
        self.assertFalse((self.out / 'postflight_report.json').exists())

    def test_v2_in_memory_context_drift_prevents_publication(self):
        self.laboratory_manifest()
        real_binding = pipeline._postflight_input_binding
        real_rbac = pipeline._postflight_rbac
        captured = {}
        def bind(*args):
            result = real_binding(*args); captured['context'] = result[3]
            return result
        def change_after_export(*args):
            report = real_rbac(*args)
            captured['context']['source_server_uuids']['web_dev'] = '22222222-1111-4111-8111-111111111111'
            return report
        with patch.object(pipeline, '_postflight_input_binding', side_effect=bind), \
                patch.object(pipeline, '_postflight_rbac', side_effect=change_after_export):
            with self.assertRaisesRegex(pipeline.commercial.Stop, 'POSTFLIGHT_SOURCE_CONTEXT_CHANGED'):
                self.run_postflight()
        self.assertFalse((self.out / 'postflight_report.json').exists())


if __name__ == '__main__':
    unittest.main()
