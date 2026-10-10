# UC-016 · Planificador de cobraments parcials i control del ledger (2026-10-10)

**PR funcional aïllada:** `feat/uc-016-group-partial-allocation-plan-2026-10-10`. Complement de la PR documental #394. **NO-GO** per a integració de cobrament/producció: és una regla pura encara **no connectada** al worker, a PaymentService ni a cap escriptura SQL.

## 1. Divergència concreta corregida en una peça independent

El candidat antic `GroupEnrollmentFundAllocationService::allocate()` a `feat/uc-016ab-postissue-2026-10-07`, blob `e8e646906b702bf5c71f83cdba538fcb517e1959`, compara:
- suma de totes les línies del grup **amb** l'import de l'únic cobrament;
- `factura.TOTAL` **amb** aquest mateix cobrament.

Aquest disseny només serveix quan un únic `CHARGE` satisfà el 100 % de la factura, i **no** es pot reutilitzar tal qual amb el F-118 ja integrat via #247: un `IDPAG`, una factura completa i diversos `CHARGE` separats de 80/120 €.

La branca d'UC-002 [#215](https://github.com/orgmeriemprismacat-del/verifactu/pull/215) també inclou `PaymentEnrollmentFundAllocationService` i modificacions a `EnrollmentFundMovementRepository` i `PaymentService`; per tant, **no** hem duplicat aquestes classes ni modificat la persistència comuna.

## 2. Nou servei pur (implementat i provat localment)

`sif/src/Service/GroupPaymentAllocationPlanner.php` (blob GitHub `f68b507afe64b0cf991944999ed808514d5600b1`) exposa:

```php
public function plan(array $invoiceLines, string $paidBefore, string $paidAfter): array
```

**Entrades obligatòries per al futur consumidor:** línies fiscals congelades i verificades (`id_insc`, `amount` decimal exacte), total acumulat de cobrament anterior i posterior obtinguts de registres SIF de pagament/cobertura sota control transaccional. **No** confiar en POST, screenshot ni únicament en `PAGAMENT` legacy per construir-les.

**Regla calculada:** mateixa prioritat determinista d'`ID_INSC` ascendent que `LegacySyncService::syncGroupPaymentProjection()`, però sense cap E/S:
- suma total de línies en cèntims;
- calcula target acumulat per línia abans i després de la fracció;
- retorna només el delta positiu atribuït a cada membre;
- exigeix `sum(delta) = paid_after - paid_before`;
- rebutja membres duplicats/IDs invàlids, imports no exactes, pagament regressiu i cobrament per sobre de la factura;
- retorn de delta zero = pla buit, **no** autoritza crear un `CHARGE` de valor zero.

**Exemple**: línies A(ID801)=100,00; B(ID802)=100,00.
- Abans 0,00 → després 80,00: A=80,00.
- Abans 80,00 → després 200,00: A=20,00 i B=100,00.
- Totals per membre 100,00 cadascun; total efectivament aportat 200,00. No implica que la titularitat de dret a devolució sigui l'alumne: pot ser el responsable del grup.

**Important:** això reflecteix el comportament de distribució que ja executa el sync legacy. **No és encara una política fiscal o de propietat de fons aprovada.** La distribució de `EXTERNAL_ALLOCATION` efectiva haurà d'estar reconciliada amb `payment_allocation`, moneda EUR, `UUID_PAYMENT`, `UUID_FACTURA`, `ID_FACTURA_LINIA`, idempotència durable i reversions. No s'executa cap inserció aquí.

## 3. Evidència d'execució real sense BD

Runner independent `sif/tests/run-uc016-group-allocation-planner-tests.php`, blob GitHub `4445c4dc726eeff68d749105cdb1bf8add1431f5`.

- Codi del planificador local i de GitHub: **mateix Git blob** `f68b507afe64b0cf991944999ed808514d5600b1`.
- Runner local i GitHub: **mateix Git blob** `4445c4dc726eeff68d749105cdb1bf8add1431f5`.
- Dependències reconstruïdes des dels blobs exactes de main: `sif/src/autoload.php` = `90a706911186688d3f4e81cdcd3ef137dddadbd8`; `SifException.php` = `666b776e462322f5112b52908a178e9a026cc979`.
- Entorn local PHP CLI **8.4.24**. `php -l`: **2/2 PASS**; runner `php sif/tests/run-uc016-group-allocation-planner-tests.php`: **14 PASS / 0 FAIL / exit 0**.
- Empremta SHA-256 del text de sortida del runner: `76d6dcd5ad8199d1f4be1fcec717cbf725de84c65cee4267b3bd5da9222e04da`.
- Escenaris: fracció 80; fracció 120; cobrament únic; ordre de línies; replay pur; delta zero; regressió; excés; duplicat; decimals no exactes; IDs invàlids; cèntim exacte; incoherència d'import; tres fraccions.
- **Limitació ambiental acreditada:** `pdo_mysql` **NO** disponible a l'entorn local. No s'ha executat MySQL, migracions, callbacks, workers ni preproducció; les proves no acrediten que l'escriptura al ledger sigui idempotent.

## 4. Integració pendent (bloquejant)

1. Abans d'utilitzar el pla, congelar totes les línies `factura_linia` i procedència `INSCRIPCIO` per l'únic UUID fiscal, i reconstruir el saldo acumulat **dels pagaments SIF confirmats** sota lock, sense barrejar imports d'altres factures.
2. Decidir i provar la distribució individual (ordre ID ascendent actual) amb el criteri de secretaria i auditoria: la política pot haver de canviar abans d'activar-se, sense reescriure factures.
3. Integrar l'atribució via `PaymentEnrollmentFundAllocationService` i contracte UC-002 #215 quan estiguin reconciliats; mateix `UUID_PAYMENT` per totes les files del cobrament, **idempotència de moviment** per payment+invoice+ID_INSC, relectura de pagaments i refunds sota transacció.
4. Test MySQL real amb 80/120, callbacks intercalats, retry al mateix DS_ORDER, reemborsaments parcials, UC-004, import divergent, fons d'una altra factura i concurrència. No es pot activar `confirm` UC-016B fins controlar el creditor real, la procedència i l'enllaç amb UC-027/072.
5. Revisar CI i main de cada branca abans de merge. Aquesta PR és **draft**, no tocar `original/`, `codi-drive/`, frontends, altres UC o flags, ni desplegar.

**Estat:** pla de cèntims **IMPLEMENTAT / PROVAT localment com a funció pura / SHA VERIFICAT**. Ledger persistent **PENDENT / NO PROVAT**; producció **NO VERIFICADA**.
