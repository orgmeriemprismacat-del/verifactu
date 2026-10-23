# UC-002 — Identitat original del rebut en replay extern

**Data:** 23/10/2026 · Front propietari **#903**, integrat de forma selectiva a **#1218**. **Abast:** cobrament ordinari MANUAL/TRANSFERENCIA d'INTRANET contra factura F1/A existent. Sense noves decisions fiscals, sense activació ni desplegament.

## Defecte reproduïble i impacte

`PaymentService::assertSameEconomicReceipt()` ja protegia quantitat, moviment i `payment_allocation` abans de reutilitzar un rebut extern amb una altra clau d'idempotència. Però no comparava explícitament `SOURCE_CHANNEL`, `METODE` ni el banc original al mateix punt **abans de `claimVerifiedExternalReceipts()`**. `PaymentRepository` resolia els àlies i comprovava una referència no buida existent, però no tota la procedència. Un mateix rebut amb mètode o banc contradictori podia rebre un ACK de reutilització.

## Canvi implementat

La crida a `Uc002ManualReceiptReplayIdentity::assert($payload,$existing)` és ara exclusivament dins `PaymentService::reuseVerifiedExternalReceipt()`, després d'obrir el savepoint de replay extern i **abans** de `assertSameEconomicReceipt()` i de reclamar nous àlies. El replay de la mateixa clau idempotent manté el seu camí anterior, validat pel hash de payload i les assignacions, sense exigir metadades externes que alguns registres històrics no tenen. En el subflux `INTRANET + CHARGE + MANUAL|TRANSFERENCIA` exigeix font INTRANET i mètode exactes, una identitat externa textual verificable (`reference`, `provider_ref` o `ds_order`) i prohibeix contradir qualsevol identificador no buit del rebut original. Per a TRANSFERENCIA exigeix banc present i idèntic; per a MANUAL, si el banc s'informa, no el pot contradir. Ni els altres canals ni REFUND/COMPENSATION queden governats per aquesta regla.

**Compatibilitat retroactiva revisada abans de consolidar:** el nucli PaymentService també admet `MANUAL` amb `provider_ref` només, sense referència bancària; aquesta opció ja tenia proves d'integració i es manté. També es pot afegir un àlies bancari o PSP **nou** si el camp original persistent era buit, mentre la reclamació per un identificador original inequívoc hagi estat validada i bloquejada per `PaymentRepository`. No es permet substituir un identificador persistent per un de contradictori. Així es preserva el comportament de `PaymentExternalReceiptClaimTransactionTest` i `Uc002ExternalReceiptIdentityContractTest` sense convertir el replay en una nova operació.

## Fitxers i evidència

- `sif/src/Service/Uc002ManualReceiptReplayIdentity.php`: blob `e77731f4701be5ccaa38fd2065135ecf73abdb23`.
- `sif/src/Service/PaymentService.php`: blob `ef6f66ccde38350336e93f1b8d7b5372e0efd2ed`.
- `sif/tests/run-uc002-manual-replay-identity-offline.php`: blob `024f60fb1f0bceeb228407d23a71f71fb56b2b4d`.
- `sif/tests/Integration/Uc002ExternalReceiptIdentityContractTest.php`: blob `d7d64ead04a4b41ea78f1f92b346e4f45d30dd1c`. S'han afegit dos casos: canvi de banc/mètode amb la mateixa referència ha de produir 409, i un rebut manual identificat només pel PSP pot acceptar un àlies bancari nou i verificat.
- L'inventari PAY de #903 i #1218 exigeix **20 dependències** incloent el guard; la candidata #1218 incorpora additivament la ruta al manifest `sifFiles` (1.004 → 1.005), sense canvis a main.

**Proves PHP natives realitzades:** PHP CLI 8.4.24, lint PASS i **26/26 casos PASS** del nou guard, amb la classe i el test byte-idèntics a GitHub (verificat via `git hash-object`). `SifException::conflict(409)` és una classe mínima local; no s'ha utilitzat PDO ni enviat cap cobrament. **NO EXECUTATS:** les dues noves proves MySQL d'integració, la suite completa del projecte, HMAC/HTTP, concurrència, WEB-DEV o E2E. La comprovació estàtica de #1218 acredita només l'ordre de les crides i la presència del codi, no una transacció real.

**Estat:** CODI DE REPLAY CORREGIT EN BRANCA / VERIFICACIÓ NATIVA PURA PASS / GO DE RELEASE PENDENT. `main` intacte, POST de cobrament 503, GET legacy 410, flags OFF, sense DDL/FTP/merge o moviment econòmic. UC-023, «Passar pagaments» i els receptors múltiples continuen sota els seus propietaris.
