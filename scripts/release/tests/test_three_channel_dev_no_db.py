"""Offline fixtures only: no private repo, hosting, SQL, or payment."""
import importlib.util
from pathlib import Path
import tempfile
import unittest
import zipfile
import json

BASE = Path(__file__).resolve().parents[1]
def module(path, name):
    s = importlib.util.spec_from_file_location(name, BASE / path)
    o = importlib.util.module_from_spec(s)
    s.loader.exec_module(o)
    return o
b = module('build_three_channel_dev.py', 'three_builder')
v = module('verify_three_channel_dev.py', 'three_verifier')
COMMIT = 'a' * 40

def putzip(p, files):
    with zipfile.ZipFile(p, 'w') as z:
        for n in sorted(files):
            info = zipfile.ZipInfo(n, b.STAMP)
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(info, files[n])

class ReleaseTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.p = Path(self.tmp.name)
        self.src = self.p / 'combined.zip'
        self.source_members = {
            'web-dev/htdocs/ajax/calcularPreu.php': b'<?php echo 1;',
            'pay-dev/htdocs/public/api/usoc/manage.php': b'<?php echo 2;',
            'pay-dev/htdocs/private/config/.htaccess': b'Require all denied\n',
        }
        rows = []
        for dest, body in self.source_members.items():
            rows.append({'sourceInBundle': dest, 'sha256': b.digest(body),
                         'bytes': len(body), 'uploadAuthorized': False})
        files = {**self.source_members,
                 'manifest.json': json.dumps({'sourceCommit': COMMIT, 'readyToActivate': False}).encode(),
                 'inventory/transfer-plan.json': json.dumps({
                     'sourceCommit': COMMIT, 'deploymentAuthorized': False,
                     'readyToActivate': False, 'files': rows}).encode()}
        putzip(self.src, files)

    def test_split_two_code_zips(self):
        groups, hash_combined = b.code_members(self.src, COMMIT)
        self.assertEqual([len(groups[x]) for x in ('web', 'sif')], [1, 2])
        for ch in ('web', 'sif'):
            arch = self.p / b.CHANNELS[ch][-1]
            info = b.write_split(self.src, arch, groups[ch], COMMIT, ch, hash_combined)
            self.assertEqual(info['files'], len(groups[ch]))
            m, pins = v.verify_slice(arch, COMMIT, hash_combined)
            self.assertIs(m['readyToActivate'], False)
            self.assertEqual(len(pins), len(groups[ch]))

    def test_cross_channel_dependency_pin(self):
        ext = [
            {'source': 'web/ajax/calcularPreu.php',
             'sha256': b.digest(self.source_members['web-dev/htdocs/ajax/calcularPreu.php'])},
            {'source': 'sif/public/api/usoc/manage.php',
             'sha256': b.digest(self.source_members['pay-dev/htdocs/public/api/usoc/manage.php'])},
        ]
        d = dict(self.source_members)
        for i in range(6):
            name = f'web-dev/htdocs/ajax/fixture{i}.php'
            d[name] = f'<?php echo {i};'.encode()
            ext.append({'source': f'web/ajax/fixture{i}.php', 'sha256': b.digest(d[name])})
        putzip(self.src, {**d,
            'manifest.json': json.dumps({'sourceCommit': COMMIT, 'readyToActivate': False}).encode(),
            'inventory/transfer-plan.json': json.dumps({
                'sourceCommit': COMMIT, 'deploymentAuthorized': False,
                'readyToActivate': False, 'files': [
                    {'sourceInBundle': k, 'sha256': b.digest(val), 'bytes': len(val),
                     'uploadAuthorized': False} for k, val in d.items()]}).encode()})
        intra = self.p / 'intra.zip'
        putzip(intra, {'release-manifest.json': json.dumps({
            'sourceCommit': COMMIT, 'deploymentAuthorized': False,
            'readyToActivate': False, 'externalDependencyPins': ext}).encode()})
        self.assertEqual(b.verify_cross_dependencies(intra, self.src, COMMIT)['count'], 8)
        ext[0]['sha256'] = '0' * 64
        putzip(intra, {'release-manifest.json': json.dumps({
            'sourceCommit': COMMIT, 'deploymentAuthorized': False,
            'readyToActivate': False, 'externalDependencyPins': ext}).encode()})
        with self.assertRaisesRegex(ValueError, 'WEB/SIF code does not match'):
            b.verify_cross_dependencies(intra, self.src, COMMIT)

    def test_missing_source_code_and_wrong_commit(self):
        with self.assertRaisesRegex(ValueError, 'commit'):
            b.code_members(self.src, 'b' * 40)
        with zipfile.ZipFile(self.src, 'a') as z:
            z.writestr('web-dev/htdocs/rogue.php', b'unsafe')
        with self.assertRaisesRegex(ValueError, 'undeclared'):
            b.code_members(self.src, COMMIT)

    def test_tampered_split_with_resealed_sidecar(self):
        groups, old_sha = b.code_members(self.src, COMMIT)
        archive = self.p / 'web-dev.zip'
        b.write_split(self.src, archive, groups['web'], COMMIT, 'web', old_sha)
        with zipfile.ZipFile(archive) as z:
            tampered = {n: z.read(n) for n in z.namelist()}
        tampered['web-dev/htdocs/ajax/calcularPreu.php'] = b'<?php echo 999;'
        archive.unlink()
        putzip(archive, tampered)
        archive.with_name('web-dev.zip.sha256').write_text(
            v.digest(archive) + '  web-dev.zip\n')
        with self.assertRaisesRegex(ValueError, 'altered split|wrong size'):
            v.verify_slice(archive, COMMIT, old_sha)

    def test_traversal_refused(self):
        groups, old_sha = b.code_members(self.src, COMMIT)
        rows = groups['web']
        rows[0]['sourceInBundle'] = 'web-dev/htdocs/../steal.php'
        with self.assertRaises(ValueError):
            b.write_split(self.src, self.p / 'wrong.zip', rows, COMMIT, 'web', old_sha)

if __name__ == '__main__':
    unittest.main(verbosity=2)
