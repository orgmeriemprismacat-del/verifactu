# UC-007 · Auditoria de tancament — 2026-10-08

**Cas d'ús:** Consultar factura, estat i document.  
**Repositori:** `orgmeriemprismacat-del/verifactu`.  
**Base revalidada:** `main` a `a26e58f4959b41bea76d11e500c77c524067a331`.  
**Branca de tancament:** `audit/uc-007-tancament-2026-10-08`.

## 1. Objectiu

Reconciliar el paquet UC-007 amb el `main` posterior al PR #135 i separar de forma auditable:

- **DOCUMENTAT**;
- **IMPLEMENTAT**;
- **VERIFICAT EN TEST**;
- **PENDENT RUNTIME/PREPRODUCCIÓ**.

La revisió no confon existència de codi amb evidència de producció ni PASS històric amb PASS del head d'entrega.

## 2. Troballes que s'han tancat documentalment

### UC007-CLOSE-01 · Fitxa funcional desactualitzada

**Tancat.** La fitxa passa a versió 2.3 i incorpora:

- relacions resoltes de rectificatives;
- classificació `is_before_payment/is_rectificative/is_rectified_original/is_historical`;
- assets executables actuals;
- separació UC-007/UC-042;
- frontera UC-007 → UC-074/005;
- criteri actual de tancament.

### UC007-CLOSE-02 · Inventari PHP/JS no reflectia els assets actuals

**Tancat.**

Estat executable:

- `/js/alumnes-factura.js?ver=1.9`;
- `/js/alumnes-mostrar-alumne.js?ver=2.3`;
- `/js/alumnes-mostrar-alumne-economica-sif.js?ver=1.2` sota flag UC-042;
- `js/alumnes-factura-sif.js` retirat.

### UC007-CLOSE-03 · UML de classes no incloïa relacions resoltes

**Tancat documentalment.**

S'ha afegit `findResolvedRelations()`, `RECTIFIED_ORIGIN`, flags del read model i fronteres UC-042/UC-005/074.

### UC007-CLOSE-04 · UML de seqüència no cobria rectificativa → original → fact_rels

**Tancat documentalment.**

S'han afegit:

- S10 relacions resoltes;
- S11 convivència UC-042;
- S12 transició explícita a UC-074/005.

### UC007-CLOSE-05 · Activitats no reflectien el main actual

**Tancat documentalment.**

S'ha afegit el flux de relacions resoltes, el panell UC-042 adjacent i el flux de correcció fiscal fora de UC-007.

### UC007-CLOSE-06 · Traçabilitat continuava ancorada al head del PR #135

**Tancat documentalment.**

La matriu diferencia ara:

- PASS CI històric;
- test present;
- CI actual no acreditat;
- runtime pendent.

## 3. Millora de verificació introduïda

### UC007-CLOSE-07 · No hi havia un CI independent del UC-007

**Tancat en infraestructura de proves.**

`sif/tests/run-tests.php` admet ara `SIF_TEST_CLASSES` de forma optativa. Sense aquesta variable conserva exactament el comportament de suite completa.

S'ha afegit:

`.github/workflows/uc007-sif-checks.yml`

amb:

- MySQL de test;
- lint PHP de les fronteres UC-007/080;
- lint JavaScript de les dues pantalles i UI UC-042 adjacent;
- execució dirigida de:
  - `Uc007IntranetBoundaryTest`;
  - `InvoiceQueryServiceTest`;
  - `InvoiceQueryScriptTest`;
  - `ResolvedInvoiceVisibilityPolicyTest`;
  - `InternalInvoiceScopeResolverTest`;
  - `InternalApiAuthenticatorTest`;
  - `InvoiceDocumentAccessServiceTest`;
  - `StudentEconomicMostrarAlumneBoundaryTest`;
  - `LegacyInvoiceMutationGuardTest`;
  - `InvoiceQueryPreflightScriptTest`;
  - `InvoiceQueryIntranetPreflightScriptTest`.

Això permet separar una regressió UC-007 de fallades globals de PACK, Redsys o altres UC.

## 4. Estat funcional actual

| Bloc | Documentat | Implementat | Test present | Runtime pendent |
| --- | --- | --- | --- | --- |
| query UUID/criteris | sí | sí | sí | E2E |
| relacions directes | sí | sí | sí | dades reals |
| relacions `RECTIFIED_ORIGIN` inclosa A→R1→R2 | sí | sí al PR #219 | sí | dades reals / merge |
| FULL/MINIMAL | sí | sí | sí | rols reals |
| HMAC/anti-replay | sí | sí | sí | secret/clock real |
| /alumnes/factura/ | sí | sí | sí | navegador |
| AL-16/17/18 | sí | sí | sí | navegador |
| UC-080 | sí | sí | sí | storage/hash real |
| UC-042 convivència | sí | sí | sí | E2E combinat |
| fallback legacy read-only server-side | sí | sí al PR #219 | sí | retirada final |
| wrappers PII POST-only | sí | sí al PR #219 | sí | compatibilitat preprod |
| dos preflights read-only | sí | sí al PR #219 | sí | executar a preprod |

## 5. Pendents que continuen oberts

Aquests no es poden tancar només editant codi/documentació local:

1. conservar un run PASS del workflow UC-007 sobre el head d'entrega;
2. E2E de `/alumnes/factura/`;
3. AL-16, AL-17 i AL-18 en preproducció;
4. FULL/MINIMAL amb rols reals i revocació durant sessió;
5. HMAC/secrets/clock de l'entorn;
6. storage privat real, permisos, PDF/QR/XML i hashes;
7. ledger `fiscal_document_access` real;
8. històriques, grup/empresa, original i rectificativa amb dades reals;
9. factura legacy amb `generada IS NULL` abans/després de descàrrega;
10. concurrència real del PDF temporal;
11. compatibilitat preproducció dels wrappers legacy POST-only;
12. executar i conservar els dos preflights amb `ready=true`;
13. retirada definitiva del fallback;
14. canals externs UC-102/126 si entren en l'abast.

## 6. Criteri de tancament

### Es pot afirmar

**UC-007 està documentat i implementat en codi a la branca del PR #219, amb cobertura automatitzada específica disponible; els últims tancaments encara són pendents de merge a `main`.**

### Encara no es pot afirmar

**UC-007 està implementat i provat en producció.**

Per promocionar-lo a tancat cal:

- workflow UC-007 verd sobre el head concret;
- matriu E2E/preproducció amb evidència;
- storage/rols/secrets/flags reals verificats.

## 7. Estat global

**DOCUMENTAT + IMPLEMENTAT EN CODI + VERIFICACIÓ AUTOMATITZADA PARCIAL/AVANÇADA + RUNTIME/PREPRODUCCIÓ PENDENT.**

## 8. Troballa funcional tancada durant la passada

### UC007-CLOSE-08 · Descàrrega UC-080 des del panell UC-042 podia retornar 403

**Trobat i corregit.** `ajax/alumnes/sifDocument.php` exigeix `LegacyInvoiceMutationAuthorization::assertSameOrigin()`, que requereix `X-Requested-With: XMLHttpRequest`. El `fetch()` de `alumnes-mostrar-alumne-economica-sif.js` enviava `Content-Type` però no aquest header.

Correcció:
- afegit `X-Requested-With: XMLHttpRequest` a la descàrrega documental UC-042;
- cache-bump de l'asset a `alumnes-mostrar-alumne-economica-sif.js?ver=1.2`;
- `StudentEconomicMostrarAlumneBoundaryTest` exigeix el header i la versió executable.

Aquesta correcció afecta la frontera documental compartida UC-007/080 i elimina un 403 reproduïble per contracte abans de l'E2E.

## 9. Evidència CI de la branca de tancament

**PR:** #219.  
**Evidència CI canònica:** `09-evidencia-ci-uc-007-pr219-2026-10-08.md`. El run revalidat #138 (`37804928215`, job `113406591220`) va acabar amb `steps=[]`, abans d'executar cap step.

El job UC-007 run #138 (`37804928215`, job `113406591220`) acaba en `failure`, però GitHub retorna `steps=[]` / **0 passos executats**. El mateix head mostra fallades simultànies en múltiples workflows independents (UC-004, UC-005, UC-006, UC-010, UC-014, UC-015, UC-111, SIF PHP MySQL i Intranet AO), sense evidència que el codi UC-007 hagi arribat a executar-se.

Per tant, aquesta evidència **no és un FAIL funcional del UC-007** i tampoc és un PASS. La classificació correcta és:

> **CI INFRASTRUCTURE BLOCKED / TESTS NOT STARTED**

No s'han pogut recuperar logs perquè l'endpoint retorna `BlobNotFound`; no s'atribueix la causa concreta (runner, quota, billing o política) sense evidència. Vegeu `09-evidencia-ci-uc-007-pr219-2026-10-08.md`.

El workflow dirigit queda preparat perquè, quan Actions torni a executar jobs, produeixi un resultat independent dels errors funcionals d'altres UC.

### UC007-CLOSE-09 · Faltava preflight específic de configuració

**Tancat en codi.** S'ha afegit `sif/scripts/preflight-invoice-query.php` per validar de forma read-only els prerequisits UC-007/080 abans del rollout. El contracte està protegit per `InvoiceQueryPreflightScriptTest` i forma part del workflow dirigit.

Continua pendent executar-lo a preproducció i conservar-ne la sortida JSON com a evidència de l'entorn real.

### UC007-CLOSE-10 · Override i handlers legacy encara presents a la superfície canònica

**Tancat.** S'ha eliminat físicament `js/alumnes-mostrar-alumne-sif.js`, s'ha retirat `mostrarModalAnulaFactura()` del JS canònic i també els helpers morts d'edició. `Uc007IntranetBoundaryTest` exigeix ara que aquests artefactes/cadenes no tornin.

L'asset `/js/alumnes-factura.js` vigent és `?ver=1.8`.

### UC007-CLOSE-11 · Guard legacy no s'activava automàticament amb UC-007

**Tancat.** `SifLegacyInvoiceMutationGuard::enabled()` retorna ara actiu si `SIF_UC007_QUERY_ENABLED=1` **o** `SIF_BLOCK_LEGACY_INVOICE_MUTATIONS=1`. `LegacyInvoiceMutationGuardTest` cobreix activació per UC-007, fail-closed del bloqueig explícit sense query preparada i compatibilitat quan ambdós flags són off.

### UC007-CLOSE-12 · Limit/has_more calculats abans del filtratge d'autorització

**Tancat.** El servei cerca ara candidats per lots amb `OFFSET` i aplica `limit+1` després de `canView/project`. Això manté l'ordre però evita falsos `has_more=false` o resultats incomplets per actors amb scope per factura.

### UC007-CLOSE-13 · Solapament de rols FULL/MINIMAL podia elevar privilegi

**Tancat.** Un solapament de configuració ara falla tancat al resolver. El preflight també exigeix conjunts disjunts.

### UC007-CLOSE-14 · El read-only legacy depenia de retirar controls amb JavaScript

**Tancat.** `Intranet::mostrarTotesFacturesUsuari_Factures()` i `modalConsultaInformacio_Factures()` admeten ara `readOnly=false` per compatibilitat, i els wrappers UC-007 passen `true`. En aquest mode el servidor no emet ni icona/modal d'anul·lació ni llapis d'edició. El JS continua retirant controls com a defensa addicional, però ja no és la frontera primària.

### UC007-CLOSE-15 · Wrappers legacy acceptaven GET amb PII

**Tancat.** `consultaUsuarisFacturaRelacionada.php`, `mostrarTaulaUsuaris2.php` i `mostrarTotesFacturesUsuari_Factures.php` són ara POST-only, exigeixen same-origin i llegeixen únicament `$_POST`. `Uc007IntranetBoundaryTest` impedeix reintroduir `$_GET` o compatibilitat GET/POST.

### UC007-CLOSE-16 · `resolved_relations` només seguia un nivell de rectificació

**Tancat.** `InvoiceReadRepository::findResolvedRelations()` recorre ara tota la cadena d'ancestres rectificats amb conjunt de visitats. Les relacions `RECTIFIES` dels ancestres no s'hereten com a visibilitat funcional; R2 pot recuperar la relació d'inscripció/pagador de l'original arrel.

`testNestedRectificationResolvesRootOriginRelations()` cobreix A → R1 → R2.

### UC007-CLOSE-17 · Preflight barrejava variables de dos servidors

**Tancat.** El readiness queda separat:
- `sif/scripts/preflight-invoice-query.php`: SIF/BD/roles/HMAC/storage/esquema;
- `codi-drive/intranet-actual/preflight-uc007-invoice-query.php`: flags, URLs, HTTPS, allowlist d'orígens, assets i bridges.

Tots dos són CLI/read-only i tenen test contractual separat.

### UC007-CLOSE-18 · Document fiscal de zero bytes podia superar el control de mida

**Tancat.** `PrivateDocumentStore` rebutja mida `<= 0` encara que el hash coincideixi; l'accés es registra com `FAILED/STORAGE_UNAVAILABLE`.


### UC007-CLOSE-19 · Gate SIF no comprovava storage escrivible/privat de forma executable

**Tancat.** El preflight SIF comprova ara que, en preproducció/producció, `SIF_DOCUMENT_ROOT` existeixi, sigui llegible i escrivible i no estigui sota `sif/public`. Tant el preflight SIF com el de la intranet exposen `ok` i `ready` amb el mateix resultat.

### UC007-CLOSE-20 · Contracte de preflight desalineat amb els tests/documentació

**Tancat.** S'ha eliminat l'expectativa incorrecta de `feature_flags` al preflight SIF, s'ha normalitzat `ready`, i la guia de desplegament exigeix els dos gates separats. Els tests contractuals comproven aquest contracte sense executar mutacions.


### UC007-CLOSE-21 · El bridge query depenia de l'header XHR implícit de jQuery

**Tancat.** Totes les crides UC-007 a `sifFactures.php` declaren ara explícitament `X-Requested-With: XMLHttpRequest`, igual que les descàrregues documentals. Això elimina la dependència de l'header automàtic de jQuery per superar `assertSameOrigin()`.

Cache-bump:
- `alumnes-factura.js?ver=1.9`;
- `alumnes-mostrar-alumne.js?ver=2.3`.

`Uc007IntranetBoundaryTest` i el preflight intranet comproven que totes les crides query mantinguin l'header explícit.
