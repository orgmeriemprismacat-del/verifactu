# UC-003 — Reconciliació documental de fonts històriques #211 i #156

**Baseline del codi actual:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Naturalesa:** inventari per **presència de rutes exactes**, contrast selectiu de responsabilitats i mapa de validació; **no** s'han transplantat blobs ni reexecutat tests. Fonts: [PR #211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211), [PR #156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156), [issue #752](https://github.com/orgmeriemprismacat-del/verifactu/issues/752) i [issue #721](https://github.com/orgmeriemprismacat-del/verifactu/issues/721). Llegir [auditoria UC-003 24](24-auditoria-documental-i-tracabilitat-2026-10-29.md), [contracte actual 27](27-contracte-runtime-estats-i-recuperacio-2026-10-29.md) i [pla de prova 28](28-pla-acceptacio-i-evidencia-reproduible-2026-10-29.md).

## 1. Regla de classificació i resultats

S'han obtingut els **fitxers modificats** de cada PR i s'han comparat amb l'arbre complet de `main` al SHA indicat, sense aplicar patches.

| Font | Estat de PR verificat | Rutes modificades a la PR | Mateixa ruta present a main | Mateixa ruta absent de main |
|---|---|---:|---:|---:|
| [#211](https://github.com/orgmeriemprismacat-del/verifactu/pull/211) · HEAD `0dad7c5fafd7e0a0c6becdae94e21fa0c290003c` | CLOSED / **NO MERGED** | 71 | 47 | 24 |
| [#156](https://github.com/orgmeriemprismacat-del/verifactu/pull/156) · HEAD `d254a2e569a8f4c1dcf26c68310a962c63de4c14` | CLOSED / **NO MERGED** | 37 | 26 | 11 |

**Què NO demostren els números:** una ruta present pot contenir un blob completament diferent del de la PR; una ruta absent pot tenir una substitució canònica; la mateixa funcionalitat pot estar implementada en una capa nova. Per tant, **47/71 i 26/37 no són percentatges de funcionalitat integrada**, ni les 24/11 rutes absents són necessàriament defectes. Les dues llistes se solapen; no sumar-les per deduir un nombre de tasques.

## 2. Classificació de les 24 rutes de #211 absents del mateix path de main

| Categoria | Rutes de #211 sense coincidència exacta a main | Equivalent o destí actual / qualificació | Acció |
|---|---|---|---|
| CI (1) | `.github/workflows/uc003-sif-checks.yml` | Hi ha tres workflows focals `uc003-cli-boundary.yml`, `uc003-redsys-guard-unit.yml`, `uc003-terminal-invariant.yml` a main; **no** són prova que s'executi la suite integral antiga | Comparar cobertura abans de decidir si cal un orquestrador |
| JS/còpia legacy (1) | `codi-drive/pay-prisma-cat-canvis-verifactu/js/mostrarEfectuarPagament.js` | `codi-drive/` és contrast, no destí operatiu. Productor d'intents i checkout pertanyen UC-063/014/015/016 | No copiar a runtime; comparar amb WEB canònic si el contracte de retorn exigeix un delta |
| Documentació històrica (8) | `documentacio/06-fitxes-funcionals/uc-003.md`; `documentacio/07-uml-integrat/uc-003-activitats-actual-final.md`; `uc-003-auditoria-tracabilitat-2026-10-03.md`; `uc-003-classes-actual-final.md`; `uc-003-inventari-codi-php-js-actual-final-2026-10-03.md`; `uc-003-processar-cobrament-redsys-asincron.md`; `uc-003-runbook-preproduccio-worker-cutover.md`; `uc-003-sequencies-actual-final.md` (tots aquests `uc-003-...` sota `documentacio/07-uml-integrat/`) | Dossier **canònic** [UC-003/README](README.md) i annexos 24–28; fitxes històriques conservades a `documentacio-pendent-validacio/` quan hi són. **No s'ha provat equivalència byte a byte ni de cada paràgraf.** | Recuperar només regles/evidències úniques després de lectura selectiva, mai clonar les fitxes antigues |
| DDL guard d'origen (1) | `sif/database/migrations/2026_10_07_000034_add_invoice_origin_guard.sql` | **Cap migració amb aquest mateix nom a main.** Codi actual diferent: `InvoiceBeforePaymentRedsysGuardRepository`, cobertura comercial, `fact_rels`, locks i handlers SIF. Això **no prova** substitució semàntica de la taula antiga | #721: contrastar DDL antic amb migracions actuals i acceptació UC-004/002/014 abans de qualsevol decisió |
| Infraestructura no aplicable de forma directa (2) | `sif/deploy/systemd/prisma-redsys-callback-worker.service.example`, `prisma-redsys-callback-worker.timer.example` | Hosting PAY desplegat per FTP, sense SSH/CLI confirmat per entorn; plantilles systemd d'una PR antiga no són un paquet admissible automàticament | Reutilitzar [ENVIRONMENTS](../../../sif/config/ENVIRONMENTS.md) i el paquet de desplegament real; verificar com s'executarà el worker, sense presumir cron/systemd |
| Verificador evidència bancària (2) | `sif/scripts/verify-redsys-callback-evidence.php`, `sif/src/Service/RedsysCallbackEvidenceVerifier.php` | Main té `RedsysSignedCallbackEvidenceRepository::archiveVerified/assertWorkerMaySettle`, `RedsysSignedCallbackReviewService`, preflight i inspecció; **no s'ha verificat** equivalència d'un verificador operatiu autònom | #752: comprovar asserts únics del verifier antic, no reinstaurar automàticament |
| Servei cobrament sobre factura coberta (1) | `sif/src/Service/RedsysCoveredInvoicePaymentService.php` | Main té [contracte pur](../../../sif/src/Service/RedsysCoveredInvoicePaymentContract.php), [handler CURS](../../../sif/src/Service/RedsysCourseSettlementHandler.php), `PaymentService` i assignacions; **no** és el mateix servei ni la mateixa signatura | #721: contrastar contracte `DS_ORDER/IDPAG/import/UUID`, N:M i recuperació amb l'orquestració actual |
| Tests històrics (8) | `RedsysCallbackEvidenceVerifierTest.php`; `RedsysCourseCandidateAssetTest.php`; `RedsysCourseCoveredInvoicePaymentTest.php`; `RedsysCoveredInvoiceWorkerContractTest.php`; `RedsysCrossVariantBeforePaymentGuardTest.php`; `RedsysMultiOriginCoveredInvoicePaymentTest.php`; `RedsysVariantCoveredInvoiceReuseTest.php` (a `sif/tests/Integration/`); `sif/tests/run-uc003-tests.php` | Main té proves Redsys de callback/worker/ingress/variants i runners focalitzats, però els 8 paths antics no existeixen; **no equival a cobertura exacta** d'aquells oracles | Mapejar mètode per mètode els oracles únics abans de qualificar T09/T13/T14 i la suite integrada |

**Suma comprovada:** 1 + 1 + 8 + 1 + 2 + 2 + 1 + 8 = **24 rutes**.

## 3. Les 11 rutes de #156 sense la mateixa ruta a main

- **7 documents** històrics que es solapen amb la categoria documental de #211: fitxa, activitats, auditoria, classes, inventari, cas d'ús integrat i seqüències.
- **1 migració diferent** `sif/database/migrations/2026_10_04_000033_add_invoice_origin_guard.sql`: no donar per equivalent al `2026_10_07_000034...` de #211 ni a cap mecanisme actual només pel nom del guard.
- **1 servei** `RedsysCoveredInvoicePaymentService.php`: solapament amb #211.
- **2 tests** `RedsysCourseCoveredInvoicePaymentTest.php` i `RedsysCoveredInvoiceWorkerContractTest.php`: solapament amb #211.

**Suma:** 7 + 1 + 1 + 2 = **11**. El contrast per rutes és d'existència exacta, no de contingut ni d'absorció.

## 4. Decisions documentals concretes i pendents de propietari

| Requisit procedent de fonts històriques | Codi/prova actual relacionats | Estat del contrast | Owner / següent comprovació |
|---|---|---|---|
| Cap fals `PROCESSED` sense resultat complet i fencing | `RedsysCallbackWorker`, `RedsysCallbackQueueRepository`, `RedsysWorkerResultClassifier`; integracions #587/#602/#994/#1014/#1043/#1112 | **Equivalència funcional acotada contrastada en codi actual**, però no executada sobre MySQL en aquesta auditoria | UC-003 / [#1135](https://github.com/orgmeriemprismacat-del/verifactu/issues/1135) |
| Lectura de mateixa `DS_ORDER` en col·lació insensible | `RedsysNotificationRepository::findByDsOrder`, runner d'#1112 | Protecció binària **integrada**; la col·lació física de l'entorn no es dedueix del codi | UC-003 / #1135 |
| Invariant «un CHARGE per rebut i N assignacions» | `RedsysCourseSettlementHandler`, `PaymentRepository`, serveis PACK/GRUP; `payment_allocation` | **Parcialment contrastat per lectura:** cada variant ha de demostrar idempotència i origen; cap supòsit de factura única global | UC-002/004/014/015/016/088 + #368 |
| Reutilització d'una factura UC-004 i import no cobert | `RedsysCoveredInvoicePaymentContract`, handler CURS, `CommercialCourseInvoiceCoverageRepository` | Contracte pur i camí actual presents; **no afirmar** que el servei antic estava completament absorbit | UC-004, UC-002 i #721 |
| Proves variants i multiorigen de #211 | Tests actuals `RedsysCourse*/Pack*/Group*/Usoc*`; absents 8 paths històrics | **Cobertura d'oracles no verificada** per falta de comparació mètode a mètode i execució real | UC-014/015/016 + #752 |
| Custòdia i revalidació de callback abans de liquidar | `SignedCallbackEvidenceRepository`, `SignedCallbackReviewService`, `RedsysIngressRecoveryTest` | Mecanisme d'ingrés modern identificat; verificador standalone antic **no contrastat** | UC-003/051/052 + #752 |
| Health i operació | `inspect-redsys-callback-queue.php`, `preflight-redsys-callback-queue.php`, `verify-redsys-callback-queue-health.php` | Eines a main, però **sense execució operativa certificada** ni equivalència total amb #211 | UC-052 i #1135 |
| Timer systemd, secrets PRE, frontend candidat | Plantilles de config actuals, manifest PAY, `sif/config/ENVIRONMENTS.md` | La presència del codi actual no implica que la infraestructura antiga sigui necessària ni desplegada | Release/UC-063/014; no moure fitxers |

## 5. Contrast nominal dels oracles de test històrics (sense executar)

Per al detall de cada prova, veure [30 — H01–H32 amb mètode exacte, relleu i límit d'acceptació](30-matriu-32-oracles-historics-vs-main-2026-10-29.md). La matriu 30 no presumeix equivalències no provades.

A la PR #211 hi ha **7 fitxers de tests d'integració absents per ruta a main**, amb **32 mètodes `test*`** inspeccionats en els fitxers del HEAD històric. El vuitè path absent de la categoria tests és el runner agregador `run-uc003-tests.php`. Aquests 32 mètodes **no** es poden sumar al recompte de tests actuals, ni considerar PASS. Les referències actuals de la taula s'han extret del codi de test de `main@6a92f061...`.

| Test a #211 | Mètodes antics | Relleus o oracles semblants identificats a main | Grau de cobertura acreditable |
|---|---:|---|---|
| `RedsysCallbackEvidenceVerifierTest` | 4 | `RedsysSignedCallbackEvidenceTest` (8 mètodes), `RedsysIngressRecoveryTest` (4), `RedsysCallbackTest`, journal signat | **PARCIAL**: custòdia i ingress/review sí; reconstrucció completa `PROCESSED → factura/orígens` i auditoria standalone read-only encara sense equivalència acreditada |
| `RedsysCourseCandidateAssetTest` | 1 | Tests de frontera de checkout `RedsysCourseCutoverBoundaryTest` i retorn de la UC-014, no comparats mètode a mètode | **NO VERIFICABLE** per UC-003; propietari WEB/UC-014 |
| `RedsysCrossVariantBeforePaymentGuardTest` | 4 | `RedsysPackInvoiceServiceTest` (5), `RedsysGroupInvoiceServiceTest` (4), `RedsysUsocInvoiceServiceTest` (5), `InvoiceBeforePaymentRedsysGuardRepository` | **PARCIAL**: proves actuals de variants presents, però no equivalència del guard transversal de factura UC-004 ni dels preflights originals |
| `RedsysCoveredInvoiceWorkerContractTest` | 2 | `RedsysCourseSettlementHandlerTest` (6), `RedsysCoveredInvoicePaymentContractTest` (6), wiring actual del CLI | **PARCIAL**: nova arquitectura, no existeix el `CoveredInvoiceResolver` antic; provar contracte actual, no restaurar constructors obsolets |
| `RedsysCourseCoveredInvoicePaymentTest` | 12 | `RedsysCourseSettlementHandlerTest` (6), `RedsysCoveredInvoicePaymentContractTest` (6) | **PARCIAL**: fraccions, import/idempotència i validació de payload representats; **mutex real READ COMMITTED UC-004 + cobrament** i equivalència de tots els 12 casos requereixen execució/confrontació |
| `RedsysVariantCoveredInvoiceReuseTest` | 3 | `RedsysGroupWorkerEndToEndTest` (1), `RedsysPackWorkerEndToEndTest` (1), `RedsysUsocWorkerEndToEndTest` (17) | **PARCIAL**: replay de variants sí, però prova antiga de **reutilitzar factura UC-004 multi-origen** per PACK/GRUP/USOC no queda certificada amb aquests títols |
| `RedsysMultiOriginCoveredInvoicePaymentTest` | 6 | `RedsysCourseSettlementHandlerTest` i contractes de cobertura del ledger; proves actuals N:M d'altres UC | **NO VERIFICABLE** equivalència de sis casos negatius: orígens parcials/dividits, línies extra, imports per inscripció i factura completament cobrada |

**Recompte validat:** 4 + 1 + 4 + 2 + 12 + 3 + 6 = **32**. Només és recompte de signatures de mètodes, **no** de PASS, ni és garantia que cadascun sigui independent o executable amb l'esquema actual.

### Criteri de triatge dels oracles antics

1. **Retenir requisit, no fitxer:** classificar si la conducta antiga continua aprovada (especialment N:M, factura UC-004, import exacte i concurrència).
2. **Provar oracle actual equivalent:** localitzar test actual i mètode concret; comparar fixtures, SQL, punt d'injecció i assercions, no només nom de classe.
3. Si falta un oracle indispensable, assignar-lo a UC-002/004/014/015/016/088, **sense** copiar la implementació històrica al worker actual.
4. Documentar execució real amb SHA, MySQL TEST aïllat, concurrència i dades fictícies; `TestDatabase::fresh` no és executable segur sobre DEV/PRE/PROD.

**Límit:** aquest contrast és per signatures de tests i classes correlacionades; no s'han executat tests ni reconstruït el comportament antic de tots els 32 mètodes a partir de fixtures. Per això les files marcades PARCIAL o NO VERIFICABLE continuen com a dependència documental i de QA.

## 6. Criteri de tancament de #721 / #752

Les issues **no** s'han tancat. Un tancament justificat ha de deixar, per cada requisit històric distint, una de les quatre etiquetes: **(A) implementat i provat a main amb codi i oracle equivalents; (B) substituït per contracte aprovat i provat; (C) deliberadament no aplicable amb justificació; (D) pendent amb propietari i prova**. La coincidència del nom d'un fitxer, una PR tancada o el recompte d'arbre no són evidències suficients.

Com a primer pas de reconciliació, aquesta matriu substitueix el genèric «69 deltes pendents» de la issue #752 **només per a l'inventari documental de rutes**; no pretén esborrar ni resoldre els deltes de contingut. Les files de codi a main que coincideixen de ruta **no** s'han comparat encara blob a blob amb tota la font històrica.

**Conclusió:** la documentació de la font històrica ja té un mapa verificable sense reintroduir arquitectura obsoleta. **Cobertura funcional de les 71/37 modificacions: no certificada**; integració de branques originals i desplegament no autoritzats.
