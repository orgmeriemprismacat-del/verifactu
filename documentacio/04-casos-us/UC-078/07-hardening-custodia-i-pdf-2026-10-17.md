# UC-078 — Enduriment de custòdia, PDF i recuperació (17/10/2026)

**Referència de main revisada:** `eedccad53b4b5a67bbdd7dc786590c71ec746fcd` (el main pot avançar entre comprovacions). **Implementació candidata única:** [PR #928](https://github.com/orgmeriemprismacat-del/verifactu/pull/928), DRAFT i sense merge. Continua les auditories 01–06, sense substituir l'històric ni revalidar en bloc la fitxa legacy.

## Contracte autoritzat i recorregut

- **DEC-UC078-FORMATS-2026-10-16-01** (només a la PR, no a main): document de destinatari = **PDF amb QR incorporat**. XML = registres per transportar a AEAT; no inclou XML de factura ni PNG QR independent.
- **DEC-DOC-PDF**: `InvoiceService::withPdfJob` incorpora el job PDF idempotent dins de la transacció de factura; un error posterior no reemet factura.
- **DEC-DOC-RETRY**: `FiscalDocumentJobProcessor` cerca i reutilitza els bytes exactes ja publicats, sense re-render ni reemplaçament. `RETRY/ERROR` i incidències es mantenen, i el crash #696 segueix ajornat.
- **DEC-DOC**: no es pot acreditar el QR per haver generat un PNG; cal verificació òptica independent dels bytes del PDF final custodiat, en un altre control abans de VERIFICAT.
- L'entrada `sif/scripts/run-document-worker.php` comprova `SIF_DOCUMENT_ROOT` abans de SQL; el renderer consumeix `InvoiceDocumentSnapshotRepository::loadFrozen` (hash/ALTA) i genera PDF amb emisor, receptor immutable UC087, línies, impostos i QR. Custòdia privada amb hard link + hash; registre READY/COMPLETED en transacció.
- La descàrrega passa per HMAC, autorització per objecte, `InvoiceDocumentAccessService` i `PrivateDocumentStore`; els deltes de zero bytes, metadades i IDs estan a #876/#921/#923, **no copiats** aquí.
- `NotificationMailComposer::readyInvoicePdf` és consumidor separat: només prepara l'adjunt si hi ha PDF READY físic i amb hash coherent. No es modifica aquest compositor ni es duplica el worker SMTP.

## Defectes de codi resolts en aquesta continuació

### UC078-FS-REUSE-02: lectura feble durant reús d'una clau custodiada
`PrivateDocumentWriter::existingResult` feia `file_get_contents($target)` sense repetir el control d'ancestres, target symlink i estabilitat de dues lectures ja emprat a recuperació. Un canvi del target després del primer `is_link` podia aconseguir reús d'una alias amb bytes coincidents. Ara **sempre** delega a `readVerifiedIfExists` i comprova hash/mida esperats; 403 si l'alias és symlink, 409 si hi ha divergència, 503 si l'original desapareix. Regressió `testCollisionReuseRejectsMatchingSymlinkAlias` a `PrivateDocumentWriterTest`, seleccionada pel runner de custòdia ja existent.

### UC078-PDF-EOF-02: %%EOF anterior amb bytes incomplets al final
`VerifactuFiscalPdfRenderer` i `FiscalDocumentJobProcessor::verifiedRecoveredBytes` només comprovaven la presència de `%%EOF`, fins i tot si hi havia dades posteriors incompletes. Ara el marcador final ha de ser l'últim contingut no blanc (regex `/%%EOF[ 	
]*z/`); es conserva la capçalera `%PDF-` i hash. És **reconeixement estructural mínim**, no parser PDF ni comprovació QR visual. Cas negatiu incorporat al runner PDF→custòdia i nou `run-uc078-pdf-recovery-envelope-no-db.php` amb 6 casos de recuperació.

### UC078-FS-ROOT-03: arrel ancestre del DocumentRoot HTTP
La comprovació física ja prohibia root públic exacte o dins de `public/`. Però acceptava la carpeta mare de `public/` (p. ex. tot PAY), que no és una ubicació exclusivament privada per a documents. Ara `PrivateDocumentWriter` rebutja també que la seva arrel contingui el DocumentRoot físic, i preserva els germans vàlids `private/documents` i `public-backup/documents`. Regressió afegida al runner `run-uc078-worker-root-boundary-pure.php`.

## Procedència i propietat

| Codi | Classificació |
| --- | --- |
| `InvoiceService`, jobs, snapshot, model/fiscal, cua/retries general | JA CONSOLIDAT a main; preservat |
| `sif/src/Service/PrivateDocumentWriter.php` | ADAPTAT a #928, guard pre-mkdir i root, reús verificat |
| `sif/scripts/run-document-worker.php` | ADAPTAT a #928, root privat abans de SQL |
| `sif/src/Service/VerifactuFiscalPdfRenderer.php` | ADAPTAT a #928 (PDF/QR i validació receptor UC087 conservada) |
| `sif/src/Service/FiscalDocumentJobProcessor.php` | ADAPTAT a #928, només reconeixement final PDF en recuperació |
| `sif/tests/run-uc078-*.php`, workflow UC078 | REGRESSIONS a #928, incloses les proves concurrents UC087 |
| `PrivateDocumentStore / DocumentRepository / endpoint download` | PENDENT D'INTEGRACIÓ amb les propietàries #876 / #921 / #923; no modificats |
| `codi-drive` i `original` per generació legacy | SUBSTITUÏTS per a factures SIF noves; referència històrica preservada |

El manifest PAY consultat ja inclou worker, writer, renderer i processor; cap classe nova de runtime i cap edició competidora de manifest (#976/#967).

## Resultats separats i evidència

[JSON de fonts, execució i límits](../../05-proves-i-evidencies/UC-078/2026-10-17-private-custody-pdf-hardening.json)

- **PASS real en PHP 8.4.24 local sobre reproducció aïllada dels mètodes/predicats:** 6/6 casos de `verifiedRecoveredBytes` amb el cos de mètode del blob revisat; 5/5 del predicat de frontera entre arrels sobre directoris temporals. Sintaxi de les reproduccions locals: PASS. **No són execucions sobre tota la classe/autoload del repositori**.
- **Comprovacions estàtiques:** invariants dels blobs reconsultats, regressions presents, allowlist 4/4, workflow conserva els tests UC087 i afegeix recuperació PDF. No compten com a tests de PHP executats.
- **Evidència anterior separada (tall anterior):** `2026-10-17-offline-exact-php-results.json` registra 27 PASS de custòdia/worker als seus SHA d'aquell tall. No es reaprofiten com a PASS dels fitxers modificats avui.
- **GitHub Actions:** al commit `7e875c5950641f83fb19da15151b3076100272c6` els 13 checks marquen failure; job UC078 #117341355139 té `steps=[]`. CI **NO ACREDITADA**, cap prova PHP fallida confirmada.
- **NO EXECUTAT / reservat per TEST i desplegament:** set complet de runners del HEAD final, MySQL transaccions/leases i concurrència, HMAC/ACL/HTTP, PDF real/QR òptic del PDF custodiat, SMTP/AEAT, hosting, FTP, migracions/flags. Prova de crash #696 expressament AJORNADA a TEST exclusiva.

## Criteri de finalització del codi i estats separats

**Implementació pròpia de UC078:** codi candidat escrit i publicat a #928, inclosos els defectes reproduïbles d'aquest lot; no es declara integrat a main. **Dependències alienes #876/#921/#923:** correccions en PR obertes, no incloses en main per aquest fet. Només una integració coordinada i autoritzada permetrà afirmar «UC implementada en main». Els tests d'entorn es poden executar després de pujar el codi, però no es poden presentar com a PASS anticipats.

**Sense merge, rebase forçat, despliegament, FTP, DDL/migracions, dades operatives o activació de flags.**


## Compatibilitat estàtica dels fronts propietaris

Verificat a partir dels fitxers exactes següents, sense copiar-los ni modificar-los a #928:

| Front propietari | Blob consultat | Contracte |
| --- | --- | --- |
| #876 · `PrivateDocumentStore.php` | `e63dc9b99e47132b35905ef5a51bb93eb1bac6f5` | `readVerified(string $storedPath, string $expectedHash): string` compatible amb el consumidor de descàrrega |
| #921 · `DocumentRepository.php` | `adfc5aeb00cdbf411e92d5a3b4acccd6dad95928` | `registerDocument(PDO, uuid, type, path, contents, status)` conserva les crides READY del processor |
| #921 · `DocumentJobRepository.php` | `315c94c9b6dca04d276b0fba1eebb4ef790d7052` | `recoverStaleProcessing`, `claimNext` i `complete` mantenen els paràmetres necessaris |
| #923 · `DocumentDownloadId.php` | `cf176e66eaf32766dbe02c658b9734b73e9cdc2e` | `fromJson(mixed): int` abans de l'autorització/lectura |
| #923 · `api/documents/download.php` | `28ef88fc0ff648fad4cba81313bc8a8727fa869a` | el consumidor utilitza el parser estricte; no sobreescrit |

**PASS d'interfícies estàtiques, NO E2E conjunta.** Les PR estan obertes i no es dona per promocionat ni integrat cap blob. Les execucions MySQL/HTTP, l'estat del manifest i els SHA s'han de repetir després de la integració autoritzada.
