# CUR-010 · Recuperació original LOGO a DEV (29/12/2026)

## Resultat físic

- Entorn INTRANET DEV, sessió autenticada Developer. Edició LOGO 01/2027. Referència original `b9d3ae7f38c3b72f84b67bac139e87a6`.
- Meriem comunica el desplegament d'`intranet/app/IntranetCancellationCommand.php` de la PR #2726; no s'ha verificat físicament el hash del fitxer per FTP.
- Pantalla Estat dels cursos abans de reprendre: 6 inscrits, 2 pagats, 0 altres, ACTIU, operació pendent de revisió.
- Primera recuperació pel botó de la referència original: confirmació indica que no crea una altra anul·lació, no repeteix resultat incert i només pot enviar a adreça test. Rebut final: 3/6 baixes acreditades, 3 matrícules amb evidència econòmica pendent; curs ACTIU amb 3 inscrits i 2 pagats; estat edició i tutor/aula pendents; import no acreditat; expedients i avisos sense quantitat acreditada; alumnes, tutors, resguards Secretaria i altres avisos no preparats. Cap missatge Developer d'error al resum.
- Segona recuperació expressa de la mateixa referència, amb el mateix mecanisme: torna 3/6, sense avançament ni diagnòstic nou visible. No repetir indefinidament.
- FAC-044, Gestió de devolucions, llistat obert recarregat: 4 expedients preexistents amb origen Prova DEV; filtre Anul·lació de curs = 0 de 4. El cas de prova DEV-QA-LINKED-125439 no és evidència del lot original. No s'ha creat o modificat cap expedient manualment.
- Consulta directa de l'edició 2027LOGO01 via l'enllaç de la taula: «Consulta no disponible». No hi ha prova independent de retirada de cada usuari/rol Moodle. No confondre 3 baixes acreditades amb el reconeixement de totes les retirades Moodle.
- No s'ha iniciat altra operació, canviat cap flag, enviat correu natural ni executat retorn. La prova és física de DEV per mitjà de la UI, no una simulació. No hi ha accés DB/FTP en aquesta prova.

## Revisió del codi (sense canvis)

`CourseCancellationBatchExecutor::canonicalChildStep()` no confirma un fill UC006 en REVIEW: espera decisió independent acreditada. `IntranetCancellationCommand::automatic()` només prepara READY quan no hi ha cobrament, factura, fons o altres indicis incompatibles. `CourseCancellationOrdinaryFac044::execute()` exigeix baixa completada i prova de revocació; l'arrel no tanca l'edició ni prepara els avisos mentre quedin fills sense ACK. El patró 3/6 sense diagnòstic nou és compatible amb una espera de review/ACK, però no acredita els estats exactes dels tres journals ni les causes concretes. Cal consultar els rebuts originals WEB/PAY per matrícula abans d'adaptar el circuit de reserva i decisió econòmica; no saltar la prova de procedència, la qualificació FAC044 ni cap gate. Els imports dels dos cobraments observats en proves prèvies no són un import de retorn acreditat.

Estat: verificació física parcial CUR010, FAC044 no operatiu per aquest lot, finalització Moodle/avisos NV. PRE/PROD NV. Cap modificació de codi o configuració.
