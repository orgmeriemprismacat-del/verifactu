# UC-107 / UC-018 — REGAL: fallades de concurrència i lectures bloquejades (28/11/2026)

Refs #722, #1916, #2077 (integrada), #1314 (identitat acadèmica), #2081 (AJORNADA). Es conserva la regla acadèmica DNI/CURS/ANY/MES i la detecció tipada UC087 sota el mateix mutex. No s'autoritza cap identitat composta, alta provisional nova, migració o activació.

## Delta implementat en candidata
- Mateixa connexió mysqli abans de començar, INSERT i COMMIT. Preflight InnoDB de regal i inscripcions abans de reservar IDPAG. Si no es pot acreditar, HTTP 503.
- Inici de transacció verificat; lectures FOR UPDATE amb prepare/bind/execute/store_result comprovats. Només un resultat correctament bufferitzat permet decidir absència, conflicte o replay. Duplicat de codi o de candidats: 409; fetch fallit, nul inesperat o errno: 503.
- Tancament de statements via finally, comprovació bind de l'INSERT, rollback abans de release. Si cleanup incert, tancar la sessió; no repetir INSERT ni retornar èxit.
- Mateix ordre de locks, validació de destí, reús de matrícula i ACK SIF. No es canvien els efectes fiscals ni notificacions.
- Mirall privat PAY idèntic al WEB; SHA256 d'ajax/enviarInscripcioBescanvia.php: 1ccf0f161ea7e0d381e5f02f25bb92c68119e8dfdbdea83c0582231471f2fbf8. Només aquesta entrada del manifest actualitzada.

## Evidència
19 comprovacions estàtiques executades en V8 sobre els blobs recuperats de la branca: PASS. Runner versionat: `node web/tests/uc107-gift-lock-fail-closed-static-contract-test.cjs`. Aquest runner Node complet i PHP lint encara NO executats. No hi ha prova MySQL, HTTP o hosting.

## Matriu de validació real (pendent; únicament entorn aïllat, dades sintètiques)
| Cas | Resultat requerit |
|---|---|
| Dues sessions, mateix regal, mateix POST | Una matrícula i un únic consum; replay de la mateixa ID_INSC |
| Mateix regal, destinataris diferents | Només una matrícula; 409 per al conflicte |
| Mateix alumne/edició, dos regals o CURS i REGAL | Una única matrícula activa; cap segon consum |
| WEB/PAY en paral·lel, mateixa BD | Mateix lock, sense segon IDPAG associat a una alta duplicada |
| Tipus/país diferent, número coincident | 409 de col·lisió UC087; no canviar la clau acadèmica (#1314) |
| GET_LOCK timeout, pèrdua de titularitat, connexió canviada | Cap INSERT ni consum nou; error controlat |
| MyISAM, motor desconegut, begin false | 503 abans de reservar IDPAG |
| Error prepare, execute, buffer, bind o fetch de qualsevol lectura bloquejada | 503; rollback; no transformar error en absència |
| Dues candidates o codi ambigu | 409 sense nova matrícula |
| COMMIT ambigu, timeout ACK SIF | No repetir una altra alta; conciliació/replay amb la mateixa ID |
| Rollback/release fallit | Tancar sessió i 503; no alliberar mutex davant rollback incert |

## Límits i NO-GO
La finestra COMMIT WEB → consum SIF i l'exclusió acadèmica d'altes provisionals segueixen a #2081, expressament ajornada. El preflight no és reserva distribuïda. La coherència documental dels consumidors SIF/legacy és un front separat de #2077/#2062 i no s'ha declarat resolta amb aquest delta. Sense DDL, secrets, FTP, flags, pagament, SMTP ni desplegament. No tancar #722 ni #1916.

## Reconciliació 07/12/2026
- Sis hunks de #2109 aplicats sobre main 8dd635a75b54ccb0fb3c9b8bda376f762f428ef7; conservats tots els canvis posteriors fora dels hunks, inclosos correus originals. Hash anterior i nou comprovats; WEB/PAY idèntics.
- Cleanup: conservar la connexió propietària, intentar rollback també en BEGIN incert, tancar la sessió original si canvia la connexió o falla l'alliberament post-COMMIT; no donar èxit incert.
- #2135: integrada a la base; conservats SELECT i binding USUARI, guard UC087 i reús del valor de matrícula. #2110 comparteix controlador/manifest; #2108 comparteix manifest i barrera acadèmica separada. No integrar aquestes candidates implícitament ni reactivar #2081.
- Prova estàtica revisada en V8; no equival a PHP lint, Node runner complet, MySQL8 o HTTP. Manté DRAFT / NO-GO.
