# CUR-012 · Avís de cursos pendents

Candidata del 29/12/2026. Recuperació de la consulta individual original a partir de #1957 (733dabc2) sobre main 5cc86852. CUR-013, els avisos generals i els tutors mantenen el circuit anterior.

## Accés i dades

A DEV, obrir `/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/` amb READ sobre aquesta mateixa ruta. Es conserven el gateway, el menú i la sessió actuals. La consulta habitual de main continua disponible sense activar cap flag. El llistat requereix POST amb CSRF i una edició concreta. Fa servir ConnexioWeb i només consulta edicions P amb matrícules INSC CURS=0. Es conserva l’exclusió original dels codis amb 0. Els imports provenen d’A_PAGAR i PAGAMENT. L’indicador individual és correu_pendent_inici.

## Operacions condicionades

- INTRA_PENDING_NOTICE_PREVIEW_ENABLED controla els esborranys i el detall de pagament. La selecció admet fins a 30 alumnes. Les dates d’obertura passades i els avisos ja enviats bloquegen l’esborrany.
- L’edició d’observacions requereix també WRITE i INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED amb connexió específica a web_dev. Es valida la versió i l’edició dins la transacció.
- Registrar a la cua requereix també ROLS_ENVIAR_MSG i INTRA_PENDING_NOTICE_QUEUE_ENABLED amb connexió específica a intra_dev i esquema verificat. Només s’accepta la darrera selecció previsualitzada durant 15 minuts. Cada esborrany es torna a calcular. Si ha canviat, queda fora de la cua. Els pagaments pendents queden retinguts per enllaç i els casos especials per revisió.
- La cua no invoca SMTP. La prova manual de DEV és independent i no consumeix la cua. La migració de la cua és opcional per al desplegament de consulta i no s’ha executat. No aplicar #1957 damunt aquesta adaptació.

## Validació pendent en hosting

Comprovar READ i denegació amb dues sessions, dues edicions del mateix codi, matrícula ja avisada, pagament parcial, entitat, IDPAG compartit i absència d’enviaments. Validar separadament la concurrència de les observacions, la caducitat, la relectura i la idempotència de cua abans d’autoritzar l’ús de les escriptures. Els diagnòstics SQL són de lectura. El navegador local utilitza dades sintètiques.

Proves locals amb els vuit fitxers PHP intra-pending de la proposta i `node intranet/tests/cur012-workspace.cjs` amb Playwright. La variable CHROMIUM permet indicar el binari.

## Prova manual de correu a DEV · 30/12/2026

La responsable demana provar CUR-012 i CUR-013 amb tutors en mode transitori sense activar flags. Es conserva DEC-CUR013-AVISOS-2026-12-30-01. No s’importa el worker de #1957 ni s’utilitza el correu natural en DEV.

Per a les dues pantalles cal el canal existent de MailConfig amb SIF_NOTIFICATION_SMTP_ENABLED ja habilitat i SIF_DEV_SMTP_TEST_RECIPIENT vàlid, el perfil únic autentificacioSecretaria de web_dev i PHPMailer privat. Si el canal està tancat, comprovar el missatge de la pantalla. Aquesta versió no modifica cap valor. Conservar private/cur012 i private/cur013 fora del directori públic entre desplegaments i compartits entre processos. PHP necessita poder crear-hi reserves exclusives. Un fitxer buit obliga a revisar l’acceptació SMTP abans de qualsevol reintent.

- CUR-012 requereix PREVIEW existent, lectura, edició i ROLS_ENVIAR_MSG. Previsualitzar, triar «Envia a la bústia de proves» i confirmar. Cada matrícula genera l’avís i el resguard de Secretaria, tots dos a QA, amb reserves independents. Una modificació de les dades o una nova selecció previsualitzada invalida el lot anterior. No es creen enllaços ni s’alliberen retencions de pagament. La prova no requereix la migració de la cua i no actualitza correu_pendent_inici.
- CUR-013 conserva el POST de la pàgina amb lectura, edició, sessió i CSRF. Seleccionar una edició, una data i hora futures, un alumne i un tutor. Revisar els destinataris i confirmar. Comprovar els dos correus a QA. Els AJAX antics de Tots continuen tancats. Tampoc es modifica correu_pendent_inici_gen en QA.
- Validar al hosting els permisos, el compte i el transport. Repetir la selecció per confirmar que no es dupliquen les trameses. Si hi ha un resultat incert no eliminar reserves. Cap prova local acredita lliurament a la bústia real.

## Recuperació de correus originals (30/12/2026)

DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01: assumpte i HTML original, destacats, data d'obertura, signatura de l'operadora (MailSMTPComvive::signatura) i resguard de Secretaria. En QA cada correu té prefix identificable i tant To/Reply-To QA; es mantenen les reserves anteriors i les anotacions DEV de pagament sense enllaços. La previsualització continua textual i incorpora la signatura. La cua no s'activa ni s'envia en natural. Pujar conjuntament app/IntranetPendingCourseMailComposer.php, app/PendingNoticeQa.php i app/ajax/avisos-cursos-pendents-esborrany.php amb la resta del canvi CUR-013. Conservar private/cur012. Prova real pendent després de pujar aquesta versió.

## Contrast de paritat visual i funcional

[Auditoria 30/12](cur012-cur013-auditoria-paritat-2026-12-30.md): GET, llistat i previsualització amb signatura verificats a DEV. Import WEB i estat persistent de prova restaurats a codi, sense fer marques reals de correu. El registre de resposta específica i el correu «Resposta enregistrada» original no es recuperen amb l'escriptor d'OBSERVACIONS actual; PENDENT DE DECISIÓ. Nova versió pendent de FTP i SMTP real.

## Recuperació de l'enregistrament de resposta (30/12/2026)

[Decisió i dossier d'implementació/FTP](cur012-respostes-2026-12-30.md): aprovada l'alta/edició de la resposta independent de WEB OBSERVACIONS i l'acusament més resguard QA. CUR013 consumeix l'indicador resultant sense mostrar text; diagnòstic d'històric preservat. Proves locals PASS; DEV verificat amb asset 20261230d (versió anterior), nova FTP/SMTP encara NV. Cap flag ni SMTP real executat en aquesta revisió.
