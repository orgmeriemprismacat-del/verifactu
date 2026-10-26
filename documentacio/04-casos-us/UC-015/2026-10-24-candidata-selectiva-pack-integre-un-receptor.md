# UC-015 · Candidata selectiva de PACK íntegre / receptor únic — 24/10/2026

**Abast:** primera compra i cobrament íntegre d'un PACK amb N inscripcions, **un únic receptor fiscal confirmat**, un IDPAG i sense factures prèvies ni fraccions cobertes. No amplia el fraccionament o el multireceptor; no reprèn la regla històrica superada N receptors/1 CHARGE.

**Font de governança:** `AGENTS.md`, `00-control/01-governanca/registre-decisions.md`, `PROTOCOL-DECISIONS-2026-10-11.md`, `DECISIONS-FRACCIONAMENT-2026-10-11.md`, `DEC-UC088-RECEPTOR-UNIC-PER-PAGAMENT-2026-10-20-01.md`, `DEC-PAY-BILLING-CONFIRM-2026-10-12-01` (registre canònic).
**Base de `main`:** `175bb506144a2b13223f310a83e5a79e8eb4536f`. **Origen de blobs:** #1099@701d17a22eb9cf5f3315e412dcbe052151b95132, que ja havia consolidat #1138 (writer), #1154 (import SIF), #1161 (lector gp2), #1286 (evidència decimal). Les proves i fitxers de main byte-idèntics no s'han recreat.
**Destí exclusiu:** `integration/uc015-pack-integre-receptor-unic-20261024`. Aquesta branca, fins a fusió verificada, **NO és main**.

## Composició selectiva i propietaris

1. **WEB comercial**: `web/ajax/enviarInscripcioPack.php` + `PackEnrollmentMoneyAllocator`, `PackEnrollmentRequestFingerprint`, `PackEnrollmentPostCommitMailer`. La reserva persistent d'IDPAG continua separada dels INSERT; `IDPAG` es vincula com a `i` en el 19è argument, i `A_PAGAR` continua com a cadena DECIMAL en el 17è. Es conserven els correus interns de recuperació **abans** d'INSERT; un COMMIT desconegut no obre una alta automàtica nova.
2. **Visualització del PACK (correcció posterior)**: la consulta `cnsInscPack` ja no utilitza `GROUP BY IDPAG` amb camps no agregats, que podia fallar amb `ONLY_FULL_GROUP_BY` de MySQL8 o triar una matrícula arbitrària. Es pren una fila representativa amb `ORDER BY i.ID ASC LIMIT 1`, sumes correlacionades per membres actius, comprovació de tipus mixt, saldo de lectura en cèntims, `PACK|id` inequívoc i límit de 2.000 membres. Només el bloc PACK s'ha transportat des de #1099; **la consulta GRUP i la seva lògica s'han mantingut byte-idèntiques a main**. Regressió nova `web/tests/uc015_pack_view_single_recipient_no_db.php` amb 19 casos de referència/saldo; publicada, no executada nativament.
3. **WEB/PAY de compra**: `PackPaymentGate`, `PackIntentResponseGuard`, `PackPaymentConfirmationPost`, lector de token `mostrar_pagina_pagament_grup_automatic.php`, vista `paginaPagaments/pack.php`. Les pàgines mixtes `PagamentGrupAutomatic.php` i `pagina_efectuar_pagament_grup_automatic.php` **parteixen del blob de main** i reben **únicament** les modificacions necessàries per a PACK: flag de confirmació OFF no ofereix formulari de targeta, PAY rebutja nou intent abans de Redsys, el nonce/token han de ser de tipus text, i es valida el contracte SIF complet. **No** importar els altres canvis GRUP de #1099 ni revertir les millores posteriors de main.
4. **SIF**: `RedsysPackInvoiceService` (import confirmat exacte i assignació per inscripció), `RedsysPackEvidenceVerifier` (DECIMAL exacte sense float) i guard `source_type=PACK` a `sif/public/api/redsys/intents/create.php`: un actor intern signat també ha de respectar la confirmació fiscal obligatòria. `RedsysPackPaymentIntentService` i worker d'un receptor ja existents a main, no duplicats.
5. **Paquet**: addició de cinc helpers WEB al `webRuntimeFiles` de `pay-domain-deployment.json`, només dos dels quals són també a `pay-web-dependencies.json`. Cap còpia massiva dels manifests de #1099: el SIF de base i altres fronts es preserven.
6. **Tests**: proves pures i contractes existents incorporats selectivament, més runner `sif/tests/run-uc015-single-recipient-isolated-offline.cjs` i workflow propi. No inclou el runner destrutiu `sif/tests/run-uc015-tests.php` ni modifica taules/flags.

## Evidència d'inspecció i estats separats

- **PASS estàtic de fonts remotes GitHub**: 13/13 controls sobre el codi de la branca (ordre WEB→PAY→SIF, echo tipat abans del banc, 23 tipus de `bind_param` amb posicions exactes, `RID/RH1`, imports en cèntims, flags, ruta dels cinc helpers i dues dependències PAY).
- **PASS presència del paquet**: `sifFiles=1042`, `webFiles=128`, `webRuntimeFiles=681`, `pay-web-dependencies=83`; 0 rutes absents i 0 duplicats a l'arbre GitHub de la candidata. És un **inventari estàtic**, no un build físic ni una prova del servidor.
- **Proves natives del checkout complet**: NO EXECUTADES. Cal fer `node sif/tests/run-uc015-single-recipient-isolated-offline.cjs` (13 comprovacions estàtiques + 11 proves sense DB, inclosa la nova regressió MySQL8 de visualització), i `php -l` de les rutes modificades. El workflow s'ha deixat preparat, però GitHub Actions pateix bloqueig de runners (#235).
- **MySQL 8, HTTP, Redsys, SMTP, documents, QR i AEAT**: NO EXECUTATS, proves de validació apartades de la comprovació de codi. Només `sif_test*` amb autorització per a suites amb `TestDatabase::fresh()`: mai executar-les a `sif_dev`, `sif_pre`, `factures`, `web_dev` o `gestio`.

## Dependències funcionals amb propietat separada

- **UC-047 / #946**: projector durable del resum de pagaments i recuperació postcommit; part del codi encara només existeix en PR oberta. L'existència del lector `web/inc/SifLegacySummaryReader.php` i les entrades del manifest **no demostren que el writer/cues/reintents siguin end-to-end operatius**.
- **UC-058 / #1221**: garanties complementàries d'outbox/avisos postcommit; les vies de notificació PACK presents a main no acrediten idempotència de correus reals ni dependències conjuntes acabades.
- **UC-023/088**: factura preexistent, cobrament sobre cobertura anterior, successives fraccions o pagaments a receptors diferents **exclosos deliberadament** d'aquest increment; mantenir 409/REVIEW fail-closed i prohibició d'inferir titularitat fiscal del pagador bancari.
- **Altres fronts #1099/#1006**: el seu desenvolupament continua DRAFT; aquesta extracció no és un merge indirecte de la integradora.

## Criteri d'integració i tancament

Per classificar aquesta variant com **IMPLEMENTADA A MAIN**, cal comprovar el HEAD exacte de la candidata, executar i conservar les proves de codi exigides, fer revisió de regressions amb el PAY/GRUP de main i **fusionar exclusivament la PR selectiva**. Mentre UC-047 i els productors/consumidors postcommit pendents no siguin compatibles i reconciliats, no declarar recorregut global complet ni activar flags. Per a **PROVADA/VERIFICADA/DESPLEGADA**, exigir les fases d'entorn, banc, correus i fiscalitat per separat.

**Cap pagament real, merge a main, DDL, FTP, canvi de flags o desplegament en aquest lot**. Seguiment funcional UC-015: issue [#1300](https://github.com/orgmeriemprismacat-del/verifactu/issues/1300); estats de UC-047: [#1142](https://github.com/orgmeriemprismacat-del/verifactu/issues/1142).

## Addenda · 24/10/2026 · cardinalitat econòmica i tipus nul a la vista PACK

**Correcció incorporada en aquesta mateixa candidata (sense tocar main):** la consulta de lectura de `web/PagamentGrupAutomatic.php` nega ara l'abast si una matrícula activa del mateix `IDPAG` té `TIPUS_INSC IS NULL`, a més dels tipus diferents de `P`. Abans, el predicat SQL `TIPUS_INSC <> 'P'` no detectava `NULL` (semàntica SQL de tres valors). La suma comercial `pack_due` exigeix `COUNT(*) = COUNT(A_PAGAR)`, perquè `SUM` omet valors nuls i podia ocultar una línia sense preu. Si una quantitat no és acreditable, la vista falla tancada; no s'estima cap import ni es crea intenció fiscal. S'ha preservat el SELECT i la lògica GRUP de main.

**Regressió publicada:** `web/tests/uc015_pack_view_single_recipient_no_db.php` passa de 19 a **21 comprovacions definides**: denegació del balanç `NULL` i contracte estàtic dels dos predicats SQL, a més dels casos previs. **Prova nativa PHP i execució real MySQL8 no efectuades**; la comprovació del contracte textual no equival a exercir `NULL` en una taula MySQL. El runner `sif/tests/run-uc015-single-recipient-isolated-offline.cjs` segueix invocant la mateixa regressió. Cap canvi a l'ingress bancari, receptor fiscal, GRUP, multireceptor, fraccions, DDL, secrets ni flags.

## Addenda · 24/10/2026 · prova de PACK íntegre de #1298 recuperada

S'incorpora byte-idèntic a la candidata el runner `web/tests/uc015_pack_full_single_recipient_no_db.php` de la PR propietària [#1298](https://github.com/orgmeriemprismacat-del/verifactu/pull/1298), blob `bae72f53f5c3e45da0a6f007c6b48f01365fac2b`; no es reescriu la implementació ni es fusiona la PR #1298. El runner valida, amb `SIF_ENV=production` i flags de fraccionament/atòmic/confirmació desactivats només al **procés de prova**, el subcas PACK íntegre de receptor únic: `1.999,98 €` amb descompte real `0,02 €` i percentatge descriptiu `0,00 %`, total, pendent, totes les matrícules, i denegacions d'import divergent, subcèntims, rebut anterior, receptor diferent, matrícula duplicada i snapshot fiscal inconsistent.

S'ha afegit explícitament a `sif/tests/run-uc015-single-recipient-isolated-offline.cjs`: **13 comprovacions estàtiques i 12 scripts sense BD programats**, no 11. La comprovació de blob igual a origen ha estat efectuada amb GitHub; la nova suite PHP i el runner conjunt **NO estan executats**. Cap prova no modifica la base de dades, el banc, el flag allotjat ni la producció. Les funcionalitats UC-088 i GRUP no formen part del trasplant.

## Addenda · 25/10/2026 · evidència legacy present i proves offline

**Defecte de verificació identificat i corregit** a `sif/src/Service/RedsysPackEvidenceVerifier.php`: en la comprovació `legacy_inscriptions_paid`, la comparació anterior `money(PAGAMENT) === money(A_PAGAR)` admetia el cas falsament coincident `null === null` si els dos imports eren absents, subcèntims o incorrectes i existia `DATA PAG`. La funció privada nova `legacyAmountsMatch` exigeix que **ambdós** imports es normalitzin exactament i no siguin `null` abans d'avaluar la igualtat. Aquesta comprovació és només d'evidència; no crea CHARGE, F1, cap assignació ni modifica dades històriques.

**Prova acotada publicada:** `sif/tests/run-uc015-pack-evidence-decimals-no-db.php` amplia 19 → 27 casos (vuit nous casos amb absència, subcèntims, valors malformats, desajust i igualtat real normalitzada). La prova es dirigeix al mètode privat real via reflexió; no és un stub. **NO executada nativament** en el checkout íntegre.

**Contracte estàtic corregit:** `sif/tests/run-uc015-single-recipient-isolated-offline.cjs` ja no exigeix la cadena SQL antiga `AND mixed.TIPUS_INSC<>'P'`; comprova els dos predicats vigents `mixed.TIPUS_INSC IS NULL OR mixed.TIPUS_INSC<>'P'` i `COUNT(*) = COUNT(p.A_PAGAR)`. També executarà `php -l` sobre 15 fonts PHP i les 11 proves PHP del runner, sense arrencar BD, Redsys, SMTP ni AEAT. Total programat per execució completa: **13 controls de font, 26 lints PHP i 12 scripts no-DB**. Els lints i scripts **encara NO executats**.

**Revisió real de les fonts remotes en aquest tall:** 13/13 controls estructurals comprovats mitjançant lectura dels blobs actuals de GitHub (WEB/PAY/SIF, origen i retorn signats, intenció, decimals, guards i manifests); **no s'han executat** com a procés `node` de la branca, ni sobre checkout complet. El runner de GitHub Actions segueix sense oferir un resultat PHP executat.

**Límit deliberat addicional:** el writer comercial `web/ajax/enviarInscripcioPack.php` no insereix expressament `PAGAMENT` a les files noves, i no s'ha acreditat en aquest tall el valor per defecte de la columna al MySQL operatiu. Es conserva per ara la semàntica del lector PAY per a `PAGAMENT=NULL` i queda **pendent verificar l'esquema i el comportament d'alta en MySQL8**, abans de convertir `NULL` en denegació del checkout i bloquejar possibles inscripcions legítimes. No es transforma un valor `NULL` de prova fiscal històrica en una evidència de cobrament.

**Estats independents:** implementació addicional en branca #1311; contracte estructural verificat; proves PHP natives/MySQL/HTTP/Redsys/SMTP/QR/AEAT **pendents**; main i desplegament **sense canvis**. Dependències UC-047/#946 i UC-058/#1221 mantingudes, sense fusionar les seves branques ni ocultar-les.

## Addenda · 26/10/2026 · default comercial PAGAMENT i preflight d'esquema

**Contracte d'esquema versionat (NO lectura del MySQL allotjat).** Sis DDL de WEB revisats al repositori: `web/database/bootstrap/web_{dev,pre}_2026-10-10.sql`, `web/database/schema-next/web_{dev,pre}_greenfield_2026-10-10.sql` i `web/database/schema-candidates/web_{dev,pre}_separated_candidate_2026-10-11.sql`. En tots sis, `inscripcions.PAGAMENT` és `DECIMAL(10,2) DEFAULT '0.00'` i `A_PAGAR` és `DECIMAL(10,2) NOT NULL`. L'alta PACK `web/ajax/enviarInscripcioPack.php` **no inclou `PAGAMENT` dins l'INSERT de matrícules**, per tant segons aquests DDL el registre nou té zero cobrat. Això descriu l'estat comercial, **no** una confirmació Redsys/SIF ni una autorització fiscal. El default físic de les BD efectives resta pendent de contrastar.

**Regressió nova independent:** `web/tests/uc015_pack_initial_unpaid_schema_no_db.php`: **23 comprovacions programades**, que verifiquen el bloc `CREATE TABLE inscripcions` i els tipus/defaults de sis DDL (18 controls), absència de `PAGAMENT` a l'INSERT comercial (2 controls) i la compatibilitat del guard `PackPaymentGate::authorizeRows` amb una matrícula sense camp `PAGAMENT` i una amb `PAGAMENT=NULL` (3 controls). És una prova PHP sense BD: **NO executada en el checkout del repositori**. La manca o el nul en un snapshot comercial és compatibilitat de lectura de primera compra; `RedsysPackEvidenceVerifier::legacyAmountsMatch` continua rebutjant estrictament `NULL` com a evidència de cobrament històric.

**Preflight allotjat:** `web/database/diagnostics/2026_10_26_uc015_pack_payment_default_readonly.sql`, `SELECT` sobre `information_schema.COLUMNS` i `DATABASE()` per comprovar `PAGAMENT`, `A_PAGAR`, `IDPAG` i `TIPUS_INSC` des de phpMyAdmin de WEB-DEV/WEB-PRE. No fa DDL, no modifica dades, no selecciona dades personals. **NO executat** contra cap BD real; un default inesperat és incidència i no motiu per ajustar-lo silenciosament.

**Runner offline actualitzat:** `sif/tests/run-uc015-single-recipient-isolated-offline.cjs` incorpora ara **13 controls estructurals, 27 `php -l` i 13 scripts sense BD**. El contingut dels fitxers i les rutes es poden verificar estàticament a GitHub, però `php -l` i els scripts sencers segueixen pendents d'executar en un checkout complet. No es consideren PASS PHP per la mera publicació. **Cap merge a main ni cap desplegament, flag, DDL, Redsys, factura o correu executat.**

## Addenda · 26/10/2026 · sincronització segura amb main i prova PHP de fronteres

### Reconciliació de branca real, sense solapaments
- **Nou main inspeccionat:** `0c7449ca7bbe28617bc52069cd2c8d7279f95809`, 30 commits i 99 fitxers nous/modificats respecte a `175bb506144a2b13223f310a83e5a79e8eb4536f`. 
- **Candidata anterior:** `b4130ab0a585e8039a47f061197da80ad32c33d9`, 33 fitxers propis. Comparació dels paths de main contra la candidata: **cap intersecció**, cap eliminació al delta PACK.
- **Backup preservat:** `archive/uc015-1311-before-main-sync-20261026-b4130ab0`.
- **Merge selectiu intern:** `59d3921334b28faa806bd0b89cb9736f1141ce1a` amb dos pares (candidata antiga, nou main), arbre `2e3bd585380704964974e0e521efcc79c93ca74b`.
- **Verificació real de Git trees recursius, sense truncament:** preservats els **20.500 blobs de main fora del delta PACK** i els 33 blobs candidats sense alteració, cap path aliè inesperat ni blob absent. Després del merge, compare **27 ahead / 0 behind, 33 fitxers**, PR #1311 encara DRAFT. Aquesta comprovació és de contingut Git, **no una prova del runtime**. No s'ha fet merge cap a `main`.

### Prova nativa nova de les fronteres PAY/SIF
Afegit `web/tests/uc015_pack_intent_post_contract_no_db.php` (47 assercions): comprovació de l'ordre/UUID, `IDPAG`, `source_type/source_id`, import decimal, moneda, terminal, estat i camps POST de token/nonce, inclosos arrays, booleans, floats, camps absents i literals no canònics. Integrat en `sif/tests/run-uc015-single-recipient-isolated-offline.cjs`, que programa ara **14 scripts (Node/PHP), 28 `php -l` i 13 controls estàtics**.

**PASS executat realment amb PHP 8.4.24**, només per a aquesta prova pura: els tres fitxers (els dos guards `PackIntentResponseGuard.php`, `PackPaymentConfirmationPost.php` i el runner nou) s'han reproduït en arbre temporal aïllat, i els tres `git hash-object` han coincidit exactament amb els SHA dels blobs publicats. **3/3 `php -l` PASS, 47/47 comprovacions PHP PASS, 0 FAIL**. Evidència versionada a `documentacio/05-proves-i-evidencies/UC-015/2026-10-26-intent-post-contract-php84-isolated.json`. Aquesta és una prova de les tres fonts reals i no s'estén a altres fitxers ni al checkout complet: la suite conjunta, BD MySQL8, HTTP/HMAC real, Redsys, callbacks, worker, outbox, UC-047/058, correus, PDF/QR i AEAT continuen **NO EXECUTATS**.

**Sense flags, DDL, FTP, fusió a main ni pagament real.**

## Addenda · 26/10/2026 · proves PHP exactes de diners/idempotència i límit de release

**Proves natives acotades noves, PHP 8.4.24, sources Git byte-idèntics:**
- `PackEnrollmentMoneyAllocator.php` i els dos tests originals `uc015_pack_enrollment_money_no_db.php` / `uc015_pack_enrollment_money_property_no_db.php`: **44/44** proves d'imports, percentatges i negatives, més **10.000/10.000** propietats matemàtiques de conservació i repartiment. **3/3** sintaxis PHP i hashes Git coincidents. [Evidència JSON](../../05-proves-i-evidencies/UC-015/2026-10-26-pack-money-php84-isolated.json).
- `PackEnrollmentRequestFingerprint.php` i `uc015_pack_request_fingerprint_no_db.php`: **2.024/2.024** casos de paritat de peticions escalars, canonització i denegació de camps complexos, **2/2** lints i blobs byte-idèntics. [Evidència JSON](../../05-proves-i-evidencies/UC-015/2026-10-26-pack-fingerprint-php84-isolated.json).
- Els guards POST i resposta SIF de l'addenda anterior: **47/47**, amb **3/3** lints i SHA exactes. Total observat d'aquestes **quatre proves natives en arbres temporals aïllats: 12.115 assercions PASS, zero FAIL, 8 fitxers amb blob exacte, 8 lints PASS**. NO es tracta de la suite completa del checkout ni de MySQL/Redsys/SMTP/AEAT; la classe fiscal de facturació i el worker no s'han executat.

**Manifest vs release:** comprovació read-only del Git tree reconciliat `2e3bd585380704964974e0e521efcc79c93ca74b` contra manifests: **1.042/1.042 SIF, 128/128 WEB, 681/681 WEB-runtime i 83/83 dependències PAY declarades presents**, zero duplicats en les seccions o destins WEB. Tot i això, una inspecció de *closure estricta de SIF* detecta **19 fitxers PHP/SQL versionats no declarats al manifest global** (18 ja abans del merge, 1 nou UC-130). [Detall auditable](../../05-proves-i-evidencies/UC-015/2026-10-26-release-source-closure-readonly.json). No s'han incorporat a cegues ni s'han desplegat: afecten propietaris d'altres UC, i cal validar amb els responsables si són de release o intencionadament no distribuïbles. **NO declarar `--require-complete` PASS ni release complet** només perquè tots els fitxers declarats existeixin.

**Estat separat:** codi de PACK íntegre/receptor fiscal únic consolidat en branca, merge intern amb main validat, proves PHP pures parcials PASS; prova combinada de checkout no executada, UC-047/058 postcommit no certificades, cap desplegament ni fusió a main, flags inactius.

## Addenda · 26/10/2026 · main c9cea, closure SIF i manifest PAY

**Reconciliació selectiva executable:** main `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` (dos commits més des de `0c7449c`) actualitzat **dins la PR #1311**, merge intern `fd61df868b0ab4b83b4b3f788208578f9e57ed3e`. Backup immutable `archive/uc015-1311-before-main-c9cea-20261026-851886cb`. Dels **60 paths** modificats per main i els **38** de la candidata, només se solapava `sif/config/pay-domain-deployment.json`. L'arbre composat `6dea979afa2ae813a1ca435e22736d5f9ffcd888` conserva **20.531 blobs no solapats de main**, i els **38 paths de la candidata** (37 blobs idèntics a la font + manifest unificat), sense fitxers estranys, esborrats ni truncament.

**Manifest reconstruït per unió sense pèrdues** sobre l'últim `main` (blob `e28490d443911f3baecc3937485be9a7e3054d18`): `1.071 sifFiles`, `128 webFiles`, `683 webRuntimeFiles`, `83 pay-web-dependencies`; **zero declarats absents, zero duplicats** a les llistes. Conserva 29 SIF runtime declarats a main, els 2 nous helpers de retorn PACK de main i els 5 helpers exclusius del checkout UC-015.

**Bloqueig anterior SUPERAT NOMÉS PER A CLOSURE ESTÀTICA:** la nota de 19 fitxers runtime no declarats del tall anterior `0c7449c` queda històrica. El walker real de `sif/scripts/build-pay-dev-overlay.cjs` exigeix `sif/src/**/*.php`, `sif/public/api/**/*.php` i `sif/database/migrations/**/*.sql`: **853 fonts requerides, 0 absents del manifest unificat**. Els scripts d'administració sota `sif/scripts/` no formen part d'aquest walker de codi runtime i no s'han afegit al paquet automàticament. El JSON d'evidència de revisió d'arbre sense truncament és `documentacio/05-proves-i-evidencies/UC-015/2026-10-26-main-c9cea-manifest-union-readonly.json`.

**No confondre la closure estàtica amb una execució del release:** **NO executats** `node sif/scripts/build-pay-dev-overlay.cjs ... --require-complete`, els dos inspectors PHP, les suites completes, MySQL8, HTTP, Redsys, smtp, PDF, QR, AEAT o FTP. Els locks i preflights de propietat UC-130 incorporats a main —inclòs `Uc130LegacyCheckoutOwnershipGuard` al servei d'intencions PACK— es conserven idèntics; la seva validació a hosting roman propietat UC-130. Les dependències postcommit UC-047/#946 i UC-058/#1221 no es consideren verificades per la presència dels seus fitxers.

**Estat:** `IMPLEMENTAT EN BRANCA CANDIDATA`, no a `main`; PR OPEN/DRAFT; `NO-GO` per a activació o release.

## Addenda · 26/10/2026 · regressió de closure i privadesa del retorn PACK

**Nova regressió de només lectura** `sif/tests/run-uc015-pay-closure-no-db.cjs` incorporada al runner `sif/tests/run-uc015-single-recipient-isolated-offline.cjs` (ara **15 scripts sense BD programats**). Verifica localment els quatre inventaris (`sifFiles`, `webFiles`, `webRuntimeFiles`, `pay-web-dependencies`) sense duplicats ni arxius absents; fa `walk` exclusivament per `sif/src/**/*.php`, `sif/public/api/**/*.php` i `sif/database/migrations/**/*.sql` igual que el builder i denega fonts runtime no declarades. Rebutja symlinks runtime i protegeix la presència dels 5 helpers PACK propis, els 2 guards PAY privats i els 2 helpers de retorn PACK recents de main.

També comprova el contracte de privadesa del builder: `PayPackReturnContext`, `PayPackStatusClient` i les 3 rutes de consulta/retorn PACK han de quedar explícitament a la llista `packReturnFiles` i a `pay-web-dependencies`, i **exclosos de la còpia WEB pública** a favor del runtime privat PAY. Això és una comprovació del codi de packaging, **no** una prova de sessió/cookie/HTTP ni d'un bundle construït.

**Verificació en aquest tall:** els dos fitxers Node nous/modificats s'han llegit del HEAD de GitHub i compilen a la sintaxi V8 (2/2 PASS). **No s'ha executat cap runner Node amb `fs` real de checkout**, cap PHP, builder `--require-complete`, paquet FTP, servidor o banc. L'evidència Git tree anterior continua vinculada a `fd61df8...`; els increments de prova no alteren el manifest.

**No canvia cap decisió fiscal ni s'obre el checkout de GRUP/UC-088/UC-130.** Les validacions de UC-047 i UC-058 i el test E2E de PAY es mantenen pendents.

## Addenda · 26/10/2026 · CI de closure i cobertura de canvis de release

L'auditoria posterior a la unió del manifest PAY ha localitzat un forat de cobertura del workflow `.github/workflows/uc015-single-recipient-isolated-offline.yml`: abans no s'activava per canvis als esquemes WEB versionats, als nous tests UC-015, al builder PAY o al propi comprovador `run-uc015-pay-closure-no-db.cjs`. S'han afegit aquests camins al filtre `pull_request.paths` i `node --check` per al runner de closure, a més de conservar l'execució conjunta existent. Aquesta correcció no toca cap servei de cobrament.

**Verificació:** revisió dels literals de fitxer i del workflow remot, no execució real de GitHub Actions. **PENDENT:** runner disponible i execució íntegra dels 15 scripts offline amb lint PHP i verificació efectiva del builder `--require-complete` en un directori temporal sense dades personals ni secrets. La reconciliació del codi de #1311 amb `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` és en branca i no és un GO d'entorn. Les dependències postcommit UC-047/UC-058 no s'han duplicat ni donat per provades.
