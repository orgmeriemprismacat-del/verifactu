#!/usr/bin/env python3
"""Build a private candidate with an explicitly PENDING external decision.

Does not create an APPROVED permit, alter immutable SQL, or connect to MySQL.
The generated apply entry refuses PENDING before reading DB configuration.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(source, candidate, profile_path, output):
    if output.exists():
        raise RuntimeError('Use a fresh private output directory')
    profile = json.loads(profile_path.read_text())
    if (profile.get('format') != 'PRISMA_UC011_IDENTITY_RECONCILIATION_V1'
            or profile.get('source_count') != 63977
            or profile.get('source_sha256') != '765e6880b3b197ca8d9b244e909814760cb19b0e6a610f156059b0045f20f853'
            or len(profile.get('ledger_before', [])) != 59):
        raise RuntimeError('Reviewed complete identity profile required')
    output.mkdir(parents=True)
    shutil.copytree(source / 'sif/src', output / 'runtime/src')
    shutil.copytree(source / 'sif/database/migrations', output / 'runtime/database/migrations')
    # Seed files are never executed, but preserve inventory for ledger validation.
    if (source / 'sif/database/seeds').is_dir():
        shutil.copytree(source / 'sif/database/seeds', output / 'runtime/database/seeds')
    for name in ['MigrationRunner.php', 'HistoricalInvoiceIdentityReconciliationGuard.php',
                 'Uc010GovernancePrefixRecoveryGuard.php']:
        shutil.copyfile(candidate / 'sif/src/Database' / name, output / 'runtime/src/Database' / name)
    actual = {p.name: digest(p) for p in sorted((output / 'runtime/database/migrations').glob('*.sql'))}
    if len(actual) != 149 or actual != profile['canonical_files_sha256']:
        raise RuntimeError('Immutable149 source inventory differs')
    # Stable canonical JSON; approval is external and separately bound to it.
    profile.pop('decision_status', None)
    profile_bytes = json.dumps(profile, ensure_ascii=False, separators=(',', ':')).encode()
    profile_sha = hashlib.sha256(profile_bytes).hexdigest()
    (output / 'profile.json').write_bytes(profile_bytes)
    (output / 'approval.json').write_text(json.dumps({
        'decision_id': 'DEC-MIGRACIO-UC011-IDENTITAT-RECONCILIACIO-FINITA-2026-11-07-01',
        'status': 'PENDING', 'profile_sha256': profile_sha,
        'scope': 'ONE_COMPLETE_IDENTITY_MIGRATION_WITH_PREFIX_COMPATIBILITY',
        'prefix_compatibility_included': False,
    }, indent=2)+'\n')
    manifest = {'format': 'PRISMA_UC011_IDENTITY_RECONCILIATION_PACKAGE_V1',
                'immutable_source_commit': '1ab5b6493a00a7bcecf24f4ee03998f1e399c534',
                'candidate_not_authorized': True,
                'files': {str(p.relative_to(output)): digest(p) for p in sorted(output.rglob('*'))
                          if p.is_file() and p.name != 'approval.json'}}
    (output / 'manifest.json').write_text(json.dumps(manifest, indent=2)+'\n')
    launcher = (candidate / 'scripts/migration/data-panel/reconcile_completed_historical_identity.php').read_text()
    for token in ['__RECONCILIATION_MANIFEST_SHA256__', '__RECONCILIATION_MODE__']:
        if launcher.count(token) != 1:
            raise RuntimeError('Launcher placeholder changed')
    launcher = launcher.replace('__RECONCILIATION_MANIFEST_SHA256__', digest(output / 'manifest.json'))
    for mode, filename in [('REVIEW', 'revisa-conciliacio.php'), ('APPLY', 'aplica-conciliacio.php')]:
        (output / filename).write_text(launcher.replace('__RECONCILIATION_MODE__', mode))
    return {'path': str(output.resolve()), 'profile_sha256': profile_sha,
            'files_verified': len(manifest['files']), 'approval': 'PENDING',
            'sql_executed': False, 'apply_authorized': False}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--candidate', type=Path, required=True)
    parser.add_argument('--profile', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    print(json.dumps(build(args.source, args.candidate, args.profile, args.output), indent=2))
