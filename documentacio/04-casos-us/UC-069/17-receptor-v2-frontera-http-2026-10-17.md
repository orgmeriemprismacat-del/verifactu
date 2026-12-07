# UC-069 · Integració selectiva del receptor HTTP SIF UC004-V2 (17/10/2026)

**Base** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. **Propietària #944**; tram signador corresponent a #1064 DRAFT. Aquesta candidata no està habilitada ni desplegada.

## Publicat en aquesta candidata

Importats literalment i comprovats per Git blob des del HEAD de #944:
- `InvoiceBeforePaymentHttpInputValidator.php` — `bf1823e4205f8900d11cb9afe017b7f24e8b2436`
- `InvoiceBeforePaymentRecipientInput.php` — `e0b099062de927610ecf9712731f6d4d2661aa0c`
- `InvoiceBeforePaymentProvinceInput.php` — `9980a7dd7e15931ae999e6cad2f5d572d5611483`
- `sif/public/api/factures/before-payment.php` — `14f12c371a11cb77b33617edccf523f30bb5e60e`
- `InvoiceBeforePaymentHttpInputValidatorTest.php` — `cd27e2e440647913ae1d5064ca7f349c1c3bd934`
- `run-uc069-http-validator-unit-no-db.php` — `c97d7fc07fe4f6d34e4e9bcac2ff9e3114e74fec`
- `run-uc069-sif-http-consent-no-db.php` — `3a74e24a93dddf5beb4eb83ca8e8f7eb16b00f81`

**Invariants:** UC004-V1 preview-only; UC004-V2 exigeix país explícit i consentiment literal `true` a confirmació, manté tipus/país documental sense inferir-los del domicili; rebutja arrays JSON malformats/deserialitzats com objectes, observacions invàlides, unicode i dades sense procedència. Context d'actor/rol/request ID deriva exclusivament de l'autenticació interna, no del navegador. `IDOtro` continua OFF.

## Per què NO es fusiona encara a main

Aquesta és **la frontera de validació**, no l'executor de confirmació fiscal. La #944 conserva `InvoiceBeforePaymentCommandService`, `InvoiceBeforePaymentFiscalConfirmationRepository`, el consentiment, les connexions de preparació, persistència/replay i el gate de publicació HTTP. Això s'ha d'integrar coherentment abans de qualsevol execució. El client HMAC de #1064 encara és DRAFT, i la UI INTRANET roman 503. No donar l'acceptació per persistent ni desbloquejar l'endpoint per aquests quatre fitxers.

## Proves

Proves de no BD incloses per executar quan es disposi del checkout complet:
```bash
php -n sif/tests/run-uc069-http-validator-unit-no-db.php
php -n sif/tests/run-uc069-sif-http-consent-no-db.php
```
**No executades en aquesta intervenció.** Verificada només igualtat dels blobs i compatibilitat documental dels contractes; no MySQL, HMAC/TLS real, concurrència, Redsys, AEAT, XML/PDF, SMTP o hosting. Cap flag, migració, deploy o merge a main.
