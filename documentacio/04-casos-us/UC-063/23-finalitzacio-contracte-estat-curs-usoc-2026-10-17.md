# UC-063/23 — Tancament de desenvolupament del contracte d'estat CURS/USOC, sense GO

> **AMPLIADA / SUPERADA PARCIALMENT PER [UC-063/24 · Imports signats i resultat del worker](24-concordanca-economica-i-resultat-worker-2026-10-17.md)** exclusivament en els últims guards del lector i el recompte de regressions. Es conserven les conclusions i l'evidència històriques d'aquest tall, sense inferir-ne integració ni GO.

**Tall:** 17/10/2026. Repositori `orgmeriemprismacat-del/verifactu`. Consulta inicial d'aquesta continuació `main@89859625f94629c56d83649cf7c62358a962f22d`; durant la sessió s'ha avançat main amb altres fronts, per tant cada estat d'integració queda associat a un SHA i s'ha de tornar a consultar abans d'un merge. **Branca candidata existent** `audit/uc063-status-request-identity-20261016` / [PR #1019](https://github.com/orgmeriemprismacat-del/verifactu/pull/1019). No s'ha autoritzat ni fet merge, FTP, desplegament, SQL d'entorn ni activació de flags.

> **AMPLIA I SUPERA PARCIALMENT** la fotografia de [UC-063/22](22-consulta-estat-identitat-notificacio-2026-10-16.md): s'afegeixen els guards de signatura efectiva del rebut històric, `IDPAG` canònic d'entrada i identitat literal del job `NOTIFICATION_ID+UUID_INTENT`. Els dossiers /01–/22 continuen conservats com a història, amb els seus SHA i resultats. Aquest annex no reescriu les proves històriques com a noves.

## 1. Estat real, responsabilitats i decisions

- **Integrat a main** (no necessàriament desplegat): creador/reús/idempotència de l'intent (#652), DS_ORDER literal i caducitat (#875), camp bancari DS_ORDER/EUR/terminal i UTC (#984; #960 **SUPERADA PER #984**), custòdia signada i journal (#898), CLI (#901), lector CURS/USOC de quarantena i expiració (#993/#998/#1001). A 17/10, **#994** (normalització resultat terminal del worker) i **#1014** (validador de persistència terminal) també consten fusionades a main; les seves correccions no es dupliquen.
- **A PR #1019, encara no main:** hardening del POST HMAC de consulta CURS i lector read-only associat; no canvia la creació d'intenció, captura bancària, worker, assentaments, factura, documents ni emails.
- **Un altre front propietari:** #955 controla `UC-063/README.md` (fins ara desfasat), #976 controla manifest PAY/GRUP i mostra en diffs antics el lector de main, #874/#885 canal CURS, #1002 GRUP, #1006 PACK, #852 escola, #856 fiscal plural, #968 receptor UC-051, #1010 gates UC-112. Cap implementació competidora ni certificació conjunta.
- **Decisions vigents:** `AGENTS.md`, registre i protocol DEC-GOV-2026-10-11-01, DEC-FRAC-2026-10-11-01..06 i DEC-UC112-RENEWAL-2026-10-16-01. Una intenció caducada **no** és impagament bancari comprovat; un nou intent després de retirada exigeix tancament definitiu bancari, evidència i validacions del circuit. UC-115 PAUSADA. Cap nova política fiscal aprovada implícitament.

## 2. Recorregut complet fins al límit UC-063

**PRE-PAY:** PAY valida tall i drenatge Redsys, host HTTPS, permisos, matrícula/identitat del servidor, import exacte, vigència i confirmació fiscal; el client server-to-server HMAC entra per `/api/redsys/course-intent.php`. El wrapper CURS/USOC llegeix dades autoritatives, bloqueja font i crea/reutilitza una intenció immutable `redsys_payment_intent`. La recuperació `23000/1062` fa `FOR UPDATE` i exigeix equivalència literal; dades divergents, estat no PENDING o termini vençut fallen tancades. El formulari PAY signa l'ordre/import autoritatius i deixa identificador privat en sessió, no a URL. Una intenció **no és un CHARGE, factura, correu ni reserva acadèmica**.

**BANC I RECUPERACIÓ:** `callback.php` comprova firma/comerciant, adquireix lock per ordre, arxiva `redsys_signed_callback_evidence` per transacció independent i crida `RedsysCallbackService`, que correlaciona import/terminal/EUR/ordre abans de notificar. Journal contradictori o reintents incompatibles → quarantena `REVIEW` i incidència; el worker d'UC-003 reclama la cua, valida finalització i produiria CHARGE/factura/documents/outbox només en les UC específiques. UC-063 no reprocessa un callback, no crea un altre cobrament ni desbloqueja automàticament un intent pendent.

**RETORN CURS/USOC:** navegador amb `view` opac i cookie PAY → `web/ajax/consultar_estat_pagament_curs.php` → `PayCourseStatusClient` POST HMAC a `/api/redsys/course-status.php` → `RedsysCoursePaymentStatusService`. El servei retorna **l'estat d'aquell intent CURS o USOC_ALUMNE** (no liquida tot el curs ni acredita un PDF). Només efectua SELECT. Una fallada d'accés/consulta/BD es propaga; no es transforma en PENDING/CONFIRMED. Error d'identitat → 422/404; quarantena, incoherència o unsigned → REVIEW.

## 3. Defectes residuals resolts dins de #1019

1. **Ordre signada alterada a la frontera HTTP:** abans l'API feia `trim((string) DS_ORDER)`; ara exigeix una cadena literal, sense transformació. Es manté lectura històrica ASCII 4–40 i productor bancari actual de 4–12, sense restaurar formats antics per crear ordres noves.
2. **`IDPAG` signat alterat a la frontera HTTP:** abans `trim((string) IDPAG)`, `ctype_digit` i cast a `int` podien convertir `"0701"`, `701.0` i nombres desbordats. Ara `requireCanonicalIdpag(mixed)` només admet enter positiu o decimal canònic sense zeros inicials dins `PHP_INT_MAX`; retorn 422 abans de llegir la intenció. PAY actual envia un enter.
3. **Notificació aliased per col·lació:** `redsys_notifications` pot retornar una fila amb DS_ORDER de caixa diferent; el lector exigeix bytes idèntics, IDPAG notificat compatible i falla `REVIEW` abans de cua. Només permet `NULL` històric del camp IDPAG real de notificació; no l'inventa per una fila aliena.
4. **Resultat terminal sense firma validada quan falta journal històric:** amb una `redsys_notifications` VALIDATED/ERROR però `SIGNATURE_VALID` 0/NULL i journal buit, abans es podia projectar CONFIRMED/REJECTED només per estat/job. Ara només la signatura validada [`1`, `"1"`] habilita la lectura; els rebuts històrics *signats* continuen llegibles i els no signats són REVIEW amb UUIDs nuls. Els rebuts signats conflictius encara passen abans pel journal.
5. **Fila de cua d'un altre intent o notificació:** el lector pot recuperar un job `PROCESSED` des d'una fila incoherent. Ara exigeix ID canònic positiu de `redsys_notifications`, `redsys_callback_queue.NOTIFICATION_ID` corresponent i `UUID_INTENT` del job idèntic al de la intenció que ha superat el guard. Qualsevol anomalia → REVIEW, sense exposar UUID fiscal o considerar-ho ingrés.
6. **Proves i doble PDO que no reproduïen SELECT***: les fixtures CURS, USOC i UC-106/UC-112 inclouen `DS_ORDER`, `SIGNATURE_VALID`, `UUID_INTENT` i `NOTIFICATION_ID` amb el mateix format que les files de MySQL; negatives explícites sobre col·lació, signatura, zeros, decimals, fila aliena i quarantena. Cap política acadèmica UC-106/112 s'ha canviat.

## 4. Classificació exacta de fitxers del lot

| Ruta | Estat |
| --- | --- |
| `sif/src/Service/RedsysPaymentIntentService.php`, `RedsysCoursePaymentIntentService.php`, `RedsysCallbackService.php`, journal i repositoris | **JA CONSOLIDAT** a main, cap transplantament de drive ni canvi nou. |
| `sif/public/api/redsys/course-status.php` | **ADAPTAT** a #1019, literal DS_ORDER/IDPAG HMAC. |
| `sif/src/Service/RedsysCoursePaymentStatusService.php` | **ADAPTAT** a #1019, status SELECT-only/journal i comprovació notif + job. |
| `sif/tests/run-uc063-course-status-request-no-db.php` | **NOU**, regressió de tipus i identitats del contracte. |
| `sif/tests/run-uc063-course-status-offline.php`, `run-uc063-signed-status-probe.php`, `run-uc106-course-status-no-db.php`, `Unit/Uc112CoursePaymentStatusExpiryTest.php` | **ADAPTATS**; fixtures SELECT* i negatives, preservació dels casos anteriors. |
| `sif/tests/Integration/RedsysCoursePaymentStatusServiceTest.php`, `run-uc063-mysql-races.php`, workflow UC-063 | **ADAPTATS**; tres casos nous MySQL a l'esquema aïllat `sif_test*` i els set casos previs; cap execució aquí. |
| `documentacio/04-casos-us/UC-063/README.md` | **RESERVAT A #955**; comentaris de coordinació publicats, sense editar-lo a #1019. |
| `sif/config/pay-domain-deployment.json` i manifests de canal | **DEPENDÈNCIA #976**, no duplicar-hi el delta del front. |
| `codi-drive/` i `original/` | **SUBSTITUÏTS COM A RUNTIME / REFERÈNCIES**, mai font operativa del nou lector ni modificats. |

La correspondència codi-drive/original/client/retorn està detallada a [UC-063/21](21-reauditoria-postmerge-dsorder-status-2026-10-16.md) i [UC-063/22](22-consulta-estat-identitat-notificacio-2026-10-16.md), amb SHA exactes. No s'ha considerat incorrecte un fitxer només perquè sigui diferent de legacy.

## 5. Resultats per tipus de prova

- **REVISIÓ ESTÀTICA EXECUTADA:** **44 PASS / 0 FAIL** sobre 10 blobs complets realment recuperats de la branca GitHub: API literal, signatura, ordre HMAC/rol, precedència journal, identitat notification-IDPAG/DS_ORDER, UUID de cua, absència de SQL d'escriptura i continuïtat de fixtures i YAML. [Evidència detallada](../../05-proves-i-evidencies/UC-063/2026-10-17-finalitzacio-codi-status-gates.json).
- **PHP PUR HISTÒRIC:** 35 PASS d'un *microfixture sintètic* a la passada anterior, sobre la lògica d'abans del guard de cua/signatura. No reexecutat com a fitxer de GitHub d'aquest HEAD i **no és prova nativa de la nova versió**.
- **PROVES NATIVES PHP COMPLETES:** **NO EXECUTAT** a l'arbre de GitHub; els tests nous i modificats són executables quan hi hagi checkout. No s'afirma `php -l` del fitxer remot sense execució.
- **MySQL 8 guardat al runner:** ara **10 proves** (6 DS_ORDER, 1 PACK i 3 de coherència de status). `run-uc063-mysql-races.php` continua exigint `SIF_ENV=test`, `SIF_UC063_ALLOW_RESET=1`, connexió restringida a `sif_test*` i lock de suite. **NO EXECUTAT ni es permet executar-lo amb dades reals o entorns productius**.
- **CI/HTTP/banc/E2E:** GitHub Actions amb jobs anteriors `steps=null`; verificar run del HEAD nou sense confondre `completed/failure` infra amb FAIL de codi. No executats MySQL real, HTTP/TLS/HMAC, Redsys sandbox, treballador de CHARGE/F1, SMTP, PDF/QR/XML/AEAT, navegadors ni hosting. Ajornament d'entorn respectat.

## 6. Estat final del desenvolupament i excepcions

**Implementació pròpia preparada en branca:** no s'ha reproduït altre defecte executable propi en el creador canònic d'intencions i el lector de retorn CURS/USOC sota aquest tall; s'han corregit les inconsistències identificades fins a l'últim guard i versionat regressions i documentació. **Aquesta afirmació és de l'abast auditat, no de tot WEB/PAY/SIF ni de totes les variants comercials.** L'estat d'UC-063 continua DOCUMENTAT/IMPLEMENTAT només per a la part actualment fusionada a main, i candidat pendent per a les peces noves de #1019.

**Abans de declarar UC completa/integrada:** fusió autoritzada de #1019, correcció compatible de #955 (README) i revalidació de #976/altres fronts després del nou main; passar les proves completes i d'entorn per canals autoritzats; confirmar paritat física PAY/WEB, credencials i permisos, esquema/journal, URLs TPV de prova, workers, cues i lectura del retorn; no duplicar cobraments. L'informe no equival a aquestes proves.

**Classificació:** codi del lector DESENVOLUPAT EN BRANCA; comprovació ESTÀTICA PASS; proves executives completes NO EXECUTADES; VALIDACIÓ E2E NO; DESPLEGAT NO. **No es fa merge ni GO sense autorització.**


## Addenda del tall final de regressions i CI — 17/10/2026

- **Main posterior rellegit:** `907d07c1ca3dad0d71f5679bde8fe27ccdd70424`; els blobs `RedsysCoursePaymentStatusService.php` (`eb6c9b1...`), `course-status.php` (`9e8a9d4...`), intent genèric i els runners propis encara són els originals respecte d'aquesta candidata. Això és comparació selectiva, no nou merge/rebase.
- **Workflow UC-063 ampliat:** després del bucle de tres fusos que executa els cinc runners propis, ara també s'executen `php sif/tests/run-uc112-course-status-offline.php` i `php sif/tests/run-uc106-course-status-no-db.php` amb dobles read-only. Els fitxers compartits modificats estan al `paths` trigger i a lint. Job MySQL preserva `sif_test`, 10 casos i guard de reset explícit. Blob workflow `2b16fb1bb2144f406a1b47df9ce6833138ecd20f`.
- **Nova revisió estàtica:** 36/36 PASS sobre els 10 blobs del nou workflow i nucli; els 44 PASS anteriors continuen atribuïts al tall anterior. **Microfixture PHP 8.4.24 realment executat** aïllat: 64 PASS/0 FAIL i `php -l` PASS, però és una rèplica manual de guards, **no** els fitxers GitHub ni una prova d'integració.
- **Actions revalidada:** run UC-063 [38976684658](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/38976684658), sobre HEAD pre-addenda `86373e8c06d7f4e7b5c77202ab19043d7a4fa32c`; tres jobs PHP8.2, PHP8.4 i MySQL8.4 `completed/failure`, **tots `steps=null`**. Classificació `CI_BLOCKED_NO_EXECUTED_STEPS`, sense afirmar ni PASS ni FAIL del PHP real. Causa d'infraestructura encara no establerta.
- **Límit:** regressions natives / HTTP / banc / MySQL/entorn continuen `NO EXECUTAT`. Els nous fitxers i proves estan publicats al mateix front sense activar efectes econòmics, migracions, env flags, secrets, FTP o desplegament. El README UC-063 continua reservat a #955; composer/release PAY continua amb front #976. No es declara fusió o GO.
