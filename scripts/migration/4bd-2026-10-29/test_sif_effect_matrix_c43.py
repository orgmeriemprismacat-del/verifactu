"""Explicit C43 source review preserves first90 and grants no activation authority."""
import copy
import hashlib
import json
from pathlib import Path
import socket
import sys
import tempfile
import unittest
from unittest.mock import patch

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE / 'sif_dev'))
import prepare_execution_effect_matrix as matrix
import build_table_migration_plan as current_sources

# Public C43 bytes are inspected as DATA by the installed Python inspector.
# Neither these .php.txt fixtures nor private comparison PHP is ever executed.
PUBLIC_C43_BASE = 'b09f9272d346cfb4f387a211ea3e6f71e151e852'
LIVE_PROFILE_FILE=next(path for path in (current_sources.CURRENT_C51_PROFILE_FILE,
    current_sources.CURRENT_C50_PROFILE_FILE,current_sources.CURRENT_C46_PROFILE_FILE) if path.is_file())
LIVE_PROFILE=json.loads(LIVE_PROFILE_FILE.read_text())['profile']
LIVE_PROFILE_SHA256=current_sources.sha(LIVE_PROFILE_FILE)
REGISTRY = '00-control/01-governanca/registre-decisions.md'
REPOSITORY = 'sif/src/Repository/HistoricalInvoiceMigrationRepository.php'
INVOICE_READER = 'sif/src/Repository/InvoiceReadRepository.php'
OUTBOX = 'sif/src/Service/WebInvoiceRelationOutbox.php'
WORKER = 'sif/scripts/sync-web-invoice-relations.php'
LIVE_SOURCE_PINS = {
    INVOICE_READER: '51a24fe059616b6fb4e8b84609a4ce4b81343142130c806416c7432f4596921a',
    REGISTRY: '25ea79b1e48ce15ebee510f838663620ecc0041a90f15970ee32813b1b4d10fd',
    REPOSITORY: 'c25958c71a14e3e828ca9a5cba64f04983506ace893e6b618d0037afc28d7578',
    OUTBOX: 'ddc4fcb1dcf5f52878308095c55c126bd605b3b70e8391f023d95764a90656c9',
    WORKER: 'cb73b89ba054f787fdc9989d6746d6c4b26f6cbcfcfa3a975c81271d014b90ad',
}
HISTORICAL_SOURCE_PINS = {
    INVOICE_READER: '51a24fe059616b6fb4e8b84609a4ce4b81343142130c806416c7432f4596921a',
    REGISTRY: '7eb6f828046c973ca3561045b24bc186af348eca7782a5cea3bf6381598d4d0e',
    REPOSITORY: '33973dbb22038daf3f384d19854a37a1a06f29ba1413a4ebc82e3e3b7c2281c1',
    OUTBOX: '3f403fa145db3a1774d530acaf11579ed2573d077b68626ea56587c622003416',
    WORKER: 'be095fc08146998a805bf7532b6c59024e139d62403dda4ac5006900b8014ecf',
}
if LIVE_PROFILE in ('current91-c50','current91-c51'):
    LIVE_SOURCE_PINS[INVOICE_READER]=current_sources.C50_CONTRACT_REBINDINGS['../../../'+INVOICE_READER]['after']
    LIVE_SOURCE_PINS[REGISTRY]=(current_sources.C51_REBINDINGS if LIVE_PROFILE=='current91-c51' else current_sources.C50_REBINDINGS)[REGISTRY][1]
    LIVE_SOURCE_PINS[REPOSITORY]=current_sources.C50_REBINDINGS[REPOSITORY][1]
C51_GUARD_PATHS=('sif/src/Database/MigrationRunner.php', 'sif/src/Database/HistoricalInvoiceCoexistenceHoldMigrationGuard.php', 'sif/src/Database/Uc010MigrationSafetyGuard.php', 'sif/src/Database/Uc010GovernancePrefixRecoveryGuard.php', 'sif/src/Database/StructureAdditivePrefixGuard.php', 'sif/src/Database/StructureCheckTransitionGuard.php', 'sif/src/Database/StructureRemainingPrefixGuard.php', 'sif/src/Database/Uc090ReviewerActionCapacityMigrationGuard.php', 'sif/scripts/apply-structure-migration-prefix.php')
C51_PARENT_SOURCE_DATA=json.loads(current_sources.CURRENT_C50_PROFILE_FILE.read_text())
if LIVE_PROFILE=='current91-c51':
    for name in C51_GUARD_PATHS:
        LIVE_SOURCE_PINS[name]=current_sources.C51_RUNTIME_REBINDINGS['../../../'+name]['after']
FROZEN_DATA = {
    INVOICE_READER: HERE / 'fixtures/c43-source-data/InvoiceReadRepository.php.txt',
    REPOSITORY: HERE / 'fixtures/c43-source-data/HistoricalInvoiceMigrationRepository.php.txt',
    OUTBOX: HERE / 'fixtures/c43-source-data/WebInvoiceRelationOutbox.php.txt',
    WORKER: HERE / 'fixtures/c43-source-data/sync-web-invoice-relations.php.txt',
}


def checked_historical_bytes(name, raw):
    if hashlib.sha256(raw).hexdigest() != HISTORICAL_SOURCE_PINS[name]:
        raise matrix.Stop('C43_HISTORICAL_FIXTURE_BYTES_CHANGED')
    return raw


def historical_source_bytes(name, raw):
    """Reverse only the reviewed delegate/prelude; other sources are inert data."""
    if hashlib.sha256(raw).hexdigest() != LIVE_SOURCE_PINS[name]:
        raise matrix.Stop('C43_LIVE_FIXTURE_SOURCE_CHANGED')
    if name in C51_GUARD_PATHS:
        if LIVE_PROFILE!='current91-c51':
            raise matrix.Stop('C51_HISTORICAL_GUARD_DATA_REQUIRES_CURRENT_PROFILE')
        path=HERE/'fixtures/c43-source-data/c51-parent-guards'/(Path(name).name+'.txt')
        if path.is_symlink() or not path.is_file():
            raise matrix.Stop('C51_HISTORICAL_GUARD_DATA_MISSING')
        before=path.read_bytes()
        if hashlib.sha256(before).hexdigest()!=C51_PARENT_SOURCE_DATA['runtime_pins']['../../../'+name]:
            raise matrix.Stop('C51_HISTORICAL_GUARD_DATA_CHANGED')
        return before
    if name == REGISTRY:
        if LIVE_PROFILE=='current91-c51':
            # Only the exact reviewed989-byte C51 append is removed for this
            # inert C43 fixture; the producer's frozen registry remains exact.
            suffix=raw[-989:]
            if hashlib.sha256(suffix).hexdigest()!='70338e446feb1fde9c01f9f0cc8851ac13c383143ebd04c736266976be900ab0':
                raise matrix.Stop('C51_HISTORICAL_REGISTRY_APPEND_CHANGED')
            raw=raw[:-989]
            if hashlib.sha256(raw).hexdigest()!=current_sources.C50_REBINDINGS[REGISTRY][1]:
                raise matrix.Stop('C51_HISTORICAL_REGISTRY_PARENT_CHANGED')
        start = '## 2026-11-04 · DEC-INTRA-PUBLIC-2026-11-04-01'.encode()
        if raw.count(start) != 1:
            raise matrix.Stop('C43_HISTORICAL_REGISTRY_SEGMENT_CHANGED')
        restored = raw[raw.index(start):]
    elif name == REPOSITORY and LIVE_PROFILE not in ('current91-c50','current91-c51'):
        addition = b'''    /** Read-only material contract shared with the documentary bridge. No SQL or import. */
    public function historicalMaterial(array $normalizedPayload): array
    {
        return $this->idempotencyPayload($normalizedPayload);
    }

'''
        if raw.count(addition) != 1:
            raise matrix.Stop('C43_HISTORICAL_DELEGATE_DELTA_CHANGED')
        restored = raw.replace(addition, b'', 1)
    else:
        path = FROZEN_DATA[name]
        if path.is_symlink() or not path.is_file():
            raise matrix.Stop('C43_HISTORICAL_FIXTURE_BYTES_CHANGED')
        restored = path.read_bytes()
    return checked_historical_bytes(name, restored)


def qualify_live_source():
    binding = current_sources.current_source_profile(LIVE_PROFILE, LIVE_PROFILE_SHA256)
    if binding['canonical_base'] != PUBLIC_C43_BASE:
        raise matrix.Stop('C43_HISTORICAL_FIXTURE_BASE_CHANGED')
    for name, digest in LIVE_SOURCE_PINS.items():
        if hashlib.sha256((matrix.REPO / name).read_bytes()).hexdigest() != digest:
            raise matrix.Stop('C43_LIVE_FIXTURE_SOURCE_CHANGED')
    return binding


def historical_source_fixture(root, parent, delta):
    """Qualify live C46 first; preserve C43 notes and all149 SQL in private data."""
    binding = qualify_live_source()
    effective = matrix.expand_c43_notes(parent, delta)
    references = [*matrix.c22_reference_inventory(effective).values(),
                  *[item['current_reference'] for item in delta['reviewed_source_updates'].values()],
                  *delta['evidence'].values()]
    paths = {Path(item['path']) for item in references} | {Path(REPOSITORY), Path(INVOICE_READER)}
    paths |= {path.relative_to(matrix.REPO) for path in (matrix.REPO / matrix.STRUCTURE_REL).rglob('*')
              if path.is_file() and '__pycache__' not in path.parts}
    paths |= {path.relative_to(matrix.REPO) for path in (matrix.REPO / 'sif/database/migrations').glob('*.sql')}
    notes = [matrix.NOTES, *[getattr(matrix, 'C' + str(n) + '_NOTES') for n in range(22, 42)], matrix.C43_NOTES]
    paths |= {path.relative_to(matrix.REPO) for path in notes}
    paths |= {matrix.NOTES.relative_to(matrix.REPO).with_name('execution_effect_review_notes_current.json'),
              matrix.C22_MATRIX_REL, matrix.C23_MATRIX_REL,
              Path('documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/continuation29-sif-source-binding-verification.json')}
    for relative in paths:
        source = matrix.REPO / relative
        if source.is_symlink() or not source.is_file() or matrix.REPO not in source.resolve().parents:
            raise matrix.Stop('C43_HISTORICAL_FIXTURE_SOURCE_OUTSIDE_CHECKOUT')
        raw = source.read_bytes()
        if str(relative) in HISTORICAL_SOURCE_PINS or (LIVE_PROFILE=='current91-c51' and str(relative) in C51_GUARD_PATHS):
            raw = historical_source_bytes(str(relative), raw)
        target = root / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        target.write_bytes(raw)
    if qualify_live_source() != binding:
        raise matrix.Stop('C43_LIVE_FIXTURE_SOURCE_CHANGED')
    return root


class C43ExecutionEffectReview(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.delta = json.loads(matrix.C43_NOTES.read_text())
        cls.parent = matrix.expand_c41_notes(matrix.load_c41_parent(matrix.REPO),
                                            json.loads(matrix.C41_NOTES.read_text()))
        cls.historical = json.loads((matrix.REPO / matrix.C23_MATRIX_REL).read_text())
        temporary = tempfile.TemporaryDirectory(prefix='prisma-c43-reviewed-source-data-')
        cls.addClassCleanup(temporary.cleanup)
        cls.source_data = historical_source_fixture(Path(temporary.name), cls.parent, cls.delta)
        with patch.object(socket, 'create_connection', side_effect=AssertionError('offline only')):
            cls.report = matrix.compose(cls.source_data, review_profile=matrix.C43_REVIEW_PROFILE)

    def test_c51_inert_parent_guard_is_never_accepted_as_live_source(self):
        if LIVE_PROFILE!='current91-c51':self.skipTest('C51 historical source fixture only')
        name=C51_GUARD_PATHS[0]
        parent=(HERE/'fixtures/c43-source-data/c51-parent-guards'/(Path(name).name+'.txt')).read_bytes()
        with self.assertRaisesRegex(matrix.Stop,'C43_LIVE_FIXTURE_SOURCE_CHANGED'):
            historical_source_bytes(name,parent)

    def test_c51_inert_parent_guard_rejects_any_changed_bytes(self):
        if LIVE_PROFILE!='current91-c51':self.skipTest('C51 historical source fixture only')
        name=C51_GUARD_PATHS[0];live=(matrix.REPO/name).read_bytes()
        with tempfile.TemporaryDirectory()as directory:
            root=Path(directory)
            path=root/'fixtures/c43-source-data/c51-parent-guards'/(Path(name).name+'.txt')
            path.parent.mkdir(parents=True);path.write_bytes(b'unreviewed historical source')
            with patch.object(sys.modules[__name__],'HERE',root):
                with self.assertRaisesRegex(matrix.Stop,'C51_HISTORICAL_GUARD_DATA_CHANGED'):
                    historical_source_bytes(name,live)

    def test_explicit149_sources91_pending_and_no_execution_authority(self):
        self.assertEqual(matrix.DEFAULT_REVIEW_PROFILE, 'current90-c41')
        self.assertEqual(self.report['routing_review']['profile'], 'current91-c43')
        self.assertEqual(self.report['all_canonical_source_files_checked'], 149)
        self.assertEqual(self.report['canonical_files'], 91)
        self.assertEqual(self.report['snapshot_ledger_rows'], 58)
        self.assertEqual(self.report['summary']['files_with_domain_review_routing'], 86)
        self.assertEqual(self.report['summary']['files_with_technical_shared_review_routing'], 5)
        self.assertEqual(self.report['summary']['functional_effect_approvals_granted'], 0)
        for flag in ('application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved',
                     'actual_database_ledger_revalidated', 'full_package_certified_complete'):
            self.assertFalse(self.report[flag])

    def test_first90_classifications_source_effects_and_routes_are_preserved(self):
        self.assertEqual(self.report['first90_summary'], self.historical['summary'])
        self.assertEqual(len(self.report['files'][:90]), 90)
        for old, current in zip(self.historical['files'], self.report['files'][:90]):
            for key in ('step', 'migration_file', 'canonical_full_file',
                        'effects_from_existing_inventory', 'routing_classification',
                        'application_allowed', 'ledger_adoption_allowed', 'semantic_effects_approved'):
                self.assertEqual(old[key], current[key], (old['migration_file'], key))
            clean = lambda rows: [{k: v for k, v in item.items() if k != 'evidence'} for item in rows]
            for key in ('review_owner_routing', 'technical_shared_review_routing'):
                self.assertEqual(clean(old[key]), clean(current[key]))
        self.assertEqual(self.delta['classification_inherited'], self.parent['c23_review']['classification'])

    def test_new149_is_empty_additive_source_with_exact_two_triggers(self):
        row = self.report['files'][90]
        self.assertEqual(row['migration_file'], matrix.COEXISTENCE_HOLD_EXTENSION)
        self.assertEqual(row['routing_classification'], 'TECHNICAL_SHARED')
        effects = row['effects_from_existing_inventory']
        self.assertEqual(effects['persistent_data_write_targets'], [])
        self.assertEqual(effects['drop_operations'], 0)
        self.assertFalse(effects['dynamic_ddl'])
        self.assertEqual(effects['trigger_definitions'],
            ['trg_fiscal_sequence_coexistence_insert', 'trg_fiscal_sequence_coexistence_update'])
        self.assertEqual([x['table'] for x in effects['direct_structure_objects']],
                         ['historical_invoice_coexistence_hold'])
        self.assertFalse(effects['metadata_dependent_structure_change']['hold_activated_by_DDL'])
        self.assertFalse(row['application_allowed'])
        self.assertFalse(self.delta['extension']['automatic_activation'])
        self.assertEqual(self.delta['extension']['seed_rows'], 0)

    def test_historical_prefix90_and_narrow149_method_are_distinct(self):
        historical = self.report['bounded_recovery_mode']
        self.assertEqual(historical['maximum_supported_initial_prefix'], 90)
        self.assertFalse(historical['all_pending_files_supported'])
        stage = self.report['additive_coexistence_hold_stage']
        self.assertEqual(stage['requires_exact_registered_predecessor_count'], 148)
        self.assertEqual(stage['canonical_runner_method'],
                         'MigrationRunner::migrateHistoricalCoexistenceHoldMigration')
        self.assertFalse(stage['seeds_executed'])
        self.assertFalse(stage['hold_activated_by_DDL'])
        self.assertFalse(stage['current_target_qualified'])

    def test_closed_c43_delta_rejects_scope_route_authority_or_binding_changes(self):
        mutations = [
            lambda x: x['authority'].update(hold_row_activated=True),
            lambda x: x['authority'].update(historical_import_approved_by_inventory=True),
            lambda x: x['authority'].update(application_allowed=True),
            lambda x: x['extension'].update(seed_rows=1),
            lambda x: x['extension'].update(automatic_activation=True),
            lambda x: x['classification_inherited'].update(domain_review_routed_files=87),
            lambda x: x['technical_shared_route'].update(functional_approval_granted=True),
            lambda x: x['technical_shared_route']['migration_files'].append('unknown.sql'),
            lambda x: x['reviewed_parent_notes'].update(sha256='0' * 64),
            lambda x: x['preserved_current90_plan'].update(sha256='0' * 64),
            lambda x: x['reviewed_canonical_source_inventory'].update(files=150),
            lambda x: x['reviewed_source_updates'].pop(next(iter(x['reviewed_source_updates']))),
            lambda x: x['evidence'].pop('c43_sequence_consumer'),
        ]
        for number, mutate in enumerate(mutations):
            changed = copy.deepcopy(self.delta)
            mutate(changed)
            with self.subTest(mutation=number), self.assertRaises(matrix.Stop):
                matrix.expand_c43_notes(self.parent, changed)

    def test_current_bindings_are_exact_and_previous_references_are_retained(self):
        inventory = matrix.c22_reference_inventory(self.parent)
        self.assertEqual(set(self.delta['reviewed_source_updates']), set(matrix.C43_SOURCE_UPDATE_RANGES))
        for key, update in self.delta['reviewed_source_updates'].items():
            self.assertEqual(update['previous_reference'], inventory[key])
            self.assertEqual(update['previous_source_sha256'], inventory[key]['expected_source_sha256'])
            matrix.evidence(self.source_data, update['current_reference'])
        for ref in self.delta['evidence'].values():
            matrix.evidence(self.source_data, ref)
        self.assertEqual(hashlib.sha256(matrix.C41_NOTES.read_bytes()).hexdigest(), matrix.C41_NOTES_SHA256)

    def test_live_c46_is_not_relabelled_as_historical_c43_source_identity(self):
        with self.assertRaisesRegex(matrix.Stop, 'EVIDENCE_SOURCE_BYTES_CHANGED'):
            matrix.compose(matrix.REPO, review_profile=matrix.C43_REVIEW_PROFILE)

    def test_unknown_live_or_restored_bytes_cannot_enter_historical_fixture(self):
        for name in HISTORICAL_SOURCE_PINS:
            with self.subTest(path=name, kind='current'), self.assertRaisesRegex(
                    matrix.Stop, 'C43_LIVE_FIXTURE_SOURCE_CHANGED'):
                historical_source_bytes(name, (matrix.REPO / name).read_bytes() + b'\n-- drift\n')
            with self.subTest(path=name, kind='historical'), self.assertRaisesRegex(
                    matrix.Stop, 'C43_HISTORICAL_FIXTURE_BYTES_CHANGED'):
                checked_historical_bytes(name, (self.source_data / name).read_bytes() + b'\n-- drift\n')

    def test_changed_inert_public_fixture_cannot_be_adopted(self):
        for name, source in FROZEN_DATA.items():
            with self.subTest(path=name), tempfile.TemporaryDirectory(prefix='prisma-c43-wrong-data-') as tmp:
                changed = Path(tmp) / source.name
                changed.write_bytes(source.read_bytes() + b'\n-- drift\n')
                with patch.dict(FROZEN_DATA, {name: changed}), self.assertRaisesRegex(
                        matrix.Stop, 'C43_HISTORICAL_FIXTURE_BYTES_CHANGED'):
                    historical_source_bytes(name, (matrix.REPO / name).read_bytes())

    def test_tampered149_source_is_rejected_before_effect_review(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        with tempfile.TemporaryDirectory(prefix='prisma-c43-source-') as tmp:
            root = Path(tmp)
            target = root / row['canonical_path']
            target.parent.mkdir(parents=True)
            target.write_bytes((matrix.REPO / row['canonical_path']).read_bytes() + b'\n-- drift\n')
            with self.assertRaisesRegex(matrix.Stop, 'CANONICAL_SOURCE_CHANGED'):
                matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), row, snapshot, root)

    def test_new_technical_source_is_not_exported_as_an_alternative_SQL(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        result = matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), row, snapshot, matrix.REPO)
        self.assertIsNone(result['exported_sql'])
        self.assertIsNone(result['exported_sql_sha256'])
        self.assertFalse(result['application_allowed'])
        self.assertIn('LOCK TABLES', matrix.markdown(self.report))

    def test_unreviewed_future_filename_cannot_be_selected_as_hold149(self):
        row = json.loads((matrix.REPO / matrix.STRUCTURE_REL / matrix.C43_CURRENT_PLAN).read_text())['files'][90]
        snapshot = json.loads((matrix.REPO / matrix.STRUCTURE_REL / 'snapshot_structure.json').read_text())
        for key, value in [('migration_file', 'future.sql'), ('step', 92),
                           ('canonical_path', 'some-copy.sql'), ('sha256', '0' * 64)]:
            changed = {**row, key: value}
            with self.subTest(field=key), self.assertRaisesRegex(matrix.Stop, 'UNREVIEWED_C43'):
                matrix.reviewed_coexistence_hold_extension(matrix.exporter(matrix.REPO), changed, snapshot, matrix.REPO)


if __name__ == '__main__':
    unittest.main()
