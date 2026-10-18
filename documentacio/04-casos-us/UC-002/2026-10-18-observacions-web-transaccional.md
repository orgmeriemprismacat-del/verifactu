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
