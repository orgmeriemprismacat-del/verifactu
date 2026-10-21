# UC-004 — Revalidació 21/10/2026: selecció WEB i errors PDO silenciosos

**Repositori:** `orgmeriemprismacat-del/verifactu`.
**Main revisat:** `bf492db536817dd200d075a8308df656cd75fb84`.
**PR propietària:** [#1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143), OPEN/DRAFT, sense merge/desplegament.
**Estat:** implementació acotada i comprovació PHP sense BD; **UC-004 global PARCIAL / NO-GO**. La fotografia del 18/10 continua com a històric, no com a estat actual de la branca.
**Governança:** `AGENTS.md`, registre i protocol de decisions; DEC-UC001-INSC-FACTREL-2026-10-18-01 i ampliació vigents a main; cap decisió funcional/fiscal nova. UC-069/#944 continua propietària de confirmació explícita, formulari, endpoints/gates 503 i recuperació post-COMMIT.

## Recorregut i correcció delimitada

La UI `intranet/alumnes-genera-factura-abans-pagar.php`, el proxy `intranet/ajax/alumnes/sifFacturaAbansPagar.php` i el POST fiscal `sif/public/api/factures/before-payment.php` continuen retornant **503 incondicional abans de dependències**. La ruta històrica `intranet/ajax/alumnes/generaFacturaElectronica_Factures.php` conserva el **410** que impedeix recuperar el writer llegat.

En el cos preparat, la selecció WEB `InvoiceBeforePaymentSelectionRepository::loadByIds` llegeix `inscripcions` JOIN `curs` amb IDs normalitzats i límit 200. Abans d'aquest canvi, amb PDO en mode silenciós:
- `PDO::prepare()=false` provocava error tècnic en intentar executar la sentència;
- `PDOStatement::execute()=false` no es comprovava;
- `fetchAll()=false` es podia classificar incorrectament com a **409** (inscripció desapareguda).

Ara els tres retorns falsos són **503 de lectura legacy no disponible**. Quan el SELECT funciona, les matrícules realment absents, files incompletes, IDs inconsistents i duplicats continuen donant **409**. Els valors correctes continuen en ordre canònic i cap error altera el fingerprint, crea una factura o permet saltar-se el claim. No es canvia el SELECT, ni hi ha SQL escrit, DDL, migració, secrets o flags.

A continuació, la preparació server-owned calcula imports exactes i receptor, el preview contrasta coverage i construeix el fingerprint; el confirm exigeix consentiment fiscal, rellegeix, comprova `hash_equals`, i delega l'emissió amb idempotència/coverage i registre d'acceptació dins la transacció SIF. La factura F1 `EMESA_ABANS_COBRAMENT=1` no porta `payment` inicial; el cobrament posterior ha de referir el **mateix UUID_FACTURA**, sense segona ALTA. La cua documental, el worker, PDF/QR i custòdia privada són dependències separades; una fallada post-COMMIT no autoritza reemissió. Status/download P06 romanen bloquejats 503, i no s'acredita un correu SMTP a partir de la mera existència d'events.

## Matriu de fitxers i procedència

| Destí | Tractament al lot |
|---|---|
| `sif/src/Repository/InvoiceBeforePaymentSelectionRepository.php` | **Adaptat** dins de #1143 sobre el selector ja consolidat; mateix JOIN, ordenació i validació estricta, ara errors PDO fail-closed. |
| `sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php` | **Adaptat en #1143**, sense canvis nous del 21/10: retorns falsos PDO/claim i ID del SOURCE_ID ja protegits. No és cobertura universal intercanal. |
| `sif/src/Service/InvoiceBeforePaymentServerPayloadAssembler.php` | **Adaptat en #1143**, quatre marcadors d'absència legacy exactes i cèntims exactes; no equival a absència de factura SIF. |
| `sif/tests/Unit/InvoiceBeforePaymentSelectionRepositoryPdoFailureTest.php` | **Nou**: sis mètodes per preparació/execució/fetch fallits, absència real, dades vàlides i duplicats. |
| `sif/tests/run-uc004-selection-pdo-no-db.php` | **Nou**: runner focalitzat sense DB; també descobert automàticament per `sif/tests/run-tests.php`. |
| `sif/tests/Unit/InvoiceBeforePaymentSelectionRepositoryIdTest.php` | **Ja disponible a #1143** i reexecutat sense modificacions per evitar regressió. |
| UI, SIF HTTP/503, client HMAC, fiscal confirmation | **Consolidació parcial a main / altres deltes a #944**, sense alteracions d'aquest lot. |
| P06 PDF/status/download | **Codi a main, inactiu**; integració efectiva, ACL, processament, recuperació i entorn pendents. |
| Tombstone original/drive | `original/` **substituït, immutable** (writer històric); `codi-drive/` **referència**, 410 adaptat ja a main. No restaurar ni copiar en bloc. |

## Proves executades en aquesta represa

Reproducció sobre **blobs de Git exactes** en un directori local parcial, amb autoloader, repositori, tests, `SifException` i `Assert` verificats amb `git hash-object`. PHP CLI **8.4.24**, sense connexió a MySQL, HTTP ni generació fiscal.

- `php sif/tests/run-uc004-selection-pdo-no-db.php`: **6/6 PASS**, exit 0.
- `php sif/tests/run-uc004-selection-id-no-db.php`: **4/4 PASS**, exit 0.
- `php -l` sobre el repositori, test PDO i runner: **3/3 PASS**.
- Evidència i hashes: [2026-10-21-selection-pdo-failclosed-no-db.json](../../05-proves-i-evidencies/UC-004/2026-10-21-selection-pdo-failclosed-no-db.json).
- Tests 18/18 (assembler), 4/4 (coverage IDs) i 7/7 (coverage PDO): **evidència anterior del 18/10**, no es comptabilitzen com a execució nova d'aquest HEAD malgrat no haver-ne canviat els blobs.

**NO EXECUTAT:** suite SIF/MySQL integral, consulta real `inscripcions/curs`, transaccions/dues connexions, HTTP HMAC i sessions, 409/503 per transport real, PDF/QR/storage i ACL, cobrament UC-002/003/014, AEAT/Redsys/SMTP, navegador, configuració DEV/TEST/PRE/PROD. **PDF crash AJORNAT expressament**; cap prova destructiva o desplegament.

## Dependències, decisió i següent validació

1. #944 UC-069: receptor fiscal V2, confirmació/consentiment, gates 503; resolució del cas COMMIT+timeout i dades legacy modificades recuperant el mateix UUID, no una segona ALTA. No fer implementació competidora.
2. Claims i propietat fiscal intercanal (UC-001/014/020 i altres), cobrament posterior UC-002/003, condicions de factura exempta E1, consulta i PDF P06: revalidació transversal tècnica/fiscal abans del GO.
3. Entorn controlat: esquemes `invoice_before_payment_coverage`, clau UNIQUE i backfill, `fact_rels`, dades legacy de WEB/INTRANET, permisos i secrets signats, locks, reintents i camps del document; verificar explícitament per SHA desplegat sense executar migracions per aquesta PR.
4. CI/Actions sense steps no valida codi; cal execució o evidència local del HEAD exactament versionat.

La implementació **pròpia de #1143** es limita a l'assembler, el selector i el repositori de coverage amb tests/evidències. El codi preparat no demostra acceptació E2E; no s'aixequen gates ni es fa merge, FTP, DDL ni activació.
