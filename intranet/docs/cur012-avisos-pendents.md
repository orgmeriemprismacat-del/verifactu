# CUR-012 · Avís de cursos pendents

Candidata del 29/12/2026. Recuperació de la consulta individual original a partir de #1957 (733dabc2) sobre main 5cc86852. CUR-013, els avisos generals i els tutors mantenen el circuit anterior.

## Accés i dades

A DEV, obrir `/cursos/previ-inici-cursos/avisar-inici-cursos-pendents/` amb READ sobre aquesta mateixa ruta. Es conserven el gateway, el menú i la sessió actuals. La consulta habitual de main continua disponible sense activar cap flag. El llistat requereix POST amb CSRF i una edició concreta. Fa servir ConnexioWeb i només consulta edicions P amb matrícules INSC CURS=0. Es conserva l’exclusió original dels codis amb 0. Els imports provenen d’A_PAGAR i PAGAMENT. L’indicador individual és correu_pendent_inici.

## Operacions condicionades

- INTRA_PENDING_NOTICE_PREVIEW_ENABLED controla els esborranys i el detall de pagament. La selecció admet fins a 30 alumnes. Les dates d’obertura passades i els avisos ja enviats bloquegen l’esborrany.
- L’edició d’observacions requereix també WRITE i INTRA_PENDING_NOTICE_OBSERVATIONS_WRITE_ENABLED amb connexió específica a web_dev. Es valida la versió i l’edició dins la transacció.
- Registrar a la cua requereix també ROLS_ENVIAR_MSG i INTRA_PENDING_NOTICE_QUEUE_ENABLED amb connexió específica a intra_dev i esquema verificat. Només s’accepta la darrera selecció previsualitzada durant 15 minuts. Cada esborrany es torna a calcular. Si ha canviat, queda fora de la cua. Els pagaments pendents queden retinguts per enllaç i els casos especials per revisió.
- No hi ha transport SMTP, cron ni actualització d’avís enviat en aquesta proposta. La migració de la cua és opcional per al desplegament de consulta i no s’ha executat. No aplicar #1957 damunt aquesta adaptació.

## Validació pendent en hosting

Comprovar READ i denegació amb dues sessions, dues edicions del mateix codi, matrícula ja avisada, pagament parcial, entitat, IDPAG compartit i absència d’enviaments. Validar separadament la concurrència de les observacions, la caducitat, la relectura i la idempotència de cua abans d’autoritzar l’ús de les escriptures. Els diagnòstics SQL són de lectura. El navegador local utilitza dades sintètiques.

Proves locals amb els vuit fitxers PHP intra-pending de la proposta i `node intranet/tests/cur012-workspace.cjs` amb Playwright. La variable CHROMIUM permet indicar el binari.

## Recuperació de correus originals (30/12/2026)

DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01: assumpte i HTML original, destacats, data d'obertura, signatura de l'operadora (MailSMTPComvive::signatura) i resguard de Secretaria. En QA cada correu té prefix identificable i tant To/Reply-To QA; es mantenen les reserves anteriors i les anotacions DEV de pagament sense enllaços. La previsualització continua textual i incorpora la signatura. La cua no s'activa ni s'envia en natural. Pujar conjuntament app/IntranetPendingCourseMailComposer.php, app/PendingNoticeQa.php i app/ajax/avisos-cursos-pendents-esborrany.php amb la resta del canvi CUR-013. Conservar private/cur012. Prova real pendent després de pujar aquesta versió.
