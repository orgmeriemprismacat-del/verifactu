# UC-010 — revisió de completitud del desenvolupament de la candidata (2026-10-30)

## Afirmació i límit

**IMPLEMENTACIÓ DE CODI REVISADA EN CANDIDATA #873**; **NO equival encara a DESENVOLUPAMENT ACABAT A MAIN**, segons DEC-GOV-UC-DEV-2026-10-16-01. Aquest document identifica el subrecorregut revisat i les verificacions reals; no declara cap SQL aplicat, canvi fiscal, activació, merge ni desplegament.

- Repositori: `orgmeriemprismacat-del/verifactu`.
- Main de contrast: `bb95be488c51ab96be01252af434f083fad696b6`.
- PR de la UC-010: https://github.com/orgmeriemprismacat-del/verifactu/pull/873, head de l'auditoria `7d86999a2cf0faea8aeb341d9552172201fcf098`.
- Migració propietària: https://github.com/orgmeriemprismacat-del/verifactu/pull/1410, HEAD `76061595d66387fed6041427ac7b5bb67ebd7620`.
- Compare: `55` commits sobre main; `0` pendents de sincronitzar; `31` fitxers canviats. **Cap SQL del SIF ni MigrationRunner modificats a #873**.
- Els canvis de #873 i #1410 no presenten solapaments de fitxer al contrast efectuat.

## Contracte executable revisat per recorregut

| Pas | Entrada i frontera | Implementació reutilitzada | Estat codi |
|---|---|---|---|
| Lançament | Intranet canònica → HMAC POST amb anti-replay | `intranet/SifPanelLaunchToken.php`, `intranet/ajax/sif/sifPanelLaunch.php`, `PanelLaunchAuthenticator`, `VersionPanelSession` | Integració existent, hardening panell en PR |
| Identitat i permisos | Sessió dedicada, CSRF, roles de lectura/gestió | `sif/public/sif/versions/index.php`, `actions.php`, `SifVersionService` | Revisat |
| Runtime observat | Git revision, manifest/bytes, configuració, esquema/ledgers | `RuntimeVersionInspector`, `ReleaseManifestVerifier`, `MigrationRunner::inspect` | Revisat, sense executar DDL |
| Candidata | `register_current` crea DRAFT només si les proves són completes | `SifVersionService`, `SifVersionRepository` | ACK SQL, idempotència, revalidació abans/després del journal |
| Declaració | document privat aprovat i hash SHA-256 | `SifDeclarationRepository`, `Uc010EvidenceSnapshotGuard` | ACK/readback, comparació de ruta/bytes/hash abans/després |
| Preflight | DRAFT, manifest, esquema, backup, maker-checker, pointer coherent | `SifVersionService::buildPreflight` | Fail-closed i resposta vinculada a UUID/backup en panell |
| Activació | registre de runtime ja desplegat, mai desplegament implícit | `SifVersionRepository::activate`, `SifVersionActivationRepository`, `TransactionRunner` | Singleton, journal immutable, readback exacte i rollback per error |
| Backup | evidència admissible a mateix entorn i immutable durant l'activació | `BackupRestoreEvidenceRepository::findByUuid(..., true)` | Bloqueig SELECT FOR UPDATE i revalidació de snapshot abans del COMMIT |
| Traçabilitat | audit i operational event dins la mateixa transacció | `SifAuditEventRepository`, `OperationalEventRepository` | Reutilitzats, no segona implementació |
| Consulta i recuperació | selecció, reintents, ACK, errors i logout | `app.js`, `actions.php`, `VersionPanelSession` | Clau/payload congelats davant ACK incert; vista antiga descartada |
| Evidència postactivació | controls read-only sobre versió/activació/declaració/journal | `SifVersionEvidenceVerifier`, CLI existents | Reutilitzats; acceptació d'entorn separada |

## Proves: declaracions estrictament ancorades

- **Evidència executada prèviament:** 38 proves natives PHP del repositori i 13 del guard, totes PASS sobre 15 Git blobs exactes de l'increment anterior. [Rebut 51](../../05-proves-i-evidencies/UC-010/2026-10-30-pdo-guard-51-casos-natius.json). **No s'atribueix aquest PASS automàticament al HEAD present.**
- **Panell:** 62 regressions V8 simulades PASS al seu SHA anterior, no `node --test` natiu. [Rebut del panell](../../05-proves-i-evidencies/UC-010/2026-10-29-panel-v8-62-casos.json).
- **Nous casos versionats en aquesta continuació, encara sense PASS natiu:** 3 proves SQLSTATE buit/indeterminat; 3 proves del `FOR UPDATE`/PDO backup; 2 proves de snapshot backup; 1 prova d'integració MySQL sobre dues connexions. Els runners de tests PHP reflectius inclouen **44 mètodes PDO** i **15 mètodes de snapshot**; no es presenta 59/59 com a resultat executat.
- **Workflow:** `.github/workflows/uc010-sif-checks.yml` ara observa els fitxers nous i té passos Node, PHP pur, PHP guard, PHP PDO i MySQL. Les execucions remotes observades fallen sense passos executats, incidència d'infraestructura #235; cap CI PASS certificada.

### Com executar el lot, sense tocar dades reals

```sh
php sif/tests/run-uc010-channel-pure.php
php sif/tests/run-uc010-evidence-snapshot-no-db.php
php sif/tests/run-uc010-persistence-ack-no-db.php
node --test sif/tests/uc010-version-panel-recovery.test.cjs
```

Per a MySQL8, només un entorn de proves explícitament aïllat `SIF_ENV=test` i BD local `sif_test*`, amb el lock de suite i el guard de destí del projecte:

```sh
php sif/tests/run-uc010-tests.php
```

El test nou `testBackupEvidenceRowLockPreventsConcurrentMutationUntilRelease()` prova el bloqueig del backup entre dues connexions a MySQL real. **No executat en aquest tall.** Altres E2E HTTP/host i rollback físic continuen pendents de QA.

## Dependència de migració i no-confusió d'estats

La PR #1410 ha qualificat les migracions SIF 1–37 **només al laboratori aïllat** al HEAD consultat; resten 51 passos i el38 requereix decisió separada sobre CHECK. Cap pas nou a #1410 no s'ha integrat, aplicat a DEV/PROD ni autoritzat per aquesta UC.

- **DOCUMENTAT:** sí, a la PR #873.
- **IMPLEMENTAT:** recorregut de governança i recuperació en candidata; resta integrar a main perquè sigui canònic.
- **PROVAT:** proves pures natives prèvies segons els SHA de cada rebut; proves noves de bloqueig i SQLSTATE no executades nativament en aquesta revisió.
- **VERIFICAT en entorn:** no.
- **DESPLEGAT:** no.
- **GO de merge:** no inferit de la petició de compleció; cal decisió d'integració i verificació dels gates vigents.
- **GO de migració/activació productiva:** NO, via independent.

La manca de prova d'entorn no es reclassifica com a defecte de desenvolupament; però la manca de fusió a main impedeix certificar una UC acabada en la línia canònica.
