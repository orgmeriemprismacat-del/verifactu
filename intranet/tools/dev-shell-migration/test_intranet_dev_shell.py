#!/usr/bin/env python3
"""Offline NO-GO preflight: no DB/network/FTP, validates V2 pin fail-closed."""
import json
import os
import shutil
import subprocess
import tempfile
from pathlib import Path
from prepare_intranet_dev_shell import sha

root = Path(__file__).resolve().parent / 'staged'
proposal = json.loads((root / 'REVIEW/manifest-proposal-NO-ACTIVAR.json').read_text())
checks = []

def check(label, condition):
    checks.append((label, bool(condition)))

check('manifest V2 has 48 strict pins', proposal['format'] == 'PRISMA_INTRA_DEV_ACCESS_V2' and len(proposal['files']) == 48)
check('all SHA-256 files match', all(sha(root / p) == h for p, h in proposal['files'].items()))
check('not deployable by default', proposal['activation'] == 'NO_GO_PRIVATE_MANIFEST_MISSING')
check('only four PHP public entry points', sorted(p.name for p in (root / 'public').rglob('*.php')) == sorted(['index.php','preparar-acces-dev.php','comprovar-entorn-dev.php','foto-perfil.php']))
check('no private classes inside webroot', not any((root / 'public' / p).exists() for p in ('IntranetDevAccess.php','IntranetRbacAuthorization.php','inc/comprovarSessio.php','ConnexioIntranet.php')))
check('no profiles inside webroot', not (root / 'public/assets/img/profiles').exists())
check('all 15 photos in private tree', len(list((root / 'private/media/assets/img/profiles').glob('*.*'))) == 15)
check('no real access config or secrets in artifact', not (root / 'private/config').exists())
check('URLs updated for browser assets', 'src="/js/intra-dev-shell.js"' in (root / 'app/IntranetDevAccess.php').read_text() and 'href="/css/intra-dev-access.css?' in (root / 'app/IntranetDevAccess.php').read_text())
check('authenticated image entry point', 'IntranetDevAccess::serveAvatar();' in (root / 'public/foto-perfil.php').read_text())
check('private bootstrap resolved from public', "dirname(__DIR__) . '/app/IntranetDevAccess.php'" in (root / 'public/index.php').read_text())
check('session include remains private', "__DIR__ . '/inc/comprovarSessio.php'" in (root / 'app/IntranetDevAccess.php').read_text())

php_files = list(root.rglob('*.php'))
for p in php_files:
    res = subprocess.run(['php','-l',str(p)],capture_output=True,text=True)
    check('PHP lint ' + str(p.relative_to(root)), res.returncode == 0)

# The private manifest is intentionally absent; generate a synthetic fixture
# for OFFLINE ONLY, test strict V2 integrity, then discard it.
fixture = json.loads(json.dumps(proposal))
fixture.update(server_uuid='00000000-0000-4000-8000-000000000000',operator_sha256='0'*64,setup_expires_at=1910000000)
fixture.pop('activation',None)
conf = root / 'private/config'
conf.mkdir(parents=True, exist_ok=True)
manifest = conf / 'intra-dev-access.json'

snippet = r'''$_SERVER['DOCUMENT_ROOT']=getenv('FIXTURE_DOCUMENTROOT'); require getenv('FIXTURE_ACCESS'); $r=new ReflectionMethod('IntranetDevAccess','scope'); try{$r->invoke(null); echo "UNEXPECTED_SUCCESS";}catch(Throwable $e){echo $e->getMessage();}'''

def invoke(docroot=None):
    env = dict(os.environ)
    env['FIXTURE_DOCUMENTROOT'] = str(docroot or root / 'public')
    env['FIXTURE_ACCESS'] = str(root / 'app/IntranetDevAccess.php')
    result = subprocess.run(['php','-r',snippet], env=env, capture_output=True, text=True)
    check('scope code exited cleanly', result.returncode == 0)
    return result.stdout.strip()

try:
    check('missing V2 manifest rejected', invoke() == 'DEV_ACCESS_PRIVATE_CONFIGURATION_MISSING')
    manifest.write_text(json.dumps(fixture))
    check('unconfigured runtime still fail-closed', invoke() == 'DEV_ACCESS_ENVIRONMENT_NOT_PREPARED')
    fixture['format'] = 'PRISMA_INTRA_DEV_ACCESS_V1'
    manifest.write_text(json.dumps(fixture))
    check('old V1 manifest rejected', invoke() == 'DEV_ACCESS_PRIVATE_CONFIGURATION_INVALID')
    fixture['format'] = 'PRISMA_INTRA_DEV_ACCESS_V2'
    manifest.write_text(json.dumps(fixture))
    check('wrong DocumentRoot rejected', invoke(root) == 'DEV_ACCESS_DOCUMENTROOT_MISMATCH')
    sample = root / 'app/Text.php'
    original = sample.read_bytes()
    sample.write_bytes(original + b'\n// TEST TAMPER\n')
    check('tampered private class rejected', invoke() == 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
    sample.write_bytes(original)
    sample2 = root / 'public/js/intra-dev-shell.js'
    original2 = sample2.read_bytes()
    sample2.write_bytes(original2 + b'\n// TEST TAMPER\n')
    check('tampered JS rejected', invoke() == 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
    sample2.write_bytes(original2)
    sample3 = sorted((root / 'private/media/assets/img/profiles').glob('*.*'))[0]
    orig3 = sample3.read_bytes()
    sample3.write_bytes(orig3 + b'ALTERED')
    check('tampered private photo rejected', invoke() == 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
    sample3.write_bytes(orig3)
    sample3.unlink()
    backup = root / 'private/media/assets/img/profiles/40342476.orig'
    backup.write_bytes(orig3)
    sample3.symlink_to(backup)
    check('symlink private photo rejected', invoke() == 'DEV_ACCESS_PACKAGE_HASH_MISMATCH')
    sample3.unlink()
    sample3.write_bytes(orig3)
    backup.unlink()
    fixture['files'].pop('public/foto-perfil.php')
    manifest.write_text(json.dumps(fixture))
    check('manifest pin omission rejected', invoke() == 'DEV_ACCESS_PACKAGE_INCOMPLETE')
finally:
    if manifest.exists():manifest.unlink()
    try: conf.rmdir()
    except OSError: pass

failed = [label for label, ok in checks if not ok]
report = {'total': len(checks), 'pass': len(checks)-len(failed), 'fail': len(failed), 'failures': failed, 'status': 'OFFLINE_ONLY_NO_GO'}
(root / 'REVIEW/comprovacio-offline.json').write_text(json.dumps(report, indent=2) + '\n')
print(json.dumps(report, indent=2))
raise SystemExit(1 if failed else 0)