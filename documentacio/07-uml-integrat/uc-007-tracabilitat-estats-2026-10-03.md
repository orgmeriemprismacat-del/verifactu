# UC-007 · Matriu de traçabilitat i estats — revalidada 2026-10-08

## 1. Criteri d'estat

- **DOCUMENTAT**: contracte/diagrama/traça presents.
- **IMPLEMENTAT MAIN**: el codi ja existeix a `main` revalidat.
- **IMPLEMENTAT PR #219**: correcció incorporada a `audit/uc-007-tancament-2026-10-08`, encara pendent de merge.
- **PASS CI HISTÒRIC**: existeix evidència PASS en una execució anterior, però no equival a certificar el head actual.
- **TEST PRESENT / CI INFRASTRUCTURE BLOCKED**: el test existeix al PR, però GitHub Actions no arriba a executar cap step; no hi ha PASS/FAIL funcional del head.
- **RUNTIME PENDENT**: requereix navegador, rols, BD/storage o feature flags de test/preproducció.
- **PENDENT FINAL**: funcionalitat deliberadament fora del tall actual.

## 2. Matriu requisit → codi → UML → evidència

| Requisit / invariant | Codi | UML | Prova/evidència | Estat |
| --- | --- | --- | --- | --- |
| UUID és identitat canònica | validator/repository/query service + deep link | S1-S3, F02 | `InvoiceQueryServiceTest` + `Uc007IntranetBoundaryTest` | IMPLEMENTAT · PASS CI INICIAL |
| Consulta SIF no muta fiscal/econòmic | `InvoiceReadRepository` + `InvoiceQueryService` | S2 | test de zero mutació | IMPLEMENTAT · PASS CI INICIAL |
| Descàrrega llegada UC-007 no muta `generada` | `generaFactura(...,$marcaGenerada)` + `descarregaFactura.php` | S8, F07 | `testLegacyDownloadDoesNotMutateGeneratedMarker` | CORREGIT · CI HEAD FINAL PENDENT |
| Criteris whitelist/exactes | `InvoiceQueryCriteriaValidator` | S1/F02 | query tests + source type/id errors | IMPLEMENTAT · PASS BASE + AMPLIACIÓ CI PENDENT |
| Cerca per inscripció pot retornar múltiples UUID | repository/query service | S3/F02 | test múltiple `SOURCE_TYPE=INSCRIPCIO` | IMPLEMENTAT · CI HEAD FINAL PENDENT |
| Actor/rol no ve del navegador | sessió refrescada + `SifAuthenticatedActor` + HMAC | classes/S1 | `InternalApiAuthenticatorTest` + boundary | IMPLEMENTAT · PASS CI INICIAL |
| Rol intern resol FULL/MINIMAL fail-closed | `InternalInvoiceScopeResolver` | classes/S1 | `InternalInvoiceScopeResolverTest` | IMPLEMENTAT · CI HEAD FINAL PENDENT |
| Projecció MINIMAL no exposa fiscal/document | `ResolvedInvoiceVisibilityPolicy` | classes/S2 | `ResolvedInvoiceVisibilityPolicyTest` | IMPLEMENTAT · PASS CI INICIAL |
| Estat factura/cobrament/AEAT separat | read model | S2/F05 | query service tests | IMPLEMENTAT · PASS CI INICIAL |
| Original/rectificativa i pagaments separats | read repository | S2 | `testViewKeepsPaymentsAndRectificationAsSeparateRelations` | IMPLEMENTAT · PASS CI INICIAL |
| Metadata document no exposa path/hash físic | `findDocumentMetadata` | S2/S5 | service/boundary | IMPLEMENTAT · VERIFICAT ESTÀTICAMENT |
| Bytes només via UC-080 | `sifDocument.php` + document endpoint/service | S5/F07 | `InvoiceDocumentAccessServiceTest` | IMPLEMENTAT · CI HEAD FINAL PENDENT |
| Hash abans de stream | `PrivateDocumentStore::readVerified` | S5 | bytes correctes + hash mismatch | IMPLEMENTAT · CI HEAD FINAL PENDENT · ENTORN REAL PENDENT |
| Path fora de `SIF_DOCUMENT_ROOT` denegat | `PrivateDocumentStore` | S5 | PATH_OUTSIDE_STORAGE | IMPLEMENTAT · CI HEAD FINAL PENDENT |
| Accés document auditat | `FiscalDocumentAccessRepository` | S5 | ALLOWED/DENIED/FAILED | IMPLEMENTAT · CI HEAD FINAL PENDENT · ENTORN REAL PENDENT |
| AL-16 deep link UUID | dos JS canònics | S3/AL-16 | boundary | CORREGIT · PASS CI INICIAL |
| AL-17 modal SIF | `alumnes-mostrar-alumne.js` | S4/AL-17 | boundary | IMPLEMENTAT · E2E PENDENT |
| AL-18 usa UC-080 quan és SIF | student JS + `sifDocument.php` | S9/AL-18 | boundary/static | IMPLEMENTAT · E2E PENDENT |
| Una sola implementació UC-007 per pàgina | includes PHP | classes/inventari | boundary | CORREGIT · PASS CI INICIAL |
| Flag UI buit eliminat | pàgines PHP | F01 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| Fallback cerca no envia DNI/email per query string | JS + 3 wrappers legacy | S6/F02-F04 | boundary POST/same-origin | CORREGIT · CI HEAD FINAL PENDENT |
| Fallback limita candidats i longituds | wrappers legacy | S6/F02-F04 | validació server-side | CORREGIT · CI HEAD FINAL PENDENT |
| DNI/correu no es trunca silenciosament a 200 inscripcions | `sifFactures.php::enrollmentIdsByIdentity` | S1/F02 | LIMIT 201 + >200 → 422 + boundary | CORREGIT · CI HEAD FINAL PENDENT |
| F02 inicialitza estat de cerca | `Intranet::buscarUsuaris_Factures` | F02 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| F02 delimitador DNI/CIF estable | `buscarUsuaris_Factures` | F02/F03 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| F04 títol de cerca escapat | `mostrarTotesFacturesUsuari_Factures` | F04 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| F05 FACTURA_RELACIONADA immutable al wrapper | `guardarDadesFactura_Factures.php` | S7/F05 | inspecció + guard | IMPLEMENTAT · VERIFICAT ESTÀTICAMENT |
| F06 preview/PDF escapa valors de BD | `Intranet::generaFactura` | S8/F06 | boundary escaping | CORREGIT · CI HEAD FINAL PENDENT |
| F07 download és POST i lectura | JS + `descarregaFactura.php` | S8/F07 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| Guard llegat bloqueja factura SIF quan UC-007 està actiu | `SifLegacyInvoiceMutationGuard` | S7/S8 | boundary | CORREGIT · CI HEAD FINAL PENDENT |
| Paginació modal llegat conserva handlers | student JS | AL-17 | boundary | CORREGIT · PASS CI INICIAL |
| Errors d'anul·lació apareixen al modal correcte i sense logs de dades | invoice JS | F04/F05 adjacent | inspecció JS | CORREGIT · CI HEAD FINAL PENDENT |
| Feature flags fallen explícitament | bridges SIF | S1/S5 | static/runtime | IMPLEMENTAT · RUNTIME PENDENT |
| Canals externs alumne/empresa | UC-102/126 | classes FINAL | — | PENDENT FINAL |
| Retirada fallback llegat | — | FINAL activitats | — | PENDENT FINAL |

## 3. Evidència CI

El primer run auditat del PR #135 va executar **921 tests PASS i 6 FAIL globals**. Les proves UC-007 que existien en aquell head —query read-only, policy FULL/MINIMAL, HMAC/anti-replay, CLI query i `Uc007IntranetBoundaryTest` inicial— consten PASS. Les sis fallades observades eren PACK/Redsys i no corresponien a fitxers modificats per aquell diff.

El `main` base ja tenia workflows SIF en `failure`; no s'afirma que fossin exactament les mateixes sis assertions. Evidència detallada: [05-evidencia-ci-uc-007-pr135-2026-10-03.md](05-evidencia-ci-uc-007-pr135-2026-10-03.md).

Les correccions i proves incorporades després del primer run s'han de validar amb el **head final** abans de promocionar-les a PASS CI.

## 4. Runtime que continua pendent

- rols reals FULL/MINIMAL i revocació de sessió;
- AL-16/17/18 al navegador;
- cache-busting dels assets canònics;
- storage privat real, permisos de filesystem i hashes reals;
- feature flags per entorn;
- regressió amb dades històriques complexes;
- comprovació que una factura llegada amb `generada IS NULL` continua NULL després d'una descàrrega UC-007;
- retirada definitiva del fallback.

### Auditoria del rol efectiu

- `InternalInvoiceScopeResolver` conserva `invoice_scope_role`.
- UC-080 grava aquest rol efectiu a `fiscal_document_access.ACTOR_ROLE`.
- Un actor `SUPORT + FACTURACIO` amb FULL per `FACTURACIO` queda auditat com `FACTURACIO`.

## 5. Revalidació contra el main vigent — 2026-10-08

**Base `main` actual del PR #219:** `8beb42d9582febcaacebf6aea1b50a69f8478c92`.

La taula de la secció 2 conserva el valor històric del PR #135. Per al tancament actual preval aquesta matriu.

| Requisit / invariant | Implementació actual | Evidència automatitzada present | Estat 2026-10-08 |
| --- | --- | --- | --- |
| UUID és identitat canònica | validator + repository + query + deep links current-origin | InvoiceQueryServiceTest, Uc007IntranetBoundaryTest | IMPLEMENTAT · TEST PRESENT · E2E PENDENT |
| consulta SIF no muta fiscal/econòmic | InvoiceReadRepository + InvoiceQueryService | query tests | IMPLEMENTAT · PASS HISTÒRIC · CI ACTUAL NO ACREDITAT |
| criteris whitelist/exactes | InvoiceQueryCriteriaValidator | query tests | IMPLEMENTAT · TEST PRESENT |
| actor/rol no ve del navegador | sessió refrescada + SifAuthenticatedActor + HMAC | InternalApiAuthenticatorTest, boundary | IMPLEMENTAT · TEST PRESENT |
| HMAC + timestamp + anti-replay | InternalApiAuthenticator | testAuthenticatesSignedRequestAndRejectsReplay | IMPLEMENTAT · TEST PRESENT · SECRET/CLOCK REAL PENDENT |
| FULL/MINIMAL fail-closed | InternalInvoiceScopeResolver + ResolvedInvoiceVisibilityPolicy | scope + visibility tests | IMPLEMENTAT · TEST PRESENT · ROLS REALS PENDENTS |
| rol que concedeix scope queda traçat | invoice_scope_role | scope + document access tests | IMPLEMENTAT · TEST PRESENT |
| estat factura/cobrament/AEAT separat | InvoiceQueryService read model | query tests | IMPLEMENTAT · TEST PRESENT |
| flags de classificació de lectura | is_before_payment, is_rectificative, is_rectified_original, is_historical | InvoiceQueryServiceTest | IMPLEMENTAT · TEST PRESENT |
| relacions directes | findRelations() | query tests | IMPLEMENTAT · TEST PRESENT |
| relacions de rectificativa heretades fins a l'original arrel | `findResolvedRelations()` + `rectifiedAncestorUuids()` + RECTIFIED_ORIGIN | `InvoiceQueryServiceTest`, inclòs A→R1→R2 | IMPLEMENTAT PR #219 · TEST PRESENT · DADES REALS PENDENTS |
| VISIBLE_ALUMNE no és autorització | policy server-side conserva atribut sense confiar-hi | query/policy + contractes relacionats | IMPLEMENTAT · TEST PRESENT |
| navegació original ↔ rectificatives | alumnes-factura.js torna a view(UUID) | Uc007IntranetBoundaryTest | IMPLEMENTAT · TEST PRESENT · E2E PENDENT |
| una sola implementació /alumnes/factura/ | alumnes-factura.js?ver=1.8; duplicat retirat | Uc007IntranetBoundaryTest | CORREGIT · TEST PRESENT |
| asset fitxa alumne canònic | alumnes-mostrar-alumne.js?ver=2.2 | Uc007IntranetBoundaryTest | CORREGIT · TEST PRESENT |
| UC-042 no intercepta clic UC-007 | alumnes-mostrar-alumne-economica-sif.js?ver=1.2 sense router de factura | StudentEconomicMostrarAlumneBoundaryTest | IMPLEMENTAT · TEST PRESENT · E2E COMBINAT PENDENT |
| AL-16 deep link no salta d'entorn | window.location.origin + /alumnes/factura/#/uuid/... | boundary | IMPLEMENTAT · TEST PRESENT |
| AL-17 resol 1/N/NO_SIF | view_by_enrollment | boundary + codi bridge | IMPLEMENTAT · E2E PENDENT |
| AL-18 SIF usa UC-080 | sifDocument.php | boundary/document tests | IMPLEMENTAT · STORAGE REAL PENDENT |
| metadata UC-007 no exposa path/hash físic | findDocumentMetadata() | query/boundary | IMPLEMENTAT · VERIFICAT ESTÀTICAMENT |
| UC-080 exigeix FULL | ResolvedDocumentAuthorizationPolicy | InvoiceDocumentAccessServiceTest | IMPLEMENTAT · TEST PRESENT |
| path queda dins storage privat | PrivateDocumentStore | document test | IMPLEMENTAT · TEST PRESENT · FS REAL PENDENT |
| SHA-256 abans de stream | PrivateDocumentStore::readVerified() | document test | IMPLEMENTAT · TEST PRESENT · HASH REAL PENDENT |
| accés document ALLOWED/DENIED/FAILED | FiscalDocumentAccessRepository | document test | IMPLEMENTAT · TEST PRESENT · LEDGER REAL PENDENT |
| fallback legacy és consulta des de UC-007 | render server-side `readOnly=true` + defensa JS | `Uc007IntranetBoundaryTest` | IMPLEMENTAT PR #219 · TEST PRESENT |
| descàrrega legacy no muta generada | `generaFactura(..., true, false)` | boundary | CORREGIT · TEST PRESENT · DADA REAL PENDENT |
| cerca legacy amb PII és POST-only | 3 wrappers + same-origin | boundary | IMPLEMENTAT PR #219 · TEST PRESENT · COMPATIBILITAT PREPROD PENDENT |
| guard de mutacions s'activa amb UC-007 | `SifLegacyInvoiceMutationGuard::enabled()` | `LegacyInvoiceMutationGuardTest` | IMPLEMENTAT PR #219 · TEST PRESENT |
| paginació aplica limit després de policy | query service + repository OFFSET | `testSearchAppliesLimitAfterAuthorizationFiltering` | IMPLEMENTAT PR #219 · TEST PRESENT |
| FULL/MINIMAL solapats fallen tancat | `InternalInvoiceScopeResolver` | unit test + preflight | IMPLEMENTAT PR #219 · TEST PRESENT |
| document de zero bytes denegat | `PrivateDocumentStore` | `testEmptyDocumentFailsClosedAndIsAudited` | IMPLEMENTAT PR #219 · TEST PRESENT |
| gate SIF + gate intranet | dos preflights read-only | dos tests contractuals | IMPLEMENTAT PR #219 · EXECUCIÓ PREPROD PENDENT |
| PDF legacy temporal privat i concurrent | root privat + subdirectori aleatori per request | boundary | CORREGIT · TEST PRESENT |
| mutació fiscal no pertany a UC-007 | UC-074 classifica / UC-005 executa sota controls propis | contractes i tests UC-005/074 | FRONTERA IMPLEMENTADA · RUNTIME UC-005/074 PENDENT |
| canals externs alumne/empresa | UC-102/126 | — | PENDENT FINAL |
| retirada del fallback legacy | migració futura | — | PENDENT FINAL |

## 6. Evidència CI actual

L'evidència del PR #135 continua sent útil com a **evidència històrica**: en el primer run auditat hi havia 921 PASS i 6 FAIL globals, amb les proves UC-007 disponibles en aquell head en PASS.

Això **no certifica el PR #219 actual**. Sobre el head de codi `84679ed4de016a92be874305aabcb6ecea839214`, el workflow dedicat UC-007 run **#118** (`37795924183`) crea el job `uc007` (`113375230075`) però GitHub retorna `steps=null`/cap step executable i no proporciona logs del job.

La classificació és, per tant, **CI INFRASTRUCTURE BLOCKED / TESTS NOT STARTED**, no FAIL funcional UC-007. Evidència: [09-evidencia-ci-uc-007-pr219-2026-10-08.md](09-evidencia-ci-uc-007-pr219-2026-10-08.md).

Fins que una execució sobre el head d'entrega completi realment els passos, els PASS anteriors s'han de llegir com **PASS CI HISTÒRIC**, no com a certificació final.

### 6.1. Criteri de promoció a VERIFICAT

Per promocionar UC-007 a **VERIFICAT** cal conservar PASS, com a mínim, de:

- Uc007IntranetBoundaryTest;
- InvoiceQueryServiceTest;
- InvoiceQueryScriptTest;
- ResolvedInvoiceVisibilityPolicyTest;
- InternalInvoiceScopeResolverTest;
- InternalApiAuthenticatorTest;
- InvoiceDocumentAccessServiceTest;
- StudentEconomicMostrarAlumneBoundaryTest;
- LegacyInvoiceMutationGuardTest;
- InvoiceQueryPreflightScriptTest;
- InvoiceQueryIntranetPreflightScriptTest.

I, separadament, executar la matriu E2E/preproducció.

## 7. Pendents d'entrega que continuen oberts

1. CI reproduïble del head concret d'entrega.
2. E2E /alumnes/factura/ i AL-16/17/18.
3. FULL/MINIMAL i revocació de rol amb dades/configuració real.
4. HMAC/secrets/clock real.
5. `SIF_DOCUMENT_ROOT`, permisos, PDF/QR/XML i hashes reals.
6. Compatibilitat preproducció dels tres wrappers legacy ara POST-only.
7. Executar i conservar els dos preflights amb `ready=true`.
6. fiscal_document_access real.
7. regressió amb històriques, rectificatives i empresa/grup.
8. retirada del fallback legacy.
9. canals externs UC-102/126 si entren en l'abast de producció.

## 8. Estat global

**DOCUMENTAT + IMPLEMENTAT EN CODI + VERIFICACIÓ AUTOMATITZADA PARCIAL/AVANÇADA + RUNTIME/PREPRODUCCIÓ PENDENT.**

No marcar encara **IMPLEMENTAT I PROVAT / TANCAT EN PRODUCCIÓ**.

### 6.2. Execució PR #219 — 2026-10-08

- workflow UC-007 run `37705132789` sobre head `8ae97d4b8c107c672cdb4347648d09464bfe6acc`;
- job `113077574651`;
- conclusió GitHub: `failure`;
- passos retornats pel job: **0**;
- durada aproximada: 2 segons;
- mateix patró simultani en 7 workflows addicionals.

**Classificació:** `CI INFRASTRUCTURE BLOCKED / TESTS NOT STARTED`. No comptabilitzar aquesta execució com a FAIL de cap invariant UC-007.

### 7.1. Readiness executable

| Requisit | Codi | Evidència | Estat |
| --- | --- | --- | --- |
| preflight de readiness UC-007/080 | `sif/scripts/preflight-invoice-query.php` | `InvoiceQueryPreflightScriptTest` | IMPLEMENTAT · EXECUCIÓ PREPROD PENDENT |
| preflight no muta dades ni fitxers | mateix script | test contractual de patrons prohibits | IMPLEMENTAT · TEST PRESENT |

### 7.2. Neteja i protecció de la superfície legacy

| Requisit | Codi | Evidència | Estat |
| --- | --- | --- | --- |
| override `alumnes-mostrar-alumne-sif.js` absent | fitxer retirat | `Uc007IntranetBoundaryTest` | CORREGIT · TEST PRESENT |
| JS canònic sense anul·lació legacy executable | `alumnes-factura.js` | `Uc007IntranetBoundaryTest` | CORREGIT · TEST PRESENT |
| JS canònic sense helpers morts d'edició | `alumnes-factura.js` | `Uc007IntranetBoundaryTest` | CORREGIT · TEST PRESENT |
| guard legacy s'activa amb UC-007 | `SifLegacyInvoiceMutationGuard::enabled()` | `LegacyInvoiceMutationGuardTest` | CORREGIT · TEST PRESENT |

### 7.3. Coherència de cerca i scope

| Requisit | Codi | Evidència | Estat |
| --- | --- | --- | --- |
| limit després de policy | `InvoiceQueryService::search()` + repository OFFSET | `testSearchAppliesLimitAfterAuthorizationFiltering` | CORREGIT · TEST PRESENT |
| `has_more` sobre resultats autoritzats | mateix flux | mateix test | CORREGIT · TEST PRESENT |
| FULL/MINIMAL sense solapament | `InternalInvoiceScopeResolver` | `InternalInvoiceScopeResolverTest` | CORREGIT · TEST PRESENT |
| solapament detectat abans de rollout | `preflight-invoice-query.php` | `InvoiceQueryPreflightScriptTest` | IMPLEMENTAT · PREPROD PENDENT |

### 7.4. Frontera legacy de consulta

| Requisit | Codi | Evidència | Estat |
| --- | --- | --- | --- |
| fallback legacy server-side read-only | `Intranet.php` + wrappers amb `readOnly=true` | `Uc007IntranetBoundaryTest` | CORREGIT · TEST PRESENT |
| cerca legacy sense PII a query string | 3 wrappers POST-only | `testLegacySearchKeepsPersonalDataOutOfUc007QueryStrings` | CORREGIT · TEST PRESENT |
| GET rebutjat als wrappers UC-007 | mateixos wrappers | boundary test | CORREGIT · TEST PRESENT |

### 7.5. Cadena fiscal i readiness

| Requisit | Codi | Evidència | Estat |
| --- | --- | --- | --- |
| cadena A → R1 → R2 | `rectifiedAncestorUuids()` + `findResolvedRelations()` | `testNestedRectificationResolvesRootOriginRelations` | CORREGIT · TEST PRESENT |
| cicles no bloquegen lectura | conjunt `known` | inspecció + test de cadena | IMPLEMENTAT |
| document buit denegat | `PrivateDocumentStore` | `testEmptyDocumentFailsClosedAndIsAudited` | CORREGIT · TEST PRESENT |
| readiness SIF | `sif/scripts/preflight-invoice-query.php` | `InvoiceQueryPreflightScriptTest` | IMPLEMENTAT · EXECUCIÓ REAL PENDENT |
| readiness intranet | `preflight-uc007-invoice-query.php` | `InvoiceQueryIntranetPreflightScriptTest` | IMPLEMENTAT · EXECUCIÓ REAL PENDENT |
