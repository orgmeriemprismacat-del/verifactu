# UC-002/023/047/058 · Journal versionat de factura manual després del COMMIT

**24/10/2026.** Compleció selectiva de les projeccions de la primera F1 manual: distingir **(a) repartiment/estat WEB de la família** i **(b) resum fiscal versionat de la factura**, amb identitat d'un mateix `UUID_PAYMENT` que ja està confirmat a SIF.

## Codi integrat

1. `Uc023FirstManualSettlementDispatcher` manté un únic emissor fiscal: `ManualFirstFractionApprovedSettlement::executeHumanReviewed` → F1+CHARGE+assignació dins COMMIT SIF. No hi ha un segon escriptor ni reintents si el COMMIT és ambigu.
2. `Uc023WebPaymentProjectionRuntime::afterCommit` publica la projecció acadèmica de la matrícula des del ledger complet SIF, amb flags OFF per defecte. Només un estat `PROJECTED` permet avançar.
3. **Nou** `Uc047PostcommitInvoiceSummaryRuntime::afterCommit`: exigeix projecció família `PROJECTED`, `SIF_UC047_WEB_WRITE_ENABLED=1` i `SIF_UC023_AFTERCOMMIT_SUMMARY_ENABLED=1`, més env qualificat; amb `ConnectionFactory::makeLegacy` obre el lector WEB i amb `Uc047LegacyWebWriterConnection::open` un **writer WEB amb credencials separades i permisos mínims**. Delegació directa a `LegacySyncService::refreshPaymentSummaries($sif,$writer,$uuidPayment)`, que valida `CONFIRMED` de l'assignació i usa `LegacySummaryRecoveryService` + journal/versioning/revisions per a totes les F1 afectades. Resultat només `VERIFIED` si tots els checkpoints són verificats.
4. Si falla la connexió, la custòdia de journal, la font SIF o WEB, retorna `PENDING_OR_REVIEW` i conserva `UUID_PAYMENT`. No repeteix l'emissió ni es modifica la fiscalitat; el CLI UC-047 `recover-legacy-summary.php` permet recuperació selectiva sota autorització separada.
5. `Uc023PostcommitManualNoticeRuntime` UC-058 **només s'invoca amb `PROJECTED` quan el resum també és `VERIFIED`**; si no, manté `PENDING`. Encara només encola (SMTP separat, OFF), no envia ni confon el rebut amb `SAVE_SEND` d'acord de fraccionament.
6. El resultat SIF i l'ACK d'Intranet ara diferencien `web_projection_status`, `web_summary_status` i `notification_status`, tots preservant `retry_payment=false`.

## Evidència i portes

El test pur `sif/tests/run-uc047-postcommit-manual-summary-off-no-db.php` descriu que, amb les flags OFF, ni tan sols s'invoca el writer simulat per tres estats familiars. El preflight estàtic `sif/tests/run-uc023-first-manual-settlement-release-fence-no-db.php` revisa l'ordre COMMIT→família→summary→outbox. El test fake de navegador `intranet/tests/uc023-first-manual-settlement-no-browser.test.cjs` incorpora l'estat separat del resum. **Tots escrits, no executats**.

El manifest PAY només afegeix el nou servei, sense eliminar rutes ni modificar WEB/runtime. No s'aplica cap DDL, flag, FTP, pagament, AEAT, PDF ni SMTP. Les 24 suites UC-002 i les validacions natives/mySQL8/HTTP amb dues sessions s'han ajornat a #1239; aquest increment no permet retirar `503/410` ni afirmar un GO.

**Pendent validació fiscal/contracte comercial:** primera F1 només per `CURS_PAYMENT` amb un receptor i `PRICE_SNAPSHOT_JSON` (gross/discount/components) i `TAX_SNAPSHOT_JSON` (E1/ON_RECEIPT/ADVANCE o POST_SERVICE) ja verificats; sense aquests camps el productor fiscal #1277 falla tancat. Consultar la decisió de paquet únic d'UC-002/023/047/058.
