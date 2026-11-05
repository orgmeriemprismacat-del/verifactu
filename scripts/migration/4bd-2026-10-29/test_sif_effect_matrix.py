"""Offline composition, provenance, order and incomplete-authority regressions."""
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
_COMPAT_TEMP = tempfile.TemporaryDirectory(prefix='prisma-c22-source-data-')
COMPAT_REPO = Path(_COMPAT_TEMP.name)


def historical_c22_source_data():
    """Read d43 Git blobs as data; only the installed inspector is executed."""
    note_paths = [matrix.NOTES.relative_to(INSTALLED_REPO), matrix.C22_NOTES.relative_to(INSTALLED_REPO),
        matrix.NOTES.relative_to(INSTALLED_REPO).with_name('execution_effect_review_notes_current.json')]
    parent = json.loads(subprocess.check_output(['git', 'show', 'd43da0a:' + str(note_paths[1])], cwd=INSTALLED_REPO))
    refs = list(parent['evidence'].values()) + [ref for item in parent['files'].values()
        for ref in item.get('evidence', [])]
    paths = {Path(ref['path']) for ref in refs} | set(note_paths)
    paths |= {matrix.STRUCTURE_REL / name for name in ('pending_baseline.json', 'pending_current.json',
        'pending_current90.json', 'structure_manifest.json', 'snapshot_structure.json')}
    paths |= {Path(path) for path in subprocess.check_output(['git', 'ls-tree', '-r', '--name-only',
        'd43da0a', str(matrix.STRUCTURE_REL)], cwd=INSTALLED_REPO, text=True).splitlines()}
    paths |= {p.relative_to(INSTALLED_REPO) for p in (INSTALLED_REPO / 'sif/database/migrations').glob('*.sql')}
    paths.add(Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/matriu-efectes-sif-90-2026-10-30.json'))
    for path in paths:
        target = COMPAT_REPO / path
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(subprocess.check_output(['git', 'show', 'd43da0a:' + str(path)], cwd=INSTALLED_REPO))


historical_c22_source_data()


def compose_c22(repo, *args, **kwargs):
    kwargs.setdefault('review_profile', 'current90-c22')
    return matrix.compose(repo, *args, **kwargs)


class SourceComposition(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = compose_c22(COMPAT_REPO)

    @staticmethod
    def clone_inputs(repo):
        folder = repo / matrix.STRUCTURE_REL
        folder.mkdir(parents=True)
        for name in ('pending_baseline.json', 'pending_current.json', 'pending_current90.json',
                     'structure_manifest.json', 'snapshot_structure.json'):
            shutil.copyfile(COMPAT_REPO / matrix.STRUCTURE_REL / name, folder / name)
        shutil.copytree(COMPAT_REPO / 'sif/database/migrations', repo / 'sif/database/migrations')
        note = repo / matrix.NOTES.relative_to(INSTALLED_REPO)
        note.parent.mkdir(parents=True)
        shutil.copyfile(matrix.NOTES, note)
        shutil.copyfile(matrix.C22_NOTES, note.with_name(matrix.C22_NOTES.name))
        shutil.copyfile(matrix.NOTES.with_name('execution_effect_review_notes_current.json'),
                        note.with_name('execution_effect_review_notes_current.json'))
        return folder, note

    def test_original88_capacity89_and_baseline_checks90_sources_are_bound(self):
        rows = self.report['files']
        self.assertEqual(len(rows), 90)
        self.assertEqual(self.report['all_canonical_source_files_checked'], 148)
        self.assertFalse(self.report['actual_database_ledger_revalidated'])
        self.assertEqual([x['step'] for x in rows], list(range(1, 91)))
        self.assertEqual([x['migration_file'] for x in rows], sorted(x['migration_file'] for x in rows))
        for previous, row in zip([None, *rows[:-1]], rows):
            self.assertEqual(row['runner_order_predecessor'], previous and previous['migration_file'])
            source = row['canonical_full_file']
            raw = (COMPAT_REPO / source['path']).read_bytes()
            self.assertEqual(source['sha256'], hashlib.sha256(raw).hexdigest())
            self.assertEqual(source['lines'], [1, len(raw.decode().splitlines())])

    def test_drop_and_mixed_effects_never_form_an_authorized_prefix(self):
        self.assertEqual(self.report['current_authorized_canonical_prefix'], 0)
        self.assertIn('000033_allow_usoc', self.report['first_execution_blocker']['migration_file'])
        self.assertEqual(self.report['summary']['files_with_drop'], 21)
        self.assertEqual(self.report['summary']['files_with_persistent_data_writes'], 4)
        self.assertEqual(self.report['summary']['files_with_trigger_definitions'], 12)
        self.assertEqual(self.report['summary']['files_with_dynamic_ddl'], 4)
        self.assertEqual(self.report['original_88_summary'],{
            'files_with_drop':21,'files_with_persistent_data_writes':4,
            'files_with_trigger_definitions':12,'files_with_dynamic_ddl':3,
            'files_without_accredited_review_routing':6})
        for row in self.report['files']:
            self.assertFalse(row['application_allowed'])
            self.assertFalse(row['ledger_adoption_allowed'])
            self.assertFalse(row['semantic_effects_approved'])
            self.assertFalse(row['partial_failure_recovery']['rollback_or_replay_proven'])

    def test_capacity_extension_does_not_rewrite_original_effects_or_authorize_runtime(self):
        row=self.report['files'][88]
        self.assertEqual(row['step'],89)
        self.assertEqual(row['effects_from_existing_inventory']['persistent_data_write_targets'],[])
        self.assertEqual(row['effects_from_existing_inventory']['drop_operations'],0)
        self.assertFalse(row['application_allowed'])
        self.assertTrue(self.report['original_88_exports_preserved'])
        self.assertEqual(self.report['bounded_recovery_mode']['maximum_supported_initial_prefix'],90)
        self.assertEqual(self.report['bounded_recovery_mode']['approved_check_replacement_steps'],[38,78,80,84,85,86,87])
        self.assertFalse(self.report['bounded_recovery_mode']['current_target_qualified'])
        self.assertFalse(self.report['bounded_recovery_mode']['application_allowed'])
        self.assertIn('UC090_EXISTING_CONSUMER_CAPACITY_REPAIR',[r.get('route') for r in row['review_owner_routing']])

    def test_registered_baseline_checks_are_add_only_dynamic_metadata_not_ledger_adoption(self):
        row=self.report['files'][89]
        self.assertEqual(row['step'],90)
        effects=row['effects_from_existing_inventory']
        self.assertEqual(effects['direct_structure_objects'],[])
        self.assertEqual(len(effects['literal_prepared_structure_objects']),53)
        self.assertTrue(effects['dynamic_ddl'])
        self.assertEqual(effects['persistent_data_write_targets'],[])
        self.assertEqual(effects['trigger_definitions'],[])
        self.assertEqual(effects['drop_operations'],0)
        for obj in effects['literal_prepared_structure_objects']:
            self.assertEqual(obj['kind'],'ALTER_TABLE')
            self.assertEqual(len(obj['named_constraints']),1)
            self.assertFalse(obj['contains_drop'])
            self.assertFalse(obj['contains_modify'])
            self.assertEqual(obj['declared_columns'],[])
        self.assertTrue(self.report['prior_current89_plan_preserved'])
        self.assertFalse(row['application_allowed'])
        self.assertFalse(row['ledger_adoption_allowed'])
        self.assertIn('REGISTERED_BASELINE_CHECK_RECONCILIATION_1410',
                      [route.get('route') for route in row['review_owner_routing']])
        self.assertTrue(self.report['bounded_recovery_mode']['baseline_check_reconciliation_add_only'])
        self.assertTrue(self.report['bounded_recovery_mode']['registered_baseline_ledger_is_not_physical_check_equivalence'])

    def test_previous89_plan_and_notes_cannot_be_relabelled_as_current90(self):
        with tempfile.TemporaryDirectory() as temp:
            repo=Path(temp);folder,note=self.clone_inputs(repo)
            prior=folder/'pending_current.json';original=prior.read_bytes()
            prior.write_bytes(original+b'\n')
            with self.assertRaisesRegex(matrix.Stop,'PRIOR_CURRENT89_PLAN_NOT_PRESERVED'):
                compose_c22(repo)
            prior.write_bytes(original)
            prior_note=note.with_name('execution_effect_review_notes_current.json')
            prior_note.write_bytes(prior_note.read_bytes()+b'\n')
            with self.assertRaisesRegex(matrix.Stop,'PRIOR_CURRENT89_REVIEW_NOTES_NOT_PRESERVED'):
                compose_c22(repo)

    def test_same_existing_exporter_preserves_all_original88_outputs_and_reads_new53_literals(self):
        existing=matrix.exporter(COMPAT_REPO)
        generated=existing.export(COMPAT_REPO)
        for path,content in generated.items():
            with self.subTest(path=path):
                self.assertEqual((COMPAT_REPO/matrix.STRUCTURE_REL/path).read_bytes(),content.encode('utf8'))
        source=COMPAT_REPO/'sif/database/migrations'/matrix.BASELINE_CHECK_EXTENSION
        self.assertEqual(len(existing.literal_ddl_blocks(source.read_text())),53)

    def test_unknown_owner_is_not_guessed_from_a_uc_filename(self):
        # The claim source has been audited, but a candidate filename and
        # existing consumer do not resolve its conflicting UC012 architecture.
        row = self.report['files'][5]
        self.assertEqual(row['review_owner_routing'][0]['status'], 'UNKNOWN')
        known = next(x for x in self.report['files'] if x['migration_file'].endswith('000106_uc090_family_contract_scope.sql'))
        self.assertEqual(known['review_owner_routing'][0]['route'], 'UC090_ENVIRONMENT_VALIDATION_1403')
        self.assertFalse(known['review_owner_routing'][0]['execution_authority_granted'])

    def test_uc011_whole_file_and_owner_guard_are_retained(self):
        row = next(x for x in self.report['files'] if 'guard_uc011_legacy_invoice_identity' in x['migration_file'])
        effects = row['effects_from_existing_inventory']
        self.assertEqual(effects['persistent_data_write_targets'], ['historical_invoice_legacy_coverage'])
        self.assertEqual(effects['direct_structure_objects'][0]['table'], 'historical_invoice_legacy_coverage')
        self.assertIn('UC011_PR870', [x.get('route') for x in row['review_owner_routing']])
        self.assertIn('one complete file', ' '.join(row['file_specific_review']))

    def test_both_outbox_preludes_reuse_guard_and_origin_is_accredited(self):
        rows = self.report['files']
        static = next(x for x in rows if x['migration_file'].endswith('000000_prepare_web_invoice_relation_outbox.sql'))
        dynamic = next(x for x in rows if x['migration_file'].endswith('000000_prepare_web_invoice_relation_uuid_compat.sql'))
        historical = next(x for x in rows if x['migration_file'].endswith('000001_add_web_invoice_relation_outbox.sql'))
        self.assertLess(static['step'], dynamic['step'])
        self.assertIn('FK3780', ' '.join(static['file_specific_review']))
        self.assertTrue(dynamic['effects_from_existing_inventory']['dynamic_ddl'])
        self.assertIn('not an observed hosting error', ' '.join(static['file_specific_review']))
        self.assertIn('before/after BOTH preludes', ' '.join(static['file_specific_review']))
        self.assertIn('complete schema equivalence', ' '.join(static['file_specific_review']))
        self.assertEqual(static['review_owner_routing'][0]['route'], 'UC013_STATIC_OUTBOX_PRELUDE_ORIGIN')
        self.assertFalse(static['review_owner_routing'][0]['execution_authority_granted'])
        self.assertEqual(self.report['summary']['files_without_accredited_review_routing'], 6)
        self.assertIn('ascii/ascii_bin', ' '.join(historical['file_specific_review']))
        self.assertIn('same existing guard', ' '.join(historical['file_specific_review']))
        self.assertEqual(historical['review_owner_routing'][0]['route'], 'UC014_SHARED_WEB_RELATION_OUTBOX_838')
        self.assertEqual(dynamic['review_owner_routing'][0]['status'], 'UNKNOWN')
        self.assertIn('PR1410', dynamic['functional_routing_audit']['technical_review_owner'])

    def test_reviewed_plan_requires_explicit_exact_sha_and_baseline(self):
        baseline = COMPAT_REPO / matrix.STRUCTURE_REL / matrix.CURRENT_PLAN
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'plan.json'
            raw = baseline.read_bytes()
            path.write_bytes(raw)
            with self.assertRaisesRegex(matrix.Stop, 'REVIEWED_PLAN_SHA_MISMATCH'):
                compose_c22(COMPAT_REPO, path, '0' * 64)
            report = compose_c22(COMPAT_REPO, path, hashlib.sha256(raw).hexdigest())
            self.assertEqual(report['input_sha256']['reviewed_plan'], hashlib.sha256(raw).hexdigest())
            changed = json.loads(raw)
            changed['application_allowed'] = True
            path.write_text(json.dumps(changed))
            digest = hashlib.sha256(path.read_bytes()).hexdigest()
            with self.assertRaisesRegex(matrix.Stop, 'DIFFERS_FROM_VERSIONED_CURRENT_PLAN'):
                compose_c22(COMPAT_REPO, path, digest)

    def test_evidence_anchor_or_line_drift_is_rejected(self):
        ref = copy.deepcopy(self.report['general_evidence']['uc011_dispatch'])
        ref['anchor'] = 'NOT_AN_ACCREDITED_OWNER'
        with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_ANCHOR_CHANGED'):
            matrix.evidence(COMPAT_REPO, ref)
        ref['lines'] = [1, 1000000]
        with self.assertRaisesRegex(matrix.Stop, 'LINE_RANGE_CHANGED'):
            matrix.evidence(COMPAT_REPO, ref)

    def test_canonical_source_drift_and_manifest_downgrade_are_refused(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            folder, _ = self.clone_inputs(repo)
            migrations = repo / 'sif/database/migrations'
            first = migrations / self.report['files'][0]['migration_file']
            original = first.read_bytes()
            first.write_bytes(original + b'\n-- changed source\n')
            with self.assertRaisesRegex(ValueError, 'Canonical source changed'):
                compose_c22(repo)
            first.write_bytes(original)
            manifest = json.loads((folder / 'structure_manifest.json').read_text())
            manifest['files'][0]['drop_operations_omitted'] = 0
            (folder / 'structure_manifest.json').write_text(json.dumps(manifest))
            with self.assertRaisesRegex(matrix.Stop, 'STRUCTURE_MANIFEST_STALE'):
                compose_c22(repo)

    def test_new_canonical_file_and_applied_source_drift_are_refused(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            self.clone_inputs(repo)
            migrations = repo / 'sif/database/migrations'
            extra = migrations / '2026_10_30_000001_new_unreviewed.sql'
            extra.write_text('CREATE TABLE new_unreviewed (ID INT);')
            with self.assertRaisesRegex(matrix.Stop, 'CANONICAL_FILE_INVENTORY_CHANGED'):
                compose_c22(repo)
            extra.unlink()
            applied = migrations / '2026_06_02_000001_create_sif_core.sql'
            applied.write_bytes(applied.read_bytes() + b'\n-- changed already-applied source\n')
            with self.assertRaisesRegex(matrix.Stop, 'REVIEWED_CANONICAL_SOURCE_BYTES_CHANGED'):
                compose_c22(repo)

    def test_comparison_checkout_cannot_change_snapshot_or_review_notes(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            folder, note = self.clone_inputs(repo)
            path = folder / 'snapshot_structure.json'
            raw = path.read_bytes()
            altered = json.loads(raw)
            altered['table_count'] = 999
            path.write_text(json.dumps(altered))
            with self.assertRaisesRegex(matrix.Stop, 'COMPARISON_SNAPSHOT_NOT_REVIEWED'):
                compose_c22(repo)
            path.write_bytes(raw)
            altered = json.loads(note.read_text())
            altered['common_preconditions'] = []
            note.write_text(json.dumps(altered))
            with self.assertRaisesRegex(matrix.Stop, 'PUBLISHED_CURRENT90_REVIEW_NOTES_NOT_PRESERVED'):
                compose_c22(repo)

    def test_foreign_key_dependency_is_not_execution_approval(self):
        record = {'step': 2, 'direct_structure_objects': [
            {'kind': 'ALTER_TABLE', 'table': 'child', 'references': ['parent', 'absent'], 'source_lines': [1, 5]}],
            'literal_prepared_structure_objects': []}
        result = matrix.prerequisites(record, {'tables': {}}, {
            'child': [{'step': 1, 'migration_file': 'earlier.sql'}],
            'parent': [{'step': 3, 'migration_file': 'later.sql'}]})
        states = {x['table']: x['state'] for x in result}
        self.assertEqual(states['child'], 'DECLARED_BY_EARLIER_PENDING_FILE_NOT_PROOF_OF_APPLICATION')
        self.assertEqual(states['parent'], 'DECLARED_ONLY_BY_LATER_FILE_ORDER_REVIEW_REQUIRED')
        self.assertEqual(states['absent'], 'UNKNOWN_REQUIRES_OWNER_EVIDENCE')
        self.assertTrue(all(x['physical_compatibility_verified'] is False for x in result))

    def test_existing_review_output_is_not_overwritten(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'review.json'
            path.write_text('preserved previous review')
            result = subprocess.run([sys.executable, str(matrix.HERE / 'prepare_execution_effect_matrix.py'),
                                     '--out-report', str(path), '--review-profile', 'current90-c22', '--checkout', str(COMPAT_REPO)], capture_output=True, text=True)
            self.assertEqual(result.returncode, 2)
            self.assertEqual(path.read_text(), 'preserved previous review')
            self.assertIn('SIF_EFFECT_MATRIX_BLOCKED', result.stderr)


class C22RoutingEvidence(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.parent_raw = matrix.NOTES.read_bytes()
        cls.parent = json.loads(cls.parent_raw)
        cls.notes = json.loads(matrix.C22_NOTES.read_bytes())
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.previous = json.loads((COMPAT_REPO /
                'documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/matriu-efectes-sif-90-2026-10-30.json').read_text())
            cls.current = compose_c22(COMPAT_REPO, review_profile='current90-c22')

    def test_explicit_profile_preserves_published_review_and_all_sql_effects(self):
        self.assertEqual(hashlib.sha256(self.parent_raw).hexdigest(), matrix.CURRENT90_NOTES_SHA256)
        self.assertEqual(self.previous['summary']['files_without_accredited_review_routing'], 65)
        self.assertEqual(self.current['summary']['files_without_accredited_review_routing'], 6)
        self.assertEqual(self.current['routing_review']['newly_accredited_files'], 59)
        self.assertEqual(self.current['routing_review']['new_route_domains'], 28)
        for old, new in zip(self.previous['files'], self.current['files']):
            self.assertEqual(old['canonical_full_file'], new['canonical_full_file'])
            self.assertEqual(old['effects_from_existing_inventory'], new['effects_from_existing_inventory'])
            if old['review_owner_routing'][0]['status'] != 'UNKNOWN':
                # Existing route identities and scope are immutable. Their
                # evidence now hashes current runtime sources, with closed,
                # explicit old/new provenance for the six changed references.
                strip = lambda routes: [{k: v for k, v in x.items() if k != 'evidence'} for x in routes]
                self.assertEqual(strip(old['review_owner_routing']), strip(new['review_owner_routing']))
            for key in ('application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved'):
                self.assertFalse(new[key])
            self.assertTrue(all(x['execution_authority_granted'] is False for x in new['review_owner_routing']))
        self.assertEqual(self.current['current_authorized_canonical_prefix'], 0)
        self.assertFalse(self.current['full_package_certified_complete'])

    def test_uc090_route_requires_contract_and_consumer_not_later_qa_assignment(self):
        row = self.current['files'][54]
        route = row['review_owner_routing'][0]
        self.assertEqual(route['route'], 'UC090_CANONICAL_FUNCTIONAL_DOSSIER_1295')
        refs = {x['path']: x for x in route['evidence']}
        self.assertIn('sif/src/Service/LateDiscountChoiceJournal.php', refs)
        self.assertTrue(any('02-continuacio-conciliacio-eleccio' in path for path in refs))
        self.assertIn('#1403 is environment QA', route['limits'])
        self.assertFalse(route['functional_approval_granted'])
        # A source/technical responsibility is separate from the unresolved
        # functional architecture of the UC012 claim flow.
        self.assertEqual(self.current['files'][5]['review_owner_routing'][0]['status'], 'UNKNOWN')

    def test_distinct_reconciliation_identity_and_pending_policy_are_not_uc090_owned(self):
        self.assertEqual(self.current['files'][61]['review_owner_routing'][0]['route'],
                         'UC082_CANONICAL_RECONCILIATION_COMMANDS')
        self.assertEqual(self.current['files'][62]['review_owner_routing'][0]['route'],
                         'UC088_RECIPIENT_SCOPED_CHECKOUT')
        external = self.current['files'][63]['review_owner_routing'][0]
        self.assertTrue(external['route'].startswith('UC080_'))
        self.assertIn('Pending policy is not approved', external['limits'])
        self.assertFalse(external['functional_approval_granted'])

    def test_extension_cannot_rewrite_parent_evidence_routes_or_reclassify_authority(self):
        changes = [
            lambda n: n['common_preconditions'].clear(),
            lambda n: n['evidence']['uc011_owner_scope'].update(anchor='reassigned owner'),
            lambda n: n['owner_routing'][0].update(route='REPLACEMENT_OWNER'),
            lambda n: n['owner_routing'][-1].update(execution_authority_granted=True),
            lambda n: n['owner_routing'][-1].update(functional_approval_granted=True),
            lambda n: n['owner_routing'][-1]['evidence_roles'].update(consumer=[]),
            lambda n: n['owner_routing'][-1]['migration_files'].append(
                n['owner_routing'][0]['migration_files'][0]),
            lambda n: n['routing_audit'].update(remaining_unknown_files=0),
            lambda n: n['reviewed_unknowns'].clear(),
            lambda n: n['reviewed_unknowns'][next(iter(n['reviewed_unknowns']))].update(review_completed=False),
            lambda n: n['reviewed_unknowns'][next(iter(n['reviewed_unknowns']))].update(technical_review_owner=''),
            lambda n: n['reviewed_unknowns'][next(iter(n['reviewed_unknowns']))].update(functional_approval_granted=True),
            lambda n: n['reviewed_unknowns'][next(iter(n['reviewed_unknowns']))].update(implementation_absence_inferred=True),
            lambda n: n['reviewed_unknowns'][next(iter(n['reviewed_unknowns']))]['evidence_roles'].update(consumer=[]),
            lambda n: n['routing_audit'].update(all_previous_unknown_files_reviewed=False),
            lambda n: n['routing_audit'].update(not_yet_reviewed_files=1),
        ]
        for change in changes:
            with self.subTest(change=change):
                notes = copy.deepcopy(self.notes)
                change(notes)
                with self.assertRaises(matrix.Stop):
                    matrix.validate_review_notes_extension(self.parent, notes)

    def test_new_evidence_requires_exact_source_bytes_even_with_unchanged_anchor(self):
        ref = copy.deepcopy(self.notes['evidence']['c22_uc090_decision'])
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            path = repo / ref['path']
            path.parent.mkdir(parents=True)
            raw = (COMPAT_REPO / ref['path']).read_bytes()
            path.write_bytes(raw)
            matrix.evidence(repo, ref)
            path.write_bytes(raw + b'\nChanged context outside the quoted lines.\n')
            with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
                matrix.evidence(repo, ref)

    def test_unrecognized_profile_and_changed_published_parent_are_refused(self):
        self.assertEqual(self.current['routing_review']['profile'], 'current90-c22')
        with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_LINE_RANGE_CHANGED'):
            compose_c22(COMPAT_REPO, review_profile='current90')
        with self.assertRaisesRegex(matrix.Stop, 'UNKNOWN_REVIEW_PROFILE'):
            matrix.load_review_notes(COMPAT_REPO, 'any-future-ownership')
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            folder = repo / matrix.NOTES.relative_to(INSTALLED_REPO).parent
            folder.mkdir(parents=True)
            shutil.copyfile(matrix.C22_NOTES, folder / matrix.C22_NOTES.name)
            (folder / matrix.NOTES.name).write_bytes(self.parent_raw + b'\n')
            with self.assertRaisesRegex(matrix.Stop, 'PUBLISHED_CURRENT90_REVIEW_NOTES_NOT_PRESERVED'):
                matrix.load_review_notes(repo, 'current90-c22')

    def test_cli_explicit_profile_emits_new_metadata_without_replacing_history(self):
        with tempfile.TemporaryDirectory() as temp:
            path = Path(temp) / 'review22.json'
            result = subprocess.run([sys.executable, str(matrix.HERE / 'prepare_execution_effect_matrix.py'),
                '--review-profile', 'current90-c22', '--out-report', str(path), '--checkout', str(COMPAT_REPO)], capture_output=True, text=True)
            self.assertEqual(result.returncode, 0, result.stderr)
            report = json.loads(path.read_text())
            self.assertEqual(report['summary']['files_without_accredited_review_routing'], 6)
            self.assertEqual(matrix.NOTES.read_bytes(), self.parent_raw)
            self.assertFalse(report['semantic_effects_approved'])

    def test_all65_original_unknowns_are_audited_and_six_technical_owners_are_not_functional_routes(self):
        audit = self.current['routing_review']
        self.assertTrue(audit['all_previous_unknown_files_reviewed'])
        self.assertEqual(audit['not_yet_reviewed_files'], 0)
        self.assertEqual(audit['reviewed_unknown_steps'], [6, 10, 25, 32, 43, 88])
        self.assertEqual(audit['reviewed_unknown_file_count'], 6)
        unknown = [row for row in self.current['files']
                   if row['review_owner_routing'][0]['status'] == 'UNKNOWN']
        self.assertEqual([row['step'] for row in unknown], audit['reviewed_unknown_steps'])
        for row in unknown:
            review = row['functional_routing_audit']
            self.assertTrue(review['review_completed'])
            self.assertTrue(review['technical_owner_is_not_functional_owner_assignment'])
            self.assertFalse(review['implementation_absence_inferred'])
            self.assertFalse(review['functional_approval_granted'])
            self.assertFalse(review['execution_authority_granted'])
            self.assertIn('FUNCTIONAL_OWNER_NOT_ACCREDITED', row['blockers'])
            self.assertTrue(review['reason'])
            self.assertTrue(review['required_action'])
            self.assertTrue(review['evidence'])
        self.assertIn('UC012', unknown[0]['functional_routing_audit']['technical_review_owner'])
        dynamic = self.current['files'][42]['functional_routing_audit']
        self.assertIn('prelude estàtic', dynamic['reason'])
        self.assertIn('UNKNOWN revisats amb evidència', matrix.markdown(self.current))

    def test_usoc_ownership_is_supported_by_real_dossier_and_consumers_not_assigned_to_generic_withdrawal(self):
        for step in (1, 7, 57):
            owner = self.current['files'][step - 1]['review_owner_routing'][0]
            self.assertEqual(owner['route'], 'UC013_USOC_LIFECYCLE_AND_FUND_SCOPE')
            self.assertTrue(any(ref['path'].startswith('documentacio/04-casos-us/UC-013/')
                                for ref in owner['evidence']))
            self.assertTrue(any('/Repository/' in ref['path'] for ref in owner['evidence']))
            self.assertFalse(owner['functional_approval_granted'])

    def test_runtime_evidence_rebase_is_closed_and_preserves_old_sha_and_full_current_source(self):
        updates = self.notes['reviewed_runtime_evidence_updates']
        self.assertEqual(set(updates), set(matrix.C22_RUNTIME_EVIDENCE_UPDATES))
        for key, change in updates.items():
            path, anchor, _, _ = matrix.C22_RUNTIME_EVIDENCE_UPDATES[key]
            self.assertEqual(change['previous_reference'],
                             matrix.parent_runtime_reference(self.parent, path, anchor))
            current = change['current_reference']
            raw = (COMPAT_REPO / current['path']).read_bytes()
            self.assertEqual(current['lines'], [1, len(raw.decode().splitlines())])
            self.assertEqual(current['expected_source_sha256'], hashlib.sha256(raw).hexdigest())
        for change in (
            lambda n: n['reviewed_runtime_evidence_updates'].pop('uc011_dispatch'),
            lambda n: n['reviewed_runtime_evidence_updates']['runner_full_file'].update(previous_source_sha256='0'*64),
            lambda n: n['evidence']['capacity_repair_contract'].update(path='sif/src/Database/MigrationRunner.php'),
        ):
            notes = copy.deepcopy(self.notes)
            change(notes)
            with self.assertRaises(matrix.Stop):
                matrix.validate_review_notes_extension(self.parent, notes)

    def test_explicit_historical_profile_reads_actual_cfe_sources_without_executing_them(self):
        with tempfile.TemporaryDirectory() as temp:
            repo = Path(temp)
            SourceComposition.clone_inputs(repo)
            refs = list(self.parent['evidence'].values()) + [ref
                for item in self.parent['files'].values() for ref in item.get('evidence', [])]
            for path in {ref['path'] for ref in refs}:
                result = subprocess.run(['git', 'show', 'cfe5eb3ac2688d1285f6f1ac0ca63c5290989ce6:' + path],
                    cwd=INSTALLED_REPO, capture_output=True, check=True)
                target = repo / path
                target.parent.mkdir(parents=True, exist_ok=True)
                target.write_bytes(result.stdout)
            with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
                report = compose_c22(repo, review_profile='current90')
            self.assertEqual(report['summary']['files_without_accredited_review_routing'], 65)
            self.assertNotIn('routing_review', report)
            self.assertFalse(report['semantic_effects_approved'])
            self.assertEqual(report['canonical_source_inventory_sha256'],
                             self.current['canonical_source_inventory_sha256'])


if __name__ == '__main__':
    unittest.main()
