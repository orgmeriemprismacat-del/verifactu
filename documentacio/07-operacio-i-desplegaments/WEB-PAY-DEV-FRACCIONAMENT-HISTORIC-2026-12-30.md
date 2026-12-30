# UC-014 · Continuïtat de fraccions WEB DEV (30/12/2026)

## Abast i contracte

Mode transitori: no es canvia cap flag, cap credencial, cap registre ni numeració fiscal, i no s'executa cap migració. El lector històric només s'habilita amb la barrera transitòria existent, SIF_ENV=development i DATABASE()=sif_dev.

- F1 nova per cada cobrament confirmat no cobert; cobrament sobre F1 nativa existent segons el planificador actual.
- Les F1 històriques tancades de CURS individual, ja importades amb prova inequívoca (factura, relació, claim original, assignació i moviment de fons), contribueixen a la cobertura pagada. No es creen ALTA ni factura nova pels imports antics, ni es reobre la factura històrica.
- No s'infereix el cobrament de WEB.PAGAMENT. Històric no migrat, factures històriques obertes, rectificades, compartides o amb identitat no acreditada: REVIEW. PACK/GRUP no s'amplien amb aquesta excepció.
- WEB reutilitza el bundle privat de connexió DEV només quan és coherent amb els valors existents i el nom de BD és web_dev; no sobreescriu contrasenyes ni flags. Si no hi ha configuració vàlida, HTTP 503 amb diagnòstic de camps sense valors.

## FTP des de main

Pujar els fitxers de runtime següents preservant ubicacions. En PAY-DEV, dins del directori sif: primer el nou lector històric, després els serveis/repositori dependents. En WEB-DEV, preservar app/inc i public. No pujar tests a producció.

- `sif/src/Service/HistoricalClosedCourseCoverage.php`
- `sif/src/Service/RedsysCourseSifBalanceGuard.php`
- `sif/src/Service/CourseInstallmentBillingContinuityGuard.php`
- `sif/src/Service/ConfirmedReceiptInvoiceRoutingPolicy.php`
- `sif/src/Service/CourseReceiptCoveragePlanner.php`
- `sif/src/Repository/CommercialCourseInvoiceCoverageRepository.php`
- `web/app/inc/WebRuntimeSecrets.php`
- `web/app/inc/WebDatabaseConfig.php`
- `web/public/pagina_inscripcions.php`

## Verificació

Proves locals PHP 8.4 (WASM, sense MySQL/Redsys): lint dels fitxers afectats; 33 assertions històriques; configuració WEB DEV; 13 billing continuity; 13 per-fraction; 10 fiscal routing. No equivalen a acceptació real. Abans del desplegament, WEB DEV retornava el fatal WEB_DATABASE_CONFIGURATION_INVALID en la pàgina d'inscripció.

Després del desplegament:
1. Accedir a una inscripció de CURS DEV i comprovar que la pàgina carrega i que es genera l'enllaç, sense enviar dades de targeta. Si falla, revisar WEB_DATABASE_CONFIGURATION_INVALID al log PHP (només els noms de camps); verificar el bundle privat existent.
2. Amb dades DEV autoritzades, consultar saldo i identitat d'una inscripció nova i d'una històrica ja conciliada. Confirmar que no es modifica cap import anterior en el simple accés.
3. Amb el TPV de proves operatiu i una matrícula de prova autoritzada, completar la primera i la segona fracció i fer la conciliació a PAY/SIF: un DS_ORDER per rebut, un CHARGE, assignacions exactes, la factura només pel descobert i el saldo WEB actualitzat al postcommit. Repetir un callback real ja rebut per comprovar idempotència, sense fer un segon cobrament.
4. Si correspon, repetir amb una F1 nativa emesa abans de cobrar i després amb un històric acreditat. Els històrics sense prova i els saldos inconsistents han de quedar explícitament en revisió. No activar ni executar el migrador per superar el bloqueig.
5. Validar correu/resguard, PDF i fitxa econòmica, també errors/retries, i provar PACK/GRUP separadament. No declarar el circuit DEV complet fins a confirmar els registres reals.

## Segona revisió · 30/12/2026

Retest HTTP físic: després d'un reload la pàgina de CURS DEV respon 503 amb «No es pot consultar la inscripció en aquest moment», en lloc del fatal anterior. No s'ha obtingut un enllaç ni s'ha enviat un cobrament.

Correccions addicionals:
- El bundle WEB DEV privat complet i coherent pot recuperar també una contrasenya de procés **buida** (mai una contrasenya no buida diferent). El lector de BD usa únicament valors verificats del mateix bundle quan el SAPI mascara putenv; no omple claus de PAY/SIF, no canvia flags ni l'entorn i continua rebutjant configuració incompleta/contradictòria. Diagnòstics sense valors: build WEB-DB-CONFIG-20261230-02.
- El migrador v3 conserva diverses línies positives de la mateixa font: s'accepten només si el rebut, cada lot, cada línia, el total i el titular/matrícula coincideixen. No s'accepten descomptes negatius, factures obertes, rectificatives ni imports compartits dins aquesta excepció.
- V3 no exporta la província. Per a comparació de continuïtat en ES, si la província històrica manca, s'utilitza el catàleg canònic de proposta fiscal del mateix CP validat. No es modifica el titular ni el document original; si CP desconegut o discrepància, REVIEW.
- Un opening_legacy_paid íntegrament històric congelat en el primer intent que ja està exactament conciliat no es torna a sumar. Prova individual d'imports, titular, claims, data anterior al dia de l'intent i saldo WEB=SIF, sense modificar el snapshot; obertures mixtes o amb dates ambigües continuen REVIEW.

FTP incremental respecte #2865, en ordre de dependència:
1. WEB: `web/app/inc/WebRuntimeSecrets.php`, després `web/app/inc/WebDatabaseConfig.php`.
2. PAY: comprovar que existeix `sif/private/checkout-release/inc/FiscalProvinceProposal.php` (ja a main via #2851; si falta, pujar-lo). Pujar `sif/src/Service/HistoricalClosedCourseCoverage.php`, després `sif/src/Service/RedsysCourseSifBalanceGuard.php`.

Si #2865 no està desplegada, també cal completar els fitxers indicats a la primera secció. No tocar el fitxer runtime-secrets.ini si la configuració existent ja és correcta. Si encara retorna 503, consultar només les línies WEB_RUNTIME_DB_CONFIG i WEB_DATABASE_CONFIGURATION_INVALID de la nova build, sense secrets. PHP-FPM real i MySQL no són accessibles des de QA local.

PHP 8.4 WASM: lint OK, 47 comprovacions històriques incloses les noves, 36 regressions de polítiques fiscals, prova WEB DEV de blancs, contrasenya contradictòria i bundle incomplet. No equival a verificació real del TPV ni del SAPI FPM. Manté sense provar PACK/GRUP i els historics oberts/no conciliats. Cap flag ni migració executada.
