"""C28 closes only two Git-proven guard bindings and the EXEC28 append."""
import copy
import hashlib
import json
from pathlib import Path
import shutil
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
_COMPAT_TEMP = tempfile.TemporaryDirectory(prefix='prisma-c28-source-data-')
COMPAT_REPO = Path(_COMPAT_TEMP.name)


def historical_c28_source_data():
    """facec52d Git blobs are data; only the installed inspector executes."""
    revision = 'facec52d288958f05756b722f2b4cce261dc2776'
    note_paths = [note.relative_to(INSTALLED_REPO) for note in
                  (matrix.NOTES, matrix.C22_NOTES, matrix.C23_NOTES, matrix.C24_NOTES,
                   matrix.C25_NOTES, matrix.C26_NOTES, matrix.C27_NOTES, matrix.C28_NOTES)]
    raw_notes = [json.loads(subprocess.check_output(['git', 'show', revision + ':' + str(path)], cwd=INSTALLED_REPO))
                 for path in note_paths]
    parent = matrix.expand_c23_notes(raw_notes[1], raw_notes[2])
    parent = matrix.expand_c24_notes(parent, raw_notes[3])
    parent = matrix.expand_c25_notes(parent, raw_notes[4])
    parent = matrix.expand_c26_notes(parent, raw_notes[5])
    parent = matrix.expand_c27_notes(parent, raw_notes[6])
    effective = matrix.expand_c28_notes(parent, raw_notes[7])
    paths = {Path(ref['path']) for ref in matrix.c22_reference_inventory(effective).values()} | set(note_paths)
    paths.add(matrix.NOTES.relative_to(INSTALLED_REPO).with_name('execution_effect_review_notes_current.json'))
    paths |= {Path(path) for path in subprocess.check_output(['git', 'ls-tree', '-r', '--name-only',
        revision, str(matrix.STRUCTURE_REL)], cwd=INSTALLED_REPO, text=True).splitlines()}
    paths |= {path.relative_to(INSTALLED_REPO) for path in (INSTALLED_REPO / 'sif/database/migrations').glob('*.sql')}
    paths |= {matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
    for path in paths:
        target = COMPAT_REPO / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(subprocess.check_output(['git', 'show', revision + ':' + str(path)], cwd=INSTALLED_REPO))


historical_c28_source_data()


def compose_c28(repo, *args, **kwargs):
    kwargs.setdefault('review_profile', 'current90-c28')
    return matrix.compose(repo, *args, **kwargs)



class C28SourceBindings(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.delta = json.loads(matrix.C28_NOTES.read_bytes())
        cls.parent = matrix.load_c28_parent(COMPAT_REPO)
        cls.old_matrix = json.loads((COMPAT_REPO / matrix.C23_MATRIX_REL).read_bytes())
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = compose_c28(COMPAT_REPO)

    @classmethod
    def clone_source_inputs(cls, repo):
        effective = matrix.expand_c28_notes(cls.parent, cls.delta)
        paths = {Path(ref['path']) for ref in matrix.c22_reference_inventory(effective).values()}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / matrix.STRUCTURE_REL).rglob('*')
                  if path.is_file() and '__pycache__' not in path.parts}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / 'sif/database/migrations').glob('*.sql')}
        paths |= {notes.relative_to(matrix.REPO) for notes in (matrix.NOTES, matrix.C22_NOTES,
            matrix.C23_NOTES, matrix.C24_NOTES, matrix.C25_NOTES, matrix.C26_NOTES, matrix.C27_NOTES, matrix.C28_NOTES)}
        paths |= {matrix.NOTES.relative_to(matrix.REPO).with_name('execution_effect_review_notes_current.json'),
                  matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
        for path in paths:
            target = repo / path
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(COMPAT_REPO / path, target)

    def test_historical_c28_preserves86_domain4_shared_and_grants_no_authority(self):
        self.assertEqual(self.report['routing_review']['profile'], 'current90-c28')
        self.assertEqual(self.report['summary'], self.old_matrix['summary'])
        self.assertEqual(self.report['summary']['files_with_domain_review_routing'], 86)
        self.assertEqual(self.report['summary']['files_with_technical_shared_review_routing'], 4)
        self.assertEqual(self.report['summary']['files_unreviewed'], 0)
        self.assertEqual(self.report['summary']['functional_effect_approvals_granted'], 0)
        for key in ('application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved',
                    'full_package_certified_complete', 'actual_database_ledger_revalidated'):
            self.assertFalse(self.report[key])
        self.assertTrue(self.report['routing_review']['no_new_routing_or_functional_authority'])

    def test_148_sql90_effects_routes_classification_and_prior_source_observation_unchanged(self):
        self.assertEqual(self.report['all_canonical_source_files_checked'], 148)
        self.assertEqual(self.report['canonical_source_inventory_sha256'], self.old_matrix['canonical_source_inventory_sha256'])
        effective = matrix.expand_c28_notes(self.parent, self.delta)
        for key in ('owner_routing', 'technical_shared_routing', 'reviewed_unknowns',
                    'reviewed_runtime_evidence_updates', 'c23_reviewed_source_updates', 'c23_review',
                    'c24_reviewed_source_updates', 'c24_review', 'c25_reviewed_source_updates', 'c25_review',
                    'c26_reviewed_source_updates', 'c26_review', 'c27_reviewed_source_updates', 'c27_review'):
            self.assertEqual(effective[key], self.parent[key])
        for old, new in zip(self.old_matrix['files'], self.report['files']):
            for key in ('step', 'migration_file', 'canonical_full_file', 'effects_from_existing_inventory',
                        'routing_classification', 'application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved'):
                self.assertEqual(old[key], new[key])
            for key in ('review_owner_routing', 'technical_shared_review_routing'):
                clean = lambda rows: [{k: v for k, v in row.items() if k != 'evidence'} for row in rows]
                self.assertEqual(clean(old[key]), clean(new[key]))

    def test_exact_eleven_safety_one_gov_and_four_registry_references_only(self):
        inventory = matrix.c22_reference_inventory(self.parent)
        registry = {key for key, ref in inventory.items() if ref['path'] in matrix.C28_SOURCE_UPDATE_PATHS}
        self.assertEqual(len(registry), 4)
        self.assertEqual(len(matrix.C28_SAFETY_UPDATE_KEYS), 11)
        self.assertEqual(len(matrix.C28_FULL_SOURCE_UPDATES), 12)
        self.assertEqual(set(self.delta['reviewed_source_updates']), registry | set(matrix.C28_FULL_SOURCE_UPDATES))
        for key, update in self.delta['reviewed_source_updates'].items():
            old, new = inventory[key], update['current_reference']
            self.assertEqual(update['previous_reference'], old)
            self.assertEqual(new['path'], old['path'])
            self.assertEqual(new['anchor'], old['anchor'])
            raw = (COMPAT_REPO / new['path']).read_bytes()
            self.assertEqual(new['expected_source_sha256'], hashlib.sha256(raw).hexdigest())
            if key in registry:
                self.assertEqual(new['lines'], old['lines'])
            else:
                self.assertEqual(update, matrix.C28_FULL_SOURCE_UPDATES[key])
                self.assertEqual(new['lines'], [1, len(raw.decode().splitlines())])
                previous = subprocess.check_output(['git', 'show',
                    'b231b004022c9f4733d79882191e079de47852bb:' + old['path']], cwd=INSTALLED_REPO)
                self.assertEqual(update['previous_source_sha256'], hashlib.sha256(previous).hexdigest())
                self.assertEqual(update['current_source_evidence']['git_commit'],
                                 '43d38e35dda540f297057eb1ea0f1fffc7ac33ec')
                blob = hashlib.sha1(b'blob ' + str(len(raw)).encode() + b'\0' + raw).hexdigest()
                self.assertEqual(update['current_source_evidence']['git_blob'], blob)
                if key == matrix.C28_GOV_GUARD_UPDATE_KEY:
                    self.assertNotIn('expected_source_sha256', old)
                else:
                    self.assertEqual(old['expected_source_sha256'], update['previous_source_sha256'])
            matrix.evidence(COMPAT_REPO, new)

    def test_closed_rebase_rejects_other_paths_ranges_hashes_or_authority(self):
        guard = next(iter(matrix.C28_SAFETY_UPDATE_KEYS))
        gov = matrix.C28_GOV_GUARD_UPDATE_KEY
        changes = [
            lambda n: n.update(additional_domain_routes=[]),
            lambda n: n['classification_inherited'].update(domain_review_routed_files=90),
            lambda n: n['authority'].update(new_functional_routes=1),
            lambda n: n['authority'].update(application_allowed=True),
            lambda n: n['authority'].update(source_observation_changed=True),
            lambda n: n['reviewed_parent_notes'].update(sha256='0' * 64),
            lambda n: n['preserved_structural_snapshot'].update(sha256='0' * 64),
            lambda n: n['reviewed_source_updates'].pop(guard),
            lambda n: n['reviewed_source_updates'].pop(gov),
            lambda n: n['reviewed_source_updates'][guard].update(previous_source_sha256='0' * 64),
            lambda n: n['reviewed_source_updates'][guard]['current_reference'].update(lines=[1, 697]),
            lambda n: n['reviewed_source_updates'][guard]['current_reference'].update(path='sif/other.php'),
            lambda n: n['reviewed_source_updates'][guard]['current_reference'].update(anchor='other'),
            lambda n: n['reviewed_source_updates'][guard]['current_source_evidence'].update(git_blob='0' * 40),
            lambda n: n['reviewed_source_updates'][gov]['previous_reference'].update(expected_source_sha256='e620f664c09fa143340088956467cb6799989f94e828ef61c40dd8d3f52d90e4'),
            lambda n: n['reviewed_source_updates'][gov]['current_reference'].update(lines=[1, 5000]),
            lambda n: n['reviewed_source_updates'][gov]['previous_source_evidence'].update(git_commit='0' * 40),
            lambda n: n['reviewed_source_updates'][gov]['current_reference'].update(expected_source_sha256='0' * 64),
            lambda n: n['reviewed_source_updates'].update({'general:another_unhashed_guard': copy.deepcopy(matrix.C28_FULL_SOURCE_UPDATES[gov])}),
            lambda n: n['evidence']['c28_governance_source_binding'].update(expected_source_sha256='0' * 64),
        ]
        for change in changes:
            with self.subTest(change=change):
                changed = copy.deepcopy(self.delta)
                change(changed)
                with self.assertRaises(matrix.Stop):
                    matrix.validate_c28_delta(self.parent, changed)

    def test_guard_registry_and_unrevised_runtime_drift_block_actual_composition(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            self.clone_source_inputs(repo)
            compose_c28(repo)
            for path in ('00-control/01-governanca/registre-decisions.md',
                         'sif/src/Database/Uc010MigrationSafetyGuard.php',
                         'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
                         'sif/src/Database/MigrationRunner.php'):
                target = repo / path
                before = target.read_bytes()
                target.write_bytes(before + b'\nUnexpected drift outside the excerpt.\n')
                with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                    compose_c28(repo)
                target.write_bytes(before)

    def test_prior_notes_and_structural_artifacts_remain_exact_b231_bytes(self):
        paths = {notes.relative_to(matrix.REPO) for notes in (matrix.NOTES, matrix.C22_NOTES,
            matrix.C23_NOTES, matrix.C24_NOTES, matrix.C25_NOTES, matrix.C26_NOTES, matrix.C27_NOTES)}
        paths |= {matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / matrix.STRUCTURE_REL).rglob('*')
                  if path.is_file() and '__pycache__' not in path.parts}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / 'sif/database/migrations').glob('*.sql')}
        for path in paths:
            old = subprocess.check_output(['git', 'show', 'b231b004022c9f4733d79882191e079de47852bb:' + str(path)], cwd=INSTALLED_REPO)
            self.assertEqual((COMPAT_REPO / path).read_bytes(), old, str(path))
        self.assertEqual(hashlib.sha256(matrix.C27_NOTES.read_bytes()).hexdigest(), matrix.C27_NOTES_SHA256)

    def test_historical_profiles_reject_current28_sources(self):
        for profile in ('current90-c22', 'current90-c23', 'current90-c24', 'current90-c25', 'current90-c26', 'current90-c27'):
            with self.subTest(profile=profile):
                with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                    compose_c28(COMPAT_REPO, review_profile=profile)

    def test_historical_cli_emits_current28_proof_and_refuses_replacing_metadata(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'c28-current-private.json'
            command = [sys.executable, str(matrix.HERE / 'prepare_execution_effect_matrix.py'), '--checkout', str(COMPAT_REPO), '--review-profile', 'current90-c28', '--out-report', str(path)]
            result = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            emitted = json.loads(path.read_bytes())
            self.assertEqual(emitted['routing_review']['profile'], 'current90-c28')
            self.assertEqual(emitted['summary'], self.old_matrix['summary'])
            self.assertIn('Continuació28', matrix.markdown(emitted))
            self.assertFalse(emitted['application_allowed'])
            before = path.read_bytes()
            replay = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(replay.returncode, 2)
            self.assertEqual(path.read_bytes(), before)


if __name__ == '__main__':
    unittest.main()
