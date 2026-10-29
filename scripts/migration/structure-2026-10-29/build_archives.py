#!/usr/bin/env python3
"""Build four reproducible structure-only releases outside the checkout.

Only explicit code/DDL dependencies are copied; no dump, data delta, seed CLI,
credential, migration ledger mutation or original/ subtree is admitted.
"""
from __future__ import annotations
import argparse
import hashlib
import io
import json
from pathlib import Path
import zipfile

HERE = Path(__file__).resolve().parent
REPO = HERE.parents[2]
OLD = 'scripts/migration/4bd-2026-10-29/'
NEW = 'scripts/migration/structure-2026-10-29/'
DOMAINS = ('web_dev', 'gestio_dev', 'intra_dev', 'sif_dev')


def sha(data):
    return hashlib.sha256(data).hexdigest()


def selected(domain):
    if domain not in DOMAINS:
        raise ValueError('UNKNOWN_DOMAIN')
    paths = {NEW + 'README.md', NEW + 'verify_release.py',
             OLD + '01_schema_catalog_readonly.sql',
             'documentacio/05-proves-i-evidencies/migracions-4bd-2026-10-29/estructura-per-bd.json',
             'documentacio/05-bases-de-dades/MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29.md',
             '00-control/01-governanca/EXEC-MIGRACIO-ESTRUCTURA-PER-BD-2026-10-29-05.md'}
    for p in (HERE / domain).rglob('*'):
        if p.is_file() and '__pycache__' not in p.parts:
            # Exporters audit the full checkout, including consumer code. They
            # remain versioned there; releases contain only runtime dependencies.
            if p.suffix == '.py' and p.name != 'preflight.py':
                continue
            if p.suffix not in ('.sql', '.json', '.md', '.py'):
                raise ValueError('UNEXPECTED_PACKAGE_FILE')
            paths.add(p.relative_to(REPO).as_posix())
    if domain in ('web_dev', 'gestio_dev', 'intra_dev'):
        paths |= {OLD + x for x in ('additive_schema_runner.py', 'requirements.txt')}
    if domain in ('web_dev', 'intra_dev'):
        short = {'web_dev': 'web', 'intra_dev': 'intra'}[domain]
        contract = OLD + short + '_schema_contract.json'
        paths.add(contract)
        for op in json.loads((REPO / contract).read_text())['operations']:
            source = op['source']
            if sha((REPO / source).read_bytes()) != op['source_sha256']:
                raise ValueError('CANONICAL_SOURCE_CHANGED')
            paths.add(source)
    if domain == 'web_dev':
        paths |= {OLD + 'prepare_idpag_sequence_schema.py', OLD + 'idpag_allocator_contract.py',
                  'web/database/migrations/2026_10_29_idpag_sequence_missing_table.sql',
                  'web/database/migrations/2026_10_29_idpag_sequence_singleton_guard.sql'}
    if domain == 'gestio_dev':
        paths |= {OLD + x for x in ('prepare_gestio_estat_engine.py', 'private_io.py',
                                    'gestio_estat_engine_contract.json')}
        paths.add('gestio/database/migrations/2026_10_29_estat_transactional_engine.sql')
    files = {}
    for relative in sorted(paths):
        p = REPO / relative
        if p.is_symlink() or not p.is_file() or p.stat().st_size > 4_000_000:
            raise ValueError('UNSAFE_OR_MISSING_DEPENDENCY: ' + relative)
        if p.resolve() != p.absolute() or p.suffix not in ('.sql', '.py', '.json', '.md', '.txt'):
            raise ValueError('UNSAFE_DEPENDENCY_PATH')
        if relative.startswith(('fitxers-bd/', 'original/', 'codi-drive/')):
            raise ValueError('PRIVATE_OR_UNREVIEWED_SOURCE_REFUSED')
        files[relative] = p.read_bytes()
    # The structure release must not acquire the data-backfill CLI via imports.
    if any('reconcile_idpag_highwater' in name for name in files):
        raise ValueError('DATA_CLI_REFUSED')
    return files


def archive(domain):
    files = selected(domain)
    manifest = {
        'format': 'PRISMA_STRUCTURE_RELEASE_V1', 'domain': domain,
        'status': 'REVIEW_ONLY_CANONICAL_RUNNER_REQUIRED' if domain == 'sif_dev'
                  else 'GUARDED_RUNNER_REQUIRED',
        'hosting_applied': False, 'data_import_included': False,
        'files': [{'path': name, 'bytes': len(data), 'sha256': sha(data)}
                  for name, data in files.items()],
    }
    files['RELEASE_MANIFEST.json'] = (json.dumps(manifest, indent=2, ensure_ascii=False) + '\n').encode()
    out = io.BytesIO()
    with zipfile.ZipFile(out, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name, data in sorted(files.items()):
            info = zipfile.ZipInfo(name, date_time=(2026, 10, 29, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            z.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    return out.getvalue(), manifest


def main():
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--output-dir', type=Path, required=True)
    args = p.parse_args()
    target = args.output_dir.resolve()
    if target == REPO or REPO in target.parents:
        raise SystemExit('OUTPUT_MUST_BE_OUTSIDE_REPOSITORY')
    target.mkdir(parents=True, exist_ok=True)
    built = {}
    # Fully validate every dependency before creating any release file.
    for domain in DOMAINS:
        data, manifest = archive(domain)
        built['estructura-' + domain + '-2026-10-29.zip'] = data
    for name in built:
        if (target / name).exists():
            raise SystemExit('OUTPUT_EXISTS: ' + name)
    for name, data in built.items():
        with (target / name).open('xb') as stream:
            stream.write(data)
    result = [{'name': name, 'bytes': len(data), 'sha256': sha(data)} for name, data in built.items()]
    print(json.dumps({'ok': True, 'archives': result}, ensure_ascii=False))


if __name__ == '__main__':
    main()
