# UC-023 — Evidència estructural de la consolidació documental (29/10/2026)

**Baseline inspeccionada:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`. **Mètode:** lectura exacta dels fitxers GitHub per connector + assercions de text/control de barreres. **NO** és execució PHP, PHPUnit, Node, MySQL, SQL de migració, HTTP, navegador, FTP, AEAT o SMTP. Els *checks* següents identifiquen **font present i propietats estàtiques**, no l'estat executable d'un despliegament.

**Resultat estructural d'aquesta execució:** 16/16 comprovacions `PASS` sobre continguts recuperats de GitHub.

| Comprovació estructural | Fitxer auditat a main | Blob SHA | Resultat |
| --- | --- | --- | --- |
| HTTP503 abans de dependències | `intranet/alumnes-pagaments.php` | `5cab3ddbbc212f5787933335ddcd4eb8abdfc355` | PASS estàtic |
| HTTP503 abans de dependències | `intranet/ajax/alumnes/uc023ScopePreview.php` | `b9bf7c311932f121536354023ae7fcb24efc3718` | PASS estàtic |
| HTTP503 abans de dependències | `intranet/ajax/alumnes/uc023HumanBankReview.php` | `52210f77631faa599a3519f3461b28714aad67e3` | PASS estàtic |
| HTTP503 abans de dependències | `intranet/ajax/alumnes/uc023FiscalApproval.php` | `c2ad251166961eaf6fb9be5cbced35be239a0480` | PASS estàtic |
| HTTP503 abans de dependències | `intranet/ajax/alumnes/uc023FirstManualSettlement.php` | `c398b90f551dee86e5c6f8322793290615518678` | PASS estàtic |
| HTTP503 abans de dependències | `sif/public/api/payments/uc023-frozen-scope.php` | `ee4ef0f00209fcfe7720f02db1daa4db67b26287` | PASS estàtic |
| HTTP503 abans de dependències | `sif/public/api/payments/uc023-fiscal-approval.php` | `5dffe251565e61e046d6fbee7091077028c66b46` | PASS estàtic |
| HTTP503 abans de dependències | `sif/public/api/payments/uc023-first-manual-settlement.php` | `66862384727193500812ab58420f0f2f84caff81` | PASS estàtic |
| Registre sobre factura preexistent i projector postcommit | `sif/public/api/payments/installment.php` | `d186d1144c80ff3c191be1598443f67919b6b302` | PASS estàtic |
| Despatx primera F1 invoca UC047 abans UC058 | `sif/src/Service/Uc023FirstManualSettlementDispatcher.php` | `beae2df997ca6336223a02d969fbc965301d4b62` | PASS estàtic |
| Outbox exigeix projecció UC023 i resum UC047 | `sif/src/Service/Uc023PostcommitManualNoticeRuntime.php` | `773bd1ef44e4060312a9dfb393c9b26ff6aeeeac` | PASS estàtic |
| Emissor únic és AtomicHandoff | `sif/src/Service/ManualFirstFractionApprovedSettlement.php` | `f39f5e13d6eeacd5e7324473acac420e2398da2b` | PASS estàtic |
| AtomicHandoff conté COMMIT PDO i control rollback | `sif/src/Service/ManualFirstFractionAtomicHandoff.php` | `7ba4501fec1087ebc255ab047965a0b44440b20a` | PASS estàtic |
| Migració rebut extern declarada | `sif/database/migrations/2026_10_23_000001_uc023_independent_attested_receipt.sql` | `b765bd14fd1e8bc6a02a17878a3a63388903a2db` | PASS estàtic |
| Migració revisió humana declarada | `sif/database/migrations/2026_10_23_000002_uc023_human_bank_review.sql` | `42cb8062933d0123ed6c46520993b53290179164` | PASS estàtic |
| Migració aprovació fiscal declarada | `sif/database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql` | `3c0811bef0718b4427653ecd538648cc0032a5fd` | PASS estàtic |

## Limitacions i criteris de no promoció

1. El `503` abans de dependències impedeix executar les rutes de primera F1. No retirar-lo per haver superat aquest test.
2. `CREATE TABLE IF NOT EXISTS` no implica migració aplicada, `GRANT` correcte ni consistència física.
3. La presència textual d'UC047/UC058 i la seqüència al codi no valida el COMMIT, el control de replays, el resum, el lliurament ni la idempotència real.
4. No s'han executat els 26 casos de la [matriu funcional](../../04-casos-us/UC-023/2026-10-29-matriu-acceptacio-i-casos-limit.md), ni s'han validat les fonts PlantUML de #1285 amb el renderer.
5. Els enllaços relatius interns dels 8 documents de la candidata UC023 han estat inspeccionats contra l'arbre GitHub i **no han mostrat cap ruta absent** en aquesta revisió; això no avalua els recursos externs ni la semàntica de cada enllaç.

**Evidència suficient només per al gate de documentació estructural**. La matriu de requisits continua amb `PENDENT` per als tests de comportament.
