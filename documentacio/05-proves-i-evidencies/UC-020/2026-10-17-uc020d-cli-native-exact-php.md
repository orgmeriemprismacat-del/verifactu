# UC-020d / UC-020c — proves PHP CLI natives amb fonts exactes, 17/10/2026

**Objecte:** evidència reproduïble de les proves sense serveis externs fetes després de la integració candidata a PR #1052. Les fonts reals i els tests es van llegir de GitHub; les còpies d'execució temporals a `/mnt/data/uc020d_native` es van contrastar amb `git hash-object`. Aquest directori no és un checkout complet ni un entorn PrisMa i **no forma part del repositori ni del paquet**.

## Versions i prova de procedència

`php -v`: **PHP 8.4.24 (CLI)**. En el subconjunt reconstruït, executar `php -n -l` per als sis fitxers de les suites inferiors: **6/6 PASS**. `git hash-object` de cadascun va donar exactament el blob GitHub indicat, sense modificar-ne el contingut.

| Funció i prova real | Hash SHA-1 Git blob exacte | Resultat natiu |
|---|---|---|
| `web/inc/PersonalPromotionPreview.php` | `043e22889f13969b5a4af78f8789686bf892b43e` | font original |
| `web/tests/uc020d_personal_acum_preview_pure_test.php` | `15e4fd135b347b049df52b21f0d950acd08e902f` | **16/16 PASS** |
| `web/inc/CoursePromotionSequentialQuote.php` | `f6741feec6675bfd846b310fa14b742205ae68d6` | font original |
| `web/tests/uc020c_sequential_quote_offline_test.php` | `030a10e1f75d6be1e3bb9bcb72f79c6c14768f00` | **4.255/4.255 PASS** |
| `sif/src/Exception/SifException.php` | `666b776e462322f5112b52908a178e9a026cc979` | dependència SIF |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` | `ae20fe6b2472affa0a823ba5fca2032e2852843b` | font original |
| `sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php` | `a08f58d7562e3f98fe35e11a58f89d5979092831` | **47/47 PASS** |

**Total: 4.318 comprovacions PHP natives PASS** (sense duplicar els recomptes de les proves estructurals). El helper fiscal provat inclou defensa contra canvi de `TIPUS_DESC`/origen, un `paid_before=null` explícit, un `covered_before>0` sense comprovant de pagaments previs i fraccions que superen el total.

## Ordres natives, en un checkout que contingui aquests mateixos blobs

```bash
php -n -l web/inc/PersonalPromotionPreview.php
php -n -l web/tests/uc020d_personal_acum_preview_pure_test.php
php -n web/tests/uc020d_personal_acum_preview_pure_test.php
php -n -l web/inc/CoursePromotionSequentialQuote.php
php -n -l web/tests/uc020c_sequential_quote_offline_test.php
php -n web/tests/uc020c_sequential_quote_offline_test.php
php -n -l sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php
php -n -l sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php
php -n sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php
```

Les dues suites fiscals que fan `putenv` restauren els valors d'entorn de la **còpia local de prova** en `finally`. No han canviat flags de hosting. La traça nativa retorna:

```text
UC020dPersonalAcumPreview: 16 PASS (pure PHP, no HTTP/DB)
UC-020c sequential coupon pricing ACUM=1/0: 4255 PASS (pure, no DB)
UC020cStackedFiscalGuardOfflineTest: 47 PASS; no DB/SMTP/Redsys/AEAT
```

## Altres proves i situació efectiva

- **20/20 PASS V8 amb fonts GitHub exactes** al test `web/tests/uc020d_stacked_integration_release_gate_test.cjs`, amb require/fs/assert simulats. No és Node executat sobre un checkout natiu.
- Revalidació independent de **git tree recursiu, sense truncament**, del candidat #1052 a GitHub: 915/915 `sifFiles`, 124/124 `webFiles`, 663/663 `webRuntimeFiles`; 0 duplicats, després de copiar selectivament els 10 fitxers que faltaven des de main. El gate nou comprova el manifest **sencer** i rebutja paths absents i insegurs.
- `code_ready=true` en comprovacions estructurals contra tree+fonts del candidat, però `environment_verified=false` i `flags_activated=false`. Les proves no accrediten permisos SQL, locks de dues connexions, activació coherent entre hosts, SMTP/Redsys real, factures/PDF/AEAT o resultats de GitHub Actions.
- Les suites de `CourseRegistrationPriceGuard` i el POST WEB no s'han executat conjuntament en MySQL/HTTP, ni els triggers/DDL s'han aplicat. Tests MySQL de `web/tests/course_registration_promotion_mysql_test.php` i `uc020d_claim_two_connections_mysql_test.php` estan **PREPARATS / NO EXECUTATS**. Les proves d'E2E en DEV/PRE i validació fiscal externa continuen diferides segons la responsable.

**Estat:** CODI CANDIDAT EN BRANCA #1052; NO INTEGRAT A MAIN, NO PROVAT OPERATIVAMENT, NO DESPLEGAT. Cap merge, migració, FTP, canvi de flags ni enviament extern en aquestes proves. Consulta també [dossier d'implementació UC020d](../../04-casos-us/UC-020/2026-10-17-uc020d-auditoria-integracio-main-pr1052.md).
