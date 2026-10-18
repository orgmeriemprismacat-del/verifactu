# UC-008 · Recuperació autoritativa per clau idempotent exacta (18/10/2026)

**Estat:** implementació i tests offline a la candidata [#1176](https://github.com/orgmeriemprismacat-del/verifactu/pull/1176), NO integrada a main i **NO-GO PRE/PROD**. No s'han fet migracions, DDL, DML, FTP, reprocessament, secrets, activació de flags ni desplegament.

## Problema i decisió vigent

El guard de la UI ja persistia una identitat opaca de comanda a `sessionStorage` abans del POST. Després d'un reload, la verificació inicial buscava únicament `ACTION_TYPE` i `CORRELATION_ID` dins de `view(incident_id)`. Era insuficient per demostrar que s'havia registrat **la mateixa clau idempotent** i pel mateix actor. Tampoc podia declarar un intent fallit només perquè no trobava cap fila: la petició original podria estar executant-se.

No s'aprova aquí una política de reintent/cancel·lació, ni un nou ledger fiscal o de comandes. S'aprofita només el journal canònic existent `sif_incident_action`, amb índex únic sobre `IDEMPOTENCY_KEY`, preservant append-only i la propietat de la #920 sobre lifecycle/AEAT.

## Implementació publicada

- **NOU:** `sif/src/Service/IncidentOperationRecovery.php`, consulta `SELECT` parametritzada a `sif_incident_action` filtrada per `INCIDENT_ID` i `IDEMPOTENCY_KEY` originals, amb comprovació de `ACTOR_ID`, `ACTION_TYPE`, `CORRELATION_ID` i `UUID_ACTION`. Exigeix actor autenticat i intersecció amb `manage_roles`. Comprova el format de l'UUID v4 i la correspondència exacta `PANEL|ACCIO|ID|CORRELATION_ID`. Cap inserció, bloqueig SQL nou, actualització, esborrat, exposició de la clau o generació d'una clau alternativa.
- **ADAPTAT:** `sif/public/sif/incidencies/actions.php`: acció read-only `recover` amb la mateixa sessió, `POST` i CSRF del panell. No canvia les mutacions propietàries. Respon `RECORDED` només amb justificant del journal de l'actor i la clau exacta, o `REVIEW_REQUIRED` si no està confirmat. Ambdues respostes fixen `retry_authorized=false`. Les files absents o que no coincideixen no filtren l'existència d'un actor diferent.
- **ADAPTAT:** `sif/public/sif/incidencies/app.js`: recupera la marca local només amb `action=recover`, `incident_id`, `command_action`, `correlation_id` i `idempotency_key` exactes. Requereix `recovery_status=RECORDED`, `retry_authorized=false`, mateix incident, mateix tipus i `uuid_action` no buit per desbloquejar. `REVIEW_REQUIRED`, resposta incompleta, errors i lectura de DB fallida mantenen el bloqueig; no hi ha retry automàtic.
- **NOU:** `sif/tests/run-uc008-server-recovery-no-db.php`: contracte PHP offline del repositori lector amb `PDO` i `PDOStatement` simulats, sense DB real.
- **ADAPTAT:** `sif/tests/run-uc008-pending-recovery.cjs`: regressions UI del nou endpoint `recover`.
- **CI:** `.github/workflows/uc008-integrated-offline.yml` inclou lint i runner PHP del lookup. Continua sent una configuració, no un PASS per si mateixa.

No es toca `IncidentLifecycleService.php`, `IncidentActionRepository.php`, `IncidentRepository.php` o la migració de la #920. Els contractes de permisos dels controladors continuen fail-closed amb `manage_roles` no configurats.

## Proves executades i límits

**Execució PHP nativa 8.4.24 amb els blobs exactes copiats de GitHub i verificats mitjançant `git hash-object`:**

- `IncidentOperationRecovery.php` blob `93c6fba5bc91a3d6fa61708765fcf6c53663dd32`: `php -l` **PASS**.
- `run-uc008-server-recovery-no-db.php` blob `40e4ecc75d2fa1abd2aa1072e1fcb7f6b9b6baa7`: `php -l` **PASS**, execució **19 PASS / 0 FAIL**.
- Casos: els cinc tipus de comanda (ASSIGN, ADD_EVIDENCE, RESOLVE, DISMISS, REOPEN), trobat per clau exacta, fila absent, actor/tipus/correlació/UUID incorrectes, permís no configurat, actor read-only, ID/tipus/clau/UUID de petició invàlids i no exposició de l'idempotency key.
- El stub rebutja SQL que no sigui `SELECT` sobre el journal. **No prova locks, aïllament, rendiment, concurrència ni un servidor MySQL.**

**V8 sobre les funcions i els tests JS exactes de GitHub, amb mòduls Node simulats:** `run-uc008-pending-recovery.cjs`, **22 PASS / 0 FAIL**, inclou resposta `RECORDED` sense UUID i falsa autorització de retry. No és Node CLI natiu, ni navegador/HTTP/CSRF real. El runner original general del panell i els tests MySQL segueixen sense execució nativa acreditada.

## Continuïtat i pendents

**SUPERADA PARCIALMENT** l'única dependència del client en correlació/tipus per decidir la confirmació d'una marca de sessió: ara usa comprovació autoritativa d'ID, clau, actor i tipus del SIF.

**P1 continuen pendents**: aquest lookup no és un registre *pre-submit* ni permet recuperar comandes quan `sessionStorage` s'esborra, el scope canvia, la sessió caduca o l'operador usa un altre dispositiu. Si la cerca retorna `REVIEW_REQUIRED`, no hi ha evidència de no-commit ni autorització de nova clau. Cal una decisió aprovada i un mecanisme durable actor-bound o un procediment de conciliació manual abans de GO. També falta provar el circuit autèntic `session + CSRF + PDO MySQL`, un `POST` que commita amb ACK perdut, un altre en curs, el reinici de la UI, multi-pestanya i els fluxos fiscals relacionats.

#864 (JS font), #920 (lifecycle/AEAT), #1023 (diagnòstic de menú), #819 (projector) continuen sense fusionar a main en el tall comprovat. No duplicar-los, no executar les verificacions d'entorn ajornades. UC-008 continua oberta.
