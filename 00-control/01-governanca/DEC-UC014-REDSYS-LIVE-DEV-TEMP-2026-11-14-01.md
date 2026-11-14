# DEC-UC014-REDSYS-LIVE-DEV-TEMP-2026-11-14-01 — Passarel·la Redsys LIVE temporal a PAY-DEV

- **Data:** 2026-11-14.
- **Estat:** ACORDADA com a necessitat operativa («PER ARA NECESSITO UTILIZAR L'ENTORN DE PRODUCCIO PERQUE NO FUNCIONA L'ENTORN DE PROVES»). La implementació és una excepció temporal **OFF per defecte**, no una autorització de cobrament E2E ni de desplegament automàtic.
- **Abast:** només redirecció del checkout i CSP al host `pay-dev.prisma.cat`; SIF_ENV continua essent `development`. No es canvien el motor fiscal, la base de dades, les signatures, la numeració, els workers ni els callbacks.
- **Relleu temporal:** la regla ordinària sandbox-only a DEV es manté com a valor per defecte; aquesta decisió crea una excepció explícita i reversible mentre el TPV de proves no funcioni. No substitueix permanentment la política d'entorns.

## Condicions inseparables de l'excepció

El selector del TPV de `web/app/inc/CourseRedsysGatewayGuard.php` i la còpia privada PAY han de coincidir amb la CSP de `sif/src/Http/PayBrowserPrivacy.php`. Només se selecciona el LIVE si, simultàniament:

1. `SIF_ENV=development` i la petició porta `Host: pay-dev.prisma.cat`.
2. `SIF_REDSYS_DIAGNOSTIC_LIVE=1`, a l'INI privat PAY-DEV, mai als fitxers públics.
3. `REDSYS_GATEWAY_URL=https://sis.redsys.es/sis/realizarPago`.
4. `SIF_REDSYS_EXPECTED_GATEWAY_HOST=sis.redsys.es`.
5. Si existeix `SIF_REDSYS_PAYMENT_URL`, també és exactament la URL LIVE (el guard existent rebutja discrepàncies).
6. Merchant FUC, terminal i clau de signatura del TPV LIVE han de ser coherents als dos conjunts `REDSYS_*` i `SIF_REDSYS_*` segons el circuit; callbacks sota control SIF i destinació contractada amb Redsys.

En qualsevol configuració incompleta o contradictòria, es rebutja l'inici abans de crear la intenció. Si el flag és absent, només TEST és vàlid en DEV. TEST/PRE mantenen només sandbox; producció manté només LIVE. No s'afegeix un domini arbitrari ni es relaxen `frame-ancestors`, `script-src` o `connect-src`. L'Apache de PAY ja admet ambdós orígens a la CSP fallback; la política PHP és restrictiva.

## Limitacions i riscos que NO queden resolts

- **Els imports cobrats en Redsys LIVE són diners reals**, encara que el registre SIF es faci en `sif_dev`. No permetre compres d'alumnes ni l'accés públic general a aquest mode sense decisió operativa i conciliació.
- Una operació LIVE en DEV no equival a factura de producció i pot generar desquadraments fiscals/comptables. **PENDENT VALIDACIÓ FISCAL**, ruta de regularització i cancel·lació/devolució abans de qualsevol prova amb càrrec.
- Comprovar amb el banc si el terminal LIVE accepta MerchantURL/URLOK/URLKO de PAY-DEV; els callbacks de producció podrien quedar sense processar o ser rebutjats. No interpretar el retorn del navegador com a confirmació del cobrament.
- No publicar claus LIVE a Git, Trello, logs, pantalles de diagnòstic ni captures. No modificar `SIF_ENV` a `production` en PAY-DEV ni connectar la BD DEV a la BD productiva.
- El codi no canvia quantitats, `DS_ORDER`, idempotència, signatura HMAC, callback SIF ni workers. Una fallada `SIS0754` pot persistir independentment del CSP.

## Prova offline i desplegament

- Proves pures: `php web/tests/course_redsys_gateway_guard_test.php`, `php sif/tests/run-pay-csp-diagnostic-live-pure.php`.
- Després de la publicació selectiva: comprovar les dues capçaleres `Content-Security-Policy` de `POST /efectPagAuto/`, `form.action` al navegador i el host/callback del terminal.
- **NO-GO a càrrecs reals** fins que s'hagin comprovat les credencials, notificacions i conciliació del TPV de producció. Integració `main`, FTP, proves reals i activació efectiva: estats separats de la preparació del codi.

## Reversió

Desactivar `SIF_REDSYS_DIAGNOSTIC_LIVE` (absent o `0`) i tornar a l'endpoint, host esperat i claus de TEST. Invalidar les credencials LIVE a DEV segons política interna, revisar les intencions i conciliar qualsevol transacció real iniciada. Comprovar CSP PHP `form-action 'self' https://sis-t.redsys.es:25443/sis/realizarPago` i `CourseRedsysGatewayGuard::fromEnvironment()` per confirmar el retorn al sandbox.

## Traçabilitat

- PR de diagnòstic original: [#1775](https://github.com/orgmeriemprismacat-del/verifactu/pull/1775), ampliada per seleccionar el gateway a més de la CSP.
- Fitxers: `web/app/inc/CourseRedsysGatewayGuard.php`, `sif/private/checkout-release/inc/CourseRedsysGatewayGuard.php`, `sif/src/Http/PayBrowserPrivacy.php`, tests relacionats, `sif/config/environments/development.runtime-secrets.example.ini`.
- **DOCUMENTAT:** en aquesta branca; **IMPLEMENTAT:** en aquesta branca; **PROVAT:** pendent d'executar en el checkout complet; **VERIFICAT AL HOST:** no; **DESPLEGAT:** no.
