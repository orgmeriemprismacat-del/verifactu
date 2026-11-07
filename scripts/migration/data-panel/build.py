#!/usr/bin/env python3
"""Build a private data supplement from the unchanged C51 prepared artifacts."""
import argparse
import ast
import hashlib
import json
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
TOOLS = HERE.parent / '4bd-2026-10-29'
sys.path.insert(0, str(TOOLS))
import source_authoritative_updates as authority
import snapshot_conflict_resolution as conflicts
import reconcile_administrative_invoice_history as admin
import verify_nonfiscal_batch_bundle as verifier


def sha(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def semantic(value):
    return hashlib.sha256(json.dumps(value, sort_keys=True, ensure_ascii=False,
                                     separators=(',', ':')).encode()).hexdigest()


def build(prepared, vendor, output):
    if output.exists() or REPO == output or REPO in output.parents:
        raise ValueError('NEW_PRIVATE_OUTPUT_OUTSIDE_REPO_REQUIRED')
    expected = {
        'batches/manifest.json': 'b94c2af44c38ed1e0e0a0ec9781ad5390144f7c51f903a901b3508df36b120ac',
        'authoritative_nonfiscal_updates/source_authoritative_updates.json': 'b72a9aeeeff9edb7e78f5a5741192d591cbb479425f6b00e97075ef0dc2e082e',
        'administrative_missing_copy/manifest.json': 'c037d1062e145e2f95b88dcfe418d11171b99d85775596955475b9efa8fcd467',
    }
    if any(sha(prepared / name) != value for name, value in expected.items()):
        raise ValueError('PINNED_C51_INPUTS_CHANGED')
    original_bundle = prepared / 'batches'
    verifier.verify(original_bundle)
    original_update = json.loads((prepared / 'authoritative_nonfiscal_updates/source_authoritative_updates.json').read_text())
    original_admin = json.loads((prepared / 'administrative_missing_copy/manifest.json').read_text())
    output.mkdir(mode=0o700, parents=True)
    for name in ('run.py', 'config-private.example.php', 'identitat-readonly.sql', 'LLEGEIX-ME.md'):
        shutil.copyfile(HERE / name, output / name)
    shutil.copytree(original_bundle, output / 'templates/batches',
        ignore=shutil.ignore_patterns('*execution_log.jsonl', '__pycache__'))
    shutil.copytree(vendor, output / 'vendor', ignore=shutil.ignore_patterns('__pycache__', '*.pyc'))
    # Recursively include only the existing local Python dependencies and pinned
    # contracts. No SIF schema, invoice issuer, new writer or private rows in Git.
    names = set(authority.implementation()) | set(conflicts._implementation()) | set(admin._copy_implementation())
    names |= {'verify_nonfiscal_batch_bundle.py', 'reconcile_administrative_invoice_history.py'}
    paths = {REPO / name if '/' in name else TOOLS / name for name in names
             if (REPO / name if '/' in name else TOOLS / name).is_file()}
    paths.add(admin.COPY_GOVERNANCE)
    pending = list(paths)
    while pending:
        path = pending.pop()
        if path.suffix != '.py':
            continue
        for node in ast.walk(ast.parse(path.read_text())):
            imports = [alias.name for alias in node.names] if isinstance(node, ast.Import) else \
                      [node.module] if isinstance(node, ast.ImportFrom) else []
            for name in imports:
                candidate = TOOLS / ((name or '').split('.')[0] + '.py')
                if candidate.is_file() and candidate not in paths:
                    paths.add(candidate)
                    pending.append(candidate)
    for path in paths:
        target = output / 'code' / path.relative_to(REPO)
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(path, target)
    manifest = {
        'format': 'PRISMA_DATA_PANEL_V1',
        'base_runtime_commit': '1ab5b6493a00a7bcecf24f4ee03998f1e399c534',
        'reviewed_branch_commit': '6509716110ed684706b9fb011da078973ea49111',
        'immutable_c51_modified': False,
        'qualified_on_hosting': False,
        'batch_manifest_sha256': sha(original_bundle / 'manifest.json'),
        'update_rows_semantic_sha256': semantic(original_update['rows']),
        'admin_payloads': {row['file']: row['sha256'] for row in original_admin['batches']},
        'files': {str(path.relative_to(output)): sha(path) for path in sorted(output.rglob('*')) if path.is_file()},
    }
    (output / 'package.json').write_text(json.dumps(manifest, indent=2, ensure_ascii=False) + '\n')
    php = (HERE / 'execute.php.in').read_text().replace('@@MANIFEST_SHA256@@', sha(output / 'package.json'))
    php = php.replace('@@RUNNER_SHA256@@', sha(output / 'run.py'))
    (output / 'executa-dades.php').write_text(php)
    diagnostic = (HERE / 'comprova-dades.php.in').read_text().replace('@@MANIFEST_SHA256@@', sha(output / 'package.json'))
    diagnostic = diagnostic.replace('@@RUNNER_SHA256@@', sha(output / 'run.py'))
    (output / 'comprova-dades.php').write_text(diagnostic)
    (output / '.htaccess').write_text('Require all denied\n')
    for path in [output, *output.rglob('*')]:
        path.chmod(0o700 if path.is_dir() else 0o600)
    print(json.dumps({'prepared': True, 'manifest_sha256': sha(output / 'package.json'),
                      'files': len(manifest['files']), 'database_writes': False}))


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--prepared', type=Path, required=True)
    parser.add_argument('--vendor', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    build(args.prepared.resolve(), args.vendor.resolve(), args.output.resolve())
