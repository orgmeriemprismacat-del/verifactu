#!/usr/bin/env python3
"""Build the four-file private supplement; never commit the live policy."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil


def build(policy_path, destination):
    source = Path(__file__).resolve().parent
    policy = json.loads(policy_path.read_text())
    decision = 'EXEC-MIGRACIO-SUPLEMENT-CONFLICTES-DEV-2026-11-06-02'
    if (policy.get('decision_id') != decision or len(policy.get('preserve', {})) != 34
            or len(policy.get('reintroduce', [])) != 2):
        raise ValueError('Reviewed private policy required')
    destination.mkdir(parents=True, exist_ok=True, mode=0o700)
    shutil.copyfile(source / 'reconcile_inserts.py', destination / 'reconcile_inserts.py')
    shutil.copyfile(policy_path, destination / 'reconcile-policy.json')
    release = {'format': 'PRISMA_LIVE_INSERT_RECONCILIATION_V1',
               'decision_id': decision,
               'files': {name: hashlib.sha256((destination / name).read_bytes()).hexdigest()
                         for name in ('reconcile_inserts.py', 'reconcile-policy.json')}}
    release_path = destination / 'reconcile-release.json'
    release_path.write_text(json.dumps(release, indent=2) + '\n')
    release_sha = hashlib.sha256(release_path.read_bytes()).hexdigest()
    template = (source / 'continua-dades.php.template').read_text()
    assert template.count('@@RELEASE_SHA256@@') == 1
    (destination / 'continua-dades.php').write_text(template.replace('@@RELEASE_SHA256@@', release_sha))
    for name in (*release['files'], 'reconcile-release.json', 'continua-dades.php'):
        (destination / name).chmod(0o600)
    return release_sha


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('private_policy', type=Path)
    parser.add_argument('destination', type=Path)
    args = parser.parse_args()
    print(build(args.private_policy, args.destination))
