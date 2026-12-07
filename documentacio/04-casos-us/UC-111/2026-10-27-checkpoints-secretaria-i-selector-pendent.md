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

## 5. Continuació posterior — PDO silenciós i dependència real PAY

**Defecte reproduït amb PHP abans de corregir-lo:** `fetchColumn() === false` no prova sempre que l'outbox està buit amb `PDO::ERRMODE_SILENT`: pot coexistir amb un SQLSTATE d'error. El primer runner ampliat va fallar en el cas `false + HY000` perquè `next()` retornava `''`, i el worker publicava potencialment `IDLE`.

**Correcció executable:** `NoviceSecretaryPendingNotificationSelector::next()` valida `$stmt->errorCode() === '00000'` després de `fetchColumn()`. Només `false + SQLSTATE 00000` es considera `IDLE`; `false + HY000`, fila amb UUID aparentment vàlid i error pendent, lectura malformada i excepció de PDO es converteixen en error estable 503, mai èxit fictici. Manté la consulta única i sense efectes, i no reintenta ni envia missatges.

**Regressions realment executades localment:** `php sif/tests/run-uc111-secretary-pending-selector-offline.php` **29 PASS / 0 FAIL** i dos `php -l` **PASS**, PHP 8.4.24 amb classes PDO/PDOStatement simulades i sense credencials, BD ni SMTP. Els blobs executats coincideixen amb GitHub: selector `daf935a7b5332208a744c39dc8dba0538671b9ff` i test `dd88ca195ac493f88f286f07457fb07c5ec82bb2`. El resultat substitueix només els antics 27 casos del mateix runner; NO s'ha executat tota la suite consolidada d'aquest nou HEAD.

**Defecte de dependència PAY detectat al manifest:** `sif/config/pay-domain-deployment.json` contenia `scripts/process-uc111-secretary-outbox.php` però no la classe `src/Service/NoviceSecretaryPendingNotificationSelector.php` que el worker invoca. S'ha afegit **una sola vegada** a `sifFiles`, al costat d'altres `NoviceSecretary*`, sense copiar paquets ni desplegar. Manifest canònic vàlid JSON, blob `0f65c26e028b59ad94266be07f3044212bf4043e`, amb selector i worker presents.

El runner `sif/tests/run-uc111-secretary-mail-worker-disabled.php` (blob `9f55c50bed6bf04b7714d292ff0da9b9c365bd8d`) ara comprova explícitament el manifest, la unicitat de l'entrada, la presència del fitxer i que el worker cridi la classe canònica i no la selecció inline obsoleta. **La nova comprovació del manifest no s'ha executat en checkout complet:** s'ha verificat estàticament el contingut JSON publicat i la crida del worker; cal reexecutar el runner sobre la PR íntegra abans del GO.

**Estat de seguretat:** Secretaria HTTP continua en 503 incondicional, el worker SMTP està OFF, sense cap credencial o missatge real. Sense migracions, merge a main, FTP o activació d'entorn. `main` ha avançat i el canvi `00-control/01-governanca/registre-decisions.md` se solapa amb la branca; NO reconstruir automàticament l'HEAD per sobreescriure decisions d'altres UC.


## 6. Continuació 27/10 — prova explícita del doble checkpoint de Secretaria

**Font real del contracte:** `sif/public/api/novice-promotion/manage.php` envia `notification_outbox_queued=true` després que `NovicePromotionSecretaryNotificationService::enqueueConfirmedDecision()` i `NoviceSecretaryDecisionJournalRepository::confirmOutbox()` hagin finalitzat; el `journal` incorpora `request_id`, `state` i `idempotency_reused` booleà (vegeu `summary()`). L'endpoint de la intranet segueix un **503 incondicional** abans de carregar dependències i no s'ha alterat.

**Defecte real a la candidata #1109:** `NoviceSecretaryCutoverGuard::requireCompleted()` acceptava un JSON `ok=true`, `journal.state=OUTBOX_QUEUED` i `decision=VALIDATED/REJECTED` encara que faltés l'indicador independent `notification_outbox_queued`, fos fals o tingués tipus incorrecte. `requirePreclaim()` també tolerava `journal.idempotency_reused` absent/textual quan la decisió WEB observada encara era pendent, i no exigia reutilització per acceptar una fase de journal ja avançada.

**Correcció publicada a la mateixa PR:** el guard exigeix `notification_outbox_queued === true` per al checkpoint final; al preclaim exigeix `idempotency_reused` de tipus `bool` i `true` si la fase és posterior a `REQUESTED`. Els estats interns de decisió continuen estrictament 1/2 i la verificació d'actor/payload es manté al SIF. No s'ha afegit cap concessió, pagament, SMTP, DDL, flag ni activació del handler.

**Prova real local reproduïble amb PHP 8.4.24:** `php -n -l` dels dos fitxers **2 PASS**; `php -n intranet/tests/uc111-secretary-cutover-guard-test.php` **37 PASS / 0 FAIL** (abans 26). Regressions negatives: outbox absent, false, zero, `"true"`, 1; marker de replay absent, text, int; fase avançada sense reutilització; replay avançat vàlid. Verificats contra SHA de blobs Git executats: guard `bb3912845aefa67a9352c1322bdc202ebcebafec`, runner `07daf1fead6d1233c73650d6edb0260e7249d39b`.

**Qualificació:** únicament proves PHP de contracte pur i revisió de payload de l'API; no equival a MySQL real, sessió autenticada, signatura HMAC real, enviament SMTP ni cutover. La suite consolidada UC111 del nou HEAD i CI remota **no executades en aquest tall**. La PR continua OPEN/DRAFT, sense merge a main ni desplegament.


## 7. Tancament del lot de coherència WEB/SIF — 27/10/2026

**Comprovació funcional addicional, sense nova regla de negoci:** un journal de Secretaria que ja es troba en `LEGACY_COMMITTED`, `SIF_PROJECTED` o `OUTBOX_QUEUED` diu que la decisió original WEB ha quedat confirmada. Si, en fer un replay autenticat, `LegacyNoviceValidationLookup` encara observa `VALIDAT=0`, existeix una divergència: **no s'ha de convertir la reutilització de l'idempotency key en permís de reescriure**. Per això `NoviceSecretaryCutoverGuard::requirePreclaim()` ara exigeix `observed===desired` quan l'estat del journal ha progressat. Es manté permès `REQUESTED` amb `observed=0` en la primera mutació, i el replay `REQUESTED` amb WEB ja confirmat i `idempotency_reused=true`.

**Prova executada sobre blobs finals:** `php -n intranet/tests/uc111-secretary-cutover-guard-test.php` → **42 PASS / 0 FAIL**; `php -n -l` sobre guard i test → **2 PASS**. Inclou tres casos negatius de journal avançat amb WEB pendent i tres replays avançats coherents. SHA exactes comparats entre còpies PHP executades i GitHub: `intranet/NoviceSecretaryCutoverGuard.php` `e66104985a8de3783f05a5014f07a29ee91aef85`; `intranet/tests/uc111-secretary-cutover-guard-test.php` `ea94d5e135dcf5774b64403ee9091a051cc0a877`. Aquest resultat **substitueix** les 37 comprovacions del mateix runner del lot anterior: no les sumar com a tests independents.

**No és un cutover:** `intranet/ajax/alumnes/sendMsgValidatProfessorNovell.php` conserva el 503 incondicional abans de carregar el guard, les flags continuen OFF i no s'ha tocat el servei fiscal o de correu. No executada la suite completa consolidada del nou HEAD, MySQL real, HTTP/HMAC ni SMTP. Pendent reconciliar `main` amb cura: el registre canònic de decisions és compartit i no autoritza un rebase forçat que esborri altres UC.


## 8. Continuació 27/10 — errors silenciosos de mysqli al writer i al lector WEB

**Defecte contrastat al writer real:** `intranet/LegacyNoviceDecisionWriter.php` ignorava els retorns `false` de `bind_param('i')`, `store_result()`, `bind_result()` a la consulta SELECT i `bind_param('ii')` abans de l'UPDATE. Quan mysqli funciona sense excepcions, un camí podia arribar al `commit()` sense haver confirmat totes les precondicions de lectura/escriptura. S'han afegit comprovacions explícites i excepció abans de donar cap resultat `UPDATED/REUSED`. Conserva BEGIN, lock, CAS d'una fila, commit i rollback existents; no envia correus ni projecta SIF.

**Prova local executable del fitxer Git exacte:** writer publicat `57e2d1f7aee2925ce0fa276d0862af4f66c9121d`; PHP 8.4.24 `php -n -l` PASS; fixture aïllada de `mysqli` (creada al contenidor d'auditoria, no incorporada al repositori) **52 PASS / 0 FAIL**, incloent denegacions de bind/store/bind_result, errors d'execució, commit i transicions/replays. S'ha reconstruït la **versió anterior exacta**, blob `4d545b38b5059abc92149b08139acb8036d2d98b`, i la mateixa fixture ha fallat amb `silent driver failure accepted: bind_select` (exit 255). És evidència de regressió reproduïda i reparada, no un test MySQL. El runner canònic `intranet/tests/uc111-legacy-decision-writer-runtime-test.php` (blob `0826e89e3a61447ad04c332282ff560a25f1978a`) s'ha ampliat amb les quatre fallades injectades; **aquest runner publicat complet no s'ha executat** en aquest tall i no se li atribueixen els 52 casos de la fixture independent.

**Defecte similar al lector real de WEB:** `intranet/LegacyNoviceValidationLookup.php` ignorava `set_charset('utf8mb4')`, `bind_param()`, `store_result()`, `bind_result()` i `fetch()`; a més, una connexió amb `connect_errno` no arribava a `finally` per tancar-se. Ara comprova tots els passos, exigeix resultat únic JASOM i estat cru estrictament 0/1/2; tanca statement i mysqli tant en èxit com en error. No canvia la font autoritativa: el fitxer privat `parametres-connexio-web.php`, no la base Intranet.

**Nou runner canònic publicat i executat amb bytes idèntics:** `intranet/tests/uc111-legacy-validation-lookup-runtime-test.php` crea i elimina en un directori temporal una còpia del lector i una configuració fictícia, amb classe mysqli sintètica; no obre cap DB. PHP 8.4.24 `php -n`: **23 PASS / 0 FAIL**, `php -n -l`: PASS. Blobs Git comparats: lector `67b41c56dd51305a1ef1c43d87246d6828f198c4`, test `5ec6c6aa6432864ee1d40ed4d46d9c9dec5c92b6`. Cobreix 6 estats acceptats, 16 casos de dada/fallada i ID d'entrada invàlid, comprovant el tancament de connexió i statement.

**Suite d'integració de proves:** `sif/tests/run-uc111-consolidated-offline.sh` i `sif/tests/run-uc111-secretary-safe-pure.sh` ara inclouen el nou runner (SHA respectivament `a0af7ecb6278456b31ec28a0f7f5a8d2853cec3f`, `2c416cfab7b9b1047d8e10cbca09b9df87760583`). No s'ha executat **tota** la suite consolidada amb aquests canvis. S'han executat amb els blobs exactes **75 comprovacions locals en dos conjunts diferenciats i tres lints**, sense credencials, PDO/MySQL, HTTP/TLS/SMTP reals ni cutover.

**Estat:** CODE EN BRANCA / PROVES OFFLINE ACOTADES; Secretaria HTTP segueix amb 503 incondicional. No es pot inferir GO d'aquestes proves, ni s'ha fet merge, DDL, activació, SMTP, Redsys o desplegament. La conciliació global amb `main` continua separada perquè comparteix `registre-decisions.md` amb altres fronts.


## 9. Continuació 27/10 — `request_id` canònic de Secretaria sense coercions

**Defecte:** `sif/public/api/novice-promotion/manage.php::requiredRequestId()` feia `trim((string)$value)`. Dades JSON internes signades però mal formades com `true` o un array es podien convertir en `"1"` o `"Array"`, que superaven la regex d'un identificador durable. A més, els salts de línia/control als extrems podien desaparèixer amb `trim()`, provocant col·lisions semàntiques de claus d'idempotència.

**Correcció:** exigeix `is_string($value)` abans de validar, rebutja qualsevol byte de control `0x00–0x1F` o `0x7F` **abans** de `trim` i conserva només el trimming històric d'espais exteriors. Mantenim el límit de 120 bytes i el conjunt `[A-Za-z0-9._:-]`. Cap canvi al format de les peticions correctes, actors, estats, facturació o concessions.

**Proves publicades:** ampliat el runner canònic `sif/tests/run-uc111-manage-input-pure.php` amb cinc valors positius i 24 negatius de la nova validació, inclosos booleans, arrays, objectes, float, CR/LF/TAB, nul, noms Unicode i longitud. Els tests nous continuen lligats a la resta del runner GET/no-DB existent. `SifException::validation()` del nucli real retorna 422 (blob `666b776e462322f5112b52908a178e9a026cc979`).

**Prova local executada:** PHP 8.4.24 `php -n -l` i funció real de `requiredRequestId` extreta del controlador amb una classe `SifException` mínima compatible; **29/29 comprovacions PASS** (5 positives, 24 negatives) i lint PASS. **Això no és l'execució sencera del runner publicat ni un check HTTP/HMAC**: no hem materialitzat el checkout complet al contenidor d'aquesta auditoria. L'antic contracte acceptava coercions dels tipus esmentats i salt de línia exterior; el nou no.

**SHA de blobs Git exactes finals:** controlador `sif/public/api/novice-promotion/manage.php` `ab74ae05bc93887fe99bfb0967aa1ec0e723a531`; runner `sif/tests/run-uc111-manage-input-pure.php` `386f5e69a1b53d6390b284c32eece92a43151e5d`. La prova local aïllada és una reproducció del cos de la funció, **no s'afirma identitat completa de blob entre fitxer local i controlador**.

**Estat:** IMPLEMENTAT EN #1109, PROVAT amb contracte pur aïllat; CI completa, MySQL, HTTP real i cutover de Secretaria NO-GO. L'endpoint INTRANET conserva 503 incondicional i cap flag, SMTP, DDL, Redsys ni pagament s'ha activat.
