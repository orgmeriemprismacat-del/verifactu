"""Synthetic metadata and byte fixtures; no dumps, database or owner code."""
from contextlib import redirect_stderr, redirect_stdout
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

SCRIPT = Path(__file__).resolve().parents[1] / 'compare_4bd_reproduction.py'
spec = importlib.util.spec_from_file_location('compare_4bd_reproduction', SCRIPT)
comparison = importlib.util.module_from_spec(spec)
spec.loader.exec_module(comparison)

# Public producer source paths only. Every unchanged hash below is synthetic;
# the two reviewed PHP transitions are already public source-profile metadata.
BASELINE17_SOURCE_PATHS = (
    'sif/database/migrations/2026_09_29_000009_guard_uc004_inscription_coverage.sql',
    'sif/database/migrations/2026_10_03_000001_add_uc010_version_governance.sql',
    'sif/database/migrations/2026_10_04_000035_harden_rectification_visibility.sql',
    'sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php',
    'sif/src/Service/HistoricalInvoiceMigrationService.php',
    'sif/src/Service/CourseBeforePaymentCollectionGuard.php',
    'sif/src/Service/InvoiceBeforePaymentCommandService.php',
    'sif/src/Service/ManualRectificationPayloadBuilder.php',
    'sif/src/Repository/InvoiceReadRepository.php',
    'sif/src/Repository/UsocStudentInvoiceLinkRepository.php',
    'sif/src/Service/HistoricalInvoicePayloadBuilder.php',
    'sif/src/Service/FactRelationAuditPolicy.php',
    'sif/src/Database/Uc010MigrationSafetyGuard.php',
    'scripts/migration/4bd-2026-10-29/sif_dev/audit_baseline58_data.py',
    'scripts/migration/4bd-2026-10-29/generate_private_commercial_delta.py',
    'scripts/migration/4bd-2026-10-29/nonfiscal_batch_runner.py',
    'scripts/migration/4bd-2026-10-29/sif_snapshot.py',
)
BASELINE_READER = 'sif/src/Repository/InvoiceReadRepository.php'
BASELINE_OWNER = 'sif/src/Service/HistoricalInvoiceMigrationService.php'
BASELINE_SAFETY = 'sif/src/Database/Uc010MigrationSafetyGuard.php'
BASELINE_SAFETY_REBINDING = {
    'before': '81ee6741e0984c918e112d2f375a1867280a66a99e2e2260c0f0830c501cdacd',
    'after': '1b2c25b7abbdf17b72df5141908d70b9b1f87594e057658e63b978e8bee435d2',
}
BASELINE_OWNER_REBINDING = {
    'before': '9cc669fb12d226447e130eec0f945746dc8198a7e69a10d3f066f69ef236aa9a',
    'after': '7661cefc15b7a2e07e7996c2a8d06795dc718ded5d0d2f82bc7a481d321ba793',
}


def producer_shaped_baseline17(timestamp, *, rebound=False, c51=False):
    pins = {name: comparison.digest(('synthetic-baseline17:' + name).encode())
            for name in BASELINE17_SOURCE_PATHS}
    phase = 'after' if rebound else 'before'
    pins[BASELINE_READER] = comparison.C50_CONTRACT_REBINDINGS['../../../' + BASELINE_READER][phase]
    pins[BASELINE_OWNER] = BASELINE_OWNER_REBINDING[phase]
    if c51:
        pins[BASELINE_SAFETY] = BASELINE_SAFETY_REBINDING[phase]
    return {'format': 'PRISMA_BASELINE58_DATA_INVARIANTS_OFFLINE_V1',
            'completed_at_utc': timestamp, 'source_sha256_before': 'c' * 64,
            'source_sha256_after': 'c' * 64, 'contract_sources_sha256': pins,
            'status': 'REVIEW', 'source_table_counts': {name: 1 for name in (
                'factura', 'fact_rels', 'invoice_before_payment_coverage', 'sif_version_state',
                'sif_version', 'sif_version_activation', 'sif_declaration',
                'factura_rectificacio', 'factura_registres')},
            'uc004_before_payment_coverage': {'status': 'REVIEW', 'missing_keys': 1},
            'rectification_visibility': {'status': 'REVIEW', 'missing_rows': 1},
            'uc010_singleton': {'status': 'REVIEW', 'missing_rows': 1},
            'rectification_read_graph': {'status': 'REVIEW', 'source_relation_edges': 1,
                                         'student_or_actor_permissions_inferred': False},
            'current_collection_contract_limits': {'collectability_or_permission_inferred': False},
            'reader': 'generate_private_commercial_delta.stream_dump_rows',
            'scalar_decoder': 'nonfiscal_batch_runner.decode_sql', 'db_connections': 0,
            'sql_executed': False, 'source_or_target_rows_modified': False,
            'invoice_payment_fiscal_services_invoked': False,
            'row_ids_personal_fields_or_data_fingerprints_output': False,
            'scope': 'Synthetic original-snapshot aggregates only; no data or execution authority.'}


class ReproductionComparison(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        # Explicit identical pure helpers for synthetic unit fixtures; this is
        # not qualification of a real canonical C43 export or its data.
        cls.canonical = SCRIPT.parents[2]
        comparison.configure_preparation(cls.canonical)

    def setUp(self):
        self.temporary = tempfile.TemporaryDirectory(prefix='prisma-reproduction-fixture-')
        self.addCleanup(self.temporary.cleanup)
        self.base = Path(self.temporary.name)
        self.paths, self.origins = {}, {}
        for key in sorted(comparison.UPDATE_KEYS):
            path = self.base / ('source-' + key + '.txt')
            path.write_text('Synthetic source ' + key + '\n')
            path.chmod(0o600)
            self.paths[key] = str(path)
            self.origins[key] = hashlib.sha256(path.read_bytes()).hexdigest()
        self.left, self.right = self.base / 'reference', self.base / 'reproduced'
        self.write_package(self.left, reference=True)
        self.write_package(self.right, reference=False)

    def write(self, root, name, raw):
        path = root / name
        path.parent.mkdir(parents=True, mode=0o700, exist_ok=True)
        path.write_bytes(raw)
        path.chmod(0o600)

    def write_package(self, root, *, reference):
        root.mkdir(mode=0o700)
        paths = {key: '/absent/reviewed-original/' + key for key in self.paths} if reference else self.paths
        admin = {'format': 'SYNTHETIC_ADMIN', 'source_paths': {key: paths[key] for key in sorted(comparison.ADMIN_KEYS)},
                 'source_sha256': {key: self.origins[key] for key in sorted(comparison.ADMIN_KEYS)},
                 'counts': {'initial_missing_rows': 1}, 'application_allowed': False}
        plan = {'format': 'SYNTHETIC_PLAN', 'source_paths': paths, 'source_snapshots': self.origins,
                'rows': [{'before': 'synthetic-old', 'after': 'synthetic-new'}]}
        plan_raw = comparison.producer_bytes(plan, comparison.PLAN)
        summary = {'files_sha256': {comparison.PLAN_NAME: comparison.digest(plan_raw)},
                   'files_bytes': {comparison.PLAN_NAME: len(plan_raw)},
                   'scoped_update_rows': 1, 'approved_changed_fields': 1}
        baseline = {'completed_at_utc': '2026-11-04T12:00:00+00:00' if reference else '2026-11-04T13:01:02.123456Z',
                    'source_sha256_before': 'c' * 64, 'source_sha256_after': 'c' * 64,
                    'source_table_counts': {'synthetic': 1}, 'sql_executed': False}
        for name, value in ((comparison.ADMIN, admin), (comparison.PLAN, plan),
                            (comparison.SUMMARY, summary), (comparison.BASELINE, baseline)):
            self.write(root, name, comparison.producer_bytes(value, name))
        self.write(root, 'data/rows.jsonl', b'{"value":"synthetic"}\n')
        self.write(root, 'uc011_student_history_handoff/inscriptions.csv', b'id,value\n1,synthetic\n')
        self.write(root, 'sif_pending_plan.json', b'{"pending_migration_count":91,"source_applied_count":58}\n')
        admin_raw = (root / comparison.ADMIN).read_bytes()
        info = (root / 'uc011_student_history_handoff').stat()
        report = {'scope': 'all', 'implementation_sha256': {'synthetic-code': 'a' * 64},
            'contract_sha256': {'synthetic-contract': 'b' * 64}, 'source_sha256': self.origins,
            'generated_artifacts': {'files': {}, 'directories': [],
                'scope': 'ALL_GENERATED_OUTPUTS_EXCLUDING_THIS_FINAL_REPORT', 'application_allowed': False},
            'administrative_missing_invoice_copy': {'manifest_sha256': comparison.digest(admin_raw),
                'files_sha256': {'manifest.json': comparison.digest(admin_raw)},
                'files_bytes': {'manifest.json': len(admin_raw)}},
            'authoritative_nonfiscal_updates': summary,
            'sif_registered_baseline58_data_review': baseline,
            'uc011_student_history_handoff_artifact_binding': {
                'directory_identity': [111, 222] if reference else [info.st_dev, info.st_ino],
                'artifacts_sha256': {'inscriptions.csv': comparison.digest(b'id,value\n1,synthetic\n')}},
            'application_allowed': False}
        self.seal(root, report)

    def seal(self, root, report=None):
        if report is None:
            report = json.loads((root / comparison.REPORT).read_text())
        report['generated_artifacts']['files'] = {
            str(path.relative_to(root)): {'sha256': comparison.digest(path.read_bytes()), 'bytes': path.stat().st_size}
            for path in sorted(root.rglob('*')) if path.is_file() and path.name != comparison.REPORT}
        report['generated_artifacts']['directories'] = sorted(str(path.relative_to(root))
            for path in root.rglob('*') if path.is_dir())
        self.write(root, comparison.REPORT, comparison.producer_bytes(report, comparison.REPORT))
        return comparison.digest((root / comparison.REPORT).read_bytes())

    def packages(self):
        return tuple(comparison.BoundPackage(root, comparison.digest((root / comparison.REPORT).read_bytes()))
                     for root in (self.left, self.right))

    def run_comparison(self):
        return comparison._compare_verified(*self.packages())

    def mutate_json(self, name, mutation):
        document = json.loads((self.right / name).read_text())
        mutation(document)
        self.write(self.right, name, comparison.producer_bytes(document, name))
        self.seal(self.right)

    def test_only_reviewed_relocation_timestamp_cascades_and_fresh_student_inode_pass(self):
        self.assertTrue(all(not Path('/absent/reviewed-original/' + key).exists() for key in self.paths))
        result = self.run_comparison()
        self.assertEqual(result['validated_source_files'], 5)
        self.assertEqual(result['protected_byte_exact_artifacts'], 3)
        self.assertFalse(result['application_allowed'])
        self.assertFalse(result['source_dump_parsing_performed'])

    def test_equal_timestamp_and_self_comparison_are_allowed(self):
        package = comparison.BoundPackage(self.right, comparison.digest((self.right / comparison.REPORT).read_bytes()))
        result = comparison._compare_verified(package, package)
        self.assertEqual(result['artifact_count'], 7)

    def test_protected_data_change_is_rejected_even_with_resealed_report(self):
        self.write(self.right, 'data/rows.jsonl', b'{"value":"changed"}\n')
        self.seal(self.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):
            self.run_comparison()

    def test_protected_csv_change_is_rejected(self):
        self.write(self.right, 'uc011_student_history_handoff/inscriptions.csv', b'id,value\n1,changed\n')
        self.seal(self.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):
            self.run_comparison()

    def test_extra_metadata_key_is_not_an_allowed_relocation(self):
        self.mutate_json(comparison.ADMIN, lambda document: document.update(extra=True))
        with self.assertRaisesRegex(comparison.ComparisonError, 'OUTSIDE_ALLOWED_FIELDS'):
            self.run_comparison()

    def test_source_row_change_inside_exception_plan_is_rejected(self):
        self.mutate_json(comparison.PLAN, lambda document: document['rows'][0].update(after='changed'))
        with self.assertRaisesRegex(comparison.ComparisonError, 'OUTSIDE_ALLOWED_FIELDS'):
            self.run_comparison()

    def test_arbitrary_propagated_hash_is_rejected(self):
        self.mutate_json(comparison.SUMMARY,
                         lambda document: document['files_sha256'].update({comparison.PLAN_NAME: '0' * 64}))
        with self.assertRaisesRegex(comparison.ComparisonError, 'PLAN_SUMMARY'):
            self.run_comparison()

    def test_invalid_or_non_utc_timestamp_is_rejected(self):
        for value in ('2026-11-04T13:00:00+01:00', '2026-13-04T13:00:00Z', 'not-a-time'):
            with self.subTest(value=value):
                self.mutate_json(comparison.BASELINE, lambda document: document.update(completed_at_utc=value))
                with self.assertRaisesRegex(comparison.ComparisonError, 'UTC_TIMESTAMP'):
                    self.run_comparison()

    def test_baseline_fingerprint_or_data_count_cannot_be_normalized(self):
        self.mutate_json(comparison.BASELINE, lambda document: document['source_table_counts'].update(synthetic=2))
        with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
            self.run_comparison()

    def test_source_file_hash_difference_is_rejected(self):
        Path(self.paths['legacy_gestio']).write_text('changed source bytes\n')
        with self.assertRaisesRegex(comparison.ComparisonError, 'SOURCE_FILE_SHA_DIFFERS'):
            self.run_comparison()

    def test_source_symlink_hardlink_and_repository_path_are_rejected(self):
        path = Path(self.paths['legacy_gestio'])
        alternate = path.with_name('alternate.txt')
        alternate.write_bytes(path.read_bytes())
        path.unlink()
        path.symlink_to(alternate)
        with self.assertRaises(Exception):
            self.run_comparison()
        path.unlink()
        os.link(alternate, path)
        with self.assertRaisesRegex(comparison.ComparisonError, 'SINGLE_LINK_SOURCE'):
            self.run_comparison()
        with self.assertRaises(Exception):
            comparison.source_file(str(SCRIPT), comparison.digest(SCRIPT.read_bytes()), {})

    def test_unknown_relocation_source_key_is_rejected(self):
        self.mutate_json(comparison.PLAN, lambda document: document['source_paths'].update(extra='/not/approved'))
        with self.assertRaisesRegex(comparison.ComparisonError, 'SOURCE_PATH_KEYS'):
            self.run_comparison()

    def test_mismatched_new_student_directory_identity_is_rejected(self):
        report = json.loads((self.right / comparison.REPORT).read_text())
        report['uc011_student_history_handoff_artifact_binding']['directory_identity'] = [1, 2]
        self.seal(self.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'TOP_REPORT'):
            self.run_comparison()

    def test_no_whitespace_or_key_order_wildcard_for_exception_json(self):
        value = json.loads((self.right / comparison.ADMIN).read_text())
        self.write(self.right, comparison.ADMIN, json.dumps(value).encode())
        self.seal(self.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'OUTSIDE_ALLOWED_FIELDS'):
            self.run_comparison()

    def test_tampered_top_code_pin_is_rejected(self):
        report = json.loads((self.right / comparison.REPORT).read_text())
        report['implementation_sha256']['synthetic-code'] = 'f' * 64
        self.seal(self.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'CODE_OR_CONTRACT'):
            self.run_comparison()

    def test_public_api_verifies_both_external_anchors_and_rejects_small_fixture_profile(self):
        anchors = [comparison.digest((root / comparison.REPORT).read_bytes()) for root in (self.left, self.right)]
        with patch.object(comparison, 'canonical_preflight', return_value=self.canonical), \
                patch.object(comparison.preparation, 'verify_prepared_package', return_value={'ok': True}) as verify:
            with self.assertRaisesRegex(comparison.ComparisonError, 'REPRODUCTION_COMPARISON_BLOCKED'):
                comparison.compare(self.canonical, self.left, anchors[0], self.right, anchors[1])
            self.assertEqual(verify.call_count, 2)
            self.assertEqual(verify.call_args_list[0].args, (self.left, anchors[0]))
            self.assertEqual(verify.call_args_list[1].args, (self.right, anchors[1]))

    def test_public_error_does_not_expose_underlying_private_value(self):
        with patch.object(comparison, 'canonical_preflight', return_value=self.canonical), \
                patch.object(comparison.preparation, 'verify_prepared_package',
                          side_effect=ValueError('DO_NOT_LEAK_PRIVATE_VALUE')):
            with self.assertRaises(comparison.ComparisonError) as rejected:
                comparison.compare(self.canonical, self.left, 'a' * 64, self.right, 'b' * 64)
        self.assertEqual(str(rejected.exception), 'REPRODUCTION_COMPARISON_BLOCKED')

    def test_canonical_helpers_are_late_loaded_and_foreign_preloaded_module_is_refused(self):
        script = '''import importlib.util,sys,types
spec=importlib.util.spec_from_file_location('isolated_comparator',sys.argv[1])
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
assert 'prepare_four_db_migration' not in sys.modules
sys.modules['private_io']=types.SimpleNamespace(__file__='/unreviewed/private_io.py')
try:module.configure_preparation(sys.argv[2])
except module.ComparisonError as error:assert str(error)=='FOREIGN_PRELOADED_PREPARATION_HELPER'
else:raise AssertionError('foreign helper accepted')
'''
        run = subprocess.run([sys.executable, '-c', script, str(SCRIPT), str(self.canonical)],
                             env=dict(os.environ, PYTHONDONTWRITEBYTECODE='1'), capture_output=True, text=True)
        self.assertEqual(run.returncode, 0, run.stderr)

    def test_foreign_namespace_or_qualified_helper_is_refused_before_import(self):
        script = '''import importlib.util,sys,types
spec=importlib.util.spec_from_file_location('isolated_comparator',sys.argv[1])
module=importlib.util.module_from_spec(spec);spec.loader.exec_module(module)
foreign=types.ModuleType('sif_dev');foreign.__path__=['/unreviewed/sif_dev']
sys.modules['sif_dev']=foreign
try:module.configure_preparation(sys.argv[2])
except module.ComparisonError as error:assert str(error)=='FOREIGN_PRELOADED_PREPARATION_NAMESPACE'
else:raise AssertionError('foreign namespace accepted')
del sys.modules['sif_dev']
sys.modules['sif_dev.audit_baseline58_data']=types.SimpleNamespace(__file__='/unreviewed/audit_baseline58_data.py')
try:module.configure_preparation(sys.argv[2])
except module.ComparisonError as error:assert str(error)=='FOREIGN_PRELOADED_PREPARATION_HELPER'
else:raise AssertionError('foreign qualified helper accepted')
assert 'prepare_four_db_migration' not in sys.modules
'''
        run = subprocess.run([sys.executable, '-c', script, str(SCRIPT), str(self.canonical)],
                             env=dict(os.environ, PYTHONDONTWRITEBYTECODE='1'), capture_output=True, text=True)
        self.assertEqual(run.returncode, 0, run.stderr)

    def bootstrap_fixture(self):
        canonical = self.base / 'canonical-bootstrap'
        directory = canonical / 'scripts/migration/4bd-2026-10-29'
        directory.mkdir(parents=True, mode=0o700)
        implementation, contracts = {}, {}
        for index in range(90):
            name = 'prepare_four_db_migration.py' if index == 0 else f'helper-{index:03}.py'
            raw = ('# qualified synthetic code ' + str(index) + '\n').encode()
            (directory / name).write_bytes(raw)
            implementation[name] = comparison.digest(raw)
        for index in range(58):
            name = f'contract-{index:03}.json'
            raw = (json.dumps({'synthetic': index}) + '\n').encode()
            (directory / name).write_bytes(raw)
            contracts[name] = comparison.digest(raw)
        report = json.loads((self.left / comparison.REPORT).read_text())
        report['implementation_sha256'], report['contract_sha256'] = implementation, contracts
        anchor = self.seal(self.left, report)
        return canonical, anchor

    def test_canonical90_58_sources_are_prehashed_without_executing_helpers(self):
        canonical, anchor = self.bootstrap_fixture()
        with patch.object(comparison, 'configure_preparation', side_effect=AssertionError('must not import')):
            self.assertEqual(comparison.canonical_preflight(canonical, self.left, anchor), canonical)

    def test_changed_canonical_helper_is_rejected_before_configure_or_import(self):
        canonical, anchor = self.bootstrap_fixture()
        (canonical / 'scripts/migration/4bd-2026-10-29/prepare_four_db_migration.py').write_text(
            "raise AssertionError('MUST_NOT_EXECUTE_UNQUALIFIED_HELPER')\n")
        with patch.object(comparison, 'configure_preparation') as configure:
            with self.assertRaisesRegex(comparison.ComparisonError, 'REPRODUCTION_COMPARISON_BLOCKED'):
                comparison.compare(canonical, self.left, anchor, self.right, 'a' * 64)
            configure.assert_not_called()

    def test_bootstrap_requires_external_report_hash_and_unique_code_pin_keys(self):
        canonical, anchor = self.bootstrap_fixture()
        with self.assertRaisesRegex(comparison.ComparisonError, 'EXTERNAL_REPORT_SHA_DIFFERS'):
            comparison.canonical_preflight(canonical, self.left, '0' * 64)
        raw = (self.left / comparison.REPORT).read_bytes()
        raw = raw.replace(b'"implementation_sha256": {', b'"implementation_sha256": {}, "implementation_sha256": {', 1)
        self.write(self.left, comparison.REPORT, raw)
        with self.assertRaisesRegex(comparison.ComparisonError, 'DUPLICATE_JSON_KEY'):
            comparison.canonical_preflight(canonical, self.left, comparison.digest(raw))

    def test_selected_canonical_root_cannot_be_reconfigured_in_one_process(self):
        with self.assertRaisesRegex(comparison.ComparisonError, 'RECONFIGURATION_REFUSED'):
            comparison.configure_preparation(self.base)

    def test_tools_and_canonical_repository_boundaries_are_both_enforced(self):
        tools = self.base / 'separate-tools'
        tools.mkdir(mode=0o700)
        with patch.object(comparison, 'TOOLS_REPO', tools):
            with self.assertRaisesRegex(comparison.ComparisonError, 'INSIDE_TOOLS_REPOSITORY'):
                comparison.outside_repositories(tools / 'receipt.json')
            with self.assertRaises(Exception):
                comparison.outside_repositories(SCRIPT)

    def test_receipt_cannot_overwrite_or_enter_either_package(self):
        output = self.base / 'receipt.json'
        args = ['--canonical-checkout', str(self.canonical),
                '--reference-prepared-dir', str(self.left), '--reference-report-sha256', 'a' * 64,
                '--reproduced-prepared-dir', str(self.right), '--reproduced-report-sha256', 'b' * 64,
                '--out-private', str(output)]
        result = {'status': 'SYNTHETIC_TEST_ONLY', 'artifact_count': 7, 'application_allowed': False}
        with patch.object(comparison, 'compare', return_value=result), redirect_stdout(io.StringIO()), redirect_stderr(io.StringIO()):
            self.assertEqual(comparison.main(args), 0)
            original = output.read_bytes()
            self.assertEqual(comparison.main(args), 2)
            self.assertEqual(output.read_bytes(), original)
            self.assertEqual(comparison.main(args[:-1] + [str(self.right / 'receipt.json')]), 2)


class CurrentSourceComparison(unittest.TestCase):
    """Synthetic exact-leaf tests, never a real C43/C45 qualification."""
    @classmethod
    def setUpClass(cls):
        cls.canonical = SCRIPT.parents[2]
        comparison.configure_preparation(cls.canonical)

    def setUp(self):
        self.fixture = ReproductionComparison('test_equal_timestamp_and_self_comparison_are_allowed')
        self.fixture.setUp(); self.addCleanup(self.fixture.doCleanups)
        self.old_runtime = {'synthetic-code': 'a' * 64, 'prepare_four_db_migration.py': '1' * 64,
            'build_table_migration_plan.py': '2' * 64, 'reconcile_current_references.py': '3' * 64,
            '../../../sif/src/Repository/HistoricalInvoiceMigrationRepository.php': '4' * 64}
        self.new_runtime = {key: (value if key == 'synthetic-code' else str(int(value[0]) + 4) * 64)
                            for key, value in self.old_runtime.items()}
        self.root_prefix = 'scripts/migration/4bd-2026-10-29/'
        self.reader = 'sif/src/Service/WebSifInvoiceBridgeReadService.php'
        self.binding = {'profile': 'current91-c45', 'sha256': 'f' * 64,
            'code_rebindings': {
                '00-control/01-governanca/registre-decisions.md': {'before': '9' * 64, 'after': '0' * 64},
                'sif/src/Repository/HistoricalInvoiceMigrationRepository.php': {'before': '4' * 64, 'after': '8' * 64},
                'web/app/inc/PublicGenericContentPage.php': {'before': 'b' * 64, 'after': 'c' * 64}},
            'implementation_code_rebindings': {self.root_prefix + 'prepare_four_db_migration.py': {'before': '1' * 64, 'after': '5' * 64}},
            'reference_php_rebindings': {self.reader: {'before': 'd' * 64, 'after': 'e' * 64}}}
        self.sources = {'profile': {'profile': 'current91-c45',
            'baseline_runtime_pins': self.old_runtime, 'runtime_pins': self.new_runtime,
            'contract_pins': {'synthetic-contract': 'b' * 64}}, 'binding': self.binding, 'sha256': 'f' * 64}
        for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
            self.add_metadata(root, new)

    def add_metadata(self, root, new):
        runtime = self.new_runtime if new else self.old_runtime
        report = json.loads((root / comparison.REPORT).read_text())
        report['implementation_sha256'] = dict(runtime)
        changes = {**self.binding['code_rebindings'], **self.binding['implementation_code_rebindings']}
        catalog = {'format': 'SYNTHETIC_CATALOG', 'evidence_files_sha256': {
            key: {'sha256': value['after' if new else 'before'], 'authority': 'CANDIDATE_REPOSITORY'}
            for key, value in changes.items()}, 'table_rules': [{'amount': '90.00', 'classification': 'COPY'}]}
        if new:catalog['current_source_profile'] = self.binding
        catalog['scope'] = 'all'
        evidence = {'references': {key: {'classification': 'EXPLICIT_REFERENCE', 'evidence': [
            {'path': self.reader, 'sha256': ('e' if new else 'd') * 64, 'anchor': "'INSCRIPCIO'", 'lines': [59, 97]},
            {'path': 'unchanged/reference.php', 'sha256': '9' * 64, 'anchor': 'immutable'}]}
            for key in ('explicit_enrollment_sources', 'invoice_relation_uuid')}}
        if self.binding['profile'] in ('current91-c50','current91-c51'):
            if new:evidence['references']['explicit_enrollment_sources']['evidence'][0]['lines']=[161,199]
            evidence['references']['invoice_relation_uuid']['evidence'][0].update(
                anchor='WHERE UUID_FACTURA',lines=[144,168]if new else[37,61])
            repository='sif/src/Repository/StudentEconomicReadRepository.php'
            service='sif/src/Service/StudentEconomicReadService.php'
            def student_item(path,anchor):
                return {'path':path,'sha256':self.binding['reference_php_rebindings'][path]['after'if new else'before'],
                        'anchor':anchor,'lines':[53,129]}
            evidence['references']['explicit_enrollment_sources']['evidence'][1]=student_item(repository,'SOURCE_ID')
            evidence['references']['student_economic_enrollment_reader']={'classification':'EXPLICIT_REFERENCE','evidence':[
                student_item(repository,'INSCRIPCIO'),student_item(service,'enrollmentIds'),student_item(service,'invoiceQuery')]}
        if new:evidence['current_source_profile'] = self.binding
        references = {'implementation_sha256': {'reconcile_current_references.py': runtime['reconcile_current_references.py']},
            'relationship_evidence': evidence, 'counts': {'missing': 1}}
        technical = {'implementation_sha256': {self.root_prefix + 'prepare_four_db_migration.py': runtime['prepare_four_db_migration.py']},
            'row_count': 1, 'ready_for_import': False}
        technical_raw = comparison.producer_bytes(technical, comparison.REVIEW_HANDOFF)
        lineage = {'implementation_sha256': {self.root_prefix + name: runtime[name]
            for name in ('build_table_migration_plan.py', 'reconcile_current_references.py')}, 'rows': 1}
        rectification = {'implementation_sha256': {self.root_prefix + 'prepare_four_db_migration.py': runtime['prepare_four_db_migration.py']},
            'technical_handoff_sha256': comparison.digest(technical_raw), 'originals': [{'mode': 'DIFERENCIES'}]}
        student = {'implementation_sha256': {'build_table_migration_plan.py': runtime['build_table_migration_plan.py']},
            'rows': 1, 'application_allowed': False}
        archive = {'SIF_identity_gap_selection': {'technical_handoff_sha256': comparison.digest(technical_raw)},
            'ordinary_review_rows': 17, 'payloads': []}
        for name, document in ((comparison.CATALOG, catalog), (comparison.REFERENCES, references),
            (comparison.REVIEW_HANDOFF, technical), (comparison.LINEAGE, lineage),
            (comparison.RECTIFICATION, rectification), (comparison.STUDENT, student), (comparison.ARCHIVE_REPORT, archive)):
            self.fixture.write(root, name, comparison.producer_bytes(document, name))
        report.update(reference_diagnostics=references, uc011_existing_lineage_projection=lineage,
            uc011_rectification_handoff=rectification, uc011_student_history_handoff=student,
            SIF_invoice_identity_gap_selection={'technical_handoff_sha256': comparison.digest(technical_raw)},
            uc011_source_archive_candidates={'report_sha256': comparison.digest(comparison.producer_bytes(archive, comparison.ARCHIVE_REPORT)),
                'ordinary_review_rows': 17})
        report['uc011_student_history_handoff_artifact_binding']['artifacts_sha256']['handoff-report.json'] = \
            comparison.digest(comparison.producer_bytes(student, comparison.STUDENT))
        if new:report['current_source_profile'] = self.binding
        self.fixture.seal(root, report)

    def run_comparison(self):return comparison._compare_verified(*self.fixture.packages(), self.sources)

    def test_exact_profile_leaves_and_cascades_pass(self):
        result = self.run_comparison()
        self.assertEqual(result['protected_byte_exact_artifacts'], 3)
        self.assertEqual(len(result['allowed_metadata_files']), 11)
        self.assertFalse(result['application_allowed'])

    def test_c46_keeps_the_same_bounded_metadata_and_data_contract(self):
        self.binding['profile'] = self.sources['profile']['profile'] = 'current91-c46'
        self.add_metadata(self.fixture.right, True)
        result = self.run_comparison()
        self.assertEqual(result['protected_byte_exact_artifacts'], 3)
        self.assertEqual(len(result['allowed_metadata_files']), 11)
        self.fixture.write(self.fixture.right, 'data/rows.jsonl', b'{"value":"changed"}\n')
        self.fixture.seal(self.fixture.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):
            self.run_comparison()

    def select_c50(self):
        """Synthetic fifth reviewed catalog leaf; no real profile qualification."""
        self.binding['profile'] = self.sources['profile']['profile'] = 'current91-c50'
        self.binding['code_rebindings']['sif/scripts/process-historical-invoice-migration.php'] = {
            'before':'6'*64, 'after':'7'*64}
        self.binding['reference_evidence_rebindings']=json.loads(json.dumps(comparison.C50_REFERENCE_EVIDENCE_REBINDINGS))
        self.sources['profile']['reference_evidence_rebindings']=json.loads(json.dumps(comparison.C50_REFERENCE_EVIDENCE_REBINDINGS))
        self.binding['reference_php_rebindings'].update({
            'sif/src/Repository/StudentEconomicReadRepository.php':{'before':'2'*64,'after':'3'*64},
            'sif/src/Service/StudentEconomicReadService.php':{'before':'4'*64,'after':'5'*64}})
        self.binding['contract_rebindings']=json.loads(json.dumps(comparison.C50_CONTRACT_REBINDINGS))
        self.sources['profile']['contract_rebindings']=json.loads(json.dumps(comparison.C50_CONTRACT_REBINDINGS))
        owner = '../../../' + BASELINE_OWNER
        self.old_runtime[owner] = BASELINE_OWNER_REBINDING['before']
        self.new_runtime[owner] = BASELINE_OWNER_REBINDING['after']
        self.binding['runtime_rebindings'] = {owner: dict(BASELINE_OWNER_REBINDING)}
        self.sources['profile']['runtime_rebindings'] = {owner: dict(BASELINE_OWNER_REBINDING)}
        for name,change in comparison.C50_CONTRACT_REBINDINGS.items():
            self.sources['profile']['contract_pins'][name]=change['before']
        for root,new in ((self.fixture.left,False),(self.fixture.right,True)):
            report=json.loads((root/comparison.REPORT).read_text())
            report['contract_sha256']=dict(self.sources['profile']['contract_pins'])
            if new:
                for name,change in comparison.C50_CONTRACT_REBINDINGS.items():
                    report['contract_sha256'][name]=change['after']
            self.fixture.seal(root,report)
        self.add_metadata(self.fixture.left, False)
        self.add_metadata(self.fixture.right, True)
        for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
            timestamp = json.loads((root / comparison.BASELINE).read_text())['completed_at_utc']
            self.write_baseline(root, producer_shaped_baseline17(timestamp, rebound=new))

    def select_c51(self):
        self.select_c50()
        self.binding['profile']=self.sources['profile']['profile']='current91-c51'
        runner='sif/src/Database/MigrationRunner.php'
        self.binding['code_rebindings'][runner]={'before':'a'*64,'after':'b'*64}
        self.old_runtime['../../../'+runner]='a'*64
        self.new_runtime['../../../'+runner]='b'*64
        change={'before':'a'*64,'after':'b'*64}
        self.binding['runtime_rebindings']['../../../'+runner]=dict(change)
        self.sources['profile']['runtime_rebindings']['../../../'+runner]=dict(change)
        guard = '../../../' + BASELINE_SAFETY
        self.old_runtime[guard] = BASELINE_SAFETY_REBINDING['before']
        self.new_runtime[guard] = BASELINE_SAFETY_REBINDING['after']
        self.binding['runtime_rebindings'][guard] = dict(BASELINE_SAFETY_REBINDING)
        self.sources['profile']['runtime_rebindings'][guard] = dict(BASELINE_SAFETY_REBINDING)
        self.add_metadata(self.fixture.left,False)
        self.add_metadata(self.fixture.right,True)
        for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
            timestamp = json.loads((root / comparison.BASELINE).read_text())['completed_at_utc']
            self.write_baseline(root, producer_shaped_baseline17(timestamp, rebound=new, c51=True))

    def test_c51_exact_six_catalog_rebindings_keep_eleven_metadata_leaves(self):
        self.select_c51()
        result=self.run_comparison()
        self.assertEqual(len(result['allowed_metadata_files']),11)
        self.assertEqual(result['protected_byte_exact_artifacts'],3)
        self.assertFalse(result['application_allowed'])

    def test_c51_seventh_catalog_rebinding_is_not_a_generic_allowance(self):
        self.select_c51()
        self.binding['code_rebindings']['synthetic/unreviewed.php']={'before':'8'*64,'after':'9'*64}
        self.add_metadata(self.fixture.left,False);self.add_metadata(self.fixture.right,True)
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_EXACT_CATALOG_REBINDINGS_REQUIRED'):
            self.run_comparison()

    def test_c51_protected_payload_changes_are_rejected(self):
        self.select_c51()
        self.fixture.write(self.fixture.right,'data/rows.jsonl',b'{"value":"changed"}\n')
        self.fixture.seal(self.fixture.right)
        with self.assertRaisesRegex(comparison.ComparisonError,'PROTECTED_ARTIFACT'):
            self.run_comparison()

    def test_c51_runner_hash_cannot_change_another_catalog_field(self):
        self.select_c51()
        self.fixture.mutate_json(comparison.CATALOG,lambda d:d['table_rules'][0].update(amount='95.00'))
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_METADATA_OUTSIDE_REVIEWED_LEAVES'):
            self.run_comparison()

    def test_c50_profile_does_not_adopt_c51_sixth_rebinding(self):
        self.select_c50()
        self.binding['code_rebindings']['sif/src/Database/MigrationRunner.php'] = {'before':'a'*64,'after':'b'*64}
        self.add_metadata(self.fixture.right,True)
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_EXACT_CATALOG_REBINDINGS_REQUIRED'):
            self.run_comparison()

    def write_baseline(self, root, baseline, *, cascade=True):
        self.fixture.write(root, comparison.BASELINE, comparison.producer_bytes(baseline, comparison.BASELINE))
        report = json.loads((root / comparison.REPORT).read_text())
        if cascade:
            report['sif_registered_baseline58_data_review'] = baseline
        self.fixture.seal(root, report)

    def select_c50_alphabetic_profile_and_producer58_contract_order(self):
        self.select_c50()
        # Reuse only the public producer's58 source-path names and insertion
        # order. No prepared report, dump, row data or actual source hash is
        # copied into this synthetic fixture.
        names = list(comparison.preparation.preparation_source_pins()[1])
        self.assertEqual(len(names), 58)
        self.assertNotEqual(names, sorted(names))
        contracts = {name: comparison.digest(('synthetic-contract58:' + name).encode())
                     for name in names}
        reader = '../../../' + BASELINE_READER
        contracts[reader] = comparison.C50_CONTRACT_REBINDINGS[reader]['before']
        self.sources['profile']['contract_pins'] = dict(sorted(contracts.items()))
        for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
            report = json.loads((root / comparison.REPORT).read_text())
            report['contract_sha256'] = dict(contracts)
            if new:
                report['contract_sha256'][reader] = comparison.C50_CONTRACT_REBINDINGS[reader]['after']
            self.fixture.seal(root, report)
        return names

    def test_c50_alphabetic_profile_preserves_producer58_report_contract_order(self):
        names = self.select_c50_alphabetic_profile_and_producer58_contract_order()
        self.assertEqual(list(self.sources['profile']['contract_pins']), sorted(names))
        for root in (self.fixture.left, self.fixture.right):
            self.assertEqual(list(json.loads((root / comparison.REPORT).read_text())['contract_sha256']), names)
        result = self.run_comparison()
        self.assertEqual(len(result['allowed_metadata_files']), 11)
        self.assertFalse(result['application_allowed'])

    def test_c50_profile_ordered_candidate_contract_map_is_not_producer_encoding(self):
        self.select_c50_alphabetic_profile_and_producer58_contract_order()
        report = json.loads((self.fixture.right / comparison.REPORT).read_text())
        report['contract_sha256'] = dict(sorted(report['contract_sha256'].items()))
        self.fixture.seal(self.fixture.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'TOP_REPORT_OUTSIDE_ALLOWED_CASCADES'):
            self.run_comparison()

    def test_c50_reordering_other_report_field_still_fails_full_producer_bytes(self):
        self.select_c50_alphabetic_profile_and_producer58_contract_order()
        report = json.loads((self.fixture.right / comparison.REPORT).read_text())
        report['implementation_sha256'] = dict(reversed(list(report['implementation_sha256'].items())))
        self.fixture.seal(self.fixture.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'TOP_REPORT_OUTSIDE_ALLOWED_CASCADES'):
            self.run_comparison()

    def mutate_baseline(self, mutation, *, reference=False):
        root = self.fixture.left if reference else self.fixture.right
        baseline = json.loads((root / comparison.BASELINE).read_text())
        mutation(baseline)
        self.write_baseline(root, baseline)

    def test_c50_baseline17_exact_two_source_pins_full_cascade_and_849_protected_bytes(self):
        self.select_c50()
        for root in (self.fixture.left, self.fixture.right):
            # Add only tiny synthetic bytes to exercise the real860/11/849
            # comparator shape without reading dumps or importing owner code.
            for number in range(846):
                self.fixture.write(root, f'data/protected-shape/{number:04}.bin', b'synthetic-protected\n')
            self.fixture.seal(root)
        before = json.loads((self.fixture.left / comparison.BASELINE).read_text())
        after = json.loads((self.fixture.right / comparison.BASELINE).read_text())
        self.assertEqual(len(before['contract_sources_sha256']), 17)
        self.assertEqual({key for key in before['contract_sources_sha256']
                          if before['contract_sources_sha256'][key] != after['contract_sources_sha256'][key]},
                         {BASELINE_READER, BASELINE_OWNER})
        result = self.run_comparison()
        self.assertEqual((result['artifact_count'], len(result['allowed_metadata_files']),
                          result['protected_byte_exact_artifacts']), (860, 11, 849))
        self.assertFalse(result['application_allowed'])

    def test_c51_baseline17_exact_three_source_pins_full_cascade_and_849_protected_bytes(self):
        self.select_c51()
        for root in (self.fixture.left, self.fixture.right):
            for number in range(846):
                self.fixture.write(root, f'data/protected-shape/{number:04}.bin', b'synthetic-protected\n')
            self.fixture.seal(root)
        before = json.loads((self.fixture.left / comparison.BASELINE).read_text())
        after = json.loads((self.fixture.right / comparison.BASELINE).read_text())
        self.assertEqual(len(before['contract_sources_sha256']), 17)
        self.assertEqual({key for key in before['contract_sources_sha256']
                          if before['contract_sources_sha256'][key] != after['contract_sources_sha256'][key]},
                         {BASELINE_READER, BASELINE_OWNER, BASELINE_SAFETY})
        result = self.run_comparison()
        self.assertEqual((result['artifact_count'], len(result['allowed_metadata_files']),
                          result['protected_byte_exact_artifacts']), (860, 11, 849))
        self.assertFalse(result['application_allowed'])

    def test_c51_baseline17_wrong_guard_reference_pin_is_rejected(self):
        self.select_c51()
        self.mutate_baseline(lambda d: d['contract_sources_sha256'].update({BASELINE_SAFETY: '0' * 64}), reference=True)
        with self.assertRaisesRegex(comparison.ComparisonError, 'C51_BASELINE_REFERENCE_SOURCE_PIN_DIFFERS'):
            self.run_comparison()

    def test_c51_baseline17_wrong_guard_after_or_missing_leaf_is_rejected(self):
        self.select_c51()
        for missing in (False, True):
            with self.subTest(missing=missing):
                saved = json.loads((self.fixture.right / comparison.BASELINE).read_text())
                self.mutate_baseline(lambda d: d['contract_sources_sha256'].pop(BASELINE_SAFETY) if missing
                                     else d['contract_sources_sha256'].update({BASELINE_SAFETY: '0' * 64}))
                with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
                    self.run_comparison()
                self.write_baseline(self.fixture.right, saved)

    def test_c51_baseline17_guard_rebinding_must_match_both_qualified_maps(self):
        self.select_c51()
        key = '../../../' + BASELINE_SAFETY
        for document in (self.binding, self.sources['profile']):
            for phase in ('before', 'after'):
                with self.subTest(document='binding' if document is self.binding else 'profile', phase=phase):
                    saved = document['runtime_rebindings'][key][phase]
                    document['runtime_rebindings'][key][phase] = '0' * 64
                    report = json.loads((self.fixture.right / comparison.REPORT).read_text())
                    report['current_source_profile'] = self.binding
                    self.fixture.seal(self.fixture.right, report)
                    try:
                        with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_RUNTIME_REBINDING_DIFFERS'):
                            self.run_comparison()
                    finally:
                        document['runtime_rebindings'][key][phase] = saved
                        report['current_source_profile'] = self.binding
                        self.fixture.seal(self.fixture.right, report)

    def test_c51_baseline17_fourth_pin_and_findings_remain_protected(self):
        self.select_c51()
        mutations = (
            lambda d: d['contract_sources_sha256'].update({'sif/src/Service/FactRelationAuditPolicy.php': '0' * 64}),
            lambda d: d['source_table_counts'].update(factura=2),
            lambda d: d.update(status='PASS'),
            lambda d: d['uc004_before_payment_coverage'].update(missing_keys=0),
            lambda d: d.update(sql_executed=True),
        )
        for index, mutation in enumerate(mutations):
            with self.subTest(mutation=index):
                saved = json.loads((self.fixture.right / comparison.BASELINE).read_text())
                self.mutate_baseline(mutation)
                with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
                    self.run_comparison()
                self.write_baseline(self.fixture.right, saved)

    def test_c50_still_rejects_c51_guard_provenance_rebinding(self):
        self.select_c50()
        self.mutate_baseline(lambda d: d['contract_sources_sha256'].update({BASELINE_SAFETY: BASELINE_SAFETY_REBINDING['after']}))
        with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
            self.run_comparison()

    def test_c50_baseline17_wrong_reference_pin_is_rejected(self):
        self.select_c50()
        for source in (BASELINE_READER, BASELINE_OWNER):
            with self.subTest(source=source):
                saved = json.loads((self.fixture.left / comparison.BASELINE).read_text())
                self.mutate_baseline(lambda d: d['contract_sources_sha256'].update({source: '0' * 64}),
                                     reference=True)
                with self.assertRaisesRegex(comparison.ComparisonError, 'C50_BASELINE_REFERENCE_SOURCE_PIN_DIFFERS'):
                    self.run_comparison()
                self.write_baseline(self.fixture.left, saved)

    def test_c50_baseline17_wrong_after_or_missing_expected_pin_is_rejected(self):
        self.select_c50()
        for source in (BASELINE_READER, BASELINE_OWNER):
            for missing in (False, True):
                with self.subTest(source=source, missing=missing):
                    saved = json.loads((self.fixture.right / comparison.BASELINE).read_text())
                    self.mutate_baseline(lambda d: d['contract_sources_sha256'].pop(source) if missing
                                         else d['contract_sources_sha256'].update({source: '0' * 64}))
                    with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
                        self.run_comparison()
                    self.write_baseline(self.fixture.right, saved)

    def test_c50_baseline17_third_pin_key_set_and_other_metadata_drift_are_rejected(self):
        self.select_c50()
        unchanged = BASELINE17_SOURCE_PATHS[0]
        mutations = (
            lambda d: d['contract_sources_sha256'].update({unchanged: '0' * 64}),
            lambda d: d['contract_sources_sha256'].pop(unchanged),
            lambda d: d['contract_sources_sha256'].update({'sif/src/Unreviewed.php': '0' * 64}),
            lambda d: d.update(source_sha256_before='0' * 64),
            lambda d: d['source_table_counts'].update(factura=2),
            lambda d: d.update(status='PASS'),
            lambda d: d['uc004_before_payment_coverage'].update(missing_keys=0),
            lambda d: d['current_collection_contract_limits'].update(collectability_or_permission_inferred=True),
            lambda d: d.update(sql_executed=True),
            lambda d: d.update(extra_metadata='unreviewed'),
        )
        for index, mutation in enumerate(mutations):
            with self.subTest(mutation=index):
                saved = json.loads((self.fixture.right / comparison.BASELINE).read_text())
                self.mutate_baseline(mutation)
                with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
                    self.run_comparison()
                self.write_baseline(self.fixture.right, saved)

    def test_c50_baseline17_runtime_binding_must_match_both_qualified_maps(self):
        self.select_c50()
        key = '../../../' + BASELINE_OWNER
        for document in (self.binding, self.sources['profile']):
            for phase in ('before', 'after'):
                with self.subTest(document='binding' if document is self.binding else 'profile', phase=phase):
                    saved = document['runtime_rebindings'][key][phase]
                    document['runtime_rebindings'][key][phase] = '0' * 64
                    # Re-anchor the synthetic top report so this test reaches
                    # the baseline map agreement gate, not an earlier report
                    # binding guard. These are disposable fixture bytes only.
                    report = json.loads((self.fixture.right / comparison.REPORT).read_text())
                    report['current_source_profile'] = self.binding
                    self.fixture.seal(self.fixture.right, report)
                    try:
                        with self.assertRaisesRegex(comparison.ComparisonError, 'C50_BASELINE_RUNTIME_REBINDING_DIFFERS'):
                            self.run_comparison()
                    finally:
                        document['runtime_rebindings'][key][phase] = saved
                        report['current_source_profile'] = self.binding
                        self.fixture.seal(self.fixture.right, report)

    def test_c50_baseline17_valid_artifact_cannot_hide_stale_nested_top_report(self):
        self.select_c50()
        report = json.loads((self.fixture.right / comparison.REPORT).read_text())
        report['sif_registered_baseline58_data_review']['contract_sources_sha256'][BASELINE_OWNER] = \
            BASELINE_OWNER_REBINDING['before']
        self.fixture.seal(self.fixture.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'TOP_REPORT_OUTSIDE_ALLOWED_CASCADES'):
            self.run_comparison()

    def test_c50_baseline17_reference_nested_report_must_match_anchored_artifact(self):
        self.select_c50()
        report = json.loads((self.fixture.left / comparison.REPORT).read_text())
        report['sif_registered_baseline58_data_review']['status'] = 'PASS'
        self.fixture.seal(self.fixture.left, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'REFERENCE_BASELINE_BINDING_DIFFERS'):
            self.run_comparison()

    def test_c50_baseline17_invalid_utc_timestamp_still_rejected(self):
        self.select_c50()
        for value in ('not-a-time', '2026-11-04T13:00:00+01:00', '2026-13-04T13:00:00Z'):
            with self.subTest(timestamp=value):
                saved = json.loads((self.fixture.right / comparison.BASELINE).read_text())
                self.mutate_baseline(lambda d: d.update(completed_at_utc=value))
                with self.assertRaisesRegex(comparison.ComparisonError, 'UTC_TIMESTAMP'):
                    self.run_comparison()
                self.write_baseline(self.fixture.right, saved)

    def test_c45_c46_cannot_use_c50_baseline_source_pin_rebindings(self):
        for profile in ('current91-c45', 'current91-c46'):
            with self.subTest(profile=profile):
                self.binding['profile'] = self.sources['profile']['profile'] = profile
                self.add_metadata(self.fixture.left, False)
                self.add_metadata(self.fixture.right, True)
                for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
                    timestamp = json.loads((root / comparison.BASELINE).read_text())['completed_at_utc']
                    self.write_baseline(root, producer_shaped_baseline17(timestamp, rebound=new))
                with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
                    self.run_comparison()

    def test_c45_c46_baseline17_timestamp_only_still_passes(self):
        for profile in ('current91-c45', 'current91-c46'):
            with self.subTest(profile=profile):
                self.binding['profile'] = self.sources['profile']['profile'] = profile
                self.add_metadata(self.fixture.left, False)
                self.add_metadata(self.fixture.right, True)
                for root in (self.fixture.left, self.fixture.right):
                    timestamp = json.loads((root / comparison.BASELINE).read_text())['completed_at_utc']
                    self.write_baseline(root, producer_shaped_baseline17(timestamp))
                self.assertEqual(len(self.run_comparison()['allowed_metadata_files']), 11)

    def test_default_comparison_cannot_use_c50_baseline_source_pin_rebindings(self):
        for root, new in ((self.fixture.left, False), (self.fixture.right, True)):
            timestamp = json.loads((root / comparison.BASELINE).read_text())['completed_at_utc']
            baseline = producer_shaped_baseline17(timestamp, rebound=new)
            self.write_baseline(root, baseline)
            report = json.loads((root / comparison.REPORT).read_text())
            report['implementation_sha256'] = {'synthetic-code': 'a' * 64}
            report['contract_sha256'] = {'synthetic-contract': 'b' * 64}
            self.fixture.seal(root, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'BASELINE_OUTSIDE_ALLOWED'):
            comparison._compare_verified(*self.fixture.packages())

    def test_c50_keeps_eleven_metadata_files_and_all_payload_bytes(self):
        self.select_c50()
        result = self.run_comparison()
        self.assertEqual(len(result['allowed_metadata_files']),11)
        self.assertEqual(result['protected_byte_exact_artifacts'],3)
        self.assertFalse(result['application_allowed'])
        self.fixture.write(self.fixture.right, 'data/rows.jsonl', b'{"value":"changed"}\n')
        self.fixture.seal(self.fixture.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):
            self.run_comparison()

    def test_c50_new_student_reference_hashes_are_bounded_and_anchors_protected(self):
        self.select_c50()
        self.fixture.mutate_json(comparison.REFERENCES,lambda d:d['relationship_evidence']['references'][
            'student_economic_enrollment_reader']['evidence'][1].update(anchor='unreviewed inference'))
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_METADATA_OUTSIDE'):
            self.run_comparison()

    def test_c50_cannot_accept_a_sixth_catalog_rebinding(self):
        self.select_c50()
        self.binding['code_rebindings']['synthetic/unreviewed.php'] = {'before':'8'*64,'after':'9'*64}
        self.add_metadata(self.fixture.left, False)
        self.add_metadata(self.fixture.right, True)
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_EXACT_CATALOG_REBINDINGS_REQUIRED'):
            self.run_comparison()

    def test_profile_tag_must_match_the_validated_profile(self):
        self.sources['profile']['profile'] = 'current91-c46'
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_REPORT_PROFILE'):
            self.run_comparison()

    def test_unknown_profile_rejected_before_loading_or_child(self):
        with patch.object(comparison, 'canonical_preflight') as bootstrap, patch.object(comparison.subprocess, 'run') as child:
            with self.assertRaisesRegex(comparison.ComparisonError, 'EXPLICIT_C45_COMPARISON_PROFILE_REQUIRED'):
                comparison.verify_current_package(self.canonical, self.fixture.left, 'a'*64, 'current91-future', 'b'*64)
            bootstrap.assert_not_called(); child.assert_not_called()

    def test_catalog_business_rule_cannot_change(self):
        self.fixture.mutate_json(comparison.CATALOG, lambda value: value['table_rules'][0].update(amount='91.00'))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_reference_classification_is_not_metadata_to_ignore(self):
        self.fixture.mutate_json(comparison.REFERENCES, lambda value: value['relationship_evidence']['references']['invoice_relation_uuid'].update(classification='INFERRED'))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_unlisted_catalog_fingerprint_is_rejected(self):
        self.fixture.mutate_json(comparison.CATALOG, lambda value: value['evidence_files_sha256'].update(extra={'sha256':'0'*64,'authority':'CANDIDATE_REPOSITORY'}))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_other_reference_evidence_is_fully_protected(self):
        self.fixture.mutate_json(comparison.REFERENCES, lambda value: value['relationship_evidence']['references']['invoice_relation_uuid']['evidence'][1].update(sha256='0'*64))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_handoff_hash_cannot_be_arbitrary_even_after_reseal(self):
        self.fixture.mutate_json(comparison.ARCHIVE_REPORT, lambda value: value['SIF_identity_gap_selection'].update(technical_handoff_sha256='0'*64))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_rectification_mode_is_protected(self):
        self.fixture.mutate_json(comparison.RECTIFICATION, lambda value: value['originals'][0].update(mode='SUBSTITUCIO'))
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_METADATA_OUTSIDE'):self.run_comparison()

    def test_business_jsonl_remains_byte_exact(self):
        self.fixture.write(self.fixture.right, 'data/rows.jsonl', b'{"value":"changed"}\n');self.fixture.seal(self.fixture.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):self.run_comparison()

    def test_student_csv_remains_byte_exact(self):
        self.fixture.write(self.fixture.right, 'uc011_student_history_handoff/inscriptions.csv', b'id,value\n1,changed\n');self.fixture.seal(self.fixture.right)
        with self.assertRaisesRegex(comparison.ComparisonError, 'PROTECTED_ARTIFACT'):self.run_comparison()

    def test_profile_binding_cannot_be_self_claimed_or_extended(self):
        report = json.loads((self.fixture.right / comparison.REPORT).read_text())
        report['current_source_profile']['unreviewed'] = True;self.fixture.seal(self.fixture.right, report)
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_REPORT_PROFILE'):self.run_comparison()

    def test_new_flags_are_required_together_before_child_or_import(self):
        with patch.object(comparison, 'canonical_preflight') as bootstrap, patch.object(comparison, 'verify_current_package') as child:
            with self.assertRaisesRegex(comparison.ComparisonError, 'REPRODUCTION_COMPARISON_BLOCKED'):
                comparison.compare(self.canonical, self.fixture.left, 'a'*64, self.fixture.right, 'b'*64,
                    source_profile='current91-c45')
            bootstrap.assert_not_called();child.assert_not_called()

    def test_mismatched_new_report_profile_maps_rejected_before_child(self):
        canonical, anchor = self.fixture.bootstrap_fixture()
        path = canonical / 'scripts/migration/4bd-2026-10-29/current_source_profile_c45.json'
        path.write_text(json.dumps({'profile': 'current91-c45', 'runtime_pins': {}, 'contract_pins': {}}))
        with patch.object(comparison.subprocess, 'run') as child:
            with self.assertRaisesRegex(comparison.ComparisonError, 'C45_BOOTSTRAP_PROFILE_MAPS'):
                comparison.verify_current_package(canonical, self.fixture.left, anchor, 'current91-c45', comparison.digest(path.read_bytes()))
            child.assert_not_called()

    def test_c46_cannot_load_a_c45_document_from_the_c46_filename(self):
        canonical, anchor = self.fixture.bootstrap_fixture()
        path = canonical / 'scripts/migration/4bd-2026-10-29/current_source_profile_c46.json'
        path.write_text(json.dumps({'profile': 'current91-c45', 'runtime_pins': {}, 'contract_pins': {}}))
        with patch.object(comparison.subprocess, 'run') as child:
            with self.assertRaisesRegex(comparison.ComparisonError, 'C45_BOOTSTRAP_PROFILE_MAPS'):
                comparison.verify_current_package(canonical, self.fixture.left, anchor, 'current91-c46', comparison.digest(path.read_bytes()))
            child.assert_not_called()

    def closure_fixture(self):
        root = self.fixture.base / 'synthetic-canonical';root.mkdir()
        keys = list({**self.binding['code_rebindings'], **self.binding['implementation_code_rebindings']})
        keys += ['synthetic/source-' + str(index) for index in range(350-len(keys))]
        sources = json.loads(json.dumps(self.sources))
        sources['profile']['baseline_code_inputs'] = {}
        changes = {**sources['binding']['code_rebindings'], **sources['binding']['implementation_code_rebindings']}
        for key in keys:
            before = ('old synthetic ' + key).encode();after = ('reviewed synthetic ' + key).encode() if key in changes else before
            sources['profile']['baseline_code_inputs'][key] = comparison.digest(before)
            if key in changes:changes[key].update(before=comparison.digest(before),after=comparison.digest(after))
            path=root/key;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(after)
        sources['binding']['authority'] = {'path':'synthetic/authority.md','sha256':comparison.digest(b'reviewed')}
        for key, change in sources['binding']['reference_php_rebindings'].items():
            change['after']=comparison.digest(b'reviewed');path=root/key;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(b'reviewed')
        (root/'synthetic/authority.md').write_bytes(b'reviewed')
        return root, sources

    def test_final_closure_rechecks_classifier_and_authority_files(self):
        root, sources = self.closure_fixture()
        self.assertEqual(comparison.recheck_current_code_closure(root,sources),352)
        (root/'web/app/inc/PublicGenericContentPage.php').write_bytes(b'unlisted future code')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c46_final_closure_rechecks_both_additional_authorities(self):
        root, sources = self.closure_fixture()
        sources['binding']['profile'] = sources['profile']['profile'] = 'current91-c46'
        additional = {}
        for name in ('synthetic/governance47.md', 'synthetic/governance48.md'):
            raw = ('reviewed '+name).encode(); (root/name).write_bytes(raw)
            additional[name] = comparison.digest(raw)
        sources['binding']['additional_authorities'] = dict(additional)
        sources['profile']['additional_authorities'] = dict(additional)
        self.assertEqual(comparison.recheck_current_code_closure(root, sources), 354)
        (root/'synthetic/governance48.md').write_bytes(b'changed after canonical validation')
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root, sources)

    def test_additional_authority_collision_or_missing_binding_is_rejected(self):
        root, sources = self.closure_fixture()
        sources['binding']['profile'] = sources['profile']['profile'] = 'current91-c46'
        with self.assertRaisesRegex(comparison.ComparisonError, 'C46_ADDITIONAL_AUTHORITY_BINDING_DIFFERS'):
            comparison.recheck_current_code_closure(root, sources)
        collision = dict(sources['binding']['authority'])
        additional = {collision['path']: collision['sha256']}
        sources['binding']['additional_authorities'] = dict(additional)
        sources['profile']['additional_authorities'] = dict(additional)
        with self.assertRaisesRegex(comparison.ComparisonError, 'C46_ADDITIONAL_AUTHORITY_LAYOUT_DIFFERS'):
            comparison.recheck_current_code_closure(root, sources)

    def c50_closure_fixture(self):
        self.select_c50()
        root,sources=self.closure_fixture()
        authority='synthetic/c50-additional-authority.md'
        raw=b'reviewed additional C50 authority';(root/authority).write_bytes(raw)
        additional={authority:comparison.digest(raw)}
        sources['binding']['additional_authorities']=dict(additional)
        sources['profile']['additional_authorities']=dict(additional)
        # Public frozen C46 bytes, bound by the production exact50ca literal.
        parent_name='scripts/migration/4bd-2026-10-29/current_source_profile_c46.json'
        raw=(self.canonical/parent_name).read_bytes()
        parent_path=root/parent_name;parent_path.parent.mkdir(parents=True,exist_ok=True);parent_path.write_bytes(raw)
        parent={'path':parent_name,'profile':'current91-c46','sha256':comparison.digest(raw)}
        sources['binding']['parent_profile']=dict(parent)
        sources['profile']['parent_profile']=dict(parent)
        name='synthetic/c50-extra-runtime.php';raw=b'reviewed finite capability';(root/name).write_bytes(raw)
        extra={name:comparison.digest(raw)}
        sources['binding']['additional_source_pins']=dict(extra)
        sources['profile']['additional_source_pins']=dict(extra)
        for name,change in comparison.C50_CONTRACT_REBINDINGS.items():
            rel=Path('scripts/migration/4bd-2026-10-29')/name
            src=(self.canonical/rel).resolve();dst=(root/rel).resolve()
            self.assertEqual(comparison.digest(src.read_bytes()),change['after'])
            dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(src.read_bytes())
        return root,sources

    def c51_closure_fixture(self):
        self.select_c51()
        root,sources=self.closure_fixture()
        authority='synthetic/c51-additional-authority.md'
        raw=b'reviewed C51 preparation authority only';(root/authority).write_bytes(raw)
        additional={authority:comparison.digest(raw)}
        sources['binding']['additional_authorities']=dict(additional)
        sources['profile']['additional_authorities']=dict(additional)
        parent_name='scripts/migration/4bd-2026-10-29/current_source_profile_c50.json'
        raw=(self.canonical/parent_name).read_bytes()
        parent_path=root/parent_name;parent_path.parent.mkdir(parents=True,exist_ok=True);parent_path.write_bytes(raw)
        parent={'path':parent_name,'profile':'current91-c50','sha256':comparison.digest(raw)}
        sources['binding']['parent_profile']=dict(parent);sources['profile']['parent_profile']=dict(parent)
        name='synthetic/c51-transition-authority.php';raw=b'reviewed finite transition authority';(root/name).write_bytes(raw)
        extra={name:comparison.digest(raw)}
        sources['binding']['additional_source_pins']=dict(extra);sources['profile']['additional_source_pins']=dict(extra)
        for name,change in comparison.C50_CONTRACT_REBINDINGS.items():
            rel=Path('scripts/migration/4bd-2026-10-29')/name
            src=(self.canonical/rel).resolve();dst=(root/rel).resolve()
            self.assertEqual(comparison.digest(src.read_bytes()),change['after'])
            dst.parent.mkdir(parents=True,exist_ok=True);dst.write_bytes(src.read_bytes())
        return root,sources

    def test_c51_final_closure_rechecks_exact_frozen_c50_parent(self):
        root,sources=self.c51_closure_fixture()
        self.assertEqual(comparison.recheck_current_code_closure(root,sources),358)
        parent=root/sources['binding']['parent_profile']['path'];parent.write_bytes(parent.read_bytes()+b'\n')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c51_final_closure_does_not_reanchor_the_c50_parent(self):
        root,sources=self.c51_closure_fixture()
        for document in (sources['binding'],sources['profile']):document['parent_profile']['sha256']='a'*64
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_FROZEN_PARENT_BINDING_DIFFERS'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c51_final_closure_rechecks_new_authority_source(self):
        root,sources=self.c51_closure_fixture()
        (root/'synthetic/c51-transition-authority.php').write_bytes(b'unreviewed transition expansion')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_final_closure_rechecks_frozen_parent_and_extra_code(self):
        root,sources=self.c50_closure_fixture()
        self.assertEqual(comparison.recheck_current_code_closure(root,sources),358)
        (root/'synthetic/c50-extra-runtime.php').write_bytes(b'changed after qualification')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_final_closure_rejects_whitespace_change_in_frozen_parent(self):
        root,sources=self.c50_closure_fixture()
        parent=root/sources['binding']['parent_profile']['path']
        parent.write_bytes(parent.read_bytes()+b'\n')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_final_closure_cannot_reanchor_its_frozen_parent(self):
        root,sources=self.c50_closure_fixture()
        for document in (sources['binding'],sources['profile']):
            document['parent_profile']['sha256']='a'*64
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_FROZEN_PARENT_BINDING_DIFFERS'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_final_closure_rejects_omitted_or_extra_source_bindings(self):
        root,sources=self.c50_closure_fixture()
        del sources['binding']['additional_source_pins']
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_EXTRA_SOURCE_BINDING_DIFFERS'):
            comparison.recheck_current_code_closure(root,sources)
        sources['binding']['additional_source_pins']={'synthetic/unreviewed.php':'a'*64}
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_EXTRA_SOURCE_BINDING_DIFFERS'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_contract_overlay_rejects_second_or_reanchored_reader(self):
        self.select_c50()
        self.assertEqual(len(comparison.effective_contract_pins(self.sources['profile'],self.binding)),2)
        self.sources['profile']['contract_rebindings']['synthetic-contract']={'before':'b'*64,'after':'c'*64}
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_UNREVIEWED_CONTRACT_REBINDING'):
            self.run_comparison()
        self.sources['profile']['contract_rebindings']=json.loads(json.dumps(comparison.C50_CONTRACT_REBINDINGS))
        self.binding['contract_rebindings'][next(iter(comparison.C50_CONTRACT_REBINDINGS))]['after']='a'*64
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_UNREVIEWED_CONTRACT_REBINDING'):
            self.run_comparison()

    def test_c50_changed_effective_reader_contract_is_rejected_at_final_closure(self):
        root,sources=self.c50_closure_fixture()
        (root/'sif/src/Repository/InvoiceReadRepository.php').write_bytes(b'future unreviewed reader')
        with self.assertRaisesRegex(comparison.ComparisonError,'C45_CURRENT_CONTEXT_CHANGED'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c50_final_closure_rejects_a_pin_colliding_with_a_baseline_source(self):
        root,sources=self.c50_closure_fixture()
        name='web/app/inc/PublicGenericContentPage.php'
        collision={name:comparison.digest((root/name).read_bytes())}
        for document in (sources['binding'],sources['profile']):document['additional_source_pins']=dict(collision)
        with self.assertRaisesRegex(comparison.ComparisonError,'C50_EXTRA_SOURCE_COLLISION_OR_HASH_INVALID'):
            comparison.recheck_current_code_closure(root,sources)

    def test_c45_cannot_add_an_authority_through_the_c46_extension(self):
        root, sources = self.closure_fixture()
        sources['binding']['additional_authorities'] = {'synthetic/unreviewed.md': 'a'*64}
        sources['profile']['additional_authorities'] = dict(sources['binding']['additional_authorities'])
        with self.assertRaisesRegex(comparison.ComparisonError, 'C45_UNEXPECTED_ADDITIONAL_AUTHORITIES'):
            comparison.recheck_current_code_closure(root, sources)


if __name__ == '__main__':
    unittest.main()
