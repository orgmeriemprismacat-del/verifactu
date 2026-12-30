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

## Recuperació de les plantilles originals

DEC-CUR012-CUR013-CORREUS-ORIGINALS-2026-12-30-01 actualitza l'abast: avís individual per alumne o tutor i còpia de resguard. Alumne pagat personal → tres opcions; entitat o impagat amb resposta → dues opcions; impagat personal sense resposta → confirmació d'interès; tutor → text original específic. Recuperació d'assumpte i signatura HTML amb data límit seleccionada. El codi consumeix únicament l'indicador de les observacions originals a private/fitxers (vegeu decisió); sense fitxer es manté la semàntica original; és responsabilitat operativa verificar que els fitxers històrics necessaris hagin estat transferits al directori privat, sense exposar-los al DocumentRoot.

Pujar els fitxers runtime: app/PendingCourseNoticeHistory.php (nou), app/IntranetPendingCourseMailComposer.php, app/PendingCourseNotices.php, app/PendingCourseDelivery.php, app/MailConfig.php, app/pages/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.php, app/IntranetDevAccess.php, public/js/cursos-previ-inici-cursos-avisar-inici-cursos-pendents-tots.js, més els dos fitxers CUR-012 indicats al seu document. No eliminar reserves. Confirmar amb una parella nova d'alumne i tutor a QA, comparar quatre missatges i signatura. No repetir les proves que consten enviades. Acceptació SMTP i desplegament d'aquesta versió pendents; cap flag.
