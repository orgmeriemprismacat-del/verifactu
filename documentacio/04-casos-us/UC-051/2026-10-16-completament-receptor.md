# UC-051 · Completament del receptor i frontera de resposta

**Base revalidada:** main `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`. **Candidata anterior:** #968 `930366ec074d05ef872b65161e39313da54909cb`. Aquesta continuació amplia la mateixa PR; no fa merge ni toca main.

## Estat de desenvolupament, diferent de certificació

El **nucli propi del receptor UC-051 està implementat en aquesta candidata**: recepció verificada, custòdia, classificació denegat/tardà/duplicat/contradictori, quarantena durable, incidència recuperable, gate d'intents i resposta d'error. No s'ha identificat un altre pendent propi de codi en aquesta frontera després de la revisió.

Això **no declara implementat ni verificat tot el circuit fiscal de totes les compres**. El settlement, dues ordres, resultat terminal, projeccions, notificacions, conciliació i auditoria transversal continuen als seus dominis i fronts propietaris. Una integració d'aquesta candidata encara és necessària per parlar de codi integrat a main.

## Dos defectes finals corregits

1. **Errors interns crus:** `JsonResponse::fromThrowable()` publicava el missatge de PDO/configuració/infraestructura. El bootstrap, a més, era fora del try. Ara dependències/config es comproven i carreguen dins la frontera d'error; un 5xx retorna únicament `{"ok":false,"error":"REDSYS_CALLBACK_FAILED"}`. El catch usa funcions natives, també quan falta autoload o JsonResponse. Els 4xx deliberats de SifException conserven el seu estat i missatge de validació. No es modifica JsonResponse global ni altres canals.
2. **Dues respostes concatenades:** el callback enviava èxit abans del finally que allibera el lock. Si RELEASE_LOCK fallava, el catch afegia un altre JSON d'error. Ara es prepara la resposta, s'allibera el lock i només llavors es publica. Una fallada de release dona **un únic JSON 500**, permetent reintent idempotent. No es desfà una transacció econòmica ja compromesa ni es presenta 500 com si fos absència d'ingrés.

La comprovació de fitxers evita warnings de require per dependències absents. No hi ha traces, paths privats, credencials o missatges SQL a la resposta de 5xx. No s'afegeixen logs amb secrets.

## Matriu d'implementació del receptor

| Situació | Implementació executable | Verificació d'aquesta passada |
| --- | --- | --- |
| Signatura/merchant/tipus d'operació | Validador canònic de main; cap custòdia fiable abans de verificació | Suite sintètica de signatures PASS; entrada signada real pendent |
| Autorització PENDING vigent | Servei canònic: notificació VALIDATED i job dins transacció | Traça estàtica; suite MySQL existent pendent |
| Denegació | Notificació ERROR, cap job nou | Traça i tests MySQL existents; no execució MySQL |
| Primera autorització caducada o REVIEW | REVIEW/incidència, sense job automàtic | Regla de main preservada; validació InnoDB pendent |
| Replay equivalent | Reutilització de notificació/job, sense segon enqueue | Identitat/recuperació offline PASS; MySQL pendent |
| Contradicció/mismatch/ordre desconeguda | Custòdia independent i quarantena; incidència separada | 13 regressions de recuperació PASS amb I/O simulat |
| Fallada d'incidència/reintent | REVIEW compromès abans, incidència reparable sense reentrada al processador | Fixture de recuperació PASS; tres Integration preparades |
| Error de bootstrap/config/connexió/lock/journal/processador | Resposta 500 constant, sense missatge intern | Nova bateria completa del fitxer real amb infraestructura simulada |
| Error en RELEASE_LOCK | Cap èxit enviat abans; una resposta 500 única | Nova regressió negativa/positiva |
| Creació genèrica d'intents de canal | Guard 422 abans de construir el creador; vies dedicades preservades | 10 regles i 17 proves d'endpoint simulat PASS |

L'existència d'aquestes peces no acredita settlement, factura, pagament, document, correu ni AEAT. Les línies amb revisió estàtica no es marquen PASS dinàmic del servei.

## Proves executades

`php sif/tests/run-uc051-callback-boundary-no-db.php` executa el fitxer complet amb **JsonResponse real** al camí d'èxit i dependències/config/claus/processador sintètics. Captura stdout, stderr, codi de resposta, nombre de crides al servei i alliberaments:

- Candidat anterior exacte `f32d638ffe9a390a7f24f47f627c59ba377b6f01`: **4 PASS / 11 FAIL**, exit 1.
- Candidat corregit: **15 PASS / 0 FAIL**, exit 0.
- Casos: bootstrap, config, connexió, fitxer bootstrap absent, config absent, acquire lock, journal, processador, release lock, signatura 422, validació 422, mètode 405, èxit, JsonResponse absent i validació sense JsonResponse.
- Prova negativa no imprimeix els missatges interns capturats. Comprova un sentinel sintètic de secret i JSON únic. No són credencials reals ni resposta observada al hosting.

El runner de recuperació s'adapta per capturar també el nou catch natiu, preservant assertions i els mateixos 13 casos. `php sif/tests/run-uc051-offline.php` executa ara **sis runners PASS**: signatures 10/10, fonts 10/10, endpoint genèric 17/17, recuperació 13/13, frontera 15/15 i UC-063 36/36. Hi ha cobertura solapada; no presentar la suma com a casos funcionals únics.

[Logs, exits i blobs d'aquesta passada](evidencia-completament-2026-10-16.json). PHP 8.3.6; còpia selectiva de fonts, no checkout complet. Sense connexió de BD, HTTP real ni operacions econòmiques.

## Propietat i dependències comprovades

Consultats els noms de fitxer de **111 PR obertes**, sense errors; cap altra toca callback.php o la nova prova de frontera. #994, head `c29095f811817ed5921eeee211eb4f5f0a09a8c2`, declara implementat el seu nucli de worker en branca, no main. #919, head `29b989ccc7ea2084a5a34fed02bbfdbaf207c914`, cobreix diagnòstics i manté pendents compartits. No es copien ni es donen per fusionades. #852 i els fronts de notificació/retorn/conciliació mantenen els seus àmbits.

Decisions preservades: DEC-GOV-2026-10-11-01, DEC-REDSYS-2026-10-12-01, DEC-REDSYS-REVIEW-FIRST-2026-10-12-01, DEC-FRAC-2026-10-11-01/05. Cap nova política fiscal, d'import, devolució o desbloqueig. Original/ i codi-drive/ intactes.

## Què queda després d'implementar

- Integració expressament autoritzada a main i reconciliació dels fronts consumidors. Ni aquesta petició de continuar ni els PASS locals s'interpreten com autorització de merge.
- MySQL aïllat autoritzat: transaccions, persistència independent, errors després de commit, incidència/journal i concurrència; no hi ha pdo_mysql/servidor local en aquesta sessió. Les tres proves noves continuen preparades, no executades.
- HTTP/HMAC real, Redsys sandbox, dues DS_ORDER/dos workers, fraccions legítimes i factura prèvia, conciliació d'ingrés bancari i efectes dels consumidors. Config/rols/permissions/cutover/drenatge verificats a l'entorn corresponent.
- CI del nou head s'ha de consultar; cap PASS remot atribuït. Proves ajornades, SMTP/PDF/AEAT/hosting no represes.

**DOCUMENTAT/IMPLEMENTAT: nucli propi en branca. PROVAT: perímetre offline detallat. INTEGRAT A MAIN/VERIFICAT D'ENTORN/DESPLEGAT: NO. UC global pendent de qualificació i dependències; NO-GO d'explotació.**

Les qualificacions anteriors de receptor parcial queden **SUPERADES PER aquesta passada només quant al desenvolupament propi**; es preserven els FAIL històrics, els límits de prova i els pendents d'integració/entorn. No s'ha fet merge, desplegament, FTP, migració BD ni activació de flags.
