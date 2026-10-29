# UC-020c · Fitxa funcional vigent — promoció temporal abans de cobrar

**Tall de referència:** `main@5e201bf307a53944bf8139250bd1d4f06792aa26`, 17/10/2026 (descendent del merge [#1097](https://github.com/orgmeriemprismacat-del/verifactu/pull/1097), `951ab95ad370c952e0da47983b0f9afeaa68876b`).  
**Estat de codi:** IMPLEMENTAT I INTEGRAT A MAIN. **Verificació de DEV/PRE, MySQL, Redsys i fiscal/AEAT:** PENDENT DE VERIFICACIÓ FINAL CONJUNTA. **Desplegament:** NO; flags WEB/PAY OFF.  
**Diagrames vigents:** [UML UC-020c — 8 vistes](uc-020c-uml-integrat-main-2026-10-17.md).  
**Font de decisió:** [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md), i [contrast directe `original` / `codi-drive`](2026-10-17-uc020c-contrast-original-acum-type15.md).

> **Vigència documental:** substitueix, només per al recorregut UC-020c, els models conceptuals anteriors a la implementació #1097. La fitxa de setembre a `documentacio-pendent-validacio/06-fitxes-funcionals/uc-020c.md` i els diagrames de `documentacio-pendent-validacio/07-uml-integrat/uc-020c-aplicar-promocio-temporal.md` **es conserven com a històric, no com a contracte runtime**. No extrapolar aquest estat a totes les variants d'UC-020 o als casos d'ús fiscals connexos.

## 1. Objectiu i fronteres

**UC-020c:** aplicar el descompte temporal de `descomptes`, `TIPUS` 11–99, seleccionat per WEB en funció de curs/hores/edició, vigència i import verificat; congelar-ne la procedència abans de cobrar i portar-la al SIF sense recalcular el passat. És una reducció **del preu abans del pagament**, no una devolució, un saldo ni una factura nova en el moment de mostrar-la.

**Dependència UC-020d:** el comprador pot presentar un codi `promocions` UNIQUE. Si `ACUM=1`, se suma després de la reducció temporal, sobre el primer net. Si `ACUM=0`, **substitueix** aquella oferta i s'aplica al preu original; el preu i el `TIPUS_DESC` que arriben al POST són els del codi únic, no els de la regla temporal descartada. La modalitat de cupó pot ser percentatge, import fix o preu final fix (`TIPUS_CALC` 0/1/2). Els codis `trobades` MEETING tenen un contracte separat i no s'acumulen a un temporal en aquest camí.

**Dependències UC-107/106/014/003:** mutex i rebut idempotent acadèmic, reserva d'IDPAG i recuperació de comunicacions, intenció/cobrament i callback Redsys. **UC-020c no simula ni autoritza** la confirmació bancària. El SIF construeix el payload fiscal només a partir de les proves WEB verificades i d'un cobrament qualificat.

## 2. Actors i dades d'entrada

- **Comprador/alumne:** selecciona curs, edició, document i opcions elegibles; pot introduir un codi UNIQUE i veu el preu recalculat abans d'enviar la inscripció.
- **WEB:** `ajax/calcularPreu.php` (preview històric), `ajax/obtenirDadesPromo.php`, `mostrarInscripcions.min.js` i `ajax/enviarInscripcio.php`. L'**autoritat** d'import, tipus i elegibilitat és `CourseRegistrationPriceGuard::validate`, `CourseRegistrationPromotionGuard` i el catàleg WEB, mai el `POST` ni el JS.
- **PAY/SIF:** lector selectiu dels snapshots WEB per `ID_INSC` i `IDPAG`, comprovació final de les dues reduccions i constructor de factura de curs. Redsys i AEAT són sistemes externs del recorregut de pagament/factura; no són els validadores de descompte comercial.

Entrades comercials **servidor**: `preu.ID/IMPORT/DATAI/DATAF`; `descomptes.ID/ID_PREU/TIPUS/CURS/MES/DATAI/DATAF/PERCENTATGE/PREU`; `promocions` amb codi canònic, titular, període, abast, `USED`, `ACUM`, `TIPUS_CALC`, `PERCENTATGE/PREU/PREU_FIX`. La vigència es compara amb rellotge i epochs procedents de MySQL, no amb timestamps declarats al client.

## 3. Invariants i regles

| Regla | Contracte efectiu al codi |
| --- | --- |
| Temporal automàtic | `TIPUS 11..99`, `PERCENTATGE 1..99`; base original positiva, net positiu inferior a la base; reducció percentual en cèntims amb arrodoniment `half-up` únic; identificador, abast, edició i epochs de vigència congelats. |
| Precedència TIPUS=15 | Regla llegat: el 15 és elegible només si **cap** de `checkUSOC/checkDiscapacitat/checkFamNum/checkFamMono/checkVictViolencia` està marcada; `checkCarnet` no és una d'aquestes cinc exclusions. És una categoria, **no un 15% automàtic**. |
| Cupó UNIQUE amb `ACUM=1` | Base del cupó = primer net temporal. Exemple: 100 → 80 → 72 amb reduccions **20 + 8**; `TIPUS_DESC` temporal preservat i **dues files WEB immutables**. |
| Cupó UNIQUE amb `ACUM=0` | Base del cupó = `preu.IMPORT`; el temporal queda substituït. Exemple: 100 → 80 [descartat] → 90; el client mostra advertiment de pujada, posa `TIPUS_DESC=0`; el servidor valida el net i escriu **una sola prova de cupó**, no una prova temporal fictícia. |
| Modalitats de cupó | `TIPUS_CALC=0` percentatge; `=1` import a restar; `=2` **preu final fix**. Cèntims enters, no recàrrec silenciós en l'acumulació, cap net zero admès per l'actual flux de Redsys. |
| Seguretat de claim | `promocions` server-side, titular/abast/vigència/`USED=0`; `SELECT FOR UPDATE`, fila i preu base revalidats, fingerprint contrastat; `UPDATE USED=1 ... AND ACUM=?` CAS, **mateixa transacció** d'inscripció i snapshots. |
| Snapshot fiscal | WEB escriu prova única o temporal; el compost conserva identitat de les dues fonts i hashes de correlació. **Hash no és signatura ni permís per cobrar**; el lector SIF valida els camps amb la matrícula i els imports abans de produir línies fiscals. |
| Reintent/fracàs | UC-107 reconeix replay idempotent; error abans d'IDPAG/SMTP falla tancat, error de CAS/INSERT dins la transacció obliga rollback de WEB. SMTP i reserva d'IDPAG **anteriors** no es desfan per un rollback SQL: recuperació UC-106/107. Cupó consumit i commitat **no s'allibera automàticament** per KO de Redsys. |

**Flags independents:** WEB `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED`, `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED` i `WEB_COURSE_STACKED_PROMOTION_ENABLED`; SIF `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED`, `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED` i `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED`. Les plantilles els deixen OFF. No deduir que activar WEB activa PAY/SIF.

## 4. Flux principal i variants

**A. Temporal sense cupó:** WEB selecciona la regla amb `CourseTemporalPromotionEnrollment::selectedProof`, calcula/compara preu, exigeix preflight d'esquema i flags; rere IDPAG i sota transacció UC107 rellegeix `descomptes` sota lock i compara fingerprint, insereix la matrícula i `course_enrollment_temporal_snapshot`, segella el rebut UC107 i fa COMMIT. SIF llegeix l'original i valida `A_PAGAR` contra el net.

**B. Temporal + UNIQUE ACUM1:** després de `validateStackedUnique` i `CoursePromotionSequentialQuote::calculate`, el POST exigeix el net confirmat. Dins UC107 es rellegeixen sota lock regla temporal i codi, es fa claim atòmic, s'insereix matrícula i `CourseTemporalStackedEvidence::freeze` + `CourseTemporalStackedSnapshotEnrollment::insertPair` insereixen **temporal + compost** abans del rebut/COMMIT. SIF exigeix prova original i composta, dos fingerprints de font, quote i codi coherent, i dues reduccions separades sense duplicar-les a fraccions.

**C. Temporal anterior substituït per UNIQUE ACUM0:** el JavaScript mostra **el nou preu de cupó base** i canvia el tipus de descompte a 0; mostra expressament si puja 80→90. El POST recalcula el codi sobre base, exigeix import coincident, fa claim atòmic i només `CourseRegistrationPromotionGuard::insertPriceSnapshot`. No es congela una reducció que finalment no s'ha aplicat. Un client que enviï `TIPUS_DESC` temporal + `ACUM0` a la ruta composta és rebutjat.

**D. TYPE15:** reprodueix la selecció del WEB original amb les cinc exclusions documentals. Si elegible i `ACUM1`, segueix B; si és temporal sense cupó, segueix A. Una casella documental incompatible impedeix aquesta elegibilitat.

## 5. Errors, recuperació i sortides

- **Import/categoria diferents de WEB:** `COURSE_PRICE_CHANGED_RECONFIRM` / `COURSE_DISCOUNT_CHANGED_RECONFIRM`; l'usuari ha de recalcular i tornar a confirmar. No s'accepten imports del client per persistir.
- **Regla temporal canviada, vençuda o amb guanyador ambigu:** `COURSE_TEMPORAL_RECONFIRM`, `COURSE_TEMPORAL_PRECEDENCE_CHANGED`, `COURSE_TEMPORAL_RULE_AMBIGUOUS` i variants de font/vigència; cap rebaixa comercial silenciosa.
- **Cupó esgotat/modificat, duplicat, titular/abast no vàlid:** excepcions `COURSE_PROMOTION_*`, `COURSE_STACKED_CHANGED_RECONFIRM`; el CAS no pot consumir-lo fora del contracte bloquejat.
- **Esquema/engine/flags insuficients:** `COURSE_TEMPORAL_BRIDGE_UNAVAILABLE`, `COURSE_STACKED_BRIDGE_UNAVAILABLE`, `COURSE_STACKED_SCHEMA_NOT_READY`, `COURSE_TEMPORAL_REPEATABLE_READ_REQUIRED`; sense prova immutable no existeix fallback a factura de simple NET.
- **Error dins UC107:** rollback de la transacció de matrícula/claim/snapshots si havia començat, i gestió separada de reserva d'IDPAG/SMTP que existia abans de la transacció.
- **PAY/SIF:** absència/duplicació/discordança entre files WEB → conflicte fiscal; `LegacyCourseInvoicePayloadBuilder` valida `TemporalCourseInvoiceSnapshotGuard` i, per fraccions, `CourseInstallmentDiscountAllocator` / `CourseInstallmentDiscountComponentsAllocator` + `InvoiceDiscountLineSplitter`. No recalcula descompte a partir de `promocions` mutable en un callback tardà.

**Postcondició d'èxit WEB:** `inscripcions.ID`/`IDPAG`, `TIPUS_DESC` i `A_PAGAR` consistents, comprovant UC107 i la prova comercial corresponent commitada. **Postcondició del pagament:** només un cobrament real qualificat permet la factura; la visualització del descompte no genera pagament ni AEAT per si sola.

## 6. Model i traçabilitat

**WEB:** `preu`, `descomptes`, `promocions`, `inscripcions`, `course_enrollment_pricing_snapshot` (cupó sol, UC020d), `course_enrollment_temporal_snapshot` (temporal) i `course_enrollment_stacked_coupon_snapshot` (ACUM1). Les dues darreres tenen PK `ID_INSC` i triggers contra UPDATE/DELETE preparats a les migracions:
`web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql`,
`2026_10_17_course_enrollment_stacked_coupon_snapshot.sql`,
`2026_10_17_course_enrollment_temporal_immutability.sql`.
**Les migracions no s'han executat aquí.** PAY/SIF té lectura SELECT i una BD fiscal pròpia; no està autoritzat a modificar les proves WEB.

**Fitxers runtime principals:** `web/ajax/enviarInscripcio.php`, `web/inc/CourseRegistrationPriceGuard.php`, `web/inc/CourseRegistrationPromotionGuard.php`, `web/inc/CourseTemporalPromotionEnrollment.php`, `web/inc/CourseTemporalPromotionProof.php`, `web/inc/CoursePromotionSequentialQuote.php`, `web/inc/CourseTemporalStackedEvidence.php`, `web/inc/CourseTemporalStackedSnapshotEnrollment.php`; `sif/src/Repository/LegacyCourseSnapshotRepository.php`, `TemporalCourseSnapshotReader.php`, `TemporalCourseStackedSnapshotReader.php`, `TemporalCourseSnapshotPolicy.php`, `TemporalCourseStackedSnapshotPolicy.php`, `sif/src/Service/TemporalCourseInvoiceSnapshotGuard.php` i `LegacyCourseInvoicePayloadBuilder.php`.

## 7. Estat de comprovacions

**Documentació/UML:** aquesta fitxa i [els diagrames vigents](uc-020c-uml-integrat-main-2026-10-17.md) auditen el codi integrat. **Proves de model:** [contracte de traçabilitat UML](../../../web/tests/uc020c_documentacio_uml_contract_test.cjs) (estàtic, no E2E). **Proves locals anteriors:** els tests offline només acrediten els seus blobs exactes, no un desplegament. **Pendent de verificació final conjunta:** dues connexions MySQL, locks/CAS/retry, integritat de triggers i grants, modal/POST real, UC107 i SMTP, Redsys sandbox, PAY/SIF, pagaments fraccionats, PDF/QR/AEAT, E2E DEV/PRE. **No habilitat ni desplegat**; cap verificació d'entorn es pot marcar PASS en aquesta revisió documental.
