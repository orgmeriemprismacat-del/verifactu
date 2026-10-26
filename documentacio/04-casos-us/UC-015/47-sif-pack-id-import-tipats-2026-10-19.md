# UC-015 · Identificadors i imports tipats al creador d'intencions SIF PACK

**Data:** 19/10/2026. **Propietari:** [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) — F-01, NO-GO multireceptor. **Main auditat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. Aquesta nota cobreix els validadors de l'entrada SIF de PACK, no decideix destinatari fiscal, no activa fraccions, no crea CHARGE ni emet F1.

## Defecte del codi existent

A `sif/src/Service/RedsysPackPaymentIntentService.php`, `positiveInt()` feia `trim((string) $value)` i retornava `(int) $raw`. **Un float JSON de valor 940.0 podia esdevenir IDPAG 940; una cadena decimal superior a `PHP_INT_MAX` es podia saturar i convertir en un altre identificador existent.** `positiveMoney()` també feia cast des d'un `mixed`, acceptant floats com a preu de dos decimals encara que haguessin perdut precisió abans del cast; un array podia emetre un warning de PHP. Aquesta entrada prové de la crida PAY HMAC/autenticada, però ni aquesta autenticació ni un percentatge comercial justifiquen la coerció.

## Correcció publicada al front propietari

**Blob:** `sif/src/Service/RedsysPackPaymentIntentService.php@8633a2ad8c127f9eff2bfdf8786e2ad19346aceb`. `positiveInt` només admet `int` o `string` de dígits, exigeix valor positiu i comprova que la representació decimal canònica retorni exactament el mateix enter després de la conversió. Conserva deliberadament les representacions textuals històriques `000940` i ` 940 ` com a 940; **això no és una autorització per acceptar identificadors no canònics al navegador o al mapa immutable F-01**, on els guards del seu propietari continuen sent estrictes. Rebutja floats, booleans, arrays, objectes i overflow sense warnings.

`positiveMoney` exigeix que l'import provingui d'un `string` de DECIMAL, mai un float/int/array. Conserva els formats textuals de l'API ja acceptats (punt/coma i espais laterals), manté dos decimals de precisió i rebutja imports no positius, subcèntims, notació exponencial o més de 10 dígits sencers. No es calculen imports des del navegador; la cobertura fiscal es revalida sempre a SIF amb la conciliació comercial i bancària.

**Runner propi:** `sif/tests/run-uc015-pack-sif-input-shape-no-db.php@bfbe94b2d43ebc1a9ade2e946be336dab5e44207` utilitza `ReflectionClass::newInstanceWithoutConstructor()` i executa **els mètodes privats originals del servei** sobre dades sintètiques sense connexió PDO, notificació, AEAT ni xarxa. El workflow `.github/workflows/uc015-pack-multi-recipient-preflight.yml@30256b2ce31b60f45d33a8c0fa51699886251346` inclou sintaxi i runner, sense MySQL. El front integrador #1099 ha de consumir aquests blobs literalment.

## Evidència, estats i pendents

- **PASS LOCAL executable sobre transcripció aïllada de la fórmula** (PHP 8.4.24): 45/45 casos, sense reclamar que sigui el servei original complet. `php -l` del fitxer local de prova de validadors PASS.
- **PASS NATIU real d'un altre guard del mateix front:** `sif/tests/run-uc087-f01-nif-shape-no-db.php@d88cc6b755c444bc52331dde0a167654cce9723e`, 55/55, i `php -l` de dos PHP originals byte-idèntics a GitHub.
- **NO EXECUTAT:** el runner nou de 55 casos de `RedsysPackPaymentIntentService` en un checkout íntegre, la suite d'integració `RedsysPackPaymentIntentServiceTest`, MySQL8, dues connexions, xarxa interna signada, callback Redsys, workers, SMTP, PDF/QR i AEAT.
- **NO-GO funcional real:** `SharedReceiptWorkerBridge` continua bloquejant `confirmed_pack_recipients` i falta l'executor fiscal N F1 / un CHARGE. No modificar `main`, flags, BD, credencials o producció en aquest lot.

**Relacions:** DEC-INT-PACK-GRUP-2026-10-12-01, DEC-FRAC-2026-10-11-01..06, UC-015/UC-087/UC-088/UC-112; proves `run-pack-multi-recipient-no-db.php`, `run-uc087-f01-nif-shape-no-db.php`. La compatibilitat fiscal internacional/IDOtro no està activada.


## Addenda 19/10/2026 — no construir intencions amb receptors fiscals aniuats des de PAY

**SUPERADA PER aquesta addenda** la descripció restrictiva del filtre que només comprovava receptors al nivell superior de cada `snapshot.items[]`. La ruta de l'emissor canònic `PackPaymentGate` situa les dades acadèmiques a `items[].inscription`, on un POST/PAY manipulat podria introduir un `recipient_key`, `billing_recipient`, `fiscal_recipient` o un mapa, tot i que el worker compartit acabés denegant-lo. Denegar només al worker permetria deixar una intenció bancària persistent inservible.

- **Codi del propietari #856:** `RedsysPackPaymentIntentService::create` invoca `assertNoUntrustedFiscalRecipients` **després de validar que el snapshot és array i abans d'obrir cap transacció, fer staging, reservar DS_ORDER o crear un intent**. La política pura denega la presència de selectors fiscals a nivell global i tant a `items[]` com a `items[].inscription`, incloses claus presents amb `null`. Manté `snapshot.billing` com a receptor únic per a la ruta històrica existent; no infereix cap NIF ni activa multireceptor. El worker segueix exigint `SharedSingleRecipientWorkerBoundary::assertSupported`.
- **Comprovació sense BD:** `sif/tests/run-uc015-pack-sif-input-shape-no-db.php` empra `ReflectionMethod` contra la política **real** del servei, amb una petició comercial neta i 31 variants negatives (9 top-level, 11 claus directes, 11 aniuades) sense connexió. **NO EXECUTAT aquest runner natiu** en checkout complet. Reproducció PHP aïllada amb la mateixa fórmula copiada en un exemple local: **32/32 PASS i lint PASS**; no és un PASS del servei complet.
- **Integració MySQL ajornada:** `sif/tests/Integration/RedsysPackPaymentIntentServiceTest.php` conté variants de selector sota `inscription`, claus presents amb `null` i comprovació que `commercial_operation`, `redsys_payment_intent`, `factura` i `payment_transaction` continuen buides. El fixture canvia de `+=` a `array_replace_recursive` perquè PHP no descarti les claus aniuades injectades. **NO EXECUTAT** perquè requereix `TestDatabase::fresh()` en una BD dedicada.
- **Envelope abans de staging:** `source_type`, `currency`, `terminal`, `source_id` i `created_by` ja no converteixen arrays, floats ni booleans a text. Preserven només formats legats int/string del terminal i `source_id`, sense duplicar les restriccions fiscals del mapa congelat. La prova d'integració afegeix vuit casos tipats amb HTTP/contracte 422 abans d'escriure cap fila.
- **No canvi de política fiscal:** els diferents destinataris legítims només es podran validar amb un escritor SIF propi de consentiment immutable i un executor N F1 / un CHARGE validat, que encara no existeixen. Els flags i l'AEAT no s'han modificat.

**Límit:** desenvolupament i proves disponibles a la branca de #856 i candidat #1099 després de promoció selectiva, **no `main` ni PRE/PROD**. Sense merge, deploy, FTP, DDL, notificacions o cobraments reals.


## Addenda 19/10/2026 — contracte tipat de l'envelope SIF abans de cap staging

Al mateix `RedsysPackPaymentIntentService::create`, `source_type`, `currency`, `terminal`, `source_id` i `created_by` són camps de la petició interna PAY→SIF; un HMAC de petició no fa vàlid un JSON malformat. Els casts previs `(string)` permetien que `source_id=77.0` coincidís amb `PACK_ID=77`, o que una matriu produís warnings abans de la denegació. **La nova branca #856 exigeix tipus explícits abans de la transacció**: `source_type` i `currency` són strings normalitzables al valor vigent; `terminal` i `source_id` accepten només int o string (compatibilitat anterior), amb comprovació exacta de valors; `created_by` ha de ser string. `idpag` i import ja tenien els seus guards de tipus i overflow. La identitat comercial continua validada davant la BD SIF bloquejada.

L'entrada `snapshot.items[].inscription` ja no pot injectar `recipient_key`, `fiscal_recipient`, `billing_recipient`, etc.; els tests afegeixen camps presents encara que valguin `null`, i `testNoUntrustedMultiRecipientMapReachesFiscalIntent` verifica que la BD continuï buida. El fixture utilitza `array_replace_recursive` per assegurar que la mutació de `inscription` no és silenciosament descartada per `+=`. `testMalformedPackIntentEnvelopeCannotAllocateFiscalState` cobreix tipus no textuals del payload i confirma zero `commercial_operation`, `redsys_payment_intent`, `factura` i `payment_transaction`.

**Codi de propietat #856 actualitzat:** `sif/src/Service/RedsysPackPaymentIntentService.php@3f7a20e3d839cefde7578e384d9683d1d85dc680`; runner de tipus/selector pur `run-uc015-pack-sif-input-shape-no-db.php@6f3a01c418233162da864f1cac35d5f782760450`; integració MySQL candidata `RedsysPackPaymentIntentServiceTest.php@7d57b682619220248766cf0e02b6388c5f14383b`. Importats per la PR integradora #1099 **literalment**, sense merge de la #856.

**PASS executat en reproducció de PHP aïllada:** 32/32 casos de selectors fiscals prohibits o snapshot canònic, `php -l` de la reproducció PASS. **NO EXECUTAT:** runner PHP original del servei íntegre, suite MySQL del creador d'intencions, ni backend signat real. **NO-GO fiscal N F1/un CHARGE**: no existeix l'executor transaccional autoritzat, continua l'assert de destinatari únic i no s'ha canviat cap flag, BD, enviament AEAT, FTP ni desplegament. El bloc anterior i les decisions fiscals queden vigents on no hi hagi contradicció de SHA o abast.


## Addenda 19/10/2026 — titularitat del PACK congelat vs. les dues fonts SIF

L'antic `PackMultiRecipientFrozenRecipientGuard::assertMatches()` comprovava que `confirmed_pack_scope.pack_id` i `confirmed_pack_recipients.pack_id` coincidissin *entre ells*, però aquesta igualtat no demostrava que la família pertanyés realment a la `commercial_operation` i l'intent Redsys bloquejats. Dues còpies coherents d'un consentiment comercial erroni podrien referenciar `PACK=21` mentre l'operació és `IDPAG:940|PACK:22`.

**Propietari i codi:** #856 incorpora `PackMultiRecipientFrozenRecipientGuard::assertOriginMatches(snapshot,idpag,operationSourceId,intentSourceId)`. Comprova el literal canònic `IDPAG:<idpag>|PACK:<packid>` del `commercial_operation.SOURCE_ID`, la igualtat exacta amb `redsys_payment_intent.SOURCE_ID` i el mateix identificador positiu canònic en `snapshot.pack.ID_PACK`, `confirmed_pack_scope.pack_id` i `confirmed_pack_recipients.pack_id`. No introdueix cap nova decisió fiscal ni normalitza `00021` com un identificador canònic. El `PackMultiRecipientLockedCoverageRepository::planLocked` el crida **després de bloquejar i verificar intent/operació**, però **abans de rellegir les línies fiscals i de qualsevol planificació**. Les autoritzacions de pagament continuen bloquejades per l'absència de l'executor N F1 / un CHARGE.

**Proves:** la unitària `PackMultiRecipientFrozenRecipientGuardTest` comprova una coincidència vàlida i 10 discordances de les fonts i maps; `run-uc087-f01-nif-shape-no-db.php` afegeix aquests casos als 55 previs (**66 assercions versionades**). Reproducció local aïllada del nou guard **11/11 PASS, `php -l` PASS**; **no és execució del runner natiu original** de 66, ni MySQL. El test d'integració amb locks i audit del CHARGE roman NO EXECUTAT fins disposar de base de proves aïllada. Aquest canvi només publica codi + proves + documentació a PR obertes, **no `main`**.

**SUPERADA PER aquesta addenda** la suficiència de comprovar solament el PACK_ID entre dues còpies del consentiment; no se supera el model comercial ni cap decisió fiscal. Sense merge, DDL, flags, Redsys, enviament AEAT, SMTP o desplegament.
