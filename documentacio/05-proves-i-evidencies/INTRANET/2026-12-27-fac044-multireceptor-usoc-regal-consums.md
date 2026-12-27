# FAC044 · multireceptor, USOC, REGAL i persistència de consums
27/12/2026. [Decisió](../../../00-control/01-governanca/DEC-INTRA-FAC044-MULTIRECEPTOR-USOC-REGAL-CONSUMS-2026-12-27-01.md).

## Proves locals
- PHP WASM: sintaxi dels serveis i repositori modificats.
- fac044-wallet-native-fiscal-producer-no-db.php: 38 assertions PASS. Titularitat per lot, rebuig de barreja original/slot, quota nativa USOC V2, rebuig V3, factura entitat o import de quota diferent.
- fac044-wallet-fiscal-handoff-no-db.php: 23 assertions PASS.
- fac044-gift-right-fiscal-scope-no-db.php: 11 assertions PASS. Línia/relació nativa, cobrament exclusiu, import i dret romanent acreditat.
- fac044-historical-credit-chain-sqlite.php: PASS. Graf tancat, lot exacte, aresta física continua NULL, vista lògica, rebuig canvi/import/duplicat, rollback, recepció i capacitat.
- student-wallet-direct-transfer-sqlite.php: 199 assertions PASS.
- manual-workspace-historical-receipt-no-db.php i run-mixed-historical-receipt-no-db.php: PASS (scope-only i regressions de rebuts mixtos/TPV).
- consulta-alumne-dev-seguretat.test.cjs: 94 PASS / 0 FAIL, contracte estàtic.

El test SQLite verifica la capa de repositori de persistència i la vista equivalent; no és execució de la migració MySQL8 ni del terminal HTTP complet. Els fluxos de propietaris externs, la disponibilitat de credencials i el terminal mixt complet requereixen acceptació DEV. No s'ha emès cap factura ni mogut diners ni activat flags. La migració és al manifest de PAY i s'ha d'aplicar explícitament en DEV després de 999003, amb escriptors deshabilitats i verificació de triggers/FK/vista. Sense migració la confirmació nova falla tancada. No GO operatiu.
