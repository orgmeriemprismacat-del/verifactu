# UC-021 / UC-002 / UC-006 — Serialització bilateral de cobrament (12/10/2026)

**Estat:** branca d'integració CANDIDATA, NO-GO PRE/PROD. No hi ha cap canvi en les regles fiscals acordades. Referències: #144, #629, #633, #664, #673 i decisions DEC-FRAC-2026-10-11-01..06.

## Context verificat contra main
- #664 i #673 estan fusionades: els lots per inscripció i la quadratura per `UUID_PAYMENT`, factura, línia i inscripció no s'han de reimplementar ni duplicar.
- #629 continua antiga/draft: recuperar només deltes que encara faltin.
- #633 només ofereix migració `enrollment_payment_flow_lock`, repositori i proves amb PDO simulat; no connectava els canals.
- `RedsysCourseSifBalanceGuard` serialitza els intents CURS pel seu lock de saldo, i `RedsysCourseSettlementHandler` pren un GET_LOCK específic de CURS. **Cap dels dos, per si mateix, serialitza UC-021 amb el mateix conjunt de claus d'inscripció.**

## Delta de la present branca
1. Port mínim de `enrollment_payment_flow_lock` i `EnrollmentPaymentFlowLockRepository` de #633: InnoDB i ordenació ascendent de les inscripcions d'origen.
2. Recuperació del guard bilateral `InvoiceBeforePaymentRedsysGuardRepository` de #144. La consulta no bloqueja només per la inexistència de files; primer s'ha adquirit un lock físic d'inscripció.
3. `InvoiceService`: dins la transacció d'emissió, abans de comprovar cobertura, el flux de factura prèvia UC-021 bloqueja totes les inscripcions i rebutja factures SIF i intents Redsys incompatibles. L'emissió Redsys CURS bloqueja igualment i rebutja cobertura UC-021.
4. `RedsysCoursePaymentIntentService`: tant el flux CURS ordinari com el de finançament USOC adquireixen el mateix lock i comproven la cobertura abans de crear/reutilitzar l'intent.
5. `PrismaStudentCourseCheckoutService`: curs Alumne PrisMa adquireix el mateix lock abans de conciliar saldos i crear la intenció.
6. Recuperat el runner offline de #633 (PDO simulat). **Que existeixi no equival a haver-lo executat o a tenir concurrència MySQL verificada.**

## Invariants que NO han canviat
- Una transacció bancària confirmada conserva **un únic UUID_PAYMENT físic**. `payment_allocation` es reparteix per factura i `enrollment_fund_movement` per factura/línia/inscripció; les seves sumes han de coincidir en cèntims exactes.
- Una factura compartida sense atribució quantitativa demostrable no es prorrateja per defecte; bloquejar 409 i reconciliar.
- Un cobrament posterior sobre factura prèvia s'imputa a aquella factura; si el tram encara no està facturat s'aplica la regla de factura pel cobrament.
- Cap callback o reintent pot inventar un cobrament, una factura o un lot. Canvi/baixa/devolució fan servir lots originals verificats i moviments nous traçables.

## NO-GO: comprovacions obligatòries abans de fusió/deploy
- [ ] Revisar tot el diff sobre la darrera versió de main, sense recuperar cap codi obsolet de #144.
- [ ] `php -l` als PHP nous i modificats; executar `sif/tests/run-uc021-lock-offline.php` i regressions de fraccionament/atribució.
- [ ] MySQL 8 aïllat: migració amb collation i esquema reals; dues connexions simultànies UC-021 vs Redsys, ordre invers de múltiples inscripcions, proves de rollback i replay.
- [ ] Confirmar cobertura amb `sif_dev`: UC-021 factura prèvia vs intent Redsys concurrent, intenció prèvia vs UC-021, venciment, notificació validada tardana i no emissió duplicada.
- [ ] Revisar tractament del callback tardà: registrar evidència del cobrament signat per conciliació / REVIEW sense fiscalitat automàtica indeguda. Verificar amb la correcció del receptor corresponent.
- [ ] E2E: primera i segona fracció, curs ja començat, rebuts mixtos, PACK/GRUP, pagament manual sobre factura emesa, USOC com a segon pagador, descomptes amb línia negativa.
- [ ] E2E de canvis, baixes, devolucions parcials/completes, compensacions i rectificatives: mantenir lots, `UUID_PAYMENT` i beneficiari del reemborsament separats.
- [ ] Comprovar `PaymentFundAttributionIntegrityGuard`: suma de `payment_transaction.IMPORT` = suma `payment_allocation` per factura = lots atribuïts, sense duplicats.
- [ ] Conservar evidència del test real, decisions de desplegament i aprovació fiscal/PDF/QR/AEAT per separat.

No s'han executat migracions, backfills, proves MySQL ni desplegaments en DEV/PRE/PROD. GitHub Actions continuava sense evidència fiable d'execució: els checks no es consideren verds.

**Criteri:** si qualsevol camí de cobrament continua sense el lock/guard bilateral o no preserva una evidència de cobrament tardà, la PR no pot desplegar-se. La fusió de desenvolupament, si s'autoritza, no implica GO de desplegament.


## Reconciliació amb main i verificació final de la PR #681

La branca incorpora el merge de main i conserva els seus canvis de callback:
`RedsysCallbackService` ja envia un primer cobrament Redsys signat i tardà a
`REVIEW`, obre incidència amb journal i **no encua cap emissió fiscal**.
No duplicar aquesta lògica ni reobrir-la en un replay.

Canvis bilaterals verificables al codi:
- L'emissió UC-021 i l'emissió Redsys CURS prenen la mateixa fila
  `enrollment_payment_flow_lock` abans de consultar cobertura.
- Els intents Redsys CURS, USOC_ALUMNE i Alumne PrisMa prenen la mateixa clau
  abans de crear o reutilitzar una intenció.
- El guard cerca també intents `USOC_ALUMNE`, compara venciments via
  `UTC_TIMESTAMP()` i bloqueja notificacions `REVIEW`.
- `InvoiceBeforePaymentCoverageRepository::findClaims` admet
  `FOR UPDATE` per evitar lectures d'una instantània anterior
  en `REPEATABLE READ` als recorreguts serialitzats.

Comprovacions (no confondre fitxers de test amb proves executades):
```bash
php -l sif/src/Repository/EnrollmentPaymentFlowLockRepository.php
php -l sif/src/Repository/InvoiceBeforePaymentRedsysGuardRepository.php
php -l sif/src/Repository/InvoiceBeforePaymentCoverageRepository.php
php -l sif/src/Service/InvoiceService.php
php -l sif/src/Service/RedsysCoursePaymentIntentService.php
php -l sif/src/Service/PrismaStudentCourseCheckoutService.php
php -l sif/tests/run-uc021-lock-mysql.php
php sif/tests/run-uc021-lock-offline.php

# Només en localhost sif_test* amb migracions aplicades prèviament:
SIF_ENV=test SIF_UC021_RUN_MYSQL=1 php sif/tests/run-uc021-lock-mysql.php
# Inclou els regressius de callback REVIEW a la mateixa BD aïllada:
php sif/tests/run-redsys-callback-review-tests.php
```

**Estat: no s'ha acreditat cap execució MySQL 8 ni E2E.**
Aquest entorn no té `pdo_mysql`; els tests de dues connexions
s'han incorporat però NO s'han executat. Mantindre NO-GO PRE/PROD
fins a conservar evidències de les dues sessions, els callbacks tardans,
les fraccions, els rebuts mixtos i l'absència de doble cobrament/factura.


## Evidència local reproduïda el 12/10/2026

Entorn de verificació: PHP CLI 8.4.24; `PDO` disponible, però sense cap
driver PDO ni servidor MySQL. Els fitxers PHP utilitzats als tests offline
s'han copiat del repositori i s'han contrastat per Git blob SHA.

| Comprovació | Resultat |
| --- | --- |
| `php -l` sobre `EnrollmentPaymentFlowLockRepository.php` i els dos tests de lock | PASS |
| `php -l` sobre `InvoiceBeforePaymentRedsysGuardRepository.php` i els dos tests nous | PASS |
| `php sif/tests/run-uc021-lock-offline.php` | **5/5 PASS** |
| `php sif/tests/run-uc021-guards-offline.php` | **5/5 PASS** |
| Dues connexions `pdo_mysql` / MySQL 8, migració i E2E | **NO EXECUTAT / NO-GO** |
| GitHub Actions | Runs de la PR en fallada; sense evidència d'execució de passos |

La segona suite verifica els dos `SOURCE_TYPE`, vigència UTC, lectura
`FOR UPDATE`, intents `REVIEW` bloquejants, refusos bancaris `ERROR`,
factura existent i validador d'identitat. **Aquests tests fan servir PDO
simulat**: no són una evidència de serialització de dues connexions MySQL.
Cal passar `run-uc021-lock-mysql.php` sobre `sif_test*`, revisar el
flux econòmic E2E i registrar els seus resultats abans d'aprovar PRE/PROD.

**Aprovació de fusió de codi, si es realitza, no és aprovació de desplegament.**
