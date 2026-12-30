# AL-002/003/004/009 · Càrrega estable del writer administratiu WEB

## Reprova física DEV

30/12/2026, sessió autenticada, fitxa QA ja seleccionada. Recarregada la pantalla es torna a obrir l'editor de dades personals generals: **HTTP 503, INFO_EDIT_WEB_PROBE (error PHP), referència 5df126b0ad74bf37**. La captura és posterior al desplegament comunicat per Meriem. No s'ha arribat al DML: l'ACL, la lectura del snapshot, la comprovació de clau i el journal han passat. La prova física anterior de la mateixa fitxa havia retornat WRITER_SCOPE als dos editors de la matrícula i INFO_EDIT_WEB_PROBE al de pagament. Cap desament ni restauració es pot acreditar.

La causa PHP exacta no s'ha pogut correlacionar amb el log FPM; no es pot afirmar quin fitxer o mètode estava absent. L'error sense wrapper abans o al voltant del probe deixa oberta una discrepància de desplegament/càrrega. No és evidència d'absència de credencials o grants MySQL.

## Correcció

- Una única implementació de `IntranetStudentAdminWebWriter` dins del mòdul existent `IntranetConsultaInformacioEdit.php`, que ja carreguen els quatre editors. El fitxer auxiliar antic és exclusivament un punt d'entrada compatible per a consumidors antics; el funcionament dels quatre editors no en depèn.
- La dependència compartida `TransitionalDedicatedWebWriter.php` es valida i carrega dins d'una frontera protegida, amb comprovació explícita del mètode canònic `studentAdminDevSettings`. Si falta o està desactualitzada, es denega en WRITER_DEPLOYMENT, sense provar una credencial alternativa. Es preserva el problema primari si falla el tancament de la connexió. Errors PHP en la construcció del probe es classifiquen sense deixar l'edició disponible.
- El diagnòstic correlacionat ja existent es mostra exclusivament a l'actor tècnic DEV autoritzat; classe, fitxer base, línia, categoria PHP i errno/SQLSTATE quan pertoca. No es retorna el missatge original de l'excepció, SQL, valors d'alumne, ruta completa, traça o credencials.
- El CLI privat usa la mateixa càrrega i qualificació. No hi ha canvi al contracte de la decisió DEC-INTRA-STUDENT-ADMIN-WEB-REUSE-2026-12-30-01, credencials, flags, ACL, disseny, imports, factures, journal, CAS ni secrets de pagament. No s'activa cap flag.

## Proves locals

84/84 Node: `node --test intranet/tests/consulta-informacio*.test.cjs intranet/tests/student-admin-journal-owner.test.cjs intranet/tests/consulta-alumne-*.test.cjs`. Lint PHP WASM dels sis fitxers runtime/CLI, `consulta-informacio-edit-no-db.php` i 14/14 comprovacions pures de configuració d'auditoria PASS. Càrrega PHP comprovada també en directori aïllat sense el shim: class existent, i dependència compartida absent o amb mètode absent denegada en WRITER_DEPLOYMENT, sense obrir connexió. Prova sense BD; no és una simulació acreditativa de desament.

## Desplegament i acceptació

Promoció coordinada al directori `htdocs/app/` d'INTRANET DEV (no a PAY, WEB ni `public/`):
- IntranetConsultaInformacioEdit.php
- IntranetStudentAdminWebWriter.php (shim compatible)
- IntranetStudentEditAudit.php
- IntranetPaymentNoteAudit.php
- TransitionalDedicatedWebWriter.php (dependència sense canvi; assegurar la versió canònica)
- ajax/alumnes/consulta.php

Opcional si s'usa el preflight privat per cron: `htdocs/bin/consulta-informacio-dev-preflight.php`. Cap migració, configuració ni secret. Recarregar la fitxa QA. Comprovar els quatre editors pel recorregut normal i, només amb una matrícula fictícia autoritzada, desar un canvi reversible per editor, confirmar persistència després de reconsulta i estat APPLIED del journal, i restaurar-lo mitjançant el mateix circuit. En cas de denegació, la nova resposta tècnica identifica la capa sense necessitar consultar dades sensibles del log. En cas d'incertesa després d'intent, no repetir fins conciliar.

GO per integrar codi i regressions locals. NO GO per marcar desament físic, permisos MySQL i FPM verificats fins desplegar i reproduir els quatre recorreguts. No hi ha accés FTP directe en aquesta execució.
