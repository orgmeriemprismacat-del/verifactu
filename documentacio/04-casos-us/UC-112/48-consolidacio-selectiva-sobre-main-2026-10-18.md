# UC-112/48 · Consolidació selectiva CURS, prova i procedència — 18/10/2026

> **Tall de reconciliació addicional · 18/10/2026.** Període `main@4373d23079c819a4cda4d4c48468ed105eaf46a3` → `main@ad46034fa540eb50013149d2db46b833623e7eac`: 23 commits, 9 fitxers nous/modificats principalment de UC-014, **cap path superposat** als 28 de la PR #1096. Candidata reconstruïda amb el nou HEAD de main com a pare únic, mantenint exactes els dos PHP de CURS i els 26 altres blobs versionats llevat d'aquesta nota i l'índex README. Backup immutable del HEAD anterior: `13b4dc77f42a7ebc8eb8685613d506287bb6036c` (branca `backup/uc112-pr1096-pre-main-ad46034-20261018-13b4dc77`). **SUPERADA PER aquest registre** només la baseline del tall anterior. Proves de runtime/entorn no executades; cap merge, DDL, flags o deploy.

> **Revalidació incremental 18/10/2026:** després del tall `de7a8ff`, `main@4373d23079c819a4cda4d4c48468ed105eaf46a3` incorpora els 23 commits nous d'UC-005/UC-116 i altres documents, amb 0 solapaments dels paths UC-112; aquesta candidata s'ha reconstruït directament sobre el nou `main` i no hi ha merge a main. Els dos PHP productius CURS mantenen els seus blobs originals. **SUPERADA PER aquest paràgraf** només la baseline anterior.

> **Addenda 18/10/2026 — SUPERADA PER aquest tall només la baseline anterior de la candidata:** la #1096 s'ha reconstruït selectivament des de `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b` sense merge a main, conservant exactes els 2 PHP CURS, els 24 fitxers UC-112 restants i els dos documents de l'auditoria #1171. Els guards UC-063/116 de main es preserven; el gate de font original de #1096 detecta correctament les dues verificacions UC-116. **11/11 PASS estàtic**, però ni PHP/Node complets ni entorns han estat executats.

**Estat:** candidata de codi consolidada a la branca propietària de [PR #1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), **encara NO integrada a main**. La UC global continua **PARCIAL / NO-GO E2E i entorns**. Aquest document i [UC-112/47](47-reauditoria-main-i-gates-2026-10-18.md) completen la revalidació sense esborrar l'històric.

## Fonts i SHAs congelats

- `AGENTS.md`, protocol de decisions i registre canònic revisats; política vigent: `DEC-UC112-RENEWAL-2026-10-16-01`.
- Baseline `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`, arbre `431b6652aded7f5d8eea57815c1fddebeee7170e`.
- Owner antic #1096 `f387f6e6c762837f5e7128b6513e3ca8e9b333d4`; auditoria independent #1155 `5cf77b0a05ce028fbb7daa6ccf56ae2edda900bb`.
- Consolidació de dos pares **només dins la branca propietària**: `b38838b037d7659efc2e89dbd2c0549c640aa688`, arbre `ed55e37b4eac94f1b40780d46c2c62dd4d528564`. Diferència contra aquell main: **24 fitxers exactes** (21 propietaris + 3 independents), únicament **2 PHP productius modificats**.
- `CourseIntentSnapshotValidator.php@b4a64958d7106a5db00baf982f6c37377f9eb90f`, `CoursePaymentCommercialStager.php@38222f95354951cc766f6aae8e7e0d6de003ab4a`. SIF `RedsysCoursePaymentIntentService.php@f648618e9255a8a7a27aba44d4fe32b8328ff205` i `RedsysPaymentIntentService.php@516fd963e7b4d9b43b50977a4219a53ed23cd01c` són **exactament els blobs del main modern**, no restauracions del propietari antic.
- `sif/config/pay-domain-deployment.json@2baaa37e0c4ff285035df63fb8f01d74091ce966` és idèntic al de main; els dos serveis productius ja hi estaven declarats. Cap runtime nou a empaquetar.
- `original/` immutable; `codi-drive/` és comparació històrica, no nou runtime. Comparació selectiva i mapa de rutes al dossier 47.

## Recorregut i límits funcionals

WEB autoritza i persisteix matrícula/IDPAG, PAY prepara la petició HTTPS/HMAC a `/api/redsys/course-intent.php`, i SIF revalida import, preu, saldo i identitat amb el stager sota la transacció existent. Snapshot, participant, línia comercial, règim fiscal `EXEMPT/E1` ja establert, terme temporal i `DS_ORDER` no es poden reinterpretar en un reintent. El productor genèric protegeix `1062`, absència de termini falsament `NULL`, evidència bancària/journal anterior a notificació i reús idempotent; callback tardà/conflictiu passa a `REVIEW` i no autoritza un CHARGE. El lector `course-status` revalida la custòdia. El nou intent només és possible després d'una **prova bancària privada, expressa i definitiva d'absència de cobrament**, retirada auditada i nou checkout servidor. La matrícula es conserva; **UC-115 reserva de places continua PAUSADA**.

Els consumidors postcobrament, `payment_transaction`, assignacions, factura, registre AEAT, documents i outbox pertanyen als respectius fluxos ja existents; la presència de classes no equival a confirmació d'aquestes fases ni a un correu enviat. Receptor fiscal plural F-01, F-03 escolar, GRUP/PACK i decisions internacionals continuen amb els fronts corresponents #856/#852/#976: **cap codi competidor** en aquesta candidata.

## Proves executades / no executades

- **PASS estructural nou sobre els blobs del commit `b38838b0`: 11/11** predicats de source gate (bank-before-reuse, UTC, retirada, journal, late callback, CAS, els dos preflights UC116, saldo CURS, transacció i replay fiscal).
- **PASS local Node 22.16.0**, exactament el blob `1ade6738cfde3dc6ae5d5fdc9e17011c358d0818`: `node --check`. Execució efectiva amb *fixtures sintètiques*: escenari main antic `7 PASS / 4 GAP` (exit 1), candidat `11 PASS / 0 GAP` (exit 0), checkout absent `11 NOT_EXECUTED` (exit 2). **Les fixtures no són una execució del checkout complet.**
- Proves PHP focalitzades històriques de #1096 es conserven amb els seus SHA propis, però **NO es reetiqueten com executades** en aquest nou merge de codi. **NO EXECUTAT:** PHP 8.2/8.4 integral dels runners del checkout reconciliat, MySQL 8 de dues sessions, Redsys/banc, HMAC HTTP, worker/CHARGE, F1/AEAT, PDF/QR, SMTP/outbox, paritat de paquet construït, DEV/PRE/PROD i migracions. GitHub Actions sense steps/logs no és un FAIL funcional ni un gate exigible.
- Evidència [candidata i gate](../../05-proves-i-evidencies/UC-112/2026-10-18-candidata-main-24-fitxers-i-gate.json); prova exacta incorporada `sif/tests/run-uc112-pre-tpv-acceptance-source.cjs`, runner offline PHP ampliat `sif/tests/run-uc112-selective-offline.php`.

## Contracte de consolidació i històric

**SUPERADA PER aquest tall de branca** l'afirmació dels dossiers antics que el codi CURS de #1096 no s'ha reconciliat amb els preflights UC-116 i els canvis UC-063 de main. **NO SUPERADA** la constatació que els nous dos serveis CURS encara són *codi en branca*, ni la decisió bancària ni els NO-GO d'entorn.

La PR #1155 queda absorbida com a **fonts i evidència** en la PR propietària #1096, sense duplicar implementació ni crear nou executor. Abans de l'eventual merge autoritzat: revalidar el SHA actual de main, reexecutar el gate sobre el checkout final quan sigui possible, i mantenir separats les verificacions d'entorn ajornades i el desplegament. **Aquest lot no aplica DDL, no toca banc, flags, FTP ni hostings; tampoc fusiona #1096 a main.**
