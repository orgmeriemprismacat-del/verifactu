# UC-002 — Inventari actual de codi i traçabilitat (2026-10-05)

Aquest inventari substitueix l’inventari de la primera versió de la PR #167. El flux canònic és el del `main` actual.

## Superfície intranet

- `codi-drive/intranet-actual/alumnes-pagaments.php` — entrada de la pantalla.
- `codi-drive/intranet-actual/js/alumnes-pagaments.js` — cerca, workspace econòmic i ordres de cobrament.
- `codi-drive/intranet-actual/ajax/alumnes/buscarInfomacioPagament.php` — cerca de factures/situació SIF.
- `codi-drive/intranet-actual/ajax/alumnes/mostrarModalInfoPag.php` — càrrega del detall econòmic.
- `codi-drive/intranet-actual/ajax/alumnes/efectuarPagament.php` — frontera de mutació SIF.
- `codi-drive/intranet-actual/SifPaymentWorkspace.php` — decisions de flux i construcció de payload.
- `codi-drive/intranet-actual/SifInternalApiClient.php` — client intern signat.
- `codi-drive/intranet-actual/LegacyInvoiceReadContext.php` — sessió/context de lectura.
- `codi-drive/intranet-actual/LegacyInvoiceMutationAuthorization.php` — autorització de mutació.
- `codi-drive/intranet-actual/SifAuthenticatedActor.php` — actor/rol per al SIF.

## Superfície SIF

- `sif/public/api/payments/register.php` — endpoint intern de registre.
- `sif/src/Service/PaymentAuditContextFactory.php` — context d’auditoria.
- `sif/src/Service/PaymentActionGateway.php` — traça REQUESTED/terminal.
- `sif/src/Service/PaymentPayloadValidator.php` — validació del payload.
- `sif/src/Service/PaymentService.php` — idempotència i orquestració del registre.
- `sif/src/Repository/PaymentRepository.php` — persistència del moviment i assignacions.
- `sif/src/Domain/PaymentStatusCalculator.php` — estat de cobrament.
- `sif/src/Repository/PaymentActionEventRepository.php` — auditoria d’accions.

## Dades afectades

- `payment_transaction`;
- `payment_allocation`;
- `payment_external_receipt_claim`;
- `factura.ESTAT_COBRAMENT`;
- `payment_action_event`.

El cobrament d’una factura existent **no ha de modificar l’import fiscal de la factura ni generar una factura nova**.

## Derivacions obligatòries

- Redsys/TPV → conciliació.
- Excés → UC-104.
- Reassignació/repartiment → UC-105.
- Família fiscal rectificada → UC-05.
- Compensació → flux de saldo/crèdit.
- Pagament parcial → conserva cronologia i assignacions.

## Proves ja presents al main rellevants per UC-002

- `sif/tests/Integration/Uc002PaymentApiBoundaryTest.php`;
- `sif/tests/Integration/Uc002LegacyPaymentBoundaryTest.php`;
- `sif/tests/Integration/RegisterPaymentTest.php`;
- `sif/tests/Integration/ManualPaymentServiceTest.php`;
- `sif/tests/Integration/InternalApiAuthenticatorTest.php`;
- `sif/tests/Unit/SifPaymentWorkspaceTest.php`;
- `sif/tests/Unit/SifInternalApiClientTest.php`;
- `sif/tests/Unit/PaymentPayloadValidatorTest.php`;
- `sif/tests/Unit/PaymentActionGatewayTest.php`;
- `sif/tests/Unit/PaymentActionEventRepositoryTest.php`;
- `sif/tests/Unit/PaymentStatusCalculatorTest.php`.

## Artefactes de la PR antiga que no formen part del runtime final

No formen part de la solució canònica després de la reconciliació:

- `SifExistingInvoicePaymentAccess.php`;
- `Uc002LegacyInvoiceSelectorResolver.php`;
- `Uc002LegacyPaymentProjectionApplier.php`;
- `Uc002SifPaymentRenderer.php`;
- `sifPagamentFactura.php`;
- `sifPagamentFacturaToken.php`;
- serveis `ExistingInvoice*` específics del pont anterior.

La seva funcionalitat ha de ser absorbida, quan correspongui, pels serveis SIF transversals del `main`, no per una segona ruta UC-002.
