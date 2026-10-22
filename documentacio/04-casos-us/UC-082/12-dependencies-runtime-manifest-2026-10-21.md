# UC-082 — Dependències reals de release PAY i frontera de propietat (21/10/2026)

**Estat:** codi de diagnòstic en branca propietària #992, no integrat a main ni desplegat. Comprovació estàtica sobre main@bf492db536817dd200d075a8308df656cd75fb84, #992@de17e3efbc181d135159c9e9eb114a2ba6e82598, #1027@7594b43fbecbfefddcb045d88e5da3ceceef4c1b i #976@867c5d09e0d1ef12c3e39253031fc77a03b7d461.

## Defecte extern / propietari #976
El manifest `sif/config/pay-domain-deployment.json` de #976 (blob cb9ebd762c54d9fe8ab5ed67f104870d9acdeff7) no conté les 14 fonts de runtime PAY de #992:
- `public/api/reconciliation/legacy-batch.php`
- `public/sif/reconciliacio/actions.php`, `index.php`, `app.js`, `style.css`
- `src/Contract/LegacyReconciliationStore.php`, `src/Http/LegacyReconciliationReadController.php`
- `src/Repository/LegacyReconciliationEconomicEvidenceRepository.php`, `src/Repository/LegacyReconciliationRunRepository.php`
- `src/Service/LegacyReconciliationBatchPlan.php`, `LegacyReconciliationBatchService.php`, `LegacyReconciliationEconomicRunService.php`, `LegacyReconciliationQueryService.php`, `LegacyReconciliationSnapshotCapture.php`

A més, quan s'integrin les dependències, manquen dues fonts runtime de #1027 (`LegacyReconciliationEconomicCoverageGate`, `Uc082CandidateInventoryGate`) i onze del front #918. La peça `sif/tools/uc082/RunIdentity.php` de #926 és requerida per la CLI `sif/scripts/reconcile-sif-legacy-batch.php`, però el builder exclou `tools/` de la promoció automàtica. Necessita una ruta privada de release explícita; la CLI no és una API pública ni un scheduler activat. La inclusió del script CLI exigeix una política d'operació pròpia.

`sif/scripts/build-pay-dev-overlay.cjs` usa `--require-complete` i rebutja runtime PHP/SQL no declarat a `sifFiles`. Un candidat que incorpori els fonts #992 sense manifest coordinat pot fallar la generació estricta. **No s'ha executat el builder** perquè manca el checkout composat i l'autorització d'integrar les dependències.

**Coordinació publicada a [#976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976#issuecomment-6311679365)** amb tots els noms i prova esperada. No editar el manifest en #992: és propietat de #976; no crear implementació o paquet competidor.

## Evidència i proves posteriors
Executar sobre un checkout integrat autoritzat el builder estricte, comprovar presència física a `pay-dev/htdocs/public/sif/reconciliacio/`, `public/api/reconciliation/`, `htdocs/src/` i dependència `RunIdentity.php` a la ruta privada pactada. Comprovar que no es publiquen codi privat, configuracions amb secrets, tests ni scripts CLI sota DocumentRoot. Després provar API autenticada, sessió SIF, CSRF, permisos, esquema/ENGINE i idempotència amb bases de dades sintètiques d'entorn.

**NO EXECUTAT:** build estricte, PHP E2E combinat, MySQL, HTTP/hosting, FTP, flags, migracions o deploy. La falta del manifest no invalida el codi de domini de #992, però impedeix declarar el paquet release-ready.
