# Comprovació privada de connexions PROD — 31/12/2026

**Sol·licitud de Meriem:** comprovar WEB, PAY/SIF i INTRANET a producció, corregir pendents i integrar a main, sense activar cap flag ni executar migracions. Continuació de DEC-DB-RUNTIME-COMERCIAL-2026-12-31-01. No autoritza el tall, pagaments, DDL, SMTP ni AEAT.

## Evidència externa

HEAD HTTPS 200 i TLS verificat per a `www.prisma.cat/`, `pay.prisma.cat/` i `intranet.prisma.cat/`. GET dels tres inicis: WEB títol Associació PrisMa, INTRANET títol Intranet i formulari de login, PAY resposta HTML curta; cap marcador de fatal PHP, SQLSTATE ni error de connexió visible. Això acredita superfícies HTTP, **no** autenticació ni MySQL, ni el desplegament dels fitxers nous. No s'ha enviat cap formulari, petició de pagament o consulta acadèmica personal. L'accés FTP/MySQL/CLI al hosting no està disponible des d'aquesta sessió.

## Correccions

- WEB PROD selecciona una font completa de credencials, sense barrejar INI/SAPI/procés; rebutja conflictes, contrasenya buida, connexió persistent i port incorrecte. Quan el runtime privat només conté altres claus, les credencials externes completes continuen admeses. Flags i precedència aliena a BD intactes; DEV i PRE conservats.
- PAY: mirall canònic de WebDatabaseConfig i WebRuntimeSecrets, inclòs guard i perfil dedicat; manifest actualitzat. El port opcional del grup SIF_PAY_WEB_DB no s'hereta d'un grup incompatible: assumeix 3306 si no consta, i rebutja conflicte. Manté la separació del lector SIF.
- SIF: les tres connexions principals PROD contrasten la BD configurada amb el DSN del runtime i amb SELECT DATABASE() real fins i tot si el fence opcional està OFF. No modifica flags ni grants. No es canvien connectors o fitxers d'identitat INTRANET: el digest `96d539a9b60c0d01918ebb52748a70061b4ce9842532aa94e659a7b129968454` continua coincidint amb la font canònica de main; no substitueix ni aprova el pin privat.

## FTP i cron Comvive

1. Transferir els canvis de codi de la PR sobre els destins canònics. A WEB: `htdocs/app/inc/WebRuntimeSecrets.php` i `htdocs/app/inc/WebDatabaseConfig.php`. A PAY: `htdocs/src/Database/ConnectionFactory.php`, `htdocs/src/Http/PayCheckoutWebDatabaseEnvironment.php`; al directori privat configurat per `SIF_PAY_WEB_ROOT`, les dues còpies `inc/WebRuntimeSecrets.php` i `inc/WebDatabaseConfig.php`, i el seu `release-manifest.json`. Conservar la resta de la release i les dependències de #3015; no copiar la plantilla de runtime damunt el runtime privat.
2. Penjar **el mateix fitxer per a cada host**, en `htdocs/scripts/comvive-production-db-connections.php`, des de `web/scripts/`, `sif/scripts/` i `intranet/scripts/` respectivament. Només accessible per CLI: una única execució com cron PHP de Comvive, sense paràmetres. No publicar a `public/` ni crear endpoint HTTP. No cal afegir cap clau ni flag.
3. Recuperar de cadascun dels tres hosts el resultat `htdocs/private/logs/production-db-connections-last.json` (o stdout del cron si no es pot desar). Identificar WEB, PAY i INTRANET per `portal`. El fitxer és redactat: no conté DSN, host DB, usuari, contrasenya, dades personals ni registres fiscals. Només comprova connexions/taules, no permís efectiu d'escriure.

El diagnòstic rebutja un entorn diferent de production. Per cada connexió, SELECT DATABASE() ha de coincidir exactament amb el runtime, transacció READ ONLY, SELECT 1 de taules clau amb LIMIT 0, cap moviment econòmic. `server_schema_sha256` compara la identitat física del servidor/esquema sense publicar UUID. Els tres informes han de concordar en els fingerprints dels mateixos esquemes quan estiguin disponibles. Separar `connection_verified` dels resultats de taules; una taula absent o no llegible és NO_GO de cobertura, no prova que la connexió falli. Si la porta d'identitat INTRANET està OFF, `IDENTITY_GATE_OFF` és el resultat correcte i no s'ha d'activar per provar. Si el digest no coincideix, revisar bytes; mai recalcular/aprovar automàticament.

## Estat

13 suites PHP offline PASS (incloses 2 noves; proves amb valors sintètics i PDO de prova, cap MySQL real), lint PHP WASM i paritat de mirall/manifest PASS. Validació real de MySQL, permisos, correspondència del runtime HTTP/FPM amb el CLI i desplegament pendents dels tres informes. No hi ha canvis funcionals de pantalla, ACL ni inventari d'apartats. Cap flag, migració o pagament executat.
