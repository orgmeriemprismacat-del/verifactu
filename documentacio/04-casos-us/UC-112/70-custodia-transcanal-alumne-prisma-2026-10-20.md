# UC-112/70 · Custòdia bancària transcanal Alumne PrisMa sense segona implementació

**Data:** 20/10/2026. **Propietat:** candidata #1181, continuació sobre el HEAD de la mateixa branca, cap merge a main. Main fixat `2e896a69ed75921cf65d157b1264f8590341eec5`. Aquest canvi respon al defecte documentat al [comentari #1181](https://github.com/orgmeriemprismacat-del/verifactu/pull/1181#issuecomment-6280953017) i a la PR documental #1186, sense tractar-los com a codi integrat.

## Defecte i correcció
El ramal `TIPUS_DESC=1` retorna de `RedsysCoursePaymentIntentService::createUsingTrustedContext()` abans dels controls de retirada CURS/USOC del mateix servei. En canvi, `PrismaStudentCourseCheckoutService` té la transacció i bloqueig d'inscripció propis. Una comprovació des de la capa pare fora de la transacció AP no seria atòmica.

La correcció **mou** els tres mètodes de custòdia de la classe especialitzada al motor bancari compartit `RedsysPaymentIntentService`: comprovació d'intents no notificats CURS/USOC, revisió de totes les retirades verificades per inscripció i prova immutable de cada intent retirat. El servei CURS conserva tres wrappers per compatibilitat de crides i regressions, sense una segona còpia SQL ni una regla nova de renovació. El motor reutilitza el mateix control bancari de cinc fonts, relectura de la intenció sota lock, hash del snapshot, banc de prova, UTC i estat `CANCELLED`.

`PrismaStudentCourseCheckoutService::stageAndCreateIntent()` invoca el guard de retirades **immediatament després del lock SIF**, abans de qualsevol nou staging; dins la mateixa transacció revalida també les intencions no notificades dels dos canals. El `DS_ORDER` i UUID real de reús es comparen abans de permetre un replay `PENDING` del mateix intent. La consulta AP de notificacions ara inclou `CURS` i `USOC_ALUMNE` i el registre immutable de retirada. Un USOC ja notificat/cobrat, en REVIEW, cancel·lat sense prova o en conflicte queda **409 per conciliació**, mai nou cobrament AP. Una retirada `CANCELLED` verificada sense notificació/càrrec continua possible després de la revalidació íntegra del banc. No s'inventa prova d'impagament.

## Regressions versionades
`sif/tests/run-uc112-specialized-bank-reuse-no-db.php` conserva els exercicis amb PDO simulat i actualitza el gate de font per llegir el nou propietari dels mètodes. Amplia assercions de cablejat AP: guard després de mutex i abans del primer insert, abast CURS+USOC, tractament de retires i compartició de mètodes. **Les proves estan versionades en candidata, no s'ha executat el runner PHP complet ni MySQL8 amb dues sessions.** Revisió de transformació i invariants de codi sí feta; cap PASS de PHP/E2E inventat.

## Límits i dependències
No canvia la decisió `DEC-UC112-RENEWAL-2026-10-16-01`, la política de fraccionament, la matrícula impagada (UC-106), la UC-115 pausada, ni F-01/F-03. Per qualsevol transició comercial ja facturada/abonada USOC→AP cal conciliació i propietari UC-019/020; **no s'autoritzen nous models comercials**. El mateix codi encara requereix totes les proves d'AP de #1162, regressions de reintents #1096, contracte de #1181, MySQL/concurrència, callback signat/worker, proveïdor bancari, DEV/PRE i fiscalitat. Sense deploy, DDL, flags o operacions bancàries. Aquesta candidata continua DRAFT/NO-GO.

**SUPERADA EN CANDIDATA** només la manca de gate AP transcanal advertida en l'auditoria #1186; no és una afirmació de codi ja a main ni de validació real d'entorn.

## Regressions PDO AP afegides · 20/10/2026

El runner propietari `sif/tests/run-uc112-specialized-bank-reuse-no-db.php` també executa per reflexió el mètode **real** `PrismaStudentCourseCheckoutService::assertNoUnsettledIntent` amb `PDOStatement` sintètic: primera alta neta, retry CURS idèntic, ordre CURS alternativa, fracció CURS confirmada, USOC pendent, USOC notificat i cobrat abans de F1, cancel·lació sense prova, cancel·lació verificada neta, notificació o CHARGE posterior, CURS verificat, pagador aliè, font desconeguda i error SQL. **15 casos nous versionats i encara NO EXECUTATS en checkout íntegre**; no s'han fet transaccions de banc real ni MySQL. Les assercions de font continuen distingides del comportament del mètode invocat.
