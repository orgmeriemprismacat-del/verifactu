# UC-090 — Primer lector econòmic SIF per inscripció · 24/10/2026

**Estat:** IMPLEMENTAT EN BRANCA #1295 només el lector d'evidència SIF amb PDO i consultes bloquejades. **No és** encara el lector autoritatiu WEB+SIF complet, **no confirma un dret a devolució/saldo** i no connecta cap executor fiscal/econòmic.

## Baseline i procedència

- `main` consultat: `175bb506144a2b13223f310a83e5a79e8eb4536f`.
- Branca propietària: `audit/uc090-late-discount-line-preview-20261024`, PR #1295; no merge ni rebase.
- Nova classe `sif/src/Service/LateDiscountSifLedgerEvidenceReader.php`, blob `974ee6f0d373ee811cf3733defaf338908b6e2e8`.
- Nova prova `sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php`, blob `e1535805213b3e79793356baa5678e93e353167c`.
- Esquema consultat a `sif/database/migrations/2026_06_02_000001_create_sif_core.sql` (`factura`, `factura_linia`, `payment_allocation`, `payment_transaction`, `fact_rels`), `2026_09_30_000030_add_enrollment_fund_movement.sql` i repositoris SIF canònics de pagaments i moviments. `codi-drive/` i `original/` preservats.
- Decisió aprovada prepagament/postpagament: `DEC-UC090-POSTPAY-CUSTOMER-CHOICE-2026-10-24-01`. No s'aprova cap regla fiscal nova.

## Recorregut llegit realment

`inspect(PDO,idInsc)` exigeix **transacció SIF prèviament oberta i ID_INSC positiu**. Consulta amb sentències preparades i `FOR UPDATE`, sense escriptures:

1. Línies directes `factura_linia` amb `SOURCE_TYPE='INSCRIPCIO'`, enllaçades a `factura` per estat de factura/cobrament/AEAT.
2. Relacions històriques `fact_rels` amb aquest origen; comprova que l'ancoratge a línia és verificable, o marca ambigu.
3. Moviments `enrollment_fund_movement` on la inscripció és origen o destí, incloses variants d'assignació, abonament i sortida si les files hi són. **No sumar imports sense aplicar semàntica de reversions**.
4. Per cada factura identificada, totes les línies (per detectar factura compartida) i `payment_allocation JOIN payment_transaction` (per identificar moviments externs i tipus sense dividir-los fictíciament per inscrit).
5. Retorna un fingerprint SHA-256 d'aquestes evidències i indicadors de factura compartida/relació ambigua.

El lector **sempre** respon `REVIEW_REQUIRED`, `reconciliation_complete=false`, `payer_party_key=null`, `available_surplus_cents=null` i `financial_effect_authorized=false`. Un fingerprint és una foto de registres SIF, **no una signatura de la voluntat del client ni un consentiment de devolució**. Aquests camps impedeixen que el resultat s'utilitzi directament com a prova positiva al `LateDiscountChoiceJournal`, que exigeix una font reconciliada.

## Límits, errors i recuperació

- No consulta encara **WEB.inscripcions**, l'oferta acceptada, promocions i retroactivitat, `IDPAG` ni la titularitat real del pagador. No determina per si sol si el receptor fiscal és qui va pagar.
- `payment_allocation` atribueix pagament a factura, no necessàriament a una inscripció de GRUP/PACK; els moviments `enrollment_fund_movement` necessiten reconciliació de `REVERSAL`, crèdit i `REFUND_EXIT` (inclosos reversos que poden no tenir `ID_INSC` propi). Els imports **no es computen com a superàvit**.
- El límit de 300 files per consulta, les referències UUID invàlides, la falta de transacció, `PDO::prepare/execute=false`, orígens inconsistents i assignacions en una altra factura bloquegen/fallen. No hi ha fallback a escriptures legacy ni cap acció de diners.
- Encara no és una ruta HTTP ni una consulta exposada a Intranet: les estructures de retorn són **internes**, i el futur consumidor haurà de limitar rols, camps i volum; mai exposar el bundle complet a navegadors.
- `FOR UPDATE` requereix validació amb MySQL real i ordre de locks coherent amb writers concurrents abans d'integrar l'executor. També cal gestionar versions coherents de WEB i SIF (BD separades): aquest lector no ofereix atomicitat entre les dues.
- Un error interromp la consulta sense acreditar disponibilitat, i el caller ha de fer rollback de la seva transacció. No hi ha modificació fiscal, SMTP, AEAT, links, crèdit ni devolució.

## Proves executades i NO executades

- **PASS:** `php -l` dels 2 PHP, PHP CLI 8.4.24. `php sif/tests/Unit/LateDiscountSifLedgerEvidenceReaderFakePdoTest.php` **25 PASS / 0 FAIL**.
- Comprovat que els blobs Git locals coincideixen amb els 2 blobs de GitHub publicats. [Evidència](../../05-proves-i-evidencies/UC-090/2026-10-24-ledger-sif-reader-offline.md).
- **NO EXECUTAT:** MySQL 8 de debò, locks/processos simultanis, schema aplicat, HTTP/HMAC, WEB+SIF, recuperació després de crash, AEAT, Redsys, saldos, bank exits, E2E o hosting. Fake PDO només demostra consulta/validació de retorns del lector.

## Què falta per integrar aquesta peça

1. Reader comercial WEB i resolució del dret de descompte, vinculant `ID_INSC/IDPAG` i línia congelada.
2. Reconciliador per pagador que combini sense duplicar pagaments, fraccions, múltiples factures, reversions, retencions, retorns i crèdits, amb versions i checkpoints.
3. Binding de `payer_party_key` a identitat real i evidència de consentiment; només aleshores construir una instantània amb `reconciliation_complete=true` que pugui validar el journal.
4. Selecció fiscal UC-074 (front #1296) i executor econòmic UC-028/029/105 idempotent, després de les aprovacions i proves necessàries.
5. Connexió als canals WEB/INTRANET propietaris sense reactivar vies retirades, auditories, outbox i tests MySQL 8 reals.

**Conclusió:** el primer lector SIF ja és codi executat en test de PDO simulat i publicat en candidata. La UC-090 sencera continua **DESENVOLUPAMENT PENDENT / NO-GO**, sense merge, desplegament ni migracions.
