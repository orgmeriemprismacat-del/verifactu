# UC-002 — Compensació UC-006: identificadors i observacions estrictes abans de dispatch

**Data:** 21/10/2026. **Propietari del consumidor:** PR #903. **Nucli fiscal i saldo:** UC-006, no es modifica. **Baselines:** main@`bf492db536817dd200d075a8308df656cd75fb84`, #903@`eec139e8341927926faa1ee85fdeb46a72a503b1` abans del canvi; `AGENTS.md`, registre, protocol, DEC-FRAC i decisió UC-088 consultats.

## Defecte funcional i efecte possible

En la branca preparatòria, `intranet/ajax/alumnes/efectuarPagament.php`, la via `APPLY_CREDIT` feia `(int) ($input['target_enrollment_id'] ?? 0)`. La conversió permissiva de PHP transforma una cadena com `12abc` en 12, i pot decidir una matrícula diferent de la declarada en la petició. També feia `trim((string) ($input['notes'] ?? ''))`, esquivant la comprovació prèvia de tipus, límit de 500 caràcters i UTF-8 ja implementada per la mateixa branca als cobraments manuals ordinaris. No hi ha evidència que s'hagi executat mai aquest camí a producció: l'endpoint encara és HTTP 503 incondicional.

## Implementació publicada a #903

Nou helper pur `intranet/Uc002CreditApplicationInput.php@f9c5a4a953f0f1f53b46f498a0664fefc03742a2`:
- exigeix `command_id` UUIDv4, preserva la mateixa clau `INTRANET|COMPENSACIO|COMMAND:` i `correlation_id`;
- accepta `target_enrollment_id` absent o en blanc, o exactament un enter positiu o una cadena decimal canònica positiva dins el rang `PHP_INT_MAX` (sense signe, espais, zeros inicials, exponent, decimal, arrays o tipus booleà);
- passa `notes` pel validador `Uc002PaymentInputFields::extract` ja vigent; manté notes absents com a cadena buida, preservant el contracte anterior;
- exigeix `movement_date` de tipus cadena no buida. El SIF continua validant el format i el dia.
- no crea un rebut, no selecciona cap saldo, no resol receptor fiscal ni mou fons.

El controlador `intranet/ajax/alumnes/efectuarPagament.php@2a6002d9175a0a30f38efa919dd6aee3f4f0c16a` només substitueix la construcció permissiva del `paymentInput` en `APPLY_CREDIT` per `Uc002CreditApplicationInput::build(...)`, **abans** de la invocació `SifInternalApiClient::applyCredit`. La ruta 503 continua al principi, abans de carregar cap servei.

Nou test `intranet/tests/uc002-credit-input-contract-test.php@85bf9bc0500a9b8c4668d34d8badb4db9549c6e9`, 37 escenaris previstos, i runner `intranet/tests/run-uc002-tombstones.sh@f1863201ae34a1360a8cb0777a5c3d3380366860` amb `php -l` i execució del test.

## Evidència i límits

**Executat realment:** PHP CLI 8.4.24 sobre el helper `Uc002CreditApplicationInput.php` byte-idèntic al blob Git `f9c5a4a953f0f1f53b46f498a0664fefc03742a2` i `Uc002PaymentInputFields.php` byte-idèntic a `257777a247cb44ccf2cad9b17b422ab62ecdc6c7`. Una prova enfocada amb **36 PASS / 0 FAIL**: IDs vàlids, IDs no canònics, overflow, arrays, notes malformades/Unicode, data absent i `command_id` incorrecte. **2 sintaxis PHP PASS** (helper i prova enfocada local). [Log](../../05-proves-i-evidencies/UC-002/2026-10-21-credit-compensation-predispatch-native.log).

**Control estàtic addicional sobre els blobs de GitHub:** el controlador inclou el helper i l'invoca abans de `applyCredit`; ja no conté el cast `(int) target_enrollment_id`; manté 503 predipatch; el runner convoca la nova prova.

**NO EXECUTAT:** script de prova canònic nou íntegre, runner complet PHP+Node, MySQL8, API real UC-006, HTTP/HMAC/CSRF/sessió, browser, proves de concurrència, AEAT/SMTP, DEV/PRE/PROD. El recompte de 36 no s'atribueix al test canònic de 37 assercions previstes. Cap merge, migració, flags, FTP, càrrec, compensació, correu ni desplegament.

**Estat:** implementació del límit de tipus en branca completada i provada localment; **UC-002 global DRAFT / PARCIAL / NO-GO** pels fonts externs i la integració que encara falta. #929 primera F1 manual + font bancària independent, #1167/#1130 modal, #969/#946 notificacions/journal i DEC-UC088 receptor fiscal per CHARGE continuen amb els seus propietaris. Les dues barreres 503/410 es conserven.
