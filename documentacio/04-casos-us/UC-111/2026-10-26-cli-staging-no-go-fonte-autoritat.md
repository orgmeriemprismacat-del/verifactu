# UC-111 A111-01 — entrada CLI de staging, sense cutover (26/10/2026)

**Estat:** implementació additiva preparatòria EN PR #1109, funcionalitat WEB→PAY bloquejada expressament (**NO-GO**). No hi ha merge, migració, SQL d'entorn, FTP, cron, SMTP, flags ni desplegament.

## Referències revisades

- `AGENTS.md`, `web/README.md`, `documentacio/04-casos-us/UC-111/README.md`, registre canònic i `DEC-USOC-JASOM-SALDOS-2026-10-15-01`.
- #1109 propietària d'alta/outbox/worker WEB. #1018 propietària del client HMAC `web/inc/SifNoviceEnrollmentStageClient.php` i de les APIs PAY. No copiar-ne els fitxers a #1109.
- [#1173](https://github.com/orgmeriemprismacat-del/verifactu/issues/1173): OPEN, `PENDENT DE DECISIÓ` — font de `canonical_party_key` i `trusted_price_snapshot` fiscal immutable de JASOM. Cap font alternativa aprovada.
- Aquests elements només estan en branca i no són prova de disponibilitat al hosting.

## Codi propi d'aquest increment

`web/scripts/process-uc111-jasom-stage.php` és una única entrada CLI explícita:

1. Rebutja HTTP, arguments desconeguts/repetits i límits fora d'1–20.
2. Exigeix `--execute`, `SIF_ENV=development|test`, `UC111_STAGE_OUTBOX_DISPATCH_ENABLED=1` i `SIF_NOVICE_ENROLLMENT_STAGE_ENABLED=1`. Cap flag es modifica en aquesta PR.
3. Abans de llegir configuració o obrir MySQL exigeix **dos fitxers canònics revisats i instal·lats**: `web/inc/Uc111JasomApprovedSourceFactory.php` (pendent de #1173) i `web/inc/SifNoviceEnrollmentStageClient.php` (pendent de #1018). Si falta qualsevol dels dos, exit 3 amb codi estable i sense efectes.
4. Obre una connexió mysqli WEB dedicada, no persistent i del mateix entorn. Comprova `DATABASE()`, `@@session.autocommit`, `utf8mb4`, i reusa el `Uc111JasomStageBatchProcessor` existent. El coordinador comprova la mateixa sessió amb el guard MySQL 8 abans de font/claim/PAY i ACK.
5. La factory aprovada ha d'exposar `Uc111JasomApprovedSourceFactory::create(mysqli $db): Uc111JasomStageTrustedContextSource`; la implementació i DDL de la font **no s'han inventat ni afegit**. El client de #1018 ha de confirmar HMAC/HTTPS i origen PAY per entorn.
6. Mai fa retry HTTP automàtic; el coordinador conserva `REVIEW_REQUIRED` o `PROCESSING` en resultats incerts. No logueja dades personals, credencials ni payload fiscal. Tanca mysqli en acabar; retorna només recomptes, amb exit diferent per selecció no confirmada.

`web/tests/uc111_jasom_stage_cli_offline.php` incorpora **20 fixtures preparades**, cobrint flags/env OFF, dependències absents abans de BD, límits, arguments duplicats i denegació PROD/PRE. La prova executa el script real amb `PHP_BINARY -n` i ambient sintètic, sense xarxa ni MySQL.

## Evidències i no-go

**Revisió estàtica:** comprovar guard inicial, ordre dels fitxers/connexió, parser de límit i absència de `GET_LOCK`, POST PAY prematur, correus i secrets en sortida.

**PHP runner complet d'aquest nou HEAD:** **NO EXECUTAT**, igual que els tests complets previs de #1109. No extrapolar 41 PASS anteriors del guard de sessió a la CLI. GitHub Actions encara no és una font fiable de PASS quan els seus jobs fallen sense passos acreditats.

**Proves d'entorn expressament posteriors:** MySQL 8 amb Performance Schema i dues connexions; format real de font personal immutable; snapshot fiscal congelat verificat; client HMAC de #1018; drets/credencials; race post-claim, timeout i ACK; DEV/PRE/E2E; disposició dels errors d'outbox.

**PENDENT DE CODI I DECISIÓ (#1173):** aprovar una font de persona estable i fiscalitat congelada abans d'afegir-ne la factory. No derivar-ho de DNI, `WEB.USUARI`, Moodle, correu, POST o tarifa viva. Quan es resolgui cal registrar la decisió al registre canònic, revisar la factory, QA i després un cutover separat expressament autoritzat.

La branca pot contenir el worker com a **preparació compilable i apagada**; no es pot declarar la implementació funcional completada mentre la font no existeixi. `SUPERADA PARCIALMENT` només la descripció anterior «no hi ha cap entrada CLI»; ara existeix aquesta entrada inerta, sense canviar l'estat de #1173.


## Evidència executada amb el mateix blob Git — 26/10/2026

S'ha materialitzat exclusivament la còpia local dels **dos fitxers nous** al PHP 8.4.24 del contenidor d'auditoria, sense credencials ni bases de dades:
- `web/scripts/process-uc111-jasom-stage.php`: blob Git `a29f5dd6f8079e1a7aaf120a59ae7377764f11fb`, **PHP -l PASS**.
- `web/tests/uc111_jasom_stage_cli_offline.php`: blob Git `fd684ce55a860bb19569324b21c0d5ed989bba13`, **PHP -l PASS**.
- `php -n web/tests/uc111_jasom_stage_cli_offline.php`: **20 PASS / 0 FAIL**. S'han comparat els SHA-1 Git blob de tots dos originals locals amb GitHub i són iguals.

Els casos cobreixen només la frontera **abans de dependències/connexió**, amb fitxers #1173/#1018 absents: arguments invalidats, entorn PROD/PRE prohibit, flags OFF, DEV/TEST amb flags però dependències absents. No s'ha executat cap constructor mysqli, HMAC, SQL, PAY, alta ni SMTP. **NO EXECUTAT:** composició positiva quan existeixin factory aprovada i client #1018, tests d'integració del checkout complet, dues sessions, MySQL 8/Performance Schema, HTTPS, fiscalitat i E2E. Cap pretensió de GO.

Aquesta evidència **substitueix parcialment** l'afirmació anterior «runner de 20 casos no executat» d'aquest mateix dossier. L'estat funcional i #1173 continuen NO-GO.
