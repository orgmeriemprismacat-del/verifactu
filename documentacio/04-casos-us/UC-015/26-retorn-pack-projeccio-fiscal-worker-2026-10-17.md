# UC-015 — Validar la projecció fiscal del worker contra les assignacions originals

**Data:** 17/10/2026 · **Àmbit:** retorn PAY–SIF read-only del PACK · **PR propietària:** #1006 (DRAFT) · **Main de contrast inicial:** `489c2bcff4a1dae1b95c369c171e817f199a1142`. Aquest canvi no esgota UC-015, UC-016, UC-128 ni F-01.

## Regla vigent i defecte

S'apliquen **DEC-FRAC-2026-10-11-01..06** i **DEC-INT-PACK-GRUP-2026-10-12-01**, amb la regla general de factura única històrica **SUPERADA PER** la cobertura fiscal efectiva. Un únic CHARGE pot liquidar N F1 compatibles; no s'infereix una F1 nova si la cobertura anterior és legítima.

El SIF produeix `SharedReceiptFiscalDocuments::project()` abans del commit i guarda al resultat terminal del worker `invoice_allocations`, `fiscal_documents`, `fiscal_document_count`, `fiscal_document_scope` i `new_invoice_uuid`, a més dels UUID escalares de compatibilitat. El lector de retorn `PackReturnReceiptStatusPolicy` validava abans signatura, DS_ORDER/IDPAG/intent, CHARGE real, imports de `payment_allocation`, `factura` ISSUED, lots i propietari immutable; **no conciliava el resultat complet del worker amb aquestes assignacions**.

Conseqüència potencial reproduïble amb dades sintètiques: JSON de worker `PROCESSED` amb dos F1, total 80,00 € però distribució `30,01 + 49,99`, mentre les assignacions SIF són `30,00 + 50,00`. Abans podia continuar donant `CONFIRMED` perquè només comparava `uuid_payment` i `uuid_factura` ancoratge; no és una incidència observada en producció. Tampoc comprovava divergència dels F1 de `fiscal_documents` ni el recompte/àmbit documentals del resultat.

## Implementació en la mateixa PR #1006

- **Nou servei pur:** `sif/src/Service/PackReturnFiscalProjectionPolicy.php`. Reconciliació de suma per UUID_FACTURA en cèntims exactes amb `payment_allocation`, sense float ni mutacions. Contrasta `invoice_allocations` i, si existeixen, els `fiscal_documents` i els seus imports, estat `ISSUED`, número visible, recompte SINGLE/MULTIPLE i ancoratge `new_invoice_uuid`. Qualsevol informació parcial o contradictòria retorna `false`.
- **Cablejat real:** `sif/src/Service/PackReturnReceiptStatusPolicy.php` crida el helper després de quadrar els lots financers i abans d'acceptar `CONFIRMED`. La discrepància produeix `REVIEW`, mai un segon CHARGE ni cap UPDATE/INSERT fiscal.
- **Compatibilitat històrica explícita:** RESULT_JSON antic que només conté `ok,uuid_payment,uuid_factura` continua llegible després dels controls de ledger existents. El format intermedi amb `invoice_allocations` i sense projecció documental es verifica fins al detall disponible; no s'exigeix un document que el worker antic no va crear. El nou helper no altera l'atribució del pagador o el receptor fiscal.
- Tests: `sif/tests/run-uc015-pack-fiscal-projection-no-db.php` independent; sis escenaris nous dins `run-uc015-pack-return-no-db.php`; els dos runners SIF de status carreguen el helper. Workflow de la UC ampliat amb paths, lint i ordre d'execució. `sif/scripts/check-uc015-pack-release.cjs` exigeix la dependència addicional.

## Proves i límits

**PASS real:** PHP 8.4.24 CLI; `php -l` del helper i del nou runner: **2/2 PASS**. `php sif/tests/run-uc015-pack-fiscal-projection-no-db.php`: **39/39 PASS**, amb dades sintètiques i sense DB, que inclouen històric, 1 F1, 2 F1, canvis de cèntims, F1 al·lògena, estat fiscal, document duplicat, ancoratge i dades mal tipades. Els blobs publicats del helper i runner s'han comparat amb els executats localment (Git hash exactes).

**PASS real addicional:** Node 22.16.0 sobre blobs Git exactes: `node --check` dels fitxers `sif/scripts/check-uc015-pack-release.cjs` i `sif/tests/run-uc015-pack-release-no-db.cjs` **2/2 PASS**; `node sif/tests/run-uc015-pack-release-no-db.cjs` **18/18 PASS** amb manifests sintètics. Aquest test comprova que l'absència de `PackReturnFiscalProjectionPolicy.php` manté la release en NO-GO; no confirma el paquet físic de main.

**Regressions afegides però NO EXECUTADES al checkout Git complet:** les sis comprovacions noves del runner existent `run-uc015-pack-return-no-db.php`; `run-uc015-pack-status-service-no-db.php`, `run-uc015-pay-return-privacy-no-db.php`, tot el workflow i `build-pay-dev-overlay.cjs --require-complete`. Cal executar-les quan el checkout complet sigui disponible; no comptar-les com PASS només per estar versionades.

**NO EXECUTAT / prova d'entorn ajornada:** MySQL8 amb dues connexions, migracions i permisos SELECT reals, Redsys sandbox i callback signat, HTTP/cookies i navegadors reals, outbox/SMTP, PDF/QR/XML/AEAT, DEV/PRE/PROD. Aquest helper de només lectura **no resol** l'emissor multireceptor N F1 / 1 CHARGE de #856/#778, ni la fiscalitat internacional pendent.

**Evidència versionada de hashes, ordres i resultats:** [2026-10-17-pack-worker-fiscal-projection-no-db.json](../../05-proves-i-evidencies/UC-015/2026-10-17-pack-worker-fiscal-projection-no-db.json). Separació explícita entre comprovació estàtica, test natiu executat i prova d'entorn pendent.

## Dependència de release sense solapar propietaris

**#976** és propietària de `sif/config/pay-domain-deployment.json`. A la fotografia de main `2b5ebe6a6fb9496efa2a26e19d610f451a74eb59` i la seva branca `14ce6ceb4bb393640cf6b8e913cd9f0ea45db0f1` ja mancaven tres rutes PACK; aquesta implementació afegeix **una quarta**:

```text
public/api/redsys/pack-status.php
src/Service/PackReturnReceiptStatusPolicy.php
src/Service/PackReturnFiscalProjectionPolicy.php
src/Service/RedsysPackPaymentStatusService.php
```

La branca #1006 no modifica el manifest propietari ni restaura una còpia antiga: el gate de release detecta l'absència i retorna NO-GO fins conciliació. Cal preservar **tots** els paths actuals de main, els serveis de GRUP #976/#1051, i provar builder / integració abans de qualsevol fusió. El resultat del worker manté forma antiga a efectes de callback/queue; no tocar-ne la idempotència ni el reprocessament.

**Estat de lliurament:** IMPLEMENTAT a #1006 en branca; PROVAT només en les condicions detallades; MAIN NO INTEGRAT, NO DESPLEGAT, sense merge, DDL, FTP, flags, cobrament o canvi fiscal.
