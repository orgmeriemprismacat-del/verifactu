# UC-005 · Evidència de confirmació per original

**Decisió:** DEC-UC005-2026-10-12-01, ACORDADA per la responsable en la petició
«Rectificatives múltiples: completar l’evidència de cada original» del 12/10/2026.
Motiu: el worker exigeix un mapa complet però el productor de confirmació no el generava.
Abast: evidència tècnica UC-005/009; no canvia motius ni criteris fiscals.

`RectificationConfirmationSourceEvidence::capture()` llegeix els UUID de
`factura_rectificacio` dins la transacció de confirmació, amb `FOR UPDATE` sobre
relacions, factures i registres fiscals. Genera `source_fingerprints`, un mapa
UUID normalitzat → `FiscalCorrectionSourceFingerprint`, ordenat i calculat
exclusivament amb dades autoritatives. Rebutja fonts absents, duplicades,
autoreferenciades o inutilitzables. No accepta fingerprints del client.

`RectificationCommandService` desa el mapa a
`RECTIFICATION_CONFIRM` SUCCEEDED/REUSED, sota `changeset.classification`.
Per una sola original també desa `source_fingerprint` per compatibilitat.
Alternativa descartada: reutilitzar el fingerprint escalar de la primera original
per acreditar-ne diverses. No s’afegeix una API per seleccionar o emetre diverses
originals: la captura cobreix totes les relacions fiscals persistides pel productor.

Dependència: el guard multioriginal ja present al checkout. La PR #541 segueix
oberta i conté altres canvis de classificació UC-074; no s’han importat en bloc.
La captura no substitueix la verificació d’aprovació UC-074 ni resol la cursa
entre el preflight del worker i el transport.

## Proves locals

PHP 8.4.26 CLI, paquet oficial amb SHA-256 verificat.

- `run-uc005-aeat-guard-fakepdo-unit.php`: **27 PASS, 0 FAIL**.
  Inclou mapa de dues originals, canvi del payload de la segona després de captura,
  rebuig AEAT sobrevingut de la segona, compatibilitat escalar, transacció obligatòria
  i relacions invàlides. FakePDO no acredita locks reals.
- `run-uc005-aeat-source-unit.php`: **10 PASS, 0 FAIL**.
- Contracte estàtic del worker: comprova ordre guard → ledger → transport.
- Lint dels PHP modificats i `git diff --check`: PASS.
- Noves proves MySQL a `FiscalQueueProcessorTest`: segona original rebutjada o
  alterada → REVIEW, zero crides a transport, zero files `aeat_submission_attempt`.
  La segona es determina per l’ordre real d’UUID del guard.
- `RectificationCommandServiceTest`: comprova persistència del mapa al productor real.
- `run-uc005-tests.php`, `SIF_ENV=test`, BD local
  `sif_test_rectification_evidence`: **INFRASTRUCTURE FAIL**, connexió
  127.0.0.1:3306 refusada abans d’executar proves. Cap BD ni HTTP AEAT modificat.

DOCUMENTAT i IMPLEMENTAT localment. PROVAT: unitàries i contracte estàtic.
VERIFICAT amb MySQL: pendent. DESPLEGAT: no.
