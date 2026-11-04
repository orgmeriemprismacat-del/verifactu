"""Integrity failures for the private reproduction transport, without any DB."""
import hashlib
import io
import json
from pathlib import Path
import stat
import tempfile
import unittest
import warnings
import zipfile
from copy import deepcopy

import package_4bd_reproduction as package


def digest(raw):
    return hashlib.sha256(raw).hexdigest()


class ReproductionPackagingTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.root = Path(self.temp.name)
        self.runtime = {'example_runtime.py': 'a' * 64}
        self.contracts = {'contract.json': 'b' * 64}

    def tearDown(self):
        self.temp.cleanup()

    def fixture(self, changes=None, *, stale_runtime=False, wrong_payload=False,
                extra=None):
        report = {'implementation_sha256': dict(self.runtime),
                  'contract_sha256': dict(self.contracts)}
        if stale_runtime:
            report['implementation_sha256']['example_runtime.py'] = 'c' * 64
        report_raw = json.dumps(report).encode()
        payloads = {package.REPORT_MEMBER: report_raw,
                    'migracio-C43/README.md': b'private source fixture\n'}
        inventory = {name: {'bytes': len(raw), 'sha256': digest(raw), 'mode': '0600'}
                     for name, raw in payloads.items()}
        if wrong_payload:
            payloads['migracio-C43/README.md'] = b'mutated after manifest\n'
        if changes:
            payloads.update(changes)
        raw = json.dumps({'format': 'PRISMA_C43_PRIVATE_ARCHIVE_MANIFEST_V1',
                          'files': inventory}).encode()
        payloads[package.PRIMARY_MANIFEST] = raw
        path = self.root / 'primary.zip'
        with zipfile.ZipFile(path, 'w') as z:
            z.writestr(package.directory_info('migracio-C43'), b'')
            z.writestr(package.directory_info('migracio-C43/empty-preserved'), b'')
            for name, body in payloads.items():
                z.writestr(package.file_info(name), body)
            if extra:
                info, body = extra
                with warnings.catch_warnings():
                    warnings.simplefilter('ignore', UserWarning)
                    z.writestr(info, body)
        path.chmod(0o600)
        return path, package.sha256_file(path), digest(report_raw)

    def validate(self, path, sha, report_sha):
        return package.validate_primary_archive(path, sha, self.runtime, self.contracts,
                                                expected_report_sha256=report_sha)

    def test_valid_primary_preserves_empty_directories_and_exact_report(self):
        path, sha, report_sha = self.fixture()
        result = self.validate(path, sha, report_sha)
        self.assertIn('migracio-C43/empty-preserved', result['directories'])
        self.assertEqual(result['files'][package.REPORT_MEMBER]['sha256'], report_sha)
        self.assertEqual(package.sha256_file(path), sha)

    def test_changed_outer_archive_fails_external_anchor(self):
        path, sha, report_sha = self.fixture()
        with path.open('ab') as f:
            f.write(b'changed')
        with self.assertRaisesRegex(package.PackagingError, 'ARCHIVE_SHA'):
            self.validate(path, sha, report_sha)

    def test_payload_change_cannot_be_hidden_by_unchanged_manifest(self):
        path, sha, report_sha = self.fixture(wrong_payload=True)
        with self.assertRaisesRegex(package.PackagingError, 'MEMBER_SHA_OR_SIZE'):
            self.validate(path, sha, report_sha)

    def test_stale_runtime_hash_is_rejected_even_with_rehashed_archive(self):
        path, sha, report_sha = self.fixture(stale_runtime=True)
        with self.assertRaisesRegex(package.PackagingError, 'CODE_OR_CONTRACT'):
            self.validate(path, sha, report_sha)

    def test_unmanifested_file_is_rejected(self):
        path, sha, report_sha = self.fixture(changes={'migracio-C43/unlisted': b'extra'})
        with self.assertRaisesRegex(package.PackagingError, 'FILE_SET'):
            self.validate(path, sha, report_sha)

    def test_traversal_absolute_and_windows_paths_are_rejected(self):
        for name in ('../outside', '/absolute', 'migracio-C43/../outside',
                     'migracio-C43//empty', 'C:/drive', 'migracio-C43\\file'):
            with self.subTest(name=name), self.assertRaises(package.PackagingError):
                package.safe_relative(name)

    def test_duplicate_file_is_rejected(self):
        extra = (package.file_info('migracio-C43/README.md'), b'duplicate')
        path, sha, report_sha = self.fixture(extra=extra)
        with self.assertRaisesRegex(package.PackagingError, 'DUPLICATE'):
            self.validate(path, sha, report_sha)

    def test_directory_file_same_name_is_rejected(self):
        info = package.directory_info('migracio-C43/README.md')
        path, sha, report_sha = self.fixture(extra=(info, b''))
        with self.assertRaisesRegex(package.PackagingError, 'COLLIDING'):
            self.validate(path, sha, report_sha)

    def test_symlink_member_is_rejected(self):
        info = package.file_info('migracio-C43/link')
        info.external_attr = (stat.S_IFLNK | 0o600) << 16
        path, sha, report_sha = self.fixture(extra=(info, b'/outside'))
        with self.assertRaisesRegex(package.PackagingError, 'SYMLINK'):
            self.validate(path, sha, report_sha)

    def test_world_readable_member_is_rejected(self):
        info = package.file_info('migracio-C43/public')
        info.external_attr = (stat.S_IFREG | 0o644) << 16
        path, sha, report_sha = self.fixture(extra=(info, b'exposed'))
        with self.assertRaisesRegex(package.PackagingError, 'FILE_MODE'):
            self.validate(path, sha, report_sha)

    def test_disk_source_mutation_is_caught_while_copying(self):
        source = self.root / 'source.sql'
        source.write_bytes(b'known source')
        record = package.disk_record('sources/originals/source.sql', source)
        source.write_bytes(b'changed source')
        with zipfile.ZipFile(self.root / 'output.zip', 'w') as z:
            with self.assertRaisesRegex(package.PackagingError, 'SOURCE_CHANGED'):
                package._write_record(z, record, None)

    def test_streamed_member_larger_than_buffer_roundtrips(self):
        raw = b'fixed\x00bytes' * (package.BLOCK // 3)
        record = package.Record('private/data.sql', digest(raw), len(raw), data=raw)
        path = self.root / 'stream.zip'
        with zipfile.ZipFile(path, 'w') as z:
            package._write_record(z, record, None)
        with zipfile.ZipFile(path) as z:
            self.assertEqual(z.read('kit-C44/private/data.sql'), raw)

    def classification_fixture(self):
        binding = {'components': {'a.json': 'a' * 64},
                   'evidence': {'consumer.php:17': {'path': 'app/consumer.php',
                        'sha256': 'b' * 64, 'authority': 'CANDIDATE_REPOSITORY'}},
                   'canonical_sql': {'database/add.sql': 'c' * 64}}
        catalog = {'component_sha256': dict(binding['components']),
                   'evidence_files_sha256': {'app/consumer.php': {
                       'sha256': 'b' * 64, 'authority': 'CANDIDATE_REPOSITORY'}}}
        documents = {'a.json': {'consumer_code_sha256': {'consumer.php:17': 'b' * 64}}}
        return binding, catalog, documents

    def test_classification_inventory_preserves_catalog_and_declared_consumers(self):
        binding, catalog, documents = self.classification_fixture()
        pins = package.classification_code_pins(binding, catalog, documents)
        self.assertEqual(len(pins), 3)
        self.assertEqual(pins['app/consumer.php'], 'b' * 64)

    def test_c43_catalog_evidence_drift_cannot_be_rebound_silently(self):
        binding, catalog, documents = self.classification_fixture()
        binding['evidence']['consumer.php:17']['sha256'] = 'd' * 64
        with self.assertRaisesRegex(package.PackagingError, 'CATALOG_EVIDENCE'):
            package.classification_code_pins(binding, catalog, documents)

    def test_consumer_only_drift_is_rejected_even_outside_old_catalog(self):
        binding, catalog, documents = self.classification_fixture()
        catalog['evidence_files_sha256'] = {}
        binding['evidence']['consumer.php:17']['sha256'] = 'd' * 64
        with self.assertRaisesRegex(package.PackagingError, 'CONSUMER_CODE'):
            package.classification_code_pins(binding, catalog, documents)

    def test_code_path_collision_and_owner_fallback_are_rejected(self):
        binding, catalog, documents = self.classification_fixture()
        binding['canonical_sql']['app/consumer.php'] = 'd' * 64
        with self.assertRaisesRegex(package.PackagingError, 'PIN_COLLISION'):
            package.classification_code_pins(binding, catalog, documents)
        binding, catalog, documents = self.classification_fixture()
        binding['evidence']['consumer.php:17']['authority'] = 'UC011_OWNER_CHECKOUT_CONTENT_HASHED'
        with self.assertRaisesRegex(package.PackagingError, 'OWNER_FALLBACK'):
            package.classification_code_pins(binding, catalog, documents)

    def test_supplement_added_file_and_tampered_digest_are_rejected(self):
        directory = self.root / 'supplement'
        directory.mkdir()
        (directory / 'payload').write_bytes(b'immutable')
        manifest = {'format': 'PRISMA_C44_REVIEWED_SUPPLEMENT_INPUT_CLOSURE_V1',
                    'files': [{'file': 'payload', 'bytes': 9, 'sha256': digest(b'immutable')}]}
        (directory / 'manifest.json').write_text(json.dumps(manifest))
        records = package.tree_records(directory, 'supplements')
        package.validate_supplement_manifest(records, 'supplements')
        before = package.tree_inventory(directory)
        (directory / 'unexpected').write_bytes(b'new')
        self.assertNotEqual(before, package.tree_inventory(directory))
        with self.assertRaisesRegex(package.PackagingError, 'FILE_SET'):
            package.validate_supplement_manifest(package.tree_records(directory, 'supplements'),
                                                  'supplements')


if __name__ == '__main__':
    unittest.main()
