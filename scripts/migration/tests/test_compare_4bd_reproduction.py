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


if __name__ == '__main__':
    unittest.main()
