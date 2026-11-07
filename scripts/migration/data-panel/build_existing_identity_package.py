#!/usr/bin/env python3
"""Package the bounded data phase of MigrationRunner for private Comvive CLI.

No credentials, invoice payloads, fixture guards or standalone SQL executor.
The immutable migrations and recovery guard come from the recovered C51 source.
"""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import zipfile


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def build(source, runner_repo, profile_path, destination):
    target = destination / 'c51-dades-identitat'
    if target.exists():
        raise RuntimeError('Use a new output directory; existing packages are preserved')
    profile = json.loads(profile_path.read_text())
    if (profile.get('format') != 'PRISMA_UC011_EXISTING_IDENTITY_DATA_V1'
            or profile.get('schema') != 'sif_dev'
            or profile.get('source_count') != 63977
            or profile.get('source_sha256') != '765e6880b3b197ca8d9b244e909814760cb19b0e6a610f156059b0045f20f853'):
        raise RuntimeError('Reviewed existing-invoice profile required')
    sources = [
        'src/autoload.php',
        'src/Database/HistoricalInvoiceIdentityMigrationRecoveryGuard.php',
        'src/Database/DirectTriggerMetadataVisibility.php',
        'src/Database/MigrationReadOnlyPdo.php',
        'src/Service/HistoricalInvoiceLegacyCoveragePreflight.php',
        'src/Repository/CommercialOperationRepository.php',
        'src/Exception/SifException.php',
    ]
    migrations = sorted((source / 'sif/database/migrations').glob('*.sql'))
    if len(migrations) != 149:
        raise RuntimeError('The reviewed immutable 149-file inventory is required')
    identity = source / 'sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql'
    if sha(identity) != profile['migration_sha256']:
        raise RuntimeError('Immutable identity SQL changed')
    for path in sources:
        src = source / 'sif' / path
        dst = target / 'runtime' / path
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(src, dst)
    dst = target / 'runtime/src/Database/MigrationRunner.php'
    shutil.copyfile(runner_repo / 'sif/src/Database/MigrationRunner.php', dst)
    for src in migrations:
        dst = target / 'runtime/database/migrations' / src.name
        dst.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(src, dst)
    shutil.copyfile(profile_path, target / 'profile.json')
    (target / 'README.txt').write_text('''CARREGA DE DADES SIF DEV — IDENTITATS HISTORIQUES EXISTENTS

Aquest executable insereix les correspondencies legacy que falten a
historical_invoice_legacy_coverage, a partir de les factures ja presents.
Font revisada: 63.977 identitats. No son 63.977 factures noves.

1. Puja per FTP la carpeta c51-dades-identitat sencera a /htdocs/scripts/.
2. A Comvive, executa UNA VEGADA amb PHP CLI 8.4, sense arguments:
   /htdocs/scripts/c51-dades-identitat/carrega-identitats.php
3. Descarrega per FTP el resultat:
   /htdocs/scripts/c51-dades-identitat/resultat-identitats.php

L'execucio sense arguments APLICA la carrega si supera els controls.
Reutilitza /htdocs/config/sif.php; el paquet no conte credencials.
No s'executa per navegador i no s'ha de pujar dins de /htdocs/public/.
No executar simultaniament amb l'altre front estructural SIF.

Exit: APPLIED_DATA_ONLY, data_committed=true, claims_after=63977.
Si ja estan totes, retorna ALREADY_PRESENT i inserted_rows=0.
Una repeticio valida nomes completa les identitats absents; no sobreescriu.
Una discrepancia atura la carrega i deixa el motiu al resultat privat.
Un error de connexio durant COMMIT pot quedar ambigu: conservar el rebut.

REQUISIT CONCRET
La taula de desti ha de conservar el contracte canonic: InnoDB, columnes,
claus, FK, dos CHECKs actius i metadades de triggers visibles al compte.
Els dos CHECKs no consten a l'export rebut. Si encara falten al servidor,
la carrega s'aturara abans d'inserir. La seva correccio pertany al front
estructural existent; aquest paquet no executa DDL ni altera triggers.

ABAST
No crea factures, pagaments, saldos o registres AEAT. No canvia numeracio.
No escriu al ledger de migracions ni declara UC011 o tota la migracio acabats.
Les 374 factures noves de C51 continuen pel seu importador i predecessors.

VALIDACIO DISPONIBLE
PHP 8.4.27: 12 proves d'orquestracio amb PDO i guard simulats, superades.
Projeccio SQL sobre les 63.977 identitats reals, comprovada amb SQLite:
63.977 insercions i zero a la repeticio; no equival a certificar MySQL.
Prova MySQL 8.0.40 pendent: CI sense inici de feina i servidor local bloquejat
per permisos de socket. Encara no s'ha executat aquest lot al hosting.
''', encoding='utf-8')
    files = {str(p.relative_to(target)): sha(p)
             for p in sorted(target.rglob('*')) if p.is_file()}
    manifest = {'format': 'PRISMA_UC011_IDENTITY_DATA_PACKAGE_V1',
                'source_commit': '1ab5b6493a00a7bcecf24f4ee03998f1e399c534',
                'runner_commit': 'b867e455054ad97338daaaf28e9ba493b3979634',
                'migration_count': len(migrations), 'files': files}
    manifest_path = target / 'manifest.json'
    manifest_path.write_text(json.dumps(manifest, indent=2, ensure_ascii=False)+'\n')
    launcher = (runner_repo / 'scripts/migration/data-panel/load_existing_historical_identities.php').read_text()
    if launcher.count('__IDENTITY_DATA_MANIFEST_SHA256__') != 1:
        raise RuntimeError('Expected exactly one manifest placeholder')
    (target / 'carrega-identitats.php').write_text(launcher.replace('__IDENTITY_DATA_MANIFEST_SHA256__', sha(manifest_path)))
    archive = destination / 'SIF-DADES-IDENTITATS-63977-2026-11-07.zip'
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for p in sorted(target.rglob('*')):
            if p.is_file():
                z.write(p, p.relative_to(destination))
    with zipfile.ZipFile(archive) as z:
        if z.testzip() is not None:
            raise RuntimeError('ZIP integrity check failed')
        assert len(z.namelist()) == 161
    return {'path': str(archive.resolve()), 'sha256': sha(archive),
            'size_bytes': archive.stat().st_size, 'file_count': 161,
            'migration_count': len(migrations), 'source_count': profile['source_count']}


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--source', type=Path, required=True)
    parser.add_argument('--runner-repo', type=Path, required=True)
    parser.add_argument('--profile', type=Path, required=True)
    parser.add_argument('--destination', type=Path, required=True)
    args = parser.parse_args()
    print(json.dumps(build(args.source, args.runner_repo, args.profile, args.destination), indent=2))
