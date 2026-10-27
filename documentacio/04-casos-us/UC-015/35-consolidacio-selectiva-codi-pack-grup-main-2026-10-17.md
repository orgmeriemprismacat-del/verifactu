# UC-015 / UC-016 — Consolidació real de codi PACK–GRUP sobre main (17/10/2026)

**Font canònica de control:** `main@f76463b7fedddbd566518c9fcb2b9967f3ba12f6`. **Candidata integradora:** [PR #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099), commit de reconstrucció `7e01db1f514d30d1029f910a13630bb952386871`. **Fonts seleccionades:** [#1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) `@c3110fd765cde45e94e69dc89c88db987eaab5d7` i #1099 antic `@e198c51f6b142db068e051851f9ead1cd63d8af0`. **Còpia recuperable de #1099:** `backup/uc015-uc016-before-integrator-reconcile-20261017-e198c51f`. No s'ha escrit res a main, ni s'ha fet merge de cap PR.

## Resolució dels deltes reals

- Les dues PR tenien **81 i 101** fitxers respectivament, **36 paths en comú** (23 blobs idèntics, 13 divergents). La unió de fitxers de codi/documentació és **146 paths** contra el main vigent. Els 65 exclusius GRUP i els 45 exclusius PACK es preserven; tots els altres es seleccionen per blob exactament versionat.
- Als 13 divergents, **codi més recent de #1006** per a retorn, HMAC, control de factures, metadades `RID/RH1`, control d'origen, sessions, Unicode i tests; es preserva el **checkout compartit de #1099** (base GRUP de #1051) en lloc de retornar a una còpia PACK antiga, i les **78 dependències PAY privades** de #1099, que són el superconjunt de les 77 PACK.
- Al checkout compartit `web/pagina_efectuar_pagament_grup_automatic.php@e9dc0c2b0743ec2356ec4b27f2c902abfa4e4d15` s'afegeix **una única admissió Host/Origin/Fetch-Site via `PayGroupReturnContext::assertSameOriginPost()` després de validar POST i ABANS del primer SELECT de classificació PACK/GRUP**, mantenint els guards per canal existents. Els errors són 403 quan l'origen és invàlid i 503 quan no es pot determinar la configuració; cap intenció bancària ni SQL prèviament.
- **No s'ha eliminat** la preparació exacta del callback Redsys, `GroupBillingScopeReader::activePaymentType`, els guards de factura/intent GRUP, `GroupBillingScopeReader::assertPreparedIntent`, retorn `groupview`, el retorn PACK per `view`, ni la política de pagadors i fund ownership. `PackPaymentGate.php@214f58982fca5449396c88231c2847fec802bb42` conserva el `RID/RH1` de la matrícula, `PACK|00021` llegat, int IDPAG/ID_PACK i els controls de snapshot i duplicats.
- El validador fiscal PACK actual `PackReturnFiscalProjectionPolicy.php@6af182f937298d57a0655eb4fd9960b10ccccecf` substitueix la versió antiga del #1099, preservant el contrast de `NUM_VISIBLE`, F1, `invoice_allocations`, `fiscal_documents` i camps terminals del worker. `PackBillingConfirmation.php@8ca6cceadc070dc4cc89c7279384dc7f156769e1` i els seus tests mantenen la longitud Unicode de pagador, no la longitud de bytes d'una còpia anterior.

## Manifests conciliats sense perdre mòduls main

No s'ha utilitzat el JSON de #1099 antic com a base: es parteix del **manifest main** `sif/config/pay-domain-deployment.json@63ceaac7b7af98a474d58a39c9fb898f425a3ed4` i només s'hi afegeixen cinc SIF i una ruta WEB-runtime necessàries de #1099. **Blob final** `@7d11e0bcc3fd004e3fe70ccf84e201dc295a975b`.

| Inventari | Main | Integració resultant |
|---|---:|---:|
| SIF | 956 | **961** |
| WEB | 124 | **124** |
| WEB-runtime | 673 | **674** |
| PAY privat | 72 | **78** |

Els cinc SIF nous: `public/api/redsys/pack-status.php`, `src/Service/PackReturnFiscalProjectionPolicy.php`, `src/Service/PackReturnReceiptStatusPolicy.php`, `src/Service/RedsysPackPaymentStatusService.php` i `src/Service/GroupReceiptMailPolicy.php`. WEB-runtime nou: `inc/GroupBillingHandoffPolicy.php`. Les dependències PAY privades inclouen les cinc rutes PACK i aquest component GRUP. La resta de mòduls del main, inclosos **UC-116, promocions temporals i intranet**, queda preservada en l'arbre parent.

## Proves executades vs. pendents

**PASS de verificació directament sobre GitHub (sense PHP/HTTP):**
- 28/28 asserts d'invariants del codi i manifest de l'arbre candidate: admissió abans de SQL i intent, fons GRUP, `RID/RH1` PACK, retorns opacs, estat F1, numeració, cap fallback V1 i integritat de dependències.
- **146/146 blobs** de la selecció de PRs i dels tres fitxers reconciliats coincideixen amb els hashes de l'arbre Git (sense canvis de mode detectats per les fonts SIF/WEB); commit pare únic el main citat, **1 ahead/0 behind**.
- Verificació **recursiva dels arbres Git, no lectura només del JSON**: els **961/961 SIF, 124/124 WEB, 674/674 WEB-runtime i 78/78 PAY privats** existeixen com a fitxers i no hi ha rutes duplicades. Els arbres no són truncats.

**NO EXECUTAT (no afirmar PASS):** `node sif/tests/uc016_shared_consolidation_contract.test.cjs` al checkout Git complet, la suite PHP original #1006/#1099, `php -l` de la pàgina integrada, builder físic `--require-complete`, MySQL8 i dues transaccions, signatura Redsys sandbox, concurrència de worker/callback, cookies/navegador, SMTP/outbox, PDF/QR/AEAT i DEV/PRE/PROD. S'han ampliat les assertions de l'actual test consolidat perquè comprovin **primer SELECT precedit per Origin**, preservació de la política PACK i manifest base + addicions, però el CI remot no constitueix prova executada quan el runner no rep passos.

## Límits funcionals i decisions vigents

**No s'ha autoritzat activació fiscal ni bancària.** Es conserven `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`; la factura única obligatòria antiga està **SUPERADA PER** la cobertura legítima. `SharedReceiptWorkerBridge` de main manté `SharedSingleRecipientWorkerBoundary::assertSupported()`, de manera que **encara NO existeix l'executor N F1 noves / 1 CHARGE amb receptors fiscals diferents**. #856 és guard/preflight DRAFT, no substitueix l'executor ni la validació fiscal internacional pendent. No imputar un GO a la consolidació del manifest.

**Estat final del lot:** UC-015 i UC-016 codi consolidat **EN PR #1099**, #1006 preservada com a font de procedència sense merge, **NO INTEGRAT A MAIN, NO VALIDAT EN ENTORN i NO-GO fiscal/E2E**. Sense migracions, FTP, flags, Redsys ni desplegament. El registre històric de PR #1099 basat en `main@8b7efc...` queda **SUPERAT PER AQUEST TALL**, no s'esborra.
