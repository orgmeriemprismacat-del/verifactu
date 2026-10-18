# UC-054 — Regla tècnica de preparació operativa davant capçal bloquejat i HOLD AEAT

**ID de proposta:** PROP-UC054-QUEUE-HEAD-2026-10-18-01  
**Estat de decisió:** **PENDENT DE RATIFICACIÓ / PENDENT DE DECISIÓ** de la responsable. El missatge «fes» autoritza continuar l'execució de l'auditoria, però no s'interpreta com una aprovació fiscal o d'activació de producció.  
**Abast:** diagnòstic de cua per CLI i API HMAC/READ, no política de remissió, alteracions de registres ni reactivació de jobs.  
**Codi candidat:** PR #924, branca `audit/uc054-queue-review-preflight-20261015` (encara no integrada a `main`).  
**Main comprovat abans de la proposta:** `59e0ef56ade92a3cc46469a287441e8de6736ce9` (cal revalidar HEAD abans de fusionar).

## Problema i antecedents

`SerialWorker::runOnce()` i `FiscalQueueRepository::claimNext()` seleccionen el primer element amb `STATUS <> 'SENT'` ordenat per `ID`. `REVIEW` i `DEAD_LETTER` al capçal bloquegen la cadena fins a una conciliació/decisió independent. `FlowControlledTransport` persisteix `aeat_worker_state.NEXT_SEND_AT = '9999-12-31 23:59:59'` quan el termini remot encara no és conegut; el worker detecta expressament aquest sentinel com `FLOW_CONTROL_HOLD_REQUIRES_REVIEW`.

El preflight històric feia servir només els comptadors agregats, llindars configurats, `due` i `stale_locks`; podia informar `ready=true` quan hi havia capçal `DEAD_LETTER` per sota del llindar o un HOLD persistent del control de flux. El preflight no és prova de recepció/acceptació AEAT i no és autorització d'enviament.

## Contracte tècnic proposat i codificat en branca

1. **Alertes agregades:** mantenir `DEAD_LETTER_THRESHOLD` quan `counts.DEAD_LETTER >= SIF_AEAT_DEAD_LETTER_ALERT`; no convertir el llindar comercial/operatiu en una autorització de passar per sobre d'un capçal bloquejat.
2. **Bloqueig per capçal `DEAD_LETTER`:** si el capçal és `DEAD_LETTER` i el llindar agregat encara no salta, emetre `AEAT_DEAD_LETTER_HEAD_BLOCKED`; `ready_to_send` (CLI) i `ready` (API) són falsos. Amb el llindar agregat activat, conservar `DEAD_LETTER_THRESHOLD` sense duplicar-lo.
3. **Retenció per `REVIEW`:** qualsevol comptador `REVIEW>0` o capçal `REVIEW` retorna `AEAT_REVIEW_REQUIRED`; fins i tot si `due=0`.
4. **HOLD persistent AEAT:** llegir només `NEXT_SEND_AT` de `aeat_worker_state` per `ID=1`, comparar amb el sentinel. `flow_control_hold=true` retorna `AEAT_FLOW_CONTROL_HOLD` sense netejar la taula ni disparar reintents. Absència de fila inicial no es tracta com un HOLD, perquè el worker inicialitza `aeat_worker_state` abans del seu primer processament; falta verificar aquesta transició amb MySQL.
5. **Senyals de lectura:** el snapshot incorpora només `head.queue_id/status/attempts/next_retry_at/locked_at` i `flow_control_hold`. No exposa payload, UUID fiscal, certificat, XML, ruta d'evidència ni signatura. Les consultes són SELECT independents: no són un snapshot transaccional ni substitueixen el `GET_LOCK` i el claim dins la transacció del worker.
6. **Cap reenviament nou:** cap d'aquestes alertes té un botó de `RETRY` ni executa `SoapTransport`, `processNext`, migracions o escriptures fiscals. La resolució d'un resultat incert és competència dels serveis de conciliació amb prova i permisos diferenciats.

## Exemples de diagnòstic

| Primera fila no `SENT` | DEAD_LETTER total | Llindar | HOLD persistent | Resultat de la política |
| --- | ---: | ---: | --- | --- |
| cap | 0 | 3 | no | Sense aquestes alertes |
| `PENDING` | 1 | 3 | no | No salta `DEAD_LETTER_THRESHOLD` (futura fila DL encara no és capçal) |
| `DEAD_LETTER` | 1 | 3 | no | `AEAT_DEAD_LETTER_HEAD_BLOCKED` |
| `DEAD_LETTER` | 3 | 3 | no | `DEAD_LETTER_THRESHOLD` |
| `REVIEW` | 0 en lectura anterior | 3 | no | `AEAT_REVIEW_REQUIRED` |
| cua sense capçal | 0 | 3 | sí | `AEAT_FLOW_CONTROL_HOLD` |
| `DEAD_LETTER` | 1 | 3 | sí | `AEAT_DEAD_LETTER_HEAD_BLOCKED` + `AEAT_FLOW_CONTROL_HOLD` |

El **punt de decisió encara obert** és si qualsevol `DEAD_LETTER` posterior al capçal ha d'invalidar globalment el preflight encara que el primer registre sí es pugui enviar. Aquesta proposta **no** canvia la regla de llindar en aquest cas. Igualment, un capçal `PROCESSING` no obsolet o un `RETRY` pendent de termini pot representar una espera legítima, sense equivaler a GO d'entorn.

## Fitxers, dependències i evidència

- `sif/src/Service/AeatQueueOperationalAlerts.php`: política pura i control del sentinel via `flow_control_hold`.
- `sif/src/Repository/FiscalQueueMetricsRepository.php`: SELECT del capçal i SELECT del control de flux, sense modificar MySQL.
- `sif/scripts/preflight-aeat-worker.php` i `sif/public/api/aeat/operations.php`: consumeixen el snapshot i els mateixos resultats de política.
- `sif/tests/run-uc054-queue-alerts-pure.php`, `sif/tests/run-uc054-queue-head-no-db.php`, `sif/tests/Integration/AeatOperationsPreflightContractTest.php`, `sif/tests/Integration/FiscalQueueMetricsRepositoryTest.php` i runner de contractes: nous casos en branca.
- UC-009 #975: JS de preflight encara no visualitza `queue_alerts`, `queue_head` ni el motiu `AEAT_FLOW_CONTROL_HOLD`; s'ha de resoldre al front propietari. #995 manté els 503 d'intranet; #922 (UC-077) i #1026 (UC-009) porten read-model/reconciliació propis, no duplicats aquí.

**Execució real del lot complementari:** PHP 8.4.24, política reproduïda amb blob Git idèntic `ff5a4bb05dc595a8d15009b721a23e9693e29487`; `php -l` PASS i smoke amb **13/13** (inclou DL per sota llindar, HOLD sol, HOLD+DL i mètrica de HOLD absent). És prova de la classe, no de tota la suite ni de MySQL. Runners complets del HEAD d'aquesta addenda: **NO EXECUTATS**; MySQL/concurrència/AEAT/HTTP/CI/hosting: **NO EXECUTATS**.

## Estats i tancament

- **DOCUMENTAT:** proposta tècnica en aquesta PR; no decisió ratificada a `main`.
- **IMPLEMENTAT:** candidata en #924; no fusionada.
- **PROVAT:** smoke local de política sobre blob Git exacte; suites completes pendents.
- **VERIFICAT D'ENTORN:** no. **DESPLEGAT:** no.
- **No fer merge/DDL/FTP/flags/AEAT/SMTP** per l'existència d'aquest document.

La ratificació de la responsable i la seva entrada posterior al registre canònic de decisions continuen pendents, especialment si exigeix canviar el tractament de `DEAD_LETTER` no situat al capçal. Això no impedeix conservar una candidata de codi fail-closed en branca sense activar-la.
