# UC-112/49 · Revalidació independent dels controls pre-TPV (18/10/2026)

**Estat: PARCIAL / NO-GO E2E.** Aquesta addenda és una prova de font executada, **no una certificació PHP, bancària o d'entorn**. No modifica cap regla funcional ni cap fitxer de producció; complementa [UC-112/47](47-reauditoria-main-i-gates-2026-10-18.md), [UC-112/48](48-consolidacio-selectiva-sobre-main-2026-10-18.md) i l'[auditoria transversal de #1171](../../../../00-control/04-auditories/2026-10-18-uc112-main-de7a8ff-i-fronts.md).

## SHA i fonts revalidats

- `main@ad46034fa540eb50013149d2db46b833623e7eac`.
- PR propietària [#1096](https://github.com/orgmeriemprismacat-del/verifactu/pull/1096), candidata revisada `a147e401448a9d7d4de469976505ad03d9cd33fc` (OPEN/DRAFT, **NO MERGED** en aquest tall).
- Els únics dos PHP de producció diferents entre aquestes fonts són `CourseIntentSnapshotValidator.php` (main `da2a66ad7aae2a73982a3f6ff3afe84afae7f0c1`, candidata `b4a64958d7106a5db00baf982f6c37377f9eb90f`) i `CoursePaymentCommercialStager.php` (main `a0ab69ce8be17fd3a87f80b97d6f305ed43366c8`, candidata `38222f95354951cc766f6aae8e7e0d6de003ab4a`).
- Els dos manifests PAY són idèntics (`cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7`), amb 963 SIF, 124 WEB i 676 WEB-runtime. Cap nova ruta runtime per aquesta prova.
- Instruccions vigents: `AGENTS.md`, protocol i registre de decisions; `DEC-UC112-RENEWAL-2026-10-16-01` conserva l'exigència d'impagament definitiu **comprovat al banc**, no inferit per TTL, KO o absència de callback. `DEC-UC106-2026-10-16-01` conserva la matrícula; UC-115 continua **PAUSADA**.

## Proves de font executades en aquest tall

Els JS originals (`run-uc112-pre-tpv-acceptance-source.cjs@1ade6738` i `uc112-pre-tpv-frozen-snapshot-contract.cjs@36749f58`) s'han **executat en V8 aïllat**, llegint els PHP/JS/manifest exactes de GitHub de cada SHA mitjançant un adaptador de `fs`/`path`/`assert`. Només s'ha omès la línia *shebang* de Node en carregar el script. **Això no és Node CLI sobre checkout físic**, i cap PASS estàtic no implica PHP executable ni E2E.

| Control | main | Branca #1096 |
| --- | --- | --- |
| 11 predicats pre-TPV | 7 PASS / 4 GAP | **11 PASS / 0 GAP** |
| 48 predicats de recorregut/immutabilitat | 22 PASS / 26 GAP | **48 PASS / 0 GAP** |
| 6 fixtures sintètiques del comprovador | — | **6 PASS / 0 FAIL** |

Els quatre GAP del primer control a main són saldo CURS en validador, saldo en stager, transacció del stager i replay fiscal immutable; els 26 GAP del segon control inclouen aquests mateixos àmbits, els alias d'identitat/import, els guards del participant/línia i el cablejat de regressions. **GAP estàtic no és FAIL d'una prova PHP**. La candidata recupera aquests contractes, preservant el codi ja integrat de journal signat, reús bancari, caducitat UTC, callback REVIEW i doble preflight UC-116.

**Evidència exacta:** [resultats JSON, SHA i límits](../../05-proves-i-evidencies/UC-112/2026-10-18-main-ad46034-v8-source-gates.json).

## Procedència, classificació i bloquejos

WEB (`enviarInscripcio.php`, `pagina_efectuar_pagament_automatic.php`, `SifRedsysCourseIntentClient.php`) és **adaptat i a preservar** respecte de `codi-drive`/`original`; les comparacions de blobs i rutes són al dossier 47 i a l'auditoria transversal. Les proteccions genèriques/GRUP/PACK integrades selectivament via #1077 i UC-063 via #1151 són **main**, no reimplementacions de #852 (tancada sense merge complet), #856 (F-01, draft) ni #976 (GRUP, draft). Els dos PHP CURS són **pendents de promoció de #1096**. No s'han escrit ni restaurat fonts `codi-drive`/`original`.

**SUPERADA PER aquest tall** només l'afirmació històrica que no hi ha cap execució del gate estructural sobre les fonts de la candidata reconciliada. **NO SUPERADES** la manca de runners PHP de classes completes en checkout, proves MySQL8 amb dues sessions, Redsys/HMAC/banc, worker/CHARGE, factura/AEAT/PDF/QR, SMTP/outbox, paritat del paquet físic, proves DEV/PRE/PROD i decisió de deploy. Les 6/6 instantànies de capacitat nul·la no acrediten cap reserva de plaça i no autoritzen activar UC-115.

**Criteri de continuació:** conservar la PR #1096 com a única propietària CURS; reexecutar les suites PHP/Node sobre el checkout final quan sigui disponible, separar explícitament les proves d'entorn ajornades i revalidar `main` abans d'una eventual integració **només si és expressament autoritzada**. En aquest lot: cap merge a main, migració, FTP, flag, dades ni desplegament.
