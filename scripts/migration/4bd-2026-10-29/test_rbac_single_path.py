"""Base INTRA deltas delegate all permission analysis/emission to one owner tool."""
from contextlib import redirect_stderr
import io
import json
from pathlib import Path
import tempfile
import unittest

import export_intra_rbac_snapshot as exporter
import generate_private_intra_delta as intra
from test_private_delta_generators import dump
from test_export_intra_rbac_snapshot import make_dump


class SingleRbacPath(unittest.TestCase):
    def base_delta(self, root):
        source, target = root/'original.sql', root/'before-copy.sql'
        dump(source, [
            ('rols', ['ID', 'ROL'], [['1', "'Source role'"]]),
            ('usuaris', ['ID', 'PASSWORD', 'ROLS'],
             [['7', "'DO_NOT_EXPORT_PASSWORD'", "'1|999|'"]]),
            ('apartats', ['ID', 'ROLS_VISUALITZAR', 'ROLS_EDITAR', 'ROLS_ENVIAR_MSG'],
             [['4', "'1'", "'1'", "'999'"]]),
            ('funcionalitats', ['ID', 'ROLS'], [['5', "'1'"]]),
        ])
        target.write_text('-- pre-copy snapshot\n')
        return intra.build(source, target, root/'delta')

    def current_snapshot(self, root, *, user_roles='0', extra_grant=False):
        rows = {
            'rols': [{'ID': 0}],
            'usuaris': [{'ID': 17, 'ROLS': user_roles}],
            'apartats': [{'ID': 11, 'ROLS_VISUALITZAR': '0',
                          'ROLS_EDITAR': '', 'ROLS_ENVIAR_MSG': None}],
            'funcionalitats': [{'ID': 12, 'ROLS': '0'}],
        }
        if extra_grant:
            rows['intra_role_permission'] = [
                {'ROL_ID': 0, 'FUNCIONALITAT_ID': 12, 'PERMISSION': 'ADMIN'}]
        current = root/'current-target.sql'
        make_dump(current, rows=rows)
        snapshot = root/'current-target.json'
        exporter.export_snapshot(current, snapshot, exporter.dump.sha256(current))
        return snapshot

    def test_base_copy_does_not_parse_or_emit_permission_candidates(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            report = self.base_delta(root)
            handoff = report['rbac_handoff']
            self.assertEqual(handoff['status'], 'DELEGATED_TO_CURRENT_TARGET_REVIEW')
            self.assertFalse(handoff['acl_analysis_performed'])
            self.assertFalse(handoff['grant_sql_emitted'])
            self.assertFalse(handoff['authorization_applied'])
            self.assertFalse(handoff['ready_for_cutover'])
            self.assertIsNone(report['review_anomalous_role_fields'])
            self.assertFalse(any(k.endswith(':candidate') for k in report['counts']))
            expected = {'01_legacy_business_missing.sql', '02_users_inert.sql',
                        '03_params_disabled.sql'}
            self.assertEqual({p.name for p in (root/'delta').glob('*.sql')}, expected)
            self.assertEqual(set(report['sql_files_sha256']), expected)
            generated = '\n'.join(p.read_text() for p in (root/'delta').glob('*.sql'))
            self.assertIn("'1|999|'", generated)  # preserve original legacy data
            self.assertNotIn('DO_NOT_EXPORT_PASSWORD', generated)
            for table in intra.RBAC:
                self.assertNotIn('INSERT INTO `'+table+'`', generated)

    def test_actual_target_unknown_roles_are_rejected_by_the_owner(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            self.base_delta(root)
            snapshot = self.current_snapshot(root, user_roles='0|999')
            # Export does not discard the unknown token or grant its known subset.
            actual = exporter.rbac.load_snapshot(snapshot)
            self.assertEqual(actual['usuaris'][0]['ROLS'], '0|999')
            with self.assertRaisesRegex(exporter.rbac.ReviewRequired, 'ambiguous legacy role tokens'):
                exporter.rbac.analyze(actual)
            self.assertFalse(list((root/'delta').glob('04_*.sql')))

    def test_existing_extra_grants_cannot_be_hidden_by_source_delta(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            report = self.base_delta(root)
            self.assertIn('known_roles_and_existing_grants_review',
                          report['rbac_handoff']['requires'])
            snapshot = self.current_snapshot(root, extra_grant=True)
            actual = exporter.rbac.load_snapshot(snapshot)
            with self.assertRaisesRegex(exporter.rbac.ReviewRequired,
                                        'existing grants not justified'):
                exporter.rbac.analyze(actual)

    def test_only_reviewed_current_target_can_emit_rollback_candidates(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            report = self.base_delta(root)
            self.assertTrue(report['rbac_handoff']['source_original_is_not_grant_authority'])
            snapshot = self.current_snapshot(root)
            actual = exporter.rbac.load_snapshot(snapshot)
            summary, missing, _ = exporter.rbac.analyze(actual)
            self.assertEqual(missing['intra_user_role'], [(17, 0)])
            candidate = root/'reviewed-candidates.sql'
            args = ['--input', str(snapshot), '--emit-sql', str(candidate),
                    '--report', str(root/'review.json'),
                    '--approve-sha256', summary['snapshot_sha256']]
            with redirect_stderr(io.StringIO()):
                self.assertEqual(exporter.rbac.main(args), 2)
            self.assertFalse(candidate.exists())
            self.assertEqual(exporter.rbac.main(args+['--approve-function-read']), 0)
            emitted = candidate.read_text()
            self.assertIn('SELECT 17, 0 FROM DUAL', emitted)
            self.assertNotIn('SELECT 7, 1 FROM DUAL', emitted)
            self.assertIn('ROLLBACK;', emitted)
            self.assertNotIn('\nCOMMIT;', emitted)
            self.assertEqual(json.loads((root/'review.json').read_text())['mode'],
                             'REVIEWED_SQL_GENERATED_NOT_EXECUTED')


if __name__ == '__main__':
    unittest.main()
