"""C43 admits one exact ordered append; the historical inventory stays bounded."""
import copy
import hashlib
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE / 'sif_dev'))
import prepare_pending_migrations as planner


class C43PendingInventory(unittest.TestCase):
    def setUp(self):
        self.original = ['original_%03d.sql' % number for number in range(88)]
        self.temporary = tempfile.TemporaryDirectory(prefix='prisma-c43-inventory-')
        self.addCleanup(self.temporary.cleanup)
        self.checkout = Path(self.temporary.name)
        directory = self.checkout / 'sif/database/migrations'
        directory.mkdir(parents=True)
        for name, expected in planner.C43_REVIEWED_EXTENSIONS.items():
            source = HERE.parents[2] / 'sif/database/migrations' / name
            raw = source.read_bytes()
            self.assertEqual(hashlib.sha256(raw).hexdigest(), expected)
            (directory / name).write_bytes(raw)
        self.report = {'applied_count': 58, 'canonical_count': 149,
            'pending': [{'name': name} for name in
                        [*self.original, *planner.C43_REVIEWED_EXTENSIONS]]}

    def validate(self, report=None, profile=planner.C43_REVIEW_PROFILE):
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            return planner.validate_reviewed_inventory(self.checkout,
                self.report if report is None else report, self.original, review_profile=profile)

    def test_only_explicit_c43_accepts_the_exact149_ordered_extension(self):
        self.validate()
        self.assertEqual(len(planner.REVIEWED_EXTENSIONS), 2)
        with self.assertRaisesRegex(planner.Stop, 'inventory drift'):
            self.validate(profile='current90')

    def test_old148_profile_is_still_reproducible_and_is_not_c43(self):
        report = copy.deepcopy(self.report)
        report['canonical_count'] = 148
        report['pending'] = report['pending'][:-1]
        self.validate(report, profile='current90')
        with self.assertRaisesRegex(planner.Stop, 'inventory drift'):
            self.validate(report)

    def test_missing_predecessor_duplicate_or_unknown_future_source_is_rejected(self):
        variants = []
        for name in planner.REVIEWED_EXTENSIONS:
            report = copy.deepcopy(self.report)
            report['pending'] = [row for row in report['pending'] if row['name'] != name]
            report['canonical_count'] -= 1
            variants.append(report)
        duplicate = copy.deepcopy(self.report)
        duplicate['pending'].append(duplicate['pending'][-1])
        variants.append(duplicate)
        future = copy.deepcopy(self.report)
        future['canonical_count'] += 1
        future['pending'].append({'name': '2026_11_05_unreviewed.sql'})
        variants.append(future)
        for report in variants:
            with self.subTest(rows=len(report['pending'])), self.assertRaises(planner.Stop):
                self.validate(report)

    def test_hold_source_content_or_symlink_cannot_be_adopted(self):
        path = self.checkout / 'sif/database/migrations' / planner.COEXISTENCE_HOLD_EXTENSION
        original = path.read_bytes()
        path.write_bytes(original + b'\n-- unreviewed append\n')
        with self.assertRaisesRegex(planner.Stop, 'extension SHA256 drift'):
            self.validate()
        path.unlink()
        target = self.checkout / 'unchanged-copy.sql'
        target.write_bytes(original)
        path.symlink_to(target)
        with self.assertRaisesRegex(planner.Stop, 'extension SHA256 drift'):
            self.validate()

    def test_changed_baseline_ledger_count_or_unknown_profile_is_rejected(self):
        report = copy.deepcopy(self.report)
        report['applied_count'] = 59
        with self.assertRaisesRegex(planner.Stop, 'inventory drift'):
            self.validate(report)
        with self.assertRaisesRegex(planner.Stop, 'Unknown reviewed'):
            self.validate(profile='any-future-source')


if __name__ == '__main__':
    unittest.main()
