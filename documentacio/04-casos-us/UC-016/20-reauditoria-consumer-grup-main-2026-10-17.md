# UC-016 — Reconciliació del consumer GRUP amb el main efectiu (17/10/2026)

> **REVALIDACIÓ ADDICIONAL 17/10/2026:** `main@8f3fcab39b89dcd67d9331b82b5fee90eb886b8e` després d'integrar [#1032](https://github.com/orgmeriemprismacat-del/verifactu/pull/1032) conserva **sense canvis** els blobs de `NotificationMailComposer.php@c8ad90a5`, `PrivatePaymentNotificationWorker.php@a8010159` i `GroupPaymentNotificationService.php@56b71c99`. El nou manifest de main és `653a27df0fbd288f1c12b27bfcdd058890ea3c53` (891 `sifFiles`) i **encara NO inclou** `src/Service/GroupReceiptMailPolicy.php` de #1017. Les notes inferiors amb SHA de main 907d... i manifest ae24... corresponen al tall anterior; queden **SUPERADES PARCIALMENT PER** aquesta revisió, no indiquen un rollback de runtime. El guard de `UUID_FACTURA=null` continua només en branca #1017 fins a una integració autoritzada.

**Codi base revisat:** `main@907d07c1ca3dad0d71f5679bde8fe27ccdd70424`. **Revisió inicial d'aquest lot:** `main@89859625f94629c56d83649cf7c62358a962f22d`. `AGENTS.md`, protocol de decisions, registre canònic, DEC-FRAC-2026-10-11-01..06 i DEC-INT-PACK-GRUP-2026-10-12-01 continuen vinculants; no s'aprova cap criteri comercial/fiscal nou.

## Integracions externes realment verificades

- [PR #1002](https://github.com/orgmeriemprismacat-del/verifactu/pull/1002), SOURCE_ID i retorn GRUP read-only: **MERGED a main** durant aquest lot. La consulta només mostra `CONFIRMED` sobre un CHARGE i `INVOICE_PAYMENT` reals; prova pura 48/48 al seu HEAD abans del merge, E2E encara NO EXECUTAT.
- [PR #1041](https://github.com/orgmeriemprismacat-del/verifactu/pull/1041), consolidació PAY-DEV/GRUP: **MERGED a main** durant aquest lot. Els blobs vigents de `NotificationMailComposer.php` (`c8ad90a5baa7cc733ff46ea0107070e6fe56f980`) i `PrivatePaymentNotificationWorker.php` (`a8010159691ac8535b056471772ad7f711c0dd4f`) **ja coneixen** `GROUP_RECEIPT_CONFIRMED`. El compositor GRUP comprova responsable, hash, `RECEIPT_ONLY`, scope congelat, CHARGE CONFIRMED, import, descripció sense PDFs ni números de factura; el worker executa el mateix SMTP privat UC-019. **No restaurar cap segona branca/compositor.**
- El productor GRUP endurit també és a main (`GroupPaymentNotificationService.php` blob `56b71c993914d16af7b48ed0678032002477866c`), però la PR [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) continua oberta i conté altres deltes i un manifest antic. No promoure-la íntegrament ni barrejar-hi UC-006/UC-016a/b/USOC.

## Únic defecte residual executable del consumer

**Abans:** el compositor integrat de #1041 validava les assignacions de factura del `PAYLOAD_JSON` immutable, però **no llegia `payment_allocation`** del CHARGE per comprovar que els imports i tipus realment persistits continuessin idèntics. Una discordància silenciosa del ledger podia generar correu amb import/cobertura erronis sense confirmar que les assignacions fossin originals. Això és una absència de comprovació estàtica **no un incident bancari real acreditat**.

**Després (PR #1017, encara DRAFT)**:
- `sif/src/Service/GroupReceiptMailPolicy.php` **refactoritzada** de compositor alternatiu a guard **només de relectura del ledger**: `assertCommittedAllocations(PDO, UUID_PAYMENT, receiptAmount, frozenAllocations)`. Valida `UUID_FACTURA`, `IMPORT_ASSIGNAT` canònic en cèntims i `TIPUS_ASSIGNACIO=INVOICE_PAYMENT`. Compara el total, conjunt i imports per factura amb el rebut original, amb protecció de rang/overflow. **Permet diverses files físiques per factura**, 101 o més, sense confondre nombre de files amb nombre de factures. Error -> excepció pretransport, mai segon cobrament.
- `sif/src/Service/NotificationMailComposer.php`: parteix del **blob exacte del main actual**, manté íntegre el compositor GRUP ja integrat i crida aquest guard **després de confirmar el CHARGE i abans de l'SMTP**. Blob candidat `f70b60915bf86fadad55d50eb6c55b0c5ff739db`.
- `sif/src/Service/PrivatePaymentNotificationWorker.php`, `sif/scripts/run-payment-notifications.php` i `sif/config/pay-domain-deployment.json`: restaurats als **blobs exactes vigents de main**, evitant competència amb #1041/#976. No hi ha nou worker, nou transport, nou SMTP, flags ni email addicional. La futura release ha d'incorporar el helper per la via del propietari del manifest.
- `sif/tests/run-uc016-group-ledger-guard-no-db.php`: nou runner pur del contracte real, 32 vectors; `sif/tests/run-uc016-group-receipt-consumer-no-db.php`: conservat/adaptat perquè el test complet exerciti el compositor principal i el worker existents, no el compositor descartat. CI focalitzada a lint i proves sense BD.

## SHA i proves

| Peça | SHA Git fixat |
| --- | --- |
| Helper nou de relectura | `4aee196c70728b3952a45e67ae83afeccdebe0b2` |
| Runner focalitzat | `f0c172b597969dcffe495f4ea77f663cd25368c1` |
| `DecimalAmount` de main no modificat | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9` |
| Compositor adaptat amb guard | `804e998832f9c9133765e91cf42abde387ff8a15` |
| Manifest main preservat | `ae24f6b95d7f18f3984fab3423a0aab5cda584a2` |

**PASS executat:** PHP 8.4.24 local, blobs Git exactes del helper, parser i runner: `php sif/tests/run-uc016-group-ledger-guard-no-db.php` → **32 PASS / 0 FAIL / exit 0**. Lint PHP 3/3 PASS. Inclou rebut mixt de dues factures, diverses assignacions a la mateixa factura, 101 files físiques, imports al cèntim i 25 negatius (files mancants/extra, import diferent, tipus/UUID aliens, subcèntims, float, zero, rang i fallada SQL). [Evidència amb SHA](../../05-proves-i-evidencies/uc016-group-ledger-guard-2026-10-17/resultats.json).

**NO EXECUTAT:** runner complet compositor/worker després d'aquest rebase; PHP lint de tot el WEB/PAY; MySQL 8, dues connexions, SMTP fake amb BD real, SMTP provider, Redsys sandbox, AEAT, PDF/QR, navegador, DEV/PRE/PROD i E2E. Les proves expressament ajornades no s'han reprès. Els antics informes que deien «#902 encara pendent», «#1002 encara pendent» o «#1017 afegeix GROUP al worker» queden **SUPERATS PER** aquesta revalidació; conservar-los només com a antecedents datats.


## Segona correcció residual — cap PDF per a un responsable GRUP no autoritzat

**Troballa estàtica al main de #1041:** `NotificationMailComposer` comprova `RECEIPT_ONLY` i deixa `invoiceIds` buit en el tram GRUP, però el tram genèric posterior afegeix qualsevol `notification_outbox.UUID_FACTURA` no nul i pot intentar adjuntar-ne el PDF. El productor actual desa `UUID_FACTURA=null`, però un payload inconsistent o una dada històrica no pot obrir aquesta via. No consta cap exposició real.

**Correcció dins la mateixa PR #1017:** exigir `trim((string) ($row['UUID_FACTURA'] ?? '')) === ''` explícitament abans del compositor de grup. Si un outbox GRUP porta factura singular, el guard llança `Group receipt notification scope mismatch` i no entra en el tram de documents. El compositor candidat és ara blob `f70b60915bf86fadad55d50eb6c55b0c5ff739db`. Aquesta regla reforça la separació entre **responsable del grup** i **receptor fiscal** sense canviar cap política d'accés de factures. El runner d'integració existent conté el negatiu `unauthorized invoice PDF`, **encara no reexecutat** després d'aquest increment. Comprovació estructural del guard i de la via genèrica: **PASS estàtic**, no prova SMTP/BD.

## Manifest, recuperació i gates finals

`sif/config/pay-domain-deployment.json` de main no declara encara `src/Service/GroupReceiptMailPolicy.php`, que només existeix a #1017. **La seva declaració correspon al front propietari del manifest (#976 o una reconciliació autoritzada posterior)** i només quan es publiqui el codi executor al mateix arbre. No fer un canvi competidor del manifest ni crear una release incompleta; [dependència exacta notificada a #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6225894493).

El consumidor conserva el **dry-run per defecte**, claim/fencing, relectura abans d'SMTP i estat ambigu sense reenvio automàtic. Si el guard falla, la preparació/relectura de l'outbox entra a revisió; no emet factura ni repeteix CHARGE. El retorn del navegador GRUP consulta l'estat SIF per #1002, separat del correu.

**UC-016 encara NO TANCADA / NO-GO PRE/PROD**: falten validació de preu brut/descompte congelat, recepció de diverses factures fiscals segons destinataris, reconciliació de manifests, proves d'atribució/retorn/replay/SMTP i entorns reals. Cap merge, FTP, DDL, migració, secrets, flag ni enviament real d'aquest lot.
