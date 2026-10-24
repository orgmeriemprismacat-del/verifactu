# UC-002 — Consolidació selectiva del workspace d'intranet

**Data:** 23/10/2026. **Main de partida:** `2c56ca6cda93672e259adb20d16495b7cda97e6e`. **Fonts byte-idèntiques de la PR #1243:** `SifPaymentWorkspace.php@06cf67fb9e5fe1b8a0bd5fdedeacc0d0fa67cfc0`; regressió `uc002-confirmed-projection-test.php@62f92ad38581a5160416d5175a80eba5a745f2a4`.

## Implementació incorporada com a codi (sense activació)

- `projectInvoiceView()`: lectura completa o `read_integrity=false`, cronologia confirmada/pending, cèntims exactes, saldo no inventat; mai un estat desconegut com a pagament confirmat.
- `decide()`: només **consulta o decisió**, no escriu diners. Detecta referència bancària contradictòria, saldo excedit, rebut previ, família rectificada, orígens especials PACK/GRUP/USOC/REGAL/EMPRESA, reclamació i repartiments que pertanyen a UC-105. Una factura F1/A ordinària pot derivar una única assignació inequívoca o demanar al SIF la derivació ordenada sota locks; mai una distribució aportada arbitràriament pel navegador.
- `buildPaymentPayload()`: exigeix `command_id` UUIDv4, mètode `MANUAL/TRANSFERENCIA`, referència externa estable, banc per transferència, data vàlida, una assignació contra l'UUID fiscal consultat i lot/ordre derivats del SIF.
- Regressió PHP offline **escrita/versionada**, no executada aquí contra el checkout complet.

## Dependències i separacions

- `Uc002PaymentInputFields.php` està **ja a main** des de #1240.
- Els tres consumers identificats que carreguen aquest workspace a `main` —`intranet/ajax/alumnes/efectuarPagament.php`, `mostrarModalInfoPag.php`, `uc002ModalConsulta.php`— **tenen 503 incondicional + `return;` abans de `require_once SifPaymentWorkspace.php`**. La pàgina `alumnes-pagaments.php` també roman 503. Això impedeix qualsevol registre per aquestes vies sense un cutover separat.
- El model conté contractes de **consulta** de fraccions, però **no** integra `SifInternalInstallmentClient` (UC-023) ni canvia `sif/public/api/payments/installment.php`; la primera F1 continua al front UC-023.
- `SifInternalApiClient::queueManualReceiptNotice` és un avís de rebut diferent del correu `SAVE_SEND`. Es deixa fora, propietat de notificacions UC-058; `SAVE_SEND` segueix 403/HOLD_POLICY sense SMTP.
- No es modifica el `register.php` SIF ja guardat per #1245 ni les assignacions transaccionals a main.

## Evidència i criteri de validació ajornat

Revisió estructural de SHA i barreres HTTP, no execució real dels regressions de projecció. Les 24 suites conjuntes, `php -l` del HEAD de 51 KB, PHP offline contra checkout, MySQL8/concurrència, HTTP/HMAC/ACL/CSRF i navegador es mantenen **PENDENTS AJORNATS** a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). No retirar HTTP 503/410, ni modificar flags, DDL, FTP, SMTP, AEAT o desplegament. Estat: **CODI INTEGRABLE, NO PROVAT NI ACTIVAT**.
