"""Synthetic offline launcher tests; no source dumps, database or network."""
import contextlib
import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import sys
import tempfile
import types
import unittest
from unittest import mock

SPEC = importlib.util.spec_from_file_location('release_launcher', Path(__file__).with_name('reproduce_4bd_release.py'))
release = importlib.util.module_from_spec(SPEC)
sys.modules[SPEC.name] = release
SPEC.loader.exec_module(release)
REAL_CANONICAL = release.load_canonical(release.REPO)


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


class ReproductionTests(unittest.TestCase):
    def setUp(self):
        self.umask = os.umask(0o077)
        self.temp = tempfile.TemporaryDirectory(prefix='synthetic-4bd-reproduction-')
        self.base = Path(self.temp.name)
        self.root = self.base / 'kit'; self.root.mkdir(mode=0o700)
        self.checkout = self.base / 'canonical'; self.checkout.mkdir(mode=0o700)
        self.stack = contextlib.ExitStack()
        self.addCleanup(self.stack.close)
        self.addCleanup(self.temp.cleanup)
        self.addCleanup(os.umask, self.umask)
        self.runtime = {f'runtime-{n}.txt': digest(b'synthetic code') for n in range(90)}
        self.contracts = {f'contract-{n}.txt': digest(b'synthetic code') for n in range(58)}
        folder = self.checkout / 'scripts/migration/4bd-2026-10-29'
        for name in (*self.runtime, *self.contracts):
            self.write(folder / name, b'synthetic code')
        self.code_pins = {f'code/part-{n}.txt': digest(b'synthetic code') for n in range(350)}
        for name in self.code_pins:
            self.write(self.checkout / name, b'synthetic code')
        self.write(self.checkout / release.CANONICAL_RELATIVE, b'# synthetic child, mocked in unit tests\n')
        self.reference = b'<?php /* invented reference-code fixture */\n'
        self.write(self.checkout / 'original/synthetic.php', self.reference)
        self.write(self.root / 'sources/reference-code/synthetic.php', self.reference)
        self.write(self.root / 'sources/uc011-reviewed-profile/fixture.php', b'<?php /* synthetic */')
        self.write(self.root / 'sources/reviewed-supplement-provenance/evidence.json', b'{}')
        self.write(self.root / 'migracio-C43/preparat/continuation43-prepared-r1/preparation_report.json', b'{"synthetic":true}')
        self.prepared_sha = digest(b'{"synthetic":true}')
        self.sources = {f'source-{n}': {'filename': f'source-{n}.sql'} for n in range(6)}
        for record in self.sources.values():
            self.write(self.root / 'sources/originals' / record['filename'], b'-- synthetic source only\n')
        template = {'format': 'PRISMA_CURRENT_TARGET_EXPORTS_V2', 'context': {'kind': 'ISOLATED_LABORATORY'}, 'targets': {}}
        target_files = {}
        for n, name in enumerate(sorted(release.TARGETS), 1):
            rel = 'lab/targets/' + name + '.sql'
            payload = ('-- synthetic export ' + name + '\n').encode()
            self.write(self.root / rel, payload); target_files[name] = rel
            template['targets'][name] = {'path': 'old-location/' + name + '.sql', 'sha256': digest(payload),
                                        'source_schema': 'migration_lab_synthetic_' + name,
                                        'server_uuid': '00000000-0000-4000-8000-' + f'{n:012d}'}
        self.template = template
        template_raw = (json.dumps(template) + '\n').encode(); self.template_sha = digest(template_raw)
        self.write(self.root / 'lab/current_targets_manifest_c43_lab_v2.json', template_raw)
        self.write(self.root / 'README.txt', b'Synthetic test kit, never real data.\n')
        self.manifest = {'format': 'PRISMA_4BD_REPRODUCTION_KIT_V1', 'files': {},
                         'source_dir': 'sources/originals', 'owner_checkout': 'sources/uc011-reviewed-profile',
                         'owner_ref': release.OWNER_REF, 'prepared_dir': 'migracio-C43/preparat/continuation43-prepared-r1',
                         'prepared_report_sha256': self.prepared_sha,
                         'current_targets': {'template': 'lab/current_targets_manifest_c43_lab_v2.json',
                                             'template_sha256': self.template_sha, 'target_files': target_files},
                         'intra_as_of': '2026-11-04 16:00:00', 'reference_runtime_pins': self.runtime,
                         'reference_contract_pins': self.contracts, 'code_public_base': release.CODE_BASE,
                         'repo_code_input_pins': self.code_pins,
                         'reviewed_supplement_provenance': 'sources/reviewed-supplement-provenance',
                         'reference_code_files': {'original/synthetic.php': {'sha256': digest(self.reference),
                             'bytes': len(self.reference), 'delivery_path': 'sources/reference-code/synthetic.php'}}}
        for path in self.root.rglob('*'):
            if path.is_file():
                self.manifest['files'][path.relative_to(self.root).as_posix()] = {'sha256': digest(path.read_bytes()), 'bytes': path.stat().st_size}
        self.pin_file = self.base / 'synthetic-source-pins.json'
        self.write(self.pin_file, json.dumps({'sources': self.sources}).encode())
        self.canonical = types.SimpleNamespace(preparation_source_pins=lambda: (self.runtime, self.contracts),
            POSTFLIGHT_PINS=self.pin_file, validate_inputs=mock.Mock(return_value={}),
            invoice_material=types.SimpleNamespace(owner_contract=mock.Mock(return_value={
                'adapter': {'owner_contract_status': 'REVIEWED_SOURCE_PROFILE_MATCH'}})),
            PUBLICATION_PROFILES=REAL_CANONICAL.PUBLICATION_PROFILES,
            GeneratedOutputBinding=REAL_CANONICAL.GeneratedOutputBinding,
            verify_prepared_package=mock.Mock(return_value={'ok': True, 'status': 'PREPARED_PACKAGE_VERIFIED_NOT_APPLIED',
                                                           'no_connections_made': True}))
        self.stack.enter_context(mock.patch.object(release, 'PREPARED_SHA', self.prepared_sha))
        self.stack.enter_context(mock.patch.object(release, 'TARGET_SHA', self.template_sha))
        self.loader = self.stack.enter_context(mock.patch.object(release, 'load_canonical', return_value=self.canonical))
        self.refresh()

    def write(self, path, raw):
        path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        path.write_bytes(raw); path.chmod(0o600)

    def refresh(self, raw=None):
        raw = (json.dumps(self.manifest) + '\n').encode() if raw is None else raw
        self.write(self.root / release.MANIFEST_NAME, raw); self.anchor = digest(raw)

    def kit(self):
        return release.load_kit(self.root, self.anchor)

    def test_complete_synthetic_contract_calls_existing_helpers(self):
        kit = self.kit(); release.inspect_kit(kit, self.checkout)
        self.canonical.validate_inputs.assert_called_once()
        self.canonical.invoice_material.owner_contract.assert_called_once()

    def test_external_sha_format(self):
        for bad in ('', 'A' * 64, '0' * 63, '../manifest', None):
            with self.subTest(bad=bad), self.assertRaises(release.GuardError):
                release.load_kit(self.root, bad)

    def test_wrong_external_sha(self):
        with self.assertRaises(release.GuardError): release.load_kit(self.root, '0' * 64)

    def test_duplicate_top_and_nested_json_keys(self):
        for raw in (b'{"format":1,"format":2}', b'{"nested":{"key":1,"key":2}}'):
            self.refresh(raw)
            with self.assertRaises(release.GuardError): self.kit()

    def test_traversal_and_absolute_names(self):
        for bad in ('../outside', '/absolute', 'a/../b', 'a//b', 'a\\b', 'C:/file'):
            with self.subTest(bad=bad), self.assertRaises(release.GuardError): release.relative(bad)

    def test_tampered_payload(self):
        self.write(self.root / 'README.txt', b'different synthetic bytes')
        with self.assertRaises(release.GuardError): self.kit()

    def test_unmanifested_file(self):
        self.write(self.root / 'unexpected.txt', b'synthetic')
        with self.assertRaises(release.GuardError): self.kit()

    def test_symlink_and_hardlink_rejected(self):
        path = self.root / 'README.txt'; outside = self.base / 'outside.txt'
        self.write(outside, path.read_bytes()); path.unlink(); path.symlink_to(outside)
        with self.assertRaises(release.GuardError): self.kit()
        path.unlink(); os.link(outside, path)
        with self.assertRaises(release.GuardError): self.kit()

    def test_nonprivate_file_or_directory_mode(self):
        path = self.root / 'README.txt'; path.chmod(0o644)
        with self.assertRaises(release.GuardError): self.kit()
        path.chmod(0o600); (self.root / 'lab').chmod(0o755)
        with self.assertRaises(release.GuardError): self.kit()

    def test_empty_primary_directories_allowed_and_rechecked(self):
        (self.root / 'empty-primary-directory').mkdir(mode=0o700)
        kit = self.kit(); kit.recheck()
        (self.root / 'new-empty-directory').mkdir(mode=0o700)
        with self.assertRaises(release.GuardError): kit.recheck()

    def test_changed_350_consumer_fails_before_canonical_import(self):
        kit = self.kit(); self.write(self.checkout / 'code/part-349.txt', b'changed consumer')
        self.loader.reset_mock()
        with self.assertRaises(release.GuardError): release.inspect_kit(kit, self.checkout)
        self.loader.assert_not_called()

    def test_reported_runtime_closure_difference(self):
        self.canonical.preparation_source_pins = lambda: ({}, self.contracts)
        with self.assertRaises(release.GuardError): release.inspect_kit(self.kit(), self.checkout)

    def test_missing_original_reference_does_not_fallback(self):
        (self.checkout / 'original/synthetic.php').unlink()
        with self.assertRaisesRegex(release.GuardError, 'REFERENCE_MISSING'):
            release.inspect_kit(self.kit(), self.checkout)

    def test_unknown_owner_profile_rejected(self):
        self.canonical.invoice_material.owner_contract.return_value = {'adapter': {'owner_contract_status': 'UNKNOWN'}}
        with self.assertRaises(release.GuardError): release.inspect_kit(self.kit(), self.checkout)

    def test_fresh_output_outside_both_checkouts_and_kit(self):
        kit = self.kit()
        for path in (self.root / 'output', self.checkout / 'output', release.REPO / 'output', self.base):
            with self.subTest(path=path), self.assertRaises(release.GuardError):
                release.fresh_output(path, kit, self.checkout)
        out = release.fresh_output(self.base / 'valid-output', kit, self.checkout)
        self.assertEqual(out.stat().st_mode & 0o777, 0o700)
        with self.assertRaises(release.GuardError): release.fresh_output(out, kit, self.checkout)

    def test_only_paths_rebound_and_template_immutable(self):
        kit = self.kit(); original = (self.root / self.manifest['current_targets']['template']).read_bytes()
        out = release.fresh_output(self.base / 'post', kit, self.checkout)
        path, anchor = release.rebind_targets(kit, out); rebound = json.loads(path.read_bytes())
        self.assertEqual(anchor, digest(path.read_bytes())); self.assertNotEqual(anchor, self.template_sha)
        for name in release.TARGETS:
            self.assertEqual({k: v for k, v in rebound['targets'][name].items() if k != 'path'},
                             {k: v for k, v in self.template['targets'][name].items() if k != 'path'})
            target = out / rebound['targets'][name]['path']
            self.assertEqual(digest(target.read_bytes()), rebound['targets'][name]['sha256'])
            self.assertEqual(target.stat().st_nlink, 1); self.assertEqual(target.stat().st_mode & 0o777, 0o600)
        self.assertEqual((self.root / self.manifest['current_targets']['template']).read_bytes(), original)
        kit.recheck()

    def test_prepare_and_verify_commands_only_existing_canonical_cli(self):
        kit = self.kit(); out = self.base / 'output'
        cmd = release.child_command('prepare', kit, self.checkout, out)
        self.assertEqual(cmd[2], str(self.checkout / release.CANONICAL_RELATIVE))
        self.assertIn('--prepare-invoice-migration', cmd); self.assertIn('all-sif-id-gaps', cmd)
        self.assertNotIn('--apply', cmd)
        verify = release.child_command('verify-prepared', kit, self.checkout)
        self.assertEqual(verify[verify.index('--mode') + 1], 'verify-package')

    def test_verify_child_zero_without_canonical_summary_is_failed(self):
        with mock.patch.object(release.subprocess, 'run', return_value=types.SimpleNamespace(returncode=0, stdout=b'{}')):
            code, receipt = release.execute('verify-prepared', self.kit(), self.checkout)
        self.assertEqual(code, 2); self.assertEqual(receipt['child_returncode'], 0)
        self.assertIn('FAILED', receipt['status'])

    def test_postflight_exit2_without_final_marker_is_not_qualified(self):
        with mock.patch.object(release.subprocess, 'run', return_value=types.SimpleNamespace(returncode=2)):
            code, receipt = release.execute('postflight', self.kit(), self.checkout, self.base / 'failed-post')
        self.assertEqual(code, 2); self.assertEqual(receipt['child_returncode'], 2)
        self.assertEqual(receipt['status'], 'CANONICAL_FINAL_REPORT_NOT_QUALIFIED_REVIEW_REQUIRED')

    def post_marker(self, kit, out, binding):
        root = out / 'canonical'; root.mkdir(mode=0o700)
        payload = b'{"synthetic_diagnostic":true}\n'; self.write(root / 'diagnostic.json', payload)
        binder = REAL_CANONICAL.GeneratedOutputBinding(root, publication_profile='postflight')
        binder.file('diagnostic.json', digest(payload), len(payload))
        report = {'format': 'PRISMA_CURRENT_FOUR_DB_POSTFLIGHT_V1', 'mode': 'postflight', 'scope': 'all',
                  'status': 'POSTFLIGHT_PREPARED_REVIEW_REQUIRED', 'no_connections_made': True,
                  'application_allowed': False, 'ready_for_cutover': False, 'review_required': True,
                  'current_target_manifest_sha256': binding[1],
                  'current_target_sha256': {n: self.manifest['files'][r]['sha256'] for n, r in
                                             self.manifest['current_targets']['target_files'].items()},
                  'implementation_sha256': self.runtime, 'contract_sha256': self.contracts,
                  'generated_artifacts': binder.report()}
        marker = self.canonical.PUBLICATION_PROFILES['postflight'][1]
        self.write(root / marker, (json.dumps(report) + '\n').encode())

    def test_valid_review_marker_uses_real_existing_artifact_binder(self):
        kit = self.kit(); out = release.fresh_output(self.base / 'valid-post', kit, self.checkout)
        binding = release.rebind_targets(kit, out); self.post_marker(kit, out, binding)
        result = release.qualify_child('postflight', kit, self.canonical, out, binding, 2)
        self.assertEqual(result['status'], 'POSTFLIGHT_PREPARED_REVIEW_REQUIRED')
        self.write(out / 'canonical/diagnostic.json', b'tampered')
        with self.assertRaises(Exception): release.qualify_child('postflight', kit, self.canonical, out, binding, 2)

    def test_invalid_modes_and_output_arguments(self):
        args = ['--kit-root', str(self.root), '--canonical-checkout', str(self.checkout),
                '--expected-manifest-sha256', self.anchor]
        with contextlib.redirect_stderr(io.StringIO()), self.assertRaises(SystemExit):
            release.main(['--mode', 'apply', *args])
        with contextlib.redirect_stderr(io.StringIO()):
            self.assertEqual(release.main(['--mode', 'inspect', *args, '--out-private', str(self.base / 'unused')]), 2)
            self.assertEqual(release.main(['--mode', 'prepare', *args]), 2)


if __name__ == '__main__':
    unittest.main()
