# UC-014 — confirmació fiscal abans de Redsys (12/10/2026)

**Decisió funcional aprovada:** DEC-PAY-BILLING-CONFIRM-2026-10-12-01, documentada a [#713](https://github.com/orgmeriemprismacat-del/verifactu/pull/713).

**Estat d'aquesta implementació:** branca de codi **parcial, NO-GO, sense desplegament ni evidència E2E**. Aquesta branca resol la part del **checkout de curs UC-014 en mode SIF 1/1**, no acredita que les altres famílies de checkout (PACK, GRUP, REGAL, TALLER) ni el mode legacy 0/0 hagin incorporat el pas obligatori.

## Contracte implementat en aquesta branca

1. Formulari de pagament de curs → POST privat de PAY `/confirmarFacturacioAuto/` → **dades fiscals editables** → confirmació server-side → POST `/efectPagAuto/` → intenció SIF → Redsys.
2. La ruta de confirmació accepta només POST i només en mode `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1` i `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`; es manté la configuració de drenatge 0/0, 1/0, 0/1 sense crear intencions SIF il·legítimes.
3. Token UC-014 signat, curs/inscripció i import recalculats des de BD, sessió HTTPS amb cookie HttpOnly/SameSite=Strict, CSRF, límit temporal i nonce vinculat a identitat/quantitat. El pas següent **falla tancat** si falta la confirmació; la pantalla no inicia un cobrament.
4. Les dades fiscals confirmades són `name,nif,address,cp,city,province,country,email`. Les dades declarades del titular/pagador `name,document` s'emmagatzemen separadament i **no proven per si soles l'origen bancari dels fons**.
5. El PAY envia el registre de confirmació dins del POST **servidor-servidor signat**. El SIF valida format, vigència i estructura abans de crear una intenció; desa `confirmed_billing`, `declared_payer` i `billing_confirmed_at` a la instantània immutable `redsys_payment_intent.SNAPSHOT_JSON`.
6. Els reintents pendents només reutilitzen `DS_ORDER` quan les dades de facturació i el pagador declarats coincideixen amb la versió congelada. Canviar qualsevol dada amb intenció en vol exigeix conciliació/no-GO; no es reescriu una factura existent.
7. Els constructors de factura de curs i USOC d'alumne prefereixen el destinatari **confirmat** del snapshot per a intencions noves; les intencions legacy sense aquesta dada continuen amb la lectura anterior. L'emissió USOC entitat conserva el seu procediment independent.
8. Els manifestos i rutes PAY incorporen els fitxers nous per a un futur paquet FTP controlat. Ni arxius privats, ni claus, ni credencials s'han publicat.

## Auditoria posterior del contracte i integració de main

- Corregit el control HTTP del pas nou: només HOST PAY del mateix entorn, POST i `Origin`/Fetch Metadata coherents; WEB no pot utilitzar aquest handler directament.
- La consulta del pagador declarat es valida abans d'obrir la sessió PHP. Els altres comprovants continuen protegits per l'HMAC d'UC-014 i el snapshot server-side.
- Actualitzats els tests existents de `RedsysCoursePaymentIntentServiceTest` perquè `createForPayCheckout` exigeix `billing_confirmation`. Afegits els casos de falta de confirmació i canvi de NIF amb `DS_ORDER` pendent.
- Afegides proves específiques als constructors fiscals CURS i USOC: destinatari congelat preval sobre dades legacy; un snapshot fiscal incomplet no activa fallback.
- Nou `web/tests/uc014_billing_checkout_wiring_test.cjs` per inspeccionar rutes, ordre guard→SIF→Redsys, transmissió, builders i inventari release. S'ha fet també una **comprovació estàtica remota de 14 invariants, amb 14 coincidències positives** contra els fitxers GitHub; no equival a executar Node/PHP ni a una prova E2E.
- S'ha reconciliat la branca amb el `main` que acabava a `cbe8301b`: 10 fitxers modificats a main, cap solapament amb els 21 fitxers de la branca. Commit de reconciliació `5496939a`, `behind=0` al tall, preservant la totalitat de canvis actuals. No és fusió a `main`.

## Proves afegides, encara NO executades

- `sif/tests/Unit/CourseBillingConfirmationPolicyTest.php`: unitari sense BD registrat a `run-pay-domain-tests.php` i `run-uc014-tests.php`; destinatari/pagador diferents, timestamp, controls invàlids, replay.
- `sif/tests/Integration/LegacyCourseInvoicePayloadBuilderTest.php`, `LegacyUsocInvoicePayloadBuilderTest.php` i `RedsysCoursePaymentIntentServiceTest.php`: casos additius de factura confirmada i reintents.
- `php web/tests/uc014_billing_confirmation_test.php`: sessió, CSRF, nonce, identitat, import, separació fiscal/pagador i invalidació.
- `php sif/tests/run-course-billing-confirmation-pure.php`: política de dades rebudes pel SIF, revalidació fiscal/pagador, caducitat i reintents amb snapshot.
- `node web/tests/uc014_billing_checkout_wiring_test.cjs`: estructura de rutes/guards/SIF i dependències de release.
- `sif/tests/Unit/PayWebRouterTest.php` comprova totes les rutes `post` a partir del manifest actual, sense afegir-ne cap exclusió.
- Pendent en entorn segur: PHP lint real del paquet, preflight/integritat, test MySQL de creació i doble enviament, concurrència, canvi de destinatari, `REVIEW`, caducitat, Redsys sandbox, callback, worker, PDF/QR i recuperació factura.

## Limitacions i bloquejos de GO

- **Fora de l'abast d'aquesta branca:** PACK/GRUP/REGAL/TALLER, transferències i la fase de checkout legacy 0/0. El requisit global de la #713 **no s'ha de marcar com completat**.
- La validació fiscal definitiva del NIF/CIF estranger i de la domiciliació no es pot acreditar només amb controls sintàctics. Cal comprovar el validador fiscal final i les polítiques segons destinatari en PRE.
- Un usuari que declara que paga no és necessàriament el titular bancari dels fons; no atribuir automàticament propietat de fons per aquestes dades.
- La publicació es fa per **FTP**, no es requereix shell al servidor. `sif_dev` i el WEB-DEV físic encara no estan preparats per fer E2E; no declarar PASS remot.
- No modificar dades fiscals d'una factura emesa; utilitzar el procediment de rectificació.

**Conseqüència:** aquest canvi es pot revisar com a PR de codi parcial d'UC-014; no fusionar com a solució global de #713 ni activar en PROD sense les proves i les altres adaptacions.
