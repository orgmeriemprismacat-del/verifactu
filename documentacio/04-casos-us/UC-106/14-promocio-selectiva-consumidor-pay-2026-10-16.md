# UC-106/14 · Promoció selectiva del consumidor PAY del front #1004

**Talls exactes:** main de partida `5de30febb4c2ee367a876786988bafc632381a51`, PR propietària #1004 head `8bf15928394acfdef8e2aa20526dcec0435b40a8`, selector original main blob `368c09bffa4c1e2bd1229f4675fcbf2cbd81d1b4`, selector font #1004 blob `6da8d980fa9ddea0eb0db20247fb714a9e55eb02`, test font #1004 blob `0ffceac6abc3b8ea2f3844551c930f86b87466ce`. **Autorització:** «comença integrant» (16/10/2026). Integrar codi no equival a desplegar.

## Abast i procedència

La PR #1004 inclou UC-019 i el procés de secretaria USOC (48 fitxers i DDL additiu). No es pot integrar en bloc dins d'UC-106 sense validar altres dependències. Aquest increment **no és una segona implementació alternativa**: promociona el bloc CURS `v1.` de `web/ajax/mostrar_pagina_pagament_automatic.php` de #1004 **literalment**, mantenint el selector legacy de main, amb l'única adaptació de llegir `PayBrowserAccess::token()` una vegada. La via `usoc2.`, outbox, oferta denegada i emissor USOC segueixen exclusivament al front #1004; no se'n copia cap classe, dret o mig flux.

El selector reconeix `CourseCheckoutToken` signat HMAC (IDPAG + matrícula + venciment) emès per `intranet-alumne/ajax/cursos/obtenirUrlPagament.php` o `intranet/enllac-pagament-curs.php`, exigeix una matrícula individual activa `0/1/M` amb ID igual al token, model/tipus admès i validació USOC vigent si correspon. Després conserva el SELECT de `TIPUS_INSC` sobre IDPAG **únic en tots els estats acadèmics** i els renderers CURS/TALLER de main. No crea matrícula, ordre Redsys, factura, cobrament, mail ni permís. `/pagament/` continua la seva decisió econòmica independent. Si el token és invàlid, vençut o l'IDPAG no és inequívoc, falla tancat amb la resposta existent.

**Fitxers necessaris, classificació:** selector `web/ajax/mostrar_pagina_pagament_automatic.php` **ADAPTAT / PROMOGUT SELECTIVAMENT #1004**; `web/tests/uc106_portal_payment_selector_test.php` **ADAPTAT** des del runner #1004, eliminant casos `usoc2` que no es promocionen; `CourseCheckoutToken.php`, `PayBrowserAccess`, `PagamentCursAutomatic`, `LegacyPaymentToken` i `sif/config/pay-web-dependencies.json` **JA CONSOLIDATS** a main, no modificats; DDL UC019, models i secret USOC **PENDENTS DEL FRONT PROPIETARI**, sense activació. `original/` i `codi-drive/` no es modifiquen.

## Errors, recuperació i seguiment

- L'alta acadèmica (UC-106/107) ja és persistent al main #1008 i no caduca per abandó. Un link v1 caducat es regenera només amb portal autentificat o secretaria autoritzada, sempre sobre `ID` i `IDPAG` originals.
- Lectura de campus protegida per #1012 integrada (propietari `USUARI` exacte, `IDPAG_UNIQUE`), navegació CURS protegida per #1031 integrada (host i token vinculats). El selector PAY torna a rellegir l'ID; no pressuposa que el navegador és una autoritat.
- Un intent Redsys caducat no autoritza un nou intent automàtic: s'aplica UC-112 i el comprovant de no cobrament bancari verificat, separat de la matrícula.
- El decoder CBC V1 legacy continua com a historial per als seus consumidors existents i requereix tractament propi de seguretat/retirada; no es reconeix com a nou token HMAC CURS, ni es reprèn l'emissió CBC.

## Proves i límits

**Test PHP preparat** amb el selector real copiat a un directori temporal i BD/renderers dobles. Casos CURS vàlid, manipulació, venciment, canvi d'ID, IDPAG compartit, baixa, estats M, T/G, USOC no validat i legacy vigent. Es preserven els casos de cobrament de la prova original #1004 que siguin aplicables sense activar `usoc2`. **Revisió estàtica** de diff i rutes; els 18 PASS PHP 8.3.6 de #1004 són antecedents del blob d'origen, **no** prova d'aquest arbre reconciliat.

**NO EXECUTAT / AJORNAT:** PHP test d'aquest arbre complet, MySQL/locks, sessions Moodle/intranet, host URL, cookies, SMTP, Redsys, SIF/AEAT, preproducció i E2E. L'activació d'entorn requereix clau HMAC compartida amb PAY de forma privada, mòdul portal amb fitxers/permisos reals i verificació d'IDPAG i d'identitats. No s'han inserit secrets ni executat migracions, FTP, flags o desplegament.

**Estat:** candidat d'integració UC-106, però UC global continua **PARCIAL / NO-GO operatiu**. Aquesta promoció **SUPERA PARCIALMENT** la manca de consumidor PAY al main, no integra la totalitat d'UC-019/#1004 ni les vies alternatives d'UC-107/#1034.

## Verificació executada del lot, fonts exactes

**PHP 8.4.24** aïllat, sense serveis ni dades externes: s'ha construït un arbre mínim amb els quatre fitxers **literalment idèntics als blobs de GitHub** comprovats amb `git hash-object`:
- selector `web/ajax/mostrar_pagina_pagament_automatic.php`: `e5f181a4ee9bdccdcb45b7213d1609af895dadd1`;
- runner `web/tests/uc106_portal_payment_selector_test.php`: `608e5cc8f799036b0d197c823faae69a29b51022`;
- decoder legacy ja a main: `f1732d7394f522e6dfbc6a3deae3ec14471d15da`;
- `CourseCheckoutToken.php` ja a main: `29e6da71b943837fe7c6d281931829a1bdcde12b`.

**PASS** `php -l` sobre selector, test i dues dependències; **13/13 PASS** executant el **test PHP real** amb el selector real en subprocessos i BD/renderers sintètics. Inclou token HMAC correcte, token alterat/caducat, IDPAG aliè/ambigu, baixa, estat M, model T/G, USOC pendent, legacy existent i bloqueig `usoc2` no integrat. El test és reproduïble amb `php web/tests/uc106_portal_payment_selector_test.php` en un checkout complet.

L'evidència queda vinculada a [UC106 PAY selector local 13 PASS](../../05-proves-i-evidencies/UC-106/2026-10-16-selective-pay-selector-no-db.json). **NO EXECUTAT** MySQL real, PHP HTTP amb cookies/session, navegador, Redsys/worker, SIF/AEAT, proves concurrents o E2E; aquestes verificacions continuen expressament ajornades. Les fallades antigues de CI sense `steps` no es consideren regressions reproduïdes ni CI verd.
