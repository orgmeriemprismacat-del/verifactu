"""Synthetic, offline completeness tests; no MySQL, PII, or real dumps."""
from pathlib import Path
import hashlib
import json
from tempfile import TemporaryDirectory
import unittest
import verify_nonfiscal_batch_bundle as v


def sha(contents):
    return hashlib.sha256(contents).hexdigest()


def fixture(root, n=3):
    bundle = root / 'bundle'
    bundle.mkdir()
    mapping = {'target_primary_keys': {'web_dev': {'inscripcions': ['ID']}}}
    (root / 'verified_pk_map.json').write_text(json.dumps(mapping))
    batches = []
    for idx in range(1, n+1):
        record = {'columns': ['ID', 'NOM'], 'pk': ['ID'],
                  'values': [str(idx), "'Example'"]}
        blob = (json.dumps(record) + '\n').encode()
        relative = f'web_dev/inscripcions/batch-{idx:05}.jsonl'
        p = bundle / relative
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(blob)
        batches.append({'id': idx, 'schema': 'web_dev', 'table': 'inscripcions',
                        'kind': 'REVIEW', 'file': relative, 'sha256': sha(blob),
                        'rows': 1, 'unresolved_snapshot_conflicts': 2})
    report = {'format': v.FORM, 'status': 'PREPARED_NOT_EXECUTED',
              'source_file_sha256': {'web_dev/delta.sql': 'f'*64},
              'batch_size': 1, 'total_rows': n, 'batches': batches,
              'unresolved_source_vs_dest_conflicts': {'web_dev.inscripcions': 2},
              'uc011_data_migrated': False, 'no_implicit_permissions': True}
    (bundle / 'manifest.json').write_text(json.dumps(report))
    return bundle, report


class IntegrityTests(unittest.TestCase):
    def test_complete_private_package(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            result = v.verify(bundle, root)
            self.assertEqual(result['verified_rows'], 3)
            self.assertEqual(result['verified_batches'], 3)
            self.assertEqual(result['unresolved_conflict_rows'], 2)
            self.assertFalse(result['application_allowed'])

    def test_omitted_batch_refused(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['batches'].pop(1)
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'NONCONTIGUOUS_BATCH_ID'):
                v.verify(bundle, root)

    def test_missing_last_chunk_refused_by_total(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['batches'].pop()
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'INCOMPLETE_OR_EXTRA_BATCH_COVERAGE'):
                v.verify(bundle, root)

    def test_modified_row_refused_even_if_count_same(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            p = bundle / manifest['batches'][0]['file']
            p.write_text(p.read_text().replace('Example', 'Other'))
            with self.assertRaisesRegex(v.PackageError, 'BATCH_CONTENT_SHA_MISMATCH'):
                v.verify(bundle, root)

    def test_duplicate_pk_across_batches_refused_after_hash_refresh(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            other = bundle / manifest['batches'][1]['file']
            other.write_bytes((bundle / manifest['batches'][0]['file']).read_bytes())
            manifest['batches'][1]['sha256'] = sha(other.read_bytes())
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'REPEATED_SOURCE_PK_ACROSS_BATCHES'):
                v.verify(bundle, root)

    def test_fiscal_destination_and_class_downgrade_refused(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['batches'][0]['schema'] = 'sif_dev'
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'UNAPPROVED_BATCH_DESTINATION'):
                v.verify(bundle, root)
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['batches'][0]['kind'] = 'CORE'
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'BATCH_REVIEW_CLASSIFICATION_CHANGED'):
                v.verify(bundle, root)

    def test_authority_count_tampering_refused(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['batches'][1]['unresolved_snapshot_conflicts'] = 0
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'BATCH_AUTHORITY_INDEX_TAMPERED'):
                v.verify(bundle, root)

    def test_duplicate_json_key_refused(self):
        with self.assertRaisesRegex(v.PackageError, 'DUPLICATED_JSON_OBJECT_KEY'):
            v.json_strict('{"id":1,"id":2}')

    def test_external_manifest_digest_pin(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            digest = sha((bundle / 'manifest.json').read_bytes())
            self.assertEqual(v.verify(bundle, root, digest)['manifest_sha256'], digest)
            with self.assertRaisesRegex(v.PackageError, 'EXPECTED_MANIFEST_SHA_MISMATCH'):
                v.verify(bundle, root, '0'*64)

    def test_extra_unlisted_chunk_refused(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            (bundle / 'web_dev' / 'inscripcions' / 'batch-99999.jsonl').write_text('{}\n')
            with self.assertRaisesRegex(v.PackageError, 'UNLISTED_PRIVATE_JSONL_FILE'):
                v.verify(bundle, root)

    def test_known_insert_and_source_update_journals_allowed_at_bundle_root(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            for name in ('batch_execution_log.jsonl', 'source_update_execution_log.jsonl'):
                (bundle / name).write_text('{"status":"DRY_RUN"}\n')
            result = v.verify(bundle, root)
            self.assertEqual((result['verified_rows'], result['verified_batches']), (3, 3))
            self.assertFalse(result['application_allowed'])

    def test_unknown_and_nested_journal_names_still_refused(self):
        for name in ('unknown_execution_log.jsonl',
                     'web_dev/inscripcions/source_update_execution_log.jsonl'):
            with self.subTest(name=name), TemporaryDirectory() as d:
                root = Path(d)
                bundle, manifest = fixture(root)
                (bundle / name).write_text('{"status":"COMMITTED"}\n')
                with self.assertRaisesRegex(v.PackageError, 'UNLISTED_PRIVATE_JSONL_FILE'):
                    v.verify(bundle, root)

    def test_known_journal_symlink_does_not_bypass_extra_file_guard(self):
        for name in ('batch_execution_log.jsonl', 'source_update_execution_log.jsonl'):
            with self.subTest(name=name), TemporaryDirectory() as d:
                root = Path(d)
                bundle, manifest = fixture(root)
                target = root / 'outside.jsonl'
                target.write_text('{"status":"COMMITTED"}\n')
                (bundle / name).symlink_to(target)
                with self.assertRaisesRegex(v.PackageError, 'UNLISTED_PRIVATE_JSONL_FILE'):
                    v.verify(bundle, root)

    def test_uc011_flag_must_be_false(self):
        with TemporaryDirectory() as d:
            root = Path(d)
            bundle, manifest = fixture(root)
            manifest['uc011_data_migrated'] = True
            (bundle / 'manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(v.PackageError, 'UNAUTHORIZED_PACKAGE_STATE'):
                v.verify(bundle, root)


if __name__ == '__main__':
    unittest.main()
