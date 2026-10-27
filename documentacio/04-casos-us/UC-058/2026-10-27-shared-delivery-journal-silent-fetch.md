# UC-058 · Lectura del ledger i pertinença al journal UC-111: errors PDO silenciosos

**Data:** 27/10/2026. **Branca:** `integration/uc002-023-047-058-postcommit-20261026` ([PR #1331](https://github.com/orgmeriemprismacat-del/verifactu/pull/1331)). **Referència `main`:** `85f5205795b3e4051810d6a3d2fc499ae1733cfb`. Treball implementat **només en candidata**, no a `main`, sense merge, SMTP, DDL, flags ON ni desplegament.

## 1. Defectes i correccions implementades

**Ledger de lliurament.** `NotificationOutboxDeliveryService::one()` ja rebutjava un `prepare()/execute() === false`, però `PDOStatement::fetch(PDO::FETCH_ASSOC) === false` encara es convertia en fila absent sense examinar SQLSTATE. Un error silenciós en una lectura bloquejada podia provocar una resposta `not found` en lloc d'una incidència. Ara `fetch() === false` només és absència quan SQLSTATE és `00000` o `02000`; en la resta de casos es llança excepció abans de `CLAIMED/CANCELLED/SENT/FAILED`.

**Frontera de UC-111 usada pel `claim` compartit.** `NoviceSecretaryOutboxDeliveryGate::hasJournalBinding()` podia retornar `false` si `execute()` fallava en `PDO::ERRMODE_SILENT` i `fetchColumn()` retornava `false`. Això no acreditava que la notificació estigués desvinculada del journal. Ara es comprova `prepare`, `execute() === true` i el SQLSTATE de `fetchColumn() === false`; un error torna `503` i no autoritza el consumidor genèric. Es manté l'excepció normativa existent d'una **taula journal absent** (`PDOException` `42S02` / MySQL `1146`) i no es modifica ni el journal ni l'ordre de locks `journal → outbox`.

**Àmbit limitat:** dues funcions existents; sense nou worker, sense reintents de `SENDING`, sense SMTP inline ni diners. El fitxer del gate UC-111 és compartit amb la [PR propietària #1109](https://github.com/orgmeriemprismacat-del/verifactu/pull/1109); cal reconciliar-lo en integrar, no fer un merge massiu de l'altra branca.

## 2. Proves i grau d'acreditació

- Test nou versionat `sif/tests/run-uc058-uc111-journal-membership-no-db.php` (9 casos) i regressió ampliada `sif/tests/run-uc058-outbox-pdo-guards-no-db.php` (un cas de `fetch() === false` amb SQLSTATE d'error). El gate `sif/tests/run-uc058-implementation-offline.php` conté **21 suites preparades**.
- **PHP 8.4.24 executat**: test de journal **9/9 PASS** contra una classe reduïda que conté el mètode `hasJournalBinding()` literal del blob GitHub (FNV1a32 `a2da91bc`, 1.584 caràcters); el fitxer **del test** és literalment idèntic al blob versionat. Test local de tres mètodes de ledger **22/22 PASS** amb còpia dels mètodes exactes; `one()` coincideix amb GitHub (FNV1a32 `5ffb31c0`, 893 caràcters). No és una execució de tota la classe `NotificationOutboxDeliveryService`.
- Tres mutacions negatives detectades: ometre el guard d'`execute()` del journal, ometre el control SQLSTATE del journal, o ometre el control SQLSTATE del ledger fan fallar les proves locals. Els codis originals, restaurats, tornen a passar.
- **No s'ha executat el gate de 21 suites ni les dues classes completes en un checkout real.** Tampoc MySQL8, dues sessions, consulta journal real, HTTP, SMTP/QA, Redsys o DEV. [Evidència acotada](../../05-proves-i-evidencies/UC-058/2026-10-27-shared-delivery-journal-silent-fetch.json).

## 3. Criteris de merge i release

Verificar en checkout complet el test de propietat UC-111 i l'acceptació conjunta UC-002/023/047/058 amb MySQL8. Revisar amb el front #1109 qualsevol solapament abans de promocionar el canvi compartit. L'ajornament de les validacions conjuntes és a [#1239](https://github.com/orgmeriemprismacat-del/verifactu/issues/1239). **DRAFT/NO-GO** per merge, FTP, activació, DDL, pagaments i AEAT.
