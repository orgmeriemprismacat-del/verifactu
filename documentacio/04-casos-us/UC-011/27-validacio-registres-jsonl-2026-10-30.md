# UC-011 — Integritat dels registres JSONL abans de publicar un lot

**Data:** 30/10/2026. **Propietari:** PR #870; base de comparació `main@bb95be488c51ab96be01252af434f083fad696b6` i `#870@8c76c8944053d26e6d914c91a436bfdbccaef0f3`. La PR #1410 manté el DDL, els claims, els pins de migració i l'ordre d'execució.

## Defecte reproduït amb PHP real

`HistoricalStudentPrivateBatchPairPublisher::publishOrReuse()` acreditava que la suma de línies i SHA-256 del JSONL coincidien amb el manifest, però **no validava els registres**. Reproducció local sobre el blob anterior: una entrada `NOT_JSON\n` amb `count=1`, hash correcte i manifest `UC011-STUDENT-BATCH-V1` obtenia `WRITTEN`. Es podia deixar un lot privat amb files no interpretables i un manifest aparentment correcte. Un SHA de bytes no prova la semàntica de les dades.

## Correcció implementada, sense canvi de contracte fiscal

S'ha mantingut **una sola classe** propietària del publicador de parelles. `assertManifest()` valida primer el hash/recompte i després recorre cada línia amb `json_decode(..., JSON_THROW_ON_ERROR)` abans de crear el fitxer `.lock` o publicar un sol byte.

Permet les dues formes que produeix el processador actual:

1. **Projecció normal:** `contract=UC011-STUDENT-HISTORY-V1`, `student_key` hexadecimal de 64 caràcters, `read_only=true`, `economic_ledger_mutations=false`, `fiscal_ledger_mutations=false`, `fully_reconciled=false`, `authoritative_pending_balance_cents=null`, `requires_review=true`, recompte d'inscripcions coherent, col·leccions i `projection_sha256` recomputat amb la mateixa serialització que el reconstructor.
2. **Revisió per error d'un alumne:** `error_code=STUDENT_RECONSTRUCTION_REVIEW_REQUIRED`, `ready_for_import=false`, `record_count` positiu acotat i `issues=['INVALID_STUDENT_HISTORY']`. No s'inventa una projecció completa si aquest alumne no es pot reconstruir.

Es prohibeixen claus de primer nivell no definides al contracte (inclòs `DNI`), HMAC d'alumne repetits dins d'un lot, JSON invàlid, intents de declarar imports o saldos autoritatius i digests de projecció no concordants. Qualsevol d'aquests casos retorna el codi sanititzat `INVALID_PRIVATE_BATCH_RECORD`, incorporat a la llista allowlist de la CLI.

**No és prova bancària ni fiscal.** La comprovació garanteix consistència de la forma interna i de hashes, no acredita que els pagaments existissin al banc ni que les rectificatives estiguin fiscalment aprovades. Continua essent un read-model descartable, privat i `fully_reconciled=false`.

## Regressions reals

El runner existent `sif/tests/run-uc011-private-batch-pair-no-db.php` ha passat de 23 a **33 casos**. Els 23 anteriors utilitzen ara fixtures JSONL conformes a la forma de revisió real; s'hi han afegit 10 casos: JSON invàlid amb hash correcte, array en comptes d'objecte, contracte desconegut, camp DNI nou, HMAC duplicat en el lot, `ready_for_import=true`, error fictici `SUCCESS`, projecció normal vàlida, hash de projecció forjat i saldo autoritatiu fals.

**PHP CLI 8.4.24:** `33/33 PASS`, tres execucions independents, **99 PASS / 0 FAIL**. `php -l` de classe i runner PASS. Els SHA-1 Git dels blobs versionats coincideixen amb `git hash-object` dels fitxers executats:

- Classe: `c5ad1168b513a511932c1fcee9dc973b2646c214`.
- Runner: `e74b0ad695565a3e7eee28bee2909c9f7e5e0d66`.
- Autoloader: `90a706911186688d3f4e81cdcd3ef137dddadbd8`.

Les tres execucions han produït el mateix hash SHA-256 del log, `b0b27dfecd87d2923eaea39a2b9faca09f43b70c54782005cc04d02a6e944d73`. També han continuat passant per separat les suites existents: publicació atòmica 8/8, preflight d'origen 22/22 i integració parcial CSV 5/5.

**Regressió nova al runner integral:** una inscripció amb codi de curs invàlid es reconstrueix com a registre de revisió explícita i el parell JSONL/manifest continua publicable sense dades identificatives. Ara hi ha **29 casos versionats** al runner integral `sif/tests/run-uc011-student-economic-batch-no-db.php`, però **NO S'HA EXECUTAT complet** sobre el checkout privat del processador.

[Evidència JSON de les execucions locals](../../05-proves-i-evidencies/UC-011/2026-10-30-jsonl-record-integrity-99-php-checks.json).

## Límits / NO-GO

El codi d'importació fiscal, les bases de dades i els contractes de #1410 no s'han modificat. **NO EXECUTAT:** runner integral de 29 casos, MySQL8, exports reals, concurrència/privadesa al hosting, comprovació bancària, rectificatives R no revisades, custòdia d'originals i merge a `main`. Cap DDL, emissió, cobrament, devolució, AEAT, FTP ni desplegament. Aquesta correcció de validació no introdueix cap decisió fiscal nova.
