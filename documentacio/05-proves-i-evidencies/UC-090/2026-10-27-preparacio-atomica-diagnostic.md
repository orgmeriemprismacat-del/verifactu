# UC-090 — Evidència nativa: preparació del preu i diagnòstic d'aprovació

**Execució observada el 27/10/2026 · PHP 8.4.24 · entorn local sintètic.**
No s'ha accedit a cap servidor de DEV ni a dades personals reals. Repositori: PR #1295 DRAFT, no main.

## Fonts de producció amb el mateix git hash-object que GitHub

| Fitxer | Blob SHA Git |
|---|---|
| sif/src/Service/LateDiscountPostpaymentEvidencePreparationService.php | 8f62de7e0cb513769bd0e347e10e0623072a62e7 |
| sif/src/Service/LateDiscountPostpaymentCommercialGrantApplication.php | f7ed95836158c6513acb34b9418ff81e07fb2f91 |
| sif/tests/Unit/LateDiscountPostpaymentCommercialGrantApplicationFakePdoTest.php | 350adadb03b18c27ef09b4719db7a6c7bedba053 |
| sif/src/Service/LateDiscountPostpaymentApprovalReadinessService.php | 2e0e8bde8cb6b684d13464cbd168b8a4fb5cfd99 |
| sif/public/api/late-discount/approve.php | 885a3fe179afec508e4e22aeb2c2137eae3eb398 |
| intranet/SifInternalLateDiscountApprovalClient.php | 4699b0517cac3300c30b0d3ceda9dc87a8ae803a |
| intranet/ajax/uc090-aprovar-descompte.php | 40daaa9cd89002a089ac667710f3e81f0ddf9e67 |
| intranet/uc090-aprovar-descompte.php | a6814e6fce3c4ec39916be81630a0482bf5a7973 |
| intranet/js/uc090-aprovar-descompte.js | 1af5dc83a0eb53b3be2cc4ffe4b37f44ff2d897e |
| sif/tests/Unit/LateDiscountPostpaymentEvidencePreparationContractTest.php | 232c392e82834cce8df94b6c809094ebe9b21abd |
| sif/tests/Unit/LateDiscountPostpaymentApprovalReadinessFakePdoTest.php | cf0ed01b8a3a218c24b3cb3eb945161704dd18e4 |

El journal de concessió LateDiscountPostpaymentApprovalJournal.php també s'ha modificat en branca al blob 388cb1fd1e436cfaa38a354263ad2c14a04393b4, però aquest canvi **no té una suite d'integració real executada** en el present tall. És imprescindible fer la regressió global d'aquest mètode abans d'activar-lo.

## Resultats CLI observats

Ordres executades:

~~~bash
php -l sif/src/Service/LateDiscountPostpaymentEvidencePreparationService.php
php -l sif/src/Service/LateDiscountPostpaymentApprovalReadinessService.php
php -l sif/public/api/late-discount/approve.php
php -l intranet/SifInternalLateDiscountApprovalClient.php
php -l intranet/ajax/uc090-aprovar-descompte.php
php -l intranet/uc090-aprovar-descompte.php
php -l sif/tests/Unit/LateDiscountPostpaymentEvidencePreparationContractTest.php
php -l sif/tests/Unit/LateDiscountPostpaymentApprovalReadinessFakePdoTest.php
node --check intranet/js/uc090-aprovar-descompte.js
php sif/tests/Unit/LateDiscountPostpaymentEvidencePreparationFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentEvidencePreparationContractTest.php
php sif/tests/Unit/LateDiscountPostpaymentApprovalReadinessFakePdoTest.php
php sif/tests/Unit/LateDiscountPostpaymentCommercialGrantApplicationFakePdoTest.php
~~~

Tots els lints PHP i el check JS de la llista: **PASS**.

- Preparació de 2 files amb fake PDO, byte verificat, reintents i deriva: **21 PASS / 0 FAIL**. És un runner de workspace local amb SHA 95fbb9078e3ce0e8d2d7bb8ba1ee14bb20aeff57, **encara no publicat com a fitxer de la PR**. La classe productiva i les seves dependències verificades són exactes de GitHub.
- Test de contracte temporal versionat i byte-idèntic: **14 PASS / 0 FAIL**.
- Test de diagnòstic amb classes font simulades, versionat i byte-idèntic: **21 PASS / 0 FAIL**.
- Test d'aplicació propietària de transacció amb PDO/journal simulats, versionat i byte-idèntic: **16 PASS / 0 FAIL** (commit, rollback per fallada de preu/grant, ACK incomplet, commit incert i rollback no verificable).

**Total de les execucions observades: 72 PASS / 0 FAIL**. D'aquestes, 51 són en runners versionats en aquesta PR; 21 en runner local. Els tests del coordinador simulen el journal i NO certifiquen una transacció MySQL real. No comptar un fake PDO com prova de l'atomicitat física MySQL ni un stub de política com a font real de permisos o elegibilitat.

## Pendent de verificació

MySQL8: FKs, DDL, locks amb 2 sessions, real rollback, índexs i esquemes DEV.
HTTP: autenticació HMAC, grants actuals, CSRF, sessions Intranet i codi de resposta d'errors.
Negoci: productor autoritatiu de quantia nova i revisió humana privada; casos multi-F1 i multipagador.
Fiscal/financer: UC074/005 i UC028/029/105, elecció i consentiment del pagador, outbox, banc i AEAT.

**No s'han aplicat migracions, fet FTP, activat flags, enviat correus ni mogut diners.**
