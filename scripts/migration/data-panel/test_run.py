import copy
import hashlib
import importlib.util
import json
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('data_panel', Path(__file__).with_name('run.py'))
panel = importlib.util.module_from_spec(spec)
spec.loader.exec_module(panel)


class DataPanel(unittest.TestCase):
    def test_bounded_copy_review_is_preserved_not_global_pass(self):
        report = {'all_batches_visited': True, 'all_selected_batches_visited': True,
            'divergent': 0, 'initial_snapshot_conflict_rows': 979,
            'verified_matching_snapshot_conflict_rows': 964,
            'unresolved_snapshot_conflict_rows': 15, 'selected_review_required': False,
            'inserted': 0, 'already_present': 3075, 'missing': 0, 'review_required': True}
        original = copy.deepcopy(report)
        panel.validate_result(report, 'inserts', 'verify')
        self.assertEqual(report, original)
        for field, bad in [('divergent', 1), ('unresolved_snapshot_conflict_rows', 16),
                           ('verified_matching_snapshot_conflict_rows', 963),
                           ('all_batches_visited', False), ('already_present', 3074)]:
            with self.subTest(field=field), self.assertRaises(panel.Stop):
                panel.validate_result({**report, field: bad}, 'inserts', 'verify')

    def test_admin_short_or_divergent_copy_is_never_success(self):
        report = {'operation': 'ADMINISTRATIVE_INVOICE_COPY_V1', 'all_batches_visited': True,
            'all_selected_batches_visited': True, 'divergent': 0, 'review_required': False,
            'inserted': 0, 'already_present': 65, 'missing': 0}
        panel.validate_result(report, 'admin', 'verify')
        for change in ({'already_present': 64}, {'divergent': 1}, {'review_required': True},
                       {'already_present': 64, 'missing': 1}):
            with self.subTest(change=change), self.assertRaises(panel.Stop):
                panel.validate_result({**report, **change}, 'admin', 'verify')

    def test_modified_package_and_symlink_block_before_import(self):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            source = root / 'source.py'
            source.write_text('fixture')
            manifest = root / 'package.json'
            manifest.write_text(json.dumps({'format': 'PRISMA_DATA_PANEL_V1',
                                           'files': {'source.py': panel.digest(source)}}))
            expected = panel.digest(manifest)
            with patch.object(panel, 'ROOT', root):
                panel.verify_package(expected)
                source.write_text('changed')
                with self.assertRaisesRegex(panel.Stop, 'PACKAGE_FILE_CHANGED'):
                    panel.verify_package(expected)
                source.unlink()
                source.symlink_to(manifest)
                with self.assertRaisesRegex(panel.Stop, 'SYMLINK_REFUSED'):
                    panel.verify_package(expected)
                with self.assertRaisesRegex(panel.Stop, 'PACKAGE_MANIFEST_CHANGED'):
                    panel.verify_package('0' * 64)


if __name__ == '__main__':
    unittest.main()
