# Reparació de bloquejos de #474 — 12/10/2026

DEC-PR-HYGIENE-2026-10-12-01; encàrrec «arregla-les per integrar-les o tancar-es», continuat amb «CONTINUA».
Head amb codi reparat ee4146b71e698b6e81b764ea0fe0526cd1dd315a; branca fix/uc-011-preflight-noncanonical-origins-2026-10-10.

Reconciliat expectedSchema i inspect amb els blocs canònics de main per TPV: baseline setembre, tipus/nullabilitat, FKs i índexs. Es conserva el gate UC011 de migració candidat. Lint PASS i 7 casos sobre runner real amb metadades PDO fixtures PASS; cap DDL/import. Resta unicitat física, preflight històric i suite MySQL.

## Evidència exacta
- sif/src/Database/MigrationRunner.php: abe3f1556c4fb8dbd98efe520c4f583944fe0f8c, rellegit sense discrepància.
- sif/tests/run-migration-tpv-contract-pure.php: d6d164fe424917fd35e326c97db1958489bb2179, rellegit sense discrepància.
PHP local 8.3.6 CLI. Fonts PHP executades i Git blobs locals contrastats amb GitHub. Les proves PDO usen únicament fixtures, sense connexió ni efectes reals. CI/hosting/SMTP/Redsys/AEAT/MySQL/PHP8.4/E2E NO acreditats. No flag activada, no deploy, no hashes SQL canviats.
La nota d'auditoria anterior queda superada només pels defectes de codi reparats aquí; cap tancament d'UC ni GO global.
