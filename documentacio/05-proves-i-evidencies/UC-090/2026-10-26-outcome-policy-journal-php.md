# UC-090 — Execució local real de política i journal del resultat final

Data de revisió: 26/10/2026. Àmbit: PR #1295, sense merge ni desplegament.

S'han materialitzat les fonts i tests exactes obtinguts del GitHub privat a una estructura local equivalent a sif/src/Service i sif/tests/Unit; s'ha fet git hash-object sobre els quatre fitxers i s'ha contrastat amb el SHA de blob de la branca.

| Fitxer | SHA de blob verificat |
|---|---|
| sif/src/Service/LateDiscountCanonicalOutcomePolicy.php | 4924152f7b8e91332e99000da71ce7b449d82378 |
| sif/tests/Unit/LateDiscountCanonicalOutcomePolicyPureTest.php | 5af7df31db996bd83ca0bd60840a38e257289105 |
| sif/src/Service/LateDiscountCanonicalOutcomeJournal.php | bda2230a5532886c62e73f8ab0af7bf92a5bc745 |
| sif/tests/Unit/LateDiscountCanonicalOutcomeJournalFakePdoTest.php | 1b5d3bd22b20b8d19d80a8b640f2e9d3644a3dda |

## Ordres i resultats observats

```bash
php -l sif/src/Service/LateDiscountCanonicalOutcomePolicy.php
php -l sif/tests/Unit/LateDiscountCanonicalOutcomePolicyPureTest.php
php -l sif/src/Service/LateDiscountCanonicalOutcomeJournal.php
php -l sif/tests/Unit/LateDiscountCanonicalOutcomeJournalFakePdoTest.php
php sif/tests/Unit/LateDiscountCanonicalOutcomePolicyPureTest.php
php sif/tests/Unit/LateDiscountCanonicalOutcomeJournalFakePdoTest.php
```

**PHP CLI 8.4.24: 4/4 lint PASS, 27/27 PASS policy, 15/15 PASS journal amb PDO simulat, 42 PASS / 0 FAIL.** El test del journal no és MySQL real: bloquejos físics, rollback entre sessions, grants, duresa de les FK, actors HTTP, auditoria/outbox i crash/recovery bancari no acreditats.

El resultat comprova exclusivament una **evidència de moviment canònic ja confirmat** i una recuperació immutable del seu ACK. No executa retorns de diners, no crea saldo, no certifica classificació fiscal, pagador bancari o consentiment real. Els callbacks dels runners són sintètics; falten readers autenticats reals i integració en els canals. La UC-090 continua parcial / DRAFT / NO-GO.

També s'ha corregit `LateDiscountExactCreditMoneyPureTest.php` per no rebutjar l'entrada `01.25`, que el parser monetari canònic accepta i normalitza a `1.25`. Aquesta prova de saldo corregida encara no queda acreditada com executada en aquest tall.

## Addenda — Import de saldo en cèntims, execució nativa parcial

S'han materialitzat les fonts exactes `sif/src/Domain/DecimalAmount.php` (SHA `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`), `sif/src/Exception/SifException.php` (SHA `666b776e462322f5112b52908a178e9a026cc979`) i `sif/src/Service/CreditBalancePayloadBuilder.php` (SHA `ac07058015c96e723fa9e94bb5ace4d21c78b07c`). Hashos calculats amb `git hash-object` i comparats amb GitHub. Sintaxi `php -l` dels tres PHP verificada.

Harness local independent amb els mateixos casos d'import que el nou runner de saldo: **21 PASS / 0 FAIL** a PHP CLI 8.4.24. Cobreix deu imports normalitzats, inclòs el `01.25 → 1.25`, i onze entrades negatives (zero, negatius, decimals amb precisió excessiva, notació científica i tipus no vàlids).

**Límit explícit:** aquest harness només executa `CreditBalancePayloadBuilder` amb `DecimalAmount` i `SifException` originals. No s'ha executat `LateDiscountExactCreditMoneyPureTest.php` complet amb el servei `CreditBalanceService` ni les suites de regressió UC006. No confondre 21 PASS parcials amb prova del servei de saldo complet.
