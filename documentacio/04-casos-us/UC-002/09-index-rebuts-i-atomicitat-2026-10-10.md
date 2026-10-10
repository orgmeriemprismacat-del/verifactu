# UC-002 — Auditoria de l'índex de rebuts i atomicitat d'idempotència

**Revisió:** 2026-10-10. **Font:** comparació directa del codi GitHub; `main@3fb8261d0b6cbd71df51a7c7212ec294e5b36a1f` i branques de les PR #215, #383, #386. **Producció:** SHA i configuració efectiva **no verificats**.

## 1. Restricció SQL fiscalment rellevant

La migració `sif/database/migrations/2026_10_04_000033_add_payment_external_receipt_claim.sql` (blob `093f6140e8f0295e626a7f268f9226995186b55e`) defineix:

```sql
RECEIPT_KEY VARCHAR(180) PRIMARY KEY,
RECEIPT_TYPE VARCHAR(30) NOT NULL,
RECEIPT_VALUE VARCHAR(120) NOT NULL,
UUID_PAYMENT CHAR(36) NOT NULL,
UNIQUE KEY uq_payment_external_receipt_type_value (RECEIPT_TYPE, RECEIPT_VALUE)
```

**Rectificació auditada a partir del flux de control real:** a `main`, `PaymentRepository::externalReceipt()` inclou l'àlies històric `BANK_REF|x` entre les claus cercades per al rebut canònic `BANK_REFERENCE|x` (blob `e0537b776529fb21803e8bf8ad731c981f6791f2`, línies 230–267). Si `findByExternalReceipt()` troba una fila vàlida de `payment_external_receipt_claim` (línies 60–79), **retorna immediatament el pagament**, sense cridar `claimExternalReceipt()` ni inserir una nova clau. La crida a `claimExternalReceipt()` (línies 103–106) només passa pel camí alternatiu en què **no** es troba cap claim però **sí** un pagament històric a `payment_transaction`. L'afirmació anterior que el reintent `BANK_REF` existent inseria inevitablement un `BANK_REFERENCE` duplicat era **incorrecta**.

La restricció `UNIQUE(RECEIPT_TYPE, RECEIPT_VALUE)` continua essent obligatòria: el camí alternatiu, les dades històriques inconsistents i les curses entre transaccions necessiten proves reals amb MySQL. La prova de la PR #383 continua **pendent d'execució MySQL**, però **no s'ha de qualificar de vermella per aquest motiu sense evidència**. El contracte esperat és reutilitzar l'UUID del rebut i no duplicar-ne el fet econòmic.

## 2. Regresions noves del candidat funcional #215

`PaymentRepository` al cap de la PR #215 (blob `1b15ddf7126cd317745729529426ff4cbf04efcb`) elimina `provider_ref` de `externalReceipts()` i emet `BANK_REF|x` com a clau nova, perdent la cerca explícita de `BANK_REFERENCE|x`. La detecció d'un pagament real entre canals i d'un reintent bancari pot fallar.

La proposta correctiva [#386](https://github.com/orgmeriemprismacat-del/verifactu/pull/386), **apilada damunt de la branca de #215**, reintrodueix els identificadors `DS_ORDER`, `PROVIDER_REF`, `BANK_REFERENCE` (amb àlies `BANK_REF`). Conserva la comprovació contra UUID diferents i, quan ja existeix una reivindicació històrica, no duplica el mateix fet econòmic. `PaymentRepository.php` a #386: blob `0a9e97f3f44e46986a7e075437a72c38ccbd6747`.

## 3. Atomicitat i transaccions externes

Al candidat original #215, `findByExternalReceipt()` podia reivindicar nous àlies **abans** de `PaymentService::assertSameEconomicReceipt()` (tipus, import i assignacions). Si una transacció iniciada per un altre servei captura l'excepció de conflicte i després fa commit, pot conservar un àlies econòmicament incorrecte.

La PR #386 introdueix les correccions següents, **només com a candidat no desplegat**:

- `findByExternalReceipt()` passa a ser de lectura; les reivindicacions es fan després de validar el moviment.
- `PaymentRepository::claimVerifiedExternalReceipts()` envolta les reivindicacions d'un `SAVEPOINT`, amb rollback en errors.
- Els **quatre** camins de reutilització externa de `PaymentService` passen per `reuseVerifiedExternalReceipt()`: el `SAVEPOINT` cobreix verificació econòmica, noves reivindicacions i callback `afterPersist`. Blob actual `PaymentService.php`: `d65ff80dc9f9bd17584e1848e92b14401fe992de`.
- La creació d'un pagament nou dins `registerPaymentInTransaction()` manté el savepoint fins **després** de l'execució satisfactòria d'`afterPersist`; si aquest falla, es reverteixen el cobrament nou i els seus rebuts encara que un caller extern capturi l'error i faci commit.

Aquestes garanties són **disseny i implementació proposats**, no una verificació runtime. Les transaccions i callbacks compartits amb UC-006, reclamacions UC-012/024, fraccionaments i Redsys requereixen regressió abans d'integrar.

## 4. Proves creades a GitHub i estat real

| Fitxer / ubicació | Escenari | Estat |
|---|---|---|
| `sif/tests/Integration/Uc002ExternalReceiptIdentityContractTest.php`, PR #383 i #386 | Reintent de `provider_ref` parcial; claus `BANK_REFERENCE` i `BANK_REF` històriques | **DESENVOLUPAT, pendent MySQL**; el camí `BANK_REF` amb claim existent retorna sense INSERT segons el codi; encara no hi ha PASS de BD |
| `sif/tests/Unit/PaymentReceiptIdentityTest.php`, #386 | Contracte pur dels tres rebuts i col·lisió d'identitat | **DESENVOLUPAT**, encara no executat aquí |
| `sif/tests/run-uc002-receipt-unit.php`, #386 | Executar els tests pures de rebuts independentment de MySQL | **DESENVOLUPAT**, execució pendent |
| `sif/tests/Integration/Uc002VerifiedReceiptAliasAtomicityTest.php`, #386 | 1) conflicte d'import + commit del caller; 2) error d'auditoria després de reusar + commit; 3) error d'auditoria després de crear + commit | **DESENVOLUPAT**, execució MySQL pendent |
| Tests existents `RegisterPaymentTest.php`, #386 | Tres ajustos al recompte de claims quan coexisteixen `DS_ORDER`, `PROVIDER_REF` i `BANK_REFERENCE` | **REVISAR EN BD**, no comprovat |

La suite central `sif/tests/run-tests.php` necessita `SIF_ENV=test`, una base MySQL local `sif_test*` i extensions. Els jobs observats de GitHub Actions per #383/#386 figuren amb fallades, però no s'han pogut obtenir logs/steps suficients per atribuir-ne la causa. **No s'atorga cap PASS de MySQL, concurrència o preproducció.** Els tests PHP de fitxers anteriors i hashes documentats a `07`/`08` no validen els canvis nous d'aquesta revisió.

## 5. Portes de sortida del NO_GO

1. Executar els tests pures de #386 i la suite MySQL real en `sif_test*`, inclosa l'acceptació de l'àlies històric sense vulnerar l'índex únic.
2. Provar `afterPersist` reeixit i fallit, amb transacció pròpia i externa, i verificar **físicament** que cap claim/moviment queda després d'un error capturat pel caller.
3. Provar concurrència amb reintents del mateix `PROVIDER_REF`, `DS_ORDER` i referència bancària i amb diversos identificadors d'un sol fet econòmic.
4. Reconciliar #386 amb #215 sense substituir a cegues els serveis compartits amb les UC-006/012/024/025/063/104/105 i el codi que altres xats o Codex hagin canviat a `main`.
5. Revisar les fallades de GitHub Actions i completar TEST/PREPROD amb versió executable, BD i configuració efectiva registrades.

**Decisió:** `main` conserva el seu funcionament existent, la PR #383 continua com a regressió proposada i la #386 és una reparació apilada **DRAFT**. `#215` segueix **NO_GO de merge**. No desplegar ni donar la UC-002 per finalitzada.

## 6. Addenda de validació executable focalitzada — 2026-10-10

L'auditoria de la PR #386 ha ampliat la protecció de `PaymentService` a **quatre camins de reús de la mateixa clau idempotent**, perquè `afterPersist` no pugui deixar escriptures parcials quan el caller de la transacció externa captura l'excepció. S'ha afegit un cinquè escenari a `Uc002VerifiedReceiptAliasAtomicityTest.php` (pendent de MySQL): el callback modifica temporalment l'estat de cobrament, falla, i el caller fa `COMMIT`; la prova exigeix recuperar l'estat anterior.

A més, el classificador `isDuplicateKeyException()` de la candidata original acceptava qualsevol error de MySQL 1062 amb `KEY 'PRIMARY'`, incloent col·lisions en taules alienes a pagaments. S'ha creat `PaymentDuplicateKeyClassificationTest.php` i s'ha restringit el reconeixement a les restriccions d'idempotència i als prefixos de rebut `DS_ORDER|`, `PROVIDER_REF|`, `BANK_REFERENCE|`, `BANK_REF|`, tant en `PRIMARY` com en `payment_external_receipt_claim.PRIMARY`.

**Execució local amb PHP 8.4.24, limitada a lògica pura:**

| Evidència | Resultat |
|---|---|
| `PaymentReceiptIdentityTest.php`, blob `cf7230da5da02c04462764b3a09cfa111e9af463` | **4/4 PASS** |
| `PaymentDuplicateKeyClassificationTest.php`, blob `c27c5c73f419617ede11b0745efbb0038ce9bcce` | Abans del fix: **1/3 PASS**; després: **3/3 PASS** |
| Runner `sif/tests/run-uc002-receipt-unit.php`, blob `e55c64e741b40c967a5c47402865deebc1044447` | **7/7 PASS** |
| Identitat de les proves i del runner | `git hash-object` local idèntic als SHA GitHub |
| Identitat dels mètodes de producció utilitzats en la prova aïllada | Comparació de longitud/FNV32 de fragments amb els mètodes exactes de `PaymentRepository` i `PaymentService` a #386 |

Les proves s'han fet amb **fragments exactes dels dos mètodes purs**, però amb un bootstrap local i dependències auxiliars simplificades; no s'ha executat la classe SIF sencera. **No** hi ha cap PASS d'integració MySQL, CI, HTTP, concurrència ni producció, i els cinc tests d'atomicitat de #386 són encara **PENDENTS**. Tot el codi correctiu és a la PR #386 (DRAFT), mentre `main` només rep aquesta addenda documental. `#215` i `#386` continuen **NO_GO de merge i desplegament**.

## 7. Prova de control sense MySQL sobre el repositori ACTUAL — 2026-10-10

S'ha afegit el test `sif/tests/Unit/Uc002LegacyReceiptClaimNoDbTest.php` i l'executable `sif/tests/run-uc002-legacy-receipt-no-db.php`, a una branca petita derivada de `main`, per provar el flux **real** de `PaymentRepository::findByExternalReceipt()` mitjançant una subclasse de `PDO` que no obre connexió. Els casos especificats són: (1) `BANK_REF` històric amb claim existent, reutilització sense cap INSERT; (2) pagament antic sense claim, adopció canònica única en el camí de fallback; (3) dues reivindicacions conflictives, error 409 sense escriptures. **Resultat reproduït localment** amb PHP 8.4.24 sobre una classe mínima que incorpora literalment els **tres mètodes originals** `findByExternalReceipt()`, `claimExternalReceipt()` i `externalReceipt()` de `main`: **3/3 PASS**. Identitat contrastada amb GitHub en longitud i FNV32: `2003 / b3459242`, `560 / 93a03ac8` i `1338 / 1d2a0cfe`. La subclasse `PDO` i `PDOStatement` simula files i registra les consultes sense obrir cap connexió. **No s'ha executat encara el test complet del checkout amb tota la classe original ni s'han verificat restriccions d'índex, SQL, locks o concurrència amb MySQL real**. El resultat prova el control de flux dels tres mètodes, no el comportament integral de la base de dades.

**Aquesta secció corregeix explícitament el diagnòstic dels apartats 1 i 4, en lloc d'amagar-lo.** La pèrdua de `provider_ref` i el canvi de claus de la PR #215 continuen sent regressions documentades; aquesta rectificació no valida ni aprova la PR #215 ni la #386.

## 8. Lookup complet amb PDO simulat — PR #386, 2026-10-10

S'ha afegit a la [PR correctiva #386](https://github.com/orgmeriemprismacat-del/verifactu/pull/386) `sif/tests/Unit/PaymentExternalReceiptLookupTest.php`, blob Git **`469dca007009879c5ee815e2c367cbc460f00349`**. Aquesta prova utilitza una subclasse de `PDO`/`PDOStatement` que registra les SQL i simula les files retornades, sense connexió de base de dades. S'ha afegit al runner `sif/tests/run-uc002-receipt-unit.php`, blob Git `9e5c7f25e685db44492d9cf9309d8264effbdad7`.

**Resultat d'execució real amb PHP 8.4.24:** `php -l` correcte i **4/4 proves PASS** sobre un adaptador local que reprodueix el mètode públic `findByExternalReceipt()` i els seus mètodes auxiliars, basant-se en la branca #386. El fitxer de proves executat coincideix byte a byte amb GitHub (verificació `git hash-object` amb el blob citat).

| Cas | Resultat |
|---|---|
| Àlies bancari històric `BANK_REF` i consulta bloquejant `FOR UPDATE`, sense escriptures | PASS |
| `provider_ref` per cerca fallback a `payment_transaction.PROVIDER_REF`, sense escriptures | PASS |
| Dos UUID diferents reivindicant àlies del mateix rebut: conflicte 409 sense cap `INSERT` | PASS |
| Metadades de `PROVIDER_REF` incompatibles: conflicte 409 sense cap `INSERT` | PASS |

**Control comparatiu negatiu:** el mateix test exacte, executat amb una reproducció local dels mètodes de `main` anteriors al fix, dóna **2 PASS / 2 FAIL**; les fallades corresponen al fallback provider-only (fa una inserció extra) i a la manca de rebuig de metadades incompatibles. Aquesta comparació no constitueix una prova MySQL de producció.

**Límit de l'evidència:** l'adaptador local reprodueix el mètode, però no és el fitxer complet `PaymentRepository.php` carregat amb les dependències reals del SIF. No s'ha executat encara el runner complet de les **11 proves planificades** contra un checkout, ni la suite MySQL ni concurrència. Aquest entorn local no té l'extensió PHP `pdo_mysql` ni `mbstring`, ni servidor MySQL SIF configurat. GitHub Actions per #386 es mostren fallits en uns tres segons, sense passos ni logs accessibles per atribuir-ne la causa. **NO_GO de merge #215/#386 i de desplegament.**
