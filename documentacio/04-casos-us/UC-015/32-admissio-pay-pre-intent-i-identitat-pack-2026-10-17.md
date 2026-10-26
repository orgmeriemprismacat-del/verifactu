# UC-015 — Admissió PAY prèvia a l'intent SIF i identitat de les matrícules PACK

**Data:** 17/10/2026 · **Branca propietària:** [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006) (DRAFT, no merge) · **main inicial revisat:** `c0f89f37e07c8784fd18b080a992276b56eab98a`. **Decisions vigents consultades:** registre de decisions, `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01`; cap política fiscal nova.

## Defectes comprovats en el flux real

1. L'entrada compartida `pagina_efectuar_pagament_grup_automatic.php` crida `PackPaymentGate::assertCanPrepare()` i després `SifPaymentIntentClient::create()`. **Abans d'aquesta correcció**, només `PayPackReturnContext::remember()` comprovava l'Origin/Host/Fetch-Site, **després** que es pogués crear l'intent. A més, `remember()` només s'invoca si hi ha confirmació fiscal PACK, per la qual cosa el flag OFF no garantia aquesta protecció.
2. El gate llegia l'IDPAG de formulari amb un cast directe a string i el passava al SQL amb `bind_param('d')` (double); un PHP POST amb arrays, IDs no canònics o overflow no tenia una frontera tipada prèvia. La consulta d'IDPAG no és una operació monetària i ha de preservar la identitat exacta.
3. `PackPaymentGate::authorizeRows()` comprovava l'ordinal únic del pack, però **no la unicitat de la matrícula `inscripcions.ID`**. Un resultat duplicat amb dos ordinals diferents podria multiplicar els ítems fiscals del snapshot abans que SIF el contrastés.
4. Els camps `importPagare` i `dni` podien arribar com arrays o cadenes no acotades i convertir-se en `"Array"`/warnings abans de la consulta comercial.

## Implementació propietària en #1006

- `web/inc/PayPackReturnContext.php@21dae6d5caa9a298b0408c10c0f226a0344251e0`: el predicat existent de Host, POST, Origin i Fetch-Site s'ha extret a `assertSameOriginPost()`, reutilitzat sense alterar-lo per `remember()`. Origin `null` només és admissible amb `Sec-Fetch-Site: same-origin`; es conserva el navegador antic amb Origin exacte i sense Fetch-Site.
- `web/inc/PackPaymentGate.php@2b1d8f7b0a50d5d2f6f729263d2269c135c7094e`: crida el mateix guard **a l'entrada d'assertCanPrepare()**, abans del SELECT comercial propi i de la crida posterior a `SifPaymentIntentClient` a la pàgina. El predicat funciona fins i tot quan `SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0`. Els camps del navegador tenen tipus verificats (IDPAG text/enter, import text màxim 64 bytes i document text màxim 128 bytes). IDPAG exigeix representació decimal positiva canònica, sense overflow; es vincula com enter (`bind_param('i')`), mai double.
- En `authorizeRows()` es requereix una identitat `inscripcions.ID` positiva, tipada i no duplicada a més dels ordinals. Un JOIN duplicat deixa d'inflar els ítems que SIF rebria per la mateixa matrícula.
- **No s'han canviat** el criteri de descompte, imports autoritatius, idempotència, banc, les claus de factures, PDF/QR/AEAT ni la política multireceptor de #856. Els serveis econòmics continuen sota els flags existents.

## Proves versionades i límits reals

- `web/tests/uc015_pack_origin_before_intent_no_db.php@8e1db2e508a2b1b11e8023137d0c6a4a106b230f`, invocació prevista **`php -n`**: prova la classe real, Host/Origin/Fetch-Site, peticions sense Origin, `null` opac permès només amb same-origin, mètodes no POST, import/DNI de tipus erroni o excessiu, IDPAG falsificat/amb zeros inicials/overflow i un `mysqli` simulat que registra qualsevol intent de SELECT. Validació completament offline, sense MySQL.
- `web/tests/uc015_pack_fraction_checkout_test.php@cf656567d0534d72112d2ab92c6fcc634631f8bf`: tres casos nous de matrícula duplicada, overflow i ID de tipus array en el mateix snapshot, conservant les comprovacions de fraccions i entorns.
- `web/tests/uc015_pack_canonical_seam_static_test.cjs@f7a6e3ec344b678929c46d5b3d4b307507b3e9fe`: 6 assertions estàtiques noves de l'ordre d'admissió i l'exactitud de les identitats.
- Workflow de #1006 actualitzat: PHP lint del gate i tests, runner `php -n` sense DB, runner pur de fraccionament i guard estàtic.
- **Executat en aquesta represa: 19/19 comprovacions estructurals directes** contra els 7 blobs GitHub, incloent el predicat compartit, l'ordre `guard → SQL propi → SIF create`, tipatge, unicitat d'ID i cablejat del workflow. **AIXÒ ÉS ESTÀTIC, NO UNA PROVA PHP NATIVA**.
- **NO EXECUTAT en aquesta represa**: els dos nous/actualitzats runners PHP contra el checkout complet, suite PHP integrada, MySQL, HTTP/SIF HMAC real, callback Redsys, worker, SMTP/outbox, PDF/QR/AEAT, PRE/PROD i E2E. No atribuir-los PASS; GitHub Actions històric continua fallant abans d'iniciar passos.

**Comprovació PHP 8.4.24 amb `php -n` executada localment:** en un fixture temporal he reconstruït **només els fragments exactes visibles del nou predicat d'Origin i del preflight d'IDPAG/tipus** en classes mínimes amb `mysqli` fictici; `php -n -l` dels dos fragments **PASS** i `php -n test.php` **53/53 PASS** (Host/Origin/Fetch-Site, IDPAG fraudulent, imports/DNI mal tipats i el SELECT sentinella sota POST legítim). **No és l'execució dels dos fitxers originals complets ni del runner versionat**; és evidència complementària, separada dels 19 checks estructurals sobre blobs GitHub. Els temporals no són part del runtime. Les suites natives completes continuen **NO EXECUTADES**.

### Límit d'abast: preflight compartit propietat #1051

La pàgina de checkout **fa una consulta SQL preliminar de classificació PACK/GRUP abans d'invocar el gate**. Aquesta correcció garanteix admissió abans de **qualsevol consulta comercial del gate i de qualsevol nova intenció SIF**, **no abans del primer SELECT de la pàgina compartida**. La PR #1051 ja controla aquest fitxer i és la propietària natural d'un preflight Host/Origin/Fetch-Site a l'entrada comuna i de corregir el seu `bind_param('d', $preflightIdpag)`. S'ha comunicat al [front propietari #1051](https://github.com/orgmeriemprismacat-del/verifactu/pull/1051#issuecomment-6234632817); **no s'ha editat la seva pàgina**, ni se n'ha copiat una versió divergent.

## Estat

**DOCUMENTAT:** sí. **IMPLEMENTAT EN BRANCA:** sí, a #1006. **REVISAT ESTÀTICAMENT:** 19/19. **PROVAT NATIU DELS DOS RUNNERS:** no en aquesta represa. **INTEGRAT A MAIN, DESPLEGAT, ACTIVAT O GO FISCAL:** no. Continuen les dependències #976 (4 paths SIF PACK al manifest propietari), #1051 (entrada compartida) i #856 (executor fiscal multi-F1 / 1 CHARGE, pendent validació). Sense merge, FTP, DDL, migracions, flags ni cobrament real.
