# UC-020/020a — Integració selectiva AP/Jornada/CJ sobre main actual (24/10/2026)

**Branca candidata:** `integration/uc020a-ap-main-20261024`, nascuda exactament de `main@175bb506144a2b13223f310a83e5a79e8eb4536f`. **No fusionada, no desplegada, sense migracions ni flags activats.** Es tracta d'una promoció **byte-idèntica de peces propietàries**, no d'una implementació alternativa ni d'un cherry-pick indiscriminat.

## 1. Fitxers de runtime integrats a la branca candidata

| Fitxer | Blob de codi publicat aquí | Procedència |
| --- | --- | --- |
| `web/inc/buscarAlumnePrisMa.php` | `72f2ddb5686634431c126a3218ee30dbc771d0e8` | #1156, historial AP fail-closed |
| `web/inc/buscarAlumneJornada.php` | `6720e1ca5ea1ad96d13cc1ee58ec7466ede4e6cc` | #1156, historial Jornada fail-closed |
| `sif/src/Domain/PrismaStudentDiscountPolicy.php` | `a72aceebd29f68f9892ae95603147948897c6713` | #1162, equivalència amb `GENERAT=1` i `INSC CURS` de SQL WEB |
| `sif/src/Repository/LegacyPrismaStudentHistoryRepository.php` | `7b6c74447d21c9277f27c229567c216c8764ee33` | #1162, SELECT PDO autoritatiu d'historial AP fail-closed |
| `sif/src/Service/LegacyPrismaStudentPriceSnapshotResolver.php` | `2eda2cef8e9e93d2de567f2accf1e2140abb29f1` | #1162, reconstrucció de la tarifa congelada, fallades SQL 503 i límits de `ID_PREU` |
| `web/ajax/calcularPreu.php` | `783f1ecc973e46a83a5578f93ea26fb9bf6a7066` | #963, errors tècnics HTTP 503, preview per POST i GET llegat compatible |
| `web/js1619773569/mostrarInscripcions.min.js` | `6b6a60aefa9e1c0db1365992210ebfc18b36653c` | #963, reconstruït sobre `main@62755589` i contrastat byte a byte amb `main@175bb506`; únics canvis del JavaScript: GET→POST a les **dues** crides de preu |

En la comparació prèvia amb el `main` actual, `web/inc/CourseRegistrationPriceGuard.php` era **ja idèntic** a #963 (blob `a93838b21c45f6adc4bb965477bf85d80811e935`): no s'ha sobreescrit ni duplicat. Igualment es preserven `web/ajax/enviarInscripcio.php@1268f890a1018eb9e694fc6420eb4a186c57c9d9` i la lògica dels snapshots i claims de promocions d'#1097. Les dues vies de consulta del JS són el preview general i el càlcul ACUM1. No restaurar `inscripcioDuplicada.php` ni l'upload de carnet legacy; el circuit documental especial segueix al front #973, encara NO integrat.

## 2. Tests originals incorporats en aquesta branca

- `web/tests/uc020a_history_lookup_failclosed_offline_test.php@1b92a2197e0e7c636253eb8d7f537da17d890bad` (#1156).
- `sif/tests/run-uc020a-policy-sql-parity-offline.php@08bf90566743a43db30259cd03eb529a7ef5bae6` (#1162).
- `sif/tests/run-uc020a-history-pdo-failclosed-offline.php@305d4f1fa4114cad88650a0d382f4f98a32f26a1` (#1162; simula `execute=false`, `fetchAll=false`, `PDOException`, sense DB).
- `sif/tests/run-uc020a-historical-tariff-id-bounds-offline.php@6d198f6880269ec91d3975798ad36cbe1d9c85cd` (#1162; `ID_PREU` desbordat i oferta històrica).
- `sif/tests/run-uc020a-pdo-modes-offline.php@1fa4b48fa5f82a3b8a0c157304b79826b086959d` (#1162; modes PDO i imports històrics).
- `sif/tests/uc020a_ap_history_price_integration_contract.test.cjs@8e44704b0dbd31dc2813c8014d0a9e2fcdc2666d` (nou contracte de no-regressió de la candidata).
- `web/tests/uc020_preview_error_http_503_offline.php@967f0f6b412baef51d1d1fa56689be9f9f8e6b78` (#963, dues vies × 30 escenaris sintètics preparats).
- `web/tests/uc020_preview_post_privacy_contract_test.cjs@39fd022174990b5d835f27429d176240547c83fd` (#963).
- `web/tests/uc020_ap_fallback_wiring_test.cjs@e5a7caa51bee4da847edf62f3e5fc6a4a0d4e67c`, **ja idèntic a main**, no duplicat.

### Execució verificada en aquesta consolidació

En un entorn PHP CLI 8.4.24 aïllat, s'han reexecutat els dos runners de política i historial sobre fitxers de producció **amb `git hash-object` verificat**, byte-idèntics als blobs integrats en la candidata:

```sh
php -n web/tests/uc020a_history_lookup_failclosed_offline_test.php
# 114 PASS (0 FAIL)
php sif/tests/run-uc020a-policy-sql-parity-offline.php
# 29 PASS (0 FAIL)
```

**143 assercions PHP natives PASS**, `php -l` de les dues classes WEB, la classe SIF i els dos runners: **5/5 PASS**. Amb els fonts de la branca GitHub i V8 amb mòduls Node simulats (no Node natiu del checkout) s'han executat:

- `uc020_ap_fallback_wiring_test.cjs`: **20/20 PASS** (fallback AP, preflight POST, recuperació, guards).
- `uc020_preview_post_privacy_contract_test.cjs`: **17/17 PASS** (POST dels dos camins, no-cache, compatibilitat, ACUM1).

**17/17 PASS V8 estructurals addicionals** del lector AP SIF i de la tarifa històrica, sobre set fitxers exactes amb imports Node simulats. **NO EXECUTAT en aquesta passada:** els tres runners PHP PDO nous aportats des de #1162, ni el runner PHP complet de `calcularPreu.php` (60 escenaris preparats), sintaxi PHP del preview al checkout físic, HTTP/navegador, MySQL, SOAP real, PDO d'altres serveis de #1162, Redsys, WEB→PAY→SIF, PDF/QR/AEAT, dades productives. No convertir cap test estàtic en validació funcional.

## 3. Recorregut i recuperació

`JS formulari` → `POST calcularPreu.php` → `descomptes` actius → `Carnet Jove` (denegació explícita o 503 tècnic) → `Alumne PrisMa/Jornada` (consulta WEB amb errors SQL 503) → tarifa seleccionada → `enviarInscripcio.php` validat per `CourseRegistrationPriceGuard`, amb mutex UC107 i claim de promoció posteriors. `SIF.PrismaStudentDiscountPolicy` aplica `GENERAT=1` exacte, historial pagat/regal i exclusió D/M amb nul no elegible. Una factura només emesa i no pagada no concedeix automàticament AP.

Els fallbacks comercials legítims només s'apliquen després d'una **denegació comprovada**, mai a un error SOAP, PDO o MySQLi. Canvi de tipus/import obliga reconfirmació. Promocions `ACUM=1` en el net i `ACUM=0` de substitució ja existents a main no es reobren.

## 4. Límits de la integració i tasques pendents

1. **#1162 no està del tot integrada per aquest lot:** aquesta candidata aporta **la política AP, el repositori històric AP i el reconstruïdor de tarifa**, però altres repositoris compartits i serveis de checkout/ledger/bloqueig de pagaments de #1162 continuen en la PR propietària. No importar la resta en bloc ni atribuir proves PHP natives als tres runners PDO que només s'han incorporat al checkout.
2. **#973 / UC-020b documental segueix DRAFT/NO-GO:** la pantalla i operació provisional no són accessibles pel simple merge d'aquest PR. Rols/grants, política documental 5–8, retenció, consentiment privat, payment fence de tots els canals i proves de funcionament segueixen a [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).
3. **GET llegat de `calcularPreu.php` temporalment admès:** el formulari mantingut ja fa POST en totes dues crides amb DNI; abans d'eliminar GET cal inventariar possibles consumidors externs, verificar rutes i errors amb HTTP real. No confondre el POST amb absència total de logs dels GET històrics.
4. **Per validar després de publicació autoritzada:** PHP 8.4/Node natiu de checkout, dues sessions WEB/SIF MySQL 8, SOAP de CJ, mutacions IDPAG/idempotència, Redsys sandbox i factura SIF/PDF/QR/AEAT. Cap d'aquestes proves d'entorn no s'ha executat en aquesta integració.

**Estat formal:** desenvolupament implementat en branca d'integració, **no implementació completa de UC-020/020a en main ni PROVAT E2E**. No merge, FTP, migracions, flags ni desplegament.
