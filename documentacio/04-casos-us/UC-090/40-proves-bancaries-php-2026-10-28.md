# UC-090 · Execució PHP real, font GitHub idèntica — 28/10/2026

**Repositori:** `orgmeriemprismacat-del/verifactu`, PR #1295. **Commit provat:** `cf715948260fcb0eb0592ad8a44e5a213d0b7dcf`. Validador local `PHP 8.4.24` amb `error_reporting=E_ALL`, `PDO` i `sodium`. Set runners executats individualment; un error hauria aturat l'execució.

| Runner de `sif/tests/Unit/` | PASS | FAIL |
|---|---:|---:|
| `LateDiscountOriginalQuoteDisabledFenceFakePdoTest.php` | 13 | 0 |
| `LateDiscountFamilyPayerLotReservationFakePdoTest.php` | 13 | 0 |
| `LateDiscountFamilyPayerSlicePolicyPureTest.php` | 26 | 0 |
| `LateDiscountFamilyPayerLiveSourceGuardFakePdoTest.php` | 20 | 0 |
| `LateDiscountFamilyExternalRefundAttestationPureTest.php` | 21 | 0 |
| `LateDiscountFamilyExternalRefundLockedCaseFakePdoTest.php` | 9 | 0 |
| `LateDiscountFamilyRefundImporterFakePdoTest.php` | 18 | 0 |
| **TOTAL** | **120** | **0** |

Els **set tests i les fonts principals** són els blobs exactes recuperats de GitHub, comprovats amb `git hash-object`. Hashos rellevants:
- Font del banc Ed25519 corregida: `8e57e6e7fb4a4f5ac5efb9a8a43b5d1e65d1968b`.
- Test de signatura original: `be1357e895379a17087c4cc5372cd7ef812e01cf`.
- Test nou de fila bancària bloquejada: `1fe05b5919b77547606faa7b5bb9db2e5ec5e7bd`.
- Servei d'importació real: `3215671349dd31faf1c52a64eee390eb03bcbf7d`.
- Test nou de l'importador: `0b48d567ad915ef011e45dfa6023080fd13d93fe`.
- `LateDiscountFamilyData.php`: `67a855a384b1d41385d48efa22a2d93b9f07b04e`.
- `LateDiscountFamilyPayerLiveSourceGuard.php`: `732dab7eaa02fb04c78bf555882d8e64910b3751`.
- `LateDiscountFamilyPayerLotReservationJournal.php`: `61ac68b4bec0996f8fca71c6669538d9f916a5c2`.
- `LateDiscountFamilyPayerSlicePolicy.php`: `9f7152b4de2ec1ece51ec25dba1910bd70011ca5`.
- `LateDiscountOriginalQuoteAuthority.php`: `1113080968694faa4f93c4103b2f9ea3879abc41`.

**Regressió reproduïda i corregida:** abans de corregir `LateDiscountFamilyExternalRefundAttestation::locked`, el FakePDO podia recuperar un document amb `row.CASE_ID` aliè al cas consultat sense que el servei ho refusés (el `WHERE` real ja hi havia, però el reader no verificava la fila). Després de la correcció, el test detecta la divergència i el mateix document original signat continua passant. No es modifica import, pagador ni document Ed25519.

**Abast cobert:** control de tipus/immutabilitat d'imports, signatures, origen bancari, replay de document, consulta FOR UPDATE simulada, importador en transacció, custòdia única, recorregut de consentiment refund vs credit, data de banc posterior a l'elecció, feature gates DEV i absència de moviment de diners a l'importador.

**No prova:** MySQL8/DDL, bloquejos físics concurrents, integració HMAC a l'host, `PaymentService` UC028 executant múltiples F1, `CreditBalanceService` UC029 amb exits exactes, terminals, SMTP extern i banc real. Aquests tests no certifiquen `DESENVOLUPAMENT COMPLET` global; per això la PR es manté DRAFT sense merge a main. Validacions d'entorn separades a #1403.
