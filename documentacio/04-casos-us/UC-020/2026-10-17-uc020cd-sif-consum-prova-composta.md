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
