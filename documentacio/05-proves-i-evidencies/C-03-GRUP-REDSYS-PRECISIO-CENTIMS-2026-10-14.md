# C-03 — Precisió exacta del checkout GRUP cap a Redsys

**Data:** 2026-10-14  
**Àmbit:** primera prioritat WEB–PAY–SIF, GRUP / PACK ja connectats al SIF.  
**Baseline revisada:** `main` a l'inici de l'auditoria (commit `55f03f318cc959b5e6a3baf0ddfbee8c8141be9d`).  
**Estat:** defecte de serialització monetària reproduït localment; **cap cobrament real erroni acreditat**.  
**Decisió aplicable:** [DEC-FRAC-2026-10-11-03](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md); s'aplica precisió de cèntims ja exigida, sense canviar cap norma fiscal/comercial.

## Recorregut que s'ha revisat

`web/pagina_efectuar_pagament_grup_automatic.php` acceptava `importPagare` textual, el convertia amb `(float)` + `number_format` **abans** del guard `GroupBillingScopeReader::read` i, posteriorment, reconvertia l'import SIF a `float` per fer `* 100` abans de `RedsysAPI::setParameter("DS_MERCHANT_AMOUNT", ...)`.

`GroupBillingScopeReader` ja calcula amb cèntims enters i rebutja imports superiors al pendent autoritatiu. `SifRedsysGroupIntentClient` transmet `requested_amount` com a text decimal; el servei SIF `RedsysGroupPaymentIntentService::create` calcula el pendent i prepara la intenció en cèntims. Això feia que el darrer pas al formulari Redsys tornés a introduir el risc.

## Evidència de reproducció

Amb PHP 8.4 (CLI local), la multiplicació binària produeix valors que no són enters:

| Decimal | `(float) import * 100` representat en JSON | Cèntims esperats |
| --- | ---: | ---: |
| 0.29 | 28.999999999999996 | 29 |
| 0.58 | 57.99999999999999 | 58 |
| 1.13 | 112.99999999999999 | 113 |
| 19.99 | 1998.9999999999998 | 1999 |

Aquesta reproducció confirma la **deriva del paràmetre previ al Redsys**; no demostra que Redsys hagués acceptat l'import incorrecte, que s'hagi carregat una targeta o que existeixi una factura errònia.

## Correcció proposada

- `web/inc/CheckoutExactMoney.php`: valida i canonitza text monetari a dos decimals; converteix de manera exacta `string decimal ↔ int cèntims`.
- GRUP: elimina el `(float) + number_format` previ al guard i rebutja qualsevol resposta SIF amb import diferent de la sol·licitud validada.
- GRUP/PACK de tall SIF: `DS_MERCHANT_AMOUNT` passa a ser **int de cèntims**; també la comparació del pendent GRUP usa cèntims.
- **No s'ha alterat el comportament de càlcul del checkout legacy** que encara no ha migrat; auditar-lo per separat.

## Proves i pendents

Prova offline afegida: `php sif/tests/run-group-checkout-exact-cents-no-db.php`. Comprova valors típics i límits, separador coma, zeros, entrades no vàlides i la serialització JSON dins `RedsysAPI::createMerchantParameters()`; no necessita MySQL, FTP, credencials ni enviar pagaments.

**Pendent abans de GO operatiu:** executar aquesta prova sobre el commit final del PR i fer E2E en DEV/PRE amb Redsys de test, contrastant decimal SIF, int Redsys, import real callback, assignacions, factura i conciliació. No declarar validació d'entorn ni desplegament a partir d'una suite offline.
