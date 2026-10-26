# UC-009 — UI fail-closed per a números d'intent AEAT (24/10/2026)

**Àmbit:** només el JavaScript del panell AEAT preparat i la prova de comportament en DOM simulat. PR #1297 DRAFT, sense activar pàgina ni bridge.

## Incidència trobada

En la composició anterior, `intranet/js/sif-registres-aeat.js` calculava l'intent màxim amb `Number(attempt.ATTEMPT_NO)`. JavaScript converteix `'2e0'` i `'2.0'` a `2`, tot i que el guard PHP `AeatLatestSubmissionAttemptGuard::positiveInteger()` rebutja representacions que no són dígits decimals canònics. També pot ignorar un segon intent nul per `Number(null) === 0`.

Això **podia oferir visualment** els botons de conciliació terminal o per evidència quan el servidor finalment rebutjaria amb conflicte. No és evidència d'un reenviament o incident al hosting: el servidor continua tenint el seu guard independent sota lock.

## Solució acotada

La UI ara accepta només un enter JavaScript segur o una cadena de dígits decimals positius (amb zeros inicials, com el guard PHP). Rebutja `null`, zero, valors amb notació exponencial/decimal, números insegurs i qualsevol fila d'intent malformada. Si hi ha valors invàlids o dos intents amb el mateix màxim, no presenta botons de conciliació i mostra advertiment. Es manté `SENT != ACCEPTED`, l'escapament HTML i `REVIEW` com a únic estat que ofereix accions.

La prova `intranet/tests/run-uc009-prepared-browser-contract-no-db.cjs` inclou **10 escenaris en lloc de 3**: 3 casos previs, 6 invalidacions i 1 cas decimal vàlid amb zeros inicials. El test utilitza la JS real de la branca quan s'executa sobre un checkout complet, amb resposta HTTP simulada en memòria. **No s'ha executat sobre checkout complet en aquesta passada; no atribuir PASS als 10 escenaris.**

## Límits

Cap modificació de serveis PHP, worker, base de dades, migracions, SOAP, flags, menús, rol o release. Panell i bridge HTTP 503; PROD OFF. La validació amb Node sobre checkout complet, MySQL8, sessions, CSRF/HMAC i AEAT TEST segueix pendent a #1309. Cap GO de merge/FTP/desplegament.

## Comprovació local limitada del criteri numèric

Node.js v22.16.0: **12/12 casos** del helper de conversió decimal i **10/10 combinacions** de selecció d'intent executades en un script local aïllat, amb `[0-9]+` i el criteri del codi publicat. Inclou valors canònics, zeros inicials, null, notació exponencial, text decimal, zeros, enters negatius, enters fora del rang segur i empats. **No és execució del fitxer complet de la UI ni del runner `.cjs` sobre checkout real**. Aquest últim continua no executat i no s'atribueix un PASS a les 10 regressions oficials fins a executar-lo sobre el HEAD concret.

Revisió final de la candidata: expressió regular ASCII explícita `/^[0-9]+$/`, sense doble escapament, per evitar acceptar o rebutjar silenciosament la notació de les files de MySQL. Regla fiscal i comprovació d'últim intent del backend sense canvis.

## Execució amb les fonts Git exactes, V8 simulat (25/10/2026)

[Evidència JSON](../../05-proves-i-evidencies/UC-009/2026-10-25-ui-v8-exact-source-regression.json): executats **el contingut complet del JS publicat i el test .cjs oficial**, amb els SHA `af8b149677e0408a5fbcb067c7c377145f84675c` i `8d397c38752eda3d6e5fcb85c0ee7c0784d0be3c`, en V8 i amb substituts restringits de `node:fs`, `node:vm`, `node:assert/strict`, `path`, `setImmediate` i `URLSearchParams`. **10/10 escenaris PASS, sortida 0**. Control de mutació no publicat: permetre `'2e0'` força **FAIL immediat** en el quart escenari (3 PASS previs, exit 1); la prova detecta la regressió concreta.

Això **no és `node` CLI** ni el `node:vm` natiu: no atribuir-li una suite oficial executada en checkout complet, CI o entorn. Continuar exigint `node intranet/tests/run-uc009-prepared-browser-contract-no-db.cjs` amb PHP/Node reals, després MySQL8/HTTP/AEAT TEST segons #1309. No s'ha activat cap panell, worker ni servei remot.
