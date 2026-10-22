import json
import pathlib
import subprocess
import unittest

CLI = pathlib.Path(__file__).resolve().parents[2] / 'scripts' / 'reconcile-legacy-divergences.php'


class CliBoundary(unittest.TestCase):
    def rejected(self, payload, args=()):
        proc = subprocess.run(['php', str(CLI), *args], input=payload,
                              text=True, capture_output=True, timeout=10)
        self.assertEqual(proc.returncode, 2)
        self.assertEqual(proc.stdout, '')
        self.assertEqual(json.loads(proc.stderr)['error'], 'UC053_COMMAND_FAILED')
        self.assertNotIn('Warning', proc.stderr)
        self.assertNotIn('sentinel-secret', proc.stderr)

    def test_invalid_json(self):
        self.rejected('{sentinel-secret')

    def test_oversized_input(self):
        self.rejected(' ' * 1000001)

    def test_unknown_action(self):
        self.rejected('{"action":"create_invoice"}')

    def test_resolve_requires_apply_before_configuration(self):
        self.rejected('{"action":"resolve"}')

    def test_apply_rejected_for_preview_before_configuration(self):
        self.rejected(json.dumps({'action': 'preview', 'scope': {'enrollment_ids': [5]},
                                  'request_id': 'r1', 'correlation_id': 'c1'}), ('--apply',))

    def test_apply_rejected_for_inspect_before_configuration(self):
        self.rejected(json.dumps({'action': 'inspect',
                                  'uuid_item': '00000000-0000-4000-8000-000000000001',
                                  'request_id': 'r1', 'correlation_id': 'c1'}), ('--apply',))

    def test_apply_rejected_for_shared_economic_before_configuration(self):
        self.rejected(json.dumps({'action': 'preview_shared_economic',
                                  'source_type': 'PACK', 'idpag': 5,
                                  'uuid_operation': '00000000-0000-4000-8000-000000000001',
                                  'required_uuid_payment': '00000000-0000-4000-8000-000000000002',
                                  'request_id': 'r1', 'correlation_id': 'c1'}), ('--apply',))

    def test_inspect_rejects_invalid_uuid_before_configuration(self):
        self.rejected(json.dumps({'action': 'inspect', 'uuid_item': 'not-a-uuid',
                                  'request_id': 'r1', 'correlation_id': 'c1'}))

    def test_unknown_secret_field_is_not_logged(self):
        self.rejected(json.dumps({'action': 'preview', 'scope': {'enrollment_ids': [5]},
                                  'request_id': 'r1', 'correlation_id': 'c1',
                                  'secret': 'sentinel-secret'}))

    def test_array_is_not_command(self):
        self.rejected('[]')

    def test_caller_cannot_supply_identity_or_roles(self):
        self.rejected(json.dumps({'action': 'preview', 'scope': {'enrollment_ids': [5]},
                                  'request_id': 'r1', 'correlation_id': 'c1',
                                  'actor_id': 'sentinel-secret', 'roles': ['ADMIN']}))

    def test_unbounded_preview_rejected_before_configuration(self):
        self.rejected('{"action":"preview","scope":{},"request_id":"r1","correlation_id":"c1"}')

    def test_unknown_arguments(self):
        self.rejected('{}', ('--force',))


if __name__ == '__main__':
    unittest.main(verbosity=2)
