# UC-003 — Integració selectiva de fencing Redsys i operació dirigida

Data: 11/10/2026 · Origen: PR #340, reconciliada sobre `main` posterior a #600 i #601.

## Contracte funcional incorporat

- `RedsysCallbackQueueRepository`: després de reclamar `QUEUED/RETRY`, qualsevol pas `PROCESSED`, `RETRY` o `INCIDENT` comprova **ID, STATUS=PROCESSING, LOCKED_BY i ATTEMPTS**. Si `rowCount() !== 1`, llança `StaleRedsysJobClaimException`. El resultat `PROCESSED` exigeix `ok===true` i UUID fiscal i cobrament no buits.
- `RedsysCallbackWorker`: passa el claim original a cada transició, i davant d'una excepció de claim obsolet **no** obre una incidència ni programa un retry en nom del propietari nou.
- `claimNext`: conserva el guard de #600 (actualització condicional i comprovació `rowCount` abans del commit).
- `runOneForDsOrder`, `claimByDsOrder` i `recoverStaleLockByDsOrder` permeten seleccionar una única referència sense consumir una altra cua; CLI `--ds-order` habilita diagnòstic dirigit.
- **Hardening addicional sobre #340:** la recuperació i reclamació dirigides fan `n.DS_ORDER = ? AND BINARY n.DS_ORDER = BINARY ?` per impedir que una col·lació insensible a majúscules seleccioni una altra referència (alineat amb la #601 de UC-063).

## Abast de les proves

- 11 proves PHP sense MySQL de `RedsysCallbackGuardUnitTest` i runner a `sif/tests/run-uc003-guard-unit.php`; simulen claims guanyats/perduts, resultats incomplets i propietari obsolet.
- Proves `RedsysCallbackWorkerTest`: reclamació i transicions amb MySQL, caducitat/reclaim, incidents, processament dirigit, mateix identificador de worker amb generació d'intent diferent, i una nova regressió d'igualtat binària DS_ORDER en reclamació **i** recuperació.
- **En aquesta integració, les proves PHP/MySQL encara no s'han executat sobre el HEAD nou.** GitHub Actions presenta fallades d'infraestructura i el container accessible no té `pdo_mysql`, ni checkout Git del repositori.

## Risc residual crític

**El fencing de la cua no desfà els efectes econòmics ja produïts** per un worker antic: la transacció de `RedsysJobProcessor::process` pot haver emès factura o comptabilitzat diners abans que `markProcessed` detecti el claim caducat. Són obligatòries les garanties transaccionals i la idempotència de `InvoiceService`, `PaymentService`, `payment_transaction`, `payment_allocation` i callbacks Redsys, comprovades sota dues connexions MySQL.

Abans d'habilitar o desplegar: preparar `sif_test` descartable i provar dues connexions; lock caducat durant processament llarg, mateix/diferent `LOCKED_BY`, callbacks duplicats, reconciliació CURS/PACK/GRUP/REGAL/USOC, `DS_ORDER` amb col·lació real, serveis fiscals i errors a mig procés. No modificar producció `factures`. Fins aleshores: **integració de codi a main no és acceptació PRE ni GO Redsys**.

Aquesta integració no habilita el cutover WEB→PAY, ni canvia certificats ni desplega al servidor FTP.
