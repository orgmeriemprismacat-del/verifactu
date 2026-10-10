# UC-014 · Delta verificat de procedència ORIGINAL i worker Redsys — 10/10/2026

> **Addenda**, no substitut de [fitxa principal](./README.md), [UML](./02-uml-actual-final.md), [matriu](./03-tracabilitat-proves-i-decisions.md) o [contracte de worker](./04-contracte-worker-redsys-i-gates-2026-10-10.md). No modifica PHP/JS/SQL, ni certifica la producció. El contracte de worker del document 04 és una **fotografia del seu tall de 00:32 UTC**; aquest document preval només per a les noves empremtes i la incidència de procedència constatades més tard.

## 1. Fonts i tall reproduïble

- Repositori: `orgmeriemprismacat-del/verifactu`; **MAIN observat**: [`a99f2941a322a78eb00292abce2a0afb5cdb9fe3`](https://github.com/orgmeriemprismacat-del/verifactu/commit/a99f2941a322a78eb00292abce2a0afb5cdb9fe3).
- **PR #340 / UC-003**, candidata compartida, DRAFT: [`73f8b956a68434936bfc58c0ea8b3b86b41e7c94`](https://github.com/orgmeriemprismacat-del/verifactu/pull/340); comparació `main...head` consultada: **diverged, 8 ahead / 51 behind, 12 fitxers**. NO fer merge directe sense revalidar.
- PR [#384](https://github.com/orgmeriemprismacat-del/verifactu/pull/384) i [#404](https://github.com/orgmeriemprismacat-del/verifactu/pull/404) **fusionades**: conservar la feina documental i evitar repetir-la.
- PR [#227](https://github.com/orgmeriemprismacat-del/verifactu/pull/227), 68 fitxers, **DRAFT**: mantenir separades les correccions exclusives del navegador/enllaços i les de worker ja cobertes per #340.
- PR [#293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293), UC-063, **DRAFT**: recuperació de col·lisions de `DS_ORDER`. No reimplementar aquest control dins UC-014.
- PR [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156), no fusionada: contracte de factura UC-004 prèvia i `CHARGE`, amb dependències creuades.

## 2. Troballa A14-PROV-01 — `original/` ha rebut una modificació (no conforme amb la política d'immutabilitat)

| Fitxer | Evidència d'aquest tall | Contrast amb matriu del 09/10 | Resultat |
|---|---|---|---|
| `original/web/realitzaPagamentAutomatic.php` | Blob actual `16400aaf2cd450391629a27af55cbbd1011a5bed`, 934 línies | Matriu anterior: `4f3bdb27f86cb015fa0c681a35d006536f146855`; **no coincideixen** | **CANVI CONSTATAT**; preservar i investigar procedència, no revertir automàticament |
| Historial GitHub | [Commit `d8f38d6436d122ac1051ca0df871f36f6383f669`](https://github.com/orgmeriemprismacat-del/verifactu/commit/d8f38d6436d122ac1051ca0df871f36f6383f669), 10/10/2026 02:01 UTC | Diff en aquest path: **+9/-4** a text d'accés al campus, al voltant de lín. 433–449 | És canvi de text, **no** evidència de producció ni autorització per continuar editant `original/` |
| Persistència llegat d'aquest blob | `INSERT INTO factures`: lín. **247**; `UPDATE inscripcions SET PAGAMENT`: lín. **267, 280** | Continua existint escriptura econòmica directa al callback ORIGINAL | **ORIGINAL NO ÉS FINAL**, ni prova de desplegament actual |
| `original/web/pagina_efectuar_pagament_automatic.php` | Blob `8f3487a2ecd45ba5852d6b84c693a486262fbbd0`; `DS_MERCHANT_MERCHANTURL` a la lín. **131** | La fitxa antiga indicava aprox. 112 com a línia del MerchantURL | Corregir cita precisa, sense editar el fitxer original |

**Decisió:** mantenir `original/` intacte en aquesta branca. La modificació anterior és un fet auditable que requereix decisió de governança (establir quin commit és el baseline immutable i, si escau, recuperar-lo com a *snapshot nou identificat*, mai reescrivint a cegues l'única còpia). **No afirmar cap versió ACTUAL PRODUCCIÓ** sense manifest de desplegament i hash del runtime.

## 3. Troballa A14-CORE-02 — la fotografia #340 del document 04 ha quedat desfasada

| Element | MAIN del tall | PR #340, ref explícita `73f8b956...` | Diagnòstic |
|---|---|---|---|
| `sif/src/Repository/RedsysCallbackQueueRepository.php` | Blob `8f0f0b7547dad76947835e39b402b35f0eceac8c`; `markProcessed:98`, `markRetry:124`, `markIncident:143`; `WHERE ID = ? AND STATUS = 'PROCESSING'` | Blob **`b39cbb620dad69b94e4cc71b6b4f9106659599a5`**; `markProcessed:160`, `markRetry:198`, `markIncident:219`, `recoverStaleLockByDsOrder:234`; transicions amb `LOCKED_BY = ? AND ATTEMPTS = ?` | Document 04 referia blob anterior `c2cdd9...` i línies 156/194/215; **actualitzar-ne la lectura amb aquesta addenda** |
| `sif/src/Service/RedsysCallbackWorker.php` | Blob `122f305eec4303619ad53d0a647b07c201e9b409`; `runOne:21`; `markProcessed` sense guard terminal | Blob `3c74bfda34425b5874e526620eaf3102c223824e`; `processClaimedJob:50`; `assertCompletedResult:147`; valida `ok===true`, dos UUID i propaga claim obsolet | El servei compartit pertany a **UC-003**, no copiar-lo a `web/` ni crear-ne un altre a UC-014 |
| `sif/src/Service/RedsysLegacySyncingProcessor.php` | Blob `ce1768529b8223aaf0d2c21ed0978b89a23a92ec`; `process:18`, sync CURS des de `SNAPSHOT_JSON` i outbox | No modificat per aquesta addenda | Provar que el resultat real satisfà el guard del worker, inclosos `uuid_factura` i `uuid_payment` |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | Blob `3c0777719b170d5e3104215b56da5f1b89b9664e`; `status:19` i verificació dels dos UUID a 64–66 | No alterat | **Implementat**, NO VERIFICAT a runtime/preproducció |

**Observació d'integritat:** exigir UUID no comprova per si sol FKs econòmiques/fiscals; mantenir oberta la verificació de l'[issue #368](https://github.com/orgmeriemprismacat-del/verifactu/issues/368). Un worker A pot causar efectes SIF abans de perdre el claim; el fencing de la transició no substitueix la idempotència i la reconciliació del cobrament.

## 4. Contrast de superfícies web i copies — cap trasllat indiscriminat

| Superfície | Estat i SHA | Decisió |
|---|---|---|
| `codi-drive/web-actual/pagina_efectuar_pagament_automatic.php` | `9b291ea049abafcb4764ed295bb214669ff202b4`; `MerchantData` a lín. 177/186 i `MerchantURL` a 193 | Conservar com a **còpia de contrast** |
| `codi-drive/web-actual/realitzaPagamentAutomatic.php` | `ac648c72925675afa451a1c80a940a9ce0329171` | Candidat de procedència; no assumir que és versió de producció |
| `codi-drive/pay-prisma-cat-canvis-verifactu/realitzaPagamentAutomatic.php` | `ac472b2073243441d1a74fcc7b7eb26e115da42d` | Blob diferent de web-actual; no substituir-la automàticament |
| `codi-drive/pay-prisma-cat-canvis-verifactu/SifRedsysCourseIntentClient.php` | `81b6a19ce97c2f03a161fc4fe894abb2c1cc044b`; `create:5`, host esperat lín. 23, HMAC 54 | Pont candidat; acreditar autenticació web, consumidors i configuració abans de traslladar |
| `web/` a MAIN | Directori existent; **cap** de les pàgines checkout CURS inventariades localitzada al primer nivell | **PENDENT** d'integració selectiva, cap còpia feta |
| `intranet/`, `intranet-alumne/`, `intranet-tutor/` | Sense nou fitxer justificat per aquest delta | No tocar |
| `original/`, `codi-drive/`, `sif/` | Cap canvi executable proposat aquí | Conservar al lloc d'origen |

## 5. Estats, proves i condicions de tancament

| Aspecte | DOCUMENTAT | IMPLEMENTAT | PROVAT | VERIFICAT | DESPLEGAT |
|---|---|---|---|---|---|
| Checkout i token navegador | Sí, fitxa/UML i PR #227 | Només candidat draft | Tests històrics, no HEAD actual | **NO** | **NO VERIFICAT** |
| Intent CURS, staging comercial i sync/outbox | Sí | **MAIN** | Històrics PR #95/#119, no repetir com a run actual | Parcial, prova MySQL i Redsys final pendents | **NO VERIFICAT** |
| Worker/fencing | Sí, PR #404 + aquesta addenda | MAIN sense fencing; PR #340 candidat | **7/7 PHP** documentats a #340; 18 MySQL **no executats** | **NO** per concurrència | **NO VERIFICAT** |
| Col·lisió DS_ORDER i factura prèvia | Sí, dependències #293/#156 | Candidats separats | MySQL/E2E **pendents** | **NO** | **NO VERIFICAT** |
| Governança ORIGINAL | Aquesta troballa registrada | Snapshot històric canviat per commit extern a aquesta PR | Comparació d'historial i blobs **feta** | Canvi documentalment acreditat; baseline immutable **NO definit** | No aplicable |

**Comprovacions noves d'aquest tall:** lectura de contingut i hash de blobs GitHub, comparació de PR, inspecció de mètodes/línies, consulta d'historial i del diff del commit `d8f38d6`. **No s'ha executat PHP, JavaScript, PDO/MySQL, HTTP, render PlantUML ni Redsys preproducció en aquesta addenda**; no convertir les proves documentades d'altres commits en evidència del nou HEAD. CI pre-runner i quota: [issue #235](https://github.com/orgmeriemprismacat-del/verifactu/issues/235).

**Gates abans d'integrar funcionalment:** rebase o extracció acotada de #340 (worker), #293 (DS_ORDER) i #227 (navegador) sobre el nou MAIN; proves unitàries sobre el SHA exacte; dues connexions MySQL i 18 escenaris #340; E2E CURS complet/parcial, factura UC-004 anterior, tardà/duplicat, post-commit i regressions PACK/GRUP/REGAL/USOC; CI que executi realment els passos; preproducció Redsys, rotació de secrets i pla de cutover/rollback. **NO-GO de merge funcional i NO-GO de desplegament fins que hi hagi proves verificables.**

## 6. Traçabilitat per a Codex

- Accions **A01–A09** i pàgines **P-CUR-01–P-CUR-06**: consultar la [matriu vigent](./03-tracabilitat-proves-i-decisions.md) i els [9 UML de base](./02-uml-actual-final.md). Aquesta addenda no els declara provats.
- Invariant **A05 / CORE-02**: claim -> processador CURS -> `assertCompletedResult` -> `markProcessed` amb identitat del claim. Fonts: dos blobs exactes de l'apartat 3. UML de seqüència a [contracte de worker §4](./04-contracte-worker-redsys-i-gates-2026-10-10.md), **FINAL candidat**, no ACTUAL de MAIN.
- Invariant **A14-PROV-01**: separació ORIGINAL immutable de les còpies i del runtime, amb excepció històrica concreta comprovada; gestionar sense alterar `original/`.
- Criteri per a la següent auditoria: comparar el **nou HEAD** de MAIN i #340, els blobs canviats i els jobs; no assumir que aquesta fotografia continua sent vigent després dels merges paral·lels.
