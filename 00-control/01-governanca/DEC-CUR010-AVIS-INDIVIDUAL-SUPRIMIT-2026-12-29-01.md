# DEC-CUR010-AVIS-INDIVIDUAL-SUPRIMIT-2026-12-29-01 · Recuperació del fill amb avís individual suprimit

- Data: 29/12/2026.
- Abast: CUR-010 i el servei compartit AL-012/UC006. Correcció tècnica de les instruccions de Meriem de completar i recuperar l’anul·lació original en DEV, mantenint mode transitori, cap flag i controls reals; no modifica cap criteri fiscal ni l'acreditació independent FAC044.
- Antecedent: DEC-CUR010-FAC044-FI-CIRCUIT-2026-12-28-01 (SUPERADA PARCIALMENT només la comparació de metadades de presentació de l’avís individual suprimit). La resta de la traça, permisos i controls continua vigent.
- Evidència: referència original b9d3ae7f38c3b72f84b67bac139e87a6, matrícula 124553. El diagnòstic de DEV a765aca7806e80dc indica OWNER_PREPARE_CANONICAL_HANDOFF, CUR010_UC006_VALIDATION_FAILED, IntranetCancellationCommand.php:1023. Es correspon a la comparació sameMailContext del main 805aa867. El diagnòstic acredita la condició fallida, no quin camp concret difereix.

## Correcció tècnica

La comunicació UC006 del fill CUR010 està suprimida (skip=true i tutor_hash=null acreditats al journal). El coordinador de curs assegura identitat del fill, actor, cens, edició, digest, lease i font WEB; és el propietari de l’avís compartit, amb la seva lectura, segell, destinataris i ACK independents. No exigir igualtat byte a byte amb la signatura, departament, títol o booleà d’altres cursos actuals d’un avís que mai s’envia. Acceptar l’ordre associatiu diferent i la mateixa data civil d’inici. Verificar estructura i tipus exactes (sense tutor individual), hash de l’alumne igual i dia d’inici original. Qualsevol canvi d’identitat, de dia o estructura invàlida rep un diagnòstic Developer acotat existent i bloqueja, sense exposar dades. Conservar exactament mail desat i input_hash; no reescriure l’actor, journal, digest, decisió ni reserva. Aplicar la mateixa comprovació a prepare, resume PREPARING, resume REVIEW i confirm. La baixa individual conserva la comparació anterior, i els avisos compartits mantenen el seu segell i transport QA.

Alternatives descartades: eliminar la verificació d’identitat o data, tornar a crear expedient, modificar el journal original, marcar baixes/avisos sense rebut o activar un flag. No es modifica l’economia, la connexió, Moodle ni el transport SMTP. Aquesta esmena elimina una dependència de presentació; la prova real de si el camp divergent és un dels admesos continua pendent.

## Evidència i estat

- Lint PHP WASM correcte. cur010-final-circuit-no-db.php: 48 comprovacions PASS (incloses 16 noves de metadades, diagnòstic, digest i quatre punts de recuperació). Altres vuit suites CUR010 i cancellation-command.php, prova Node cur010-workspace-regression.cjs: PASS locals. Sense execució MySQL, HTTP, SMTP o Moodle; no equival a validació física.
- Documentat i implementat; proves unitàries locals. DEV nou, FTP, CI completa, PRE/PROD i l’anul·lació final NV. No s'ha reexecutat l’operació des d'aquest canvi.
- Transferir només intranet/app/IntranetCancellationCommand.php a app/ de la INTRANET DEV (i conservar la resta del release actual). Cap migració, cron ni flag. Recuperar la referència original, mai obrir-ne una altra. Revisar els rebuts de baixes, expedients, Moodle i avisos després de la recuperació.
