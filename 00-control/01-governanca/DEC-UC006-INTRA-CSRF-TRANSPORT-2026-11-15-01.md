# DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01

**Estat:** ACORDADA per a la **integració del codi a `main`**, autorització expressa de la responsable el 15/11/2026 («integra amb el main per poder-ho aplicar doncs»). L'aprovació inclou el transport alternatiu de token només sota la sessió existent, origen i ACL actuals. **No autoritza desplegament, proves sobre enllaços reals, ni activació PRE/PROD.**

## Evidència i causa pendent de verificar
La vista GET crea `$_SESSION['csrf_sif_link_admin']` i el JS només envia `X-CSRF-Token`. L'AJAX POST llegeix exclusivament `HTTP_X_CSRF_TOKEN` i rebutja una capçalera absent o que no coincideixi amb la sessió. El text d'error prova un rebuig **previ a l'operació**, però no permet distingir capçalera absent, pestanya obsoleta, canvi de sessió o incidència d'hosting. Sense captura de request o log classificat, cap d'aquestes causes està acreditada.

## Solució aprovada per integrar a `main` (validació HTTP pendent)
- Mantenir obligatòriament autenticació, sessió activa, roles VIEW+EDIT a `intra_dev.apartats`, comprovació same-origin i token aleatori associat a la sessió.
- El navegador enviarà el mateix token al header i al camp JSON `csrf_token`. Si arriba **tots dos**, el servidor comprovarà **tots dos** amb `hash_equals`; una discrepància sempre falla amb 403. Si falta un dels transports, s'accepta l'altre **només** quan és el token exacte de la sessió autenticada. Cap petició sense token vàlid no s'executa.
- No es crea cap endpoint públic d'emissió, cap URL amb token, ni es registra el secret als logs. Els logs classificaran exclusivament la raó del rebuig o l'ús del transport JSON quan manca el header.
- El client no reintenta automàticament cap anul·lació o publicació després d'un 403: anul·la l'estat de previsualització i exigeix recarregar i verificar de nou.
- Proves pures de rebuig, compatibilitat header-only, body-only i doble token; les proves HTTP reals inclouran absència de cookies, token obsolet, CSRF incorrecte i operació real només amb matrícula sintètica.

## Abast i alternatives
Codi afectat: pàgina, controlador AJAX, JS, helper CSRF i proves de la intranet DEV. Cap SIF, DS_ORDER, Redsys, factura, webhook, migració ni ACL canviats. Alternativa de només tornar a carregar la pàgina: possible recuperació per a sessions obsoletes, però no soluciona un proxy que descarti capçaleres. Cap prova disponible demostra encara que el hosting descarti la capçalera.

**Estat d'entrega:** DOCUMENTAT i IMPLEMENTAT a `main` per la PR #1800 (merge `b541bc2912d192e8b87930e6f22ca282aeec6da9`). Proves de política pures i simulacions JS parcials; HTTP real, causa exacta del servidor, FTP i PRE/PROD NO verificats.
