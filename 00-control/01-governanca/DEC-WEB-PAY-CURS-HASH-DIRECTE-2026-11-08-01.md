# DEC-WEB-PAY-CURS-HASH-DIRECTE-2026-11-08-01

**Estat:** ACORDADA expressament per Meriem el 08/11/2026 i implementada en branca.

Recuperar les URL de curs contrastades amb `original/web`. Els enllaços existents de pagament mantenen el hash sencer, inclosos els separadors Base64. La confirmació nova utilitza el mateix format amb el token UC107 V2 autenticat.

La presentació amb `?view=` deixa de ser la destinació dels enllaços nous de curs. PAY prepara el selector al renderitzat i conserva la validació de les consultes AJAX. Els enllaços de confirmació amb fragment ja distribuïts poden continuar usant l'intercanvi preexistent. La decisió DEC-WEB-PAY-HASH-DIRECTE-2026-11-05-01 cobreix el precedent PACK.

**Abast:** rutes de curs WEB → PAY i invitacions de pagament de curs. Verificació HTTP i FTP a DEV pendent.
