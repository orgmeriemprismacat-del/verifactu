# CUR-013 · Auditoria després del 503 de DEV

## Evidència de partida

GET /cursos/previ-inici-cursos/avisar-inici-cursos-pendents-tots/ a DEV va retornar HTTP 503 dues vegades, fase RENDER, referències ddddef39b7f11575 i d1292b1141d979ad. Sense línia correlacionada del log PHP, la causa concreta del servidor queda sense identificar. No es va realitzar cap enviament. L’auditoria de codi es fa sobre main 3798d7f0eac1 després de #2788, #2792 i #2794.

## Correccions

- Lectura ConnexioWeb amb SELECT preparats i bind_result, com CUR-012. Elimina la dependència de get_result/mysqlnd, inclou comprovació de fetch fallit, tanca connexions fins i tot en errors d’arrencada. Es manté el cens de cursos P, exclusió de codis amb 0, matrícules INSC CURS 0 i tutors actius aula A. Clau ANY/MES/CURS; registres discrepants o repetits no poden generar avisos. Sense duplicar ni ocultar edicions buides.
- Consulta independent de la reserva. Si private/cur013 no és vàlid, el llistat funciona en lectura. No crear directori en GET, rebutjar symlinks i errors d’accés. No eliminar reserves existents. Una incidència de lectura conserva el shell i mostra la referència, amb HTTP 503 i sense botó d’enviament.
- Etapes de diagnòstic NOTICE_CHANNEL, NOTICE_READ, NOTICE_RENDER, NOTICE_PORTAL i DELIVERY. Logs sense dades personals, SQL ni secrets.
- POST conserva READ, WRITE, CSRF, origen, flags i canal existent. Revalida el destinatari i l’edició després de reservar i abans de SMTP. En QA es permet que l’adreça de l’alumne de prova coincideixi amb la bústia QA configurada, mantenint To/Reply-To QA i sense marques WEB. Fallada de dependència PHPMailer visible al lot. Marcatge natural amb ANY delimitat i política CUR010 compatible amb la versió anterior. No modifica gates SMTP ni configura destinataris nous.
- Shell comú de DEV amb renderNoticePortal i CSP local, estils locals al head i assets versionats. Cens visible per edició, filtres, modal i selecció conservats. Error de transport al navegador atura el lot i indica que cal comprovar la persona afectada, sense repetir automàticament.

## Evidència local

PHP 8.4 WASM: sintaxi dels PHP modificats, cur013-pending-notices-no-db.php (resultats vinculats, edició exacta, duplicat, fetch i connexió fallits), cur013-delivery-no-db.php (terminis, missatges, idempotència, transport QA fictici, reserva i directori). Node --check. Chromium sobre fragment HTML generat, selecció de dos perfils, modal, cerca, POST sintètics, 375/1280 px i interrupció de lot. No és acceptació de MySQL, PHP-FPM, SMTP ni sessió real.

## FTP i acceptació

Pujar conjuntament els fitxers runtime modificats: app/PendingCourseNotices.php, app/PendingCourseDelivery.php, app/Cur010LegacySqlCatalogue.php, app/IntranetDevAccess.php, app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php, public/css/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.css i public/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js. Conservar private/cur013 intacte. Verificar GET, ACL, shell real, contrast del cens WEB, modal i un avís de cada perfil a la bústia QA existent. Si hi ha error, recuperar ref i línia INTRA_SECTION_LOAD amb etapa i mysql_errno. No activar flags ni canviar runtime-secrets. CUR-012 no es modifica.

## Segona revisió de codi i disseny

- Reserva estable per entorn, ANY/MES/CURS, perfil i destinatari, independent de la representació numèrica de mysqli. Detecta els fitxers històrics confirmats o incerts i conserva la clau anterior exacta quan és diferent. Els codis amb zeros a l'esquerra no es normalitzen numèricament. No s'esborren les reserves d'enviaments previs. Un estat incert requereix revisió manual.
- Comprovació de reserva anterior abans de carregar el perfil SMTP. Si falla el perfil després d'un enviament confirmat, no es torna a oferir l'enviament. Si les dades canvien després de reservar i abans de SMTP, es retorna estat stale i s'allibera la reserva d'aquest intent que encara no ha contactat amb el transport. Cap reintent automàtic de resultats incerts.
- Conserva el shell comú, els botons de selecció exclusiva d'alumnes i tutors incorporats a main i el modal. Data mínima a Europe/Madrid; acció principal del modal destacada, tancament secundari, estat de duplicat explícitament QA, assets versionats. No es modifica el cens ni les plantilles acordades.

**Proves locals PHP 8.4 WASM**: lector, servei de reserva i transport, i nou cur013-dispatch-integration-no-db.php amb codi real de dispatch, consultes vinculades, signatura, MailConfig, carregador PHPMailer i reserva en directori descartable. MySQL i PHPMailer són fixtures, no s'envia cap correu. Casos: token/edició invàlids, canal natural bloquejat a DEV, perfil absent, canvi de dades abans de SMTP, alumne i tutor QA amb To/Reply-To únics, Google Workspace i Comvive, no marcatge WEB, reserva anterior amb canvi de tipus, SMTP incert i gate existent. Nova cur013-portal-no-db.php: shell real, perfil i ACL sintètics; Chromium a 375 i 1280 px amb assets locals, menú ocult i desplegable, selecció per perfil, modal i acció principal. Proves de lot sintètic, interrupció i sintaxi JS PASS.

**Desplegament pendent:** pujar conjuntament PendingCourseDelivery.php, PendingCourseNotices.php, IntranetDevAccess.php, la pàgina CUR-013 i els seus CSS/JS locals. Conservar private/cur013 i configuració. Cap flag modificat. Cal verificar amb sessió, base de dades i bústia de proves reals de DEV; no s'acredita acceptació del hosting amb les proves locals.

## Recuperació de les plantilles originals

DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01 actualitza l'abast: avís individual per alumne o tutor i còpia de resguard. Alumne pagat personal → tres opcions; entitat o impagat amb resposta → dues opcions; impagat personal sense resposta → confirmació d'interès; tutor → text original específic. Recuperació d'assumpte i signatura HTML amb data límit seleccionada. El codi consumeix únicament l'indicador de les observacions originals a private/fitxers (vegeu decisió); sense fitxer es manté la semàntica original; és responsabilitat operativa verificar que els fitxers històrics necessaris hagin estat transferits al directori privat, sense exposar-los al DocumentRoot.

Pujar els fitxers runtime: app/PendingCourseNoticeHistory.php (nou), app/IntranetPendingCourseMailComposer.php, app/PendingCourseNotices.php, app/PendingCourseDelivery.php, app/MailConfig.php, app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php, app/IntranetDevAccess.php, public/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js, més els dos fitxers CUR-012 indicats al seu document. No eliminar reserves. Confirmar amb una parella nova d'alumne i tutor a QA, comparar quatre missatges i signatura. No repetir les proves que consten enviades. Acceptació SMTP i desplegament d'aquesta versió pendents; cap flag.

## Revisió independent després de #2834

S'ha revisat la integració a main de la recuperació original compartida CUR-012/CUR-013, les quatre variants generals, l'ús de la signatura canònica i la parella avís/resguard. Es manté DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01, incloent la lectura privada de l'indicador de resposta original. No es creen resguards retrospectius ni es reobren reserves.

La classificació única de la plantilla es reutilitza al modal per mostrar quin avís es tramitarà (tres alternatives, dues alternatives, confirmació d'interès o tutor/a). Les dades de pagament no vàlides ja no permeten seleccionar un alumne, i la classificació es valida sempre al servidor a partir de les dades signades. Es valida la data d'inici completa i es codifica la part local del mailto perquè adreces vàlides amb caràcters reservats no es puguin interpretar com a paràmetres. Correcció de resolució de directori arrel i fixtures del shell que carregaven el compositor dues vegades.

Verificació local PHP 8.4 WASM: lector, variants i signatura, email amb caràcters reservats, pagament/data invàlids, reserves, dispatch amb parelles SMTP fictícies i shell PASS. Node syntax i Chromium (375/1280, modal amb variant i resguard, selecció, lot/aturada sintètica) PASS. Abans d'aquesta versió s'havien confirmat 2/2 avisos SMTP QA (alumne i tutor), recepció física a bústia no acreditada. No s'ha contactat SMTP nou ni activat cap flag. Desplegament FTP i prova real de les plantilles recuperades pendents. A la llista FTP de #2834 afegir les versions més recents dels fitxers comuns indicats; conservar el directori privat i fitxers històrics.
