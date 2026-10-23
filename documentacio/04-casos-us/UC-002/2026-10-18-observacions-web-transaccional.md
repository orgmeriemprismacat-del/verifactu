# UC-002 — Observacions del modal: writer WEB acotat i outbox retingut

**18/10/2026 · PR:** [#1167](https://github.com/orgmeriemprismacat-del/verifactu/pull/1167) (DRAFT, no merge).  
**Main reconsultat:** `1c505ade36545099fe0d16251016ed2ef7b9fa7f`; **font d'esquema:** `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` blob `1268df21ce052bd17ee21cf10786d45a0f9bceab`. No hi ha dades ni credencials del hosting consultades.

## Del que feia el modal antic al contracte segregat

El GET llegat `guardarEnviarDadesPagament_ConsultaInformacio.php` barrejava modificació de camps econòmics i enviament d'observacions a un destinatari que encara no s'ha acreditat com a receptor normatiu del flux nou. La branca preserva els **410** de les dues rutes GET; `uc002-legacy-modal-guard.js` evita els clics `save` / `save-send` abans del handler legacy i no afirma que s'ha guardat res.

El SQL WEB versionat acredita que les notes corresponen a les columnes **`inscripcions.pag_observacions`** (`pagobs`) i **`inscripcions.forma_pagament`** (`comfraccio`). El servei nou **no** actualitza `A_PAGAR`, `PAGAMENT`, `DATA PAG`, `IDPAG`, `FRACCIO`, `FRACCIONAT`, `FACTURA_RELACIONADA`, `reclamat`, `data_reclamacio` ni `recPag`. Tampoc crea factures, fons, CHARGE, notificacions SIF de rebut o registres AEAT.

## Components implementats en branca

| Fitxer | Contracte |
| --- | --- |
| `intranet/Uc002LegacyPaymentNoteCommand.php` | Parser pur existent, allowlist, import econòmic prohibit, UUIDv4 estable. |
| `intranet/Uc002LegacyPaymentNoteRepository.php` | `preview` llegeix les dues notes i produeix SHA; `apply` exigeix aquell SHA i una comanda autoritzada; `SELECT ... FOR UPDATE`, UPDATE limitat a les notes presents, registre immutable de comanda, outbox `HOLD_POLICY` dins **una transacció WEB**; rollback i replay sense segon UPDATE; no afirma `persisted` fins COMMIT confirmat. |
| `intranet/Uc002LegacyNoteWebConnection.php` | Credencials separades `SIF_UC002_WEB_NOTE_WRITER_*`, `PDO` preparat, `SIF_ENV` i esquema `web_dev`/`web_pre`/fixture TEST fixats; producció denegada; cap reutilització del compte legacy/fiscal/lector de rebuts. |
| `web/database/migrations/2026_10_18_uc002_payment_note_command_outbox.sql` | Dues taules additives: comandes idempotents i intents de notificació. Cap nota en clar, secret o correu desat en l'outbox. **SQL només preparat; no aplicat.** |
| `intranet/ajax/alumnes/uc002ObservacionsPagament.php` | API de previsualització i desament, `POST`, sessió/rol editor del workspace, same-origin, CSRF i validació del contracte; **503 incondicional abans de carregar res**. |
| `intranet/tests/uc002-legacy-note-repository-offline.php` | 17 escenaris fake PDO: versions, desament parcial, replays, actor alterat, col·lisions, rollback d'outbox, 0 import. |
| `web/database/diagnostics/UC002_PAYMENT_NOTES_PREFLIGHT_READ_ONLY.sql` | Comprovació de schema, InnoDB, índexs i columnes sense escriptures. |

### Com funciona un SAVE i el SAVE_SEND

1. Després d'autenticar l'editor (fora del repositori), `PREVIEW` retorna `expected_notes_sha256` del snapshot actual. Aquest hash és **un precondició de concurrència**, no prova de permís, pagador, banc o cobrament.
2. `SAVE` només admet `action,id_insc,command_id,pagobs,comfraccio,expected_notes_sha256`. El parser existent revisa allowlist, UTF-8, longitud i UUIDv4. Un camp absent no esborra la nota anterior.
3. El writer bloqueja la matrícula i compara el SHA, actualitza exclusivament les columnes de notes indicades i desa `COMMAND_UUID` amb `INTENT_SHA256` i l'actor pseudonimitzat. El replay exacte retorna la resposta del mateix commit, sense duplicar la mutació. Variar actor, matrícula, acció o text amb la mateixa UUID dona conflicte.
4. `SAVE_SEND` fa exactament el mateix i insereix una fila a `uc002_payment_note_outbox` dins el mateix COMMIT; `STATUS=HOLD_POLICY`, `notification_intent_saved=true`, **`notification_queued=false` i `mail_sent=false`**. No hi ha consumidor SMTP d'aquest outbox ni reutilització de `MANUAL_COURSE_RECEIPT`.
5. Una fallada de l'UPDATE, de la inserció de comanda, de l'outbox o de COMMIT no ha de retornar èxit. El servei fa rollback i el client ha de rellegir l'estat abans de recuperar; mai repetir cap CHARGE.

## Proves i límits reals

**PASS en aquesta continuació:** 15/15 inspeccions estàtiques del codi versionat (connexió segregada, camps de nota, locks, transacció única, intents `HOLD_POLICY`, API 503 abans de dependències, sense funcions de cobrament, shape del test, etc.). El resultat és només un contrast de codi; no acredita PHP runtime.

**EXECUTAT PHP 8.4.24 sobre blobs Git idèntics:** 17/17 proves de `php intranet/tests/uc002-legacy-note-repository-offline.php` **PASS**, amb PDO simulat, idempotència/replay, actor/versió, 0 camps econòmics, `SAVE_SEND` HOLD i rollback de COMMIT/outbox. 28/28 PASS addicionals del parser pur i 5/5 PASS de l'adaptador JS original, reexecutats amb fonts exactes. Quatre fitxers PHP nous (writer, test, connexió, endpoint) passen `php -l`. Cinc mètodes HTTP de l'endpoint retornen 503, i cinc intents de connexió mal configurada són denegats amb codi 503 **abans** d'obrir PDO. **No s'ha executat MySQL8 real**: el PDO sintètic no prova locks entre processos, permisos o DDL.

**Evidència detallada (SHA i sortides):** [2026-10-18-legacy-note-writer-native-php84.log](../../05-proves-i-evidencies/UC-002/2026-10-18-legacy-note-writer-native-php84.log). Els 15 PASS estàtics no es compten com a proves PHP addicionals.

**NO EXECUTAT:** migració, connexions SQL, GRANT/SHOW GRANTS, HMAC, ACL navegador, token CSRF real, SMTP, concurrència en dues sessions, build ni desplegament. La UI antiga continua bloquejada i els endpoints canònics tenen 410/503. El token del workspace UC-002 encara ha de reconciliar-se amb els permisos de consulta d'alumne de #1130 abans del cutover. El compte SQL nou requereix verificació column-level real per DBA; una cadena DSN diferent no prova el mínim privilegi.

## Pendents per a tancament funcional

- **Autorització de destinataris i plantilla** de `enviarNotificacioObsPagament`: sense això, `HOLD_POLICY` no s'ha de traduir a `PENDING` ni SMTP. Relectura WEB, vinculació al snapshot, opt-in del destinatari i traça posterior a COMMIT encara no implementades.
- **Integració segura de la UI** sense els GET antics: #1130 és la propietària de la font JS/consulta alumne; #1167 aporta la captura i el nou contracte, #903 el workspace de cobraments, sense replicar les rutes.
- **Primera F1 manual (#929):** `ManualFirstFractionTrustedReceiptGate` ja exigeix una font independent de conciliació bancària/comptable sota lock, però no existeix el lector/atestació aprovat i el `CommercialCourseInvoiceCoverageRepository` actual només permet Redsys verificat. No inventar un DS_ORDER ni cridar un emissor genèric per esquivar aquest límit. **PENDENT VALIDACIÓ FISCAL** de la ruta concreta; cap F1 manual emesa en aquest lot.

**Dictamen:** codi de persistència de notes + intenció hold **IMPLEMENTAT EN BRANCA**, però **NO ACTIVAT, NO PROVAT AMB MYSQL, NO INTEGRAT, NO DESPLEGAT**. El `save-send` complet i l'emissor fiscal de primera F1 continuen **NO-GO**. No s'ha fet merge, DDL, SMTP, escriptura de dades d'alumnes ni canvi de flags.

## Continuació 18/10/2026 — cancel·lació d'intents retinguts obsolets i deduplicació

**Nou helper integrat en el writer existent:** `intranet/Uc002LegacyNoteHeldIntentPolicy.php` (blob `fe021de8116c20064dd4824119ec00ea78cf1dbb`) és cridat des de `Uc002LegacyPaymentNoteRepository::apply` (blob `e72b01e1118107370c97c7e54f40479dde9790b7`), **dins la mateixa transacció WEB i després d'obtenir el lock de `inscripcions.ID`**. No s'ha creat un segon escriptor o canal HTTP.

- Cada `SAVE` o `SAVE_SEND` cancel·la (`STATUS=CANCELLED`) els `HOLD_POLICY` del mateix `ID_INSC` amb SHA de notes diferent. El desament i la cancel·lació fan un únic COMMIT; qualsevol error fa rollback.
- Un segon `SAVE_SEND` per exactament el mateix hash de notes no crea un segon `HOLD_POLICY`: desa la nova comanda amb el seu outbox `CANCELLED`, i deixa l'únic intent anterior retingut. No se n'envia cap. Si ja hi havia dos intents retinguts duplicats a l'històric, produeix `409` i cap nova mutació confirmada.
- El replay d'una comanda anterior, encara que el seu intent hagi passat a `CANCELLED`, conserva el mateix `COMMAND_UUID` i retorna `notification_status=CANCELLED`, sense reenviament.
- `Uc002LegacyNoteWebConnection` i la migració expliciten el permís mínim necessari: `SELECT, INSERT` a `uc002_payment_note_command`; `SELECT, INSERT, UPDATE(STATUS)` a `uc002_payment_note_outbox`; `UPDATE` només sobre les dues columnes de notes WEB. **Cap GRANT s'ha aplicat ni provat**.

**Prova PHP real amb font Git exacta (8.4.24)**: helper `fe021de...` i runner `a60ace...`, **12/12 PASS i dos php -l PASS**, amb PDO simulat, incloent concurrència serialitzada *representada*, cancel·lació, duplicats, separació de matrícules i transacció obligatòria. El runner del repositori `intranet/tests/uc002-legacy-note-repository-offline.php` (blob `f9c20a1d3c174e2ebc6c1d9d2cccebee4dd51d67`) s'ha ampliat amb 4 casos d'integració **ESCRITS PERÒ NO EXECUTATS** contra el checkout; no s'atribueixen 21 PASS.

[Evidència exacta i límits](../../05-proves-i-evidencies/UC-002/2026-10-18-legacy-note-hold-dedup-offline.log). **NO EXECUTAT:** MySQL 8 real, locks entre processos, grants, runner de 21 casos, navegador, SMTP, emissor primera F1, migracions i cutover. A més, les modificacions de notes que arribin per futurs canals no coordinats amb aquest writer exigeixen revalidar el SHA abans de cap notificació; `HOLD_POLICY` no és permís d'enviament.

**SUPERADA PARCIALMENT PER aquesta continuació:** la possibilitat que *el nou writer* acumulés notificacions d'observacions retingudes obsoletes o duplicades d'una mateixa versió. **NO SUPERADA:** el destinatari/plantilla autoritzats, el consumidor SMTP, l'ACL de consulta alumne #1130 i l'emissor fiscal MANUAL #929. Estat global encara **PARCIAL/NO-GO**.

## Continuació 18/10 — relectura post-UPDATE i inspector HOLD_POLICY

### Correccions del writer existent

La mateixa classe propietària `intranet/Uc002LegacyPaymentNoteRepository.php`, blob `4b860289cba0d77bd0f9357ba6ce36731a39ff9b`, exigeix ara:

- **Replay immutable inclosa la versió inicial**: `expected_notes_sha256` és part d'`INTENT_SHA256`. La mateixa `COMMAND_UUID` no es pot reexecutar amb la mateixa nota però un `expected_notes_sha256` diferent; retorna 409 sense repetir el writer.
- **Postcondició d'escriptura**: després d'actualitzar només `pag_observacions` i/o `forma_pagament`, el servei rellegeix amb SELECT dins **la mateixa transacció**, calcula el fingerprint real i l'exigeix exactament igual al SHA final esperat abans d'inserir comanda o outbox. Si un trigger, truncament o qualsevol transformació altera les dades, es fa rollback. Un `PDOStatement::execute` que retorni false tampoc acredita desament.
- **Replay d'integritat**: els `AFTER_SHA256` dels registres idempotents preexistents han de tenir exactament 64 hex minúscules. Valors corruptes bloquegen l'èxit.

El runner PDO fake `intranet/tests/uc002-legacy-note-repository-offline.php` (blob `420b869198885beb1e9e3eb5eb59bb24c42f2356`) passa de 21 a **25 casos definits** amb quatre regressions noves (precondició replay canviada, UPDATE de text alterat, UPDATE no confirmat i hash històric corrupte). **Aquests 25 casos encara NO han estat executats en el checkout complet** en aquest lot. Les dades i la migració de WEB no s'han alterat per aquesta correcció.

### Inspector de consumidor sense capacitat de lliurament

Nou `intranet/Uc002LegacyNoteHeldOutboxInspector.php` (blob `f3d7dae852ff89159be0847ea6bc270c054ab5c3`). És una verificació SELECT-only de l'outbox específic de notes, **no** una extensió del worker de rebuts fiscals. Primer localitza la matrícula, obre una transacció, bloqueja la mateixa inscripció abans de comanda/outbox, verifica ACTION `SAVE_SEND`, els hashes de comanda/outbox i rellegeix les notes WEB vigents. Rebutja identitats corruptes, estat desconegut, text canviat i HOLD duplicat. No fa cap SQL UPDATE/INSERT ni torna text de notes, adreça electrònica o destinatari al consumidor.

Retorna els estats explícits `HOLD_POLICY`, `CANCELLED`, `REVIEW_STALE_NOTES` i `REVIEW_DUPLICATE_HOLD` quan la lectura és íntegra, però **sempre `delivery_allowed=false`, `recipient_approved=false` i `mail_sent=false`**. Un futur consumidor amb una decisió aprovada de destinatari i plantilla encara haurà de tornar a validar la versió, autorització, claims/locks i política abans de qualsevol SMTP. Aquest inspector no és una autorització delegada per activar l'outbox.

**Proves executades sobre fonts byte-idèntiques a GitHub:** `php -l` dels dos nous fitxers PASS, `php intranet/tests/uc002-legacy-note-held-inspector-offline.php` **17/17 PASS** amb PHP CLI 8.4 i fake PDO. Valida terminalitat CANCELLED, una sola HOLD, text obsolet per un altre writer, duplicats, hash i matrícules, absències, claims prohibits, transaction ownership i COMMIT incert. [Evidència exacta](../../05-proves-i-evidencies/UC-002/2026-10-18-held-outbox-inspector-php84.log).

**Límits:** l'inspector encara no és una CLI d'operació ni un worker SMTP: és una peça de servei/contracte executable només en proves o per un consumidor futur. No existeix decisió aprovada del destinatari ni permisos/credencials MySQL8 acreditats. `uc002ObservacionsPagament.php` manté el **503 incondicional** i els GET antics el **410**. La primera F1 manual continua propietat de #929, sense atestació bancària independent aprovada ni emissor fiscal atòmic MANUAL.

**Estat del tram:** codi de coherència IMPLEMENTAT EN BRANCA, inspector PROVAT amb doble PDO, writer de 25 casos PENDENT D'EXECUCIÓ, integració/hosting/Mysql/SMTP **NO-GO**. Cap merge, DDL, desplegament, flags o enviaments.

## Continuació — `INSPECT_HOLD` d'observacions, no un enviament

L'endpoint existent `intranet/ajax/alumnes/uc002ObservacionsPagament.php` (blob `516a3e24bedc707a0c9275b462446beac08f4020`) consumeix ara l'inspector de només lectura mitjançant l'acció tipificada `INSPECT_HOLD`. El contracte posterior al 503 exigeix sessió amb dret d'edició UC-002, same-origin, CSRF, `POST application/json` amb les claus exactes `action`, `command_id`, `id_insc`, UUIDv4 i matrícula positiva. Comprova que la matrícula declarada coincideix amb la que l'inspector ha rellegit sota lock.

La resposta no retorna cap nota en clar ni email i **sempre `delivery_allowed=false`**. Un `HOLD_POLICY` és una petició de notificació retinguda per decisió pendent, no un enviament en curs. `REVIEW_STALE_NOTES` i `REVIEW_DUPLICATE_HOLD` són estats de diagnòstic, tampoc permeten enviar.

**503 preservat i executable:** `intranet/tests/uc002-legacy-note-http-disabled-offline.php` (blob `2674b915334d1ca91eb193fa2244d003630f74ce`), amb el blob de l'endpoint `516a3e24...` verificat per `git hash-object`. PHP 8.4: tots dos `php -l` PASS i **5/5 PASS** en GET, POST, PUT, HEAD i DELETE; cada resposta té `mutation_performed=false`, `notification_queued=false` i `mail_sent=false`. [Evidència exacta del gate](../../05-proves-i-evidencies/UC-002/2026-10-18-notes-inspect-http-boundary-php84.log).

**Límit:** l'acció `INSPECT_HOLD` continua inabastable per HTTP perquè hi ha 503 incondicional abans del `require_once`. Les comprovacions d'ACL/CSRF i lector de MySQL reals continuen NO EXECUTADES. No s'ha implementat destinatari autoritzat, cap transferència bancària o emissió de F1 manual. Cap merge, DDL, mail, flag o deploy.


## Reconciliació de branca amb main — 20/10/2026

**Main vigent revisat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **HEAD previ:** `704bfbcb956ccf44667ba3f348bfd5550ef62326`; còpia immutable de referència a `archive/uc002-1167-before-main-reconciliation-20261020`. L'auditoria per blob dels **22 paths de la PR** contra `main` i el seu merge-base `f35fe72b16ed4fea7f6a94cd91a01baf1e0a17bc` confirma que tots els fitxers nous continuen absents de main i que `intranet/alumnes-mostrar-alumne.php` conserva el mateix blob ancestral a main `7c047b7323a5b29e09ae98c31d4a3b7f4974324b`. Per tant, cap conflicte de fitxer o substitució de millores de main en aquest lot: **es preserven byte per byte els blobs PHP/JS/SQL i les proves de la branca**, excepte l'afegit documental d'aquesta nota.

**SUPERADA PARCIALMENT** la base de la PR del 18/10, no l'estat funcional ni el NO-GO. El JS canònic `intranet/js/alumnes-mostrar-alumne.js` encara depèn de #1130 (branca separada). `#903` continua portant el canal de cobrament amb 503, `#929` la primera F1 manual, i `#1185` la millora de l'inspector del modal. Aquesta PR no porta un nou writer fiscal ni autoritza SMTP: outbox `HOLD_POLICY` fins a decisió explícita de destinatari, plantilla i política. **Proves d'aquesta reconciliació:** contrast estàtic de blobs / ascensió i GitHub compare; la suite PHP/JS/HTTP/MySQL no s'ha executat de nou i les evidències anteriors són històriques. No s'ha aplicat DDL ni activat cap servei, flag o entorn.

## Continuació 23/10 — identitat de matrícula exacta en PREVIEW i INSPECT_HOLD

**Defecte reproduït amb PHP 8.4.24:** `filter_var(true, FILTER_VALIDATE_INT)` i `filter_var(1.0, FILTER_VALIDATE_INT)` retornen `1`. El `PREVIEW` anterior només aplicava aquest filtre a `id_insc` i podia convertir un JSON booleà/float en una matrícula diferent, malgrat la política estricta del parser `SAVE`. El validador del POST també imposava innecessàriament l'ordre textual `action,id_insc` en JSON. Això no és un defecte monetari ni confirma una lectura real: l'endpoint es manté 503 predispatch.

**Canvi exclusiu a #1167; mirall a #1218:** `Uc002LegacyPaymentNoteCommand::enrollmentId(mixed)` és ara un únic parser de matrícula positiva decimal exacta (enter o cadena de dígits, límit 2147483647), compartit per `SAVE`, `PREVIEW` i `INSPECT_HOLD`. Es rebutgen boolean, float, null, arrays, notació científica, zeros inicials, signes, espais i valors fora de rang amb 422 **abans de qualsevol SELECT WEB**. `PREVIEW` compara una allowlist de claus ordenades, independent de l'ordre JSON, però continua denegant camps addicionals.

- Parser: blob `6b41a24e6cec4ad2a2b15fd61889328d8315f643`.
- Adaptador POST encara 503: blob `847b5e17de27278dec38356f777dd83e27add448`.
- Test del parser ampliat amb 10 casos nous (identificadors vàlids, bool/float i estructures malformades, SAVE i PREVIEW, i inspecció estàtica del consumidor): blob `b8c4d78370d4d32fbdc73c18c99709507f484d8b`.
- **Evidència separada:** reproducció nativa del problema `filter_var` PASS; comparació del codi i paritat de blobs GitHub PASS; l'execució completa del test versionat sobre el checkout i les proves HTTP/MySQL/ACL resten **NO EXECUTADES** fins a verificar-les amb el HEAD exacte. No confondre el test escrit amb una suite verda.

**SUPERADA PARCIALMENT** la suposició antiga que la validació del `SAVE` protegia també el `PREVIEW` davant coacció de tipus JSON. No es modifica cap `CHARGE`, factura, camp econòmic, SMTP, esquema ni enviament; `SAVE_SEND` segueix `HOLD_POLICY` i pendent de decisió #1237. Flags OFF i HTTP 410/503 intactes, sense merge, DDL, FTP o desplegament.

### Contrast natiu addicional del parser d'identificador exacte — mateix SHA

S'ha reproduït amb **PHP 8.4.24 CLI** el mètode `enrollmentId` carregant una còpia local de **la classe sencera byte-idèntica** al blob GitHub `6b41a24e6cec4ad2a2b15fd61889328d8315f643` (contrast `git hash-object` i `php -l` PASS).

**27/27 comprovacions aïllades PASS, 0 FAIL:** 4 identificadors vàlids, 19 rebutjos de tipus/format/rang, una comanda `SAVE` amb ID exacte, dos rebutjos `SAVE` amb `bool/float` i el contracte d'intenció `SAVE_SEND` sense enviament. La primera execució del harness local comptava només 2 vàlids perquè PHP fusiona claus numèriques equivalents d'un array; s'ha corregit la fixture a parelles `[valor, esperat]` i reexecutat: 27 PASS. L'endpoint GitHub `847b5e17de27278dec38356f777dd83e27add448` supera una inspecció estàtica: dues crides al validador exacte i `503` + `return` abans de qualsevol include/connexió. **No s'han executat** els 38 tests del runner versionat al checkout actual, ni el POST HTTP real, ni PDO/MySQL; no sumar-los als 27 PASS aïllats.

**SUPERADA PER aquesta evidència**, exclusivament per al mètode pur exactament revisat, la nota provisional de «cap prova PHP nativa» de l'increment anterior. `SAVE_SEND` real, destinatari, SMTP, concurrència i activació continuen PENDENTS.

### Execució posterior del runner versionat i barrera CLI (23/10)

**SUPERADA PER aquesta execució** la qualificació provisional «runner versionat NO EXECUTAT» d'aquest increment. Es van reconstruir els **tres fitxers sencers byte-idèntics** als blobs GitHub indicats (parser `6b41a24...`, endpoint `847b5e17...`, runner `b8c4d783...`), i es van verificar els tres amb `git hash-object`.

Amb **PHP 8.4.24 CLI**: **3/3 `php -l` PASS**; `php intranet/tests/uc002-legacy-note-command-test.php` **38/38 PASS, exit 0**, incloent el nou control estàtic del POST. Un harness local suplementari que inclou el mateix endpoint amb GET/POST/PUT/HEAD/DELETE confirma **5/5 respostes 503 abans de dependències**, sense cap mutació declarada ni correus. No és HTTP real ni execució del codi inassolible darrere del `return`.

**Evidència versionada:** [log PHP 8.4, hashes i límits](../../05-proves-i-evidencies/UC-002/2026-10-23-legacy-note-exact-selector-php84.log). Les 27 proves aïllades anteriors es conserven com a antecedent però **no se sumen** als 38/38 del runner canònic. MySQL, concurrència, ACL/CSRF/HMAC, navegador, SMTP i cutover continuen NO EXECUTATS.
