# WEB-DEV — Recuperació de /perfils-professionals (02/11/2026)

**Estat:** implementació candidata a branca dependent de #1445; NO desplegada ni activada.
**Origen:** error comunicat \`WEB_PROFILES_NOT_READY\` a https://web-dev.prisma.cat/perfils-professionals.

## Diagnòstic
- \`web/public/.htaccess\` resol correctament a \`pagina_perfils.php\`.
- \`PublicProfilesReadOnlyPage::render()\` denega amb HTTP 503 **abans de la consulta** si falla el conjunt \`SIF_ENV=development\`, \`HTTP_HOST=web-dev.prisma.cat\`, \`WEB_PROFILES_READ_ONLY_ENABLED=1\`.
- El valor real del flag al servidor no s'ha pogut llegir. L'error no acredita que la base de dades estigui buida.
- La pàgina històrica recuperava: \`pagina/contingut\` (CMS), \`perfils/perfils_list/informacio/curs\`, \`faq\` tipus 3, historial d'edicions, data de modificació i imatges.
- La candidat de \`main\` representava només un llistat; la PR #1445 afegeix estats **ACREDITAT** i **PENDENT** explícits i l'encaix d'edició. No convertir acreditacions anteriors en acreditacions actuals.

## Dependències i abast de la candidata
1. \`web/app/inc/PublicProfilesReadOnlyPage.php\`: integra el lector CMS original després de la porta DEV; la consulta d'acreditats i pendents de la PR base es manté. \`HEAD\` i errors continuen controlats.
2. \`web/app/inc/PublicProfilesOriginalLayout.php\`: lectura amb consultes preparades només \`SELECT\`, sanitització de l'HTML editorial, composició als IDs originals (\`perfils\`, \`accord\`, \`cursos-perfil-anteriors\`, \`modificacio\`), targetes de perfils, FAQs d'acordió, dades històriques i imatges del mateix host WEB.
3. \`web/public/css1619773569/perfils.min.css\`: restauració exacta dels estils originals sense canvis.
4. \`PublicPrismaShell\`: continua sent l'únic responsable de la capçalera pública i el peu; s'eviten capçaleres diferents i scripts WWW.
5. \`web/tests/public_profiles_original_layout_test.php\`: fixture pur del CMS i contingut.
6. \`web/database/diagnostics/web_dev_profiles_readonly_preflight_2026_11_02.sql\`: SELECT de verificació a phpMyAdmin.

## Condicions d'acceptació / NO-GO
- Verificar que el registre actiu \`/perfils-professionals\` és **únic**, que \`contingut.CONTINGUT\` conté el disseny correcte, que els perfils, les edicions, \`perfils_list\` i els pendents migrats es corresponen amb la font autoritativa \`gestio\`; no fer UPDATE/INSERT automàtics.
- Provar \`php -l\` dels PHP modificats i el nou lector; \`php web/tests/public_profiles_page_test.php\` (PR base), \`php web/tests/public_profiles_original_layout_test.php\`, \`node web/tests/public_profiles_gate_test.cjs\` i proves de la capçalera comuna. Els tests i el preflight MySQL **NO consten executats a WEB-DEV**.
- Comprovar el CSS públic, les imatges \`/img/\` i \`/img_cursos/\` per HTTP 200; no substituir recursos per imatges inventades ni fer peticions a WWW.
- Comparar la maqueta visual amb \`original/web/pagina_perfils.php\`, l'accordion històric i les targetes originals. La nova vista de lectura **no incorpora encara el tastet/modal original ni tots els detalls de \`CursActual\`**; això impedeix declarar paritat funcional total.
- Els enllaços de la secció històrica van a \`/perfils-professionals/{slug}\`, servits per un controlador separat que també requereix validació. No assegurar que funcionen sense provar-lo.
- La branca es basa a **#1445 draft**. Primer cal estabilitzar les dependències, executar tests i revisar els deltas. No fusionar automàticament a \`main\` ni copiar el checkout sencer.
- No tocar PAY, Redsys, AEAT, SMTP, inscripcions, factures, \`SIF\`, flags ni secrets.

## Pujada FTP acotada (només un cop validada i integrada)
Destins amb DocumentRoot WEB = \`htdocs/public/\`:
- \`web/app/inc/PublicProfilesReadOnlyPage.php\` → \`htdocs/app/inc/PublicProfilesReadOnlyPage.php\`.
- \`web/app/inc/PublicProfilesOriginalLayout.php\` → \`htdocs/app/inc/PublicProfilesOriginalLayout.php\`.
- \`web/public/css1619773569/perfils.min.css\` → \`htdocs/public/css1619773569/perfils.min.css\`.
- Confirmar preexistència i versions compatibles de \`htdocs/app/inc/PublicPrismaShell.php\`, \`PublicGenericContentPage.php\` i fitxers associats de shell.

Fer còpia prèvia; mantenir el flag de perfils desactivat fins validar dades/esquema i fitxers. Després habilitar **només** \`WEB_PROFILES_READ_ONLY_ENABLED=1\` al procés PHP WEB-DEV amb \`SIF_ENV=development\`; GET /perfils-professionals, verificar HTTP 200 + HTML + capçalera; provar \`HEAD\` i GET amb uri invàlida. En qualsevol error 503, revisar logs sense dades personals, tornar a flag 0 i fer rollback de fitxers.

## Evidència
- S'ha inspeccionat codi de GitHub de \`main\`, original, i la branca #1445.
- \`php -l\` del nou lector en PHP 8.4 local: PASS.
- No hi ha proves PHP del projecte, MySQL8, navegador, FTP o funcionalitat de web-dev executades.
