# UC-014 · Contenció de l'error en reintents després de Redsys KO — 14/11/2026

**Estat:** canvi proposat en branca, **no desplegat ni validat amb el TPV o MySQL 8 del servidor**. Sense nova regla fiscal ni d'autorització de cobraments.

## Diagnosi i límit del problema

La pàgina `/efectPagAuto/` mostra el mateix 503 quan falla la creació d'una intenció SIF i quan falla `PayCourseReturnContext::remember()`. La segona causa és local a la sessió de retorn: cada ordre té un selector aleatori de lectura i la sessió tenia un límit rígid de 20; a la vint-i-unena fallava amb `RETURN_CONTEXT_LIMIT` encara que el SIF hagués creat una intenció correcta.

La primera causa és bancària/comercial i **no** es pot solucionar esborrant cookies, reinstanciant `DS_ORDER` o prenent el retorn del navegador com a prova de denegació. `RedsysCoursePaymentIntentService` només reutilitza intencions pendents compatibles sense notificació; un KO signat o una situació amb resultat incert pot necessitar una conciliació segons la custòdia SIF i els locks existents. Seguiment: [#1771](https://github.com/orgmeriemprismacat-del/verifactu/issues/1771).

El codi `9754` de la taula oficial de Redsys significa que la targeta no permet autenticació en versió 2; **no és** un error de signatura HMAC SHA-512. Font: https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/parametros-de-entrada-y-salida/

## Correcció de baix risc

1. Quan la sessió del retorn està plena, `PayCourseReturnContext::remember()` purga els selectors de només lectura més antics, preserva els 20 més recents i reutilitza el mateix selector quan es repeteix exactament el mateix `DS_ORDER`/IDPAG. Un selector descartat només pot donar 410; no es reassigna a una altra operació.
2. La pàgina de preparació del TPV no exposa l'error intern, les dades fiscals ni el rebut; quan el handoff falla, mostra una referència aleatòria de 16 caràcters hexadecimals associada a `UC014_SIF_COURSE_CHECKOUT_FAILED trace=...` del log PAY i adverteix de no repetir sense verificar el primer intent.
3. S'actualitzen les còpies que executa PAY-DEV: `sif/private/checkout-release/pagina_efectuar_pagament_automatic.php` i `sif/private/checkout-release/inc/PayCourseReturnContext.php`, així com `release-manifest.json` amb el SHA-256 de cadascuna.
4. Es reforcen les comprovacions de mirall i manifest; la prova funcional de retorn crea 25 intents i exigeix que el darrer sigui llegible, que el primer expulsat no ho sigui i que només hi hagi 20 selectors.

## Regressions que no s'autoritzen

- No tocar `redsys_payment_intent`, `redsys_notifications`, `commercial_operation`, `payment_transaction`, la cadena fiscal, AEAT ni cap callback.
- No esborrar la cookie abans de llegir el resultat del TPV; no canviar a una URL nova.
- No crear un `DS_ORDER` nou quan falti una notificació bancària fiable, encara que el navegador vingui de `respostaKo`.
- No confondre 9754 / 3D Secure 2 amb el format de signatura del formulari.

## Validació

**Comprovacions fetes:** igualtat de les dues còpies PHP per parella i inventari/valors SHA-256 del manifest; comprovació estructural sense BD dels canvis; fum PHP CLI aïllat de la poda de 27 selectors i de la sintaxi del text d'error. Les proves d'integració de repository s'han preparat però no s'han executat contra el codi desplegat.

**Per validar en un clon local complet:**

```bash
php web/tests/pay_course_return_test.php
node sif/tests/pay-course-return-private-mirror-no-db.cjs
node web/tests/uc014_redsys_auto_handoff_contract_test.cjs
```

**Per validar a DEV amb dades autoritzades:** repetir més de 20 intents de retorn no autoritzats a cobrar amb el mateix navegador; comprovar que el 21è no falla per `RETURN_CONTEXT_LIMIT`, que el selector antic dóna 410 i que els selectors recents consulten només el seu rebut. En un KO bancari real, correlacionar el `trace` PAY i el `request_id` SIF i revisar els cinc orígens de custòdia abans d'activar cap nou cobrament.

**Criteri de GO:** les proves locals i el mirror/manifest han de passar, i la comprovació real WEB/PAY-DEV no ha de reproduir l'error de capacitat. Això **no** certifica el reintent automàtic de 9754 o d'un KO signat, pendent a #1771.
