# UC-009 — coherència de la bandera de revisió AEAT (21/10/2026)

**Abast acotat:** conciliació d'un resultat terminal AEAT persistit de la cua en estat REVIEW. Aquesta correcció no implementa subsanació/anul·lació ni canvia cap política fiscal, l'endpoint, el transport o el bloqueig operatiu.

## Defecte confirmat i solució codificada

La validació del resultat terminal ja comparava STATUS, estado_registro, RESPONSE_CODE i CSV, però no comprovava dues projeccions de la resposta del parser: duplicate i requires_review. Una resposta podria combinar REJECTED, ACCEPTED_WITH_ERRORS o un duplicat amb requires_review=false i superar la validació d'aquests camps.

A la classe sif/src/Service/AeatTerminalResponseConsistency.php de la **branca d'integració #1147**, si les projeccions existeixen ara han de ser booleanes i no poden negar la revisió quan el resultat/duplicat la requereix. Les claus poden continuar absents en intents històrics. Una resposta ACCEPTED pot tenir requires_review=true si hi ha advertència de flux local, per exemple FLOW_WAIT_PERSIST_FAILED; això **no** es considera una contradicció. L'estat, CSV, hash immutable, UUID, intent més recent i evidència ancorada segueixen amb els guards vigents i no s'ha introduït cap SOAP nou.

Els fitxers d'origen de #1026 es preserven amb els seus SHA. La candidata modifica selectivament la classe, el runner pur i el test MySQL de servei i els ha de marcar com a **ADAPTED**, no byte-exactes al HEAD de la PR original.

## Execució real sense DB

A PHP CLI **8.4.24**, amb quatre fitxers reconstruïts byte-exactament des dels blobs Git de la candidata (autoload, SifException, classe i runner), han passat **4/4 php -l**, **4/4 comparacions git hash-object** i **25/25 tests del runner oficial**, exit 0. També 25/25 en una reproducció local independent dels mateixos escenaris (no sumar com a casos únics). Vegeu [evidència exacta](../../05-proves-i-evidencies/UC-009/2026-10-21-projeccions-revisio-terminal-local.json).

S'han afegit **dos casos addicionals** de contradicció a sif/tests/Integration/AeatReviewReconciliationServiceTest.php per comprovar que no hi ha canvis d'estat ni events davant REJECTED amb revisió suprimida o ACCEPTED duplicat amb revisió suprimida. **MySQL no executat.**

## Estat de desenvolupament del recorregut

La protecció concreta està **DESENVOLUPADA EN BRANCA** i el seu contracte pur està **PROVAT**. La UC-009 completa continua **NO INTEGRADA A main**, amb altres dependències i decisions obertes (#723, #732, política UC-054 pendent de ratificació). Les dues entrades de panell/bridge romanen HTTP 503 incondicional i la configuració de producció no queda activada. No s'ha fet merge, BD/DDL, FTP, enviar SOAP, retirar flags ni desplegar. PRE/PROD NO-GO.
