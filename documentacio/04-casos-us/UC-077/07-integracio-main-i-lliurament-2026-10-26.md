# UC-077 · Integració i lliurament del 26/10/2026

## Abast implementat

Reintents només davant una excepció que certifica que no s'ha iniciat l'enviament; error desconegut o resultat remot incert a REVIEW/UNCERTAIN, sense reenviament cec. REJECTED conserva resposta i estat fiscal i acaba a DEAD_LETTER. ACCEPTED_WITH_ERRORS conserva l'acceptació i genera incidència operativa.

Incidència, OPEN immutable i event d'alerta comparteixen transacció. El publicador privat projecta l'event al panell amb idempotència i auditoria; flag OFF, dry-run per defecte, destinataris explícits, sense SMTP. Les dues reconciliacions conserven les noves guardes d'identitat, darrer intent i resposta terminal; resolen la incidència antiga abans d'obrir la nova incidència terminal. Un HOLD de transport incert continua bloquejant la cadena.

## Reconciliació amb main

Base final revisada: `cf062bcf0260d551f0c0f2d6dfd4471adfbc718c`. Es preserven íntegrament les dependències UC009/UC054 integrades a `33f1619` (#1297), i el lot UC008 posterior. No s'importen versions antigues de les PR #922/#924 damunt les millores actuals. Els dossiers 01–06 són evidències històriques sobre c9cea i no acrediten aquesta base nova.

`assertClaimOwnership` queda separat de la integritat immutable: el worker comprova totes dues dins la transacció prèvia; la reconciliació comprova el registre fiscal bloquejat sense exigir un claim d'enviament ja alliberat. Es conserva la política aprovada de main: una lectura PDO fallida abans de SOAP consumeix el pressupost acotat de retry, sense declarar corrupció fiscal. Es conserva el rellotge MySQL, la validació estricta i la saturació del backoff; només s'accepten fraccions redundants de zeros.

S'adapten dobles de prova a l'excepció explícita, al binding decimal d'identificadors i al nou SELECT de claim. La fixture de mètriques PROCESSING inclou ATTEMPTS=1 com exigeix la guarda actual; cap relaxació del runtime.

## Validació i límits

Evidències noves a `documentacio/05-proves-i-evidencies/UC-077/2026-10-26-main-integration*`. Proves locals amb dades sintètiques, PHP 8.4 i MySQL 8.4; SOAP simulat i HTTP només loopback. El paquet estricte conté 2.697 fitxers, sense secrets ni dependències declarades absents, i readyToActivate=false; inspectors passius SIF/WEB satisfactoris.

El runner UC009 arriba a 24/25: les proves funcionals passen, però la comprovació de procedència continua fixada a la fotografia anterior. Es conserva intacta: cal una nova revisió de procedència abans de GO; no s'han substituït els hashes per simular una aprovació. L'evidència inclou el log complet amb aquest resultat no satisfactori.

DOCUMENTAT i IMPLEMENTAT en branca; PROVAT localment segons els logs. No VERIFICAT al hosting ni DESPLEGAT. DEC-UC077-WORKER-2026-10-26-01 continua PROPOSADA/PENDENT DE DECISIÓ per les concrecions tècniques, sense nova aprovació fiscal. NO-GO operatiu i de merge fins a ratificació i revisió de procedència. Accés privat DEV/PRE i certificat AEAT TEST no disponibles; no s'ha activat cap flag ni enviat a AEAT real.

## Continuació posterior

La revisió tècnica de procedència de la candidata es completa amb una capa explícita, preservant la comprovació històrica: [dossier 08](08-procedencia-candidata-i-validacio-ajornada-2026-10-26.md). La responsable confirma que no hi ha entorn disponible fins a completar la compra i pujar el codi. Supera la descripció anterior d’accés simplement absent; no canvia la ratificació pendent ni acredita CI o hosting.
