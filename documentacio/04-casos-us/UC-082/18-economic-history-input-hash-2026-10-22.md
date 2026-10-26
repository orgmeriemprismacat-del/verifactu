# UC-082 — Integritat de l'INPUT_HASH a la consulta d'històric econòmic (22/10/2026)

**Propietari:** PR #992; parent inicial `e27fa9231d3fa0365451a6c9cb5991df1b0fd1d3`. No es modifiquen #918 (lector/verificador), #926 (identitat), #1027 (gate) ni el manifest #976.

## Defecte i correcció
La reutilització d'un `UC082_ECONOMIC_REVIEW` comprovava `identity_input_hash` amb l'INPUT_HASH de la fila `reconciliation_run`; però `LegacyReconciliationEconomicEvidenceRepository::history()` només rebia `SUMMARY_JSON` i no verificava aquesta vinculació. Un event amb el camp `identity_input_hash` alterat podia aparèixer a l'historial sense fer fallar la lectura.

`history()` exigeix ara el tercer argument `frozenInputHash` (64 caràcters hexadecimals), que rep directament de `LegacyReconciliationRunRepository::projection()` via `reconciliation_run.INPUT_HASH`, i comprova cada esdeveniment recuperat. Evidència malformada o discrepant: `UC082_ECONOMIC_HISTORY_CORRUPTED`; no es presenta com a conciliació satisfactòria. No hi ha canvi d'esquema, d'events persistits ni de la semàntica NO-GO.

## Proves noves i adaptades
`sif/tests/run-uc082-economic-evidence-pdo-doubles.php`: totes les lectures d'històric reben el hash congelat; tres regressions negatives: hash guardat a l'event alterat, hash autoritatiu discrepant i hash no vàlid. Les regressions de `REASON_CODE` i duplicats del dossier 16 continuen presents. **Proves escrites, NO EXECUTADES en el nou SHA**. Cal fer `php -l`, suite PDO local, MySQL/InnoDB i concurrency.

## Dependències i límits
El contracte del repositori continua sent diagnòstic; no crea factures, refunds, charges, PDF/XML, ni resol sentinelles UC-053/UC-081. No executat MySQL, autenticació HTTP, entre dos hosts, CI amb passos PHP, DEV/PRE o desplegament. Cap merge, migració, FTP ni flags.
