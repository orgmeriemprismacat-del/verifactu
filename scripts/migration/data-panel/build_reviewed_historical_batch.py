#!/usr/bin/env python3
"""Build a private 309-document adapter release from the immutable C51 material.

The expired LAB permit is used ONLY to identify the 65 excluded documents.
It is not packaged, renewed, activated, or accepted as permission for DEV.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import zipfile

ASSET_SHA = '25374b46ac38681c72cb46133b803b9a27592534dc376c29142a0748a7023115'
DEFERRED_SOURCE_SHA = '4aca9a8d5a565a03dc9691206aad6c7581284d4b725c70196bf72018b6eccc3f'


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(c51, launcher, output):
    root = output / 'c51-factures-309'
    if root.exists():
        raise RuntimeError('A new release directory is required')
    assets = c51 / 'assets'
    manifest_path = assets / 'asset-manifest_PRIVATE.json'
    if digest(manifest_path) != ASSET_SHA:
        raise RuntimeError('Immutable reviewed asset manifest changed')
    asset_manifest = json.loads(manifest_path.read_text())
    files = {x['path']: x for x in asset_manifest['files']}
    if len(files) != 800 or len(asset_manifest['material_cases']) != 374:
        raise RuntimeError('Reviewed 800 assets / 374 cases required')
    excluded_path = c51 / 'evidence/native335/bound65/permit.json'
    if digest(excluded_path) != DEFERRED_SOURCE_SHA:
        raise RuntimeError('Historical exclusion evidence changed')
    excluded = {x['legacy_id']: x for x in json.loads(excluded_path.read_text())['invoices']}
    if len(excluded) != 65:
        raise RuntimeError('Exact 65 exclusions required')
    source_manifest = json.loads((c51 / 'manifests/final-source-manifest_PRIVATE.json').read_text())
    source_files = {x['path']: x for x in source_manifest['files']}
    root.mkdir(parents=True)
    runtime_files = sorted((c51 / 'source/sif/src').rglob('*'))
    runtime_files += sorted((c51 / 'source/sif/database/migrations').glob('*.sql'))
    copied_sources = 0
    for source in runtime_files:
        if not source.is_file():
            continue
        relative = str(source.relative_to(c51 / 'source'))
        if source.is_symlink() or relative not in source_files or digest(source) != source_files[relative]['sha256']:
            raise RuntimeError('Canonical source changed: ' + relative)
        dest = root / 'runtime' / source.relative_to(c51 / 'source/sif')
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(source, dest)
        copied_sources += 1
    if copied_sources != 347:
        raise RuntimeError('Reviewed 198 source files + 149 migrations required')
    profile = {'format': 'PRISMA_UC011_REVIEWED309_PROFILE_V1', 'schema': 'sif_dev',
               'server_uuid': '3d870c36-e324-11e4-9158-002590e1d9aa',
               'asset_manifest_sha256': ASSET_SHA,
               'deferred_coexistence_ids': sorted(excluded), 'cases': []}
    data = root / 'data'
    data.mkdir()
    counts = {'selected_A': 0, 'selected_R': 0, 'deferred_A': 0, 'deferred_R': 0}
    for case in asset_manifest['material_cases']:
        source_id = case['legacy_source_id']
        parts = {}
        for role in ['input', 'payload']:
            relative = case[role]
            if relative not in files or Path(relative).is_absolute() or '..' in Path(relative).parts:
                raise RuntimeError('Invalid private asset path')
            source = assets / relative
            if digest(source) != files[relative]['sha256']:
                raise RuntimeError('Original private input changed')
            parts[role] = json.loads(source.read_text())
            shutil.copyfile(source, data / f'{source_id}-{role}.json')
        payload = parts['payload']
        if payload['legacy_id'] != source_id:
            raise RuntimeError('Source identity changed')
        if source_id in excluded:
            for field in ['legacy_id', 'num_visible', 'idempotency_key']:
                if payload[field] != excluded[source_id][field]:
                    raise RuntimeError('Deferred material identity changed')
        counts[('deferred_' if source_id in excluded else 'selected_') + payload['series']] += 1
        profile['cases'].append({'legacy_id': source_id, 'material_sha256': case['material_sha256']})
    if counts != {'selected_A': 17, 'selected_R': 292, 'deferred_A': 64, 'deferred_R': 1}:
        raise RuntimeError('Reviewed partition changed')
    finite = assets / asset_manifest['roles']['finite8']
    if digest(finite) != 'ec52ff1a99f8df33b1809b42dc8869bb95252b467f74fa313d96fce2a13fd190':
        raise RuntimeError('Immutable archive8 capability changed')
    shutil.copyfile(finite, root / 'finite8.json')
    (root / 'profile.json').write_text(json.dumps(profile, indent=2) + '\n')
    (root / 'README.txt').write_text('''CARREGA CANONICA DE 309 FACTURES HISTORIQUES — DEV

17 factures A i292 rectificatives R del conjunt revisat de374.
Els65 documents de coexistencia queden expressament pendents del seu circuit.
Es conserven les decisions i el permis immutable dels8 documents abans de pagar.

Puja la carpeta c51-factures-309 sencera, per FTP, a /htdocs/scripts/.
Executa UNA VEGADA amb PHP CLI8.4, sense arguments:
  /htdocs/scripts/c51-factures-309/importa-factures.php
Resultat privat, actualitzat despres de cada document:
  /htdocs/scripts/c51-factures-309/resultat-factures.php

El mode normal aplica la carrega a traves del servei UC011 existent.
Reutilitza /htdocs/config/sif.php. No afegeix un compte ni conte credencials.
Pot trigar: comprova cada factura i desa el progres. No engegar dues execucions.
No executar alhora que el front estructural SIF. No utilitzar el navegador.
El paquet conte dades personals: mantenir-lo fora de public i de Git.

DEPENDENCIA ENCARA NO ACREDITADA
Cal que la migracio 2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql
estigui registrada canonicament i que el preflight doni APPLIED, sense errors.
Les63977 identitats carregades ja estan acreditades, pero aquell lot no va
escriure al ledger. Si falta el registre, aquest executable retorna
BATCH_CANONICAL_IDENTITY_REGISTRATION_OR_READINESS_PENDING abans d'importar.
No modifica estructura, guards, triggers o ledger per evitar el bloqueig.

EXIT I REPRESA
BATCH309_COMPLETE significa309 documents importats o reutilitzats pel mateix
material. new_invoices_committed distingeix insercions de replays.
Cada document te la transaccio canonica. Si falla un, s'atura: els anteriors
confirmats es conserven i el rebut indica el punt exacte. Una fallada durant
COMMIT pot ser ambigua; aportar el rebut abans de repetir. La idempotencia
canonica verifica el mateix material i UUID quan es revisa una represa.
No esborra ni sobreescriu factures existents per fer coincidir el lot.

LIMITS
No crea cobraments ni saldos, no incrementa numeracio fiscal, no envia AEAT.
No activa el hold dels65, no fa projeccio WEB, no importa originals PDF/XML.
Completar aquest lot no equival a completar la migracio global.

PROVES
PHP8.4.27:374 materials,293 evidencies R i8 permisos finits verificats.
165 proves canoniques de nombres, imports, idempotencia, absencia de cobraments
inventats i readiness superades sense MySQL real.
L'adaptador encara no s'ha executat al hosting. --self-test no obre PDO.
''', encoding='utf-8')
    package_manifest = {'format': 'PRISMA_UC011_REVIEWED309_PACKAGE_V1',
                        'canonical_source_commit': '1ab5b6493a00a7bcecf24f4ee03998f1e399c534',
                        'files': {str(p.relative_to(root)): digest(p) for p in sorted(root.rglob('*')) if p.is_file()}}
    (root / 'manifest.json').write_text(json.dumps(package_manifest, indent=2) + '\n')
    entry = launcher.read_text()
    if entry.count('__UC011_BATCH_MANIFEST_SHA256__') != 1:
        raise RuntimeError('Exactly one release digest placeholder required')
    (root / 'importa-factures.php').write_text(entry.replace('__UC011_BATCH_MANIFEST_SHA256__', digest(root / 'manifest.json')))
    archive = output / 'SIF-FACTURES-309-VIA-CANONICA-2026-11-07.zip'
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for p in sorted(root.rglob('*')):
            if p.is_file():
                z.write(p, p.relative_to(output))
    with zipfile.ZipFile(archive) as z:
        if z.testzip() is not None:
            raise RuntimeError('ZIP checksum failed')
        count = len(z.namelist())
    return {'path': str(archive.resolve()), 'sha256': digest(archive), 'bytes': archive.stat().st_size,
            'files': count, 'selected': 309, 'deferred': 65, 'canonical_sources': copied_sources}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--c51', type=Path, required=True)
    parser.add_argument('--launcher', type=Path, required=True)
    parser.add_argument('--output', type=Path, required=True)
    args = parser.parse_args()
    print(json.dumps(build(args.c51, args.launcher, args.output), indent=2))
