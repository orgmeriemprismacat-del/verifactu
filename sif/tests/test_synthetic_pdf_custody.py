"""Exercise the actual temporary PHP endpoint in an isolated synthetic app copy.

Usage: python sif/tests/test_synthetic_pdf_custody.py --php /path/php --output /new/output
No HTTP, database, secrets, hosting or production access. Output retains test PDFs.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', required=True)
parser.add_argument('--output', required=True)
args = parser.parse_args()
source = Path(__file__).resolve().parents[1]
output = Path(args.output).resolve()
output.mkdir(parents=True, exist_ok=False)
app = output / 'app'
for folder in ['src', 'vendor']:
    shutil.copytree(source / folder, app / folder)
(app / 'config').mkdir()
for name in ['sif.php', 'load-runtime-secrets.php', 'SifDatabaseCredentialBoundary.php']:
    shutil.copyfile(source / 'config' / name, app / 'config' / name)
endpoint = app / 'public/maintenance/verify-fiscal-pdf-synthetic.php'
endpoint.parent.mkdir(parents=True)
shutil.copyfile(source / 'public/maintenance' / endpoint.name, endpoint)
token_file = app / 'private/config/runtime-verification.token'
token_file.parent.mkdir(parents=True)
custody = app / 'private/documents'
custody.mkdir()
wrapper = app / 'invoke.php'
wrapper.write_text('''<?php
$_SERVER['HTTPS']='on'; $_SERVER['REQUEST_METHOD']='POST';
$_POST=['token'=>getenv('PROBE_TOKEN'), 'variant'=>getenv('PROBE_VARIANT'), 'custody'=>'1'];
register_shutdown_function(function(){file_put_contents(getenv('PROBE_STATUS'), (string)(http_response_code() ?: 200));});
require __DIR__.'/public/maintenance/verify-fiscal-pdf-synthetic.php';
''', encoding='utf-8')
# Do not inherit any SIF runtime values or credentials from the calling shell.
env = {k: v for k, v in os.environ.items() if not k.startswith('SIF_')}
env.update({'SIF_ENV': 'test', 'SIF_DOCUMENT_ROOT': str(custody),
    'SIF_RUNTIME_SECRETS_FILE': str(app / 'private/config/absent.ini'),
    'SIF_DB_DSN': 'mysql:host=invalid.invalid;dbname=never_connect',
    'SIF_PDF_ENGINE': 'tfpdf', 'SIF_QR_ENCODER': 'php',
    'SIF_ISSUER_NIF': 'G00000000', 'SIF_ISSUER_NAME': 'PROVA SINTÈTICA',
    'SIF_ISSUER_ADDRESS': 'Carrer fictici 1', 'SIF_ISSUER_POSTAL_CODE': '08001',
    'SIF_ISSUER_CITY': 'Barcelona', 'SIF_ISSUER_PROVINCE': 'Barcelona',
    'SIF_ISSUER_COUNTRY': 'ES', 'PROBE_TOKEN': 'synthetic-local-test-token-0000000000'})
results = []
for variant in ['F1', 'R1-I', 'R1-S', 'F1-MULTI', 'bad-token', 'production', 'public-root', 'missing-root']:
    local = dict(env, PROBE_VARIANT=variant, PROBE_STATUS=str(output / 'status.txt'))
    token_file.write_text(env['PROBE_TOKEN'], encoding='ascii')
    if variant == 'bad-token':
        local.update(PROBE_TOKEN='invalid', PROBE_VARIANT='F1')
    if variant == 'production':
        local.update(SIF_ENV='production', PROBE_VARIANT='F1')
    if variant == 'public-root':
        local.update(SIF_DOCUMENT_ROOT=str(app / 'public'), PROBE_VARIANT='F1')
    if variant == 'missing-root':
        local.update(SIF_DOCUMENT_ROOT='', PROBE_VARIANT='F1')
    before = set(custody.glob('runtime-checks/pdf-qr-*'))
    proc = subprocess.run([args.php, '-d', 'extension=gd', '-d', 'display_errors=0',
        '-d', 'log_errors=1', '-d', 'error_log=' + str(output / 'php-errors.log'),
        '-d', 'disable_functions=proc_open,exec,shell_exec,system,passthru,popen', str(wrapper)],
        env=local, capture_output=True, timeout=60)
    assert proc.returncode == 0, proc.stderr.decode(errors='replace')
    status = int((output / 'status.txt').read_text())
    new = set(custody.glob('runtime-checks/pdf-qr-*')) - before
    if variant in ['bad-token', 'production', 'public-root', 'missing-root']:
        assert status == {'bad-token': 403, 'production': 404, 'public-root': 500, 'missing-root': 500}[variant]
        assert not new and token_file.exists() and not proc.stdout.startswith(b'%PDF-')
    else:
        assert status == 200 and len(new) == 1 and not token_file.exists()
        folder = new.pop()
        manifest = json.loads((folder / 'manifest.json').read_text())
        doc = manifest['documents'][0]
        pdf = (folder / doc['file']).read_bytes()
        assert pdf == proc.stdout and len(pdf) == doc['bytes']
        assert hashlib.sha256(pdf).hexdigest() == doc['sha256']
        assert 'TEST-%C3%80-' in doc['expected_url']
        assert manifest['optical_verification'] == 'NOT_VERIFIED'
        assert manifest['database_worker'] == 'NOT_EXECUTED'
    results.append({'variant': variant, 'status': status, 'ok': True})
    print(variant, 'PASS')
(output / 'results.json').write_text(json.dumps(results, indent=2), encoding='utf-8')
