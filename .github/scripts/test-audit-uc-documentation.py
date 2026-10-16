#!/usr/bin/env python3
import importlib.util
import tempfile
import unittest
from pathlib import Path

import sys
sys.dont_write_bytecode = True

spec = importlib.util.spec_from_file_location('uc_audit', Path(__file__).with_name('audit-uc-documentation.py'))
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)


class ReferenceAuditTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix='uc-reference-audit-')
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.folder = self.root / 'documentacio/07-uml-integrat'
        self.folder.mkdir(parents=True)
        self.target = self.root / 'documentacio-pendent-validacio/06-fitxes-funcionals/uc-999.md'
        self.target.parent.mkdir(parents=True)
        self.target.write_text('Existing\n', encoding='utf-8')
        self.doc = self.folder / 'uc-999.md'

    def test_missing_moved_link_is_repaired_but_not_copied(self):
        self.doc.write_text('[Card](../06-fitxes-funcionals/uc-999.md)\n', encoding='utf-8')
        result = audit.audit_file(self.root, self.doc, True)
        self.assertEqual(1, len(result['changes']))
        self.assertFalse(result['unresolved'])
        self.assertFalse((self.root / 'documentacio/06-fitxes-funcionals/uc-999.md').exists())

    def test_existing_current_file_is_never_replaced_by_historical(self):
        current = self.root / 'documentacio/06-fitxes-funcionals/uc-999.md'
        current.parent.mkdir()
        current.write_text('Current\n', encoding='utf-8')
        self.doc.write_text('[Card](../06-fitxes-funcionals/uc-999.md)\n', encoding='utf-8')
        self.assertEqual([], audit.audit_file(self.root, self.doc, True)['changes'])

    def test_audit_only_has_no_side_effects(self):
        self.doc.write_text('documentacio/06-fitxes-funcionals/uc-999.md\n', encoding='utf-8')
        before = self.doc.read_bytes()
        self.assertEqual(1, len(audit.audit_file(self.root, self.doc)['changes']))
        self.assertEqual(before, self.doc.read_bytes())

    def test_unknown_code_path_is_reported_without_guessing(self):
        self.doc.write_text('[Code](../../sif/src/Unknown.php)\n', encoding='utf-8')
        result = audit.audit_file(self.root, self.doc, True)
        self.assertEqual([], result['changes'])
        self.assertEqual(1, len(result['unresolved']))

    def test_preserves_bom_crlf_and_anchor(self):
        self.doc.write_bytes(b'\xef\xbb\xbf[Card](../06-fitxes-funcionals/uc-999.md#section)\r\n')
        audit.audit_file(self.root, self.doc, True)
        output = self.doc.read_bytes()
        self.assertTrue(output.startswith(b'\xef\xbb\xbf'))
        self.assertTrue(output.endswith(b'#section)\r\n'))
        self.assertNotIn(b'\r\r\n', output)

    def test_path_outside_repository_is_not_relocated(self):
        self.assertIsNone(audit.relocated(self.root, self.root.parent / 'documentacio/x.md'))

    def test_normalizes_long_relative_target_before_exists(self):
        target = '../../documentacio-pendent-validacio/06-fitxes-funcionals/' + './' * 150 + 'uc-999.md'
        self.doc.write_text('[Card](' + target + ')\n', encoding='utf-8')
        self.assertEqual([], audit.audit_file(self.root, self.doc)['unresolved'])


if __name__ == '__main__':
    unittest.main(verbosity=2)
