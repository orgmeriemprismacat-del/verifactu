# UC-005 / UC-009 — Gate AEAT de totes les factures originals (12/10/2026)

**Estat: IMPLEMENTACIÓ CANDIDATA, NO VALIDADA. NO-GO PRE/PROD.**
Base inicial: `main@80b6a72d8c21a2dad249e4e37538d2c9f2103c7f`.
Reconciliació selectiva de PR #541 i #381 (worker idèntic en el delta de preflight), sense integrar íntegrament els canvis UC-074 ni alterar altres casos d'ús.

## Invariant fiscal

1. Després de validar el payload immutable de la cua, `FiscalQueueProcessor::processNext()` executa `RectificationSourceAeatSendGuard::assertSendable()`, **abans** de persistir un `aeat_submission_attempt` i abans d'invocar `AeatTransport::send()`.
2. Si hi ha un `SifException` fiscal, l'element passa a `REVIEW` amb incidència `UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED`, sense intent remot. Error SQL/tècnic: `REVIEW` amb `UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE`. Els dos casos han de ser fail-closed.
3. Les factures normals F1/F2/F3 **sense cap vincle** conserven la política vigent a `main`. Una R1–R5 òrfena, un UUID buit, repetit o autorreferenciat no poden arribar al transport.
4. **Cap `LIMIT 1` per a originals:** llegir tots els `UUID_FACTURA_RECTIFICADA` vinculats. Per a cadascun cal factura, darrer registre fiscal, estat AEAT coherent i acceptat (`ACCEPTED` o `ACCEPTED_WITH_ERRORS`), hash i fingerprint sense mutacions.
5. En les confirmacions històriques d'una sola factura s'admet `classification.source_fingerprint`. Quan n'hi ha **més d'una**, s'exigeix `classification.source_fingerprints` (mapa exacte `UUID_ORIGINAL => SHA256` per a totes les originals, sense sobrants ni duplicats). El `source_fingerprint` únic no valida una segona factura i s'ha de bloquejar. Cap bypass.

## Limitació del productor i decisions pendents

El productor actual `RectificationCommandService` persisteix una sola `classification.source_fingerprint` per una factura original. **No s'està afirmant que ja pugui confirmar una rectificativa múltiple.** Si una altra via crea enllaços múltiples sense l'auditoria per original, el worker les ha de deixar en `REVIEW` fins que UC-074/productor incorpori el contracte complet d'evidència individual i es revisi la correspondència entre la factura R i les originals. No alterar la numeració, ni crear una segona factura, ni fer reintents automàtics en aquest HOLD.

El preflight es fa abans de l'intent, però les transaccions actuals de check/attempt/HTTP són separades. **Pendent de provar** la cursa entre un canvi d'estat de l'original i l'enviament, a més de conciliar reprocessament i l'estat `REVIEW`.

## Fitxers, proves i gates

- `sif/src/Service/FiscalQueueProcessor.php`: guard + dos codis de REVIEW; reutilització selectiva de #541/#381.
- `sif/src/Service/RectificationSourceAeatSendGuard.php`: consulta de totes les originals i evidència per cadascuna.
- `sif/tests/Unit/RectificationSourceAeatSendGuardFakePdoTest.php`: originals múltiples sense mapa, segona rebutjada, dues acceptades amb map, autoreferència.
- `sif/tests/Integration/FiscalQueueProcessorTest.php`: R rebutjada, R òrfena, zero transport i zero `aeat_submission_attempt` en HOLD.
- `sif/tests/Unit/RectificationQueuePreflightContractTest.php`: ordre preflight–attempt–HTTP i separació fiscal/tècnica.
- `sif/tests/run-uc005-tests.php` i `.github/workflows/uc005-rectification.yml`: registre dels tests i gate CI.

**Abans de merge**: `php -l` de tots els PHP modificats; `php sif/tests/run-uc005-aeat-guard-fakepdo-unit.php`; `php sif/tests/run-uc005-tests.php` amb MySQL 8.4 i dependències; regressió UC-009 (ledger, claims, attempts, incidents), concurrència de canvis d'estat, prova TEST de transport/AEAT i evidència de CI real. Les suites no es declaren PASS per presència de tests.

## PR antigues

- [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) candidata anterior del mateix preflight; evitar merge duplicat.
- [#541](https://github.com/orgmeriemprismacat-del/verifactu/pull/541) agrega productor UC-074 i worker. No fusionar directament 22 fitxers com a solució de només aquest incident; revisar separadament els deltes de productor classificació i F3.
