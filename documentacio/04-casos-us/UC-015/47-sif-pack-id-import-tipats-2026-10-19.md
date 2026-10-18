# UC-015 · Identificadors i imports tipats al creador d'intencions SIF PACK

**Data:** 19/10/2026. **Propietari:** [PR #856](https://github.com/orgmeriemprismacat-del/verifactu/pull/856) — F-01, NO-GO multireceptor. **Main auditat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. Aquesta nota cobreix els validadors de l'entrada SIF de PACK, no decideix destinatari fiscal, no activa fraccions, no crea CHARGE ni emet F1.

## Defecte del codi existent

A `sif/src/Service/RedsysPackPaymentIntentService.php`, `positiveInt()` feia `trim((string) $value)` i retornava `(int) $raw`. **Un float JSON de valor 940.0 podia esdevenir IDPAG 940; una cadena decimal superior a `PHP_INT_MAX` es podia saturar i convertir en un altre identificador existent.** `positiveMoney()` també feia cast des d'un `mixed`, acceptant floats com a preu de dos decimals encara que haguessin perdut precisió abans del cast; un array podia emetre un warning de PHP. Aquesta entrada prové de la crida PAY HMAC/autenticada, però ni aquesta autenticació ni un percentatge comercial justifiquen la coerció.

## Correcció publicada al front propietari

**Blob:** `sif/src/Service/RedsysPackPaymentIntentService.php@8633a2ad8c127f9eff2bfdf8786e2ad19346aceb`. `positiveInt` només admet `int` o `string` de dígits, exigeix valor positiu i comprova que la representació decimal canònica retorni exactament el mateix enter després de la conversió. Conserva deliberadament les representacions textuals històriques `000940` i ` 940 ` com a 940; **això no és una autorització per acceptar identificadors no canònics al navegador o al mapa immutable F-01**, on els guards del seu propietari continuen sent estrictes. Rebutja floats, booleans, arrays, objectes i overflow sense warnings.

`positiveMoney` exigeix que l'import provingui d'un `string` de DECIMAL, mai un float/int/array. Conserva els formats textuals de l'API ja acceptats (punt/coma i espais laterals), manté dos decimals de precisió i rebutja imports no positius, subcèntims, notació exponencial o més de 10 dígits sencers. No es calculen imports des del navegador; la cobertura fiscal es revalida sempre a SIF amb la conciliació comercial i bancària.

**Runner propi:** `sif/tests/run-uc015-pack-sif-input-shape-no-db.php@bfbe94b2d43ebc1a9ade2e946be336dab5e44207` utilitza `ReflectionClass::newInstanceWithoutConstructor()` i executa **els mètodes privats originals del servei** sobre dades sintètiques sense connexió PDO, notificació, AEAT ni xarxa. El workflow `.github/workflows/uc015-pack-multi-recipient-preflight.yml@30256b2ce31b60f45d33a8c0fa51699886251346` inclou sintaxi i runner, sense MySQL. El front integrador #1099 ha de consumir aquests blobs literalment.

## Evidència, estats i pendents

- **PASS LOCAL executable sobre transcripció aïllada de la fórmula** (PHP 8.4.24): 45/45 casos, sense reclamar que sigui el servei original complet. `php -l` del fitxer local de prova de validadors PASS.
- **PASS NATIU real d'un altre guard del mateix front:** `sif/tests/run-uc087-f01-nif-shape-no-db.php@d88cc6b755c444bc52331dde0a167654cce9723e`, 55/55, i `php -l` de dos PHP originals byte-idèntics a GitHub.
- **NO EXECUTAT:** el runner nou de 55 casos de `RedsysPackPaymentIntentService` en un checkout íntegre, la suite d'integració `RedsysPackPaymentIntentServiceTest`, MySQL8, dues connexions, xarxa interna signada, callback Redsys, workers, SMTP, PDF/QR i AEAT.
- **NO-GO funcional real:** `SharedReceiptWorkerBridge` continua bloquejant `confirmed_pack_recipients` i falta l'executor fiscal N F1 / un CHARGE. No modificar `main`, flags, BD, credencials o producció en aquest lot.

**Relacions:** DEC-INT-PACK-GRUP-2026-10-12-01, DEC-FRAC-2026-10-11-01..06, UC-015/UC-087/UC-088/UC-112; proves `run-pack-multi-recipient-no-db.php`, `run-uc087-f01-nif-shape-no-db.php`. La compatibilitat fiscal internacional/IDOtro no està activada.
