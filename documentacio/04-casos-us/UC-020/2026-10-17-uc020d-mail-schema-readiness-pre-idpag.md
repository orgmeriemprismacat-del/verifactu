# UC-020d — coherència del codi MEETING i preflight del snapshot abans de l'alta

**Data:** 17/10/2026  
**Repositori:** `orgmeriemprismacat-del/verifactu`  
**Main auditat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`  
**Propietat dels canvis:** #1052 (`integration/uc020d-main-forwardport-20261017`), **DRAFT, no fusionada**.  
**Estat:** CÀLCUL I PREFLIGHT IMPLEMENTATS EN BRANCA / PHP PUR PROVAT ACOTADAMENT / MySQL, HTTP, SMTP, PAY/SIF i desplegament **NO EXECUTATS**. Cap DDL, dades, flags, FTP ni merge.

## 1. Riscos reproduïbles corregits sense política nova

### MEETING — edició/curs representables en preview i correu

L'antic `CourseRegistrationPromotionGuard::fromMeeting()` exigia que `CURS_DESCOMPTE` coincidís amb el curs i l'edició del POST, però no exigia que els dos identificadors tinguessin el format canònic que **ja** prescrivien `MeetingPromotionPreview::fromRow` i `CoursePromotionMailDescription::meeting`: `[A-Za-z0-9_-]` entre 1 i 25 caràcters. Un registre `CURS|20|10#` podia obtenir un pressupost vàlid amb edició coincident, i la plantilla de correu el rebutjava **després** d'haver reservat IDPAG i d'alguns enviaments SMTP obligatoris. Això podia deixar `UC107` en recuperació/revisió, encara que fos un error de representació detectable abans.

El nou mètode pur `CourseRegistrationPromotionGuard::assertMeetingCanonicalScope(rawScope,expectedCourse,expectedEdition)` comprova longitud, caràcters, tres camps, coincidència literal i percentatge 1–100 sense coerció. `fromMeeting` l'executa durant la validació autoritativa del preu, **abans de qualsevol efecte d'UC107**. No altera percentatge, caducitat ni política de reutilització; els codis amb `#` històrics continuen **PENDENTS DE DECISIÓ**, no se n'ha ampliat el format per inferència.

### Snapshot — migració incompleta detectada sense escriure

El guard ja exigia InnoDB per `inscripcions/promocions/trobades/preu/course_enrollment_pricing_snapshot`, però una taula InnoDB amb columnes d'snapshot incompletes superava la comprovació de motor. `INSERT INTO course_enrollment_pricing_snapshot` podia fallar tard, després del correu de recuperació previ a la transacció. No és correcte considerar això un error comercial del codi.

`assertSnapshotInsertReadiness(mysqli)` executa només un `SELECT` de **0 files** (`LIMIT 0`) amb les deu columnes que exigeix l'insert real: `ID_INSC, IDPAG, BASE_AMOUNT, DISCOUNT_AMOUNT, NET_AMOUNT, DISCOUNT_KIND, DISCOUNT_CODE, DISCOUNT_MODE, DISCOUNT_PCT, PROMOTION_REF_ID`. MySQL valida noms i existència a `prepare/execute`, sense retornar DNI, codi, imports o ID. S'invoca des de `CourseRegistrationPriceGuard::validate` després d'autoritzar el pressupost i abans de `IDPAG`, SMTP i `INSERT`. Errors en els dos estils de `mysqli` (false o excepció), i errors de tancament, es normalitzen al codi neutre `COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY`. L'escriptor WEB retorna **HTTP 503**, allibera el scope UC107 i no intenta una escriptura alternativa.

**Límit explícit:** aquest `SELECT LIMIT 0` no prova els motors reals, la clau primària, integritat dels `CHECK`, permisos d'INSERT, semàntica fiscal ni la concurrència de dues sessions. Tampoc substitueix el snapshot immutable, el `FOR SHARE/FOR UPDATE` dins la transacció ni el preflight de l'entorn. Una modificació d'esquema posterior a la validació encara pot fallar: `ROLLBACK`, journal i revisió continuen obligatoris.

## 2. Procedència i classificació del lot

| Fitxer canònic | Estat i origen | Funció concreta |
| --- | --- | --- |
| `web/inc/CourseRegistrationPromotionGuard.php` | ADAPTAT en #1052; el main previ és canònic i no es substitueix per codi-drive | `assertMeetingCanonicalScope`, preflight SELECT-only, reivindicació UNIQUE i locks existents conservats |
| `web/inc/CourseRegistrationPriceGuard.php` | ADAPTAT en #1052; conserva AP/CJ de main | Crida de preflight abans d'IDPAG i SMTP, sense canviar preu/percentatge |
| `web/ajax/enviarInscripcio.php` | ADAPTAT en #1052; conserva UC106/107 i writer de main | Classifica error de l'esquema com a 503 operatiu i desbloqueja |
| `web/inc/MeetingPromotionPreview.php`, `web/inc/CoursePromotionMailDescription.php` | JA PRESENTS EN BRANCA; REUTILITZATS sense nova implementació | Contractes de format preexistent, només comparats |
| `web/tests/uc020d_meeting_canonical_scope_pure_test.php` | NOU en #1052 | Format MEETING / compatibilitat amb correu, 30 asserts |
| `web/tests/uc020d_snapshot_readiness_pure_test.php` | NOU en #1052 | SQL zero-row, false/excepció/cleanup, 29 asserts |
| `web/tests/course_registration_promotion_mysql_test.php` | ADAPTAT en #1052 | Tres regressions amb BD descartable, **NO EXECUTADES** |
| `web/tests/run-uc020d-pure.php`, `.github/workflows/uc020d-forwardport-pure.yml` | ADAPTATS en #1052 | Runner **438 assertions PREPARADES**, lint i dues proves noves |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | JA INTEGRAT A MAIN, no modificat | Lector del snapshot quan s'autoritzi el flag PAY/SIF |
| `original/`, `codi-drive/` | REFERÈNCIA HISTÒRICA, no modificada | No es restaura el writer anterior ni les vies fiscals retirades |

## 3. Comprovacions efectivament executades i límits

**PHP CLI 8.4.24 amb `-n`, sense MySQL ni SMTP:**

- `uc020d_meeting_canonical_scope_pure_test.php@f5a2285dc374d6c8cb85fd7e03042c24a6a9d5be`: **30/30 PASS**. Les edicions/cursos insegurs es rebutgen i les sis variants vàlides són compatibles amb la descripció de correu. El fitxer de test executat té el mateix SHA Git que a GitHub; el mètode del guard es va reproduir **aïllat**, no tot el writer.
- `uc020d_snapshot_readiness_pure_test.php@9f6a7606655a7011cefb2ea1ce664537a7977963`: **29/29 PASS**. `mysqli` de només metadades simulat; prova preparació, execució, excepcions, neteja, exactament deu columnes i absència de DML. Mateix SHA Git de test i cos del mètode reproduït aïlladament.
- `php -n -l` dels dos tests i de la classe mínima amb els mètodes del guard: **PASS**.
- Revisió estàtica dels blobs GitHub del guard, PriceGuard i writer: crides i ordre de prevalidació, 503 i dos tests versionats **PASS de contingut**, **no** proves PHP globals.

**NO EXECUTAT:** la suite PHP completa de **438 assertions esperades**, `php -l` del guard/writer íntegres al checkout autenticat, les tres fixtures MySQL noves ni les proves MySQL8 existents de doble connexió, lectura en WEB-DEV/PRE, HTTP, SMTP, Redsys, PAY/SIF, AEAT, PDF, release o hosting. Les proves de BD destructives només es podran executar en el schema descartable autoritzat `sif_legacy_test_priceguard*` amb doble opt-in; aquesta auditoria no les executa.

## 4. Dependències encara obertes i prioritat

Continuen **PENDENTS DE DECISIÓ COMERCIAL** els codis històrics amb `#`/duplicats i la reutilització després de baixa; l'alta impagada persistent de DEC-UC106 **no** permet `USED=0` automàtic en Redsys KO. Les promocions net 0 o sense estalvi real es bloquegen abans d'efectes fins que es defineixi el circuit gratuït. **PENDENT VALIDACIÓ FISCAL:** exposició del codi personal al PDF i tractament fiscal de variants. Resten per acreditar el preflight efectiu d'InnoDB, índexs, PK, dades, locks de dues sessions, SMTP previ al commit, lectur fiscal i E2E.

**NO-GO de fusió o activació derivat d'aquest dossier.** El codi nou existeix només a #1052 fins a merge autoritzat. Cap flag, migració, desplegament, FTP, escriptura fiscal o BD real s'ha executat.


## 5. Preparació del preflight SQL de qualificació (sense executar-lo)

Per no confondre el `SELECT LIMIT 0` de runtime amb la comprovació completa del model, s'ha afegit `web/database/preflight/2026_10_17_uc020d_snapshot_schema_readonly.sql@0d176f86ae1f20e2a0df240c5c24d589ae178c43`. Conté **cinc SELECT a `information_schema`**: existència/motor InnoDB, noms i tipus de les 10 columnes, recompte agregat, índexs/PRIMARY KEY `ID_INSC`, i constrenyiments `CHECK`. Cap consulta llegeix files de matrícula, DNI, codis o quantitats reals. **NO EXECUTAT sobre cap BD**; tampoc valida privilegis reals de lectura ni d'escriptura.

`web/tests/uc020d_snapshot_schema_readonly_contract_test.cjs@36e7118b633e51c8991edac297ff310e2dba84ee`: **10/10 PASS estructurals amb Node 22.16.0** sobre exactament els blobs de SQL/JS publicats a GitHub, `node --check` PASS, cap connexió. El workflow offline invoca aquesta prova i es dispara també si canvia l'SQL. Aquestes deu proves **no** formen part de les 438 assertions PHP del runner; resultats separats i sense atribuir-los a CI.

**Configuració a verificar amb autorització posterior:** usuari WEB amb privilegi de `SELECT` necessari per al preflight de zero files; motor InnoDB; 10 columnes amb tipus correctes; PK i `CHECK`; índexs de codi, aïllament de la transacció, dues connexions i recuperació d'errors amb SMTP sink. No se n'ha aplicat cap canvi de permisos, DDL ni flag.
