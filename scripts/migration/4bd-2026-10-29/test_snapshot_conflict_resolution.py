"""Synthetic pinned conflicts, private review evidence and SELECT-only cursors."""
import copy
import hashlib
import json
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import generate_private_commercial_delta as commercial
import snapshot_conflict_resolution as resolution
from test_private_delta_generators import dump


class Cursor:
    def __init__(self, rows=None):
        self.schema = 'migration_lab_conflict_resolution'
        self.uuid = '00000000-0000-4000-8000-000000000111'
        self.zone = '+00:00'
        self.primary = ['ID']
        self.columns = {
            'ID': 'int', 'IDPAG': 'bigint', 'NOM': 'varchar',
            'PASSWORD': 'varchar', 'ROLS': 'varchar',
        }
        self.engine = 'InnoDB'
        self.rows = rows or {'inscripcions': {1: {'ID': 1, 'IDPAG': 7001, 'NOM': 'original'}}}
        self.queries = []
        self.result = []

    def execute(self, sql, params=None):
        if not sql.startswith('SELECT '):
            raise AssertionError('Only SELECT is allowed')
        self.queries.append((sql, params))
        if sql.startswith('SELECT DATABASE()'):
            self.result = [{'schema_name': self.schema, 'server_uuid': self.uuid, 'time_zone': self.zone}]
        elif 'information_schema.TABLES' in sql:
            self.result = [{'ENGINE': self.engine}]
        elif 'information_schema.STATISTICS' in sql:
            self.result = [{'COLUMN_NAME': column} for column in self.primary]
        elif 'information_schema.COLUMNS' in sql:
            self.result = [{'COLUMN_NAME': column, 'DATA_TYPE': kind, 'DATETIME_PRECISION': None}
                           for column, kind in self.columns.items()]
        else:
            table = sql.split(' FROM `', 1)[1].split('`', 1)[0]
            row = self.rows.get(table, {}).get(params[0])
            self.result = [row] if row is not None else []

    def fetchone(self):
        return self.result[0] if self.result else None

    def fetchall(self):
        return list(self.result)


class ConflictResolution(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.inputs = {key: self.root / (key + '.sql') for key in resolution.INPUT_KEYS}
        dump(self.inputs['legacy_gestio'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM'], [
                ['1', '7001', "'original'"], ['2', '7001', "'initially-absent'"]]),
            ('estat', ['ID', 'NOM'], [['3', "'original-admin'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'production-secret'"]]),
        ])
        dump(self.inputs['web_dev'], [
            ('inscripcions', ['ID', 'IDPAG', 'NOM'], [['1', '7001', "'divergent'"]]),
            ('params', ['ID', 'VALOR'], [['9', "'development-config'"]]),
        ])
        dump(self.inputs['gestio_dev'], [('estat', ['ID', 'NOM'], [['3', "'development-admin'"]])])
        dump(self.inputs['intranet_original'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "'production-password'", "'0'"]]),
            ('params', ['ID', 'VALOR'], [['8', "'production-config'"]]),
        ])
        dump(self.inputs['intra_dev'], [
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'], [['7', "''", "'42'"]]),
            ('params', ['ID', 'VALOR'], [['8', "''"]]),
        ])
        pins = self.root / 'pins.json'
        pins.write_text(json.dumps({'sources': {
            key: {'filename': path.name, 'sha256': commercial.sha256(path)}
            for key, path in self.inputs.items()}}))
        self.pins_patch = patch.object(resolution, 'PINS', pins)
        self.pins_patch.start()
        self.addCleanup(self.pins_patch.stop)
        self.bundle = self.root / 'bundle'
        self.bundle.mkdir()
        self.manifest = {
            'format': 'PRISMA_NONFISCAL_RESUMABLE_BATCHES_V1', 'batches': [],
            'unresolved_source_vs_dest_conflicts': {
                'web_dev.inscripcions': 1, 'web_dev.params': 1,
                'gestio_dev.estat': 1, 'intra_dev.usuaris': 1}}
        self.manifest_path = self.bundle / 'manifest.json'
        self.manifest_path.write_text(json.dumps(self.manifest))
        self.output = self.root / 'review.json'

    def prepared(self, scope=None):
        return resolution.prepare_review(self.bundle, self.inputs,
            scope or ['web_dev.inscripcions'], self.output)

    def loaded(self, scope=None):
        self.prepared(scope)
        return resolution.load_review(self.output, commercial.sha256(self.output), self.bundle)

    def verify(self, item, cursor=None, **kwargs):
        cursor = cursor or Cursor()
        identity = {'schema': cursor.schema, 'server_uuid': cursor.uuid}
        return item.verify_table(cursor, 'web_dev', 'inscripcions', identity, **kwargs)

    def test_preparation_captures_initial_conflicts_without_resolving_them(self):
        document = self.prepared()
        self.assertEqual(document['initial_conflicts_by_table'], {'web_dev.inscripcions': 1})
        self.assertEqual(sum(document['initial_global_conflicts_by_table'].values()), 4)
        self.assertFalse(document['live_verification_performed'])
        self.assertFalse(document['application_allowed'])
        self.assertNotIn('production-secret', self.output.read_text())
        self.assertNotIn('original-admin', self.output.read_text())
        self.assertEqual(self.output.stat().st_mode & 0o777, 0o600)
        self.assertEqual(len(document['conflict_pk_fingerprints']['web_dev.inscripcions']), 1)

    def test_exact_live_coincidence_accepts_conflict_without_a_batch(self):
        item = self.loaded()
        cursor = Cursor()
        result = self.verify(item, cursor)
        self.assertEqual(result['initial_conflict_rows'], 1)
        self.assertEqual(result['matching_conflict_rows'], 1)
        self.assertEqual(item.binding['global_initial_conflict_rows'], 4)
        self.assertEqual(item.tables, {'web_dev.inscripcions'})
        # Initially absent ID2 is a batch concern, never part of this proof.
        self.assertEqual([params for sql, params in cursor.queries if ' FROM `inscripcions`' in sql], [(1,)])
        self.assertNotIn('source_paths', item.binding)

    def test_persistent_divergence_or_deleted_conflict_row_stays_blocked(self):
        item = self.loaded()
        for row in ({'ID': 1, 'IDPAG': 7001, 'NOM': 'still-divergent'}, None):
            with self.subTest(row=row):
                cursor = Cursor(rows={'inscripcions': {1: row}})
                with self.assertRaisesRegex(resolution.Stop, 'ABSENT_OR_DIVERGENT'):
                    self.verify(item, cursor)

    def test_lock_rows_is_select_for_update_without_transaction_management(self):
        item = self.loaded()
        cursor = Cursor()
        self.verify(item, cursor, lock_rows=True)
        sql = [sql for sql, _ in cursor.queries if ' FROM `inscripcions`' in sql]
        self.assertEqual(len(sql), 1)
        self.assertTrue(sql[0].endswith(' FOR UPDATE'))

    def test_intra_capture_uses_inert_projection_and_compares_all_other_fields(self):
        item = self.loaded(['intra_dev.usuaris'])
        cursor = Cursor(rows={'usuaris': {7: {'ID': 7, 'PASSWORD': '', 'ROLS': '0'}}})
        identity = {'schema': cursor.schema, 'server_uuid': cursor.uuid}
        result = item.verify_table(cursor, 'intra_dev', 'usuaris', identity)
        self.assertEqual(result['matching_conflict_rows'], 1)
        cursor.rows['usuaris'][7]['PASSWORD'] = 'reintroduced-password'
        with self.assertRaisesRegex(resolution.Stop, 'ABSENT_OR_DIVERGENT'):
            item.verify_table(cursor, 'intra_dev', 'usuaris', identity)

    def test_zero_conflict_scope_still_checks_identity(self):
        item = self.loaded(['web_dev.preu'])
        cursor = Cursor()
        result = item.verify_table(cursor, 'web_dev', 'preu',
                                  {'schema': cursor.schema, 'server_uuid': cursor.uuid})
        self.assertEqual(result['matching_conflict_rows'], 0)
        self.assertTrue(all(sql.startswith('SELECT DATABASE()') for sql, _ in cursor.queries))

    def test_scope_cannot_include_config_invoice_retired_or_rbac_authority(self):
        for name in ('web_dev.params', 'gestio_dev.factures', 'gestio_dev.intranet',
                     'intra_dev.intra_user_role', 'sif_dev.factura'):
            with self.subTest(name=name):
                with self.assertRaisesRegex(resolution.Stop, 'OUTSIDE_COPY_AUTHORITY'):
                    self.prepared([name])
                self.assertFalse(self.output.exists())

    def test_scope_must_be_unique_and_verify_cannot_add_a_table(self):
        with self.assertRaisesRegex(resolution.Stop, 'UNIQUE_SCOPE'):
            self.prepared(['web_dev.inscripcions', 'web_dev.inscripcions'])
        item = self.loaded()
        with self.assertRaisesRegex(resolution.Stop, 'NOT_IN_REVIEWED_SCOPE'):
            item.verify_table(Cursor(), 'gestio_dev', 'estat', {})

    def test_exact_initial_authority_counts_cannot_be_edited_down(self):
        self.manifest['unresolved_source_vs_dest_conflicts']['web_dev.inscripcions'] = 0
        self.manifest_path.write_text(json.dumps(self.manifest))
        with self.assertRaisesRegex(resolution.Stop, 'IMMUTABLE_INDEX'):
            self.prepared()
        self.assertFalse(self.output.exists())

    def test_external_review_sha_is_required_and_forged_fingerprints_fail_reconstruction(self):
        self.prepared()
        with self.assertRaisesRegex(resolution.Stop, 'EXTERNAL_SHA'):
            resolution.load_review(self.output, None, self.bundle)
        with self.assertRaisesRegex(resolution.Stop, 'FILE_SHA'):
            resolution.load_review(self.output, 'f' * 64, self.bundle)
        document = json.loads(self.output.read_text())
        document['conflict_pk_fingerprints']['web_dev.inscripcions'] = []
        self.output.write_text(json.dumps(document))
        with self.assertRaisesRegex(resolution.Stop, 'RECONSTRUCTED_EVIDENCE'):
            resolution.load_review(self.output, commercial.sha256(self.output), self.bundle)

    def test_changed_original_or_bundle_requires_new_review(self):
        self.prepared()
        original_sha = commercial.sha256(self.output)
        self.manifest['status'] = 'changed-after-review'
        self.manifest_path.write_text(json.dumps(self.manifest))
        with self.assertRaisesRegex(resolution.Stop, 'RECONSTRUCTED_EVIDENCE'):
            resolution.load_review(self.output, original_sha, self.bundle)
        self.inputs['legacy_gestio'].write_text('-- replaced original\n')
        with self.assertRaisesRegex(resolution.Stop, 'PINNED_INPUT_CHANGED'):
            resolution.load_review(self.output, original_sha, self.bundle)

    def test_target_identity_utc_schema_pk_and_columns_are_verified(self):
        item = self.loaded()
        for change in ('uuid', 'schema', 'zone', 'primary', 'columns', 'engine'):
            with self.subTest(change=change):
                cursor = Cursor()
                identity = {'schema': cursor.schema, 'server_uuid': cursor.uuid}
                if change == 'uuid': cursor.uuid = '00000000-0000-4000-8000-000000000222'
                if change == 'schema': cursor.schema = 'migration_lab_another'
                if change == 'zone': cursor.zone = '+02:00'
                if change == 'primary': cursor.primary = ['IDPAG']
                if change == 'columns': cursor.columns.pop('NOM')
                if change == 'engine': cursor.engine = 'MyISAM'
                with self.assertRaises(resolution.Stop):
                    item.verify_table(cursor, 'web_dev', 'inscripcions', identity)

    def test_input_mutation_during_comparison_prevents_review_output(self):
        original = commercial.build
        def mutate(*args, **kwargs):
            result = original(*args, **kwargs)
            with self.inputs['legacy_gestio'].open('a') as out:
                out.write('-- changed during comparison\n')
            return result
        with patch.object(commercial, 'build', side_effect=mutate):
            with self.assertRaisesRegex(resolution.Stop, 'CHANGED_DURING_RECONSTRUCTION'):
                self.prepared()
        self.assertFalse(self.output.exists())

    def test_private_evidence_cannot_overwrite_or_live_inside_checkout(self):
        self.prepared()
        with self.assertRaisesRegex(resolution.Stop, 'ALREADY_EXISTS'):
            self.prepared()
        with self.assertRaises(ValueError):
            resolution.prepare_review(self.bundle, self.inputs, ['web_dev.inscripcions'],
                                      resolution.HERE / 'private-review-should-not-exist.json')


if __name__ == '__main__':
    unittest.main()
