# Consolidació UC-019/020 — fonts #637 i #759

Base main: 8ae0d37b91182f517fda5097142a591748f58172. Fonts: #637 fb4f63a33bf366e28db1dfd66dce0200f130d930; #759 5bbfa5741f76382f23d8c2a8f38219292aeb46b6.

DRAFT / NO-GO. 12 paths font coberts: 9 blobs exactes de #759 i 3 adaptacions de #637. Endpoint i JS promoguts individualment a intranet/; cap canvi a codi-drive/ ni original/. La pàgina legacy és només referència de contracte CSRF, no una pàgina canònica activada.

El memo vincula actor autenticat, requestId, inscripció i decisió. Es consulta SIF abans del tipus legacy i del replay: una denegació reclassificada a tipus 0/1 encara exigeix COMMITTED. Es rebutgen memos antics, canvi d'actor/payload i decisions pendents. L'inspector SELECT-only compartit de #759 conserva els guards de REQUESTED/markCommitted i l'índex únic generated canònic.

La ruta canònica retorna incondicionalment 503 JSON abans de sessió, includes o dependències. No hi ha flag d'activació. El cos legacy posterior continua inaccessible: dependències de la nova intranet, actor/rol/CSRF, escriptures legacy, SMTP i integració real s'han de reconciliar abans de qualsevol cutover. El JS usa /ajax/ al mateix origen i no es connecta a cap menú nou.

PROVAT localment: PHP 8.3.6, 36 comprovacions (17 memo, 14 política serialització, 5 frontera canònica/contracte), 17 lint PHP i sintaxi JS. 24 blobs font/base/main i 6 dependències descarregats exactament. La prova 503 és una inclusió CLI aïllada; no és HTTP/E2E. MySQL 8, carrera superposada, esquema físic/preflight, finestra DDL amb escriptors aturats, navegador i SMTP: NO EXECUTATS. La migració es preserva exacta, no aplicada. Cap desplegament ni canvi fiscal.

#708 continua OPEN: deltes terms/snapshot de #143 i fullstack/cutover no absorbits. Tancar fonts només després de verificar blobs, ascendència i heads; preservar branques. Autorització administrativa DEC-PR-HYGIENE-2026-10-12-01; consolidació no implica merge a main ni producció.
