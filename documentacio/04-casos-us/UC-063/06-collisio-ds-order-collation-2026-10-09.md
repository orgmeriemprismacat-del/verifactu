# UC-063 — DS_ORDER: col·lació SQL versus identitat exacta (2026-10-09)

**Estat:** troballa tècnica confirmada per codi i migració; correcció i quatre tests de regressió escrits a la branca de [PR #293](https://github.com/orgmeriemprismacat-del/verifactu/pull/293). **Proves noves: encara NO EXECUTADES sobre el SHA actual.** Nou criteri de fusió: T04/T05 MySQL + tests d'identitat del DS_ORDER i regressió per canal.

## Troballa i reproducció lògica

La migració `sif/database/migrations/2026_06_19_000002_create_redsys_payment_intent.sql` defineix:

```sql
DS_ORDER VARCHAR(40) NOT NULL,
UNIQUE KEY uq_redsys_intent_ds_order (DS_ORDER)
-- Taula InnoDB amb COLLATE=utf8mb4_unicode_ci
```

`utf8mb4_unicode_ci` és una col·lació **case-insensitive**. Per tant, una cerca SQL `WHERE DS_ORDER = ?` i l'índex únic poden considerar equivalents `CASEORDERUC063` i `caseorderuc063`, tot i que els identificadors **no siguin idèntics com a cadenes**. Aquesta distinció importa perquè `DS_ORDER` és un identificador de la transacció amb el TPV Redsys, no una cadena de cerca d'usuari.

A l'estat ACTUAL de `main`, `RedsysPaymentIntentRepository::findByDsOrder` busca per `DS_ORDER`, mentre `RedsysPaymentIntentService::sameIntent` **no exigeix la igualtat exacta de `DS_ORDER`**, només de la resta de dades comercials. Dos valors que només difereixen en majúscules/minúscules es poden classificar erròniament com un reintent idempotent i retornar el valor persistent diferent.

La protecció FINAL candidata **no altera l'esquema** ni la col·lació global: afegeix a `sameIntent` una comparació PHP estricta

```php
(string) $existing['DS_ORDER'] === $intent['ds_order']
```

que, si falla, produeix `SifException::conflict` amb codi **409** tant en la lectura inicial com en la relectura `FOR UPDATE` posterior a la col·lisió SQL. Es manté el reús per `DS_ORDER` realment idèntic.

## Quatre estats i traçabilitat

| Estat | Comportament | Evidència |
|---|---|---|
| **ORIGINAL** | Referència històrica legacy; no atribuir-li aquest servei SIF | `original/` immutable; no modificat |
| **ACTUAL main** | Consulta amb col·lació CI i comparació semàntica sense DS_ORDER exacte | `RedsysPaymentIntentRepository.php`, `RedsysPaymentIntentService.php` de `main` |
| **DESENVOLUPAT PR #293** | Recuperació de carrera `23000/1062`, comprovació exacta `DS_ORDER` i conflicte 409 | Fitxers SIF modificats en PR #293, sense desplegament acreditat |
| **FINAL candidat** | Igualtat exacta del DS_ORDER + idempotència semàntica + cobertura MySQL i per canal + CI acreditat | Tests i gates encara pendents d'executar |

## UML de seqüència — abans (ACTUAL main)

```mermaid
sequenceDiagram
    actor C as Checkout
    participant S as RedsysPaymentIntentService
    participant R as RedsysPaymentIntentRepository
    participant DB as MySQL utf8mb4_unicode_ci
    C->>S: create(ds_order="caseorderuc063")
    S->>R: findByDsOrder(caseorderuc063)
    R->>DB: SELECT WHERE DS_ORDER=?
    DB-->>R: DS_ORDER="CASEORDERUC063"
    R-->>S: Intent existent
    Note over S: sameIntent omet comparar DS_ORDER exacte
    S-->>C: Reutilitza UUID i DS_ORDER diferent
```

## UML de seqüència — candidat FINAL

```mermaid
sequenceDiagram
    actor C as Checkout
    participant S as RedsysPaymentIntentService
    participant R as RedsysPaymentIntentRepository
    participant DB as MySQL utf8mb4_unicode_ci
    C->>S: create(ds_order="caseorderuc063")
    S->>R: findByDsOrder(caseorderuc063)
    R->>DB: SELECT WHERE DS_ORDER=?
    DB-->>R: DS_ORDER="CASEORDERUC063"
    R-->>S: Intent existent
    S->>S: Compara DS_ORDER exactament
    alt DS_ORDER diferent
      S-->>C: Conflicte 409
    else DS_ORDER i payload equivalents
      S-->>C: UUID original i idempotency_reused=true
    end
    Note over S,DB: També s'aplica després d'INSERT 1062 i SELECT FOR UPDATE
```

## Fitxers, accions i proves

| Component | Canvi | Estat |
|---|---|---|
| `sif/src/Service/RedsysPaymentIntentService.php` | afegeix comparació estricta a `sameIntent` | **Implementat a branca** |
| `sif/tests/Unit/RedsysPaymentIntentRecoveryUnitTest.php` | `testDifferentCaseDsOrderFoundInitiallyIsConflict409` | **PASS, PDO simulat al SHA actual** |
| mateix fitxer | `testDifferentCaseDsOrderAfterInsertRaceIsConflict409` | **PASS, PDO simulat al SHA actual** |
| `sif/tests/Integration/RedsysPaymentIntentTest.php` | `testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase` | **Escrit, NO executat** |
| mateix fitxer | `testConcurrentCaseInsensitiveDsOrderCollisionIsConflict` | **Escrit, NO executat**, requereix MySQL real |
| `sif/database/migrations/..._create_redsys_payment_intent.sql` | no es canvia la taula ni el DDL | **Sense modificació** |

La prova local anterior de **9/9 PASS** (vegeu el document [05](05-evidencia-execucio-php-simulat-2026-10-09.md)) correspon al blob anterior `RedsysPaymentIntentRecoveryUnitTest.php@ca9b27db5d39808513e8a7f55c208da8093abbe2` i al servei `@20264fcb555bc6161f3134b0247cef330f93403b`. La branca ara té **11 tests unitaris simulats** i el servei modificat; **NO es pot extrapolar aquell PASS al nou HEAD** sense executar de nou el runner. No s'ha executat cap test MySQL en aquesta intervenció.

## Gates de validació i integració

1. `php -l` als fitxers nous, `php sif/tests/run-uc063-offline.php` i registrar **11/11**, amb hash dels blobs actuals.
2. MySQL 8 amb taula de col·lació definida real, `SIF_ENV=test`, DSN `mysql:...;dbname=sif_test*` a localhost, **mai producció**. Executar els dos tests de col·lació i els T04/T05 de carrera amb dues connexions; adjuntar stdout/SQL sanejat.
3. Verificar que un `DS_ORDER` idèntic es reutilitza i que un de diferent segons comparació PHP obté 409, sense duplicació ni sobreescriptura.
4. Regressió dels canals CURS, PACK, GRUP, REGAL, USOC i coordinació amb PR #227 i #240 (especialment dispatch PACK), i callback/worker de PR #211/#267.
5. Resoldre o suplir amb evidència la CI fallida, revalidar `main` i no fusionar #293 fins aprovació.

**Cap merge ni desplegament.** No modificar `original/`, `codi-drive/` ni els altres serveis compartits fora de la PR acotada.

## Evidència posterior executable (09/10/2026)

S'han executat les **11 proves de `RedsysPaymentIntentRecoveryUnitTest` amb resultat 11/11 PASS**; en particular, totes dues variants de col·lisió `DS_ORDER` per caixa han passat: una en la consulta inicial i una altra en la relectura simulada després de `INSERT`. **Sintaxi PHP: 9/9 PASS**; les versions locals del servei, repositori, validador, test i altres fitxers coincideixen **byte a byte** amb els Git blob SHA de la PR.

[Llegir evidència 07: SHA, ordres, sortida exacta i límits](07-evidencia-runner-11-tests-2026-10-09.md). Aquesta prova del servei en PHP **no valida** la col·lació real MySQL ni bloquejos InnoDB; els dos tests de col·lació d'integració i T04/T05 resten **NO EXECUTATS**. L'estat «no executat» anterior d'aquesta fitxa reflecteix la situació anterior a l'evidència 07. **PR #293 continua DRAFT / NO-GO.**
