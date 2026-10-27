# UC-111 · Correcció de checkpoints de Secretaria i cua de correus (27/10/2026)

**Propietari:** PR #1109 `fix/uc111-jasom-enrollment-atomicity-20261017` · implantació a la candidata, **no a main**. Tall inspeccionat inicialment `26a536e68a40c12ba132744febe7f13eba6089ee`. Cap migració, merge, bandera activada, SMTP, Redsys, registre fiscal o desplegament.

## 1. Decisions 1/2 explícites en tots els punts d'entrada

`intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` manté el **503 incondicional** per qualsevol mètode. La proposta subjacent transforma el valor extern `verificat` 0/1 a la decisió interna WEB/SIF `VALIDAT` 2/1; tanmateix `NoviceSecretaryCutoverGuard::requirePreclaim()` permetia un `desired` 3 des d'un consumidor directe, quan `observed=0`, i `requireCompleted()` podia tractar un `desired=0` com a `REJECTED`. Aquesta era una manca de comprovació al guard de contracte, no una activació de l'endpoint.

**Solució publicada:** `intranet/NoviceSecretaryCutoverGuard.php` exigeix `desired` estrictament 1/2 a `requirePreclaim` i `requireCompleted`; comprova `observed` estrictament 0/1/2, i conserva la comparació amb l'estat reusant i el `request_id` signat. Cap inferència sobre validació documental nova.

**Regressions:** `intranet/tests/uc111-secretary-cutover-guard-test.php` afegeix estats -1, 0, 3, 255, observats invàlids i replay 0/0, amb els casos positius originals.

## 2. Distingir cua SMTP buida d'un error de SQL

`sif/scripts/process-uc111-secretary-outbox.php` seleccionava una notificació PENDING amb `uc111NextNotification()`. Una fallada `PDO::query() === false` acabava retornant `''`, igual que una cua buida, i el worker publicava `ok=true/status=IDLE` tot i no haver pogut llegir la cua.

**Solució publicada:** servei sense efectes `sif/src/Service/NoviceSecretaryPendingNotificationSelector.php` consulta només quatre plantilles UC-111 PENDING i vençudes. `PDOStatement::fetchColumn() === false` és l'únic cas sense fila. Consulta retornada false, excepció durant query o fetch, UUID malformat o valor no textual → error 503 estable `UC111_SECRETARY_OUTBOX_SELECT_UNAVAILABLE`, capturat pel worker com a error tècnic. No envia, reclama, reprèn ni terminalitza cap notificació al selector. El worker usa aquest únic servei i conserva les verificacions de destinatari, journal, outbox i SMTP existents.

**Nou runner:** `sif/tests/run-uc111-secretary-pending-selector-offline.php` usa subclasses PDO/PDOStatement sense obrir connexions, i comprova el SELECT acotat, cua buida legítima, UUID majúscules/minúscules, consulta amb false, excepció a `query`, excepció a `fetchColumn` i fila malformada.

## 3. Proves locals realment executades

PHP 8.4.24 local, amb còpies exactes dels blobs publicats (calculat `SHA1("blob <size>\\0" + bytes)`):

| Fitxer | Blob Git exacte |
| --- | --- |
| `intranet/NoviceSecretaryCutoverGuard.php` | `13fc905089b713cfc3833e3229280609be912774` |
| `intranet/tests/uc111-secretary-cutover-guard-test.php` | `1b466a37f05654224d833736b6b07df4b23ab7cc` |
| `sif/src/Service/NoviceSecretaryPendingNotificationSelector.php` | `f37a0e4b5808f48303b69348ca27ba21d4d77bca` |
| `sif/tests/run-uc111-secretary-pending-selector-offline.php` | `6e6a6aad551a12569bd1630d13e40ebe05c71920` |
| `sif/scripts/process-uc111-secretary-outbox.php` | `6029565f019b0234e38c8c2e78cd9b6b314d97ce` |

- `php -n intranet/tests/uc111-secretary-cutover-guard-test.php`: **26 PASS / 0 FAIL**.
- `php sif/tests/run-uc111-secretary-pending-selector-offline.php`: **27 PASS / 0 FAIL**.
- `php -l` als dos serveis i als dos tests: **4 PASS**.
- Primer intent del nou runner **FAIL real** per excepció de PDO `query()` no normalitzada; corregit al selector, recompilats els blobs exactes i repetició **PASS**.
- El runner consolidat `sif/tests/run-uc111-consolidated-offline.sh` ja inclou explícitament el guard de Secretaria i inclou per patró `sif/tests/run-uc111*.php` el nou runner de cua. **No s'ha executat el runner consolidat sobre aquest HEAD**, ni la CI remota.

**Límits:** la còpia local per al test del nou selector utilitza un `autoload.php` mínim per aïllar-lo; l'autoload canònic del SIF es va inspeccionar i registra `Prisma\\Sif\\...` segons la ruta. Les proves no obren una base de dades ni envien SMTP. No són validació d'entorn, concurrència MySQL, xarxa o integració completa del worker.

## 4. Estat de cutover

El guard HTTP de Secretaria continua retornant 503, cap bandera pot activar-lo per si sola. El worker SMTP i les concessions es mantenen OFF. Falta qualificar permisos, sessions, esquemes, claus HMAC, DB real, SMTP i E2E, i després autoritzar explícitament el cutover. Les decisions de benefici JASOM, preu original i IVA no es reobren en aquesta correcció.
