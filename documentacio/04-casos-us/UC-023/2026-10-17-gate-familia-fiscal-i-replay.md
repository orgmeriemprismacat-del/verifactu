# UC-023 — Gate de família fiscal activa per a fraccions noves (17/10/2026)

**Estat:** IMPLEMENTAT en #929 (sense merge a `main`), PROVAT LOCALMENT només en política pura, NO-GO operatiu. No s'ha modificat `codi-drive/`, `original/`, UI #903, secrets, DDL, flags, ni entorns.

## SHA, propietat i regles

- Main revisat en aquesta continuació: `89859625f94629c56d83649cf7c62358a962f22d` (16/10 22:16Z). PR #929 era `28289e9004adef212c078ba75b03e0a1150735fb` abans del lot; es preserva la procedència dels 22 fitxers anteriors.
- PR #903, consumidor d'UC-002/023: `fbb3e7977703031fc719317368dfbe58dc37216d`, OPEN/DRAFT. Els 503 de la pantalla i l'AJAX es mantenen; aquest canvi només és SIF.
- DEC-GOV-2026-10-11-01 i DEC-FRAC-2026-10-11-01/05: nova fracció sobre factura vàlidament emesa, sense F1 duplicada; rectificació, baixa i devolució no equivalen a un nou saldo disponible. El pagament confirmat històric conserva la seva identitat.

## Defecte i reparació executiva

`PaymentRepository::assertAllocationsWithinOutstanding` ja bloquejava `ESTAT_FACTURA=RECTIFIED`, sèrie R i tipus R, però podia acceptar un nou `INSTALLMENT_PAYMENT` sobre una factura original que seguia etiquetada `ISSUED` malgrat tenir fila a `factura_rectificacio`. També acceptava estats no emesos desconeguts si no eren literalment `RECTIFIED`. Aquests estats no constitueixen cobertura activa acreditada. No s'eliminen guards existents ni s'autoritza el càlcul de nova obligació després del lifecycle.

Ara, només per a **fraccions noves** etiquetades `INSTALLMENT_PAYMENT`:

1. `PaymentRepository` obté la factura amb `FOR UPDATE` dins la transacció de `PaymentService`. Consulta el vincle `factura_rectificacio.UUID_FACTURA_RECTIFICADA` amb lectura bloquejant `FOR UPDATE`. `InstallmentInvoiceEligibilityPolicy` exigeix `ESTAT_FACTURA=ISSUED`, tipus/sèrie fiscal no rectificatius i **cap rectificació vinculada**.
2. Una família inactive/rectificada retorna **409** abans d'INSERT de `payment_transaction`, `payment_allocation`, `enrollment_fund_movement`, auditoria positiva o projecció. Cap redirecció automàtica cap a l'antiga F1.
3. `PaymentRepository::assertInstallmentAllocationsAllowed` exigeix `movement_type=CHARGE` per un `INSTALLMENT_PAYMENT` nou; REFUND i COMPENSATION tenen vies autoritzades separades. Validesa de tipus, import, matrícula i saldo existent continua.
4. El **replay** de la mateixa clau/payload sobre un pagament `CONFIRMED` ja creat passa per `PaymentService::reuseSameIdempotencyPayment` abans de la comprovació de fracció nova. No es reassigna un rebut antic per l'estat actual, ni s'emet una factura nova; el terminal REUSED pot registrar auditoria de consulta/reintent segons la ruta.
5. La lectura de vinculació és `SELECT ... FOR UPDATE` sobre una transacció de pagament existent, no una prova substitutiva de coherència de locks de tots els writers de rectificació; encara cal provar dos processos MySQL 8 i l'ordre de bloquejos a UC-021.

**SUPERADA PER aquest increment en branca** la conclusió del dossier 16/10 que la ruta nova només distingia `RECTIFIED` per text/serie. Continua vigent la prohibició de reactivar cobrament sobre famílies transformades fins que el flux econòmic #702 demostri cobertura i autorització reals. Això no reclassifica l'històric ni converteix aquesta PR en merged.

## Fitxers i proves

- `sif/src/Service/InstallmentInvoiceEligibilityPolicy.php`: política nova pura, blob `ede9b6a4543d7233eb656b4bc6510f2ac6c1bb26`.
- `sif/src/Repository/PaymentRepository.php`: política connectada sota locks; no escriu nous camps, no altera identitat/hash/replay.
- `sif/tests/Unit/InstallmentInvoiceEligibilityPolicyTest.php`: tres mètodes, blob `59f6518048eee34018dbf6b8955af15aceb126c2`.
- `sif/tests/Unit/InstallmentAllocationOwnershipCaseTest.php`: cobreix denegació REFUND/COMPENSATION abans de consultes o writes.
- `sif/tests/run-uc023-unit-no-db.php`: incorpora la nova classe a la suite.
- `sif/tests/Integration/ManualInstallmentPaymentServiceTest.php`: 3 casos afegits (cancel·lat, vincle rectificatiu, replay antic després de canvi d'estat).
- `sif/tests/Integration/InternalInstallmentPaymentGatewayTest.php`: 2 casos afegits (denegació/traça de workspace i replay immutable/lot únic).

**PASS executat en PHP CLI 8.4.24, en còpia local de quatre fitxers amb Git blob SHA idèntics a GitHub:** policy `ede9b6a4`, test `59f65180`, `Assert.php@d0d2e652`, `SifException.php@666b776e`; `php -l` de policy/test/Assert/excepció, 9 asserts funcionals de política i 3 mètodes unit executats, 0 falles. No s'ha reproduït PHP complet de `PaymentRepository` en local; per tant no es declara un PASS transaccional.

**NO EXECUTAT / no acreditat:** runner complet UC-023 (requereix `mbstring` nativa, absent localment), suites MySQL 8, canvi de factura concurrent, reintents/rollback amb BD, HMAC/nonce HTTP real, navegador, SMTP, PDF/QR/AEAT, PRE/PROD i deploy. GitHub Actions històricament mostra jobs sense passos executats; el resultat CI no prova els casos afegits.

## Criteris posteriors per activar

- Confirmar que l'usuari del SIF veu `factura_rectificacio` i `factura.ESTAT_FACTURA` al seu esquema aïllat i que l'índex de relació suporta el `FOR UPDATE`.
- Provar nova fracció sobre A/F1 ISSUED + fact_rels INSCRIPCIO, baixa/cancel·lació, rectificació en dues sessions, import sobrant, idempotència i lot immutable. Un error 409 no ha de crear CHARGE/assignació/lot; un replay antic confirmat ha de mantenir UUID.
- Executar `php sif/tests/run-uc023-unit-no-db.php` i les dues classes d'integració a MySQL 8, preservant l'E2E ajornat del hosting.
- Coordinació amb #903 per disponibilitat, notificació, projecció WEB i actor. No llevar 503/410, fer merge, migració o activar flags sense aprovació separada.

**Límit:** ni el preflight ni una prova unitaria decideixen cobertura d'un nou cobrament posterior a canvi/baixa/devolució; aquest subcas continua explícitament en #702.
