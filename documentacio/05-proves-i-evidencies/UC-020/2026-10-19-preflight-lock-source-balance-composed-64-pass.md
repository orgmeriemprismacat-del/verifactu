# UC-020 · Evidència de la composició parcial del preflight SIF/PAY

**Data:** 2026-10-19 · **PR:** #1162 (DRAFT) · **Base main:** `2e896a69ed75921cf65d157b1264f8590341eec5`.

## Fonts byte-idèntiques GitHub ↔ PHP executat

| Fitxer | SHA blob verificat |
| --- | --- |
| `sif/src/Exception/SifException.php` (reutilitzat) | `666b776e462322f5112b52908a178e9a026cc979` |
| `sif/src/Repository/EnrollmentPaymentFlowLockRepository.php` | `dffc0783e25a5ee4993df2a598a2cb2f2e89639c` |
| `sif/src/Service/GroupSchoolPayerTakeoverGuard.php` | `170bd1fdcf6e4c54d202de4e5c953e2852124c8a` |
| `sif/src/Service/PaymentLinkSourceBlockGuard.php` | `e6295a2667be4dca99925dabf576bdf9460e90f5` |
| `sif/src/Service/RedsysCourseSifBalanceGuard.php` | `9e3084b629a39028b0c1eb5104bd69f19a894cc9` |
| `sif/tests/run-uc020-payment-preflight-composed-pdo-offline.php` (nou) | `9ef0406ad54f5344a4dac8d9df1dadaa15229ef8` |

Comprovació: `git hash-object` dels sis fitxers locals i comparació amb el blob Git creat al repositori. PHP **8.4.24**, Linux; sense MySQL, secrets, dades de client, HTTP o xarxa.

## Comanda i resultat

```sh
php -l sif/tests/run-uc020-payment-preflight-composed-pdo-offline.php
php sif/tests/run-uc020-payment-preflight-composed-pdo-offline.php
```

**64 PASS / 0 FAIL, exit 0.** La sintaxi dels 5 fitxers de suport reals i del runner nou també és correcta: **6/6 PASS**.

La primera execució local del nou runner fou **63 PASS / 1 FAIL** per una errada del **doble de PDO**: el valor SQLSTATE nul era transformat erròniament a `00000` mitjançant l'operador `??`. S'ha corregit el fixture amb `array_key_exists`, sense modificar cap classe de producció; la reexecució del mateix subgraf real dona **64/64 PASS**. No atribuir l'error del doble a un bug productiu.

Els 64 casos cobreixen: les 11 consultes en ordre i els bindings; un preflight saludable; flag OFF sense saltar el control escolar ni el saldo SIF; cessió escolar COMMITTED bloquejant abans del saldo; revocació de l'enllaç; SQLSTATE incert (`503`); diferències d'`IDPAG` i import contractual (`409`); error de lock; `prepare/execute/query` falsos o excepcions a cada punt; `fetch/fetchAll` fallits; falta legítima de migració opcional i un saldo de **90 €** amb **30 € de `CHARGE` confirmat** i **60 € pendents**.

## Exclusió essencial

La funció de test `uc020Preflight()` crida les quatre classes de producció, però **no** invoca el checkout real sencer: entre el mutex i el control d'enllaç hi ha la verificació documental UC116, i entre aquest i el ledger hi ha la consulta de factura abans de pagament. Ambdues peces i el servei d'intencions pertanyen a altres PR. Per això **no** s'atribueix GO ni E2E.

**NO EXECUTAT:** MySQL transaccional/concurrència, Redis/worker, HTTP/PAY, Redsys, custòdia documental, SMTP, SIF factura/PDF/QR/AEAT, entorns i permisos. El workflow GitHub pot no tenir passos executats; revalidar per SHA sense confondre `failure` a l'orquestrador amb una regressió PHP. Cap merge, DDL, FTP, flags ni deploy.
