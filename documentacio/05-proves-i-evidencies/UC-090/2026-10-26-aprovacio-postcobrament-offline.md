# Evidència UC-090 · Expedient postcobrament (26/10/2026)

## Ordres realment executades

En PHP 8.4.24 CLI local, sense base de dades:

```sh
php -l sif/src/Service/LateDiscountPostpaymentApprovalJournal.php
php -l sif/tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentApprovalJournalFakePdoTest.php
```

- `php -l`: **2 PASS**, cap error de sintaxi.
- Runner amb PDO simulat: **50 PASS / 0 FAIL**.
- Contrastos coberts: transacció obligatòria, dades de `CHARGE/CONFIRMED`, font/sol·licitud/ID_INSC/UUID_PAYMENT/IDPAG, permís comercial/eligibilitat/acumulació/retroactivitat, data posterior, cèntims exactes, hashes, evidència privada, idempotència, reintents discrepants i cobrament sense IDPAG.

## Blobs locals de procedència (revalidar SHA després d'escriure a GitHub)

- `LateDiscountPostpaymentApprovalJournal.php`: `cd6f5ea3b5f1905f1f5b3c58d3031b827c82ef5a`.
- `LateDiscountPostpaymentApprovalJournalFakePdoTest.php`: `20f3deda607614663470fdd0673289f65b041917`.
- `2026_10_26_000090_uc090_postpay_commercial_approval.sql`: `13784c55b84fd253f7977b951f35c06fcf88a761`.

## No acreditat

Els PDO de prova són classes simulades que representen contractes, **no** el motor InnoDB. No s'han executat MySQL8, scripts de migració, concurrència real, HTTP, permisos, banca, enviaments AEAT, fonts WEB, E2E ni cap prova al hosting. Aquesta peça és de persistència comercial **preparatòria**, no una resolució econòmica ni una UC-090 completada.


## Addenda 26/10 — lector del snapshot congelat

- `LateDiscountPostpaymentApprovalEvidenceReader.php`: blob Git `35f903c8916b3ed87db60f25c4a710401c25358e`.
- `LateDiscountPostpaymentApprovalEvidenceReaderFakePdoTest.php`: blob Git `67a850ed957a990ef852b0bc374953d63553fccb`.
- PHP 8.4.24: test amb PDO simulat del lector **44 PASS / 0 FAIL**; els dos lints **PASS**.
- Cobertura negativa: hashes de snapshot/prova, canvi de regla/import/data, IDPAG o ID_INSC incongruent, cobrament no confirmat, absència de transacció i font manipulada.
- **Total d'aquesta continuació:** 50 + 44 = **94 PASS / 0 FAIL**, **4 lints PASS** sobre dos serveis i dos tests. Blobs GitHub exactament iguals als bytes locals executats. No s'han executat MySQL ni E2E.


## Addenda 26/10 — pont de cobrament compartit + concessió tardana

- `LateDiscountPostpaymentGroupEvidenceService.php`: SHA Git `997698ddee25e379a611da4d0cec490333672f29`.
- `LateDiscountPostpaymentGroupBindingPureTest.php`: SHA Git `d938aa395845c48d841895a5f66518fa66a636b1`.
- PHP 8.4.24 CLI, `php -l` dels dos fitxers **PASS**; test pur `LateDiscountPostpaymentGroupBindingPureTest.php`: **40 PASS / 0 FAIL**.
- Regressions: rebuig de grup o matrícula equivocats, pagament aliè, concessions prepagament, reemborsament/saldo preautoritzats, hash incorrecte, pagador fals, import no exacte, estats incompatibles.

**Total del lot executat en aquesta conversa:** journal 50 + lector 44 + pont pur 40 = **134 PASS / 0 FAIL**, **6 lints PHP PASS**; sis PHP verificats a GitHub per blob exacte. **MySQL8, transaccions reals multibase de dades, permisos i E2E: NO EXECUTATS**.
