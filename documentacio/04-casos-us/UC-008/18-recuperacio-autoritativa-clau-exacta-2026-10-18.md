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

## Continuació — detecció de marques de sessions anteriors a la mateixa pestanya (19/10/2026)

**Defecte reproduït en revisió estàtica:** la clau de `sessionStorage` de cada comanda pendent incorpora un scope opac HMAC lligat a la sessió PHP. Un relogin dins la mateixa pestanya canvia aquest scope; sense comprovar els altres scopes, la nova pàgina podia interpretar erròniament que no hi havia cap comanda pendent i generar una nova `IDEMPOTENCY_KEY` tot i persistir la marca de la sessió anterior.

**Correcció selectiva de codi sobre #1176 (no sobre PR font):**
- `sif/public/sif/incidencies/app.js` ara valida `sessionStorage.length` i enumera **només les claus**, no els valors, amb `sessionStorage.key(index)`, filtrant pel prefix `sif:incident:pending:v1:`.
- Si troba una clau pendent que no pertany a la sessió autenticada actual, falla tancat i bloqueja les mutacions; **no** importa ni esborra la comanda d'un altre scope, no l'atribueix a un altre actor i no crea una clau nova.
- Aquesta comprovació també precedeix `persistPendingOperation()` i verifica la neteja d'una marca pròpia. Inventari indisponible, clau d'inventari no vàlida o error d'accés a Storage igualment bloquegen. Els usuaris amb perfil només de lectura no són obligats a persistir comandes.
- El test `sif/tests/run-uc008-pending-recovery.cjs` incorpora mocks reals de `length/key()` i cinc casos adversos de scope canviat, persistència antiga, marques corruptes o múltiples i Storage amb claus alienes al prefix. S'ha adaptat igualment el mock de `sif/tests/run-uc008-panel-mutations.cjs`.

**Evidència d'aquest nou tall:** V8 executant el runner real extret de GitHub, amb `node:fs/path/assert` simulats i el JS publicat: **26 PASS / 0 FAIL, exit 0**. Blobs comprovats: JS `601e80eff320a99492890b1f6d26b0295afffee1` i runner `80ac0568841013dc45154e72bc5aaa3a6ec9bfd7`. La primera execució, abans d'adaptar l'assert a la nova barrera d'inventari de storage, tenia 25 PASS i 1 FAIL **del test**; aquest test s'ha corregit i reexecutat a 26/26. 

**Control negatiu reproduït**: s'ha executat el mateix runner nou (blob `80ac0568841013dc45154e72bc5aaa3a6ec9bfd7`) contra el blob Git anterior del panell `688cc4417e6c5f7e4b900d7d5868b96cfe3fbf8d`, abans d'afegir la detecció de sessions anteriors. Resultat **23 PASS / 3 FAIL**, exit 1; fallen específicament «new authenticated scope detects earlier session», «new session cannot overwrite pending identity» i «corrupt previous-session marker still blocks». El mateix runner contra el blob corregit `601e80eff320a99492890b1f6d26b0295afffee1` dona **26 PASS / 0 FAIL**, exit 0. Totes dues execucions són V8 amb mòduls Node simulats, **no Node CLI natiu**. Aquest control acredita el defecte reproduït sense atribuir proves de navegador o d'entorn. Aquesta és una verificació local de funcions i stubs, **no** una execució de Node CLI natiu o navegador.

**Límits que segueixen P1:** la barrera detecta només altres marques persistents en la *mateixa pestanya i origen*. No cobreix `sessionStorage` esborrat, altres pestanyes/dispositius, perfils de navegador o execucions HTTP encara en curs sense marca local. **No constitueix un ledger durable pre-submit.** Qualsevol conciliació/cancel·lació administrativa i una possible persistència durable de comandes necessiten una decisió formal. Menú PRE, projector #819, CI utilitzable i proves MySQL/HTTP reals continuen pendents. **UC-008 NO-GO, sense merge/FTP/migració/flags/desplegament.**


## Revalidació del 19/10 — logout i pre-dispatch

**Dues incidències addicionals detectades en el recorregut UI:**
1. El JS del panell ignorava un error del `POST logout` i redirigia com si la sessió SIF s'hagués invalidat. Això podia deixar l'usuari amb una sessió SIF encara activa i una pantalla que aparentava haver tancat sessió.
2. Un error local anterior al `fetch` (per exemple, falta de generador criptogràfic d'UUID) es classificava com una escriptura incerta. El panell es quedava bloquejat sense haver enviat cap POST.

**Correccions acotades i publicades a la integradora #1176:** `sif/public/sif/incidencies/app.js` només navega després de confirmar `logout` amb `ok=true`, mostra l'error sense navegar si el servidor no ho confirma i requereix advertiment explícit quan hi ha una comanda pendent; si el navegador no permet confirmar, no fa una sortida silenciosa. A `runMutation`, el flag `requestStarted` diferencia errors locals previs a la creació del `fetch` de respostes de transport incertes; qualsevol petició iniciada, marcador persistent o fallada de storage continua bloquejada fins a conciliació. No s'eliminen marques ni s'autoritza retry nou per un `409`.

**Proves executades sobre els blobs exactes a V8 amb mòduls Node simulats, sense HTTP real:**
- `sif/tests/run-uc008-logout-contract.cjs` blob `ae01df60af682a52e5ec7fda8801c4c391a5fd0a`: contra JS anterior blob `601e80eff320a99492890b1f6d26b0295afffee1`, **5 PASS / 4 FAIL**; contra JS corregit blob `984872032d1871d1364678aa2ad66e076c6feea5`, **9 PASS / 0 FAIL**. Els quatre FAIL del negatiu són sortida simulada sense confirmació efectiva.
- `sif/tests/run-uc008-journal-receipt.cjs` blob `6732023b4c2cca66ba6b9e2646d9ded606c4e208`: contra JS anterior al nou `requestStarted` (blob `984872032d1871d1364678aa2ad66e076c6feea5`) **10 PASS / 1 FAIL** i contra JS corregit blob `5519194a2885a8f23137d02235175b9edae74d16` **11 PASS / 0 FAIL**.
- `sif/tests/run-uc008-panel-mutations.cjs` adapta un assert històric que permetia tornar a generar una clau després d'una relectura de journal sense resultat confirmat. Ara exigeix que es mantingui una única comanda fins a recuperació autoritativa.

Aquests PASS són **proves locals aïllades**, no `node` natiu, MySQL, navegador, sessions reals ni E2E. `.github/workflows/uc008-integrated-offline.yml` incorpora lint i execució dels dos runners, però el resultat de GitHub Actions s'ha de consultar per SHA; la presència del YAML no prova CI verd.

**Queda pendent:** durabilitat `pre-submit` entre pestanyes/sessions/dispositius, decisió de governança si es vol ledger nou o recuperació administrativa, test de logout SIF real i recuperació HTTP/CSRF, MySQL 8 (concurrència/locks/rollback), menú PRE, projector #819 i acceptació d'entorn. Les vies anteriors, secrets i registres fiscals immutables no es modifiquen. **UC-008 NO-GO; cap merge, DDL/DML, FTP, flags o desplegament.**

## Reconciliació de sessió anterior ja confirmada al SIF (19/10)

**Situació corregida:** el guard de recuperació detectava correctament una marca pendent d'un login anterior dins la mateixa pestanya, però fins i tot si aquella acció ja constava al journal del SIF, el login nou continuava bloquejat sense possibilitat de conciliació. No era acceptable eliminar la marca per antiguitat ni permetre una clau idempotent nova sense comprovació autoritativa.

**Codi nou, només a la integradora #1176:**
- `foreignPendingKeys()` enumera els noms de les marques SIF de sessions anteriors, amb fallada tancada si l'Storage no pot ser inspeccionat.
- `parsePendingOperation()` valida el format d'una marca abans d'usar-la. `recoverReadOnly()` reutilitza exclusivament l'endpoint `action=recover` existent, que comprova `INCIDENT_ID + IDEMPOTENCY_KEY + ACTOR_ID + ACTION_TYPE + CORRELATION_ID` al journal sense escriptures.
- `reconcilePreviousSessionPending()` elimina **només** les marques per a les quals el SIF retorna `ok=true`, `RECORDED`, justificant `uuid_action` i `retry_authorized=false`, amb ID i acció iguals. Quan l'actor és diferent, el SIF no confirma; la marca queda bloquejada. Una resposta `REVIEW_REQUIRED`, incompleta o error de transport **no** autoritza nova clau, ni esborra marcadors no confirmats.
- El resultat d'una marca anterior confirmada no pot desbloquejar una altra marca encara pendent de la sessió actual. Per això, el missatge és d'advertiment i no pas d'èxit global si en resta alguna.
- `clearPendingOperation()` ara inspecciona les altres marques **abans** de retirar la marca pròpia, de manera que no es perdi la custòdia local quan detecta una altra comanda pendent.
- Cap canvi a `IncidentOperationRecovery.php`, al lifecycle, al journal, a cap taula ni al criteri fiscal.

**Proves i incidència trobada durant el refactor:**
- La primera versió del parser compartit de marques va introduir accidentalment una autorecursió; el runner la va detectar amb **28 PASS / 8 FAIL**. S'ha corregit i reexecutat abans de continuar amb les noves proves. No es presenta aquest estat intermedi com a validat.
- Runner `sif/tests/run-uc008-pending-recovery.cjs` amb el blob de JS corregit `fdf4a9bea514421b673eedb7988c800e3be5fc2f`: **39 PASS / 0 FAIL**, blob runner `49d5d18eec9088dc94e1ca235bdf3d4e13b0220f`. Casos de recuperació d'una sessió anterior, mateix/diferent actor (via resposta de servidor simulada), journal absent, marca corrupta, HTTP denegat, múltiples marques, validació de `ok=true`, doble custòdia i ús de scope.
- Runner nou `sif/tests/run-uc008-previous-session-refresh.cjs`, blob `54c001f07507426b25fc38c56e4919d19d931608`: **11 PASS / 0 FAIL** amb el mateix JS, executant les funcions productives reals `refreshAll` i les auxiliars, amb lectura/storages simulats.
- **Control negatiu:** el mateix runner sobre el panell antic blob `5519194a2885a8f23137d02235175b9edae74d16` retorna **4 PASS / 7 FAIL**; els errors corresponen precisament a la incapacitat de recuperar la sessió anterior confirmada, el tractament erroni d'errors i la falta de comprovació de cada marca.
- També revisats contra el JS final els runners `run-uc008-journal-receipt.cjs` (**11 PASS / 0 FAIL**) i `run-uc008-logout-contract.cjs` (**9 PASS / 0 FAIL**).
- Totes aquestes execucions són **V8 amb dependències Node/DOM/HTTP simulades**, basades en blobs exactes de GitHub; no són Node CLI natiu, navegador real, SQL/MySQL ni acceptació d'entorn. El workflow combinat incorpora el nou runner, però el YAML per si sol no acredita CI verda.

**Límits encara vigents:** cap d'aquests canvis troba una comanda si la marca s'ha eliminat del navegador o es vol recuperar des d'una altra pestanya/dispositiu. Una petició sense fila confirmada al journal encara podria commitar posteriorment. Això segueix requerint un ledger o procediment de conciliació durable amb decisió registrada. També continuen pendents #819, el menú PRE/intra_pre, concurrència MySQL, validació HTTP/CSRF/ACL, i E2E. **UC-008 continua NO-GO i el codi només és a la PR #1176, sense merge ni desplegament.**

## Continuació 19/10 — conciliació de la sessió anterior confirmada (sense nova BD)

**Abast exacte:** fins aquest tall, detectar un `sessionStorage` pendent d'un login antic impedia correctament enviar una nova comanda, però fins i tot un **mateix actor** que tornés a entrar no podia recuperar-se d'una operació antiga ja confirmada al SIF. El guard estava permanentment bloquejat malgrat disposar de l'endpoint autoritatiu `recover` per clau exacta i actor.

**Correcció en la branca integradora #1176, no a `main`:**
- `sif/public/sif/incidencies/app.js`: `foreignPendingKeys()` identifica únicament les claus de sessions anteriors dins de la mateixa pestanya. `parsePendingOperation()` verifica el format de cada marca. `reconcilePreviousSessionPending()` utilitza **només POST read-only `action=recover`**, amb `INCIDENT_ID + IDEMPOTENCY_KEY + CORRELATION_ID + ACTION_TYPE` originals; el SIF comprova també l'actor autenticat. Es retira una marca **només** si es confirma `ok === true`, `recovery_status === RECORDED`, `retry_authorized === false`, ID/tipus iguals i UUID d'acció no buit.
- Qualsevol error de transport, marca corrupta, resposta absent/incoherent, actor diferent o resultat `REVIEW_REQUIRED` conserva la marca pendent i el bloqueig. Amb diverses marques, les verificades poden retirar-se de forma individual, però una sola no confirmada impedeix crear una altra clau.
- `refreshAll()` pot reconciliar automàticament marques antigues quan la nova sessió ha detectat el bloqueig, sense executar cap mutació. Si també resta una marca pendent del login actual, el missatge continua sent d'advertiment: no es presenta un èxit global fals.
- `clearPendingOperation()` comprova la inexistència de marques alienes **abans** d'eliminar la pròpia; evita perdre custòdia quan una altra marca continua pendent.
- `runMutation()` preserva el formulari d'evidència/tancament fins que el journal **i** la retirada de la marca han estat confirmats. Cap canvi en els repositoris de la #920, BD fiscal, política de reintent o escriptura de factures.

**Proves executades contra el codi GitHub, amb V8 i mòduls Node simulats (NO Node CLI natiu/HTTP/MySQL):**
- `sif/tests/run-uc008-pending-recovery.cjs` blob `49d5d18eec9088dc94e1ca235bdf3d4e13b0220f`: **39 PASS / 0 FAIL**.
- `sif/tests/run-uc008-previous-session-refresh.cjs` blob `54c001f07507426b25fc38c56e4919d19d931608`: **11 PASS / 0 FAIL**, aplicant el `refreshAll` productiu amb lectures/storages simulats. Control negatiu: el mateix runner amb el panell anterior blob `5519194a2885a8f23137d02235175b9edae74d16` dona **4 PASS / 7 FAIL**.
- `sif/tests/run-uc008-journal-receipt.cjs` blob `736dab9190b522dbe8c734955eaae8cff3253a00`: **13 PASS / 0 FAIL**, incloent formulari preservat si no es pot retirar la marca. Control negatiu amb panell abans de corregir l'ordre de `resetForm()` (blob `fdf4a9bea514421b673eedb7988c800e3be5fc2f`): **12 PASS / 1 FAIL**.
- `sif/tests/run-uc008-logout-contract.cjs` conserva **9 PASS / 0 FAIL** amb les mateixes condicions simulades.
- Durant la primera extracció del parser, vuit regressions van detectar una autorecursió (**28 PASS / 8 FAIL**). S'ha reparat el mateix lot abans de l'últim HEAD i reexecutat. **No es considera aquest SHA intermedi com a validat.**
- Els scripts i el YAML de workflow han estat versionats. La publicació del YAML **no** acredita GitHub Actions; la CI i el runner general de mutacions encara requereixen execució real.

**P1 encara fora d'abast d'aquesta correcció:** les marques només existeixen dins de la mateixa pestanya/origen. Perdre `sessionStorage`, fer login des d'un altre dispositiu o tenir una petició anterior que commita tard sense marca local encara requereix una solució durable o procés de conciliació autoritativa amb decisió registrada. No s'autoritza un reintent per l'absència d'un registre. UC-008 segueix **NO-GO PRE/PROD**; sense merge, migracions, flags, FTP, canvi fiscal ni desplegament.
