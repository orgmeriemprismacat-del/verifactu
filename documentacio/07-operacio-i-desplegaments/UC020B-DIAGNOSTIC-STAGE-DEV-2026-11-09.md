# UC-020b — Diagnòstic WEB → SIF a DEV (09/11/2026)

**Cas de prova:** inscripció WEB `125307`, IDPAG `2000010`, descompte documental tipus 5, import pendent 56,00 €. Les consultes aportades han confirmat el rebut provisional a `web_dev`, cap operació `commercial_operation` a `sif_dev` i cap petició autenticada en `internal_api_request` dins la finestra examinada.

Aquest canvi **no** activa descomptes, pagaments, reserva de plaça, SMTP, emissors fiscals o AEAT. No modifica el registre de la matrícula; només traça el punt on falla l'enllaç i afegeix booleans als preflights existents.

## Desplegament parcial per FTP

- WEB-DEV: `public/ajax/requestSensitiveDiscountPendingEnrollment.php` i `app/scripts/preflight-course-dev.php`.
- PAY-DEV: `public/api/discount-sensitive/stage-pending.php` i `scripts/preflight-uc014-dev.php`.
- Conservar els fitxers privats `runtime-secrets.ini` de cada host. No publicar claus ni substituir-los per exemples.
- Revisar que el `DocumentRoot` i les rutes `public/` de cada host siguin els previstos; no copiar fitxers de WEB a PAY ni a la inversa.
- No activar nous flags per aquest diagnòstic. Els valors existents s'inspeccionen sense alterar-los.

## Diagnòstics des del navegador, amb tokens privats

Els dos endpoints ja existeixen i requereixen un token independent de 32+ caràcters present en la configuració privada; no adjuntar-lo al URL, al GitHub ni al xat.

1. `https://web-dev.prisma.cat/ajax/dev-course-preflight.php` — POST amb el token `WEB_DEV_PREFLIGHT_TOKEN`. A `checks`, mirar totes les claus que comencen per `uc020b_`. `uc020b_web_stage_local_config_ready_not_http_tested` és només configuració, **no** confirma una connexió.
2. `https://pay-dev.prisma.cat/api/dev-course-preflight.php` — POST amb el token `SIF_DEV_PREFLIGHT_TOKEN`. A `checks`, mirar `uc020b_sif_stage_local_config_ready_not_authenticated`, `web_dev_connects`, `sif_dev_connects` i les comprovacions `uc020b_`. No confirma que les dues claus HMAC coincideixin ni que la ruta HTTP s'executi.

**Interpretació ràpida:**

- WEB `uc020b_web_stage_enabled=false`: WEB no intenta la petició; comprovar l'entorn PHP efectiu, no només el contingut del fitxer INI.
- WEB `url_exact=false`, `hmac_* = false` o `curl_available=false`: error local anterior a PAY.
- PAY `uc020b_sif_stage_enabled=false` o `role_allowed=false`: el servidor rebutja abans o durant la política d'autenticació.
- PAY `web_dev_connects=false`: un cop autenticat el client, la lectura del rebut WEB fallaria.
- Tots els booleans a `true` **no són una prova d'integració**: poden fallar TLS, DNS, .htaccess, HMAC divergent, idempotència o la integritat del rebut.

## Diagnòstic d'una repetició idempotent

Només després de comprovar que els dos endpoints s'han desplegat i els flags corresponen a una configuració aprovada, repetir **la mateixa sol·licitud amb el mateix `requestToken`** al navegador original si encara està disponible. La WEB no ha de crear una matrícula nova.

La resposta `PENDING_SIF` inclou ara `stageReference` (identificador opac de 16 caràcters hexadecimals). Al log PHP/Apache privat de WEB cercar:

`UC020B_STAGE_FAILURE ref=... reason=... http=...`

Els valors són categories tancades (`STAGE_DISABLED`, `CLIENT_CONFIGURATION`, `CURL_UNAVAILABLE`, `TRANSPORT_UNCERTAIN`, `SIF_HTTP_REJECTED`, `SIF_RESPONSE_BINDING`, etc.), mai les dades de la petició.

Al log privat PAY cercar:

`UC020B_SIF_STAGE_FAILURE phase=... kind=... http=...`

La `phase` és de conjunt tancat: `RUNTIME`, `DEV_GATE`, `REQUEST_BODY`, `STAGE_POLICY`, `SIF_DATABASE`, `HMAC_AUTH`, `REQUEST_VALIDATION`, `WEB_READER`, `COMMERCIAL_STAGE` o `RESULT_VALIDATION`.

Si no hi ha cap entrada de PAY, verificar el `reason` de WEB: la petició pot no haver sortit del servidor WEB o pot haver-se rebutjat abans d'entrar al codi PHP de PAY.

## Recuperació i validació, sense SQL de mutació

- `web/app/scripts/uc020b-recover-pending-stage.php` ja existeix com a recuperació CLI idempotent, però no publicar-lo com a endpoint HTTP ni executar-lo manualment en un host sense CLI.
- No canviar `IDPAG`, `VALID_DESC`, `A_PAGAR`, `PAGAMENT`, `GENERAT` ni inserir files a `commercial_operation` amb SQL manual.
- Després d'una confirmació de stage, verificar amb `SELECT` que hi ha una sola operació `SOURCE_TYPE='INSCRIPCIO'`, `SOURCE_ID='125307'`, `STATUS='PENDING_VALIDATION'`, sense `UUID_INTENT`, `UUID_PAYMENT` ni `UUID_FACTURA`.
- La confirmació del stage **no** implica pujada del document, validació de Secretaria, plaça reservada ni pagament. Són passos independents (UC116).
- Un `UC116_INTERNAL_REQUEST_REJECTED` a la pujada documental és un segon problema, posterior, que no es resol modificant la matrícula.

**Evidències pendents per tancar:** dos preflights autenticats, un reintent idempotent observat i les comprovacions de les dues bases de dades després del reintent. No s'ha fet prova HTTP real ni s'ha alterat cap BD per aquesta branca.
