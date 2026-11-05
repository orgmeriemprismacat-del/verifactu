"""C39 binds six relocated exact excerpts and EXEC39, preserving all prior profiles as history."""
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
COMPAT_REVISION = 'b1f26f630d5b2bd07c189bf09fa98b54512c8f62'
_COMPAT_TEMP = tempfile.TemporaryDirectory(prefix='prisma-c39-source-data-')
COMPAT_REPO = Path(_COMPAT_TEMP.name)


def historical_c39_source_data():
    """Gitb1f26f6 blobs are data; only the installed inspector executes."""
    note_paths = [note.relative_to(INSTALLED_REPO) for note in
                  (matrix.NOTES, matrix.C22_NOTES, matrix.C23_NOTES, matrix.C24_NOTES,
                   matrix.C25_NOTES, matrix.C26_NOTES, matrix.C27_NOTES, matrix.C28_NOTES,
                   matrix.C29_NOTES, matrix.C30_NOTES, matrix.C31_NOTES, matrix.C32_NOTES,
                   matrix.C33_NOTES, matrix.C34_NOTES, matrix.C35_NOTES, matrix.C36_NOTES, matrix.C37_NOTES, matrix.C38_NOTES, matrix.C39_NOTES)]
    raw_notes = [json.loads(subprocess.check_output(
        ['git', 'show', COMPAT_REVISION + ':' + str(path)], cwd=INSTALLED_REPO))
                 for path in note_paths]
    parent = matrix.expand_c23_notes(raw_notes[1], raw_notes[2])
    for edition in range(24, 40):
        parent = getattr(matrix, 'expand_c' + str(edition) + '_notes')(parent, raw_notes[edition - 21])
    paths = {Path(ref['path']) for ref in matrix.c22_reference_inventory(parent).values()} | set(note_paths)
    paths.add(matrix.NOTES.relative_to(INSTALLED_REPO).with_name('execution_effect_review_notes_current.json'))
    paths |= {Path(path) for path in subprocess.check_output(
        ['git', 'ls-tree', '-r', '--name-only', COMPAT_REVISION, str(matrix.STRUCTURE_REL)],
        cwd=INSTALLED_REPO, text=True).splitlines()}
    paths |= {path.relative_to(INSTALLED_REPO) for path in (INSTALLED_REPO / 'sif/database/migrations').glob('*.sql')}
    paths |= {matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
    paths.add(Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation29-sif-source-binding-verification.json'))
    for path in paths:
        target = COMPAT_REPO / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(subprocess.check_output(
            ['git', 'show', COMPAT_REVISION + ':' + str(path)], cwd=INSTALLED_REPO))


historical_c39_source_data()


def compose_c39(repo, *args, **kwargs):
    kwargs.setdefault('review_profile', 'current90-c39')
    return matrix.compose(repo, *args, **kwargs)


PREVIOUS = '802b1ec0a22ff5955bce7d61a309f103127f8b72'
HISTORICAL_NOTES = (matrix.NOTES, matrix.C22_NOTES, matrix.C23_NOTES,
                    matrix.C24_NOTES, matrix.C25_NOTES, matrix.C26_NOTES,
                    matrix.C27_NOTES, matrix.C28_NOTES, matrix.C29_NOTES, matrix.C30_NOTES, matrix.C31_NOTES, matrix.C32_NOTES, matrix.C33_NOTES, matrix.C34_NOTES, matrix.C35_NOTES, matrix.C36_NOTES, matrix.C37_NOTES, matrix.C38_NOTES)


class C39SourceBindings(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.delta = json.loads(matrix.C39_NOTES.read_bytes())
        cls.parent = matrix.load_c39_parent(COMPAT_REPO)
        cls.old_matrix = json.loads((COMPAT_REPO / matrix.C23_MATRIX_REL).read_bytes())
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = compose_c39(COMPAT_REPO)

    @classmethod
    def clone_source_inputs(cls, repo):
        effective = matrix.expand_c39_notes(cls.parent, cls.delta)
        paths = {Path(ref['path']) for ref in matrix.c22_reference_inventory(effective).values()}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / matrix.STRUCTURE_REL).rglob('*')
                  if path.is_file() and '__pycache__' not in path.parts}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / 'sif/database/migrations').glob('*.sql')}
        paths |= {notes.relative_to(INSTALLED_REPO) for notes in (*HISTORICAL_NOTES, matrix.C39_NOTES)}
        paths |= {matrix.NOTES.relative_to(INSTALLED_REPO).with_name('execution_effect_review_notes_current.json'),
                  matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL}
        for path in paths:
            target = repo / path
            target.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(COMPAT_REPO / path, target)

    def test_historical_c39_preserves86_domain4_shared_and_grants_no_authority(self):
        self.assertEqual(self.report['routing_review']['profile'], 'current90-c39')
        self.assertEqual(self.report['summary'], self.old_matrix['summary'])
        self.assertEqual(self.report['summary']['files_with_domain_review_routing'], 86)
        self.assertEqual(self.report['summary']['files_with_technical_shared_review_routing'], 4)
        self.assertEqual(self.report['summary']['files_unreviewed'], 0)
        self.assertEqual(self.report['summary']['functional_effect_approvals_granted'], 0)
        for key in ('application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved',
                    'full_package_certified_complete', 'actual_database_ledger_revalidated'):
            self.assertFalse(self.report[key])
        self.assertTrue(self.report['routing_review']['no_new_routing_or_functional_authority'])
        self.assertEqual(self.report['input_sha256']['preserved_c38_review_notes'], matrix.C38_NOTES_SHA256)
        self.assertEqual(self.report['routing_review']['reviewed_source_updates_c38'],
                         self.parent['c38_reviewed_source_updates'])

    def test_148_sql90_effects_routes_classification_and_prior_source_observation_unchanged(self):
        self.assertEqual(self.report['all_canonical_source_files_checked'], 148)
        self.assertEqual(self.report['canonical_source_inventory_sha256'], self.old_matrix['canonical_source_inventory_sha256'])
        effective = matrix.expand_c39_notes(self.parent, self.delta)
        for key in ('owner_routing', 'technical_shared_routing', 'reviewed_unknowns',
                    'reviewed_runtime_evidence_updates', 'c23_reviewed_source_updates', 'c23_review',
                    'c24_reviewed_source_updates', 'c24_review', 'c25_reviewed_source_updates', 'c25_review',
                    'c26_reviewed_source_updates', 'c26_review', 'c27_reviewed_source_updates', 'c27_review',
                    'c28_reviewed_source_updates', 'c28_review', 'c29_reviewed_source_updates', 'c29_review', 'c30_reviewed_source_updates', 'c30_review', 'c31_reviewed_source_updates', 'c31_review', 'c32_reviewed_source_updates', 'c32_review', 'c33_reviewed_source_updates', 'c33_review', 'c34_reviewed_source_updates', 'c34_review', 'c35_reviewed_source_updates', 'c35_review', 'c36_reviewed_source_updates', 'c36_review', 'c37_reviewed_source_updates', 'c37_review', 'c38_reviewed_source_updates', 'c38_review'):
            self.assertEqual(effective[key], self.parent[key])
        for old, new in zip(self.old_matrix['files'], self.report['files']):
            for key in ('step', 'migration_file', 'canonical_full_file', 'effects_from_existing_inventory',
                        'routing_classification', 'application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved'):
                self.assertEqual(old[key], new[key])
            for key in ('review_owner_routing', 'technical_shared_review_routing'):
                clean = lambda rows: [{k: v for k, v in row.items() if k != 'evidence'} for row in rows]
                self.assertEqual(clean(old[key]), clean(new[key]))

    def test_exact_six_references_preserve_git_excerpts_and_complete_c39_annex(self):
        inventory = matrix.c22_reference_inventory(self.parent)
        expected = {key for key, ref in inventory.items() if ref['path'] in matrix.C39_SOURCE_UPDATE_PATHS}
        self.assertEqual(len(expected), 6)
        self.assertEqual(set(self.delta['reviewed_source_updates']), expected)
        for key, update in self.delta['reviewed_source_updates'].items():
            old, new = inventory[key], update['current_reference']
            self.assertEqual(update['previous_reference'], old)
            self.assertEqual(new['path'], old['path'])
            self.assertEqual(new['anchor'], old['anchor'])
            previous = subprocess.check_output(['git', 'show', PREVIOUS + ':' + old['path']], cwd=INSTALLED_REPO)
            current = (COMPAT_REPO / new['path']).read_bytes()
            self.assertEqual(hashlib.sha256(previous).hexdigest(), update['previous_source_sha256'])
            self.assertEqual(hashlib.sha256(current).hexdigest(), new['expected_source_sha256'])
            start, end = old['lines']
            now_start, now_end = new['lines']
            old_excerpt = previous.splitlines(keepends=True)[start - 1:end]
            self.assertEqual(old_excerpt, current.splitlines(keepends=True)[now_start - 1:now_end])
            self.assertNotEqual(old['lines'], new['lines'])
            self.assertEqual(update['range_policy'], 'RELOCATE_EXACT_EXCERPT')
            matrix.evidence(COMPAT_REPO, new)
        annex = self.delta['evidence']['c39_governance_source_binding']
        raw = (COMPAT_REPO / annex['path']).read_bytes()
        self.assertEqual(annex['lines'], [1, matrix.C39_GOVERNANCE_LINES])
        self.assertEqual(len(raw.splitlines()), matrix.C39_GOVERNANCE_LINES)
        self.assertEqual(hashlib.sha256(raw).hexdigest(), matrix.C39_GOVERNANCE_SHA256)
        matrix.evidence(COMPAT_REPO, annex)

    def test_closed_rebase_rejects_other_paths_ranges_hashes_annexes_or_authority(self):
        key = next(iter(self.delta['reviewed_source_updates']))
        changes = [
            lambda n: n.update(additional_domain_routes=[]),
            lambda n: n['classification_inherited'].update(domain_review_routed_files=90),
            lambda n: n['authority'].update(new_functional_routes=1),
            lambda n: n['authority'].update(application_allowed=True),
            lambda n: n['authority'].update(source_observation_changed=True),
            lambda n: n['authority'].update(sql_source_changes=1),
            lambda n: n['reviewed_parent_notes'].update(sha256='0' * 64),
            lambda n: n['preserved_structural_snapshot'].update(sha256='0' * 64),
            lambda n: n['reviewed_source_updates'].pop(key),
            lambda n: n['reviewed_source_updates'].update({'general:another_registry': copy.deepcopy(n['reviewed_source_updates'][key])}),
            lambda n: n['reviewed_source_updates'].update({'general:guard_interruption': copy.deepcopy(matrix.C28_FULL_SOURCE_UPDATES['general:guard_interruption'])}),
            lambda n: n['reviewed_source_updates'][key].update(previous_source_sha256='0' * 64),
            lambda n: n['reviewed_source_updates'][key].update(range_policy='EXPLICIT_FULL_CURRENT_FILE'),
            lambda n: n['reviewed_source_updates'][key]['current_reference'].update(lines=[1, 3948]),
            lambda n: n['reviewed_source_updates'][key]['current_reference'].update(path='sif/other.php'),
            lambda n: n['reviewed_source_updates'][key]['current_reference'].update(anchor='other'),
            lambda n: n['reviewed_source_updates'][key]['current_reference'].update(expected_source_sha256='0' * 64),
            lambda n: n['evidence']['c39_governance_source_binding'].update(expected_source_sha256='0' * 64),
            lambda n: n['evidence']['c39_governance_source_binding'].update(lines=[1, 84]),
            lambda n: n['evidence'].update(unreviewed=copy.deepcopy(n['evidence']['c39_governance_source_binding'])),
        ]
        for change in changes:
            with self.subTest(change=change):
                changed = copy.deepcopy(self.delta)
                change(changed)
                with self.assertRaises(matrix.Stop):
                    matrix.validate_c39_delta(self.parent, changed)

    def test_actual_composition_blocks_registry_annex_guard_and_unrevised_runtime_drift(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            self.clone_source_inputs(repo)
            compose_c39(repo)
            for path in ('00-control/01-governanca/registre-decisions.md', str(matrix.C39_GOVERNANCE_REL),
                         'sif/src/Database/Uc010MigrationSafetyGuard.php',
                         'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php',
                         'sif/src/Database/MigrationRunner.php',
                         'sif/src/Repository/SifVersionRepository.php'):
                target = repo / path
                before = target.read_bytes()
                target.write_bytes(before + b'\nUnexpected drift outside the excerpt.\n')
                with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                    compose_c39(repo)
                target.write_bytes(before)
            target = repo / matrix.C38_NOTES.relative_to(INSTALLED_REPO)
            target.write_bytes(target.read_bytes() + b'\n')
            with self.assertRaisesRegex(matrix.Stop, 'PUBLISHED_C38_REVIEW_NOT_PRESERVED'):
                compose_c39(repo)

    def test_prior_notes_structural_artifacts_and_sql_remain_exact_previous_git_bytes(self):
        paths = {notes.relative_to(INSTALLED_REPO) for notes in HISTORICAL_NOTES}
        paths |= {matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL,
                  Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation29-sif-source-binding-verification.json')}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / matrix.STRUCTURE_REL).rglob('*')
                  if path.is_file() and '__pycache__' not in path.parts}
        paths |= {path.relative_to(COMPAT_REPO) for path in (COMPAT_REPO / 'sif/database/migrations').glob('*.sql')}
        for path in paths:
            old = subprocess.check_output(['git', 'show', PREVIOUS + ':' + str(path)], cwd=INSTALLED_REPO)
            self.assertEqual((COMPAT_REPO / path).read_bytes(), old, str(path))
        self.assertEqual(hashlib.sha256(matrix.C38_NOTES.read_bytes()).hexdigest(), matrix.C38_NOTES_SHA256)

    def test_historical_profiles_reject_current39_sources(self):
        for profile in ('current90-c22', 'current90-c23', 'current90-c24', 'current90-c25',
                        'current90-c26', 'current90-c27', 'current90-c28', 'current90-c29', 'current90-c30', 'current90-c31', 'current90-c32', 'current90-c33', 'current90-c34', 'current90-c35', 'current90-c36', 'current90-c37', 'current90-c38'):
            with self.subTest(profile=profile):
                with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                    compose_c39(COMPAT_REPO, review_profile=profile)

    def test_default_cli_emits_current39_proof_and_refuses_replacing_metadata(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'c39-current-private.json'
            markdown = Path(temp) / 'c39-current-private.md'
            command = [sys.executable, str(matrix.HERE / 'prepare_execution_effect_matrix.py'),
                       '--checkout', str(COMPAT_REPO), '--review-profile', 'current90-c39',
                       '--out-report', str(path), '--out-matrix', str(markdown)]
            result = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            emitted = json.loads(path.read_bytes())
            self.assertEqual(emitted['routing_review']['profile'], 'current90-c39')
            self.assertEqual(emitted['summary'], self.old_matrix['summary'])
            self.assertEqual(markdown.read_text(), matrix.markdown(emitted))
            self.assertIn('Continuació34', markdown.read_text())
            self.assertFalse(emitted['application_allowed'])
            before = path.read_bytes(), markdown.read_bytes()
            replay = subprocess.run(command, capture_output=True, text=True)
            self.assertEqual(replay.returncode, 2)
            self.assertEqual((path.read_bytes(), markdown.read_bytes()), before)


if __name__ == '__main__':
    unittest.main()
