# UC-001 — Evidències, proves, riscos i criteris d'acceptació

**Data del tall:** 09/10/2026. **Main inspeccionat:** `3951b6a0d2e4513b7b65e92f855929c87371e8f8`. No hi ha accés comprovat a la BD de PREPROD ni a la instal·lació de PROD en aquesta revisió.

## 1. Proves existents — separació d'estats

| Objectiu / ID | Prova present al repo | Verificació feta en aquesta auditoria | Execució sobre head actual | Criteri per passar a VERIFICAT |
| --- | --- | --- | --- | --- |
| T001-01 Auth HMAC i rol | `sif/tests/Integration/InvoiceIssueHttpEndpointTest.php`; `sif/tests/Unit/InternalInvoiceIssue{ScopeResolver,PayloadPolicy}Test.php` | Presència i implementació endpoints inspeccionades | **NO EXECUTADA** | Runner PHP, resultat detallat, negativa de rol/anti-replay i logs sanejats |
| T001-02 Validador i AEAT natiu prohibit | `sif/tests/Unit/InvoicePayloadValidatorTest.php` | `InvoicePayloadValidator::validate` inspeccionat | **NO EXECUTADA** | Tests positius/negatius i rollback |
| T001-03 Idempotència mateix key, fingerprint i payment | `sif/tests/Integration/IssueInvoiceTest.php`; `PayloadIdempotencyFlowTest.php` | Branch d'InvoiceService i guard payment inspeccionats | **NO EXECUTADA** | MySQL 8: repetició, payload canviat, payment absent i assignació desviada |
| T001-04 F-107 any fiscal | `sif/tests/Unit/FiscalYearResolverTest.php` i `IssueInvoiceTest.php` | Classe i test del canvi d'any inspeccionats | **NO EXECUTADA** | UTC/Madrid, any acadèmic antic, rectificativa any nou, 31/12 durant transacció |
| T001-05 F-112 mapper central | `sif/tests/Integration/IssueInvoiceTest.php` (`testQualifiedEnvironmentBuildsOfficialSnapshotServerSide`) | Absència de `sealAndMap` en `InvoiceService` i ús de `FiscalSnapshotFactory` inspeccionats | **NO EXECUTADA** | Snapshot AEAT server-side, SHA i fail-closed amb identitat incompleta |
| T001-06 F-114 coverage comercial | `sif/tests/Integration/IssueInvoiceTest.php` | `assertCommercialCoverageAvailable` i SQL `findBySource ... FOR UPDATE` inspeccionats | **NO EXECUTADA** | 2 transaccions concurrents, keys diferents, 1 sola cobertura, seqüència no consumida per conflicte, lifecycle legítim |
| T001-07 Línia comercial i import | `sif/tests/Integration/IssueInvoiceTest.php` | `assertOperationLineMaterialization` inspeccionat | **NO EXECUTADA** | Rebutjar línia d'altra operació i import divergents amb rollback |
| T001-08 Payment inicial i traça | `sif/tests/Integration/IssueInvoiceTest.php` | `requiredInitialPaymentMovementDate`, append auditoria i projection localitzats | **NO EXECUTADA** | Payment correcte, falta de data, audit event, operational event, no duplicats |
| T001-09 F-115 cutover llegat | `sif/tests/Integration/LegacyInvoiceMutationGuardBoundaryTest.php` | Preflight comprova els dos flags en entorn qualificat | **NO EXECUTADA** | E2E 409 en mutació d'una factura SIF, fail-closed 503 si consulta no disponible, permís denegat, legacy no cobert |
| T001-10 F-116 verificador read-only | `sif/tests/Integration/InvoiceIssuePreproductionVerificationTest.php` | Verificador inspeccionat; exigeix UUID, valida registre/control/cua/hash/any | **NO EXECUTADA** | Factura real del canal, `verify-invoice-issue-preproduction.php UUID_FACTURA`, JSON signat/custodiat i sense dades privades |
| T001-11 UI intranet i integracions | `InvoiceQueryServiceTest`, proves UC-004/005/007 i adaptadors | Diffs estàtics parcials; el JS de consulta desenvolupat elimina edició al modal i botó d'anul·lació dels resultats legacy | **NO EXECUTADA** | Inventari d'altres possibles consumidors AJAX, navegador, CSRF, guard, rols, retries i regressió UI a preproducció |
| T001-12 AEAT i postcommit | `sif/scripts/go-no-go-preproduction.php` i suite AEAT | Worker/cua tractats com a component separat a UML | **NO EXECUTADA** | Registre encadenat, transport, evidència d'intent/resposta i incidència per estat remot incert |

**Important:** el test `FiscalYearResolverTest` inspeccionat conté `testUsesEuropeMadridIssueYear` i `testRejectsAcademicOrCallerYearDifferentFromIssueYear`. És evidència de **prova escrita**, no d'execució.

## 2. Investigació CI de GitHub Actions

- `main@3951b6...` → run [37870888932](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37870888932), `UC-111 integration verification`: `failure`; únic job `uc111-tests` amb **`steps: []`**, durada ~2 s. A més, no és una suite UC-001.
- PR #229, head `bc8a7771726a80877e1ad5d02d027cafa2f0db4c` → run [37808056050](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37808056050), `SIF PHP MySQL tests`: `failure` però el job `sif-tests` exposa **`steps: []`**, ~2 s.
- Hi ha altres fallades similars en workflows contemporanis. Aquestes evidències **no proven una regressió PHP** ni **proven que la suite s'hagi executat**. Estat: `CI_BLOCKED / NO_TEST_EXECUTION_EVIDENCE`.
- No s'ha executat ni es declara aquí cap test unitari/integració en MySQL 8, ni una prova de navegador, ni E2E de PREPROD. Les proves històriques dels PR #114/#145 no validen per si soles `main` al 09/10.

**Acció de desbloqueig:** investigar assignació del runner, permisos, disponibilitat, quota i logs reals d'Actions; quan funcioni, reexecutar el head final de la nova PR i la suite SIF PHP/MySQL 8. Diferenciar fallo d'infraestructura, validació sintàctica i regressió de codi.

## 3. Runbook d'acceptació — sense emetre factures de prova indiscriminadament

1. **CI i MySQL 8:** preparar BD efímera/migracions controlades, executar tests SIF incloent T001-01..T001-10, conservar command line, SHA, exit code, logs sanejats i eventuals fallades.
2. **Readiness:** en entorn real de preproducció executar `php sif/scripts/preflight-invoice-issue.php` i `php sif/scripts/go-no-go-preproduction.php`, amb identitat AEAT completa, flags `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1` i `SIF_UC007_QUERY_ENABLED=1`. No publicar secrets, NIF ni dades personals als informes.
3. **E2E autoritzat:** utilitzar una operació comercial real de preproducció amb dades de prova controlades, via el seu canal, que emeti una factura. Registrar UUID intern, SHA, channel, versió desplegada i correlació en un magatzem d'evidències restringit.
4. **Verificador read-only:** executar `php sif/scripts/verify-invoice-issue-preproduction.php UUID_FACTURA` amb UUID real. Conservar JSON sanejat; els booleans de número/any, ALTA, control, cua, hash de snapshot i hash de cadena han de ser veritables.
5. **Repeticions i conflictes:** mateixa key mateix payload → reús; mateixa key amb payload materialment diferent → 409; dues operacions amb mateix origen → conflicte si la regla comercial ho considera cobertura duplicada.
6. **Cutover llegat:** provar mutacions SIF des del navegador intranet i mostrar que s'aturen amb 409, mentre el llegat sense cobertura segueix el seu circuit legítim. Fallada de consulta SIF amb flag de seguretat activat ha de fallar tancada.
7. **Acceptació fiscal i documental:** verificar trajecte AEAT, evidència remota sense reenviaments cecs, estat de document/QR i cadena; responsable operatiu aprova només després dels gates.

Aquest runbook és **instrucció pendent**, no constància d'execució.

## 4. Riscos, bloquejos, seguiment

| ID | Risc / dependència | Estat i acció |
| --- | --- | --- |
| R-01 | #229 és PR draft divergent (319 ahead / 176 behind vs main); inclou 151 fitxers i dominis no UC-001 | **BLOQUEJADA per merge**; #207/#225/#226/#244 ja integrades per vies petites. No fer merge de #229 ni reconstruir canvis ja integrats |
| R-02 | Producció podria tenir codi diferent de `main` i de `codi-drive` | **NO VERIFICAT**; exigir manifest per aplicació i evidència de desplegament |
| R-03 | Coverage comercial no universal per variants sense `uuid_operation` | **PENDENT**; especificació per caller/UC i tests de concurrència |
| R-04 | Guard llegat dependent de flags i proxies desplegats | **PENDENT E2E**; no promocionar endpoints sense dependències |
| R-05 | CI marca failure amb zero steps | **BLOQUEIG CI**; investigar runner i reexecutar |
| R-06 | Immutabilitat i confidencialitat d'`original/` i `codi-drive/` | **Preservada en aquesta branca**; no copiar secrets, adjunts o dades personals |
| R-07 | Documents històrics contenen conclusions `#207 pendent` o `F-107 pendent` ja superades per fusions | **CORREGIT en aquesta capa canònica**; no reescriure els històrics |
| R-08 | UML no renderitzats ni contrastats amb tots els callers/esquemes | **PARCIAL**; documentar com a inspecció del core, no verificar E2E |
| R-09 | Divergències o nous PR compartits que modifiquin `InvoiceService` / `InvoiceRepository` | **PENDENT**; comparar cada PR contra main i revalidar quan canviï SHA |

## 5. Decisions d'integració

- Aquesta branca només crea nous artefactes dins `documentacio/04-casos-us/UC-001/`.
- **No modifica** `original/`, `codi-drive/`, `sif/`, `intranet/`, `web/`, `intranet-alumne/`, `intranet-tutor/` ni `documentacio-pendent-validacio/`.
- No substitueix la feina dels PR fusionats; no fusiona ni tanca PR alienes; no desplega res.
- Aquesta PR documental es pot revisar i fusionar **només si** el diff es limita als nous fitxers de la UC-001 i no té conflictes amb el `main` del moment.
- **Criteri d'entrega UC-001:** fitxa + traçabilitat + UML contrastats, tests reals del head, coverage funcional dels canals declarats, evidències E2E i manifest de versió desplegada. Avui només hi ha **paquet documental/inspecció estàtica**, per tant `PARCIALMENT_VALIDADA / PRODUCTION_NO_GO`.

## 6. Actualització de proves de la frontera d'intranet (lots #281, #283 i 06)

Després de la fotografia inicial de `main@3951b6a`, les PR **#281 i #283** van fusionar quatre helpers i els seus tests. L'evidència declarada és **13/13 + 23/23 = 36/36 proves locals** en PHP CLI 8.4.24 sobre autorització i guard amb client simulat; **no** acredita execució del client HTTP real, MySQL, navegador ni CI del head. El nou [inventari d'accions i gate de cutover (06)](06-consumidors-ajax-i-gate-cutover-2026-10-09.md) precisa **P-01..P-10 encara NO EXECUTADES**, incloent CSRF de sessió, GET/POST, rols, concurrència i regressió d'UC-005/007. **PROD NO VERIFICADA; NO-GO d'activació**.

## 7. Lot 4 — evidència local nova, sense atribuir execució al CI

| ID | Fitxer i prova | Execució acreditada | Límit / gate |
|---|---|---|---|
| T001-12 | `intranet/IntranetMutationCsrf.php` i `intranet/tests/test-uc001-intranet-mutation-csrf.php` | `php -l`: 2 PHP sense errors; **17/17 PASS** a PHP CLI 8.4.24 local; SHA de blob Git `6eba1e1...`, `61646c9...` comparats | **Només helper pur**; cap consumidor, HTTP, BD, E2E ni CI al head final. |

`intranet/tests/run-uc001-boundary.sh` incorpora lint i prova del lot 4, però **no s'ha executat el runner sencer** en aquesta revisió; els 36 PASS anteriors dels lots #281/#283 són evidència històrica, no reexecució. GitHub Actions a `main@eda2f15` job `uc111-tests` run `37875757277` falla amb `steps=[]` i runner buit; no se'n pot inferir la causa exacta ni acreditar proves del core. [Contracte i UML del lot](07-csrf-preparacio-i-integracio-2026-10-09.md).

## 8. Lot 5 — G-003 writer profund i gate de no-go

Inspectat `Intranet.php` desenvolupat al blob `daf685915414f923cec6becf07a20b127d52ee2f`: `guardarDadesFactura_Factures` (15024–15044) i `anularFactura` (15144–15406), `ConnexioWeb.php` `052103d...`, AJAX `9c460c5...`/`3b9828a...`. El gate estàtic constata **7 bloquejos de codi** i els guards SIF presents; riscos derivats de duplicació de numeració/retorn G-010/G-011. **No inferir incidents ni producció.**

`intranet/tests/test-uc001-legacy-writer-static-audit.php`: **15/15 PASS** sobre fixtures, PHP CLI 8.4.24, lint dels tres fitxers nou PASS, blob SHA Git verificats. `intranet/tests/check-uc001-legacy-writer-gate.php`: en fixture insegura → exit **2**, 7 bloquejos; en fixture estàticament neta → exit **3**, `NO_GO_PENDING_RUNTIME_VALIDATION`. Ni un exit 3 és aptitud de release. La CLI no ha analitzat localment el checkout privat complet en aquest lot, però la mateixa matriu s'ha contrastat sobre els quatre blobs reals via connector. CI, MySQL 8 amb sessions simultànies, HTTP, preproducció, deploy **NO EXECUTATS**. Dossier i UML [08](08-writers-concurrencia-i-gate-2026-10-09.md).
