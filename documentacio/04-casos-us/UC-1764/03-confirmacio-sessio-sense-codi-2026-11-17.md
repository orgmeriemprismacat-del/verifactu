# Confirmació amb sessió segura i sense codi d'accés — 17/11/2026

ESTAT: CANDIDATA EN BRANCA, NO FUSIONADA, NO ACTIVADA NI DESPLEGADA.
Branca: feat/payment-confirmation-session-no-code-20261117

## Abast
- CURS: inscripció acabada de confirmar -> confirmació de matrícula -> dades fiscals -> Redsys, sense segon correu de codi.
- PACK: mateix recorregut a /packs/confirmacio/, amb el pagador de la inscripció.
- Enllaços /pagament/ i /pagaments/: es manté l'accés per codi de correu, independent del grant fresc. Una verificació de correu ja vigent segueix la seva política prèvia.
- GRUP: /descompte-curs-grup/confirmacio/ és només la confirmació acadèmica, no un checkout; el pagament posterior continua exigint codi. No s'habilita bypass fiscal de grup en aquesta candidata.
- Una URL de confirmació reoberta per si sola no crea cap sessió exempta de codi.

## Disseny de seguretat
1. Només el COMMIT/ACK d'una matrícula nova pot emetre un ticket fc1, mai un replay de registre. El ticket signat amb HMAC-SHA256 conté font, IDPAG, ID de matrícula, emissió, nonce aleatori i hash de rebut, sense PII.
2. WEB el rep en capçalera AJAX i el transfereix per formulari POST a PAY /entradaConfirmacio/. No es desa a localStorage, sessionStorage, URL ni logs.
3. PAY comprova Origin WEB-DEV, host PAY-DEV, signatura, data i rebut. Caducitat 120 segons. Un INSERT amb TOKEN_SHA256 únic a SIF evita reús simultani.
4. PAY crea sessió PHP host-only PRISMA_PAY_ACCESS amb cookie Secure, HttpOnly i SameSite=Strict, prova aleatòria de 256 bits i caducitat de 30 minuts.
5. Només la confirmació acadèmica verificada recupera la prova de sessió. La pàgina ordinària de pagament no l'obté.
6. Abans de la pantalla fiscal i de cada POST posterior, el servidor comprova prova, font, inscripció, estat, revocació, historial de pagador i abast. Es mantenen CSRF, revisió fiscal, preus, fraccions i Redsys/SIF.
7. Si falta l'autorització, es conserva la verificació ordinària amb codi d'accés.

## Activació i desplegament PENDENTS (NO-GO)
1. Revisar i executar a sif_dev la migració additiva:
   sif/database/migrations/2026_11_17_0001850_fresh_confirmation_session.sql.
   Confirmar que la taula física i els índexs coincideixen. No executar a PRE/PROD.
2. Configurar un secret compartit, nou i aleatori de mínim 32 bytes a WEB-DEV i PAY-DEV:
   SIF_FRESH_CONFIRMATION_SESSION_SECRET. Mai en repositori, logs o públic.
3. Activar només després del QA als dos hosts DEV:
   SIF_FRESH_CONFIRMATION_SESSION_ENABLED=1.
   Per CURS cal el flag existent SIF_PAYMENT_ACCESS_OTP_ENABLED=1;
   per PACK cal també SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED=1.
   El codi limita expressament la funcionalitat a SIF_ENV=development.
4. Les còpies de WEB modificades a sif/private/checkout-release/ ja s'han
   sincronitzat a la branca (18 fitxers) i s'han actualitzat els 18 SHA-256
   corresponents al release-manifest.json, inclòs el fitxer nou.
   ABANS DE DESPLEGAR, executar igualment el generador canònic
   node sif/scripts/build-web-pay-ftp.cjs des d'un checkout complet de la branca
   i validar tot el manifest, incloses les entrades històriques alienes al canvi.
   S'ha detectat almenys una discrepància prèvia fora d'aquest abast:
   PagamentRegalAutomatic.php; l'inventari íntegre no s'ha auditat.
5. Executar php -l dels PHP nous/modificats i els tests offline
   web/tests/fresh_confirmation_session_contract_no_db.cjs i
   sif/tests/fresh_confirmation_session_policy_no_db.php.
   També cal MySQL8 real, navegadors, HTTP, SMTP i Redsys TEST.
   Les verificacions remotes realitzades només són lectura de codi,
   comprovacions de contracte i sintaxi JavaScript; NO són QA E2E.

## QA
- Alta CURS i PACK acabada: handoff únic, sessió i pagament sense codi.
- Còpia de la URL de confirmació en altre navegador: mai bypass.
- Entrada a /pagament/ o /pagaments/ després d'una confirmació fresca: continua demanant codi si no hi ha autorització prèvia per correu.
- Replay de ticket, edat >120s, credencial manipulada, origen incorrecte, dades o pagador modificats: cap accés fresc.
- Sense prova ni codi, un POST directe a les rutes fiscals o Redsys és 403.
- Correcció de dades fiscals i pas final preserven prova, CSRF, imports i consentiment.
- Codi de correu i confirmació PACK recuperada continuen funcionant.
- Canvis a SIF/factures/AEAT, notificacions, PDF+QR, workers i idempotència: sense regressions.
- Dues pestanyes: només es conserva el darrer grant fresc de la sessió PAY. Si se n'obre una altra, la primera pot necessitar codi. Documentar aquest límit.
- GRUP manté confirmació acadèmica separada i pagament amb codi.

Les fonts WEB i les còpies privades modificades són paritàries a la branca.
El codi JS s'ha validat sintàcticament. Sense executar PHP CLI, tests offline,
MySQL8 i proves HTTP/Redsys TEST, i sense construir i validar el paquet FTP
canònic complet, aquest canvi continua NO-GO de desplegament i fusió.

## Revisió estàtica feta el 17/11/2026
- 35 comprovacions de contracte de font: 35/35 superades.
- Sintaxi JavaScript dels 4 scripts modificats: correcte (validació de parsing).
- 18/18 fitxers WEB modificats amb còpia privada PAY: Git blob SHA idèntic.
- El manifest privat conté els SHA-256 actualitzats per aquests 18 fitxers;
  cal un build canònic per validar els ~953 recursos del release complet.
- Protecció GRUP reforçada expressament: no es pot concedir el salt del codi
  per la sessió fresca; només CURS i PACK.
- El contracte offline PHP per a HMAC i alteracions està afegit però NO executat.
- El codi és OFF per defecte i no s'ha provat contra PHP/DB/HTTP/SMTP/Redsys reals.
- La branca avança independentment de main, que incorpora nous commits.
  Conciliar especialment el release-manifest quan s'obri una futura PR;
  no fer merge automàtic.

Estat: **NO-GO** de desplegament, integració o activació fins a validació real.
