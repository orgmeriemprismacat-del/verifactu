# UC-077 — Operar enviament AEAT, retry i dead-letter

**Preparació local verificada: 92 proves MySQL/HTTP/evidències, alertes de panell i paquet passiu validat.** [HOLD persistent](06-hold-i-respostes-incertes-2026-10-26.md) · [Reconciliació d’evidències](05-reconciliacio-evidencies-i-projeccio-2026-10-26.md) · [Recuperació i rellotge de reintents](04-recuperacio-alertes-i-retry-clock-2026-10-26.md) · [Preflight i paquet](03-preflight-i-paquet-local-2026-10-26.md) · [Alertes i dos processos/crash](02-validacio-mysql-i-alertes-panell-2026-10-26.md).

Implementació local del 26/10/2026 sobre `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`.
Encàrrec: «implementa el cas d'us uc-077». [Registre del contracte i abast](../../../00-control/01-governanca/DEC-UC077-WORKER-2026-10-26-01.md).

## Contracte implementat

- El worker real `SerialWorker` continua sent la frontera serial d'enviament i injecta el ledger persistent. Cada claim incrementa ATTEMPTS una sola vegada; abans de SOAP existeixen UUID d'intent, hash de petició i identificador d'evidència.
- Guard de propietat amb `CLAIM_TOKEN`, contrast del payload congelat i cadena abans del transport. La corrupció acreditada entra a DEAD_LETTER; una lectura SQL fallida entra a REVIEW, sense declarar falsament un conflicte fiscal.
- Només `AeatNotSentException` acredita un error anterior a l'enviament i permet RETRY. SOAP l'emet per errors de preparació; un timeout, resultat desconegut o excepció no classificada entra a REVIEW. Backoff per defecte: 60 s, 120 s, DEAD_LETTER al tercer claim. No es creen noves factures ni registres.
- ACCEPTED → SENT. ACCEPTED_WITH_ERRORS → SENT amb incidència específica per classificar, sense segon enviament. REJECTED → DEAD_LETTER conservant XML, resposta, CSV/error i estat fiscal REJECTED. DEAD_LETTER bloqueja les feines posteriors de la cadena.
- Les respostes ACCEPTED amb `duplicate` o `requires_review` mantenen acceptació i generen AEAT_RESPONSE_REVIEW.
- Estat de cua, incidència, acció OPEN i esdeveniment `AEAT_OPERATIONAL_ALERT/PENDING` comparteixen transacció. L'esdeveniment es crea quan encara no existeix, també si una petició idempotent reutilitza una incidència anterior sense alerta. Lock d'incidència i lectura actual dels events eviten duplicar-la; una alerta existent no se substitueix. Si la inserció falla, rollback; una resposta remota ja persistida al ledger es pot reconciliar sense reenviar.
- La reconciliació resol les incidències d'incertesa anteriors abans d'obrir la incidència específica del resultat recuperat; un rebuig continua a DEAD_LETTER.
- La recuperació de locks usa el rellotge MySQL per defecte, neteja el claim i marca intents STARTED com UNCERTAIN. El paràmetre de data explícita es conserva per a proves deterministes.
- El lector AEAT inclou FISCAL_PAYLOAD_CONFLICT. Aquest canvi coincideix amb el delta acotat identificat a la [PR #922 oberta](https://github.com/orgmeriemprismacat-del/verifactu/pull/922); no s'ha fusionat aquella PR ni importat la resta de la branca.

```mermaid
stateDiagram-v2
    PENDING --> PROCESSING: claim + attempt
    RETRY --> PROCESSING: due + budget
    PROCESSING --> SENT: ACCEPTED / ACCEPTED_WITH_ERRORS
    PROCESSING --> RETRY: certified not sent + budget
    PROCESSING --> DEAD_LETTER: rejected / corruption / exhausted
    PROCESSING --> REVIEW: unknown result / technical guard failure
    REVIEW --> SENT: accepted evidence reconciled
    REVIEW --> DEAD_LETTER: rejected evidence reconciled
```

## Traçabilitat

| Requisit històric | Codi actual | Comprovació local |
| --- | --- | --- |
| R-77-01 / INT-01 / IDEM-03 | FiscalQueueRepository::assertImmutablePayload, CLAIM_TOKEN | payload alterat, claim obsolet i capçal bloquejat |
| R-77-02 / DLQ-05/06/07 | FiscalQueueProcessor, SoapTransport, AeatNotSentException | tres intents, ledger, rebuig i acceptació amb errors |
| IDEM-04 / TRC-11 | REVIEW i servei existent AeatReviewReconciliationService | persistència incerta i reconciliació de resposta sense transport |
| OUT-10 / UC-81 / event UC-58 | FiscalQueueIncidentRepository, OperationalEventRepository | rollback d'alerta i deduplicació d'incidència/journal/event |
| R-77-03 | frontera transaccional existent de l'emissió | xarxa fora de transacció comprovada; emissió no modificada |

Fonts històriques conservades: [fitxa](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-077.md) i [UML/contracte](../../../documentacio-pendent-validacio/07-uml-integrat/uc-077-operar-enviament-aeat-retry-dead-letter.md). Les afirmacions antigues de ledger i fencing absents són fotografies històriques, no l'estat actual.

## Proves reproduïbles i límits

`php sif/tests/run-uc077-queue-sqlite.php`: 15 casos amb els serveis i repositoris reals, dades sintètiques, SQL SQLite en memòria i adaptació explícita de NOW/FOR UPDATE. Inclou ledger i ancoratge d'evidència de cada resposta terminal, rollback, deduplicació i preparació SOAP sense xarxa. Requereix PHP 8.4, pdo_sqlite, mbstring; **no acredita els locks, la concurrència ni les migracions MySQL**.

També executats: 22 proves unitàries AEAT (seguretat, integritat, context del ledger, protocol i correccions); UC-005 fake PDO (29/29), contractes de journal UC-008 (8/8), lint de tots els PHP modificats/nous, paritat del manifest PAY i `git diff --check`. [Evidència local i hashes](../../05-proves-i-evidencies/UC-077/2026-10-26-local.json). Les expectatives dels tests d'integració MySQL s'han adaptat al nou contracte. La primera suite específica `run-uc077-mysql.php` va passar 59/59 amb les 109 migracions aplicades a una BD temporal buida. No és la suite global de totes les UC. [Evidència MySQL i hashes actuals](../../05-proves-i-evidencies/UC-077/2026-10-26-mysql-alerts.json).

**SUPERADA PER la continuació local** la fallada inicial `billing.address` de `run-aeat-invoice-types-pure.php`: s'ha substituït la fixture incompleta per `Fixtures::invoicePayload`, sense tocar el validador fiscal. Ara passa 31/31. El primer JSON d'evidència es conserva com a fotografia històrica.

## Estat i dependències

**IMPLEMENTAT LOCALMENT i PROVAT en el perímetre anterior; NO integrat a main ni DESPLEGAT.** Manifest PAY ampliat amb les classes i el CLI nous; sense migracions noves ni canvis d'entorn.

L'alerta persistent ja té consumidor **de panell**: `AeatOperationalAlertPublisher` i CLI privat `publish-aeat-alerts.php`, amb rols configurats, autoria SYSTEM, replay idempotent i recuperació després de rollback. El rebut de publicació és `sif_panel_notification.EVENT_KEY=AEAT_ALERT:<uuid_event>`; l'esdeveniment d'origen continua immutable. `PUBLISHED` no significa correu enviat ni lectura humana. El consumidor no reutilitza els rebuts monetaris UC-058 ni necessita adreces SMTP. Publicació OFF per defecte; no s'ha activat cap entorn. La custòdia versionada d'un hash propi de cua continua sent l'extensió pendent ja identificada al contracte històric; no s'invalida un job històric per PAYLOAD_HASH nul. La confirmació funcional UC-069 és una dependència de l'emissió, no es duplica al worker.

La suite actual ampliada passa 92/92, incloent HTTP/HMAC/rols/antireplay per loopback i coherència del preflight. El paquet local supera els inspectors de dependències i sintaxi, mantenint readyToActivate=false. MySQL real, dos processos de worker i crash abans de persistir la resposta ja tenen prova local amb transport sintètic. Pendents de qualificació: SOAP/certificat AEAT TEST real, HTTP/HMAC/ACL i navegador en hosting, PRE/PROD. La prova local de crash no és una transmissió SOAP real. Es mantenen els gates i el 503 de la intranet. No s'afegeix reprocessament automàtic de DLQ, ni una nova alta, subsanació o correcció fiscal per error de transport. La UC global no queda certificada operativament per aquestes proves locals.
