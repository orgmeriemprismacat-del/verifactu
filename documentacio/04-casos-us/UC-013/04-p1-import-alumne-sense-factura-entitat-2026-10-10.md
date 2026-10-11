# UC-013 — P1: reconciliació de factura alumne sense factura d'entitat (10/10/2026)

**Perímetre:** codi SIF acotat, cap endpoint, migració, web, intranet o còpia legacy modificats.

## Problema demostrat per lectura de main

A main@74eb7b3b3c063623ef2f48cc8b5552e3d1025d6a, `UsocCaseReconciler::reconcile()` deixa `PENDING_ENTITY_INVOICE` si la factura alumne és `PAID` però encara no hi ha factura entitat **sense comparar** `factura.TOTAL` amb el `STUDENT_AMOUNT` de `usoc_financing_case`. Els totals de les dues factures només es comparaven després de trobar factura entitat.

Exemple controlat: factura alumne `120.00 / PAID`, import d'alumne congelat `119.99`, factura entitat encara absent. El codi anterior retornaria `PENDING_ENTITY_INVOICE`, malgrat una divergència d'1 cèntim. És una inconsistència d'estat, no una acreditació de corrupció a producció.

## Implementació exacta

- `sif/src/Domain/DecimalAmount.php`: codi reutilitzat sense canvis de la PR #223, blob `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`. No crear un segon parser.
- `sif/tests/Unit/DecimalAmountTest.php`: tests reutilitzats sense canvis de #223, blob `9c330b7f016ac47fd60a2b17d866484b686ae62d`.
- `sif/src/Service/UsocCaseReconciler.php`: compara totals via `DecimalAmount::cents`, rebutja imports invàlids abans de normalitzar, i valida el total de l'alumne **abans** de decidir `PENDING_ENTITY_INVOICE`; divergència -> `REVIEW_REQUIRED`.
- `sif/tests/Integration/UsocCaseReconcilerTest.php`: dues proves de regressió afegides: mismatch alumne `119.99` / factura `120.00` abans de factura entitat -> `REVIEW_REQUIRED`; control coherent `120.00` -> `PENDING_ENTITY_INVOICE`.

## Quatre estats

- ORIGINAL: cap mutació; aquesta regla pertany al SIF nou, no inferir-ne la semàntica del legacy.
- ACTUAL PRODUCCIÓ: **NO VERIFICADA**, no hi ha revisió de desplegament.
- DESENVOLUPAT: main tenia el bug; aquesta branca corregeix el reconciliador; #223 contenia DecimalAmount però **no** la condició prèvia sense factura entitat.
- FINAL: cap cas USOC conciliat/pendent considerat coherent si el total alumne no correspon al snapshot congelat.

## Evidència d'execució real

PHP CLI local: **8.4.24**, sense `pdo_mysql`, `pdo_sqlite` ni MySQL. S'han reconstruït localment els fitxers PHP de classe/utility/unit test i s'ha comprovat que `git hash-object` coincideix **exactament** amb els blobs d'aquesta branca per a:

- DecimalAmount.php `1cc97a...`;
- DecimalAmountTest.php `9c330b...`;
- UsocCaseReconciler.php `908ac8f738d4f47d4989837e0c0c0930b2057f49`.

Resultats locals:
- `php -l` per als tres PHP d'idèntic blob: **PASS**;
- 2 mètodes originals de `DecimalAmountTest`: **PASS** en arnès local amb Assert equivalent;
- 10 comprovacions invocant per reflexió els mètodes reals `sameMoney` i `caseStatus`: **PASS**;
- 15 assertions aïllades addicionals del parser decimal exacte: **PASS**.
  
**No** s'han executat les dues proves MySQL noves ni el runner SIF complet, i no es presenten aquests exercicis aïllats com a integració real. L'arnès local no és part del repositori.

## Riscos i portes

- `UsocFinancingCaseRepository::updateReconciliation` persisteix estat; les proves MySQL continuen essent obligatòries abans de merge funcional.
- La precisió monetària d'altres serveis USOC no queda arreglada per aquest lot; #223 modifica components transversals i requereix reconciliació separada.
- Revisar concurrència/lock transaccional del reconciliador; no atribuïm garanties de `SELECT FOR UPDATE` sense transacció verificada.
- Coordinació amb UC-002, UC-003/063, UC-005 i UC-019/020; cap PR antiga (#152/#223) no s'ha importat en bloc.
- CI del commit final, MySQL, preproducció i E2E **PENDENTS**. Cap merge ni desplegament autoritzat sense evidències.

**Traçabilitat:** US13-A08 → `UsocCaseReconciler::reconcile` → `factura.TOTAL`, `ESTAT_COBRAMENT`, `usoc_financing_case.STUDENT_AMOUNT`, `STATUS` → `UsocCaseReconcilerTest::testPaidStudentAmountMismatchBeforeEntityInvoiceRequiresReview` / `testPaidStudentCorrectAmountCanWaitForEntityInvoice` → CI/MySQL pendent.

**Documentació general:** PR #387 manté la matriu global, UML i fitxa; aquesta nota és el lot de codi P1 separat i no converteix la UC sencera en lliurable.

## Prova reproduïble sense MySQL — 10/10/2026

La PR afegeix `sif/tests/run-uc013-decimal-no-db.php`, que executa `DecimalAmountTest` sense invocar el preflight MySQL de `sif/tests/run-tests.php`. És un runner focalitzat: **no** prova `UsocCaseReconciler::reconcile`, persistència, transaccions ni e2e.

**Execució local PHP 8.4.24, reconstrucció de sis fitxers amb blobs Git verificats:**

| Fitxer | Blob Git idèntic local / GitHub |
|---|---|
| `sif/src/Domain/DecimalAmount.php` | `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9` |
| `sif/tests/Unit/DecimalAmountTest.php` | `9c330b7f016ac47fd60a2b17d866484b686ae62d` |
| `sif/tests/Support/Assert.php` | `d0d2e652fd7129cc9009d9fd1091e0ef1230721f` |
| `sif/src/autoload.php` | `90a706911186688d3f4e81cdcd3ef137dddadbd8` |
| `sif/tests/bootstrap.php` | `36d925aeaedb0bf83b62ef02736514554d22389f` |
| `sif/tests/run-uc013-decimal-no-db.php` | `7ef4b0a35b80372e75067ad9980c777a232185d6` |

Comanda sobre la còpia temporal: `php /tmp/uc013_decimal/sif/tests/run-uc013-decimal-no-db.php`.

```text
[PASS] testParsesAndFormatsExactCentsWithoutFloatArithmetic
[PASS] testRejectsMoreThanTwoDecimalsScientificNotationAndMalformedValues
UC-013 DecimalAmount no-DB: 2 passed, 0 failed
```

**PROVAT:** exclusivament parser decimal i 2 mètodes de test originals, amb bytes coincidents amb els 6 blobs indicats. **NO PROVAT:** les dues noves regressions MySQL del reconciliador, el runner global, el CI al SHA final, cap PRE/PROD. `DRAFT / NO-GO MERGE` continua vigent.
