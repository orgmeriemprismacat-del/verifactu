# UC-020c + UC-020d · Consolidació executable del claim ACUM=1 i dues proves WEB/PAY

**Data/tall inicial:** 17/10/2026. **Branca candidata:** `integration/uc020cd-atomic-stacked-main-20261017` · **PR:** [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097) **DRAFT / NO MERGED**. **Base real:** `main@eedccad53b4b5a67bbdd7dc786590c71ec746fcd`. No es dona per integrat un codi que només existeix a la PR. Comparar base/HEAD en cada futura fusió.

## Origen i decisions

- **#1052** `integration/uc020d-main-forwardport-20261017@7de7e62f6d0b02ea7beada32fbc407e03aaedc48`: `CourseRegistrationPriceGuard` (`ec31a7e5...`), `CourseRegistrationPromotionGuard` (`aedf98cf...`), `CoursePromotionClaimFingerprint` (`133cccc0...`), guards de curs/tarifa, email de promocions, preview trobades, suites pures i MySQL. **Propietària del claim UC020d; no s'ha substituït la PR original ni fet merge**.
- **#978** `audit/uc-020c-temporal-proof-2026-10-16@4e12c5269980f487ced77c22a27c768768c73bb9`: `CoursePromotionSequentialQuote@f6741fee...`, `CourseTemporalPromotionProof@6bd0a3ec...`, `CourseTemporalPromotionEnrollment@0c9bc9b3...`, `CourseTemporalStackedEvidence@57aa2b7f...`, `CourseTemporalStackedSnapshotEnrollment@4c668196...`, esquema WEB temporal/combinat, lectors i política SIF, guard final i proves. **Propietària de la prova temporal/consumidor fiscal**.
- **main integrat:** l'escriptor acadèmic conserva les garanties UC106/107; l'encaix `Uc019AffiliateEnrollmentPriceFreeze` és part de main, no es recupera de les branques velles. Main té altres codis fiscals internacionals; el manifest definitiu és **unió additiva de main + propietàries**, mai substitució.
- **[DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md)**: ACUM=1 aplica el codi al **net ja descomptat**; ACUM=0 el substitueix sobre la **base original** i exigeix reconfirmació si puja de preu. Regla funcionalment acordada, validació fiscal/operativa pendent. Càlcul en cèntims enters, percentatge half-up, net de Redsys estrictament positiu.

## Recorregut implementat EN BRANCA

### 1. Preview client (no és autoritat comercial)
`web/js1619773569/mostrarInscripcions.min.js` distingeix el valor `promocions.ACUM` retornat pel preview existent; per ACUM1 efectua lectura addicional `ajax/calcularPreu.php` del context d'alumne/curs/edició. El `TIPUS_DESC` automàtic 11..99 i el net preexistent 80,00 € es conserven. El càlcul al navegador mostra 72,00 € per 100→80→(10% ACUM1); modal exposa el primer i el segon net, i el POST inclou el tipus temporal i 72. `uc020RequestVersion` descarta respostes asíncrones obsoletes. **Privacitat:** l'endpoint existent ja porta `doc` al GET; aquest preview afegeix una crida quan hi ha ACUM1. No es considera resolt el risc històric de PII en query string; revalidar amb front #963/#957 abans de qualsevol publicació.

### 2. Preflight WEB abans d'IDPAG i correus
El writer de main combinat amb #1052 verifica codi/formats i rebutja UNIQUE+MEETING, saldo i fallback de browser quan pricing general és OFF. La validació autoritativa:
- Consulta `preu.IMPORT`, id i finestra; conserva prova de tarifa `SHA-256`.
- Consulta `descomptes` per TIPUS temporal, aplica elegibilitat del preu existent i conserva `temporal_net=80.00`.
- `validateStackedUnique` llegeix l'única fila `promocions`, titular, CURS/MES, `USED=0`, finestra segons rellotge SQL, `ACUM=1` i modes 0/1/2, sense acceptar imports client; `CoursePromotionSequentialQuote` calcula `net=72.00`, reduccions 20+8 i checksums de fila i càlcul.
- Compara `preuCar` i `preuDescompte` del POST contra la base/net calculats al WEB: canvi de preu requereix una nova confirmació, no reassignació silenciosa.
- Comprova esquema InnoDB i forma de snapshots, `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1`, `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=1` i **`WEB_COURSE_STACKED_PROMOTION_ENABLED=1`**, aquest últim **OFF** a la plantilla. Falta qualificar independentment `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1` en un host separat: no s'activa des de WEB.
- Abans de reservar IDPAG i SMTP s'obté una prova temporal sense lock per comparar-la més tard. Una fallada bloqueja l'alta.

### 3. ÚNICA transacció UC107
`beginTransaction()` → lock de curs, edició i `ID_PREU` → `selectedProof(..., FOR UPDATE)` i comparació del fingerprint de la regla temporal → `claimUnique` (prova de tarifa base, SELECT únic `promocions FOR UPDATE`, fingerprint íntegre + recàlcul del quote des de la fila bloquejada, `UPDATE USED=1 ... ACUM=?`) → `INSERT inscripcions` amb `TIPUS_DESC=20` i `A_PAGAR=72.00` → `CourseTemporalStackedEvidence::freeze` (`ID_INSC`, `IDPAG`, fingerprints i dos imports) → `CourseTemporalStackedSnapshotEnrollment::insertPair` (`course_enrollment_temporal_snapshot`, `course_enrollment_stacked_coupon_snapshot`) → `$uc107Attempt->complete()` → `COMMIT`.

**Cap helper fa un COMMIT propi.** Si claim, fingerprint, DDL, insert, rebut o idempotència fallen, l'excepció arriba a l'handler UC107 existent; el conjunt d'alta, USED=1 i snapshots s'ha de revertir. Les reserves d'IDPAG i correus de recuperació anteriors a la transacció tenen **recuperació pròpia UC106/107** i no es consideren esborrables per rollback SQL. No s'ha implementat mai `USED=0` automàtic en KO/baixa, per respectar l'estat de matrícula impagada persistent de UC106.

### 4. Consum PAY/SIF (SELECT + factura)
El lector `LegacyCourseSnapshotRepository` exigeix els flags preexistents SIF promocional+temporal i el nou `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1` (**OFF** a la plantilla). Llegeix els dos snapshots exclusivament per `ID_INSC` i valida `IDPAG`, `A_PAGAR`, `TIPUS_DESC`, vigència original congelada, base 100, primer net 80, net final 72, identitat del codi i els 3 fingerprints amb `TemporalCourseStackedSnapshotPolicy::fromRows`. La construcció de factura exigeix guard final de dos components i reparteix 20+8 en línies negatives separades sense duplicar en fraccions. Un error o una dada absent/duplicada **no** es converteix en una factura net-only. Hash intern ≠ signatura/autorització per cobrar.

## Límits funcionals conscients

- **ACUM=0 amb un descompte temporal previ no està implementat en el mateix `TIPUS_DESC`**: requereix cancel·lar/substituir la primera reducció i reconfirmar 80→90 en la UI i el tipus/snapshot academicofiscal. La branca continua refusant aquest emparellament en lloc d'emetre una factura 80/90 incoherent. Un codi solitari ACUM0 i ACUM1 ja conserva el camí de preu base autoritatiu de #1052.
- Tipus temporal 15 i política de prioritat/selecció necessita conciliació amb #963 i dades de catàleg. `#` històrics, collation duplicada, política `USED` després de baixa/KO, codi personal al PDF, saldo i zero-euro són dependències separades; no alterar dades ni inventar decisions.
- El JS modificat i l'endpoint `calcularPreu.php` són candidats de preview; **cap E2E real** de navegador/reconfirmació/privacitat ni prova d'enviament HTTP s'ha fet. El codi del front #963 pot haver divergit.
- AEAT/exempcions `E1`, camps fiscals, imports de fraccions i emissió estan protegits pels guards SIF existents, però **no qualificats en entorn**. Fluxos de pagament gratuït/acumulacions múltiples no ampliats.

## Fitxers i gates de publicació

Fonts d'origen #1052 i #978 preservades per SHA o integrades amb hunk identificable. Manifest de base `main` preservat sense baixes: **915 SIF / 124 WEB / 662 WEB-runtime**, sense duplicats. S'ha copiat l'estructura de tres migracions WEB de la propietària #978, **no executades** (trigger UPDATE/DELETE, drets SELECT/INSERT WEB, SELECT SIF i PK `ID_INSC` obligatoris).

**PASS executats en aquesta integració:** `web/tests/uc020cd_end_to_end_source_contract_test.cjs` **35/35 PASS** sobre blobs exactes recuperats de GitHub amb V8, `node:fs/path/assert` simulats; `web/tests/uc020d_main_forwardport_contract_test.cjs` **35/35 PASS**; `web/tests/uc020d_base_tariff_wiring_contract_test.cjs` **27/27 PASS**; `web/tests/uc020c_stacked_fiscal_route_contract_test.cjs` **24/24 PASS**; `mostrarInscripcions.min.js` **PARSE V8 PASS** de tot el blob. **Això només és cobertura de fonts i sintaxi JS.**

**Preparats, NO EXECUTATS NATIVAMENT en aquesta auditoria:** `web/tests/uc020cd_stacked_claim_mysqli_offline_test.php` (classe de producció i fake mysqli), suite pura #1052 `run-uc020d-pure.php` (**454 asserts previstos**), suites #978 de quote, escriptura de dos snapshots, PDO real simulat, política fiscal i fraccions; workflow `.github/workflows/uc020cd-stacked-offline.yml`. Sense checkout local PHP complet ni execució certificada en Actions del HEAD.

**NO EXECUTAT:** `php -l` de tot el checkout, MySQL 8 dues connexions/locks/índex/DDL, HTTP autenticat/CSRF, navegador complet, SMTP de proves i reconciliació de correus previs, Redsys sandbox/worker/KO, SIF factura fiscal/PDF/QR/AEAT, DEV/PRE/PROD i paquet real FTP. **Estat global: IMPLEMENTAT EN BRANCA · DRAFT · NO-GO. Cap merge, FTP, flags, secrets, DDL ni factures.**

## Evidència posterior i relectura de main (17/10/2026)

- **NOVA prova d'execució de la funció JS real** `web/tests/uc020cd_browser_quote_synthetic_test.cjs@31d6e728606468788ec31cffaab420ac1ad129fe`: **11/11 PASS en V8** amb DOM i aritmètica a cèntims simulats. La funció `aplicarPreuCodiPromocions` s'extreu textualment del blob de producció `mostrarInscripcions.min.js@2f8c1bd5be225e574118599c4647136548a604e2`; escenaris ACUM1 temporal 80→72 conservant `TIPUS_DESC=20`, ACUM0 reemplaçament 100→90, import fix 5→75, preu final fix 50, denegació de final90 sobre net80, ACUM malformat i absència de primer net. **Només la funció de càlcul/render és executada**: la seqüència de crides AJAX real i la navegació de formulari no són proves E2E.
- **Proves estàtiques V8 sobre fonts versionades**: 35 + 35 + 27 + 24 = **121 PASS**, no proves PHP/Node de checkout natiu. `node --check` del frontend complet no executat amb Node; el parser V8 sobre el blob complet **PASS**. Nou workflow `uc020cd-stacked-offline.yml` inclou aquest test real de JS i els altres contractes / suites pures de propietaris.
- **CI** `UC020cd atomic stacked WEB to PAY offline` run [39016974786](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39016974786): `conclusion=failure`, job `pure-atomic-stacked` ID `117351019629`, **`steps=[]`**, descàrrega de logs retorna `BlobNotFound`. Resultat classificat **NO EXECUTAT / NO VERIFICABLE** a nivell dels tests. No imputar FAIL al codi sense traces.
- **main ha avançat després de crear la branca**: `main@8b7efc6d33391703e711e8cefd4119d20bb31c16` (aquesta reconsulta), `117` commits per davant de la base inicial. La comparació de main `eedccad...`→`8b7efc6...` no mostra solapament als fitxers de writer/PriceGuard/manifest/dossier afectats per la #1097. GitHub reporta la PR oberta DRAFT i `mergeable=true`, però **NO s'ha fet merge ni rebase ni autoritzat deploy**. Tornar a revisar SHA, diff i dependències en el tall final.
- **Més precisió ACUM=0:** el càlcul d'un codi sol sobre base (100→90) està present i la UI canvia `TIPUS_DESC` a 0 quan substitueix un descompte, però encara **no existeix prova contractual completa de substitució i reconfirmació de la reducció temporal prèvia** ni UI/POST E2E amb requisit explícit d'acceptació en cas que 80→90 augmenti el preu. No anunciar ACUM0+temporal com a circuit verificat.
- Les PR #1052 i #978 han rebut comentaris de coordinació cap a #1097, sense duplicar les modificacions dels seus propietaris.

**Estat revisat: IMPLEMENTAT EN BRANCA / PROVES ESTRUCTURALS + JS SINTÈTIC PASS / PHP/MYSQL/HTTP/REDSYS/PAY/AEAT NO EXECUTAT / NO-GO / NO DESPLEGAT.**

## Tall de consolidació 17/10/2026 — TIPUS=15 i guard fiscal de rebuts

**Origen i estats fixats:** `main@e61fb18b00840cf59219fb6d20077e73304e186c` (sense cap solapament de fitxer detectat en la comparació dels 38 commits post-base de #1097); propietària #978 `TemporalCourseInvoiceSnapshotGuard.php@ae20fe6b2472affa0a823ba5fca2032e2852843b`, `Uc020cStackedFiscalGuardOfflineTest.php@a08f58d7562e3f98fe35e11a58f89d5979092831`. Són **blobs exactament incorporats a #1097**, no pas codi ja integrat a main. La #978 i la #1089 continuen essent PR obertes, no reemplaçar-les indiscriminadament.

**Defecte fiscal resolt en branca:** el guard de la #1097 tenia una versió antiga que no verificava l'import del rebut parcial, `paid_before`, la suma de cobraments amb el net ni la presència d'un contracte immutable. S'han promocionat sense reinterpretació les comprovacions del propietari #978: import positiu i no superior al net, `paid_before` present però `null` = **error**, `paid_before + amount <= A_PAGAR`, fraccions amb `contract_total` i cobertura de ledger, i defensa davant la falsificació simultània de `TIPUS_DESC` i `origin` quan hi ha components temporals o fingerprint compost. La regressió fiscal propietària es promou íntegra, inclosos els casos de relabeling i `null`. `Uc020cStackedLedgerCoverageRegressionOfflineTest.php` és un altre fitxer nou de regressió amb cinc anomalies antigament bloquejants, invocat en un procés `php -n` separat al workflow offline. **No s'infereix un resultat de prova PHP complet només perquè el workflow estigui publicat.**

**TIPUS 15 — PENDENT DE DECISIÓ de precedència:** `descomptes.TIPUS=15` és categoria comercial, no percentatge. Fins que la responsable acrediti l'ordre respecte a documentals, `CourseRegistrationPromotionGuard::validateStackedUnique` ara **rebutja només la combinació TIPUS=15 + UNIQUE** amb `COURSE_STACKED_TYPE15_PRECEDENCE_PENDING`, abans de carregar cap registre de `promocions`. Els descomptes simples i les altres ofertes temporals continuen amb les seves regles existents; no s'ha inventat prioritat ni alterat `calcularPreu.php`. Regressió incorporada a `web/tests/uc020cd_stacked_claim_mysqli_offline_test.php`: comprova excepció concreta i absència de query/cobrament del codi.

**Evidència que sí consta en aquest torn:** 23/23 comprovacions estructurals sobre fonts reconsultades de GitHub, verificació de blobs exactes #978→#1097 i ordre `claimUnique`→`insertPair`→`complete`; 6/6 comprovacions **PHP natives d'un mètode de validació aïllat**, reproduït del blob `3f63dd1a2c557a8f050d2071b1fc4150a71a26e4`, per a denegació abans de consultar el codi. El mètode aïllat no és tota la classe PHP real ni dues sessions MySQL. La suite PHP completa i GitHub Actions amb passos, MySQL, Redsys, SMTP, fiscalitat, AEAT i E2E segueixen **NO EXECUTATS** en aquest tall.

**Protecció de publicació:** tant el checkout combinat ACUM1 com el consumidor PAY/SIF continuen amb flags independents OFF; ACUM0 després d'una reducció temporal resta fail-closed si el navegador no ha reconfirmat i preservat el contracte exacte; no hi ha migracions ni deploy. Cap merge, rebase, FTP, activació, factura o enviament a AEAT efectuat.

## Reconsulta final de main, UC107 i CI — 17/10/2026

**Nou `main@351da1106a574a1b342a66ea3291dc6c49d17500`** mentre #1097 roman en branca, amb base `8b7efc6d33391703e711e8cefd4119d20bb31c16`. La comparació GitHub informa **83 commits a main després de la base, 47 fitxers a la resposta, cap coincidència literal de nom amb els 76 fitxers de #1097**; dels darrers 45 commits de main, 29 fitxers visibles i també zero coincidències. Això **no és prova d'absència de conflictes semàntics ni garantia de merge**: GitHub ha indicat **transitòriament** `mergeable=false`, però la reconsulta posterior del HEAD de la PR ha tornat a `mergeable=true` (mateix main de referència). Aquesta dada de compatibilitat GitHub **no és evidència de proves PASS ni autorització de merge**. NO forçar merge/rebase ni interpretar-la com a prova PHP FAIL.

Els darrers canvis de main reforcen la dependència **UC107**: `Uc107EnrollmentMutex.php`, `Uc107ConfirmationRecovery.php`, `Uc107ConfirmationTokenV2.php`, `Uc107RecoveryPrivateClient.php` i `Uc107RecoverySignedProtocol.php`. Tots cinc difereixen de la versió que hereta la branca #1097, però **les declaracions de mètodes visibles (públics, protegits i privats) mantenen les mateixes signatures en la comparació estàtica**. Això redueix risc d'incompatibilitat de crida però **no comprova equivalència funcional**, recuperació de correu o mutex transaccional. No copiar aquests fitxers d'UC107 a una PR UC020c: incorporar-los per conciliació amb main preservant-ne la propietat i les proves originals.

**CI sobre HEAD `920eac909d14f29e5e48919b373e31143ff40737`:** run [39046725407](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/39046725407), `UC020cd atomic stacked WEB to PAY offline`, conclusió `failure`. Job `pure-atomic-stacked` ID `117436820633`; l'endpoint de passos retorna **0 passos**. Classificació de la bateria: **NO EXECUTADA / NO VERIFICABLE**, no un test funcional FAIL observat. Cal recuperar els runners abans de comptar checks de CI.

**Retenció de gates:** sense merge, rebase, migració, flags, FTP, pagament, email real, factura, AEAT ni activació. La #1097 és implementació coherent **EN BRANCA**, però el GO continua impedit per la divergència de main, el contracte TYPE15 pendent i les proves MySQL/Redsys/PAY/SIF d'entorn encara no acreditades.


## Estat separat: implementació i verificació — tall 17/10/2026

A petició de la responsable, **no barrejar absència de verificació amb absència d'implementació**. Les proves conjuntes d'entorn es faran quan es revisin globalment els casos d'ús. L'estat de desenvolupament es determina pel codi disponible, no per un resultat d'Actions sense passos.

| Bloc funcional UC-020c i dependències directes | Estat d'implementació | Evidència / límit |
| --- | --- | --- |
| Descompte temporal WEB sense cupó: regla, matrícula i snapshot immutable | **IMPLEMENTAT EN BRANCA** | #978 i consolidació selectiva #1097; no integrat a main |
| Cupó únic ACUM=1 sobre net temporal, modes TIPUS_CALC 0/1/2 | **IMPLEMENTAT EN BRANCA** | PriceGuard, fingerprint/claim CAS, matriculació UC107 i doble snapshot en #1097 |
| Lector PAY/SIF de les dues proves, fraccions, guard i dues reduccions fiscals | **IMPLEMENTAT EN BRANCA** | #978/#1097, accés governat per flags independents que romanen OFF |
| Cupó sol sense un altre descompte (ACUM=0 o ACUM=1) | **IMPLEMENTAT EN BRANCA** | Via UC-020d d'un sol snapshot, independent de la combinació temporal |
| Cupó ACUM=0 que substitueix una reducció temporal, inclosa pujada 80→90 | **IMPLEMENTACIÓ INCOMPLETA** | Existeix càlcul/UI parcial, però manca el recorregut acadèmic/fiscal complet de substitució amb confirmació explícita; la combinació directa continua fallant tancada |
| TIPUS=15 juntament amb cupó UNIQUE i precedència documental | **PENDENT DE DECISIÓ FUNCIONAL I IMPLEMENTACIÓ DEL CAS APROVAT** | Denegació preventiva al servidor, no equival a implementació de la política definitiva |
| Integració definitiva amb main, reconciliació de PR propietàries i manifest | **PENDENT D'INTEGRACIÓ** | #1097 és DRAFT; cap dels HEAD de branca implica merge ni activació |

**Estat global de desenvolupament del perímetre acordat: PARCIAL, no 100 % implementat.** Quan es tanquin les dues files de funcionalitat incompleta i la integració final, es podrà marcar **IMPLEMENTAT**, independentment que les verificacions d'entorn continuïn pendents.

**Estat de verificació global: PENDENT DE VERIFICACIÓ FINAL CONJUNTA**, expressament diferit per la responsable per fer-lo juntament amb els altres casos d'ús. No reobrir sistemàticament cada UC només perquè encara no hi ha E2E. Resten per a aquella fase: comprovació real MySQL/InnoDB de dues connexions i concurrència del claim/rollback; matrícula WEB autenticada, reconfirmació del preu i recuperació UC107; vista i PDF de les dues reduccions; Redsys sandbox/KO/replay; SIF/PAY fraccions i factura fiscal/PDF/QR/AEAT; comprovació de grants, esquemes, flags i manifest en DEV/PRE. L'estat de cada prova continua **NO EXECUTADA / PENDENT**, excepte els tests offline concrets que ja tenen evidència pròpia, sense extrapolar-los a E2E.

**Estat de desplegament: NO DESPLEGAT / FLAGS OFF / DDL NO APLICAT.** Això és una fase separada, posterior a la implementació i a les autoritzacions corresponents; no convertir-ho en un defecte de programació ni donar cap GO implícit.
