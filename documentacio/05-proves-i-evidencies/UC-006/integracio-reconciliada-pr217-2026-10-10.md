# Integració reconciliada de PR #217 — UC-006
**Data:** 2026-10-10. **Origen:** PR #217 `audit/uc-006-reconciliada-2026-10-08` (`92c232a06dbc3f8ca504b4afbc281e79dd043251`). **Objectiu:** incloure codi, esquema i documentació de l'executor econòmic de canvi de curs preservant `main` actual i l'historial.

## Reconciliació verificada
La PR d'origen divergia de `main` (215 commits per davant i 574 per darrere al tall de revisió), amb 43 rutes. Reconstrucció sense force-push:
- **31 rutes:** blob exacte d'origen; coincidència de la versió base PR amb `main`.
- **8 documents:** la base original havia estat moguda de `documentacio/` a `documentacio-pendent-validacio/`; el contingut original traslladat conserva el SHA de base i s'actualitza al contingut de PR #217 **a la carpeta nova**, sense reobrir rutes antigues.
- **3 fitxers reconciliats:** `.github/workflows/uc006-sif-checks.yml` (triggers intranet + 30 línies de lint), `sif/config/sif.php` (roles d'obertura d'incidències), `sif/tests/run-uc006-tests.php` (unió deduplicada de proves).
- **1 migració ja integrada:** `2026_10_04_000034_prepare_course_change_event_legacy.sql` era exactament igual a `main` (SHA `9c914b416c622ffd8bb2f4df125030ca21e931d6`); **no** s'ha duplicat ni canviat l'hash.
- **3 migracions noves incorporades com a fitxers**, no executades: `2026_10_08_000001` estat `ECONOMIC_PENDING`, `000002` procedència de fons i `000003` evidència de rectificació. Respecten l'ordre de `2026_10_04_000035_add_course_change_orchestration.sql` ja versionat.

## Proves i seguretat — estats separats
- **Fet:** contrast SHA de blobs i reconciliació documental / de conflictes; comprovació estructural d'ordre de migracions i de no duplicació de tests o config.
- **Fet:** verificació d'arbre GitHub del commit candidat: **62/62 rutes del workflow `php -l` existents**, sense duplicats; **29/29 fitxers de tests del runner UC-006 existents**, sense duplicats; **3/3 migracions 2026_10_08** presents una sola vegada. Això comprova existència i coherència de referències, **no executa ni compila els fitxers**.
- **No fet:** `php -l` de tot el diff en un checkout real, runner UC-006 en PHP/MySQL 8, test de migració `sif_dev → sif_test → sif_pre`, reconciliació sobre BD legacy real, Redsys refund amb font externa verificada, AEAT TEST ni regressions intercanal. GitHub Actions tenia jobs fallits sense steps i no permet atribuir el resultat al codi.
- **Dependències funcionals no tancades:** classificador/productor UC-074 (#535) i guard pre-AEAT UC-005/009 (#536) encara DRAFT, classificació del canvi/baixa, refund autoritatiu i custòdia de l'evidència; evitar que un saldo i una devolució consumeixin el mateix fons.

## Protocol obligatori abans de FTP / producció
1. Fer còpia de l'estat previ i obtenir `SHOW CREATE TABLE`/metadades reals de `course_change_event`, `course_change_fiscal_effect`, `enrollment_fund_movement` i `payment_external_receipt_claim`; assajar migracions en `sif_test` i registrar checksum i rollback/recovery.
2. Executar `php -l` dels PHP modificats i `php sif/tests/run-uc006-tests.php` amb MySQL 8, extensions `pdo_mysql` i `mbstring`, i proveir dades sintètiques. Testar retry concurrent, mateixa inscripció A→B→C, pagament parcial, factura compartida, pagaments duplicats, refund no confirmat i no tocar Moodle abans del commit.
3. Verificar `ECONOMIC_PENDING → ACADEMIC_PENDING` només després de `COMMITTED` econòmic real; provar fallades acadèmiques recuperables sense duplicar `refund`, `credit` ni pagament.
4. Validar el contracte fiscal UC-074/UC-005, titularitat per `ID_INSC`, permisos de secretaria, auditories i representació de les 94 variants reals vinculades a UC-006.
5. Confirmar que no s'apliquen migracions sobre `factures` de producció ni es modifica l'estat acadèmic real sense autorització de desplegament.

**Estat:** Reconciliació de codi per GitHub, **NO-GO de desplegament i de certificació E2E**. Fusionar a `main` (si s'aprova) **no** demostra que les migracions s'hagin aplicat ni que el sistema estigui disponible als entorns.
