# UC-052 — revalidació documental del nou main (02/11/2026)

> **RECONCILIACIÓ POSTERIOR DEL MATEIX DIA — 02/11/2026:** la branca documental de [PR #1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418) ja ha incorporat el `main@5586b5c7e4a22498408641fbe9a637043572d3d8` mitjançant un **commit de conciliació només a la branca**, `d1471daa9cbfefd93a7810565a46a27f31625067`, amb dos pares: antic HEAD documental `89e48967765be9c67efb8477c92694821f6a8eb7` i `main@5586b5c7...`. S'ha construït l'arbre a partir del `main` actual i els vuit dossiers més README de la branca: el README de `main` era **blob idèntic** al del baseline inicial i cap dossier 24–31 existia a `main`. **Comparació posterior:** 0 commits darrere de `main`, 9 fitxers Markdown com a únic diff, PR OPEN/DRAFT, **NO merge de la PR ni canvis a `main`**. Les mencions més avall a «branca 158 commits enrere» són la **fotografia anterior, ara superada**. `main` pot avançar de nou després d'aquest tall.

**Objectiu:** evitar que la PR documental #1418 citi el tall de 29/10 com si encara fos el `main` actual, sense destruir ni reescriure les evidències històriques. **Això no és una auditoria d'entorn ni cap autorització de merge.**

| Identitat | Valor contrastat per GitHub |
| --- | --- |
| Repositori | `orgmeriemprismacat-del/verifactu` |
| Tall històric dels dossiers [24–30](24-auditoria-documental-main-2026-10-29.md) | `6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7` (29/10) |
| **Nou `main` verificat** | **`dd9fb575890413e0dae155faa0a2c60c76aef890`** (02/11/2026) |
| Diferència de commits (comparació `old...main`) | **158 commits nous** |
| Branca documental | `docs/auditoria-uc052-documentacio-uml-20261029`, PR [#1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418) |
| Estat de #1418 en comprovar-lo | **OPEN / DRAFT / merged=false**; la branca continua partint de l'antic SHA |
| Política de consolidació | **No fer merge, rebase ni modificacions de PHP/SQL/flags**; aquesta acta és additiva |

## 1. Reconciliació estàtica de blobs exactes: codi propi UC-052

L'API de GitHub `fetch_file(ref=main)`, comparada amb `ref=6a92f...`, mostra **el mateix SHA de blob**, no només el mateix nom de fitxer, en els components següents:

| Component verificat | SHA blob de `main` (prefix) | Comparació |
| --- | --- | --- |
| `sif/src/Service/RedsysCallbackWorker.php` | `0213b6996632` | **IDÈNTIC** |
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | `2d4605601213` | **IDÈNTIC** |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | `af08f9c5f8c0` | **IDÈNTIC** |
| `sif/src/Service/RedsysCallbackService.php` | `49fa0c87b45e` | **IDÈNTIC** |
| `sif/src/Repository/RedsysSignedCallbackEvidenceRepository.php` | `34f7ce049eb2` | **IDÈNTIC** |
| `sif/src/Service/RedsysSignedCallbackReviewService.php` | `3fefc01d207a` | **IDÈNTIC** |
| `sif/public/api/redsys/callback.php` | `07933f95ec31` | **IDÈNTIC** |
| `sif/scripts/process-redsys-callback-queue.php` | `de9047ba0968` | **IDÈNTIC** |
| `sif/scripts/preflight-redsys-callback-queue.php` | `7cb690224972` | **IDÈNTIC** |
| `sif/scripts/verify-redsys-callback-queue-health.php` | `54eed805c12b` | **IDÈNTIC** |
| `sif/scripts/inspect-redsys-callback-queue.php` | `107200e7bc0e` | **IDÈNTIC** |
| `sif/src/Database/Uc047LegacyWebWriterConnection.php` | `8a1e2a5554bc` | **IDÈNTIC** |
| `sif/src/Service/PaymentCliReportAudit.php` | `1d87fd1dc01a` | **IDÈNTIC** |
| `sif/src/Service/PaymentActionGateway.php` | `5aedea378473` | **IDÈNTIC** |
| `sif/src/Repository/PaymentActionEventRepository.php` | `82cd514cbc02` | **IDÈNTIC** |

Això sosté que el contracte de claim `LOCKED_BY+ATTEMPTS`, `GET_LOCK` d'ordre, recuperació amb reaper, errors terminals i audit inicial que descriuen [25](25-uml-actual-main-2026-10-29.md), [27](27-contractes-api-cli-i-fronteres-2026-10-29.md) i [28](28-operacio-diagnostics-i-recuperacio-segura-2026-10-29.md) **no presenta deriva de codi en aquestes fonts inspeccionades**.

**Límit:** aquesta comparació no és un inventari exhaustiu de totes les dependències de cada handler comercial, ni prova que l'entorn instal·lat tingui aquests mateixos blobs. `main` pot haver afegit funcionalitats en altres UCs que exigeixen proves d'integració sense modificar directament les classes anteriors.

## 2. Contracte PAY: manifest canviat, dependències UC-052 preservades

`sif/config/pay-domain-deployment.json` **sí que ha canviat**: blob històric `34d61d581f95` → blob actual `aedc8aa4c8a8`.

Comparació estructural de les llistes, sense construir ni desplegar cap paquet:

| Secció | 29/10 | 02/11 | Canvi |
| --- | ---: | ---: | --- |
| `sifFiles` | 1.337 | 1.505 | +168 nous, 0 eliminats, 0 duplicats |
| `webFiles` | 141 | 150 | +10 nous, 1 eliminat, 0 duplicats |
| `webRuntimeFiles` | 750 | 760 | +10 nous, 0 eliminats, 0 duplicats |

**Preservades una sola vegada a `sifFiles`:** `scripts/process-redsys-callback-queue.php`, `scripts/preflight-redsys-callback-queue.php`, `scripts/verify-redsys-callback-queue-health.php`, `scripts/inspect-redsys-callback-queue.php` i `database/migrations/2026_10_12_000010_add_redsys_intent_revocation.sql`. **No s'han detectat eliminacions de les dependències UC-052 en aquest manifest.**

**Això no certifica:** consistència d'includes de cada handler de les 1.505 entrades, paritat del paquet físic a PAY, permisos del hosting, execució del builder, cron, migracions efectivament aplicades ni tests MySQL/HTTP.

## 3. Matriu de proves i CI revisada contra el nou main

S'ha contrastat l'índex dels **19 tests** del [dossier 26](26-matriu-acceptacio-proves-2026-10-29.md) amb l'API de directoris GitHub `sif/tests/` i `sif/tests/Integration/` a `main@dd9fb575...`: **19/19 fitxers presents i 19/19 amb el mateix blob SHA** que el tall anterior. No s'han executat les suites.

El workflow [`.github/workflows/uc052-queue-diagnostics-no-db.yml`](../../../.github/workflows/uc052-queue-diagnostics-no-db.yml) manté el mateix blob `1eae6cd6b35a`: encara **no invoca** el runner `run-uc052-worker-cli-errors-no-db.php`, que també conserva el blob anterior. La falta de cablejat continua sent de CI, **no evidència d'error funcional**. La validació de TEST/PRE/locks en dues connexions es manté ajornada a [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135).

## 4. Decisions/PR i fronteres vigents

- [#1139 — replay manual d'INCIDENT](https://github.com/orgmeriemprismacat-del/verifactu/issues/1139): **OPEN**; l'eventual reencuat continua sense autorització funcional/de seguretat.
- [#976 — integració GRUP/UC-016](https://github.com/orgmeriemprismacat-del/verifactu/pull/976): **OPEN, merged=false**. No presentar el seu desenvolupament com a integrat pel sol fet que el nucli Redsys es trobi a `main`.
- [#1421 — documentació UC-051](https://github.com/orgmeriemprismacat-del/verifactu/pull/1421): **OPEN, merged=false**; front documental diferent. No duplicar els dossiers de recepció anòmala dins UC-052.
- [#1418](https://github.com/orgmeriemprismacat-del/verifactu/pull/1418): encara **DRAFT** i sense fusió; el seu **`head` està per darrere del nou `main` 158 commits**. Abans d'integrar, contrastar el SHA de `main` en aquell moment i reconciliar el diff/qualificacions de PR, sense actualitzar indiscriminadament ni copiar documentació històrica.

## 5. Font oficial sobre terminis (reconsulta 02/11/2026)

- [BOE — text consolidat RD 1007/2023](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): el text consultat continua indicant com a **última actualització publicada el 03/12/2025**, amb el calendari de la modificació RDL 15/2025 (01/01/2027 i 01/07/2027 segons col·lectiu). El text consolidat és **informatiu**; per a efectes jurídics s'ha de consultar la publicació oficial.
- [AEAT — portal SIF/VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu.html) continua distingint la **comunicació del Ministeri de 05/10/2026 com a previsió d'ampliació** de la nota de terminis aprovats. [FAQ AEAT](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes.html) manté els terminis 2027.
- La data **06/10/2028** de [facturació electrònica B2B](https://sede.agenciatributaria.gob.es/Sede/iva/novedades-iva/novedades-normativa-2026/orden-hac-1028-2026-2-electronica.html) és un calendari **diferent**; no s'ha de confondre amb l'anunci SIF. No es decideix aquí el termini particular aplicable a Associació PrisMa.

Aquesta reconsulta acredita únicament les fonts oficials examinades en aquesta data; **no** substitueix l'actualització de la documentació legal global ni la comprovació final abans de posar el SIF en producció.

## 6. Veredicte i criteri d'integració documental

**UC-052 — DOCUMENTACIÓ PREPARADA EN PR #1418, NO COMPLETA A MAIN.** L'examen del nou SHA no ha detectat deriva en els blocs centrals comparats, però la diferència de **158 commits** i el manifest PAY canviat obliguen a un contrast final de dependències/canals abans de fusionar. Aquest document **no** canvia el balanç de cobertura funcional ni converteix proves no executades en PASS. No s'ha fet merge, no s'han aplicat migracions, ni s'ha activat worker o flags.

**Tancament proposat de revisió:** (1) mantenir les fotografies 24–30 del 29/10; (2) usar aquesta fitxa com a capa de vigència de 02/11; (3) abans de merge, comprovar conflictes/fitxers del nou `main`, execució de controls documentals i coherència de les UCs dependents; (4) les proves físiques i decisió de replay continuen en els seus fronts, no en aquesta PR documental.
