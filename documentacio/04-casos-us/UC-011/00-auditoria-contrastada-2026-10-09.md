# UC-011 — Auditoria contrastada i decisió d'integració (09/10/2026)


> **Addenda de verificació 10/10/2026 (preval sobre les xifres del tall 09/10):** aquesta auditoria es va redactar abans de l'extracció més recent de la PR #338. Les mencions antigues a «només PR #222» s'han de llegir com a fotografia del 09/10, no com a estat de GitHub d'avui. El present addendum no converteix cap branca pendent en codi integrat a main.

### Actualització contrastada — main i extraccions en paral·lel (10/10/2026)
- **Main observat:** `b0e78ccddde6be4e216fa4e75a60441e480bd65e`. **ACTUAL PRODUCCIÓ: NO VERIFICAT**.
- **PR #338**, branca `fix/uc-011-legacy-origin-unique-2026-10-09`, head `f230c15551d81e39cec0e878aa3b82052433aebf`: **draft, no fusionada**, compare main = 30 ahead / 17 behind; diff restringit a **12 fitxers** (inclou component transversal `sif/src/Database/MigrationRunner.php`). No intentar merge sense regressions de migració i MySQL 8.
- **PR #305** (aquest dossier): 3 documents revisables; compare main abans d'aquest addendum = 5 ahead / 165 behind. No duu codi executable.
- **PR #222**, head `25dc437a2fd91dfa2630fb18ac0480fd6db48154`: 229 ahead / 371 behind, 62 fitxers. Resten candidats separats custòdia/material/release/autorització; mai fer merge del lot complet.
- **Ja desenvolupat a #338 però NO a main:** `HistoricalInvoiceLegacyCoverageRepository::claim/findClaim`; `HistoricalInvoiceMigrationService::assertLegacySourceBinding/reconcileLegacyIdentity`; `HistoricalInvoiceLegacyCoveragePreflight::inspect`; migració `2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` i gate a `MigrationRunner::migrate`.
- **SHA revalidats:** servei main `3a30f77e19b0f675ba2eb774ae186036e3cdfc07` versus servei #338 `e9a7c8d87b3e00212fa3740d75671955d331363c`; MigrationRunner main `fdb678ee862188e634e833ae2e7b6e949045c460` versus #338 `d896ab8be5ddc173bd3e8696d013a5420e3c763b`; SQL #338 `60f5281411f27442afe8833560b9d01886fac6db`; preflight #338 `4501cb6a259510c1590e53a44774970542340f3b`.
- **Proves:** #338 defineix 16 tests d'integració a `HistoricalInvoiceLegacyIdentityTest`, encara **sense execució MySQL acreditada**. La PR registra 21/21 PASS de proves locals sense MySQL (9 decisió preflight + 4 gate migrador simulat + 8 contracte SQL), executades en l'auditoria anterior; **no s'han reexecutat** amb aquest canvi documental. No hi ha prova de backfill real, CI executat amb passos, concurrència, rollback MySQL ni preproducció.
- **Risc crític del gate:** el preflight read-only és anterior al DDL, **no atòmic** respecte a escriptures concurrents. Un error després de CREATE TABLE pot deixar estat `PARTIAL_TABLE_WITHOUT_LEDGER`; cal congelació/cut-over controlat i procediment de recuperació humana, mai repetir DDL a cegues.
- **Procedència ORIGINAL verificada:** `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php` (blob `bf502220098c3f5151bc28c80b36c27ec0dc77b2`, GET línies 17–28) i `anularFactura_Factures.php` (blob `3b619093356a8de0f20f68bd71b4d93fb5ae20f9`, GET línies 17–20). No equivalen a producció. Els scripts a main `process-historical-invoice-migration.php` (blob `6b3f9285f2058152ee1b17c8d63eca98060d0ffc`) i `preview-historical-invoice-migration.php` (blob `73d81937fa2bc42e69bcb0158a9a3fc9fecb87fa`) són CLI i bloquegen `SIF_ENV=production`.
- **Decisió:** conservar totes les fonts existents; **cap còpia ni trasllat** de `original/`, `codi-drive/` o `sif/`. Reutilitzar guard compartit d'UC-001/005/007 i coordinar DDL amb UC-010. #338 continua **NO-GO merge funcional** per MySQL 8, regressions E_FACT, concorrència i CI; #305 només és candidata a entrega **documental**, no operativa.

---

> **Estat: PARCIALMENT AUDITAT / NO APTE PER A MIGRACIÓ PRODUCTIVA.** Aquest document acredita una revisió estàtica sobre fonts versionades, no una prova en MySQL ni un desplegament. Separació obligatòria: ORIGINAL / ACTUAL PRODUCCIÓ / DESENVOLUPAT / FINAL.

## Tall verificable i antecedents

- Repositori: `orgmeriemprismacat-del/verifactu`; base d'aquest paquet: `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`.
- UC-011: **importar factura històrica sense reemetre-la**, sense generar registre VERI*FACTU retroactiu, sense avançar seqüència ni inventar pagaments.
- PR [#132](https://github.com/orgmeriemprismacat-del/verifactu/pull/132): fusionada el 04/10/2026, commit de merge `4748a0f8bb3c90ebcd47e4ff01f9ef8d54b5c8fe`. Ja inclou builder, preflight, auditoria, tests i UML històrics.
- PR [#222](https://github.com/orgmeriemprismacat-del/verifactu/pull/222): **draft obert, no fusionat**; head `25dc437a2fd91dfa2630fb18ac0480fd6db48154`. Comparació observada: 229 ahead, 193 behind, 62 fitxers respecte de `main`; GitHub informa `mergeable=false`. No fusionar el lot antic sense reconstrucció per parts i nova validació.
- El PR #222 encara escriu `documentacio/06-fitxes-funcionals/` i `documentacio/07-uml-integrat/`; a `main` aquests arbres ara són dins de `documentacio-pendent-validacio/`. **No promocionar ni sobreescriure a cegues els documents del PR.**
- El protocol de treball és `00-control/04-auditories/protocol-auditoria-i-reorganitzacio-per-uc-2026-10-09.md`. L'entrada vigent és `documentacio/04-casos-us/UC-011/` (**no UC-001**).

## Quatre estats (sense equivalències implícites)

| Àmbit | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT `main` | FINAL / PR #222 |
|---|---|---|---|---|
| Emissió llegat | `original/intranet/ajax/alumnes/*_Factures.php`, `original/intranet/js/alumnes-factura.js` | **NO VERIFICAT** | Guard de mutacions a `intranet/SifLegacyInvoiceMutationGuard.php`, no és l'executor UC-011 | Impedir mutacions al llegat després del cut-over, verificat a sif_pre |
| Importació UC-011 | No existia com a SIF en el snapshot original revisat; això no acredita l'absència a PROD | **NO VERIFICAT** | CLI `preview-historical-invoice-migration.php`, `process-historical-invoice-migration.php` amb producció rebutjada | Canals governats després de preflight, custòdia i aprovació, desactivats per defecte a #222 |
| Identitat del llegat | `factures.id` a font original | **NO VERIFICAT** | Relació `fact_rels` i clau idempotent, però sense `historical_invoice_legacy_coverage` a `main` | Migració + claim únic transaccional `SOURCE_TYPE/SOURCE_ID`, encara **NO INTEGRAT** |
| Numeració i fiscalitat | Numeració llegat independent del SIF | **NO VERIFICAT** | Builder + `HistoricalInvoiceMigrationPreflight::assertSafe` i no avançar `fiscal_sequence` | Single-issuer explícit; no assumir suport multiemissor |
| Custòdia i reconciliació | Originals/documentació origen, procedència per contrastar | **NO VERIFICAT** | Inventari i custòdia CLI disponibles, sense evidència de lot real | Fingerprint material, evidència original i `fully_reconciled` lligats al lot real; codi només a #222 |

## Fonts inspeccionades (fitxer, línies i SHA de blob)

- `original/intranet/ajax/alumnes/guardarDadesFactura_Factures.php`: GET d'edició a línies 17–28; blob `bf502220098c3f5151bc28c80b36c27ec0dc77b2`.
- `original/intranet/ajax/alumnes/anularFactura_Factures.php`: GET d'anul·lació a 17–20; blob `3b619093356a8de0f20f68bd71b4d93fb5ae20f9`.
- `original/intranet/js/alumnes-factura.js`: botó cercar línia 97; consulta de factures 259–263; edició GET 360–380; blob `4bbe64ccd7434c8aa907d04cb26c8a096be58422`.
- `codi-drive/intranet-actual/js/alumnes-factura.js`: consulta SIF-first `uc007SifSearch` 245–283, AJAX POST a `alumnes/sifFactures.php` línies 273–274; blob `967395873d063b2b6564c331878c4b9e6a7a02bf`. **Còpia de contrast, no prova de PROD.**
- `intranet/SifLegacyInvoiceMutationGuard.php`: `assertLegacyMutationAllowed` 12+, `assertQueryProtectionReady` 204+, flags `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS` i `SIF_UC007_QUERY_ENABLED`; blob `00365fb435225ce6e241b5fce576bd15fad454bb`. Consumidor compartit amb UC-007 i altres mutacions: **no duplicar**.
- `sif/scripts/preview-historical-invoice-migration.php`: 16–25 bloqueig PROD + builder, blob `73d81937fa2bc42e69bcb0158a9a3fc9fecb87fa`.
- `sif/scripts/process-historical-invoice-migration.php`: 18–45 bloqueig PROD, lectura JSON i servei, blob `6b3f9285f2058152ee1b17c8d63eca98060d0ffc`.
- `sif/src/Service/HistoricalInvoiceMigrationService.php`: `importHistoricalInvoice` 35–46 dins transacció; `reconcileBeforePaymentCoverage` 48–116; `appendAudit` 148–226; blob `3a30f77e19b0f675ba2eb774ae186036e3cdfc07`.
- `sif/src/Service/HistoricalInvoiceMigrationPreflight.php`: `assertSafe` 9–59 i SELECT amb `FOR UPDATE` 61–79, blob `f80c82fe43e58da3990c5c9effad48803c6d729d`.
- `sif/src/Repository/HistoricalInvoiceMigrationRepository.php`: `importHistoricalInvoice` 20–47; `findByIdempotencyKey` 50–61; insercions 64–228; blob `4574e30f86b6e7d62256d9fe0a1df2502b340951`.
- `sif/src/Service/HistoricalInvoicePayloadBuilder.php`: `build` 9+; coherència número/data/tipus i totals 305–373; blob `e130b4920164b1f1f543d5cf2a1de9b752ec1a61`.
- `sif/src/Service/HistoricalInvoiceInventoryService.php`: `inventory` 11+, SELECT font `factures` 22+, blob `bd726e37400eef4d7b1b07371133cedf042d4302`.
- `sif/scripts/preflight-historical-invoices.php`: read-only/no-production 11–15 i checks 56–99; blob `fd0be0f1adddd886d5142c53515750814394f03a`.

### Incorporacions candidates des de #222, **no presents a main**

| Candidat | SHA blob de #222 | Motiu i gate |
|---|---|---|
| `sif/database/migrations/2026_10_08_000001_guard_uc011_legacy_invoice_identity.sql` | `4cc6df19be89d3b9f384399fa06e8370c6d2c15e` | Unicitat font; necessita backfill MySQL 8 real, col·lisions, proves rollback i revisió de numeració/migracions |
| `sif/src/Repository/HistoricalInvoiceLegacyCoverageRepository.php` | `d3bd6c0b0a4c5cf56b4392e42ee84025c373d395` | Claim i consulta dins transacció; dependència amb el service i l'esquema |
| `sif/src/Service/HistoricalInvoiceCandidatePreflightService.php` | `b3221b97522326e2a91853d79c9aa3e92a23110b` | Preflight per candidat, verificació d'identitat i `E_FACT` |
| `sif/src/Service/HistoricalInvoiceProductionGate.php` | `7aa21f98c6d2f61796b3323c105f41c3e3f49d42` | Productiu fail-closed, no activar sense aprovació privada |
| `sif/src/Service/HistoricalInvoicePreflightEvidenceVerifier.php` | `029336f126d55a7b306cbc01fdfa0133252e918e` | Vinculació exacta de bytes SHA-256 al preflight aprovat |
| `sif/src/Service/HistoricalInvoiceMaterialEvidenceVerifier.php` | `08ffe83d4c5fe31905c318d20551b294ecb860c7` | Hash canònic de la factura i originals, rebutja derivació |
| `sif/src/Service/HistoricalInvoiceReconciliationEvidenceVerifier.php` | `71551cf0855ca6bc19d26b2b1e003a559159d550` | Verificar conjunt complet del lot i conciliació, sense atribuir execució real |

Aquests fitxers comparteixen serveis de facturació, autenticació, auditoria, verificació i la migració d'esquema. **No portar-los de manera aïllada ni copiar-los a `intranet/`**.

## Problemes oberts classificats

| ID | Severitat | Troballa | Resposta |
|---|---|---|---|
| UC011-P1 | Alta | `main` no incorpora claim únic per `HISTORIC_WEB_FACTURES + legacy_id` | Recuperar conjunt mínim migració + repository + service + tests de #222 sobre base nova, preflight/backfill abans de merge |
| UC011-P2 | Alta | #222 divergeix i toca antiga ruta `documentacio/` | Nou paquet documental dins `04-casos-us/UC-011/`; no merge massiu de #222 |
| UC011-P3 | Alta | Cap evidència acreditada d'originals reals, preflight `sif_pre`, material hash i lot real | NO-GO; executar només en entorn controlat amb custòdia privada |
| UC011-P4 | Alta | Activació prod requereix verificació d'actor/rol, secretes, release, aprovació, gate i cut-over | Mantenir PROD deshabilitat; executar prova E2E signada i fallades 403/409/422 |
| UC011-P5 | Mitjana | `original/` exposa mutacions per GET; no confondre amb `intranet/` ni amb producció | No modificar l'original; provar protecció del llegat i productors JS a sif_pre |
| UC011-P6 | Mitjana | UML històric etiqueta com ACTUAL classes encara no integrades i usa rutes antigues | Reconstruir diagrames distingint `main` de #222; veure `02-uml-actual-final-2026-10-09.md` |
| UC011-P7 | Alta | CI de #222 reporta fallades sense passos executats | Revisar runners; cap resultat vermell equival a fallada demostrada dels tests PHP, però tampoc a èxit |

## Comprovació de CI i límits de prova

El run [37808764554](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37808764554) mostra `conclusion=failure`, job `uc111-tests`, `runner_id=0`, `runner_name=""`, `steps=[]`, inici i final 08/10/2026 16:26:14–16:26:16 UTC. **Aquest job no ha executat proves UC-011.** Un altre run o un resultat històric verd de #132 no valida les correccions noves de #222.

**Proves realitzades en aquest paquet:** lectura i contrast estàtic de GitHub, metadades de PR, arbres, blobs i registres de CI. **NO EXECUTADES**: `php -l`, suites PHP/MySQL, aplicació de migració, proves HTTP, prova de custòdia amb fitxers reals i acceptació PROD. Sense fitxers/runtime ni BDs secrets reproduïbles en aquest entorn, no afirmar aquests resultats.

## Reorganització segura adoptada

- `original/`: conservar immutables els snapshots i SHAs; cap còpia sencera.
- `codi-drive/`: mantenir com a contrast/procedència; no certificar-les com a desplegades.
- `sif/`: conservar exactament on és; no moure ni duplicar; futurs canvis només en PR executable amb regressions.
- `intranet/`: conservar guard compartit existent; no incorporar-lo duplicat a altres UC.
- `web/`, `intranet-alumne/`, `intranet-tutor/`: sense fitxer exclusiu UC-011 justificat en aquest tall.
- `documentacio-pendent-validacio/`: preservar fitxa 3.0 i UML històrics, sense sobrescriure.
- `documentacio/04-casos-us/UC-011/`: nous artefactes contrastats del tall. No confondre documentació de candidat #222 amb implementació `main`.
- `00-control/`: els riscos de CI i migració continuen sota governança global; evitar registres duplicats per UC.

## Criteri de merge i lliurament

Aquesta branca només conté documents. Pot proposar-se per revisió documental sense habilitar cap mutació ni migració. **La UC no és entregable com a operativa productiva.** Per tancar #222: reconstruir una candidata petita sobre `main` recent, resoldre rutes i dependències, executar MySQL 8 + suites dirigides + preflight `sif_pre`, revisar el diff i només llavors considerar merge. No desplegar.

Enllaços: [PR #132](https://github.com/orgmeriemprismacat-del/verifactu/pull/132), [PR #222](https://github.com/orgmeriemprismacat-del/verifactu/pull/222), [README documental](../../README.md), [fitxa vigent d'aquest paquet](01-fitxa-i-tracabilitat-2026-10-09.md), [UML revalidat](02-uml-actual-final-2026-10-09.md).
