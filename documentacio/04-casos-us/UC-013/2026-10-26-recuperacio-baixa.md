# UC-013 — recuperació de baixa amb identitat acadèmica congelada

26/10/2026. Revisió posterior a la implementació del circuit vigent. Correcció tècnica dins l’encàrrec, sota les decisions existents; no canvia tarifa, classificació fiscal, devolucions o permisos de desplegament. DOCUMENTAT i IMPLEMENTAT en branca, amb verificació local sintètica a l’informe adjunt. No desplegat.

## Defecte i correcció

El marcador pendent de la baixa acadèmica congelava request, actor i motiu, però no el curs/usuari sobre els quals es feien les retirades Moodle. Si Moodle havia confirmat les retirades i fallava el tancament WEB, una modificació posterior del curs, grup, usuari o aula oberta a la mateixa inscripció podia ser acceptada pel reintent.

`UsocCancellationAcademicService` ara fixa al marcador pendent una empremta d’ID, IDPAG, DNI, any, mes, curs, grup, usuari Moodle, aula oberta, estat d’inscripció, descompte validat i model de finançament. Aquesta empremta es confirma a WEB abans del primer efecte Moodle. La comprovació posterior sota lock es conserva. El mateix request/actor/motiu i la mateixa font poden acabar el tancament després d’una fallada; una identitat canviada es rebutja abans de nous efectes Moodle.

OBSERVACIONS no forma part de l’empremta perquè rep el marcador durable. Els camps de baixa es comproven en el replay d’una matrícula ja tancada, amb el marcador final, actor i motiu originals. Els marcadors pendents del format anterior no s’actualitzen automàticament: sense empremta suficient cal revisió, sense endevinar sobre quin usuari/curs es van aplicar efectes previs.

Les retirades Moodle i el tancament WEB no són una transacció entre servidors. Una fallada final pot deixar Moodle retirat i WEB pendent; el reintent verifica i completa aquesta mateixa operació. Si la font ha canviat, cal revisió de la divergència; no es reassignen ni es restitueixen cursos automàticament.

## Recuperació de la pantalla i contracte d’estat

La consulta autoritzada `cancellation_execution_status` retorna `resolution=NOT_FOUND`, request original i execution=null quan no hi ha cap checkpoint. No és prova d’absència d’un moviment bancari ni una autorització d’escriptura. La pantalla permet corregir/repetir amb la mateixa referència, sense generar-ne una altra; els controls d’idempotència i concurrència del SIF continuen comprovant el payload.

Si el request existeix, continua exigint el mateix actor i ara també OPERATION=CANCELLATION. Una referència de canvi de curs no s’interpreta com una baixa. Un altre actor rep 403 i una altra operació rep 409. El consumidor acadèmic ja exigia resolució final de baixa i continua rebutjant un resultat absent.

La pantalla invalida la capacitat de preparar una altra baixa abans de consultar estat, rebutja NOT_FOUND d’una referència diferent, torna a exigir confirmació quan canvien dades i verifica el request/context després d’una resposta acadèmica asíncrona. Una resposta anterior no pot mostrar com a completada la baixa d’una nova selecció. Després d’un èxit acadèmic es deshabilita la repetició directa; l’estat es pot consultar de nou per recuperar la mateixa operació.

## Proves i traçabilitat

- MySQL WEB i dos campus sintètics: trigger que interromp el tancament X després de les retirades Moodle; mateixa font recuperada sense modificar factures ni PAGAMENT.
- Cinc mutacions posteriors a la fallada: curs, usuari, grup, aula oberta i DNI. Reintent 409, cap marcador acadèmic final nou i cap nova selecció de destinatari Moodle.
- API HTTP signada: absència de checkpoint diferenciada de request d’una altra operació i d’un altre actor.
- DOM/fetch: recuperació de timeout amb la mateixa referència, resposta NOT_FOUND aliena rebutjada, confirmació invalidada, tipus d’operació comprovat i resposta acadèmica d’una selecció anterior rebutjada.

Fitxers: `intranet/UsocCancellationAcademicService.php`, `intranet/js/alumnes-usoc-cancellation.js`, `sif/public/api/usoc/manage.php` i les bateries corresponents `UsocCourseChangeAcademicServiceTest`, `UsocCourseChangeExecutionServiceTest`, `test-uc013-cancellation-ui.cjs`. No hi ha migració nova, no es modifica el codi de referència `original/`/`codi-drive/`, ni es creen cobraments, devolucions o correus reals.

[Verificació final, ordres, sortides i hashes](../../05-proves-i-evidencies/uc013-2026-10-26/resultats-recuperacio-baixa.json). Resultat: **36 ordres PASS, fonts estables; 303 PASS / 0 FAIL en 52 fitxers USOC i 23 comprovacions del frontend de baixa**. La selecció completa d’USOC i les regressions compartides es mantenen separades de la suite SIF global. Les proves locals no acrediten hosting, campus/SMTP reals o desplegament. PENDENT VALIDACIÓ FISCAL dels supòsits reals, sense canvis en aquesta correcció.
