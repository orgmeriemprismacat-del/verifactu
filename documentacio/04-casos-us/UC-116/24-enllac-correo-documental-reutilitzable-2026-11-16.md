# UC-116 · Invitació reutilitzable de pagament al correu (16/11/2026)

Decisió canònica: [DEC-UC116-MAIL-PAGAMENT-REUTILITZABLE-2026-11-16-01](../../../00-control/01-governanca/DEC-UC116-MAIL-PAGAMENT-REUTILITZABLE-2026-11-16-01.md).

## Incidència
PAY-DEV mostra 400 a `/ajax/mostrar_pagina_pagament_automatic.php?view=...` quan el correu documental conté un `#v1.` emès 30 minuts abans. L'error de servidor és `COURSE_CHECKOUT_TOKEN_EXPIRED` (CourseCheckoutToken.php). El selector `?view` és opac i no autoritza pagaments.

## Contracte corregit
- Correu documental amb validació **definitiva** i import pendent: enllaç de matrícula xifrat via `CoursePaymentContinuationLink`, amb ruta `/pagament/#...` i fragment base64 percent-encoded; l'alternativa text/plain conserva el token original.
- Obertura PAY: token d'entrada només per identificar matrícula via `LegacyPaymentToken`; `PagamentCursAutomatic` genera un nou `CourseCheckoutToken` per a la confirmació fiscal/TPV. L'OTP DEV, quan estigui activat, valida aquest nou token.
- Si manca prova documental, l'import és zero, hi ha estat pendent, matrícula compartida o inconsistència de saldo, **cap** invitació nova.
- Accés directe Intranet: continua `#v1.` de 30 minuts. USOC: conserva `usoc2.` i el seu TTL.
- Els controls del SIF per revocació, canvi/baixa, origen documental i fons continuen en el checkout i abans de crear cap intenció Redsys. No modificar `CourseCheckoutToken::TTL_SECONDS`.

## Proves imprescindibles abans del desplegament
1. Correus nous de tipus 5, 6, 7 i 8, tant aprovats com denegats amb preu final confirmat: el CTA obre una matrícula pagable i `text/plain` conté la URL completa.
2. Reobrir el **mateix enllaç del correu després de més de 30 minuts**: PAY mostra pàgina i un nou `v1` dins del formulari. El `?view` ha de canviar perquè és una vista efímera.
3. El token `v1` antic del formulari continua caducant als 1800 s; no es permet reprendre el POST del TPV amb un formulari caducat.
4. Documentació/novell pendent, baixa, canvi de curs, abonament complet, pagament revocat, dada fiscal diferent i IDPAG compartit: no es pot crear intenció Redsys.
5. No hi ha creació de factura, cobrament, notificació de Redsys o correus duplicats pel fet d'obrir l'enllaç. El nou mail no exposa prova documental ni token en logs.

**Estat:** codi en branca; fum sintètic de base64/AES/HMAC/codificació URL PASS; suite completa i prova HTTP real PENDENTS. No acredita despliegue FTP ni resultat real de TPV.
