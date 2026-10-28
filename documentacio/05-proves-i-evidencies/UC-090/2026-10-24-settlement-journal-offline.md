# UC-090 — Proves de conciliació i journal d'elecció, 24/10/2026

Entorn: PHP 8.4.24 CLI al contenidor local, sense PDO_MYSQL, cap accés al hosting i cap base de dades operativa.

| Fitxer | Blob Git verificat contra GitHub |
| --- | --- |
| sif/src/Service/LateDiscountSettlementPreview.php | c3a12ee9398a6da297fbae0880285a5fc766ed14 |
| sif/tests/Unit/LateDiscountSettlementPreviewPureTest.php | f533f6fe1764e12aa9474b50c380afcd0597f037 |
| sif/src/Service/LateDiscountChoiceJournal.php | 4c61a34738b4015c400cd7f0d8761b071219d78b |
| sif/tests/Unit/LateDiscountChoiceJournalFakePdoTest.php | d1865641dfa4f805ea739fa6173c6edbe6e0f94c |
| sif/database/migrations/2026_10_24_000090_uc090_late_discount_customer_choice.sql | 231cf62a6b49a3bffee6cf7c5c4ba7a2896c334d |

- `php sif/tests/Unit/LateDiscountSettlementPreviewPureTest.php`: **26 PASS / 0 FAIL**.
- `php sif/tests/Unit/LateDiscountChoiceJournalFakePdoTest.php`: **25 PASS / 0 FAIL**.
- `php -l`: quatre PHP nous, **PASS**.
- `git hash-object` sobre els cinc fitxers locals: coincideix amb els blobs de GitHub, **5/5 PASS**.
- DDL **NOMÉS PREPARAT**: NO EXECUTAT; constraints i indexes SQL NO PROVATS físicament.
- PDO és simulat en una suite, **no** prova locks entre connexions, rollbacks reals, errors MySQL, reintents simultanis, permisos o bitàcola d'auditoria amb MySQL.
- NO EXECUTAT: WEB/PAY/SIF HTTP, Redsys, AEAT, PDF/QR, SMTP, browser, migracions en DEV/TEST/PRE/PROD, flags/FTP o desplegament.
- Els 21 PASS anteriors de LateDiscountLineDeltaPreview i els 18 PASS anteriors de LateDiscountCustomerChoicePolicy són evidències separades, no repetides per inferència.

**Resultat de completitud UC-090:** PENDENT d'integració amb fonts econòmiques fiables, autenticar el pagador real, enllaçar classificació fiscal i executar el retorn o saldo. **NO-GO funcional i d'entorn.**
