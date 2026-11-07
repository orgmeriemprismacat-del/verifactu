"""Exercise the real runner with a driver starting with hosting defaults."""
import json
import os
from pathlib import Path
import sys
import tempfile
import types
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parent))
import nonfiscal_batch_runner as runner
from test_nonfiscal_batch_runner import FakeDB, FakeCursor, FAKE_SERVER_UUID, PREFIX, row


class HostingSession(unittest.TestCase):
    def exercise(self, override=None, lab=False):
        with tempfile.TemporaryDirectory() as temporary:
            root = Path(temporary)
            source = root / 'source'
            source.mkdir()
            sql = source / 'rows.sql'
            sql.write_text(PREFIX + row('inscripcions', 0, 'historic zero key'))
            pins = {key: {'filename': key + '.sql', 'sha256': 'a' * 64}
                    for key in ('legacy_gestio', 'web_dev', 'gestio_dev')}
            (root / 'source_snapshots_2026_10_29.json').write_text(json.dumps({'sources': pins}))
            mapping = {'web_dev': {'inscripcions': ['ID']}}
            (root / 'verified_pk_map.json').write_text(json.dumps({'target_primary_keys': mapping}))
            (source / 'delta_report.json').write_text(json.dumps({
                'input_sha256': {value['filename']: value['sha256'] for value in pins.values()},
                'sql_files_sha256': {'rows.sql': runner.sha(sql.read_bytes())}}))
            bundle = root / 'batches'
            runner.prepare(source, bundle, root, 100)
            storage = {}
            observed = []

            class Cursor(FakeCursor):
                def execute(self, sql, params=()):
                    super().execute(sql, params)
                    if sql.startswith('SELECT DATABASE()'):
                        self.results[0]['mode'] = self.db.session_mode
                        self.results[0].update(override or {})

            class Database(FakeDB):
                def cursor(self):
                    return Cursor(self)

            def connect(**options):
                observed.append(options)
                database = Database(storage, options['database'])
                database.session_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE'
                command = options.get('init_command', '')
                if "sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'" in command:
                    database.session_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'
                return database

            environment = {
                'PRISMA_MIGRATION_DB_HOST': 'fixture',
                'PRISMA_MIGRATION_DB_USER': 'root' if lab else 'fixture',
                'PRISMA_MIGRATION_DB_PASSWORD': 'fixture',
                'PRISMA_MIGRATION_DB_SERVER_UUID': FAKE_SERVER_UUID,
                'PRISMA_MIGRATION_DB_SOCKET': '/tmp/fixture.sock' if lab else '',
                'PRISMA_MIGRATION_DEV_APPROVED': 'YES',
                'PRISMA_MIGRATION_REVIEWED_DATA_APPROVED': 'YES'}
            driver = types.SimpleNamespace(connect=connect, cursors=types.SimpleNamespace(DictCursor=object))
            with patch.dict(os.environ, environment, clear=True), \
                    patch.dict(sys.modules, {'pymysql': driver}), patch.object(runner, 'key_map', return_value=mapping):
                result = runner.process(bundle, 'apply', 'APPLY_REVIEWED_NONFISCAL_DEV_BATCHES', 0,
                    lab_schema_map={'web_dev': 'migration_lab_fixture_web'} if lab else None)
            return result, storage, observed

    def test_dev_owns_its_session_and_preserves_zero_primary_key(self):
        result, storage, observed = self.exercise()
        self.assertEqual(result['inserted'], 1)
        self.assertIn(0, storage)
        self.assertEqual(observed[0]['init_command'],
            "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO', time_zone='+00:00'")
        self.assertNotIn('unix_socket', observed[0])

    def test_session_readback_still_blocks_missing_modes(self):
        with self.assertRaisesRegex(runner.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.exercise({'mode': 'STRICT_TRANS_TABLES'})

    def test_session_readback_still_blocks_disabled_foreign_keys(self):
        with self.assertRaisesRegex(runner.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.exercise({'fk': 0})

    def test_session_readback_still_blocks_other_server(self):
        with self.assertRaisesRegex(runner.Stop, 'BATCH_FAILED_REVIEW_PRIVATE_LOG'):
            self.exercise({'server_uuid': '00000000-0000-4000-8000-000000000002'})


if __name__ == '__main__':
    unittest.main()
