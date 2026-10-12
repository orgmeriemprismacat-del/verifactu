# Reparació de bloquejos de #759 — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es», continuat amb «CONTINUA».
Head amb codi reparat 47634cfd1f6c0c679894a6191eeed34831accb15; branca integration/uc019-schema-gate-main-2026-10-12.

Inspector SELECT-only compartit entre preflight i repositori: rebutja índex compost, columna no generated i CASE incorrecta. Preflight distingeix esquema absent (migració pendent) d'esquema parcial/invàlid (reconciliació necessària). Replays REQUESTED i markCommitted no poden saltar el guard; els COMPLETED es poden llegir. 4 lint i 14 casos de política/replay PASS en PHP 8.3.6 + PDO fixtures. MySQL/cursa/DDL/escriptors aturats continuen pendents; migració font immutable.

## Evidència exacta
- sif/src/Database/UsocValidationSerializationSchemaInspector.php: eb3ff7d99d1f0b78b2d50ae355d2a2e6cfd99f75, rellegit sense discrepància.
- sif/src/Repository/UsocValidationDecisionRepository.php: b8417dedc08b14491e154e6e6e9fe71f7d7f2c9c, rellegit sense discrepància.
- sif/scripts/preflight-usoc-validation-serialization.php: f3ae1d34b7c4d2f4f5921d2dc79af860e01c1e5c, rellegit sense discrepància.
- sif/tests/run-uc019-serialization-policy-pure.php: 6caeb577de1ebc81b66aa49c8031a6ba6bb4b5b8, rellegit sense discrepància.
PHP local 8.3.6 CLI. Fonts PHP executades i Git blobs locals contrastats amb GitHub. Les proves PDO usen únicament fixtures, sense connexió ni efectes reals. CI/hosting/SMTP/Redsys/AEAT/MySQL/PHP8.4/E2E NO acreditats. No flag activada, no deploy, no hashes SQL canviats.
La nota d'auditoria anterior queda superada només pels defectes de codi reparats aquí; cap tancament d'UC ni GO global.
