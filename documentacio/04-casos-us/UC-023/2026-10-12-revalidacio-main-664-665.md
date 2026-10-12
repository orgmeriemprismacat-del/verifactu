# UC-023 — Revalidació després de #664/#665 (12/10/2026)

**Estat: desenvolupament en branca / NO-GO E2E.**

La PR #667 s'havia preparat sobre un main anterior, però #664 i #665 han
integrat després els mateixos lots, el planificador, el connector de grup/pack
a l'alta i la persistència de titularitat com a peça separada.
No s'ha de fusionar #667 en bloc contra main: seria reintroduir codi antic
sobre serveis que ja han avançat.

Aquest canvi té abast estrictament complementari:
1. UC-006 i UC-023 comproven tipus de `payment_transaction` després del
   `FOR UPDATE` abans d'aprofitar lots existents (CHARGE/COMPENSATION/REFUND).
2. Un lot existent de cèntims zero o sense `UUID_MOVEMENT` no s'accepta com
   evidència de cobrament compartit.
3. `RedsysGroupInvoiceService` projecta `paid_total` exclusivament de
   transaccions confirmades, amb sumes exactes en cèntims i reemborsaments
   restats (sense `float` o `max(0)` que amagui saldo negatiu).
4. `SharedReceiptFundPersistenceService` revalida tots els lots contra
   `payment_allocation` al final, **encara abans del COMMIT extern**.
5. Regressions pures preparades per al saldo confirmat i lots corruptes.

**Continua pendent:** connectar `SharedReceiptDistributionCoordinator` i
`SharedReceiptFundPersistenceService` al worker real per cobraments mixtos
de packs/grups, preservar titularitats i descomptes per participant,
automatitzar manuals sobre factura prèvia i demostrar MySQL de dues connexions.
La regla fiscal DEC-FRAC-2026-10-11-01..06 no canvia.

No s'han fet `php -l`, proves amb MySQL ni E2E en aquesta sessió.
GitHub Actions amb `steps=null` no és una execució de tests.
Ni PRE ni producció estan aprovades per aquesta branca.

## Entrades de pagament manual CLI

Els scripts `process-manual-payment.php` i `process-manual-installment.php`
passaven l'import d'usuari per `(float)` i `number_format()`, que
autoritzava un arrodoniment silenciós abans de validar el rebut al SIF.
Ara utilitzen `ManualCliMoneyAmount`: decimal explícit de 0,01 EUR,
màxim dos decimals, sense notació científica ni `float`; no es reescriu
un rebut de 12.001 en 12.00/12.01. Regressions afegides al runner dirigit.

## Rebase semàntic contra main f0a291c (12/10/2026)

Els canvis posteriors de main a `EnrollmentFundMovementRepository`,
`CourseChangeFundReconciliationService` i
`EnrollmentCancellationFundReconciliationService` ja inclouen controls més
estrictes de tipus confirmat, lot per factura i compatibilitat amb línies de
descompte. Es retiren les versions antigues d'aquesta PR i es conserva el codi
de main íntegrament. El `GroupLegacyFullInvoiceGuard` es manté intacte.
El delta d'aquesta candidata queda acotat al saldo confirmat exacte de grup,
la lectura CLI manual sense arrodonir, el guard final del connector compartit,
diagnòstics i tests. No s'activa el cobrament mixt de packs/grups.
