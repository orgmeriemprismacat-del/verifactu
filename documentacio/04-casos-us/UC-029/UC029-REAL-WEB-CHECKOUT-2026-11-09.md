# UC-029 / UC-014 — Consum REAL de saldo en matrícula WEB-DEV

**Data:** 09/11/2026  
**Encàrrec:** «arregla-ho; si poso WEB_CREDIT_BALANCE_MODE=real funcionaria?»  
**Resposta comprovada:** no. `real` no proporciona actualment ni sessió WEB d'un titular ni lectura de crèdit; només oculta la targeta sintètica.  
**Seguiment canònic:** issue #1619. **Estat:** PARCIAL / NO-GO de checkout, sense desplegament ni activació.

## Fonts de veritat existents

- WEB: `web/public/ajax/enviarInscripcio.php`, `CourseRegistrationPriceGuard` i el JavaScript d'inscripció bloquegen intencionadament qualsevol `aplicarSaldo=1` enviat pel navegador.
- SIF: `CreditBalanceService::applyCreditByUuidInTransaction` escriu realment `credit_balance`, `payment_transaction` COMPENSATION, `payment_allocation` i `enrollment_fund_movement`. Exigeix factura ISSUED i titular fiscal compatible. `sif/public/api/credits/apply.php` requereix HMAC, rol i idempotència.
- Intranet: UC-029a ja ofereix una ordre autenticada `prepare→confirm` **per factura existent** amb ACK recuperable. No és un checkout públic.
- Facturació abans de pagar: UC-004/069 té emissor i confirmació fiscal atòmica, però `/api/factures/before-payment.php` es troba en 503 previ a l'autenticació i la seva pantalla Intranet també té 503.
- `OrdinaryEnrollmentPaymentProjection::sync` contempla les compensacions SIF i actualitza WEB **després del commit**, amb els seus controls de coherència. Cal validar específicament el tipus de factura/descompte de curs.
- Identitat: PR #1598 és DRAFT, i el seu ACK backend no crea una sessió browser-bound; no és permís de disposició de fons.

## Tall de codi d'aquesta branca — una dependència tècnica, no la solució completa

`sif/src/Service/Uc069DevHttpGate.php` introdueix preflight **exclusivament en DEV**. Permet passar a l'endpoint UC-069 existent només si simultàniament:
- `SIF_UC069_DEV_HTTP_RELEASE_ENABLED=1` en runtime privat;
- `SIF_ENV=development` i DSN MySQL amb `dbname=sif_dev`;
- host exacte `pay-dev.prisma.cat`, HTTPS, mètode POST i Content-Type JSON;
- runtime secrets carregats exclusivament des del loader privat existent.

Si falla qualsevol condició, retorna el mateix codi 503 `UC069_SIF_HTTP_RELEASE_PENDING` **abans de l'autoload, la BD i l'emissor**. Encara quan es passa la porta, segueixen obligatoris l'autenticador HMAC, la resolució de rols, l'acceptació `confirmed_fiscal_snapshot` de UC004-V2, el fingerprint immutable i la prova fiscal dins la mateixa transacció. Aquesta porta **no s'ha activat** ni autoritza cap escenari de producció.

Proves: `Uc069DevHttpGateTest` (matriu d'entorn i host) i `Uc069DevHttpBoundaryTest` (ordre de verificacions). El contracte pur del gate s'ha executat en PHP 8.4 CLI local: **13/13 PASS**, amb lint PHP. La prova del codi complet UC-069 i HTTP real/BD/consentiment no estan executades.

## Flux que encara cal programar perquè WEB funcioni amb `real`

1. Un titular autenticat en el portal inicia la vinculació amb un estat anti-login-CSRF al **mateix navegador WEB**; el SIF revalida la titularitat real, sense fer cap consulta pública per DNI aportat en un formulari.
2. Lector privat SIF per crèdit monetari elegible per curs i titular, separat de `novice_promotion_grant`; no mostrar UUIDs ni dades fiscals al navegador.
3. WEB registra `ID_INSC/IDPAG` i dades fiscals confirmades; la factura, plena o per fracció segons acord fiscal, s'emet amb el guard d'UC-069 i la seva seqüència/hash.
4. El SIF bloqueja saldo i factura, consumeix el valor elegible amb `CreditBalanceService` i deixa `COMPENSATION`, `payment_allocation` i moviment de fons correctament atribuïts. El valor editat del navegador només és import **sol·licitat**, mai saldo disponible verificat.
5. La projecció WEB postcommit reconcilia l'import consumit; si falten diners, PAY crea Redsys **TEST** només per la diferència congelada i verifica `DS_ORDER`, callback, worker i ACK. Amb saldo total, no iniciar Redsys de zero euros.
6. En qualsevol timeout, import canviat, doble submit, resolució d'un altre titular o pendent de revisió: mantenir un cas durable consultable i reintentar la **mateixa** operació, sense noves factures/compensacions.
7. Postflight amb tres BD: `web_dev.inscripcions`; `sif_dev.credit_balance`, `factura`, `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`. Provar dos terminals en concurrència i una denegació sense efecte econòmic.

**No desactivar** `COURSE_CREDIT_CHECKOUT_NOT_AVAILABLE` ni encendre `WEB_CREDIT_BALANCE_MODE=real` com a solució mentre faltin 1–6. No barrejar la PR #1620 (`SIMULATION_ONLY`) amb aquest flux.

## Estat del lliurament

- **Implementat en branca:** porta DEV per al servei de facturació prèvia, i proves de política.
- **Sense prova d'entorn:** PHP/MySQL8 integrat, navegador, Moodle DEV, PAY-DEV, Redsys TEST, AEAT, FTP.
- **Pendent de desenvolupament:** sessió WEB, lector real, coordinació de factura+compensació, llançament Redsys pel pendent i recuperació.
- **No fusionat ni activat:** cap canvi de runtime fins que l'acceptació econòmica/fiscal estigui verificada.

**La definició de GO és una matrícula WEB-DEV de prova real que deixa saldo, factura i compensació verificables a les taules SIF, no un JSON de sessió ni una pantalla de previsualització.**

## 09/11 — Nou servei real d'emissió i compensació atòmica (sense WEB encara)

A la mateixa PR s'ha afegit:
- `Uc029AtomicCourseCreditInvoiceCommand`: rep únicament una ordre **interna i autoritzada** de titularitat fiscal; revalida que hi ha una sola matrícula, una factura original F1 `ISSUED` abans de cobrar, `fact_rels` exclusiva, BD SIF física `sif_dev`, import exacte, UUID i idempotència de l'ordre. El `CreditBalanceService::applyCreditByUuidInTransaction` existent escriu COMPENSATION, payment_allocation, moviment de fons i decrement del saldo **dins la mateixa transacció que l'InvoiceService**.
- `InvoiceBeforePaymentCommandService::confirm` admet un callback intern opcional després de registrar acceptació fiscal UC069. No canvia els consumidors actuals. Si el consum falla, la transacció fiscal/compensació es revoca; en una factura reutilitzada exigeix que ja existeixi la mateixa ordre de compensació.
- `/api/credits/settle-new-course-invoice.php`: API interna de SIF-DEV protegida per HMAC, permisos fiscals UC-004 + allowlist independent UC-029 i dos flags separats. No hi ha ruta pública WEB, cap consulta per DNI ni cap consum de saldo editable de sessió. Accepta un snapshot fiscal UC004-V2 revalidat i una ordre de crèdit acreditada per operador.
- Retorna `pending_after_compensation`, però `web_projection_status=PENDING_POSTCOMMIT` i `redsys_intent_created=false`: **no és GO del checkout WEB**.

**Activació:** no s'ha realitzat. Els exemples de runtime estan comentats: `SIF_UC069_DEV_HTTP_RELEASE_ENABLED`, `SIF_UC029_REAL_CREDIT_DEV_ENABLED`, `SIF_UC029_REAL_CREDIT_WRITE_ROLES`. No activar sense evidència HTTP/MySQL, consentiment fiscal i validació de permisos.

**Proves versionades:** `sif/tests/run-uc029-real-credit-input-pure.php` i `sif/tests/uc029_atomic_credit_checkout_boundary.cjs`. Tests de transacció/concorrència reals, HTTP amb HMAC, replay after COMMIT, projecció WEB, Redsys TEST i cas 100% saldo pendents.

**Requisit pendent explícit:** identitat WEB del comprador, lector monetari SIF per titular verificat, pagament WEB reconciliat postcommit i Redsys TEST pel pendent, més els casos de fallada del nou endpoint. No exposar aquest endpoint al navegador, només a actors interns autoritzats.

