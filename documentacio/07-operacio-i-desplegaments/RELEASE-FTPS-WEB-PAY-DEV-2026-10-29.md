# Paquet FTPS WEB-DEV / PAY-DEV (29/10/2026)

Només preparació de codi. No habilita pagaments, SMTP, AEAT ni treballadors; no aplica SQL ni transfereix cap fitxer. No suposa que el hosting estigui verificat.

## Baseline i exclusions

S'ha revisat main 6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7, inclosa PR #1404. El manifest base, UC091 i UC053 es componen sense perdre cap dels fitxers declarats. UC090 està fusionada a main com a codi complet (#1295, registre del 28/10), però els seus 166 fitxers nous (26 SQL, 22 API i 118 serveis) queden diferits d'aquest desplegament per l'abast acordat i la QA #1403 pendent; sif/config/release-exclusions.json en fixa la llista exacta. El builder falla si s'afegeix una nova font crítica sense aprovació. Els 13 scripts exclusivament locals i endpoints temporals seleccionats queden fora de la càrrega automàtica. Els scripts privats restants es classifiquen a inventory/private-script-classification.json; els diagnòstics opcionals requereixen selecció manual de l'operador.

## Compilar i verificar NOMÉS en una còpia local completa del repositori

Cal Node 18+ i PHP 8 CLI amb extensions WEB/SIF. No tenim SSH ni s'han d'executar aquestes ordres al servidor:

    node sif/tests/release-runtime-inventory-no-db.cjs
    node scripts/audit-web-pay-sif-migration-catalog.cjs --summary
    node sif/tests/reproducible-ftp-zip-no-db.cjs
    node sif/scripts/build-web-pay-ftp.cjs .codex-temp/web-pay-ftp-20261029
    node sif/scripts/verify-web-pay-ftp.cjs .codex-temp/web-pay-ftp-20261029

Cal execució real exit 0 abans de declarar el paquet generat i íntegre. A la carpeta de sortida s'obtenen WEB-DEV-FTPS.zip, PAY-DEV-FTPS.zip, manifest.json, bundle-integrity.json, inventory/, configuration/, migrations/web/, i guies. L'inventari de rols diferencia els workers privats i les eines opcionals; la seva presència al ZIP no autoritza execució ni cron. Els ZIP són deterministes, amb contingut ordenat, modes estables, timestamp fix i comprovació de bytes; cap certificat ni contrasenya és a les fonts autoritzades. Els SQL WEB són fora dels ZIP i fora dels DocumentRoot. Les migracions SIF continuen a PAY htdocs/database/migrations sense executar-se.

## Destins físics FTPS

- WEB: web-dev/htdocs/ correspon a l'arrel WEB del mateix entorn. És OBLIGATORI consultar el panell Comvive per confirmar el DocumentRoot físic real de web-dev.prisma.cat abans de pujar res; la ubicació exacta encara no està acreditada.
- PAY: pay-dev/htdocs/public/ va a /furanet/sites/pay-dev.prisma.cat/web/htdocs/public/; la resta de pay-dev/htdocs/{src,config,database,scripts,vendor,resources} van a les carpetes germanes dins de htdocs. pay-dev/htdocs/private/checkout-release és el checkout privat de PAY, segons SIF_PAY_WEB_ROOT.
- Mai crear htdocs/sif, htdocs/public/public ni moure htdocs/private dins de public. Transferir .htaccess. Cap original/ ni codi-drive/ es copia; s'exclouen els endpoints temporals de manteniment i preflight.

La carpeta configuration/ conté exemples amb placeholders. No substituir els secrets reals de private/config/runtime-secrets.ini, claus HMAC, certificats Redsys/AEAT, documents, logs o evidències. Realitzar backup dels fitxers actuals abans de qualsevol sobreescriptura i mantenir els permisos del hosting.

## Variables, connexions i permisos

- PHP WEB: SIF_ENV=development, WEB_DB_HOST, WEB_DB_PORT, WEB_DB_NAME=web_dev, WEB_DB_USER, WEB_DB_PASSWORD; exclusivament BD DEV.
- PHP PAY: SIF_ENV=development, SIF_DB_* apuntant a sif_dev, SIF_LEGACY_DB_* apuntant a web_dev, i WEB_DB_* on el runtime privat ho consumeix. L'INI només carrega automàticament SIF_*. No copiar credencials de producció ni inferir SIF_DB_PASSWORD a partir de WEB_DB_PASSWORD.
- PAY: SIF_PAY_WEB_ROOT absolut dins de htdocs/private/checkout-release; documents PDF/QR, secrets, certificat AEAT TEST, logs i evidències sota htdocs/private. Comprovar les extensions PHP i les biblioteques DOMPDF/QR/PHPMailer, el PHP handler, Apache rewrite, TLS i AllowOverride.
- PHP ha de llegir el codi, però només escriure als directoris privats de custòdia, logs i evidències autoritzats. Les rutes de configuració/SQL no han de respondre per HTTP.

## Planificació, preflight i acceptació diferida

Els workers scripts/process-redsys-callback-queue.php, scripts/run-document-worker.php, scripts/run-aeat-worker.php, scripts/run-payment-notifications.php i les recuperacions de projecció són processos privats. No crear cap endpoint HTTP per executar-los. Amb FTPS sense SSH, el seu cron/planificador depèn del panell Comvive o suport tècnic i encara no està configurat ni verificat.

Abans d'una activació posterior: inspeccionar via panell i phpMyAdmin amb SELECT ONLY els noms de BD DATABASE(), CURRENT_USER(), grants, taules, ledger SIF i hashes reals comparant amb inventory/migrations.json, inventory/web-migrations.json i l'inventari UC090 exclòs. Verificar físicament DocumentRoot, variables efectives, permisos, callback HMAC, URLs Redsys TEST, documents privats i rutes de retorn; qualsevol preflight HTTP temporal ha de tenir token i retirada posterior. El circuit CURS/PACK/GRUP íntegre/fraccionat i descomptes requereix encara prova sintètica posterior, confirmació worker/factura/hash/PDF/QR/cua AEAT TEST i projecció WEB. Tests locals no són evidència d'E2E real.

## Recuperació si FTPS queda parcial

Fer còpia i hashes de l'estat previ, inclosos .htaccess i configuració efectiva, abans de la transferència. En fallada, mantenir Redsys/AEAT/workers inactius, comparar fitxers transferits amb bundle-integrity.json i restaurar tot el conjunt coherent de codi per FTPS, sense tocar els documents, secrets ni bases de dades. DDL MySQL no és generalment reversible per rollback: la recuperació de dades/esquema necessita pla i backup independents.

DOCUMENTAT/IMPLEMENTAT en branca no significa PROVAT a repositori complet, GENERAT, TRANSFERIT, ACTIVAT, MIGRAT ni ACCEPTAT.

## Excepció WEB antiga de GRUP (guard preservat)

La revisió 29/10 observa que `web/pagina_descompte_grup.php` ja existeix i és al manifest després d'UC118/UC091, mentre que el control de 12/10 encara exigia falsament que no existís. L'accés HTTP **directe** a aquesta pàgina continua protegit per `THE_REQUEST` i 404; la ruta amigable `/descompte-curs-grup` fa una reescriptura interna independent. Les cinc destinacions de la llista històrica segueixen **PENDING** quant al circuit transaccional. Aquest ajust de control no habilita ni valida descomptes/inscripcions GRUP: l'antic JS fa crides AJAX a mòduls no inclosos al manifest i requereix revisió abans d'activació. Revalidar amb proves Apache i navegador, sense habilitar flags ni pagaments.

**Contenció del frontend GRUP legacy:** `pagina_descompte_grup.php` i `js1619773569/mostrarDescompteGrup.min.js` no s'empaqueten a WEB-DEV: aquest JS reclama quatre AJAX no aprovats, amb dades personals per GET i `unserialize` de sessió en un dels consumidors. Per evitar un frontend trencat o un flux paral·lel, `web/.htaccess` retorna 404 a `web-dev.prisma.cat` per `/descompte-curs-grup` i els seus slugs, **sense interceptar** `/descompte-curs-grup/confirmacio`, que continua redirigint a PAY. La inscripció i pagament canònics de GRUP conserven les seves altres rutes i controls. La qualificació del circuit legacy resta pendent, no se n'activa cap flag.
