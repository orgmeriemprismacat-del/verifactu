# DEC-UC006-ALERTES-ERRORS-2026-11-15-01

**Estat:** ACORDADA per la responsable, 15/11/2026, únicament pel tractament visual de les alertes a INTRA DEV. **La fusió, l'activació d'una funcionalitat econòmica i el desplegament no estan autoritzats implícitament.**

## Motiu
A la pantalla Facturació → Gestió de pagaments → Anul·lar enllaç de pagament, un error HTTP 503 apareixia amb el text genèric «El servei SIF no està disponible» i en un requadre blau. La responsable ha demanat expressament que **les alertes d'error apareguin en vermell com a la resta de la intranet**.

## Decisió
- Qualsevol error local (validació, permisos, CSRF, fallada de xarxa, JSON inesperat o resposta SIF denegada) utilitza una alerta vermella amb la mateixa família visual que `intra-dev-access.css` (`#fff0ee`, `#942f27`), marcada amb `role=alert`.
- Una confirmació correcta es mostra en verd, i una informació/previsualització no definitiva en blau. No es posa vermell a un resultat correcte.
- Els estats només s'actualitzen amb `textContent`, mai amb HTML de procedència remota. Es preserven els IDs, permisos, sessió, CSRF, gates, i el cicle de factura/pagament.
- El genèric HTTP 503 **no equival a una indisponibilitat demostrada del SIF**. Les fallades de la ruta INTRA i les de comunicació/configuració/SIF es classifiquen amb codis segurs i una referència aleatòria; els logs privats conserven l'etapa, el codi HTTP i la classe d'excepció sense peticions, cookies, tokens ni identificadors de pagament.
- No s'ha de reintentar automàticament cap anul·lació quan el resultat és incert.

## Separació de decisions i comprovacions
El transport dual del CSRF ha estat **aprovat posteriorment només per a integració de codi a `main`** el 15/11/2026: [DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01](DEC-UC006-INTRA-CSRF-TRANSPORT-2026-11-15-01.md). El desplegament i la prova HTTP no s'autoritzen automàticament.

**DOCUMENTAT:** sí. **IMPLEMENTAT:** candidat a la PR de CSRF/fallback de gestió d'enllaços. **PROVAT:** simulació JavaScript de verificació correcta, error 503 amb referència, error 503 sense referència i JSON inesperat; proves PHP pures i HTTP/FTP no executades al hosting. **VERIFICAT EN SERVIDOR:** no. **DESPLEGAT:** no acreditat. **GO PRE/PROD:** no.
