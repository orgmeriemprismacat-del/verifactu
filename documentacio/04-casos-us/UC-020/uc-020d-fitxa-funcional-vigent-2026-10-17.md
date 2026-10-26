# UC-020d · Fitxa funcional vigent — aplicar codi promocional a una matrícula CURS

**Revalidació específica:** 17/10/2026 · `main@2257d198e81bf408697a80a2d7fa8530ca269153`, després del merge [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), `951ab95ad370c952e0da47983b0f9afeaa68876b`.  
**Estat separat:** codi central **IMPLEMENTAT i INTEGRAT A MAIN**; contracte documental actualitzat en una **PR independent pendent d'integració**; proves WEB/SIF natives i verificació final d'entorn **PENDENTS**; DDL/flags/desplegament **NO EXECUTATS**.  
**UML específic:** [UC-020d · UML postmerge, 13 vistes](uc-020d-uml-integrat-main-2026-10-17.md); [matriu de revalidació i acceptació documental 18/10](uc-020d-revisio-cobertura-uml-2026-10-18.md).  
**Decisió funcional aprovada:** [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md).  
**Font fiscal/UC-020c relacionada:** [fitxa UC-020c vigent](uc-020c-fitxa-funcional-vigent-2026-10-17.md), [dossier d'integració #1097](2026-10-17-uc020cd-integracio-atomica-main-pr1097.md).

> **SUPERADA PER A UC-020d:** la caracterització del servei de consum del cupó com a «pendent» i la proposta d'esperar el callback de Redsys per marcar `CONSUMED` a [l'UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-020d-aplicar-codi-promocional.md). El circuit integrat no muta `commercial_entitlement`: el cupó `promocions` d'ús únic passa a `USED=1` dins la transacció acadèmica WEB abans de cobrar i queda associat a una matrícula durable. **No existeix desconsum automàtic per Redsys KO**; modificar-ho necessita una altra decisió, no una interpretació del diagrama antic. La [fitxa històrica UC-020d](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md) es conserva íntegra; el seu model genèric de comandes SIF no representa el writer real de CURS.

## 1. Objectiu, frontera i actors

El comprador aplica a una matrícula de curs un codi `promocions` **UNIQUE** o, en la variant diferenciada de `trobades`, un codi **MEETING** reutilitzable. WEB, no el navegador ni el SIF, decideix si existeix, és vigent, està disponible, correspon al document i al curs/edició i determina el preu final. L'operació **no crea una factura ni certifica un cobrament**. PAY/SIF només consumeix el snapshot comercial WEB immutable quan un procés de pagament qualificat ho permet.

Actors/consumidors: comprador, navegador `mostrarInscripcions.min.js`, `web/ajax/obtenirDadesPromo.php` (previsualització personal privada), `web/ajax/obtenirCodisPromo.php` (MEETING), `web/ajax/calcularPreu.php`, `web/ajax/enviarInscripcio.php`, mutex/rebut UC-107 i recuperació UC-106, PAY/SIF i serveis de factura de CURS. Secretaria és el canal de resolució d'incidències, **no un bypass** de la regla d'elegibilitat. Els codis regal/prepagats, USOC amb descompte documental, saldo, PACK i GRUP no són el mateix dret.

## 2. Entrades, fonts d'autoritat i compatibilitat

La pantalla envia document, curs, hores, edició, `tipusDescompte`, `preuCar`, `preuDescompte` confirmats i `promocioAplicada` o `promocioATrobadaplicada`. **Mai** es confia en un percentatge, import, expiració, titular o bandera `USED/ACUM` aportat pel client. Els dos codis no es poden combinar en un POST. El codi visible admès al checkout canònic respon a `[A-Za-z0-9_-]{1,25}`; els codis legacy amb `#`, alias de collation o duplicats exigeixen inventari/conciliació, **no** un acceptament automàtic.

Fonts WEB: `preu.ID/IMPORT/DATAI/DATAF`, `curs.ID_CURS/ID_PREU/HORES/ESTAT`, `descomptes` per temporals `TIPUS 11..99` i `promocions.ID/CODI_DESCOMPTE/DNI/MES/CURS/PERCENTATGE/USED/DATAI/DATAF/TIPUS_CALC/PREU/PREU_FIX/ACUM`. La vigència de `promocions` usa `CURRENT_TIMESTAMP` MySQL en la mateixa sessió que els camps `TIMESTAMP`; no es reinterpreta com a hora civil PHP. El checkout privat no ha d'exposar el DNI del titular per conèixer el codi.

La font `original/web/ajax/enviarInscripcio.php` (`2c730d9193ff36b698d341e329a8f77273e3f089`) i `codi-drive/web-actual/ajax/enviarInscripcio.php` (`8bbb14c764ca4e576ef5da61812e7a3775a5c970`) encara mostren l'antic `UPDATE promocions SET USED=1 WHERE CODI_DESCOMPTE=?` sense CAS/fingerprint/transacció de snapshot. **Substituït deliberadament** pel writer main; no recuperar-lo. El selector `TIPUS=15` del `calcularPreu.php` original (`8f532306a16cbaa97684c0286ba89afbfb0f9ab3`) i codi-drive (`fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653`) exclou les cinc caselles documentals `checkUSOC/checkDiscapacitat/checkFamNum/checkFamMono/checkVictViolencia`, però no `checkCarnet`; la versió WEB conserva aquesta prioritat.

## 3. Contracte econòmic

| Escenari | Font/base efectiva | Net final | Prova WEB escrita |
| --- | --- | ---: | --- |
| UNIQUE sol, `ACUM=0` o `1` | Tarifa original de 100 €, 10% | 90 € | `course_enrollment_pricing_snapshot` |
| Temporal 20% + UNIQUE 10%, `ACUM=1` | 100 € → primer net 80 € → cupó sobre 80 € | 72 € | Parella `course_enrollment_temporal_snapshot` + `course_enrollment_stacked_coupon_snapshot` |
| Temporal 20% + UNIQUE 10%, `ACUM=0` | Cupó sobre tarifa 100 €; temporal **substituït** | 90 € | **Només** `course_enrollment_pricing_snapshot`; `TIPUS_DESC=0` |
| MEETING reutilitzable | Validació del registre i abast `trobades`; no es consumeix `promocions.USED` | Calculat a WEB | `course_enrollment_pricing_snapshot`, `DISCOUNT_KIND=MEETING` |

`TIPUS_CALC=0` resta percentatge; `=1` resta import absolut; `=2` fixa el preu final. Imports en cèntims enters, arrodoniment percentual half-up sobre la **base corresponent**, sense pujada silenciosa sobre el primer net. Si `ACUM=0` substitueix una oferta de 80 € per 90 €, la pantalla adverteix explícitament l'augment i necessita reconfirmació. El flux Redsys actual no qualifica un cupó que deixa **net 0**: `COURSE_PROMOTION_ZERO_NET_FLOW_UNQUALIFIED` el rebutja abans del consum.

## 4. Recorregut real: pantalla, servidor, transacció i resposta

1. **Previsualització (no vinculant).** El JS consulta `obtenirDadesPromo.php` mitjançant POST sense revelar `DNI`, `obtenirCodisPromo.php` per MEETING, i el `calcularPreu.php` per primera tarifa/temporal. Descarta respostes AJAX obsoletes amb versió de petició; prepara l'advertiment ACUM0. L'endpoint legacy `calcularPreu.php` manté un paràmetre `doc` al GET que requereix revisió de privadesa en el front del preview; el nou preview privat per codi no resol aquesta via aliena per si sol.
2. **Frontera WEB autoritativa.** `CourseRegistrationPriceGuard::validate` verifica tarifa, elegibilitat, `tipusDescompte`, combinació, esquema/engine i coincidència exacta dels imports client-servidor. `CourseRegistrationPromotionGuard::fromUnique` exigeix una fila exacta de `promocions`, validitat, `USED=0`, titular, edició, curs i càlcul. `validateStackedUnique` només admet temporal amb UNIQUE `ACUM=1` i calcula `CoursePromotionSequentialQuote`. Mentre pricing autoritatiu/bridge estan OFF, el cupó falla tancat; no hi ha fallback al preu del navegador.
3. **Preflight abans d'efectes no reversibles.** Es comproven `curs` InnoDB i les columnes del snapshot; per temporals, disponibilitat i esquema de prova; per ACUM1, les dues proves i flags WEB. Es compara la regla temporal abans de reservar `IDPAG` i de SMTP de recuperació. `UC-107` manté mutex i rebut per petició, i `UC-106` gestiona IDPAG i intents incerts.
4. **Única transacció WEB.** `beginTransaction` → bloqueig de vinculació `curs`/`ID_PREU` → relectura sota lock de temporal si pertoca → `claimUnique` bloqueja tarifa base, rellegeix **una** fila de `promocions FOR UPDATE`, confronta fingerprint/`ACUM`/vigència i fa `UPDATE USED=1 ... USED=0 AND ACUM=?` amb exactament una fila → `INSERT inscripcions` (`A_PAGAR`, `TIPUS_DESC`, `IDPAG`) → `insertPriceSnapshot` o `insertPair` → `uc107Attempt->complete()` → `COMMIT` → confirmació d'alta durable. Per MEETING es rellegeix `trobades FOR SHARE` i no hi ha UPDATE `USED`.
5. **Després del COMMIT acadèmic.** La confirmació/correus habituals s'envien pel writer WEB i poden fallar sense desfer una matrícula ja commitada; l'usuari o Secretaria ha de consultar recuperació/rebut UC-106/107. La reserva externa d'IDPAG o SMTP previ **tampoc** no és transaccionalment reversible.
6. **PAY/SIF, només quan hi ha cobrament qualificat.** `LegacyCourseSnapshotRepository` llegeix per `IDPAG`/`ID_INSC` els snapshots immutables de WEB, `TemporalCourseStackedSnapshotPolicy` en valida les dues fonts; `LegacyCourseInvoicePayloadBuilder`, `TemporalCourseInvoiceSnapshotGuard`, `InvoiceDiscountLineSplitter` i allocators de fraccions eviten inventar un descompte o aplicar-lo dues vegades. La factura/rebut/PDF/QR/AEAT pertanyen als UC de cobrament i emissió; no s'executen a la pantalla del cupó.

## 5. Errors i recuperació

| Condició | Resposta/recuperació esperada |
| --- | --- |
| Codi/inputs invàlids, camp fora de format, UNIQUE+MEETING, curs o document no coincideix, `USED=1` | Denegació comercial; no claim ni snapshot. La resposta privada de preview no exposa titular. |
| Net canviat, tarifa/temporal/codi modificats o caducats | `COURSE_PRICE_CHANGED_RECONFIRM`, `COURSE_TEMPORAL_RECONFIRM`, `COURSE_PROMOTION_CHANGED_RECONFIRM` o equivalents: recalcular i reconfirmar abans d'inscriure. |
| Duplicats, codi no canònic, falta d'índex adequat, engine MyISAM, aïllament `READ COMMITTED`, schema absent | Fallada tancada; inventari/schema i qualificació MySQL abans d'activar. Un test sintètic no prova bloqueigs físics. |
| Fallada de `CLAIM`, `INSERT`, snapshot o rebut UC107 **dins** transacció | `ROLLBACK` WEB de matrícula, `USED` i snapshots; el mutex es deixa en estat de recuperació segons UC107. |
| COMMIT incert, SMTP/IDPAG externs o enviament final fallit | Revisar rebut UC107 i recuperació UC106. **No** reexecutar el consum cegament ni declarar èxit per haver enviat correu. |
| Redsys KO després de matrícula confirmada | No modificar automàticament `USED=1` ni eliminar la inscripció; reintent/cobrament segueix UC003/106/107. La política d'alliberament requereix decisió separada. |
| Temporal (`TIPUS_DESC` 11..99) amb flags SIF OFF o proves inconsistents | `CONFLICT` explícit; no generar una factura temporal net-only. |
| UNIQUE sol o MEETING amb lector SIF promocional OFF | El lector pot no adjuntar el `discount` WEB i el builder disposa d'un camí sense descompte. **NO-GO de qualificació**, no està demostrat un `CONFLICT` universal. Cal prova dirigida de PAY abans d'activar el circuit. |

## 6. Fitxers canònics, procedència i classificació a 17/10

| Fitxer o família | Blob verificat / propietat | Estat i acció |
| --- | --- | --- |
| `web/inc/CourseRegistrationPromotionGuard.php` | main `dafb92f3216ce27de2c1fef523d5559caca3f7e6`; #1097 i #1052 antic | **Adaptat i consolidat**; no restaurar #967/#1052 sobreescrivint main. |
| `web/inc/CourseRegistrationPriceGuard.php` | main `a93838b21c45f6adc4bb965477bf85d80811e935`; #963/#1052 | **Adaptat i consolidat**; controls AP/TIPUS15 i altres fronts preservats. |
| `web/ajax/enviarInscripcio.php` | main `1268f890a1018eb9e694fc6420eb4a186c57c9d9`; UC107/UC019/#1097 | **Adaptat i consolidat**; no crear un writer competidor. |
| `web/inc/CourseTemporalStackedSnapshotEnrollment.php` | main `4c668196e4bc9cb18856a83fe5e0d9e2ad1acb06`; #978/#1097 | **Consolidat** en el recorregut ACUM1. |
| `web/ajax/obtenirDadesPromo.php` / `PersonalPromotionPreview.php` | main `38688a5f45cf5749a903896f2632a24bad4c7697` / `4920c1e78f6022916cca0e6afdea6553ae3a1a31` al tall original; revalidat a main `9716be157fc9d48aef69172344ab796a247d53e0`; UC117 | **Consolidat/adaptat**, preview privat; no exposar DNI. |
| `web/ajax/obtenirCodisPromo.php` / `MeetingPromotionPreview.php` | main `ba7e2623c9902dd76aa278206a1a19b9f6e44c21` / `341fb01574170b2dfed72e61010948508168ccde` | **Consolidat** MEETING. |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | main `8a6d9a5284e6e793e1cd31f94cbfd6e380dd3da3` | **Consolidat** lector WEB/SIF; qualificació física pendent. |
| `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` | main `ae20fe6b2472affa0a823ba5fca2032e2852843b` | **Consolidat** guard fiscal, sense certificar factura real. |
| Tres migracions WEB temporals/apilades `2026_10_16…` i `2026_10_17…` | main i #1052 amb continguts coincidents en els fitxers comparats | **Consolidades com a SQL versionat**, **NO APLICADES** en cap entorn verificat aquí. |
| `sif/config/pay-domain-deployment.json` | main `63ceaac7b7af98a474d58a39c9fb898f425a3ed4`, diferent de #1052 | **Adaptat** a múltiples UC; diferencia ≠ error; no sobreescriure amb manifests antics. |
| `web/scripts/audit-course-promotion-claims.php` i prova `run-uc020d-claim-audit-pure.php` | només #956/#1052 | **Pendent de promoció pel front propietari**; no duplicar. |
| Cinc `web/database/preflight/2026_10_*uc020d*read only.sql` | només #1052 | **Pendent de promoció pel front propietari**; llegibles, no executar aquí. |
| `web/inc/CourseTemporalStackedCheckoutPlan.php` i tests addicionals no integrats | #978/#1052 | **Pendent de determinar necessitat runtime**; no és prova que falti el writer funcional, que fa servir `insertPair`. |
| `original/web/ajax/enviarInscripcio.php` i `codi-drive/web-actual/ajax/enviarInscripcio.php` | originals immutables (SHAs a secció 2) | **Substituïts per disseny**: escriptura llegat `USED` insegura; prohibit copiar. |
| Fitxa i UML històrics de `documentacio-pendent-validacio` | `uc-020d.md@2699462…` / `uc-020d-aplicar-codi-promocional.md@aa2af0d…` | **Històrics SUPERATS PER** aquesta fitxa/UML postmerge; no alterats ni promocionats literalment. |

No s'ha observat necessitat de restaurar una peça de runtime UC-020d absent i no assumida per un altre front; això **no** acredita els entorns ni elimina els complements de prova/diagnòstic de les PR propietàries.

## 7. Verificació, acceptació i bloquejos d'entorn

**Revisió estàtica de main:** consulta de fonts per SHA i invariants de claim/CAS, preu, transacció, rollback, SIF i contrast amb llegat. No és execució nativa PHP, MySQL ni navegador. Els PASS registrats anteriorment als commits de #967/#1052/#1097 **no** es traslladen automàticament a aquest `main`.

**Evidència executada en aquesta auditoria (lot offline limitat):** PHP 8.4.24 **56/56 PASS** (24 fingerprint, 4 timezone, 28 text/correus), `php -l` **5/5 PASS**, i `node --check` **PASS** del test documental nou, amb blobs idèntics a GitHub per SHA. **PASS estàtic 25/25** sobre el codi WEB/SIF i **23/23** sobre fitxa/UML/migracions. El test Node documental **encara no ha executat les assertions en un checkout complet**; les proves MySQL/HTTP/E2E continuen **NO EXECUTADES**. [Evidència amb mètode i SHAs](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-postmerge-offline-natiu.md).

**Proves versionades en main:** `web/tests/run-uc020d-pure.php`, `web/tests/uc020d_main_forwardport_contract_test.cjs`, `web/tests/uc020cd_end_to_end_source_contract_test.cjs`, `web/tests/uc020cd_stacked_claim_mysqli_offline_test.php`, `web/tests/uc020c_documentacio_uml_contract_test.cjs` i suites SIF `Uc020c*`. La verificació d'aquesta fitxa i UML es prepara a `web/tests/uc020d_postmerge_documentation_contract_test.cjs`.

**Diferides expressament:** PHP/Node sobre el checkout conjunt, MySQL 8 dues sessions i índex de `promocions.CODI_DESCOMPTE`, InnoDB/isolament efectiu i grants, comprovació de dades històriques i de `TIPUS=15` real, esquema/trigger immutable i SELECT PAY, frontend autentificat/CSRF/privadesa, modal ACUM0, replay i correus amb SMTP sink, Redsys OK/KO/sandbox, comprovació PAY de cobrament/fraccions, factura/PDF/QR/AEAT i DEV/PRE. No fer DDL, activació de flags, publicació ni cobrament real.

**Flags de tall, independents:** WEB `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED`, `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED`, `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED`, `WEB_COURSE_STACKED_PROMOTION_ENABLED`; PAY/SIF `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED`, `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED`, `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED`. L'existència de les plantilles no acredita els valors del servidor: consultar-los, no activar-los.

**GO de codi vs GO funcional:** implementació integrada de UC-020d ≠ verificació general de l'UC ≠ migració de BD ≠ desplegament. No fusionar #956/#978/#1052/#1115 en bloc. Conciliar deltes amb main actual sota la propietat de cada PR; mantenir les decisions aprovades i separar fiscalitat pendent de les regles comercials ja acordades.

## 8. Revalidació específica de fitxa/UML, 18/10/2026

**Nou baseline de comparació:** `main@2d96380637cbbe4161d45033ea33ce8bbbc0ec27` (versió posterior al merge #1127). La classe `PersonalPromotionPreview.php` és al blob `9716be157fc9d48aef69172344ab796a247d53e0`; no es pot extrapolar el blob del tall documental del 17/10 com si fos l'últim.

El recorregut executiu és el següent: validació de mètode POST, origen i format → **mutex UC107 i comprovació de replay** → validació comercial servidor (PriceGuard / PromotionGuard) → preflight de flags/esquemes → `receipt.start`, journal, IDPAG i correus previs de recuperació → `BEGIN` InnoDB → `assertCourseTariffBinding`, temporal sota lock, `claimUnique` CAS **només UNIQUE** → `INSERT inscripcions`, snapshot únic o doble, `receipt.complete` i `COMMIT` → comunicacions postcommit i consulta d'estat/recuperació quan fallen.

| Superfície real | HTTP i consum | Límit documentat / proves pendents |
| --- | --- | --- |
| `web/pagina_inscripcions.php` + `mostrarInscripcions.min.js` | Pantalla, modal ACUM0 i preview amb versions AJAX | Reconfirmació, errors i curs/edició real DEV/PRE |
| `web/ajax/obtenirDadesPromo.php` + `PersonalPromotionPreview.php` | **POST** UNIQUE personal amb document, curs, hores i edició; 11 camps sense DNI del titular | No autentica identitat ni reclama dret; revisar privadesa de context client |
| `web/ajax/obtenirCodisPromo.php` + `MeetingPromotionPreview.php` | **GET** MEETING públic filtrat per curs | Finestra `Europe/Madrid`; no reserva ni fa `USED=1` |
| `web/ajax/calcularPreu.php` | **GET** de primera tarifa temporal i elegibilitat | El paràmetre `doc` continua al GET; pendent de privadesa amb el front del preview |
| `web/ajax/enviarInscripcio.php` | **POST same-origin**, guard de preu i transacció acadèmica UC107 | Rollback sota InnoDB, replays, ambigüitat COMMIT, SMTP abans/després de COMMIT |
| `sif/src/Repository/LegacyCourseSnapshotRepository.php` | SELECT WEB per `IDPAG` i `ID_INSC` | Flags SIF, grants i prova fiscal: la branca UNIQUE/MEETING amb lector OFF és un gate obert |
| `sif/src/Service/LegacyCourseInvoicePayloadBuilder.php` i `InvoiceDiscountLineSplitter.php` | Construcció fiscal després de cobrament qualificat, línies negatives i fraccions | No confondre el hash WEB amb una signatura ni una prova bancària |

**Visions UML revalidades:** cas d'ús PlantUML, diagrama de navegació, activitat del POST, seqüència UNIQUE/ACUM0, seqüència MEETING, seqüència ACUM1, seqüència PAY/SIF, classes, estats, model de dades lògic, components, previsualització per endpoint i seqüència de recuperació: **13 diagrames en total** (1 PlantUML + 12 Mermaid). S'han distingit `original`/`codi-drive`, codi `main` desenvolupat, objectiu FINAL i producció **no comprovada**. Els diagrames de dades són lògics; **no acrediten claus foranes físiques ni grants interservidor**.

**Dependències i pendents reals, sense duplicar codi d'altres fronts:** #1052/#967 (claim i proves de concurrència), #956 (diagnòstics read-only), #978/#1089 (temporal i fiscal), #963 (preview/preus) i UC117 (privadesa). Especialment, provar el cas amb `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=0` i un UNIQUE amb snapshot WEB; el codi del lector selecciona descompte només si el flag és 1, i el builder pot tenir `discountSnapshot=null`. No s'afirma per això que s'hagi emès efectivament cap factura sense prova: és un risc de contracte a qualificar abans del GO. No crear un escriptor fiscal alternatiu des d'aquesta revisió.

**Estat documental:** fitxa/UML contrastats amb fonts de `main` i estructurats; proves estàtiques de contracte pendents d'execució nativa sobre un checkout complet. **Estat funcional/deploy:** NO-GO d'entorn fins a MySQL dues sessions, esquema/grants/triggers, flags WEB+PAY, SMTP sink, HTTP/privadesa, Redsys sandbox/KO, fraccions i factura/PDF/QR/AEAT. Cap revisió de documentació modifica aquests estats.

