# UC-002 — Regressió bloquejant: identitat de rebut extern a PR #215

> **Port de proves 2026-10-11:** els SHAs i les descripcions de #215/#386 són antecedents històrics, no l'estat executable actual. Per a la reconciliació vigent vegeu [PR #543](https://github.com/orgmeriemprismacat-del/verifactu/pull/543) (DRAFT/NO-GO). Els tests MySQL d'aquest document no estan executats al nou HEAD.


**Contrast 2026-10-09.** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` contra `audit/uc-002-closeout-2026-10-07@bbe8538b42bbb53403a32bb23639fc9083011873`. **No hi ha evidència de desplegament.**

## Troballa comprovada al codi

La funció `PaymentRepository::externalReceipt()` del main (blob `e0537b776529fb21803e8bf8ad731c981f6791f2`, línies 230-267) segueix la prioritat de valors següent:

1. `ds_order` → `DS_ORDER|...`.
2. `provider_ref` → `PROVIDER_REF|...`.
3. `reference` → clau **canònica** `BANK_REFERENCE|...`, amb cerca també per l'àlies històric `BANK_REF|...`.

A la PR #215 (blob `1b15ddf7126cd317745729529426ff4cbf04efcb`, línies 279-301), `externalReceipts()` contempla `ds_order` i `reference`, però **omet `provider_ref`** i assigna `BANK_REF|...` a la referència bancària nova, sense cobrir la clau canònica `BANK_REFERENCE|...`. La cerca SQL de `findByExternalReceipt()` línies 51-129 tampoc usa els àlies antics ni la columna `PROVIDER_REF`.

**Impacte deduïble i reproduïble:** un cobrament parcial de 60 EUR amb identificador `provider_ref`, repetit amb una clau d'idempotència de petició nova, no trobaria el moviment existent per rebut extern a la implementació candidata; l'import pendent encara permetria un segon cobrament de 60 EUR. Aquesta situació s'ha de prevenir amb unicitat/reutilització, no només amb el saldo final.

## Prova de regressió incorporada al directori de tests

`sif/tests/Integration/Uc002ExternalReceiptIdentityContractTest.php`

- `testProviderReferenceAloneReusesTheExistingPartialCharge`: factura de 120 EUR, primer pagament de 60 EUR amb `provider_ref`, segona petició amb el mateix identificador extern i una clau d'idempotència diferent. Comprova **un sol moviment de pagament i una sola assignació**, `REUSED` semàntic, saldo `PARTIAL` i clau `PROVIDER_REF|...`.
- `testBankReceiptUsesCanonicalKeyAndRecognizesHistoricalAlias`: comprova que una nova referència s'enregistra com a `BANK_REFERENCE|...`; simula sobre BD TEST una fila històrica `BANK_REF|...` i comprova que un reintent és reutilitzat, sense crear cap segon moviment.

El test és integració MySQL i queda descobert pel runner existent `sif/tests/run-tests.php`. `TestDatabase::fresh()` **només permet** `SIF_ENV=test`, DSN MySQL a `localhost` i base `sif_test*`. No s'alteren `original/`, `codi-drive/`, ni els fitxers del servei ni els del repositori.

**Evidència que falta:** les proves MySQL no s'han executat en aquest torn perquè no hi ha una BD de prova SIF local connectada. Fitxer desenvolupat/revisat estàticament; estat de suite i CI **PENDENT**, no certificat com PASS. La prova és deliberadament específica, i no exclou altres identificadors/reintents que requereixin regressions.

## Regles per corregir #215

- Preservar `PROVIDER_REF|...` quan un cobrament es pugui identificar únicament per `provider_ref`.
- Preservar `BANK_REFERENCE|...` com a clau canònica i cercar també `BANK_REF|...` com a àlies antic, sense crear claims contradictòries.
- Si es registren diversos identificadors en un mateix moviment (`ds_order`, `provider_ref`, `reference`), no associar-los a pagaments diferents ni ometre la comprovació d'identitat econòmica, tipus, import i assignacions.
- Provar MySQL concurrent, reintents amb referències mixtes, conflictes entre identificadors, compatibilitat de les dades ja existents i resultats de `PaymentService`.
- **No fusionar el conjunt #215** mentre aquesta regressió i les proves de compatibilitat del servei compartit siguin pendents.

Per la matriu de consumidors, vegeu [`06-matriu-consumidors-api-i-regressions`](06-matriu-consumidors-api-i-regressions-2026-10-09.md).

## Segona troballa: reclamar àlies abans de validar la coincidència econòmica

A la branca original de #215, `PaymentRepository::findByExternalReceipt()` cridava `claimExternalReceipts()` abans que `PaymentService::assertSameEconomicReceipt()` comprovés import, tipus de moviment i assignacions. Quan `registerPaymentInTransaction()` participa en una transacció externa que captura el conflicte i continua, és possible conservar un àlies nou associat a un pagament econòmicament diferent. No s'ha provat cap incidència real de producció.

A la [PR correctiva apilada #386](https://github.com/orgmeriemprismacat-del/verifactu/pull/386) he deixat `findByExternalReceipt()` només de lectura, he traslladat la reivindicació d'àlies després de `assertSameEconomicReceipt()` i he envoltat el conjunt amb `SAVEPOINT`. Inclou el test `Uc002VerifiedReceiptAliasAtomicityTest`: genera un reintent econòmicament inconsistent, captura el conflicte a la transacció externa, en fa `COMMIT` i comprova que no apareix cap claim nou. També inclou `PaymentReceiptIdentityTest` pur. **Les proves MySQL i les de concurrència continuen pendents, i #386 resta en esborrany.**

## Verificació sintàctica local dels tests

S'ha verificat amb PHP CLI 8.4.24 `php -l` sobre el test MySQL exacte d'aquesta PR (blob `020d5bd7f16bd50a224ba755ac8d30e353934926`, SHA `git hash-object` coincident): **sense errors de sintaxi**. Igualment s'han validat sintàcticament els dos nous tests de #386 (blobs `83d134d12a9529b27f2b30db945fa8a73e42124d` i `cf7230da5da02c04462764b3a09cfa111e9af463`). Això **no equival** a una execució de test ni a una certificació de l'arxiu `PaymentRepository.php` modificat o de les proves de CI.
