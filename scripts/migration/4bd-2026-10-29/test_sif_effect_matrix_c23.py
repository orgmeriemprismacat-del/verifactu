"""Current C23 source classification; shared technical review never grants business authority."""
import copy
import hashlib
import json
from pathlib import Path
import socket
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE / 'sif_dev'))
import prepare_execution_effect_matrix as matrix

INSTALLED_REPO = matrix.REPO
_COMPAT_TEMP = tempfile.TemporaryDirectory(prefix='prisma-c23-source-data-')
COMPAT_REPO = Path(_COMPAT_TEMP.name)


def historical_c23_source_data():
    """0695418 Git blobs are data; the installed inspector remains canonical."""
    revision = '0695418a536dcb4d5d6a40e72748f667c84e1b99'
    note_paths = [matrix.NOTES.relative_to(INSTALLED_REPO), matrix.C22_NOTES.relative_to(INSTALLED_REPO),
        matrix.C23_NOTES.relative_to(INSTALLED_REPO),
        matrix.NOTES.relative_to(INSTALLED_REPO).with_name('execution_effect_review_notes_current.json')]
    parent = json.loads(subprocess.check_output(['git', 'show', revision + ':' + str(note_paths[1])], cwd=INSTALLED_REPO))
    delta = json.loads(subprocess.check_output(['git', 'show', revision + ':' + str(note_paths[2])], cwd=INSTALLED_REPO))
    effective = matrix.expand_c23_notes(parent, delta)
    paths = {Path(ref['path']) for ref in matrix.c22_reference_inventory(effective).values()} | set(note_paths)
    paths |= {Path(path) for path in subprocess.check_output(['git', 'ls-tree', '-r', '--name-only',
        revision, str(matrix.STRUCTURE_REL)], cwd=INSTALLED_REPO, text=True).splitlines()}
    paths |= {p.relative_to(INSTALLED_REPO) for p in (INSTALLED_REPO / 'sif/database/migrations').glob('*.sql')}
    paths |= {matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
    for path in paths:
        target = COMPAT_REPO / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(subprocess.check_output(['git', 'show', revision + ':' + str(path)], cwd=INSTALLED_REPO))


historical_c23_source_data()


def compose_c23(repo, *args, **kwargs):
    kwargs.setdefault('review_profile', 'current90-c23')
    return matrix.compose(repo, *args, **kwargs)


class C23SourceClassification(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.parent_raw = matrix.C22_NOTES.read_bytes()
        cls.parent = json.loads(cls.parent_raw)
        cls.delta = json.loads(matrix.C23_NOTES.read_bytes())
        cls.previous = json.loads((COMPAT_REPO / matrix.C22_MATRIX_REL).read_bytes())
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = compose_c23(COMPAT_REPO)

    def test_historical_profile_has86_domain4_shared0_unreviewed_and_no_functional_approvals(self):
        self.assertEqual(self.report['routing_review']['profile'], 'current90-c23')
        summary = self.report['summary']
        self.assertEqual(summary['files_with_domain_review_routing'], 86)
        self.assertEqual(summary['files_with_technical_shared_review_routing'], 4)
        self.assertEqual(summary['files_unreviewed'], 0)
        self.assertEqual(summary['files_without_accredited_review_routing'], 0)
        self.assertEqual(summary['functional_effect_approvals_granted'], 0)
        self.assertFalse(self.report['application_allowed'])
        self.assertFalse(self.report['ledger_adoption_allowed'])
        self.assertFalse(self.report['semantic_effects_approved'])
        self.assertFalse(self.report['full_package_certified_complete'])
        for row in self.report['files']:
            self.assertTrue(row['review_assignment_is_not_functional_approval'])
            self.assertFalse(row['semantic_effects_approved'])
            self.assertFalse(row['application_allowed'])

    def test_four_shared_contracts_remain_outside_domain_routes(self):
        shared = [row for row in self.report['files'] if row['routing_classification'] == 'TECHNICAL_SHARED']
        self.assertEqual([row['step'] for row in shared], [25, 32, 43, 88])
        for row in shared:
            self.assertNotEqual(row['review_owner_routing'][0]['status'], 'UNKNOWN')
            self.assertNotIn('route', row['review_owner_routing'][0])
            self.assertTrue(row['technical_shared_review_routing'])
            self.assertNotIn('FUNCTIONAL_OWNER_NOT_ACCREDITED', row['blockers'])
            for route in row['technical_shared_review_routing']:
                self.assertEqual(route['routing_classification'], 'TECHNICAL_SHARED')
                self.assertFalse(route['is_functional_domain_route'])
                self.assertFalse(route['requires_exclusive_functional_owner'])
                self.assertFalse(route['functional_approval_granted'])
                self.assertFalse(route['execution_authority_granted'])
        text = matrix.markdown(self.report)
        self.assertIn('Això no són90 aprovacions funcionals', text)
        self.assertIn('## Contractes tècnics compartits', text)

    def test_canonical_claim_domain_and_shared_outbox_do_not_approve_historic140_or_cutover(self):
        claim = self.report['files'][5]
        outbox = self.report['files'][9]
        self.assertEqual(claim['routing_classification'], 'DOMAIN')
        self.assertEqual(claim['review_owner_routing'][0]['route'], 'UC012_CANONICAL_SOURCE224_CLAIM_REVIEW')
        self.assertEqual(outbox['review_owner_routing'][0]['route'], 'UC058_SHARED_OUTBOX_WITH_UC012_UC049_CALLERS')
        self.assertIn('705', claim['review_owner_routing'][0]['limits'])
        self.assertIn('No historic reason/timestamp backfill', outbox['review_owner_routing'][0]['limits'])
        review = self.report['routing_review']
        self.assertFalse(review['historic140_data_conversion_or_operational_cutover_approved'])
        self.assertTrue(review['source_observation']['pr821']['merged'])
        self.assertFalse(review['source_observation']['pr140']['merged'])
        self.assertFalse(review['source_observation']['functional_fiscal_or_activation_approval_granted'])

    def test_all148_SQL_effects_and_published_c22_metadata_are_preserved(self):
        self.assertEqual(hashlib.sha256(self.parent_raw).hexdigest(), matrix.C22_NOTES_SHA256)
        matrix_raw = (COMPAT_REPO / matrix.C22_MATRIX_REL).read_bytes()
        self.assertEqual(hashlib.sha256(matrix_raw).hexdigest(), matrix.C22_MATRIX_SHA256)
        self.assertEqual(self.report['all_canonical_source_files_checked'], 148)
        for old, current in zip(self.previous['files'], self.report['files']):
            self.assertEqual(old['canonical_full_file'], current['canonical_full_file'])
            self.assertEqual(old['effects_from_existing_inventory'], current['effects_from_existing_inventory'])
        effective = matrix.expand_c23_notes(self.parent, self.delta)
        self.assertEqual(effective['owner_routing'][:len(self.parent['owner_routing'])], self.parent['owner_routing'])
        self.assertEqual(effective['reviewed_runtime_evidence_updates'], self.parent['reviewed_runtime_evidence_updates'])
        self.assertEqual(effective['historical_c22_reviewed_unknowns'], self.parent['reviewed_unknowns'])
        self.assertEqual(effective['reviewed_unknowns'], {})

    def test_classification_scope_and_technical_to_functional_promotion_are_rejected(self):
        changes = [
            lambda n: n['classification'].update(domain_review_routed_files=90),
            lambda n: n['classification'].update(functional_effect_approvals_granted=1),
            lambda n: n['classification'].update(application_allowed=True),
            lambda n: n['technical_shared_routes'][0].update(is_functional_domain_route=True),
            lambda n: n['technical_shared_routes'][0].update(routing_classification='DOMAIN'),
            lambda n: n['technical_shared_routes'][0].update(functional_approval_granted=True),
            lambda n: n['technical_shared_routes'][0].update(functional_owner='UC008'),
            lambda n: n['additional_domain_routes'][0].update(execution_authority_granted=True),
            lambda n: n['technical_shared_routes'].pop(),
            lambda n: n['additional_domain_routes'][0]['migration_files'].append(
                n['technical_shared_routes'][0]['migration_files'][0]),
            lambda n: n['reviewed_parent_notes'].update(sha256='0' * 64),
            lambda n: n['evidence'].update({next(iter(self.parent['evidence'])): {}}),
            lambda n: n['source_observation']['pr821'].update(merged=False),
            lambda n: n['source_observation'].update(functional_fiscal_or_activation_approval_granted=True),
        ]
        for change in changes:
            with self.subTest(change=change):
                notes = copy.deepcopy(self.delta)
                change(notes)
                with self.assertRaises(matrix.Stop):
                    matrix.validate_c23_delta(self.parent, notes)

    def test_closed_source_rebases_bind_old_new_bytes_and_actual_full_ranges(self):
        inventory = matrix.c22_reference_inventory(self.parent)
        expected = {key for key, ref in inventory.items() if ref['path'] in matrix.C23_SOURCE_UPDATE_PATHS}
        self.assertEqual(set(self.delta['reviewed_source_updates']), expected)
        for key, update in self.delta['reviewed_source_updates'].items():
            self.assertEqual(update['previous_reference'], inventory[key])
            current = update['current_reference']
            raw = (COMPAT_REPO / current['path']).read_bytes()
            self.assertEqual(current['expected_source_sha256'], hashlib.sha256(raw).hexdigest())
            if update['range_policy'] == 'EXPLICIT_FULL_CURRENT_FILE':
                self.assertEqual(current['lines'], [1, len(raw.decode().splitlines())])
            else:
                self.assertEqual(current['lines'], update['previous_reference']['lines'])
        transition = self.delta['reviewed_source_updates']['general:check_transition_recovery_contract']
        self.assertEqual(transition['previous_source_sha256'], transition['current_reference']['expected_source_sha256'])
        self.assertEqual(transition['previous_reference']['lines'], [1, 419])
        self.assertEqual(transition['current_reference']['lines'], [1, 437])
        self.assertIn('UNCHANGED_PHP_BYTES', transition['reason'])
        for change in (
            lambda n: n['reviewed_source_updates'].pop(next(iter(n['reviewed_source_updates']))),
            lambda n: next(iter(n['reviewed_source_updates'].values())).update(previous_source_sha256='0' * 64),
            lambda n: next(iter(n['reviewed_source_updates'].values()))['current_reference'].update(path='sif/other.php'),
        ):
            notes = copy.deepcopy(self.delta)
            change(notes)
            with self.assertRaises(matrix.Stop):
                matrix.validate_c23_delta(self.parent, notes)

    def test_current_c22_profile_blocks_new_source_bytes_and_new_pdo_helpers_are_annexes(self):
        with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
            matrix.compose(COMPAT_REPO, review_profile='current90-c22')
        for key in ('c23_readonly_pdo_contract', 'c23_uc011_qualified_coverage_read_contract',
                    'c23_readiness_qualified_read_contract'):
            self.assertNotIn(key, self.parent['evidence'])
            ref = self.delta['evidence'][key]
            matrix.evidence(COMPAT_REPO, ref)
            changed = {**ref, 'expected_source_sha256': '0' * 64}
            with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                matrix.evidence(COMPAT_REPO, changed)

    def test_explicit_c23_cli_emits_historical_classes_and_refuses_replacing_a_report(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'c23.json'
            command = [sys.executable, str(matrix.HERE / 'prepare_execution_effect_matrix.py'),
                       '--checkout', str(COMPAT_REPO), '--review-profile', 'current90-c23', '--out-report', str(path)]
            result = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            emitted = json.loads(path.read_text())
            self.assertEqual(emitted['summary']['files_with_domain_review_routing'], 86)
            self.assertEqual(emitted['summary']['files_with_technical_shared_review_routing'], 4)
            before = path.read_bytes()
            replay = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(replay.returncode, 2)
            self.assertEqual(path.read_bytes(), before)
            self.assertFalse(emitted['application_allowed'])


if __name__ == '__main__':
    unittest.main()
