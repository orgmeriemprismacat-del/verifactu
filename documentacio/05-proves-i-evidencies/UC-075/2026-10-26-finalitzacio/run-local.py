#!/usr/bin/env python3
"""Allowlisted UC075 composition tests. No application DB, migration or global gate.

Use a PHP with PDO SQLite and DOM for --php; --php-http selects a cURL-enabled
PHP for local fixture servers. The default installed PHP can serve both roles. Browser tests require Playwright and Chromium.
"""
import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[3]


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--php', default='php')
    parser.add_argument('--php-http', default=None)
    parser.add_argument('--output', required=True)
    args = parser.parse_args()
    out = Path(args.output).resolve()
    out.mkdir(parents=True, exist_ok=True)
    paths = json.loads((HERE / 'runner-list.json').read_text())
    assert len(paths) == len(set(paths))
    for path in paths:
        assert path.startswith(('sif/tests/', 'intranet/tests/')) and '..' not in Path(path).parts
        assert 'mysql' not in path.lower() and 'run-all' not in path
    env = dict(os.environ, PHP_BINARY=args.php_http or args.php)

    def run(path):
        if path.endswith('.php'):
            command = [args.php]
            if path == 'intranet/tests/test-uc076-identity-environments.php':
                command.append('-n')
            command.append(path)
            scope = 'PHP services with synthetic PDO/SQLite/session/transport fixtures'
        elif path.endswith('.cjs'):
            command = ['node', path]
            scope = 'Node DOM/fetch or Chromium with intercepted synthetic HTTP'
        else:
            command = [sys.executable, path]
            scope = 'loopback HTTP with synthetic identity/upstream; no application data'
        try:
            result = subprocess.run(command, cwd=ROOT, env=env, capture_output=True,
                                    text=True, timeout=180)
            code, output = result.returncode, result.stdout + result.stderr
        except (OSError, subprocess.TimeoutExpired) as error:
            code, output = 2, str(error)
        log = Path(path).stem + '.log'
        (out / log).write_text(output)
        row = dict(runner=path, command=command, exit_code=code,
                   status='PASS' if code == 0 else 'FAIL', scope=scope,
                   log=log, source_sha256=hashlib.sha256((ROOT / path).read_bytes()).hexdigest())
        print(row['status'], path, flush=True)
        if code:
            print(output[-2000:], flush=True)
        return row

    # Keep browser and HTTP fixtures sequential; pure PHP runners are independent.
    pure = [path for path in paths if path.endswith('.php')]
    with ThreadPoolExecutor(max_workers=3) as pool:
        results = list(pool.map(run, pure))
    results += [run(path) for path in paths if path not in pure]
    code_sha = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
    report = dict(code_sha=code_sha, main_reviewed='46da43261aa29de0360ac4d99bf7830c6a7c5e6a',
                  prior_candidate='5df0d1d717221fb590f512f966e80c61974376b6',
                  kind='LOCAL_SYNTHETIC_COMPOSITION', runners=results,
                  pass_count=sum(row['exit_code'] == 0 for row in results),
                  fail_count=sum(row['exit_code'] != 0 for row in results),
                  real_mysql=False, migrations_applied=False, deployed=False,
                  deferred=['global gate #1309', 'MySQL locks/concurrency/durability/migrations',
                            'real hosting/login/RBAC and cross-host HMAC/TLS',
                            'AEAT TEST/certificate/PDF/QR/SMTP/environment E2E'])
    (out / 'results.json').write_text(json.dumps(report, indent=2) + '\n')
    print(json.dumps({key: report[key] for key in ['code_sha', 'pass_count', 'fail_count']}))
    return int(report['fail_count'] != 0)


if __name__ == '__main__':
    raise SystemExit(main())
