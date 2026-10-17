## UC-020c — doble snapshot WEB/SIF ACUM1 (17/10/2026)

Implementació complementària **en branca #978, sense activar**: [contracte de custòdia composta](2026-10-17-contracte-snapshot-acum-immutable.md). `CourseTemporalStackedEvidence` congela els dos descomptes i el fingerprint de la fila de codi; `CourseTemporalStackedSnapshotEnrollment` prepara les dues insercions en la mateixa transacció UC-107, sense assumir el claim de #967 ni fer COMMIT. Nova taula additiva WEB amb checks i triggers, **DDL no executat**. PAY/SIF disposa d'un lector SELECT estricte i policy que valida el contracte original, el net final i les dues procedències.

**11/11 PASS PHP natiu** del lector PDO sense DB, amb 3 SHA exactes GitHub i 3 lints. Contractes de codi/SQL de la branca 26/26 PASS estàtic; [evidència i límits](2026-10-17-contracte-snapshot-acum-immutable.md). Writer dual i paritat completa SIF: scripts versionats sense PASS natiu acreditat.

**Encara NO-GO:** el checkout de `enviarInscripcio.php` conserva `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY` per manca del CAS/claim reconciliat #967; `TemporalCourseInvoiceSnapshotGuard` no accepta components no autenticades. Cap merge, SQL, FTP, flags, Redsys ni factura emesa.

---

## UC-020c — fórmula ACUM resolta i calculador seqüencial (17/10/2026)

**[DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md) — ACORDADA:** `promocions.ACUM=1` aplica el codi **sobre el net després dels altres descomptes**; `ACUM=0` aplica el codi **sobre `preu.IMPORT` original, sense acumular**. Amb base 100 €, primera reducció del 20 % i codi del 10 %, el net és **72 €** / **90 €** respectivament. La pregunta anterior sobre si havien de ser 70 o 72 € queda **SUPERADA PER DEC-02**.

Implementat en branca #978: `web/inc/CoursePromotionSequentialQuote.php` (modes 0 percentatge, 1 import i 2 preu fix; imports exactes), `4.255/4.255 PASS PHP` amb SHA verificats. Si `ACUM=0` substitueix una tarifa de 80 € per una de 90 €, la quote indica `raises_price_against_current=true`: el checkout necessita **reconfirmació expressa**, mai augment silenciós. [Evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-sequential-accum-calculation.md).

S'ha afegit una prova pura de projecció fiscal de les dues línies i fraccions `sif/tests/Offline/Uc020cSequentialFiscalProjectionOfflineTest.php`, pendent de PASS natiu acreditat amb els mòduls SIF complets. La **integració de claim CAS #967, snapshot WEB de totes les components i validador PAY/SIF continua NO-GO**, i el gate d'acumulació manté `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY` fins a completar-la. La qüestió `descomptes.TIPUS=15` és independent; no s'ha aprovat una prioritat diferent. No merge, DDL, FTP, flags, pagaments ni desplegament.

---

# UC-020 — Paquet candidat de revalidació

**Estat: CANDIDAT EN REVISIÓ, NO VERIFICAT NI DESPLEGAT.** Reconciliació sobre `main@64636cd59e1d6ddbb827097110ff2b69f7fee361` de la PR #200. Les proves històriques citades dins les fitxes només acrediten els commits indicats, no els tests del HEAD actual.

Els documents històrics segueixen íntegres a `documentacio-pendent-validacio/`. Aquestes còpies candidates s'han reubicat sense alterar l'històric; els enllaços als documents no revisats apunten explícitament a la carpeta històrica.

- [Fitxa funcional candidata](uc-020.md)
- [Classes ACTUAL/FINAL](uc-020-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats per pàgina](uc-020-activitats-pagines-actual-final.md)
- [Traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Matriu de proves](uc-020-matriu-proves-ap-01-84.md)
- [Evidència CI 06/10 (sense execució de steps)](../../05-proves-i-evidencies/UC-020/uc-020-evidencia-ci-2026-10-06.md)

## Gates de validació

- Executar tests PHP/JS i MySQL del commit final.
- Verificar l'idempotència per `requestId` amb payload igual i diferent.
- Resoldre la concurrència multioperador del P05 amb lock/CAS.
- Comprovar el resultat real de `VALID_DESC` quan es denega un descompte però es reconeix Alumne PrisMa, i absència de notificacions duplicades.
- Fer E2E/cutover autoritzat; el merge no equival a un desplegament.

## UC-020c — proves de paritat i frontera TIPUS=15 (17/10/2026)

- Prova exhaustiva determinista `sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php`: **14.343/14.343 PASS PHP** sobre tarifes/percentatges en cèntims; WEB i PAY/SIF produeixen el mateix net, import de reducció, percentatge i hash. `git hash-object` coincideix amb el blob GitHub `2714b042452edb6bf1528f486d3f82988c26f21e`. [Evidència i limitacions](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-percent-acum-decision.md).
- [Exemple de discrepància TIPUS=15 vs 14](2026-10-17-tipus15-exemple-de-reconciliacio.md): amb preu base 100 €, TIPUS15 dona 85 € i TIPUS14 dona 80 €. Una casella documental pot fer saltar el 15 al preview mentre el selector immutable el continua situant primer; s'ha registrat al front #963, **sense autoritzar ni inventar una prioritat nova**. Test `web/tests/uc020c_type15_pending_boundary_test.cjs`: 7/7 comprovacions estàtiques sobre els blobs de GitHub, sense PHP/MySQL/E2E.

## UC-020c — percentatge i ACUM aprovats parcialment (17/10/2026)

[DEC-UC020C-2026-10-17-01](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-01.md): `descomptes.PERCENTATGE` és el descompte sobre la tarifa original, i una acumulació de promoció temporal només és candidata si el codi de `promocions` té `ACUM=1`. El mode antic amb percentatge zero com a preu fix està **SUPERAT** a #978 (WEB, SIF, migració i proves). El gate de codi llegeix `ACUM` del WEB abans d'IDPAG, però també rebutja `ACUM=1` amb `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY` mentre la fórmula/ordre i el snapshot de dues components no hagin estat acordats i implementats amb el front #967. `TIPUS=15` continua pendent de tractament funcional amb #963.

**131/131 proves PHP de les regles aprovades PASS**, amb el test adicional de **14.343 casos de paritat percentual WEB→SIF PASS** sobre els imports en cèntims de `Uc020cPercentageParityPropertyOfflineTest.php`: 53 prova comercial, 26 gate ACUM, 12 percentatge WEB→SIF i 40 guard fiscal. [Resultats i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-percent-acum-decision.md). No equival a E2E, ni a stacking funcional activat. Cap merge, BD, SMTP, Redsys, AEAT, FTP ni desplegament.

## UC-020c · Guard final d'emissió SIF (17/10/2026)

**Implementació nova a PR #978 (no integrada):** `LegacyCourseInvoicePayloadBuilder::build()` crida `TemporalCourseInvoiceSnapshotGuard::assertReady()` abans de calcular imports. Això bloqueja també el camí d'intenció Redsys persistida i de recuperació que no passa pels guards de `discountSnapshot` explícit. Rebutja promoció temporal sense descompte congelat, imports i percentatge incompatibles, contractes de fracció incoherents o acumulacions no aprovades; no toca les matrícules no temporals. `sifFiles` de l'FTP inclou la classe nova.

**39/39 PASS PHP 8.4.24**, dos lints i SHA byte-a-byte verificats; [evidència específica](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-final-fiscal-guard.md). Preflight UC-020c ampliat a 20 executors, **sense PASS complet del runner encara**. No és un certificat d'emissió fiscal real ni un GO de desplegament.

## UC-020c — tall de consolidació offline del 17/10/2026

**Nou en aquesta PR, sense activació:** les quotes manuals UC-020c rebutgen també floats (fins i tot `80.0`) perquè poden encobrir subcèntims. `Uc020cTemporalManualAmountOfflineTest.php` ha superat **26/26 PASS** amb PHP 8.4.24 i tres blobs Git exactes verificats. Els exemples WEB/SIF-DEV porten flags temporals independents explícitament a `0`, i el manifest FTP s'ha reconciliat amb el servei Redsys nou de `main` sense perdre cap dependència. El preflight `node sif/scripts/preflight-uc020c-code-release.cjs` defineix 19 proves offline aïllades, sense credencials de l'host; **no executat com a suite completa**, però tots els fitxers hi són i la sintaxi dels tests JS ha passat.

[Evidència i instruccions del preflight](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-preflight-code-and-flags.md). No s'han instal·lat triggers, executat SQL de migració, canviat grants, activat flags, fet FTP, merge ni desplegament. Continua NO-GO fins a decisions funcionals i validacions d'entorn.

## UC-020c · Promoció temporal (tall vigent 16/10/2026)

**ESTAT: IMPLEMENTACIÓ EN BRANCA #978 / NO-GO de merge, migració, flags i desplegament.** No confondre amb UC-020d (codis únics) ni UC-117 (codis personals). [Dossier cronològic i SUPERADA PER](2026-10-16-uc020c-auditoria-consolidacio-temporal.md).

- WEB: `CourseTemporalPromotionProof` v2, `CourseTemporalPromotionEnrollment`, punt d'alta `web/ajax/enviarInscripcio.php`, validació preu i regla abans IDPAG, relectura transaccional `FOR UPDATE`, comparació de fingerprint, verificació de la fila `inscripcions` realment persistida i snapshot WEB atòmic amb receipt UC-107. `original/` i `codi-drive/` intocats.
- Concurrència: preflight exigeix InnoDB, PK únic `ID_INSC`, nivell `REPEATABLE-READ` i índex `idx_desc_price_window (ID_PREU, DATAI, DATAF)` per al rang de regla. Sense requisits, no s'admet l'alta temporal. **Encara falta prova real de dues sessions.**
- SIF: `TemporalCourseSnapshotReader` exigeix una sola fila, `TemporalCourseSnapshotPolicy` valida context/importe/fingerprint sense tornar al catàleg mutable; `LegacyCourseSnapshotRepository` preserva l'entrada d'intent i el constructor fiscal existent desglossa import original i reducció.
- Seguretat nova (17/10): `TemporalCourseDiscountOverrideGuard` protegeix també **facturació manual i Redsys legacy**: cap `discountSnapshot` extern pot substituir el descompte UC-020c després de llegir-lo de WEB. Prova PHP autèntica **22/22 PASS**, 9/9 verificacions estructurals de dos serveis, amb [evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-discount-override-offline.md). Les rutes no temporals conserven el contracte anterior.
- Imports manuals UC-020c: `TemporalCourseManualAmountGuard` exigeix cèntims exactes sobre el valor original abans de construir la factura; no converteix silenciosament `80.001` en `80.00`. **25/25 unit PHP + 16/16 servei manual PHP + 13/13 Redsys PHP + 22/22 guard PHP**, amb [SHA i evidències](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-discount-override-offline.md). Node de wiring 12/12. Els 9 executors són a `sif/tests/Offline/` perquè la suite global carrega tots els `Unit/*Test.php`; protecció estructural 23/23 sobre la branca. No s'han creat factures reals.
- Paquet de codi WEB/PAY: `sif/config/pay-domain-deployment.json` inclou ara les **4 classes SIF i 2 helpers WEB** nous d'UC-020c; `web/tests/uc020c_release_manifest_contract_test.cjs` en comprova el contracte (11/11 verificacions estàtiques sobre fonts GitHub). El manifest és codi versionat, **no un paquet FTP generat ni desplegat**.
- Infraestructura en PR però **NO EXECUTADA**: `web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql`; SQL de diagnosi només SELECT a `web/database/diagnostics/`. Flags exclusius `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED` i `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED`, tots dos **OFF per defecte**, addicionals als gates generals.
- **PASS offline PHP 8.4.24 amb blobs GH:** prova comercial **51/51**, mysqli simulat **36/36**, validador d'intenció SIF **15/15**, lector PDO estricte **11/11**, allocator de fraccions SIF **20/20**; smoke de política SIF **13/13** en tall anterior. Revisió estàtica del contracte WEB/DDL/SIF **74/74** i recorregut PAY/intent/factura **24/24**, separats explícitament de les execucions PHP. [Evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-16-uc020c-offline-php.md).
- **NO EXECUTAT:** test PDO + builder de factura complet en checkout natiu, Node de la suite completa, MySQL/dues sessions, HTTP/SMTP, Redsys, AEAT, DEV/PRE E2E. El CI del repositori ha informat `failure` amb `steps=[]`; no atribuir-ho a una prova executada.
- **PENDENT DE DECISIÓ:** `PERCENTATGE`, precedència/compatibilitat `TIPUS=15`, acumulacions. #963 és propietària del PriceGuard i de la UI; defecte de divergència traslladat a la seva PR. Sense autorització expressa no fer merge, migració BD, FTP, desplegament ni canviar flags.

- [Consumidor SIF del snapshot ACUM=1 i guard final de dues reduccions (17/10)](2026-10-17-uc020cd-sif-consum-prova-composta.md): **implementat en la PR #978, no a main**. Dos SELECT estrictes WEB, validació de prova composta, flag PAY independent OFF i línies fiscals separades; **24 PASS estàtics V8**. Tres suites PHP noves/preparades; MySQL, PHP natiu, Redsys/PAY, fraccions reals i AEAT **NO EXECUTATS**. Dependència de claim ACUM1/WEB de #1052/#967 i d'UI #963.
