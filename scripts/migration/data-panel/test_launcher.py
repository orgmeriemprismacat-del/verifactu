"""PHP launcher integration tests; synthetic Python worker, no database access."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import unittest

HERE = Path(__file__).resolve().parent
PHP = shutil.which('php')


@unittest.skipUnless(PHP, 'PHP runtime unavailable; run this suite on PHP 8+')
class LauncherStatus(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.package = self.root / 'dades-dev'
        self.package.mkdir(mode=0o700)
        self.public = self.root / 'public'
        self.public.mkdir()
        (self.package / 'run.py').write_text(
            'import json,sys\nc=json.load(sys.stdin)\nprint(json.dumps({"status":"PREPARED"}))\n')
        (self.package / 'package.json').write_text(json.dumps({'files': {'run.py': self.sha('run.py')}}))
        for source, target in [('execute.php.in', 'executa-dades.php'),
                               ('comprova-dades.php.in', 'comprova-dades.php')]:
            text = (HERE / source).read_text()
            text = text.replace('@@MANIFEST_SHA256@@', self.sha('package.json'))
            text = text.replace('@@RUNNER_SHA256@@', self.sha('run.py'))
            (self.package / target).write_text(text)
        config = {'document_root': str(self.public), 'python_binary': sys.executable,
                  'action': 'prepare', 'password_fixture': 'DO_NOT_EXPOSE_THIS_SECRET'}
        self.config_text = '<?php return json_decode(' + self.php_string(json.dumps(config)) + ', true);'

    @staticmethod
    def php_string(value):
        return "'" + value.replace('\\', '\\\\').replace("'", "\\'") + "'"

    def sha(self, name):
        return hashlib.sha256((self.package / name).read_bytes()).hexdigest()

    def config(self, text=None, mode=0o600):
        path = self.package / 'config-private.php'
        path.write_text(self.config_text if text is None else text)
        path.chmod(mode)

    def run_entry(self, name='executa-dades.php', extra=()):
        result = subprocess.run([PHP, *extra, str(self.package / name)], capture_output=True, text=True, timeout=15)
        filename = 'diagnosi-dades.json' if name == 'comprova-dades.php' else 'resultat-ultim.json'
        status = json.loads((self.package / filename).read_text())
        self.assertNotIn('DO_NOT_EXPOSE_THIS_SECRET', result.stdout + result.stderr + json.dumps(status))
        return result, status

    def test_missing_config_still_generates_result(self):
        result, status = self.run_entry()
        self.assertEqual(result.returncode, 2)
        self.assertEqual(status['code'], 'CONFIG_PRIVATE_0600_REQUIRED')

    def test_wrong_config_permissions_record_blocker(self):
        self.config(mode=0o644)
        _, status = self.run_entry()
        self.assertEqual(status['code'], 'CONFIG_PRIVATE_0600_REQUIRED')

    def test_broken_private_php_generates_sanitised_result(self):
        self.config("<?php this is not valid PHP DO_NOT_EXPOSE_THIS_SECRET")
        _, status = self.run_entry()
        self.assertEqual(status['code'], 'PHP_ERROR_CONFIG')

    def test_config_exit_is_recorded_by_shutdown_handler(self):
        self.config("<?php echo 'DO_NOT_EXPOSE_THIS_SECRET'; exit(5);")
        result, status = self.run_entry()
        self.assertEqual(result.returncode, 5)
        self.assertEqual(status['status'], 'INTERRUPTED')

    def test_disabled_proc_open_is_visible(self):
        self.config()
        _, status = self.run_entry(extra=('-d', 'disable_functions=proc_open'))
        self.assertEqual(status['code'], 'PROC_OPEN_REQUIRED')

    def test_success_records_report(self):
        self.config()
        result, status = self.run_entry()
        self.assertEqual(result.returncode, 0)
        self.assertEqual(status['status'], 'FINISHED')
        self.assertTrue((self.package / 'results' / status['report']).is_file())

    def test_python_failure_still_records_result(self):
        self.config()
        text = (self.package / 'run.py').read_text() + '\nsys.exit(2)\n'
        old = self.sha('run.py')
        (self.package / 'run.py').write_text(text)
        entry = self.package / 'executa-dades.php'
        entry.write_text(entry.read_text().replace(old, self.sha('run.py')))
        result, status = self.run_entry()
        self.assertEqual(result.returncode, 2)
        self.assertEqual(status['status'], 'BLOCKED')
        self.assertEqual(status['exit_code'], 2)

    def test_diagnostic_never_launches_python_even_with_apply_config(self):
        self.config(self.config_text.replace('prepare', 'apply-updates'))
        _, status = self.run_entry(name='comprova-dades.php', extra=('-d', 'disable_functions=proc_open'))
        self.assertIn('PROC_OPEN_DISABLED', status['blockers'])
        self.assertFalse(status['python_executed'])
        self.assertFalse(status['database_connections'])
        self.assertFalse((self.package / 'results').exists())

    def test_diagnostic_names_missing_and_changed_files_without_contents(self):
        self.config()
        missing = self.package / 'config-private.example.php'
        changed = self.package / 'copy-contract.txt'
        missing.write_text('original example')
        changed.write_text('original contract')
        manifest = self.package / 'package.json'
        old = self.sha('package.json')
        manifest.write_text(json.dumps({'files': {p.name: self.sha(p.name) for p in (missing, changed)}}))
        entry = self.package / 'comprova-dades.php'
        entry.write_text(entry.read_text().replace(old, self.sha('package.json')))
        missing.unlink()
        changed.write_text('DO_NOT_EXPOSE_THIS_SECRET')
        _, status = self.run_entry(name='comprova-dades.php')
        evidence = status['checks']['package_files']['observed']
        self.assertEqual(evidence['checked_files'], 2)
        self.assertEqual({r['file']: r['reason'] for r in evidence['mismatches']},
            {'config-private.example.php': 'MISSING', 'copy-contract.txt': 'SHA256_MISMATCH'})

    def test_diagnostic_stops_at_symlinked_package_directory(self):
        self.config()
        outside = self.root / 'outside'
        outside.mkdir()
        (outside / 'fixture.txt').write_text('DO_NOT_EXPOSE_THIS_SECRET')
        (self.package / 'linked').symlink_to(outside, target_is_directory=True)
        manifest = self.package / 'package.json'
        old = self.sha('package.json')
        manifest.write_text(json.dumps({'files': {'linked/fixture.txt': '0' * 64}}))
        entry = self.package / 'comprova-dades.php'
        entry.write_text(entry.read_text().replace(old, self.sha('package.json')))
        _, status = self.run_entry(name='comprova-dades.php')
        self.assertEqual(status['checks']['package_files']['observed']['mismatches'],
                         [{'file': 'linked/fixture.txt', 'reason': 'SYMLINK'}])


if __name__ == '__main__':
    unittest.main()
