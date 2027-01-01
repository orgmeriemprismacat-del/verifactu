# Retorns PAY: CURS, PACK, GRUP, USOC (via CURS), receptor de PACK/GRUP i REGAL

## Contracte visual i funcional

El retorn del navegador no és prova de cobrament. Només la resposta autoritativa SIF CONFIRMED o PARTIAL_CONFIRMED permet el missatge positiu i el botó de retorn a la pàgina de pagament en OK, quan hi ha accés original disponible. S'ha de mantenir «El pagament s’ha registrat correctament», «Hem rebut correctament el teu pagament.» i «Rebràs un correu de confirmació del pagament. Pot trigar aproximadament 5 minuts a arribar.» segons el circuit, amb els imports i avís de fraccionament existents. L'estat PROCESSING/PENDING continua consultant localment; REVIEW amb evidència incerta manté l'avís de no repetir cobrament. KO distingirà resposta final signada de cancel·lació (9673) o rebuig, substitució, caducitat local i retorn sense confirmació: aquests darrers no certifiquen que el banc no ha cobrat. No es fa consulta bancària.

El botó obre el checkout original, no envia un nou formulari Redsys. Un context de retorn vàlid i l'accés original guardat en sessió PAY host-only (TTL 30 min) són obligatoris; si manquen, cal reobrir l'enllaç original. El checkout conserva totes les validacions de token, OTP i saldo, i els controls contra duplicats. L'estat base dels serveis i les dades fiscals no es modifiquen.

## Desplegament

Publicar els fitxers modificats de `sif/private/checkout-release/` i el manifest, `sif/config/pay-web-routes.php`, els endpoints SIF i la classe de decoració. Mantenir les còpies WEB alineades. Cap canvi de secrets o flags; cap cobrament, consulta bancària ni migració. Proves de sintaxi i sense BD; verificació visual/servidor real pendent de desplegament.
