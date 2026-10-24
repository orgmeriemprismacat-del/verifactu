# UC-023 → UC-058 · Resultat tipificat del postcommit d'outbox

**Data:** 24/10/2026. **Abast:** confirmació de l'encolat de la notificació després del COMMIT de primera F1+CHARGE i de la verificació de la projecció UC-047.

## Regla implementada
`Uc023PostcommitManualNoticeRuntime::afterCommit()` ara comprova el contracte de l'únic productor `NotificationOutboxRepository::enqueue()` abans de declarar `QUEUED_OR_REUSED`.

- Una inserció nova (`idempotency_reused=false`) només pot retornar `status=PENDING`.
- Un mateix missatge ja existent (`idempotency_reused=true`) pot estar `PENDING`, `SENDING` o `SENT`; aquests darrers són estats d'un intent anterior, **no autorització a repetir SMTP**.
- `FAILED`, `CANCELLED`, UUID_NOTIFICATION invàlid, bandera no booleana o `SENDING/SENT` amb `idempotency_reused=false` són incoherències, classificades com a `PENDING` per a revisió, conservant `retry_payment=false`.
- El retorn `QUEUED_OR_REUSED` continua informant que existeix el missatge persistent, mai que l'alumne hagi rebut SMTP. L'enviament és del worker UC-058 amb el seu propi ACK i el seu guard de COMMIT (#1283).

## Regressió
Test pur `sif/tests/run-uc023-uc058-outbox-result-pure.php` amb quatre casos acceptats i vuit contradiccions rebutjades, **versionat, no executat** per l'ajornament de proves reals #1239. No s'activa SMTP, COMMIT SIF, F1, CHARGE, AEAT, FTP, DDL ni HTTP; continuen 503/410 i flags OFF.

Complementa #1282 (clau de primera F1 reconeguda) i #1283 (reclamació SMTP només després de COMMIT confirmat).
