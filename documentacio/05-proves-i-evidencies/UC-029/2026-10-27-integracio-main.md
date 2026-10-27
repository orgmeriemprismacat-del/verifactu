# UC-029 — evidència de reconciliació amb main, 27/10/2026

Autorització: DEC-UC029-INTEGRACIO-MAIN-2026-10-27-03, «si esta tot implementat,
fusiona amb el main». Implementació local completada segons el contracte UC029;
no s’atorga GO operatiu ni s’integren dependències obertes d’UC090.

## Identitat i preservació

```json
{
  "base": "159745089",
  "source_commit": "a57840cb8",
  "main": "0250a89b0",
  "reviewed_merge": "2ef04ef2f7ac5314b0e1586b87749da106e2e5c3",
  "uc029_paths": 44,
  "main_paths_preserved_without_overlap": 137,
  "uc029_paths_identical_without_overlap": 39,
  "shared_paths": [
    "00-control/01-governanca/registre-decisions.md",
    "documentacio/README.md",
    "sif/config/pay-domain-deployment.json",
    "sif/src/Repository/PaymentRepository.php",
    "sif/tests/README.md"
  ],
  "manifest_main_preserved": true
}
```

Únic conflicte textual resolt a l’índex documentacio/README.md, conservant les
entrades UC029, UC081 i UC088. Revisat el delta de PaymentRepository respecte
de main: exclusivament la distinció de PROVIDER_REF d’una compensació de saldo;
el nou guard de receptor UC088 es preserva. Manifest PAY sense perdre entrades.

## Proves repetides al codi reconciliat

- `php sif/tests/run-uc029-tests.php`: **59 PASS / 0 FAIL** (PHP 8.4.27/MySQL 8.4,
  API HTTP/HMAC, client Intranet real, CLI i processos/connexions concurrents).
- `node intranet/tests/credit-creation.browser.cjs`: **5 PASS / 0 FAIL**
  (Chromium, pàgina/JS reals, transport JSON simulat).
- `php sif/tests/run-uc088-payment-single-recipient-mysql.php`: **6 PASS / 0 FAIL**.
- Sintaxi de **27 PHP** del delta: PASS; `node --check` de dos JS: PASS.
- `git diff --check origin/main...HEAD`: PASS.

Les proves completen correctament sense canviar les fonts després d’executar-les;
el commit posterior només afegeix aquesta evidència i l’addenda documental.
Les sis fallades prèvies de consumidors, contrastades a l’evidència de compleció,
no s’oculten ni es reclassifiquen com a PASS. No s’ha executat la suite global
com a criteri d’homologació i no s’informa CI verda sense observació remota.

## Identitat de les fonts PHP/JS provades

- `intranet/CreditCreationAccess.php`: `88f670783d5f3c3cf3073f9a06aee7aed1ea08fcbff7bd1334633ec5d6931442`
- `intranet/CreditCreationClient.php`: `7b7f4e9f474dd8c6132cc9d90baf1235d96a39a45abfab64c0ef5e1e4a790692`
- `intranet/ajax/alumnes/sifCrearSaldo.php`: `6e9f1f03bd04b078d239d85832305d410cdd14653b740aa4511fd11d08ea684c`
- `intranet/factura-tractament.php`: `61bea21a6c8e13580d533d7f99c4c0ea27b4b0857ebfbc1615831ef9f1311893`
- `intranet/js/credit-creation.js`: `903fd8f01f60242ed2bab06e62f01ad4ede7650617e74876499270b016521086`
- `intranet/saldos-crear.php`: `ceb33a3be6e8a37350e651af32950ef1f5a2605d26618eb871e2f32a2c8e8a67`
- `intranet/tests/credit-creation.browser.cjs`: `287240b68a5fb1fed41485ed970da8db65313bc3f245f223c3a532e76511f04a`
- `sif/config/sif.php`: `afcbe951b5073b568854e9224375d174fba018d6b3d3f4501e26fd0d9fec1210`
- `sif/public/api/credits/create.php`: `5dccb7ea4c51bef71e5b94b4b80b5402182791d03c30083ad4cf052df4e017fc`
- `sif/scripts/preview-credit-balance.php`: `99f0083587b683a3251358d7cbd20bbf1689c5143bafb254abecb28bd1b0183c`
- `sif/scripts/process-credit-balance.php`: `3528a44d44d77053d6d98089fc991594479b379770dbe5af10bb6d745e01ea81`
- `sif/src/Repository/EnrollmentFundMovementRepository.php`: `52c7ddefbbbc18f5e196c580197fb2fdcd413b23d96be02a54b36a2fe2c94c5f`
- `sif/src/Repository/PaymentRepository.php`: `7a839df3b856c1cccea6d6e4ae015dedc9ee284e300a7c2469a698d9a68a2539`
- `sif/src/Service/CreditBalanceActionService.php`: `3e3c75901c37011bc58a0a64e7b3d35f570a5e2eb3ec6db6e538e9c4a5387c98`
- `sif/src/Service/CreditBalancePayloadBuilder.php`: `c25542ecd183a8cd28df6f730569b67aa5c805cdba60213c4fba4401b6edd6ef`
- `sif/src/Service/CreditCreationRequest.php`: `27d52ae70051131437b8608fe65dd4cb5fe25550234d3091450cba2ced77edea`
- `sif/src/Service/CreditCreationSourceResolver.php`: `79ffb6b10d2d9e6cb8294a9aa95851f69a89a9e40f8394fb8ab63a2dec5d5109`
- `sif/src/Service/CreditCreationWorkflow.php`: `15e55a3066fc3611c097af138d3b31e65e0a4993d3fe4bd5e1bf0178c7be573e`
- `sif/tests/Integration/CreditBalanceActionServiceTest.php`: `173f1aee927d07905f241132f86acab0df2776eca1c26b4297055e7265d6c6dc`
- `sif/tests/Integration/CreditBalancePreproductionScriptTest.php`: `7db16964b29557c06f579f233a91ad7ca03ab68978923d842f21d706a928dc47`
- `sif/tests/Integration/CreditBalanceServiceTest.php`: `9a5b7a5e8eb4433a91664a74dfc58da98a1f9bf9b8cc45319f91262cddcdcf22`
- `sif/tests/Integration/CreditCreationHttpConcurrencyTest.php`: `e16515b886a11451bdb61f336fbc2dc8a0735c82cc406237216655a2051f9c04`
- `sif/tests/Integration/CreditCreationWorkflowTest.php`: `c628a4ba358a8e2d1024d56a6848d947329eccbe10b51ab763abb15d7efe9b92`
- `sif/tests/Integration/CreditInvoiceLotIsolationTest.php`: `91e326520f67da86bbb64a75a548b7dc697cfc15aaf4b8209d5e240de9920699`
- `sif/tests/Support/CreditCreationFixture.php`: `15e91b1cc84a16e3d1a25ca3a9582c3d12c2e372b5cac2af8323fd3787255d52`
- `sif/tests/Unit/CreditBalancePayloadBuilderTest.php`: `0f5a5a9b092e55788e96f5832a3747ad93917b0d23480688b653b9ef76dbe886`
- `sif/tests/Unit/CreditCreationRequestTest.php`: `502d9f75f4cdf6438ffa8fd0d8c49b09b121702e7d1b00a6d046bab78ae35271`
- `sif/tests/run-uc029-tests.php`: `cc4dd6c460e47ddfe3e302fafdc50b929e92fa85b64d550e749ce7f2c3d38f45`
- `sif/tests/run-uc029-upstream.php`: `75ad3a8a0376bc6ebd7da6c856a271d4e1d588ea91ecb70307094b1b2ff90391`

Cap verificació de hosting, activació o desplegament. Els casos d’origen ambigu
continuen bloquejats, les evidències privades reals pertanyen al procediment
comptable i les validacions fiscals dels expedients continuen separades.


## Tall final: UC029a preservada i main documental posterior

```json
{
  "tested_code": "3ea6e2f6ee4b932205eab2f8f1475e181c8b70bd",
  "main": "8ae059020060f2a9bca44a717f84a86c93735762",
  "reconciled_head": "0285ceef8160b216b16d6980d4707076a0f651af",
  "main_paths_preserved_exact": 173,
  "payment_repository_exact_main": true,
  "later_updates_documentation_only": true
}
```

Resultats executats sobre la composició amb UC029a: 64 PASS/0 FAIL UC029,
79 passed/0 failed UC029a, 6 passed/0 failed UC088. Navegador: 5 casos UC029
i 45 comprovacions UC029a, tots correctes. Lint PHP final: 26/26. El delta no
canvia PaymentRepository respecte del main amb UC029a; preserva la seva mateixa
solució per reutilitzar l’UUID_CREDIT sense reclamar-lo com a rebut bancari únic.
La fixture compartida conserva la transacció canònica de main, sense BEGIN duplicat.
L’última reconciliació i l’addenda d’evidència són només documentals.

PR #1353. No s’acredita CI remota a partir de llistes buides de status/workflows,
ni s’informa hosting, activació o desplegament. L’estat de fusió efectiu és el
que retorni GitHub després de l’operació amb SHA esperat.
