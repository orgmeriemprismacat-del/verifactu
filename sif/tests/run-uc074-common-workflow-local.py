#!/usr/bin/env python3
"""Reproduce the UC-074 local boundary suites. Never opens a real DB or applies SQL."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import subprocess

ROOT = Path(__file__).resolve().parents[2]
PHP_TESTS = [
    'sif/tests/run-uc074-scope-unit.php',
    'sif/tests/run-uc074-policy-version-no-db.php',
    'sif/tests/run-uc074-no-effect-no-db.php',
    'sif/tests/run-uc074-no-effect-source-evidence-no-db.php',
    'sif/tests/run-uc074-typed-reader-no-db.php',
    'sif/tests/run-uc074-case-workflow-no-db.php',
    'sif/tests/run-uc074-case-source-no-db.php',
    'sif/tests/run-uc074-case-executor-no-db.php',
    'sif/tests/run-uc074-approval-snapshot-no-db.php',
    'sif/tests/run-uc005-source-guard-pure.php',
    'intranet/tests/test-invoice-fiscal-case-consumer.php',
] + ['intranet/tests/test-invoice-treatment-' + name + '.php'
     for name in ['review', 'context', 'family', 'documents', 'status']]
BROWSER_TESTS = ['intranet/tests/' + name + '.test.cjs' for name in [
    'invoice-fiscal-case', 'invoice-treatment-review', 'invoice-treatment-documents', 'invoice-treatment-status']]
HTTP_TESTS = ['intranet/tests/test-invoice-fiscal-case-http.py',
              'intranet/tests/test-invoice-treatment-review-http.py']


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default=os.environ.get('PHP_BINARY', 'php'))
    parser.add_argument('--output', required=True, help='Log path; companion JSON contains exit statuses')
    args = parser.parse_args()
    env = dict(os.environ, PHP_BINARY=args.php)

    def run(item):
        label, cmd = item
        try:
            result = subprocess.run(cmd, cwd=ROOT, env=env, text=True,
                                    stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=180)
            return dict(suite=label, command=cmd, status='PASS' if result.returncode == 0 else 'FAIL',
                        exit_code=result.returncode, output=result.stdout)
        except (OSError, subprocess.TimeoutExpired) as error:
            return dict(suite=label, command=cmd, status='FAIL', exit_code=None, output=str(error))

    with ThreadPoolExecutor(max_workers=4) as pool:
        results = list(pool.map(run, [(test, [args.php, test]) for test in PHP_TESTS]))
    # Real Chromium and HTTP composition, still synthetic identity/data/transport.
    for test in BROWSER_TESTS:
        results.append(run((test, ['node', test])))
    for test in HTTP_TESTS:
        results.append(run((test, ['python3', test])))
    out = Path(args.output)
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text('\n'.join('SUITE ' + r['suite'] + '\nSTATUS ' + r['status'] + '\n' + r['output'] for r in results))
    summary = dict(schema_version=1, kind='LOCAL_SYNTHETIC_BOUNDARY_TESTS',
                   real_mysql=False, migrations_applied=False, deployed=False,
                   tests=[{k: v for k, v in r.items() if k != 'output'} for r in results],
                   deferred=['MySQL durability/advisory locks and concurrent processes',
                             'real PrisMa session/roles/HMAC with PAY-DEV',
                             'hosting/PDF/AEAT delivery', 'external business producer integrations'])
    out.with_suffix('.json').write_text(json.dumps(summary, indent=2) + '\n')
    for r in results:
        print(r['status'], r['suite'])
        if r['status'] == 'FAIL': print(r['output'][-3000:])
    print('Local suites:', sum(r['status'] == 'PASS' for r in results), 'PASS /',
          sum(r['status'] == 'FAIL' for r in results), 'FAIL')
    print('NO EXECUTAT/AJORNAT: MySQL and operational hosting checks; no flags or migrations applied.')
    return int(any(r['status'] != 'PASS' for r in results))


if __name__ == '__main__':
    raise SystemExit(main())
