# UC-020c ↔ UC-020d · Lector PAY/SIF de prova composta i barrera fiscal final

**Tall:** 17/10/2026. **Propietari:** PR #978 (`audit/uc-020c-temporal-proof-2026-10-16`), sense merge. **Regla:** DEC-UC020C-2026-10-17-02, ACUM=1 sobre el net preexistent; ACUM=0 sobre preu base. No s'introdueix cap política fiscal nova.

## Resultat de codi en aquesta represa

La PR #978 ja disposava de `CoursePromotionSequentialQuote`, `CourseTemporalStackedEvidence`, `CourseTemporalStackedSnapshotEnrollment`, `TemporalCourseStackedSnapshotPolicy`, `TemporalCourseStackedSnapshotReader` i la migració additiva del snapshot compost. **Aquests components eren de branca, no main**, i NO acreditaven un claim/cobrament/factura.

S'han completat selectivament els trams del **consumidor SIF, dins els fitxers de la pròpia PR propietària**:

1. `TemporalCourseStackedSnapshotReader::loadOptional()` retorna null **únicament** per SELECT correcte i buit. Files múltiples, dades corruptes, error SQL, taula absent o permisos denegats fan error controlat. `load()` continua exigint exactament una fila per al consumidor estricte.
2. `LegacyCourseSnapshotRepository::loadFrozenTemporalDiscount()` consulta primer `course_enrollment_temporal_snapshot` i, només amb `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED=1`, prova la fila composta. Si existeix, invoca **`TemporalCourseStackedSnapshotPolicy::fromRows`** amb les dues files WEB, matrícula, curs i IDPAG; no consulta `promocions` ni `descomptes` mutables. Si no hi ha fila composta però la lectura és vàlida, continua la validació temporal ordinària, que compara el primer net amb `A_PAGAR`. Per tant una inscripció 72 € que requeria 80 € de primer net no passa per un fals fallback.
3. `TemporalCourseInvoiceSnapshotGuard::assertTrustedStackedComponents()` és defensa adicional per la construcció de línies fiscals: exigeix **flag explícit 1**, dues components ordenades (temporal i codi), identitat i tipus comercial coherents, cèntims exactes, primer percentatge sobre base i segon sobre el net restant, descompte total = component1+component2 i base − total = `inscripcions.A_PAGAR`; fraccionament anterior diferent de zero exigeix `payment.contract_total` immutable.
4. Els components del builder `LegacyCourseInvoicePayloadBuilder`/`InvoiceDiscountLineSplitter` continuen conservant dues línies negatives i `CourseInstallmentDiscountComponentsAllocator` reparteix el descompte per cobertura sense duplicar-lo. **No s'ha modificat l'executor de factures, el ledger, el worker ni cap comprovació fiscal tributària.**
5. Plantilla de desenvolupament documenta `SIF_COURSE_STACKED_SNAPSHOT_READ_ENABLED="0"`; ni PHP ni tests activen res a hosting. SIF conserva els dos flags preexistents `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED` i `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED` com a requisits independents.

### Precisió sobre l'autoritat

`stacked_composite_fingerprint` és un hash **no signat**. Per si sol NO acredita origen WEB ni legitima un pagament. La confiança fiscal la proporciona el recorregut de lectura estricta de les **dues files immutables WEB**, la verificació en `TemporalCourseStackedSnapshotPolicy::fromRows`, el context financer congelat i els guards de la intenció/ledger previs a l'emissió. El guard final només és defensa en profunditat, i no substitueix una prova d'origen signada ni un ús autoritzat.

## Proves versionades

- `sif/tests/Offline/Uc020cStackedSnapshotReaderOfflineTest.php`: 7 comprovacions noves de lectura opcional, absència vàlida, duplicats, inputs i fallades de prepare/execute. Prova sobre classe real amb PDO simulat, **NO EXECUTADA NATIVAMENT EN AQUEST TORN**.
- `sif/tests/Offline/Uc020cStackedRepositoryRoutingOfflineTest.php`: recorre el repositori SIF real + proves WEB pures, dues files i PDO simulat: 100→80→72, 20+8, flag OFF, absència, duplicat, esquema absent i import alterat, amb restauració dels flags al final. **PREPARAT / NO EXECUTAT NATIVAMENT**.
- `sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php`: guarda fiscal real, flag OFF, total, percentatge, tipus, doble codi, fraccions, manipulació del camp de les dues components i modes `AMOUNT`/`FIXED`. **PREPARAT / NO EXECUTAT NATIVAMENT**.
- `web/tests/uc020c_stacked_fiscal_route_contract_test.cjs`: **24/24 comprovacions estructurals PASS en V8** sobre blobs GitHub exactes amb lectures de fitxer i assert simulats. NO és Node sobre un checkout local complet, ni PHP natiu o E2E.
- `.github/workflows/uc020c-temporal-offline.yml`: nous tests i contracte inclosos. GitHub Actions històric tenia jobs sense passos; aquest canvi no acredita CI PASS.
- Lint PHP dels nous fonts complets, PHP de les suites versionades i tests d'integració MySQL continuen **NO EXECUTATS** en aquest tall. La revisió estructural no els substitueix.

## Blocat per altres fronts, sense implementació competidora

- **#1052/#967 (claim i matrícula UC-020d):** l'escriptor canònic ha de recalcular el quote ACUM1 sobre net temporal, verificar el fingerprint de la mateixa fila de promoció abans de l'UPDATE condicional `USED=1`, inserir **ambdues** proves en la mateixa transacció UC107 abans de COMMIT, recuperar idempotentment l'IDPAG original i mostrar el total exacte. El front #978 NO substitueix el seu guard, no modifica `promocions.USED` ni implanta aquest claim.
- **#963 i #978 (preus/preview):** UI i postback han de mostrar i confirmar 72 €/90 € quan pertoqui, i evitar que TIPUS=15 alteri la prioritat sense revisió. El cas ACUM0 que reemplaça un preu de 80 per 90 necessita reconfirmació explícita.
- **Manifest compartit:** main es mou; és obligatori combinar totes les fonts i entrades dels propietaris, sense copiar-ne una versió antiga o ometre UC019/UC107/altres integracions.
- **Decisions pendents:** codis personals històrics amb `#`/duplicats, consum o alliberament després de baixa/KO bancari, visibilitat del codi al PDF i circuit sense cobrament per a net 0. Respectar la matrícula impagada persistent d'UC106 i no fer `USED=0` automàtic.

**Estat independent:** DECISIÓ ACORDADA; CODI SIF preparat en PR #978, NO EN MAIN. PASS estructural parcial (24); PHP natiu/Node de checkout/MySQL/SMTP/Redsys/SIF/AEAT/DEV/PRE/PROD **NO EXECUTAT**. FALTA INTEGRACIÓ WEB del claim i proves reals abans de cap GO. Cap merge, deploy, DDL, flags ni factures.


## Addenda: contracte executable pre-IDPAG per al cas acumulat

Publicat a **#978** (encara no a main): `web/inc/CourseTemporalStackedCheckoutPlan.php`. Servei **d'orquestració sense mutacions** que:

- comprova en `assertReadyBeforeSideEffects(mysqli)` les dues taules WEB i condicions exigides pels escriptors abans d'IDPAG/SMTP;
- accepta `temporalProof` i fila de `promocions` **ja validada pel servidor**, exigeix `ACUM=1`, imports exactes, reducció temporal coherent i invoca `CoursePromotionSequentialQuote::calculate` per obtenir base 100 € / net previ 80 € / codi 10% = **net final 72 €**;
- retorna una prova de preu pura; la fila sota `FOR UPDATE`, fingerprint de la fila rellegida, `USED=1` per CAS, `CourseTemporalStackedSnapshotEnrollment::insertPair` i el commit **NO estan implementats aquí**. `freezeAfterClaim` només pot ser invocat després d'aquestes operacions per l'escriptor propietari i revalida fingerprint, ID_INSC i IDPAG amb `CourseTemporalStackedEvidence`.

Aquest contracte **no és autorització a cobrar** i **no allibera** el bloqueig de `PriceGuard` actual de #1052; la ruta HTTP no consumeix aquest helper encara. Dóna un punt de connexió verificable a l'escriptor UC107 per evitar reimplementar càlculs, percentatges i proveniències.

L'entrada `inc/CourseTemporalStackedCheckoutPlan.php` s'ha afegit **una vegada** al manifest de la PR propietària; el manifest s'ha d'unificar amb main (divergent) abans del merge. Test versionat: `web/tests/uc020c_stacked_checkout_plan_pure_test.php`, al workflow de la PR; **NO EXECUTAT en PHP natiu en aquest tall**. No s'ha fet DDL, modificació de `USED`, IDPAG, email, operació bancaria o fiscal.

**Acció per al propietari UC020d (#1052/#967):** el guard ha d'obtenir la fila autoritativa de `promocions` inclosos titular, vigència, abast, ús i fingerprint; el preflight ha de revalidar el temporal; invocar la proposta exacta, comparar contra el preu confirmat; a la transacció UC107 fer rerelectura sota lock i CAS seguit de les dues insercions de snapshots, sense separar-les del commit ni introduir imatges fiscalitzables derivades del navegador. Cas `ACUM=0` que substitueix un descompte anterior requereix reconfirmació del preu nou.

## 17/10/2026 — correcció propietària de cobertura fiscal nul·la

Defecte concret reproduïble per inspecció del guard: `isset($payment['paid_before'])` tracta un `null` explícit com si el camp no hi fos, mentre que el rebut parcial amb `contract_total` el considera present (`array_key_exists`). Així `amount=36.00`, `contract_total=72.00`, `paid_before=null` podia passar la defensa fiscal com si hi hagués cobertura zero.

**Corregit en aquesta mateixa branca propietària #978**, sense PR competidora: `TemporalCourseInvoiceSnapshotGuard.php` ara distingeix absència opcional de `null` present mitjançant `array_key_exists` i obliga `self::cents` (rebuig controlat 409). Commit `32850176502699608d0839880ad1c55637c10456`; guard blob `75ff966cf0f39af4bb9139c34e8db043d4187117`. Afegida regressió a `sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php`, commit `c746b268592fdb010ada69bbf1a0c7d78dbb6dd2`, blob `1cc8f58ec96465ed6465ad9d4b1f530a4ff2f36e`, per exigir el rebuig d'un pagament parcial amb `paid_before=null`.

A la #1089 hi havia un test de bloqueig `Uc020cStackedLedgerCoveragePendingOwnerTest.php` amb cinc entrades. El guard de #978 ja rebutjava les altres quatre: valor no decimal, negatiu, sobrecontracte i suma pagada superior al contracte; el `null` era la bretxa que restava. **No s'ha executat encara el test PHP natiu sobre els dos blobs nous en aquest torn**, per tant la correcció és IMPLEMENTADA EN BRANCA, prova VERSIONADA, verificació funcional d'aquesta versió PENDENT. No es relaxen flags, ni checkout, ni es fan factures, merge o SQL.
