#!/usr/bin/env python3
"""Build a small, immutable, read-only SIF prefix review source capsule.

This is not the complete private C51 delivery, a migration executor, or a
production deployment. Only explicit, tracked source paths from one Git commit
and one externally SHA-pinned private reviewed plan enter the archive.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import subprocess
import sys
import zipfile
from pathlib import Path

EXPECTED_BASELINE_SHA = 'c71011cdf859077aa965232a55d9999e8e6c08fd62cb87078dd1f1d7869a76f5'
EXPECTED_SIF_DUMP_SHA = '09ad0d97dfbe7ee9396a08a0eb82b5a1adf2743ec8973942dcbaddfca4ec43e9'
EXPECTED_BASELINE_MIGRATIONS = 58
EXPECTED_PENDING_MIGRATIONS = 91
EXPECTED_SOURCE_MIGRATIONS = 149
PREFIX = 'c51-review-sif-v5/'
SOURCE_AREAS = [
    'sif/src',
    'sif/database',
    'sif/scripts/apply-structure-migration-prefix.php',
    'scripts/migration/structure-2026-10-29/sif_dev/pending_baseline.json',
]

# Exact source bytes required by the canonical guards. A Windows text-mode
# checkout may keep the same Git paths yet silently convert LF to CRLF.
# Self-consistent staging manifest hashes do not override these pins.
PINNED_CATALOGUES = {
    'sif/src/Database/sif-baseline-check-contracts.json':
        '9edfd317f49d57bd01a5cf869fe9132848b19336f009d1e90edd01c6602ec722',
    'sif/src/Database/structure-remaining-prefix-contracts.json':
        '1f97daad6892bd6605058dd924fad28770e56a5f1b08ae0fa084f0449aed5c56',
    'sif/src/Database/structure-intermediate-prefix-contracts.json':
        '6d871bdb16bd889552b0a78c0ecb005337c1bf3672e87e18e37ba821a8b2707b',
    'sif/src/Database/structure-canonical-parent-contracts.json':
        '82a5766ebf70d2a689fbcac3bdbc3a431f1353223e5b1c345a20e96ea436bdac',
}


def sha256(raw: bytes) -> str:
    return hashlib.sha256(raw).hexdigest()


def run_git(repo: Path, *args: str) -> bytes:
    result = subprocess.run(['git', '-C', str(repo), *args], capture_output=True, check=True)
    return result.stdout


def verify_plan(raw: bytes, sql_sources: dict[str, bytes]) -> None:
    if len(raw) > 4 * 1024 * 1024 or raw.startswith(b'\xef\xbb\xbf'):
        raise ValueError('Private reviewed plan size/encoding invalid')
    plan = json.loads(raw)
    if (plan.get('release') != '4bd-2026-10-29'
        or plan.get('source_sif_sha256') != EXPECTED_SIF_DUMP_SHA
        or plan.get('source_applied_count') != EXPECTED_BASELINE_MIGRATIONS
        or plan.get('pending_migration_count') != EXPECTED_PENDING_MIGRATIONS
        or plan.get('canonical_runner') != 'sif/src/Database/MigrationRunner.php'
        or plan.get('required_db') != 'sif_dev'
        or plan.get('application_allowed') is not False
        or plan.get('canonical_files_sha_verified') is not True
        or plan.get('review_profile') != 'current91-c43'
        or not isinstance(plan.get('files'), list) or len(plan['files']) != EXPECTED_PENDING_MIGRATIONS):
        raise ValueError('Private plan is not the reviewed 58+91 SIF source plan')
    names = []
    for step, row in enumerate(plan['files'], 1):
        name = row.get('migration_file')
        if (row.get('step') != step or not isinstance(name, str)
            or re.fullmatch(r'[A-Za-z0-9_-]+\.sql', name) is None
            or row.get('canonical_path') != f'sif/database/migrations/{name}'):
            raise ValueError('Invalid source plan step or SQL path')
        key = 'sif/database/migrations/' + name
        if key not in sql_sources or sha256(sql_sources[key]) != row.get('sha256'):
            raise ValueError(f'SQL source differs from reviewed private plan: {name}')
        names.append(name)
    if names != sorted(names) or len(set(names)) != EXPECTED_PENDING_MIGRATIONS:
        raise ValueError('Unsorted or duplicated source plan')


def build(repo: Path, private_plan: Path, expected_commit: str, expected_plan_sha: str,
          output: Path) -> dict:
    if not re.fullmatch(r'[a-f0-9]{40}', expected_commit):
        raise ValueError('Exact Git source commit SHA required')
    if not re.fullmatch(r'[a-f0-9]{64}', expected_plan_sha):
        raise ValueError('Exact private plan SHA-256 required')
    if not repo.is_dir() or not (repo / '.git').exists():
        raise ValueError('Explicit Git checkout required')
    if run_git(repo, 'rev-parse', 'HEAD').decode().strip() != expected_commit:
        raise ValueError('Git checkout commit differs from pinned source commit')
    if run_git(repo, 'status', '--porcelain', '--untracked-files=all', '--', *SOURCE_AREAS).strip():
        raise ValueError('Source checkout must have no modified or untracked input files')
    if not private_plan.is_file() or private_plan.is_symlink():
        raise ValueError('Private plan must be a regular file')
    if private_plan.resolve().is_relative_to(repo.resolve()):
        raise ValueError('Private reviewed plan must remain outside the checkout')
    if not output.parent.is_dir() or output.exists() or output.is_symlink():
        raise ValueError('Output archive path must be new in an existing directory')
    if str(output.resolve()).startswith(str(repo.resolve()) + os.sep):
        raise ValueError('Private output must be outside Git checkout')

    # ls-files enumerates the exact tracked sources; untracked dumps/secrets are excluded.
    tracked = run_git(repo, 'ls-files', '-z', '--', *SOURCE_AREAS).decode('utf-8').split('\0')
    tracked = sorted(path for path in tracked if path)
    sources: dict[str, bytes] = {}
    for path in tracked:
        relative = Path(path)
        if any(part in ('..', '.') for part in relative.parts) or relative.is_absolute():
            raise ValueError('Invalid tracked path')
        source = repo / relative
        if not source.is_file() or source.is_symlink():
            raise ValueError('Missing, symlinked or sparse-missing source: ' + path)
        if source.resolve().is_relative_to(repo.resolve()) is False:
            raise ValueError('Source escapes checkout')
        sources[path] = source.read_bytes()
    for catalogue, pinned_sha in PINNED_CATALOGUES.items():
        raw = sources.get(catalogue)
        if raw is None or sha256(raw) != pinned_sha:
            raise ValueError(
                'PINNED_C51_CATALOGUE_BYTES_CHANGED: ' + catalogue
                + ' (check Windows Git CRLF conversion; do not rewrite the digest)'
            )
    sql = {path: raw for path, raw in sources.items()
           if path.startswith('sif/database/migrations/') and path.endswith('.sql')}
    if len(sql) != EXPECTED_SOURCE_MIGRATIONS:
        raise ValueError('Canonical SIF 149-file inventory is incomplete')
    baseline_path = SOURCE_AREAS[-1]
    if sha256(sources.get(baseline_path, b'')) != EXPECTED_BASELINE_SHA:
        raise ValueError('Original 88-file baseline support source differs')
    required = [
        'sif/src/autoload.php', 'sif/src/Database/MigrationRunner.php',
        'sif/src/Database/SifUnregisteredDashboardSchemaGuard.php',
        'sif/src/Database/StructureDevTransitionAuthority.php',
        'sif/scripts/apply-structure-migration-prefix.php',
    ]
    if any(path not in sources for path in required):
        raise ValueError('Missing qualified runtime component in tracked sources')
    raw_plan = private_plan.read_bytes()
    if sha256(raw_plan) != expected_plan_sha:
        raise ValueError('Private reviewed plan SHA differs')
    verify_plan(raw_plan, sql)
    sources['sif_pending_plan.json'] = raw_plan

    manifest = {
        'format': 'PRISMA_C51_READONLY_SOURCE_STAGING_V2',
        'source_commit': expected_commit,
        'historical_qualified_c51_runtime_unchanged': False,
        'package_qualified': False,
        'application_allowed': False,
        'expected_schema': 'sif_dev',
        'source_plan_sha256': expected_plan_sha,
        'canonical_sql_file_count': EXPECTED_SOURCE_MIGRATIONS,
        'original_baseline_support_sha256': EXPECTED_BASELINE_SHA,
        'files': [{'path': path, 'sha256': sha256(raw)} for path, raw in sorted(sources.items())],
    }
    manifest_raw=(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n').encode('utf-8')
    sources['c51-review-manifest.json'] = manifest_raw
    sources['REVIEW_ONLY_NO_EXECUTE.txt'] = (
        'C51 issue #1604 — preview candidate, not the immutable qualified C51 runtime.\n'
        'Never deploy over active SIF, run --execute, or modify migration ledgers.\n'
    ).encode()
    # A single ZIP transfer prevents the FTP text-mode newline conversions already observed.
    flags = os.O_WRONLY | os.O_CREAT | os.O_EXCL
    descriptor = os.open(output, flags, 0o600)
    try:
        with os.fdopen(descriptor,'wb') as raw_out:
            with zipfile.ZipFile(raw_out,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as archive:
                for name, raw in sorted(sources.items()):
                    info = zipfile.ZipInfo(PREFIX + name, date_time=(2026, 11, 6, 0, 0, 0))
                    info.create_system = 3
                    info.external_attr = (0o100600 << 16)
                    info.compress_type = zipfile.ZIP_DEFLATED
                    archive.writestr(info, raw, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    except BaseException:
        output.unlink(missing_ok=True)
        raise
    return {'status': 'READONLY_SOURCE_STAGING_CREATED_NOT_QUALIFIED',
            'archive_sha256': sha256(output.read_bytes()),
            'source_commit': expected_commit,
            'source_files': len(sources) - 2,
            'migration_sql_files': len(sql),
            'application_allowed': False}


def main() -> int:
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--checkout',type=Path,required=True)
    parser.add_argument('--reviewed-plan',type=Path,required=True)
    parser.add_argument('--expected-plan-sha256',required=True)
    parser.add_argument('--expected-source-commit',required=True)
    parser.add_argument('--out-private-zip',type=Path,required=True)
    args=parser.parse_args()
    try:
        result=build(args.checkout.resolve(),args.reviewed_plan.resolve(),args.expected_source_commit,
                     args.expected_plan_sha256,args.out_private_zip.resolve())
        print(json.dumps(result,sort_keys=True))
        return 0
    except (OSError,ValueError,subprocess.CalledProcessError,KeyError) as error:
        print('NO-GO: '+str(error),file=sys.stderr)
        return 2

if __name__=='__main__':
    raise SystemExit(main())
