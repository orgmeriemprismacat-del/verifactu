# UC-011 · Composició tècnica C35 de preflight estricte i consulta econòmica (03/11/2026)

**Estat: DRAFT / NO-GO fiscal i de desplegament.** Aquest document registra exclusivament una composició de codi; no acredita cap importació de dades.

## Procedència verificable

- **Base immutable:** continuació C35 de #1441, commit `d9569aec6a55040c76071cd455077a066e2a0d34`, dependent de l'owner estructural #1410. No s'ha modificat #1410, #1441 ni `main`.
- **Contracte preflight:** sis fitxers PHP exactes de la candidata #1432, inclosa `HistoricalInvoiceLegacyCoveragePreflight.php` blob `d8bbd6a582d354f4a93e0d39b7b5d4fed5adcd9d`. Conserva els 15 grups de preflight, inclosos línies històriques i rectificatives sense llinatge o amb llinatge incompatible.
- **Motor econòmic:** dos diagnòstics SELECT-only, cinc PHP i nou runners exactes de #1440 C27, més dues peces de governança propietàries. **No** s'ha substituït cap `MigrationRunner`, SQL canònic, ledger, emissor o importador.
- **Contracte de transport existent:** `uc011_student_history_handoff_contract.json` blob `4cf2e5da18291307959927b0a4da6585db88b168`, mantenint `owner_ref=afcda2321e1a1b2d790e2f6aedf0957366f70140`. El contracte de 126b/32 pins de factures és independent i no s'ha modificat.
- **Verificació d'identitat Git en aquesta branca:** **9/9 pins de fonts owner** i **13/13 pins del runner agregat** de PHP coincideixen. `sif/src/autoload.php` ja era byte-idèntic; no s'ha duplicat.
- **Composició:** quatre commits nous després del C35 base, amb 24 paths modificats/additius abans d'aquest document. No s'han fet merges de les PRs font ni de `main`.

## Execució i evidència separada

El report C35 de #1441 acredita **146/146 casos PHP** executats sobre la composició propietària #1440 `e46618f7` amb dades i HMAC sintètics. Els 13 blobs del runner i els 9 de l'owner són idèntics a la composició publicada aquí. **No s'ha executat de nou el checkout complet d'aquesta branca C35**, ni els tests fiscal+MySQL 8; la igualtat de SHA no és un PASS nou.

Ordres mínimes pendents sobre un checkout íntegre autenticat de la nova branca:

```sh
php -l sif/src/Service/HistoricalInvoiceLegacyCoveragePreflight.php
php -l sif/scripts/rebuild-uc011-student-economic-history.php
php sif/tests/run-uc011-coverage-inspect-fake-pdo.php
php sif/tests/run-uc011-coverage-readiness-no-db.php
php sif/tests/run-uc011-coverage-silent-read-no-db.php
php sif/tests/run-historical-identity-recovery-no-db.php
php sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php
```

La prova `sif/tests/run-historical-identity-recovery-mysql.php` i els exercicis de replay/postflight només són admissibles al **laboratori aïllat, descartable, MySQL 8.0.40**, amb socket i server UUID fixats. Cal inspeccionar el DDL/ledger real abans de qualsevol acció en un entorn.

## Condicions materials encara NO superades

1. Revisió documental/fiscal **individual** de **293 rectificatives R** (inclou 17 amb originals múltiples i 1 emissor pendent), **81 A no-SL** i **cinc discrepàncies de dates**. Les **121 A-SL** queden excloses; no s'infereix cap regla fiscal.
2. Prova d'atribució externa/bancària dels **49 moviments** sense vincle individual a `INSCRIPCIO`; no inferir cobrament de `PAGAMENT`, imports legacy ni coincidència 0=0.
3. Resolució independent de les **81 identitats d'inscripció no qualificades** (no confondre-les amb les 81 A no-SL) i verificació de **documents originals amb bytes/SHA i custòdia**.
4. Snapshots nous i coherents GESTIO/SIF/WEB/INTRA, verificació de servidor, base, ledger, permisos i postflight. Els **17 àlies** ja vinculats no s'han de tornar a importar.
5. Execució de proves C35, de MySQL i decisió fiscal/operativa expressa abans de cap GO.

**Prohibit en aquesta composició:** DDL/DML real, factura nova o reemesa, CHARGE/REFUND, assignacions autoritatives, saldo fiscal, cadenes hash/registre, AEAT, SMTP, FTP, desplegament, flag d'activació o merge a `main`.

Aquest read-model és una **projecció privada no autoritativa**. L'únic propietari de la migració estructural continua sent #1410; el funcional de UC-011 és #870.
