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

1. **Actualització de la cobertura #1162:** aquest lot ja ha portat **els 12 fitxers de runtime** de #1162 (i els seus 15 fitxers de test) a la candidata, amb SHA byte-idèntic al HEAD propietari; la PR d'origen es manté DRAFT i cap commit d'aquesta candidata està integrat a main. Els nous tests PDO/ledger/guards encara no han estat executats nativament en el checkout integrat. No donar per provat Redsys/AEAT ni la funció de cobrament només perquè el codi existeixi.
2. **#973 / UC-020b documental segueix DRAFT/NO-GO:** la pantalla i operació provisional no són accessibles pel simple merge d'aquest PR. Rols/grants, política documental 5–8, retenció, consentiment privat, payment fence de tots els canals i proves de funcionament segueixen a [issue #1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304).
3. **GET llegat de `calcularPreu.php` temporalment admès:** el formulari mantingut ja fa POST en totes dues crides amb DNI; abans d'eliminar GET cal inventariar possibles consumidors externs, verificar rutes i errors amb HTTP real. No confondre el POST amb absència total de logs dels GET històrics.
4. **Per validar després de publicació autoritzada:** PHP 8.4/Node natiu de checkout, dues sessions WEB/SIF MySQL 8, SOAP de CJ, mutacions IDPAG/idempotència, Redsys sandbox i factura SIF/PDF/QR/AEAT. Cap d'aquestes proves d'entorn no s'ha executat en aquesta integració.

**Estat formal:** desenvolupament implementat en branca d'integració, **no implementació completa de UC-020/020a en main ni PROVAT E2E**. No merge, FTP, migracions, flags ni desplegament.

## 5. Tancament selectiu del codi SIF de #1162 (24/10/2026)

S'ha verificat a GitHub la llista **completa** de canvis de la PR propietària #1162: **12 fitxers `sif/src/**` i 15 tests `sif/tests/**`**. Tots estan a la branca d'integració, cada fitxer amb el seu **blob SHA idèntic** al de #1162. No s'ha fet merge de #1162, ni s'ha recuperat el workflow d'Actions (no disponible) o documentació històrica sobreposada a dossiers vigents.

**Runtime SIF promot selectivament:**

| Bloc | Fitxers executables (provinents de #1162, exactes) |
| --- | --- |
| Alumne PrisMa i històric | `Domain/PrismaStudentDiscountPolicy.php`, `Repository/LegacyPrismaStudentHistoryRepository.php`, `Service/LegacyPrismaStudentPriceSnapshotResolver.php` |
| Persistència i identificació | `Repository/CommercialOperationRepository.php`, `CommercialOperationLineRepository.php`, `CommercialOperationPartyRepository.php`, `OperationalEventRepository.php` |
| Validació i bloqueig | `Repository/DiscountValidationRepository.php`, `EnrollmentPaymentFlowLockRepository.php`, `Service/PaymentLinkSourceBlockGuard.php` |
| Fiscal/cobrament i assumpció escolar | `Service/RedsysCourseSifBalanceGuard.php`, `GroupSchoolPayerTakeoverGuard.php` |

El `CommercialPdoBoundary` queda en el mateix fitxer `CommercialOperationRepository.php`, i els repositoris de línies/receptors/esdeveniments el carreguen amb `require_once`. S'han preservat les signatures públiques del `CommercialOperationRepository` i els seus consumidors, sense canviar esquemes SQL ni inventar estats, imports o fluxos d'AEAT. Les escriptures i lectures que retornin `false` o `PDOException` han de fallar tancades en lloc de suggerir absència de rebut, una revocació inexistent o un saldo lliure.

**Proves a la candidata:** els **15/15 fitxers de tests propietaris** són byte-idèntics, inclosos els runners de canvis comercials, bloqueig UC-020, `SQLSTATE`, preflight de cobrament, `source-block`, assumpció escolar, saldo de curs, conservació de 4.000 casos i reconstrucció de tarifa. Nou test additiu `sif/tests/uc020_commercial_pdo_integration_contract.test.cjs` ha obtingut **23/23 PASS V8 estructural** en el HEAD de la candidata, amb fonts directes GitHub i `node:fs/path/assert` simulats.

**Distinció crítica:** els **143 PASS PHP natius** de la secció anterior corresponen només a les suites ja executades sobre historial WEB/PrismaStudentPolicy. En aquest tall els altres runners PHP/PDO de #1162 **NO s'han executat nativament** i els 23 PASS V8 **NO acrediten PHP, MySQL, Redsys, fiscal o concurrència real**. La infraestructura GitHub Actions segueix no operativa; no atribuir a checks absents un PASS ni FAIL.

**Integració documental #973:** UC-020b continua a la branca propietària amb política de TIPUS 5–8, rols/consentiment, custòdia i payment fence sense configuració aprovada. No portar els 191 fitxers de #973 en bloc. L'issue [#1304](https://github.com/orgmeriemprismacat-del/verifactu/issues/1304) conserva la llista de gates i proves d'entorn autoritzades abans de GO. El front de 020c/d ja existent a main de #1097 continua preservat.

Sense merge, FTP, DDL, flags, migracions ni desplegament.

## 6. Execució offline completa sense GitHub Actions — runner nou

`sif/tests/run-uc020-integration-offline-suite.php@c48c59d7e7d703c42e2a4e2a0c37d49e513b3f0c` és un **runner CLI únic, additiu** que executa processos PHP separats amb els 14 fitxers SIF de prova offline de #1162 i els dos runners WEB (historial AP/Jornada i preview tècnic). Només admet la seva llista allowlist de rutes internes i noms `--only`; no accepta paths arbitraris. Falta un test → FAIL, error del child → FAIL. El servei no toca bases de dades ni fa desplegaments: els tests de destí són sintètics i el runner no els converteix en proves E2E.

**Proves del runner efectivament executades en aquest tall amb PHP CLI 8.4.24:**

```sh
php -l sif/tests/run-uc020-integration-offline-suite.php
# No syntax errors detected
php sif/tests/run-uc020-integration-offline-suite.php --list
# 16 registered offline runners
php sif/tests/run-uc020-integration-offline-suite.php --only=web-history
# 1 runner PASS, 114 comprovacions
php sif/tests/run-uc020-integration-offline-suite.php --only=ap-policy
# 1 runner PASS, 29 comprovacions
```

**Procedència verificada:** `git hash-object` del fitxer PHP de runner al contenidor local = **`c48c59d7e7d703c42e2a4e2a0c37d49e513b3f0c`**, exactament el SHA blob que ha retornat GitHub després del commit. Les dues execucions `--only` també s'han fet sobre els fitxers ja comprovats byte-idèntics a la candidata.

**No sobredeclarar:** els altres **14 dels 16 runners del mode complet encara NO s'han executat** en aquest tall. No consta cap execució completa de `php sif/tests/run-uc020-integration-offline-suite.php`; no atribuir-li un PASS. En un checkout íntegre de #1306 el primer pas següent, abans de provar MySQL real, és executar aquest comando, conservar sortida/exit i corregir qualsevol regressió detectada. La limitació de GitHub Actions no equival a aprovar el codi per defecte.

Sense merge, FTP, DDL, flags ni deploy.

**Regressions addicionals del runner CLI, efectivament executades:** en una còpia local intencionadament parcial, `--only=ap-history-pdo` ha produït `exit=1` perquè el fitxer de test no existeix físicament allí; `--only=../../etc/passwd` ha produït `exit=64` (runner desconegut); `--list --only=web-history` ha produït `exit=64` (arguments incompatibles). Això confirma que el runner no accepta rutes arbitràries ni tracta tests absents com PASS. Aquestes tres execucions són proves del **runner**, no de les implementacions PDO.


## 7. Enduriment d'errors del preview i execució real del runner CLI (24/10)

**Preview PHP:** ara la candidata incorpora `web/ajax/calcularPreu.php@9c080f0fe5b6978325c619675084b36f8676c890` de #963, que elimina la dependència de `missatgeError` HTML/SMTP/log en el preview i fa HTTP 503 neutre davant `Throwable` no classificat; manté 404 i els 503 especialitzats. Les regressions de `web/tests/uc020_preview_error_http_503_offline.php@be87e94863d638724665be3fa4db46fc361a1396` cobreixen **66 casos preparats** (33 × GET/POST, no executats nativament). El test `uc020_preview_post_privacy_contract_test.cjs@3aa5bb310890d64c4b2280151d585416a65184a0` ha passat **22/22 V8 estructural**, contra codi GitHub de la PR i imports Node simulats. Els totals antics 60/17 corresponien a altres blobs.

**Runner offline:** la versió `sif/tests/run-uc020-integration-offline-suite.php@b3df2445e2b2ceb778dfbb8fa0cbdab3cc7fdcc2` corregeix el risc de deadlock causat per dos pipes bloquejants, captura `stderr` en un fitxer temporal 0600 suprimit després del procés i limita la mida del missatge final. També corregeix un `fwrite` amb tercer argument incorrecte que generava un `TypeError` quan un test fallava amb stderr.

**Proves natives efectivament executades:** codi runner local amb `git hash-object` **idèntic** al blob GitHub `b3df2445...`; `php -l` PASS, `--only=ap-policy` **29/29 PASS**, `--only=web-history` **114/114 PASS**. Fallada sintètica de procés fill `exit=7` amb 150 KB simultanis a stdout/stderr retorna **exit=1 controlat**; no es bloqueja ni aboca sortides enormes. No hi ha dades personals ni Redsys.

**Regressió reproduïble versionada:** `sif/tests/uc020_offline_runner_selftest.php@bb92c05217266a380c701fc7e5e4dea7c7eeed17` s'ha executat **7/7 PASS PHP CLI 8.4.24** i el seu `git hash-object` també coincideix amb GitHub. Crea un fixture temporal, prova èxit, stderr/stdout gran, fallada 7, absència d'un test, path rebutjat, arguments incompatibles i `--list`; elimina els fixtures. No s'ha executat la bateria principal completa de **16 runners** (14 encara pendents): l'autotest de la infraestructura **no equival** a proves dels serveis comercials.

Cap merge, DDL, FTP, canvi de flags, PRO/PRE ni desplegament.

## 8. Prova de composició amb el front propietari UC-020b #973 (24/10)

El front [#973](https://github.com/orgmeriemprismacat-del/verifactu/pull/973) tenia el mateix JS de main més la resposta `PENDING_SIF/SIF_OPERATION_STAGED`, però encara feia GET amb `doc` en ambdós previews. Aquesta divergència ha quedat resolta **dins la pròpia PR #973**: ara té `web/ajax/calcularPreu.php@9c080f0fe5b6978325c619675084b36f8676c890` byte-idèntic a la present PR #1306 i el seu JS `mostrarInscripcions.min.js@23deddfafd199161b62018614762a916256c99ff` conserva el bloc UC020b pendent però usa POST per als dos càlculs. L'endpoint i els mètodes de preview no requereixen ja una integració manual divergents.

**Proves executades al front #973:** 22/22 PASS V8 del contracte de preview sobre blobs exactes amb imports Node simulats, i 18/18 contrastos estructurals del flux pendent sense cobrament. El test PHP de `web/tests/uc020b_pending_ui_static.php` ha rebut tres comprovacions addicionals de compatibilitat (runner natiu pendent). [Dossier propietari 57](https://github.com/orgmeriemprismacat-del/verifactu/blob/audit/uc020b-sensitive-invoice-projection-20261016/documentacio/04-casos-us/UC-020b/57-reconciliacio-preview-post-ui-pendent-2026-10-24.md).

**Regla de consolidació:** els fitxers `calcularPreu.php` són idèntics; els JS de #1306 i #973 **no** ho són perquè aquest segon inclou la matrícula documental sense token. Portar el bloc `PENDING_SIF` quan #973 es pugui autoritzar, sense reemplaçar el JavaScript de #1306 amb tot l'arbre de #973 ni deixar el backend antic GET. No hi ha cap merge ni activació implícita.
