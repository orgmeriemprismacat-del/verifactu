# UC-002 — Tancament focalitzat del replay de cobrament sobre factura existent (23/10/2026)

**Abast:** invoice already ISSUED (F1/A ordinària), CHARGE INTRANET manual/transferència, assignació `payment_allocation` a factura i lot `enrollment_fund_movement` a inscripcions. NO primera factura manual UC-023 ni cutover de pantalla.

## Baselines i propietat
- Main consultat abans del canvi: `0f26c771c20e01863a66637d59e715ebeece1566`.
- Front propietari: [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), dos nous commits `fb70973bd8ace601882aec638b0c3b2016e8b46a` i `7c4972f79f8ac999135c3b579643c2963ade555a`.
- Candidata composta de QA: [#1218](https://github.com/orgmeriemprismacat-del/verifactu/pull/1218), còpia **exacta** dels dos fitxers del propietari, no una segona implementació independent.
- `sif/src/Service/PaymentEnrollmentFundAllocationService.php` blob `7090dbd90bf57f359885ed5e839f491ee905812e`.
- `sif/tests/run-uc002-net-capacity-offline.php` blob `df046504100f2002d14e26e290d427ef09d51e63`.

## Contracte executiu del subflux
1. El navegador només proposa quantitat, referència i comanda. Intranet revalida autorització, CSRF, lectura SIF exacta i sol·licita `registerPayment`. No deriva repartiment dels imports del DOM.
2. Dins la mateixa transacció SIF, `Uc002ManualInvoiceScopeGuard` rebutja famílies especials; `OrderedEnrollmentPaymentPlan` deriva per inscripció/ordre amb imports decimals exactes; `PaymentService` persisteix CHARGE i `payment_allocation`; `PaymentEnrollmentFundAllocationService` crea el lot `EXTERNAL_ALLOCATION` i el gateway inclou auditoria terminal. Si falla el lot, rollback del conjunt.
3. Replay amb `UUID_PAYMENT` preexistent conserva el repartiment original, sense redistribuir sobre el pendent d'avui. **Correcció d'aquest lot:** si `PaymentService` retorna `idempotency_reused=true` però no hi ha cap moviment original, es retorna conflicte: prohibit fer backfill silenciós d'un rebut assentat. Quan existeix lot, ara també es comparen `ORDRE` i `CURRENCY=EUR`, a més de factura, inscripció, línia i cèntims.
4. Un HTTP ambigu, error de xarxa o ACK incomplet obliga a consultar el SIF per la referència i comanda originals, **mai tornar a enviar un CHARGE amb una comanda nova**. El normalitzador `SifPaymentCommandResult` conserva el `uuid_payment` confirmat encara que la relectura del workspace falli.
5. El projector ordinari de WEB s'executa només **post-COMMIT SIF** (flag OFF per defecte), revalida font i lots SIF amb bloqueig WEB i reemplaça el total `PAGAMENT`, no el suma al resum anterior. Error, pèrdua d'ACK del COMMIT WEB o divergència -> `PENDING/REVIEW`, recuperació read-only o `--apply` separada per la **mateixa factura**; mai repetir el rebut.
6. `SAVE_SEND` de notes i `MANUAL_COURSE_RECEIPT` són circuits diferents; l'outbox de notes de #1167 continua `HOLD_POLICY` i no acredita SMTP.

## Regresions afegides (escrites, **NO EXECUTADES** en aquest tall)
- Reutilització de CHARGE confirmat sense lot original: **409 abans d'INSERT**, no backfill.
- Lot original amb moneda diferent d'EUR: **409**, sense donar-lo per replay correcte.
- Lot original amb ordre diferent del pla congelat: **409**.
- Cas nominal de replay amb import/línia/moneda/ordre correctes: continua sense INSERT.
- El runner `sif/tests/run-uc002-net-capacity-offline.php` existent continua com a lloc canònic; executar-lo i verificar el SHA abans de qualificar cap PASS.

## Acceptació conjunta encara exigible
- PHP 8.4 `php -l` dels fitxers, runner net-capacity i suites existents d'ordered-enrollment, ACK, recuperació i projecció.
- MySQL 8/InnoDB **dues sessions**: cobraments concurrents, duplicació de referència i idempotency_key, rollback després de fons, COMMIT confirmat amb resposta perduda, distribució 60+20, segon cobrament 30, zero doble moviment.
- HMAC/ACL/CSRF/HTTP amb actor real, navegador i recàrrega de factura; diferenciar 503 predispatch d'error després de dispatch.
- Reconciliació WEB postcommit i CLI privada: PENDING/replay/no duplicació quan el WEB no es pot escriure, data acadèmica i límit d'altres factures; verificar `DATA PAG` i `INSC CURS`.
- Revisions separades de #946 (UC-047, journal/estat), #969/#1221 (UC-058, notificació) i #929 (UC-023, primera F1 manual). **No bloquejar el desenvolupament del subflux de factura existent per la primera F1 manual.**

## Barreres de release
La pàgina de workspace, el POST manual, la consulta del modal i notes romanen sota **HTTP 503 incondicional predispatch**; els GET econòmics antics sota **410**. Aquests gates es retiraran només amb **acceptació conjunta explícita**, no per aquest fix. Sense merge a `main`, DDL, FTP, flag ON, secrets, SMTP, AEAT, diners reals o desplegament.

**Estats d'aquest lot:** DOCUMENTAT: sí; IMPLEMENTAT: en #903 i mirall #1218; PROVAT: regressions noves escrites, **no executades**; VERIFICAT: equivalència de blobs per API GitHub, no entorn; DESPLEGAT: no. **UC-002 global:** encara parcial, release NO-GO. Aquest document no reclassifica el desenvolupament d'UC-023.

## Enduriment posterior — imports de repartiment exactes (23/10/2026)

**Correcció de codi al front propietari #903; mirall byte-idèntic a #1218.** La funció privada `PaymentEnrollmentFundAllocationService::cents` abans acceptava un `float` de PHP i el convertia en text. Aquesta conversió perd la garantia que el valor d'origen era un decimal exacte amb dos dígits, cosa incompatible amb el contracte de traçabilitat monetària. Ara rebutja `float` abans de consultar el ledger o escriure fons, i continua acceptant imports com a cadena decimal o enter amb les validacions prèvies. No canvia l'algorisme de repartiment, locks, SQL, pagament, factura ni API.

- Fitxer de servei: blob Git `f18d67e88ae446b92dfe1e7d89aa4f9a3c6a1921`.
- Runner ampliat: `sif/tests/run-uc002-net-capacity-offline.php`, blob Git `69bdd074ef72a8395d7e1e93d91d0c9b755810fe`.
- Dues regressions noves: fracció d'inscripció en `float` i `payment_allocation.amount` en `float` rebutjats amb error 422 abans de qualsevol `INSERT`; el primer cas no obre cap consulta SQL.
- **Estat de prova:** les dues regressions s'han VERSIONAT però no s'acrediten com a PHP natiu fins a executar el runner sobre el HEAD de la branca. L'equivalència de fitxers entre #903 i #1218 és un control de blobs, no una execució.
- **Límit:** el `PaymentPayloadValidator` compartit accepta avui `float` en un altre nivell del contracte. És un punt transversal per revisar coordinadament amb les altres UC abans de fer-hi canvis; aquest lot no el modifica aïlladament.
- **Barreres preservades:** 503/410, projecció WEB OFF, sense merge a `main`, sense migració, flags, FTP ni pagaments reals.

**SUPERADA PARCIALMENT** qualsevol menció anterior que donés per complet el control de tipus numèrics a l'escriptor de lots UC-002. La resta del recorregut i de les evidències històriques es conserva, amb SHA explícits.
