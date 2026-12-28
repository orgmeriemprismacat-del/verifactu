# UC071 · Jornada d’origen pendent d’alta · 28/12/2026

Abast: Consulta alumne → Canvi de curs (AL-010, AL-011), en continuïtat amb Canvi-de-curs-v9 i les correccions de main del 28/12. No és una nova regla fiscal ni una ampliació dels permisos. El circuit manté el shell comú, la maquetació V9, les ACL/CSRF, els propietaris i els flags existents. No es modifica l'original ni altres apartats.

## Implementat

- WEB identifica la jornada d'origen per matrícula/DNI i any/mes/codi exactes; empremta de títol, dates, hores i referència del preu. Una edició ambigua, la coexistència amb un curs en l'execució o una empremta canviada no autoritzen un canvi. Es requereixen taules de catàleg InnoDB per bloquejar la identitat.
- La previsualització conserva el context original, càlcul, efectes, correus i els controls de V9. Es distingeix la jornada pendent d'alta de la que té accés acadèmic incert.
- La nova branca de confirmació és únicament per matrícula individual (IDPAG únic, no regal), estat 0, PERENNE=0, GENERAT=0, sense certificat ni baixa, preu automàtic i despeses/ajust iguals a zero. Jornada activa, amb accés no verificat o condicions incompatibles: només pressupost. La confirmació registra intenció, no acredita cap efecte.
- Es reutilitza l'evidència econòmica del mateix propietari: impagada amb absència acreditada de documents i cobrament, PAY obert i devolucions contrastades; pagada amb atribució SIF MATCH i evidència completa. La sol·licitud fixa l'empremta d'origen separadament de la del destí, amb el hash original del comandament.
- Els preparadors WEB i les fases SIF de preparació/traspàs tornen a contrastar l'edició i els invariants acadèmics sota els bloqueigs existents. La represa d'un origen tancat només admet la feina UC071 corresponent amb pla Moodle buit i estat de tancament verificat. No s'obre cap via de cancel·lació general, no es fabriquen autoritzacions ni s'alteren titularitat, devolucions FAC044/V5 o IDPAG.
- Es manté el contracte de digest i missatges originals amb Template.php: per l'origen pendent d'alta no correspon avís a tutoria. Es recalcula el SHA del paquet privat de 17 fitxers. Cap correu enviat.
- Els circuits normals de curs no incorporen la nova empremta al hash si no és una jornada. Es versiona exclusivament el JS de Canvi de curs a la pàgina compartida per evitar la memòria cau.

## Evidència de proves i límits

- PASS local: `node --check intranet/public/js/alumnes-canvi-curs.js`.
- PASS local: `node intranet/tests/course-change-v9-read-review.cjs`, incloses les matrius origen/destí jornada amb imports 0 i pagat, identitats separades, doble clic i denegació quan manca evidència. Són proves de controlador amb fixtures, no consultes o escriptures en DEV.
- PASS local: `node intranet/tests/course-change-v9-partition.cjs` (imports, despeses, excedents, abast fiscal i reserves).
- PASS local: `node sif/tests/course-change-notice-release-no-db.cjs` (17 fitxers canònics, no sobreescriptura).
- Afegides regressions PHP a `intranet/tests/course-change-command-no-db.php`; NO EXECUTADES (PHP no disponible en l'entorn de treball).
- NO VERIFICAT DEV: compatibilitat de schema/engines i bloqueigs; proveïdors privats unpaidFence/unpaidGuard i API PAY/SIF; signatura, moviment econòmic i represa real; resultats Moodle, correus i lectura de PDFs; recorregut visual en navegador amb dades reals. L'absència d'aquests proveïdors o d'evidència manté la barrera, no una simulació.
- La jornada amb despeses, ajust manual, factura prèvia impagada o accessos actius/ambigus no queda implementada per execució en aquesta iteració; requereix contrast amb el propietari original i proves de DEV.
- Sense desplegament, migracions, flags ni efectes econòmics reals. No donar AL-010/AL-011 per completats únicament per la fusió.
