# UC-019 · Elegibilitat Alumne PrisMa després de denegació: instant de decisió (17/10/2026)

**Main revisat:** `e3d5c96187f775ad2e154fab5a8975ff9ccbfcda`. **Proposta en branca PR #1060, no fusionada ni activada.** Regla ratificada en `DEC-UC019-DENEGACIO-TARIFA-2026-10-16-01`: denegar l'afiliació USOC obliga a oferir tarifa ordinària o AP si la persona hi té dret, mantenint mateixa matrícula, `VALID_DESC=2` i import total a càrrec alumne. No es crea deute USOC.

## Contradicció reproduïble

El productor `UsocSecretaryDenialOffer::prepare` obté elegibilitat AP consultant el WEB en el moment de la **denegació** (sense filtre `DATA_INSC`). El consumidor `PrismaStudentCourseCheckoutService::stageAndCreateIntent` abans calculava sempre l'elegibilitat amb `LegacyPrismaStudentHistoryRepository::findByDocument(..., $enrollment['DATA_INSC'])`, que exclou cursos pagats després de la matrícula USOC però abans de la seva denegació. Contraprova: matrícula USOC 01/01, curs pagat 01/06, denegació 17/10; secretaria ofereix AP, checkout retornava 409.

**No es resol simplement eliminant la comprovació AP general** ni canviant `VALID_DESC=2` a 1. La reclassificació té un títol propi: oferta WEB write-once i darrera decisió SIF `COMMITTED` amb actor + requestId, comprovats server-side.

## Codi en branca, sense tocar #996

- `sif/src/Service/UsocDeniedOfferCheckoutProof.php` blob `f1f2f9d1c9c7c55803bf4217878c548de695c200`: SELECT-only d'oferta WEB, identificador, preu original/descompte/net, última decisió SIF, requestId i target 0/1. Quan falta/és ambigu/canvia, retorna conflicte.
- `sif/src/Service/UsocDeniedPrismaStudentDecisionPolicy.php` blob `087c6a5f08ed1492235c2df8a6af670c16270b4f` (**nou**): accepta únicament la prova retornada pel lector anterior amb `target_type=1`, compara id inscripció/IDPAG, source `UC019_DENIED_AP_FROZEN_V1`, id preu, requestId i diners cèntim a cèntim. Genera regla idempotent i evidència `USOC_DENIAL_OFFER`, no autorització bancària.
- `sif/src/Service/PrismaStudentCourseCheckoutService.php` (**adaptat**, sense PR activa propietària detectada): només si el **resolver server-side** retorna `price_rule_version=UC019_DENIED_AP_FROZEN_V1`, rellegeix `LegacyCourseSnapshotRepository`, exigeix `UsocDeniedOfferCheckoutProof::load($sif,$web,$context,1)` i obté la decisió `fromProof`. Així deixa d'usar el rellotge d'alta original per a **aquesta** oferta denegada. Les matriculacions AP ordinàries continuen amb `PrismaStudentDiscountPolicy` i el seu historial de la data de matrícula. Els mateixos guards de saldo SIF, panys, cobertura factura prèvia, idempotència, confirmació de facturació i DS_ORDER continuen executant-se més endavant.
- `sif/tests/run-uc019-denied-ap-decision-pure.php` blob `1414656069421b32bc82df38e2b11598bb88fd0a`, **33 PASS / 0 FAIL** en PHP 8.4.24. Inclou exemple de matrícula anterior a l'elegibilitat, preus manipulats/float, requestId canviat, pagador, ids invalids i dades no concordants. El test és **pur** de la política; no invoca tota la classe checkout amb repositoris/DB reals.

**No s'ha modificat** `RedsysCoursePaymentIntentService.php`, que continua sent propietat de la PR #996. El seu `VALID_DESC===1` encara evita arribar al nou camí després de denegar USOC. #996 ha de reconèixer estrictament la prova immutabilitzada per a AP target 1 i ordinària target 0; qualsevol denegació documental o oferta absent ha de continuar bloquejada. El token `usoc2` és accés, no cobrament.

## Estats de prova i entorn

**PASS:** PHP lint de classe nova i runner, 33 casos purs; reader prova 55 casos en PDO simulat. **Revisió estàtica:** codi de `PrismaStudentCourseCheckoutService` preserva branca AP ordinària i els guards de pagament posteriors, a validar sobre checkout real. **NO EXECUTAT:** `php -l` i suite completa de servei des d'un checkout natiu, MySQL/doble sessió, GET/POST/CSRF/HMAC, preflight Redsys, callback, factura, SMTP, AEAT, PRE i E2E. Cap merge/DDL/FTP/flags/deploy.

**NO-GO encara:** unificació amb guard de #996, context/versió immutable, reversió i proves d'entorn; tampoc no tanca la congelació de preu ordinari de #978 ni el circuit de factura/cobrament d'entitat. SUPERADA PARCIALMENT la diagnosi antiga «la data AP del checkout no diferencia la denegació» **per aquest codi en branca**, sense qualificar la UC com a integrada o operativa.

## Enduriment posterior del mateix lot — bypass intern i oferta ordinària

**SUPERADA PARCIALMENT** la interpretació prèvia segons la qual el consumidor AP només distingia la regla a partir de l'snapshot: `PrismaStudentCourseCheckoutService.php` és ara també responsable de tornar a llegir `TIPUS_DESC`, `VALID_DESC`, `USOC_PAYMENT_MODEL`, `ENTITAT` des de WEB; no depèn del paràmetre de preu per autoritzar un estat documental denegat. Invoca `UsocPrismaStudentCheckoutStatePolicy::resolve` **abans** de consultar el dret històric o l'oferta. Per a `TIPUS_DESC=1 / VALID_DESC=2` només accepta la versió congelada UC019 i passa per `UsocDeniedOfferCheckoutProof`; per a AP ordinari validat amb `VALID_DESC=1` manté la política històrica. La versió congelada no pot fer-se servir amb una inscripció aprovada convencional. **Lector i política integrats en aquesta PR, no a main.**

- `sif/src/Service/UsocPrismaStudentCheckoutStatePolicy.php` blob `40e1e8aca403e11ea7cc9cffc96c360d89b4c743` i `sif/tests/run-uc019-denied-ap-route-pure.php` blob `f9220593fcb09c60b166e6b7e3f6be36bbee1a51`: **46 PASS / 0 FAIL** PHP local, incloent estats malformats, intent de downgrade a regla normal, model d'entitat residual i caller intern.
- `sif/src/Service/PrismaStudentCourseCheckoutService.php` blob `f9b5a965e19e8139ecfe1024987c05cc89ef1a72`: consulta ampliada i new state-policy wire. Revisió estàtica de la diferència contra main; **PHP lint de classe sencera i regressions de checkout natiu NO EXECUTADES**, pendent d'entorn amb arbre complet. No atribuir-li els 46 PASS del policy pur.
- El lector `UsocDeniedOfferCheckoutProof.php` blob `631b23cd21405b3f99bafd503f5824c96b7edac4` valida ara la unicitat física de `curs(ANY,MES,CURS)` amb `LIMIT 2` i exigeix els mateixos `ID_PREU` i `HORES` del context. **64 PASS / 0 FAIL** amb PDO simulat, incloent curs absent/duplicat o canviat; una fila arbitrària del lector compartit no dona permís de preu.

### Denegació cap a tarifa ordinària (target 0)

`sif/src/Service/UsocDeniedOrdinaryPricePolicy.php`, blob `d85306992d19c5695b45c6634015e49007dbd30f`, pren únicament la prova server-side `UsocDeniedOfferCheckoutProof::load(...,0)`, comprova `TIPUS_DESC=0/VALID_DESC=2`, identitat de matrícula, IDPAG/ID_PREU, requestId de denegació i que `base=net=A_PAGAR`, `discount=0`, `USOC=0`. Retorna la versió `UC019_DENIED_ORDINARY_FROZEN_V1` i la procedència, **sense registrar cap intenció**, factura o cobrament. `sif/tests/run-uc019-denied-ordinary-price-pure.php`, blob `e730a7040cd3fcd8ba2ec2391fb10da159957af3`: **39 PASS / 0 FAIL** (policy pur).

**Encara pendent al front propietari #996:** cablejar el guard PAY tant per AP target 1 com per tarifa ordinària target 0, exigint prova i consentiment/reconfirmació del preu abans de DS_ORDER i cobertura econòmica, incloses vies de creació internes. Els nous policies no substitueixen el bloqueig extern `VALID_DESC===1` actual ni les proteccions de factura, callback i pagament. No modificar #996 aquí.

### Release gate local (sense dades)

`sif/scripts/preflight-uc019-functional-code.cjs` i `sif/tests/uc019-functional-code-preflight.test.cjs` inclouen específicament el writer #978, el guard PAY #996, lector afiliació immutable, models de denegació i manifest de runtime. **14 PASS / 0 FAIL** en fixture sintètica Node; l'eina real és només revisió estàtica i `operational_go=false` sempre. Sense arbre complet, MySQL 8, PHP mòdul, HTTP i E2E, la integració continua NO-GO. El manifest d'aquesta branca declara **904 SIF** i **651 WEB runtime** abans de reconciliar el manifest de #978. No se n'ha executat l'assemblatge real.
