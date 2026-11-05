#!/usr/bin/env python3
"""Isolated regression for the login-only V2 preflight; no real secrets/network."""
import hashlib
import json
import pathlib
import shutil
import subprocess
import tempfile
import unittest

SCRIPT = pathlib.Path(__file__).resolve().parents[1] / 'cli/preflight-dev-login-only.php'
PINNED = [f'app/pin-{i:02d}.php' for i in range(1, 48)] + ['public/preparar-acces-dev.php']
REQUIRED = [
    'public/index.php', 'public/.htaccess', 'public/css/intra-dev-access.css',
    'public/js/intra-dev-shell.js', 'app/IntranetDevAccess.php',
    'app/IntranetDevHome.php', 'app/IntranetRuntimeEnvironment.php',
    'app/inc/comprovarSessio.php',
]


class V2ManifestProbe(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(prefix='prisma-v2-probe-')
        self.root = pathlib.Path(self.tmp.name)
        script = self.root / 'cli/preflight-dev-login-only.php'
        script.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(SCRIPT, script)
        self.script = script
        for path in REQUIRED:
            dest = self.root / path
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_text('fixture only\n', encoding='utf-8')
        self.root.joinpath('public/.htaccess').write_text('RewriteEngine On\nRewriteBase /\n', encoding='utf-8')
        source = ("<?php\nprivate const BASE_PATH = '/';\n"
                  "$document !== $public;\n"
                  "// intranet-dev.prisma.cat\n"
                  "$expectedFiles = [" + ','.join(repr(name) for name in PINNED) + "];\n")
        self.root.joinpath('app/IntranetDevAccess.php').write_text(source, encoding='utf-8')
        for path in PINNED[:-1]:
            dest = self.root / path
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_text(f'fixture {path}\n', encoding='utf-8')
        self.manifest = self.root / 'private/config/intra-dev-access.json'
        self.manifest.parent.mkdir(parents=True, exist_ok=True)

    def tearDown(self):
        self.tmp.cleanup()

    def write_manifest(self, files=None):
        if files is None:
            files = {
                name: hashlib.sha256((self.root / name).read_bytes()).hexdigest()
                if (self.root / name).is_file() else '0' * 64
                for name in PINNED
            }
        self.manifest.write_text(json.dumps({'format': 'PRISMA_INTRA_DEV_ACCESS_V2',
                                             'files': files}), encoding='utf-8')

    def run_probe(self):
        done = subprocess.run(['php', str(self.script)], cwd=self.root,
                              capture_output=True, text=True, timeout=10, check=False)
        self.assertFalse(done.stderr, done.stderr)
        result = json.loads(done.stdout)
        self.assertIs(result['safe_to_deploy'], False)
        self.assertIs(result['http_verified'], False)
        return done.returncode, result

    def test_absent_manifest_stays_closed(self):
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertEqual(result['private_manifest_state'], 'PRIVATE_MANIFEST_NOT_AVAILABLE')
        self.assertFalse(result['can_attempt_login_http'])

    def test_matching_48_synthetic_pins_only_allow_http_attempt(self):
        self.write_manifest()
        code, result = self.run_probe()
        self.assertEqual(code, 0)
        self.assertTrue(result['can_attempt_login_http'])
        self.assertEqual(result['private_manifest_state'], '48_PINS_MATCH_LOCAL_FILES')
        self.assertFalse(result['safe_to_deploy'])

    def test_tampered_hash_detected_without_leaking_sha(self):
        self.write_manifest()
        target = self.root / PINNED[0]
        target.write_text('tampered fixture', encoding='utf-8')
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertEqual(result['pin_mismatches'], [PINNED[0]])
        self.assertEqual(result['private_manifest_state'], 'V2_PIN_DRIFT')
        self.assertFalse(result['can_attempt_login_http'])

    def test_invalid_json_is_rejected(self):
        self.manifest.write_text('{broken json', encoding='utf-8')
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertEqual(result['private_manifest_state'], 'PRIVATE_MANIFEST_INVALID')

    def test_wrong_pin_set_is_rejected(self):
        files = {name: hashlib.sha256((self.root / name).read_bytes()).hexdigest()
                 for name in PINNED[:-1]}
        self.write_manifest(files)
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertEqual(result['private_manifest_state'], 'PRIVATE_MANIFEST_INVALID')

    def test_symlink_pin_is_rejected(self):
        self.write_manifest()
        target = self.root / PINNED[0]
        target.unlink()
        target.symlink_to(self.root / PINNED[1])
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertEqual(result['pin_mismatches'], [PINNED[0]])

    def test_wrong_documentroot_prefix_is_rejected(self):
        self.write_manifest()
        self.root.joinpath('public/.htaccess').write_text('RewriteBase /intranet-dev/\n', encoding='utf-8')
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertFalse(result['source_ready'])
        self.assertIn('APACHE_REWRITE_ROOT_NOT_PREPARED', result['problems'])

    def test_missing_login_asset_is_rejected(self):
        self.write_manifest()
        self.root.joinpath('public/js/intra-dev-shell.js').unlink()
        code, result = self.run_probe()
        self.assertEqual(code, 2)
        self.assertIn('public/js/intra-dev-shell.js', result['missing_login_sources'])


if __name__ == '__main__':
    unittest.main(verbosity=2)
