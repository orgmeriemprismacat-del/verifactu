# UC-002 / UC-001 · F-123 · cutover definitiu del workspace «Passar pagaments» — 2026-10-08

**Branca:** `fix/uc-002-payment-workspace-cutover-2026-10-08`  
**Base:** candidata integrada UC-001 / PR #229

## 1. Problema

La nova pantalla `/alumnes/pagaments/` ja havia migrat funcionalment al SIF:

- cerca factures SIF;
- rellegeix situació econòmica abans de mutar;
- registra cobraments amb `registerPayment()`;
- permet `issueInvoice(payment)` només des d'un draft server-side;
- deriva compensacions a UC-104;
- deriva reassignacions a UC-105;
- deriva TPV/Redsys a conciliació;
- conserva `UUID_PAYMENT` i idempotència.

Però quedaven dos problemes de frontera:

1. `ajax/alumnes/efectuarPagament.php` era POST + sessió + rol +
   same-origin, però no exigia un token CSRF de sessió explícit.
2. Els endpoints històrics:
   - `guardarDadesPagament_ConsultaInformacio.php`;
   - `guardarEnviarDadesPagament_ConsultaInformacio.php`;
   continuaven acceptant dades per `$_GET` i cridaven directament les
   mutacions legacy.

Això permetia que una superfície obsoleta quedés fora del contracte SIF.

## 2. CSRF del workspace

`alumnes-pagaments.php` genera, només amb sessió vàlida:

```text
csrf_alumnes_pagaments = bin2hex(random_bytes(32))
```

i el publica com a meta token.

`alumnes-pagaments.js`:

- exigeix que el token existeixi;
- envia tots els JSON POST amb:
  - `X-Requested-With: XMLHttpRequest`;
  - `X-CSRF-Token: <token>`.

`efectuarPagament.php` valida abans de qualsevol mutació:

1. POST;
2. sessió/pàgina autoritzada;
3. same-origin;
4. rol d'edició;
5. CSRF amb `hash_equals()`;
6. actor SIF signat internament;
7. rellegida de la factura;
8. decisió del workspace;
9. només llavors `registerPayment()`, `applyCredit()` o
   `issueInvoice(payment)`.

## 3. Retirada de mutacions GET

Els dos endpoints antics han estat convertits en tombstones:

- HTTP `410 Gone`;
- JSON `mutation_performed=false`;
- enllaç al workspace `/alumnes/pagaments/`.

Ja no:

- obren sessió;
- carreguen `ConnexioWeb`/`Intranet`;
- llegeixen `$_GET`;
- executen `guardarDadesPagament_modalsresultatCerca()`;
- executen notificació/mutació legacy.

Per tant una URL guardada, un bookmark o codi JS obsolet no pot modificar
cap pagament.

## 4. Doble còpia d'intranet

La còpia:

`codi-drive/intranet-nova-canvis-verifactu/ajax/alumnes/efectuarPagament.php`

es manté byte-a-byte equivalent a l'endpoint actual, tal com exigeix la suite
UC-002 existent.

## 5. Preflight

`preflight-manual-payment.php` continua sense dependre de la BD legacy per
registrar un cobrament contra una factura SIF existent, però ara comprova també:

- `workspace_endpoint_secure`;
- `workspace_csrf_present`;
- `old_get_mutations_retired`.

Així un desplegament amb el ledger SIF correcte però amb un bypass web antic
continua sent NO-GO.

## 6. Proves

`Uc002LegacyPaymentBoundaryTest` acredita:

- JSON POST al workspace;
- token de sessió generat amb `random_bytes(32)`;
- meta CSRF;
- header `X-CSRF-Token`;
- header AJAX;
- `HTTP_X_CSRF_TOKEN` + `hash_equals` al servidor;
- autorització abans de CSRF i CSRF abans de `registerPayment()`;
- tots dos mutadors GET antics són 410;
- cap `$_GET`;
- cap mètode de mutació legacy;
- cap connexió legacy/sessió als tombstones;
- còpies actual/nova mantenen la mateixa frontera.

`ManualPaymentPreflightScriptTest` exigeix els nous gates.

## 7. Què queda fora

Aquest tall no substitueix:

- conciliació bancària/TPV (UC-22/25/56/105);
- reassignació de cobraments;
- importació massiva;
- E2E real de preproducció.

Tampoc autoritza crear cobraments si no existeix factura SIF o draft fiscal
server-side explícit.

## 8. Estat

**CUTOVER WEB IMPLEMENTAT / BYPASS GET RETIRAT / CI EXECUTABLE PENDENT /
E2E PREPRODUCCIÓ PENDENT.**

Després de F-123, la pantalla «Passar pagaments» ja no ha de considerar-se
un mutador legacy: és un adaptador autoritzat del ledger SIF.
