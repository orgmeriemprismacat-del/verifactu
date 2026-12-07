# UC-111 A111-04 · Reconciliació CLI de concessions JASOM (#1046)

**18/10/2026 · Main de referència:** `59e0ef56ade92a3cc46469a287441e8de6736ce9`, arbre `5dd8e8278b72d985a7e49a999ab66c78ed303130`. HEAD antic de #1046 `6ce6e0d57c7d3bea0e36e2591819b946d09e5757`, conservat a `archive/uc111-pr1046-before-reconcile-6ce6e0d-20261018`. Sense merge, deploy, SQL, flag ni execució de cap script mutador.

## Regla de negoci que es manté

DEC-USOC-JASOM-SALDOS-2026-10-15-01 (ACORDADA a main): Secretaria aprova/denega la titulació, però **no** concedeix saldo. La concessió és promocional, nominativa, idempotent i només després de JASOM íntegrament facturat, pagat i conciliat; mai saldo dinerari ni ingrés bancari. El servei integrat `NovicePromotionGrantService` continua essent l'únic emissor del dret, junt amb `NovicePromotionGrantReconciler` per seleccionar candidats. La UI, codi, SMTP i refunds queden fora d'aquest CLI.

## Codi i procedència

Els 4 fitxers de la #1046 eren absents de main sota els mateixos paths; aquesta reconciliació els incorpora amb els mateixos blobs Git:
- `sif/scripts/process-novice-grants.php`: CLI amb `--preview` sense obrir la BD i mode `--execute` explícit més flags OFF per defecte; 1..500 candidats per lot, sense scheduler automàtic.
- `sif/src/Service/NovicePromotionGrantExecutionGate.php`: política pura d'entorn i base física per TEST/DEV/PRE/PROD; rebutja la BD equivocada i producció sense doble autorització; el resultat públic elimina UUIDs i SQL/dades sensibles.
- `sif/tests/run-uc111-grant-execution-gate-offline.php`: proves de modes, límits, errors, base física i agregació.
- `documentacio/04-casos-us/UC-111/2026-10-17-postpagament-worker-protegit.md`: document d'origen preservat sense reescriure'n l'evidència antiga.

El CLI connecta exclusivament després del gate i comprova `SELECT DATABASE()` real; usa el reconciliador i grant SIF existents sense reemplaçar cap codi de cobrament/Redsys, no manipula invoices ni baixa un dret dues vegades. **La integració de pagament real i el consum de saldo** continuen essent dependències econòmiques/funcionals d'UC-111/UC-020d; classes existents no acrediten que un callback de producció invoqui aquest procés o que els grants ja es lliurin. **No s'activen** `SIF_NOVICE_GRANT_EXECUTION_ENABLED` ni `SIF_NOVICE_GRANT_PRODUCTION_ENABLED`.

## Verificació i pendents

**PASS estàtic:** coincidència de 4 fonts amb SHA de #1046, inexistència de paths a main actual, doble gate explícit, comprovació del nom real de BD abans de cridar `NovicePromotionGrantReconciler::run`, sortida agregada sense `failed_operation_refs`. No hi ha solapament amb #1109/#1018 (stage), #915 (secretaria) o #965/#1044 (evidències).

**NO EXECUTAT al HEAD reconciliat:** php -l i runner natiu de gates, `--preview` real, `--execute` (mutador, no autoritzat), MySQL/locks, inspecció de candidatures reals, Redsys, AEAT, SMTP, PHP hosting i E2E. No reetiquetar proves de l'antic HEAD com a resultats d'aquest nou commit.

**Estat:** documentat i implementat EN BRANCA; proves en aquest nou HEAD només revisió estàtica, no suite nativa; no verificat a hosting, no desplegat. **No acaba UC-111**, ni resol el cutover de Secretaria #915, l'outbox WEB→PAY #1109/#1018, la custòdia #965/#1044 o la liquidació/transfers/refunds A111-06…12.
