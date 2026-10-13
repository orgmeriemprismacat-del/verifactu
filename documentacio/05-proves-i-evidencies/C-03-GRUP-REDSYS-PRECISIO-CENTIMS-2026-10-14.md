# C-03 · Frontera monetària GRUP/PACK → Redsys

**14/10/2026.** Prioritat WEB–PAY–SIF. **Risc identificat i defecte tècnic reproduït** a la serialització de cèntims antiga; **cap transacció real amb import incorrecte acreditada**.

## Reproducció anterior al fix

Al fitxer `web/pagina_efectuar_pagament_grup_automatic.php`, la ruta de GRUP validava `importPagare` en text i usava `number_format((float) ...)` abans del guard. Més avall, el mateix fitxer feia `$amount = $importPagare * 100` sobre un `float`. Amb PHP 8.4, en serialitzar a JSON es reproduïa:

| Import EUR | Float × 100 en JSON | Cèntims correctes |
| --- | ---: | ---: |
| 0.29 | 28.999999999999996 | 29 |
| 0.58 | 57.99999999999999 | 58 |
| 1.13 | 112.99999999999999 | 113 |
| 19.99 | 1998.9999999999998 | 1999 |

La dada confirma **deriva abans de l'enviament al TPV**, no que Redsys acceptés la sol·licitud o que facturés incorrectament.

## Solució ja integrada a main

**SUPERADA PER [commit 0242de3](https://github.com/orgmeriemprismacat-del/verifactu/commit/0242de39990a709650469792586f1164e3788272).** La implementació conservada és `web/inc/RedsysExactMoney.php`. Normalitza el text sense float; el checkout WEB/PAY evita les conversions a float i calcula el paràmetre `DS_MERCHANT_AMOUNT` com a enter de cèntims. També valida la correspondència entre import sol·licitat i intenció SIF, i incorpora el helper al manifest de dependències PAY. **No substituir per `CheckoutExactMoney` d'una branca duplicada.**

El guard `GroupBillingScopeReader` ja treballa en cèntims enters i comprova cobertura; la validació comercial i fiscal continua al SIF. El càlcul de la frontera no substitueix aquesta autorització.

## Regressió offline addicional C-03

`php web/tests/p1_group_redsys_exact_money_test.php` comprova conversió decimal exacta, import en cèntims, el tipus enter **dins del JSON real generat per `RedsysAPI::createMerchantParameters()`**, i el valor codificat de `DS_MERCHANT_AMOUNT` per als decimals problemàtics.

`node web/tests/p1_group_redsys_wiring_test.cjs` verifica estàticament que la ruta no reintrodueixi `(float)`, `number_format` o multiplicacions `* 100` i que el helper existeix a la configuració de desplegament.

**Estats:** implementació exacta integrada a main; prova de càlcul reproduïda localment; prova addicional proposada en PR; E2E/TPV, dades, hosting DEV/PRE i desplegament no acreditats. No declarar GO de l'operació comercial només per aquest resultat.

**Traçabilitat:** decisió [DEC-FRAC-2026-10-11-03](../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md), sense canviar criteris fiscals ni de fraccionament. PR duplicada #846 tancada com a SUPERADA PER commit 0242de3.
