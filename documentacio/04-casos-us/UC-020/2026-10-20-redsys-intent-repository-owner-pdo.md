# UC-020 / UC-016 — Repositori d'intencions Redsys: lectures idempotents i insercions PDO

**Data:** 20/10/2026. **Main revisat:** `2e896a69ed75921cf65d157b1264f8590341eec5`. **Branca propietària:** [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976), HEAD previ `279ba83da0d7b57c93eb39dad19f5848f2c865a2`. Aquesta PR és DRAFT i encara no s'ha integrat a main. Es corregeix la font canònica `sif/src/Repository/RedsysPaymentIntentRepository.php` **dins de la PR propietària**, no es duplica a #1162.

## Fonts verificades

| Fitxer | Blob SHA GitHub |
| --- | --- |
| Repositori Redsys de main i de la branca #976 previ al lot | `735edecb4cd2247693c1fd6e1a6786937d054204` |
| Repositori endurit en la mateixa branca #976 | `931752d2db5a2b5df756b08d7ee5ea3ce25bf127` |
| Runner nou `sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php` | `2b830e4094d89124eb6bb6a512e9e7b76a527223` |

## Error i contracte reparat

El checkout AP i altres canals comparteixen `RedsysPaymentIntentRepository`; una consulta fallida en `PDO::ERRMODE_SILENT` no pot interpretar-se com una ordre `DS_ORDER` lliure, un `UUID_INTENT` absent, una cua d'intencions no notificades buida o cap notificació validada. Tampoc es pot respondre com a `PENDING` una inserció que el driver ha rebutjat.

**Correcció selectiva, sense canviar SQL ni models de negoci:**

- `findByDsOrder` i `findByUuid`: exigeixen `prepare/execute` correctes; `fetch=false` representa absència només amb SQLSTATE `00000/02000`; error o SQLSTATE desconegut → `SifException::unavailable(503)`, amb `FOR UPDATE` intacte.
- `findUnnotifiedBySource`/`findUnnotifiedByIdpag`: rebutgen `prepare/execute/fetchAll=false` i errors PDO com a `503` en lloc de `[]`. Conserven `LIMIT 2`, paràmetres, locks i l'exclusió explícita d'intencions retirades verificades.
- **Important:** amb esquema additiu `redsys_verified_intent_retirement` absent, només un **PDOException identificat explícitament** com MySQL `42S02/1146` durant la consulta amb exclusió permet reintentar la consulta original conservadora **sense** retirar cap bloqueig. Qualsevol fallada PDO silenciosa en la consulta continua en 503; no prova que la migració sigui absent.
- `hasValidatedNotificationForSource`: `fetchColumn=false` amb SQLSTATE `00000/02000` significa absència legítima; `null`/error és 503, no un resultat fals de notificació.
- `markReviewByDsOrder`: exigeix `execute=true` i recompte de files no negatiu; `rowCount>1` conserva el rebuig de múltiples registres. Zero/una fila conserva el comportament preexistent.
- `insert`: exigeix `prepare/execute=true` abans de retornar un rebut lògic. En `PDO::ERRMODE_EXCEPTION`, la **PDOException de clau duplicada es propaga sense alterar** perquè `RedsysPaymentIntentService::create` en comprova `23000/1062` i llegeix el guanyador sota `FOR UPDATE`. Capturar indiscriminadament totes les PDOException com 503 trencaria aquesta recuperació; no s'ha fet.

No s'han modificat `RedsysPaymentIntentService.php` ni `RedsysCoursePaymentIntentService.php`; la font compartida del repositori i el servei d'intencions de la branca de #976 es mantenen en el mateix front. Les confirmacions fiscals són independents: el registre d'intenció no crea ni acredita un `CHARGE` o una factura.

## Regressions executades sense serveis

**PHP 8.4.24 CLI, test amb les fonts PHP reals i PDO sintètic.** El blob de repositori s'ha reconstruït byte-idèntic i el hash `git hash-object` local coincideix amb GitHub `931752...`. Comandes:

```sh
php -l sif/src/Repository/RedsysPaymentIntentRepository.php
php -l sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php
php sif/tests/run-uc020-redsys-intent-repository-pdo-offline.php
```

**Resultat local: 70 PASS / 0 FAIL, exit 0. Sintaxi 2/2 PASS.** Cobertura: consulta DS_ORDER/UUID amb `FOR UPDATE` i paràmetres, consulta legítimament buida, errors PDO silenciosos/excepcionals a `prepare/execute/fetch/fetchAll/fetchColumn/errorCode`, consulta d'intents no notificats i propietat IDPAG, exclusió del ledger de retirement, fallback 42S02/1146, query de notificació VALIDATED, `UPDATE REVIEW`, recompte negatiu o múltiple i les 12 columnes d'INSERT. **PDOException duplicada preservada**, diferent de `execute=false` que retorna 503.

**Aquesta regressió executa el repositori real, NO el servei complet ni un callback Redsys**. No s'ha provat MySQL amb dues sessions, recuperació d'intents després d'un commit incert, targetes TPV, pagament real, factura SIF, QR/AEAT ni preproducció. Els tests HTTP/HMAC/FTP, GRANTs i les migracions també segueixen expressament NO EXECUTATS. GitHub Actions únicament acredita resultat si mostra els passos executats del HEAD final.

## Integració amb UC-020

- [#1060](https://github.com/orgmeriemprismacat-del/verifactu/pull/1060) ja conté en branca propietària el canvi del checkout AP `PrismaStudentCourseCheckoutService` per lectura d'intencions i `begin/commit/rollback` fail-closed; no hi ha duplicació d'aquest servei.
- [#1162](https://github.com/orgmeriemprismacat-del/verifactu/pull/1162) conserva la validació AP, els locks i el ledger, provats offline; encara DRAFT.
- [#1143](https://github.com/orgmeriemprismacat-del/verifactu/pull/1143) continua essent el front propietari de cobertura F1 abans de cobrament.
- #1156/#963 WEB/AP i preview, #1052 preus/PriceGuard, #973 documental amb decisions fiscals pendents.

**Estat UC-020:** part tècnica de l'intent Redsys implementada i provada en la branca propietària, global **PARCIAL / NO-GO**, sense merge, DDL, flags, SMTP, dades reals ni desplegament.