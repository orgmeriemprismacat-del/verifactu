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
