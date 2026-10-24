# UC-054 — Consolidació del límit d'intents del capçal fiscal

**Data:** 20/10/2026. **Estat:** implementat i provat offline en la [PR integradora #1147](https://github.com/orgmeriemprismacat-del/verifactu/pull/1147), **no fusionat a main**. Baseline: `main@2e896a69ed75921cf65d157b1264f8590341eec5`, integradora abans del canvi `#1147@d82658eb439f32f3c10e728c76ae10a5f027f2e0`. Canvis de codi: `dcc6db8e618a689cfc440f7384a31d9a0a7982df`; proves/workflow: `88cc15df689a88051247c943dc50cf08f14a758d`. No es fa merge ni activació.

## Regla vigent i defecte reproduït

El worker `sif/src/Aeat/SerialWorker.php::runOnce` mira el **primer registre no SENT per ID**. Per a `STATUS IN ('PENDING', 'RETRY')`, si `ATTEMPTS >= maxAttempts`, converteix el registre a `DEAD_LETTER` amb incidència, *abans* de SOAP. Això ja formava part del codi de main. La política d'alertes de #1147 anterior no comprovava els intents del head, i podia informar preflight preparat malgrat que el worker no enviaria el capçal.

La correcció **no canvia el comportament fiscal ni autoritza un retry**: afegeix l'alerta operativa `AEAT_HEAD_ATTEMPTS_EXHAUSTED` quan `head.status` és PENDING/RETRY i `head.attempts >= maxAttempts`. CLI (`ready_to_send`) i API (`queue_operationally_ready`, `ready`) passen a fals amb aquesta alerta. El quart paràmetre de `AeatQueueOperationalAlerts::evaluate` conserva valor per defecte 3 per compatibilitat però tots dos consumidors reals obtenen el **màxim configurat** de `$config['aeat']['max_attempts']`, igual que `run-aeat-worker.php`. Un valor no positiu falla tancat. No es modifica `sif/config/sif.php` ni el circuit de persistència.

## Casos frontera

| Primer STATUS <> SENT | ATTEMPTS | Límit | Comportament de preflight |
|---|---:|---:|---|
| PENDING | 2 | 3 | Sense alerta d'esgotament |
| PENDING | 3 | 3 | `AEAT_HEAD_ATTEMPTS_EXHAUSTED` |
| RETRY | 4 | 4 | `AEAT_HEAD_ATTEMPTS_EXHAUSTED` |
| RETRY | 3 | 4 | Sense alerta d'esgotament |
| REVIEW | 3 | 3 | `AEAT_REVIEW_REQUIRED`, sense segon avís d'intents |
| PROCESSING | 3 | 3 | Sense aquesta alerta (gestió pròpia de lock/stale) |
| DEAD_LETTER | 3 | 3 | Política de DEAD_LETTER ja existent |
| Sense capçal | — | 3 | Cap alerta d'esgotament, però resta de gates aplicables |

El preflight no és una promesa de processament immediat; `RETRY` encara pot esperar `NEXT_RETRY_AT`. Les consultes de mètriques són SELECT independents, **no snapshot transaccional**. El worker continua decidint sota `GET_LOCK` i `FOR UPDATE`, sense confiar en el resultat del preflight.

## Dependències i fitxers

- Política pura: `sif/src/Service/AeatQueueOperationalAlerts.php`.
- Consumidors read-only: `sif/scripts/preflight-aeat-worker.php` i `sif/public/api/aeat/operations.php`.
- Regressions: `sif/tests/run-uc054-queue-alerts-pure.php`, `sif/tests/run-uc054-attempt-budget-gap-no-db.php`, `sif/tests/Integration/AeatOperationsPreflightContractTest.php`, `sif/tests/Integration/AeatWorkerPreflightScriptTest.php`, `sif/tests/run-uc054-preflight-contract-no-db.php`, workflow `.github/workflows/uc054-queue-preflight.yml`.
- Lectura de head/locks/HOLD: `sif/src/Repository/FiscalQueueMetricsRepository.php` **sense canvis** en aquest lot; manifest PAY de #1147 conserva entrada obligatòria de classe d'alertes.
- Intranet: `intranet/js/sif-registres-aeat.js` ja representa `queue_alerts` i `queue_head` a #1147; **pàgina i bridge segueixen HTTP 503**. No tocar propietat #975/#995 ni retirar barreres.
- Recuperació activa `FiscalQueueProcessor::recoverStaleLocks` (rellotge PHP vs MySQL) continua al front UC-077 [#922](https://github.com/orgmeriemprismacat-del/verifactu/pull/922) i no es duplica.

**SUPERADA PER aquest canvi** la troballa `KNOWN_GAP` de [reauditoria anterior](2026-10-20-auditoria-paritat-i-recuperacio.md); el mateix fitxer de reproducció s'ha reorientat a regressió de PASS. **No superada:** `PROP-UC054-QUEUE-HEAD-2026-10-18-01`, proposta encara PENDENT DE RATIFICACIÓ sobre DEAD_LETTER posterior al capçal, sense alterar llindar ni desbloquejar-lo.

## Proves, CI i entorn

**Executades realment en arbre aïllat, byte-exact amb `git hash-object`:** PHP 8.4.24 política 54/54 PASS, pressupost 9/9 PASS, PDO sintètic 6/6 PASS; Node 22.16.0 manifest fixtures 5/5 PASS. **Total 83/83, exit 0** (inclou nou runner de 9 contractes PHP CLI/API). PHP lint de **14/14** fonts i runners PHP reconstruïts amb hash exacte, i sintaxi Node PASS; cap accés a BD o API. [Evidència amb SHA](../../05-proves-i-evidencies/UC-054/2026-10-20-intents-esgotats-offline.json).

**PASS executat en subconjunt byte-exact:** `php sif/tests/run-uc054-preflight-contract-no-db.php` **9/9 PASS**, amb fonts reconstituïdes i contrastades amb SHA Git.

**NO EXECUTAT en aquesta passada:** checkout íntegre de tot el repositori, `--check-current` amb fitxer físic manifest complet, MySQL 8/concurrència/locks reals, HTTP/HMAC/CSRF/RBAC, SMTP, AEAT TEST/PROD, release real, PRE/PROD i navegador. GitHub Actions UC-054 run `39365292879` figura `failure`, però job `118440640281` té `steps=null` i `logs_url=null`, així que cap assert de codi acreditat des d'Actions.

**Estats separats:** documentat i codificat en #1147; proving = offline 74 casos; verificació d'entorn = no; merge = no; desplegament = no. **NO-GO PRE/PROD**. Sense FTP, DDL, flags, certificat, secrets, enviament, notificacions reals ni alteracions fiscals.

### Revalidació addicional de contractes sense BD — 20/10/2026

El runner `php sif/tests/run-uc054-preflight-contract-no-db.php` s'ha executat després, reconstruint tots els fitxers llegits com a **blobs Git byte-exact**: **9/9 PASS (exit 0)**. Total consolidat offline de cinc runners: **83/83 PASS**. `php -l` **14/14 PASS** i `node --check` PASS. La nota inicial `NO EXECUTAT runner de 9 contractes` és **SUPERADA PER aquesta execució**. No és un checkout complet, ni CI funcional, ni prova HTTP/BD/AEAT. [Evidència actualitzada](../../05-proves-i-evidencies/UC-054/2026-10-20-intents-esgotats-offline.json).

## Reconciliació read-only del nou main — 20/10/2026

**Main actual consultat:** `0e2d556e8c12c67d9f3e128f37069dbf1ea2de54` contra l'anterior `2e896a69ed75921cf65d157b1264f8590341eec5`: GitHub retorna **7 commits posteriors i 21 rutes canviades**. Cap ruta coincideix amb les 14 rutes modificades per la continuació UC-054 des de `#1147@d82658eb439f32f3c10e728c76ae10a5f027f2e0`. Les rutes noves inclouen `sif/src/Aeat/FiscalSnapshotFactory.php`, `InvoicePayloadValidator.php` i WEB/UC-087, que són **dependències de l'emissió fiscal**, no codi per substituir des de UC-054. **No s'han rebasat ni fusionat les branques**.

La desconnexió de paths és **revisió estàtica**, no compatibilitat integrada provada sobre el nou main. Aquesta prova offline de 83/83 continua vàlida només als blobs de #1147 documentats; cal reconciliar el HEAD conjunt abans del merge autoritzat. Les rutes d'UC-054 de main no s'han donat per integrades per haver avançat main.


## Sanejament addicional de configuració del worker — 20/10/2026

L'aplicació comuna de `SIF_AEAT_MAX_ATTEMPTS`, `SIF_AEAT_BASE_RETRY_SECONDS` i `SIF_AEAT_MAX_RETRY_SECONDS` ja no pot convertir valors explícits invàlids en defaults silenciosos. Vegeu [validació de configuració de reintents](2026-10-20-validacio-configuracio-reintents.md), el runner offline i el workflow UC-054. És codi en la integradora #1147, no integrat a main ni activat en cap entorn. Proves noves i GO separats.
