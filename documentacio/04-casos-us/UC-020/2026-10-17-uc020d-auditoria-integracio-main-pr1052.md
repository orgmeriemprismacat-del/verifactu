# UC-020d — auditoria de consolidació creuada i frontera fiscal (17/10/2026)

**Estat:** PARCIAL, NO-GO. Auditoria d'aquest torn; cap merge, desplegament, FTP, DDL/DML, flag o escriptura fiscal. Aquesta fitxa **no certifica** el HEAD de producció.

## Baselines i titularitat

- Repositori: orgmeriemprismacat-del/verifactu.
- Main verificat: 489c2bcff4a1dae1b95c369c171e817f199a1142.
- #1052 DRAFT, branca integration/uc020d-main-forwardport-20261017; HEAD inicial revisat: e20cd7ae22935c6fd1fa93dc03c05e56fa688df9. Merge-base amb main: 8f3fcab39b89dcd67d9331b82b5fee90eb886b8e. Abans d'aquest increment: 117 commits per davant i 35 per darrere. **No incorporat a main.**
- Els 35 commits de main posteriors al merge-base només coincidien en **sif/config/pay-domain-deployment.json** amb els fitxers canviats per #1052 (comparació de noms, no merge simulat). Manifest: reconciliació additiva imprescindible, repetida al moment d'integrar; preservar UC019/020c i altres propietaris.
- Origen especialitzat: #967 (claim), #953 (preview trobada), #956 (auditoria read-only). #1052 n'ha adaptat components sense substituir el writer i el manifest actuals de main.
- Document personal de #957: PR tancada sense merge propi, però web/inc/PersonalPromotionPreview.php **sí que existeix a main**; no traslladar-lo de nou.
- Dependència paral·lela #978 (UC020c, ACUM i temporal), #963 (selecció/preview de preus) i #1060/#1076 (UC019 i unions de manifest): no crear guard ni writer competidors.

## Recorregut verificat a nivell de fonts

1. Frontend del curs: previsualització personal per web/ajax/obtenirDadesPromo.php + web/inc/PersonalPromotionPreview.php (main); de trobades per web/ajax/obtenirCodisPromo.php + web/inc/MeetingPromotionPreview.php (#1052), GET només lectura, no-store, filtratge per curs/edició i rellotge Madrid.
2. POST web/ajax/enviarInscripcio.php: control d'origen i tipus, refusar simultaneïtat UNIQUE/MEETING; UC107 reconeix reintents i pren el mutex acadèmic. Amb el pricing desactivat no es permet recórrer al preu promocional del navegador.
3. CourseRegistrationPriceGuard (WEB) consulta preu, dret ordinari i promocions; exigeix cèntims i document/curs/edició/vigència/titular servidor, compara pressupost del navegador i denega net zero o cap descompte. Per a code UNIQUE, CourseRegistrationPromotionGuard construeix fingerprint de fila; per MEETING valida fila i límit temporal. Les comprovacions InnoDB i snapshot de zero files precedeixen IDPAG i SMTP.
4. WEB exigeix WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=1; si no, retorna conflicte abans de reservar IDPAG. A la transacció de matrícula bloqueja curs amb identitat ID_CURS, preu, code UNIQUE FOR UPDATE + UPDATE USED=1 condicional, inscripcions i snapshot de preu amb ID_INSC/IDPAG. MEETING reutilitzable es revalida sota FOR SHARE. Es fa commit conjunt; errors provoquen rollback/mutex i resposta neutra, no reclamació automàtica.
5. UC106/107 manté matrícula impagada i journal: Redsys KO/abandonament **no** autoritza tornar USED=0. Recuperació pel mateix IDPAG/matrícula, amb supervisió de Secretaria. Un correu de recuperació previ a la transacció no és reversible; els errors tardans han d'anar a revisió.
6. PAY/SIF a main: LegacyCourseSnapshotRepository només llegeix course_enrollment_pricing_snapshot quan SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1; verifica ID_INSC, IDPAG, A_PAGAR i BASE-DISCOUNT=NET. LegacyCourseInvoicePayloadBuilder converteix el descompte verificat a imports fiscals i el servei Redsys d'UC003/UC014 en fa el consum. No és prova de factura ni de cobrament real. Visibilitat del codi al PDF pendent de decisió.
7. Diagnòstic read-only de #956 portat a #1052: script CLI no productiu, transacció SELECT-only, només recomptes anònims de codis usats, snapshots orfes/duplicats, desajustos de preu/IDPAG i matrícules impagades. **Mai** allibera o recicla codes.

## Comparació selectiva ORIGINAL → CODI-DRIVE → CANÒNIC

| Fitxer / família | Comparació i classificació |
| --- | --- |
| ajax/enviarInscripcio.php | Original blob 2c730d9193ff36b698d341e329a8f77273e3f089, codi-drive blob 8bbb14c764ca4e576ef5da61812e7a3775a5c970; canònic #1052 blob aa59303c5eca2e914b8fcbbe4fb631feb5162018: **ADAPTAT en branca**, writer UC106/107 preservat, no restaurar legacy |
| ajax/obtenirCodisPromo.php | Codi-drive/original blob 89a7788773248f5b717df682ee159339ef5ad26a; main blob ef1bca7bc4c567a5c64de909a6338e138545d83d; #1052 ba7e2623c9902dd76aa278206a1a19b9f6e44c21: **ADAPTAT en branca** per Madrid/no-store/fail closed |
| ajax/obtenirDadesPromo.php + PersonalPromotionPreview.php | **JA CONSOLIDAT A MAIN** (preview privat de #957 recuperat en integracions posteriors), no promocionar codi-drive |
| inc/CourseRegistrationPriceGuard.php i CourseRegistrationPromotionGuard.php | Main blobs 3dc27599f0ef36c5830e4c7a364e0f57ad710d3f / 1fde33b90f89461e355f54431c254404bd96ab40; #1052 ec31a7e5adb08c645cb16f4a0ae389995c11e782 / 59db3d73bb43a7320040e8803a6eddd37780f344: **ADAPTATS EN BRANCA** amb bloquejos i fingerprint |
| inc/CoursePromotionClaimFingerprint.php, MeetingPromotionPreview.php, CoursePromotionMailDescription.php, CoursePromotionClaimAudit.php | **NOUS CANÒNICS EN BRANCA #1052**, no existeix implementació aprovada equivalent a codi-drive |
| web/templates/inscripcions/enviamentInscripcioCurt.php | Origen codi-drive blob 116ed6e44fe5e00aa16685037e8d0046f7873f0e; **ADAPTAT EN BRANCA**, conserva descripció import / preu final en correu |
| sif/src/Repository/LegacyCourseSnapshotRepository.php + sif/src/Service/LegacyCourseInvoicePayloadBuilder.php | **JA CONSOLIDATS A MAIN**, blobs faaace012a7b89fd6a694b4f941f38a01ba13a09 / 84e74296781706bf9a029667448b5d601957c046; activació i dades reals NO PROVADES |
| sif/config/pay-domain-deployment.json | **PENDENT DE RECONCILIACIÓ**, escrit per diversos fronts; preservar la unió additiva, no fer cherry-pick del manifest de #967 |
| Preflights read-only, suite d'UC020d i workflow | **PENDENTS DE PROMOCIÓ** fins integrar #1052; cap SQL executat sobre BD |
| Promocions històriques amb #, codis duplicats, promocions ACUM1 combinades | **PENDENT DE DECISIÓ / DEPENDÈNCIA DE CODI**, no copiar vies legacy per fer-les passar |

Les diferències d'origen són context històric, **no** un defecte per si mateixes.

## Decisió de base ACUM, SUPERADA PARCIALMENT

La formulació antiga de #1052 segons la qual ACUM=1 «no estava implementat a l'esquema original» continua sent certa com a límit de codi, **però està SUPERADA PARCIALMENT com a regla funcional** per DEC-UC020C-2026-10-17-02, publicada exclusivament a la branca #978.

- ACUM=1: codi sobre el net després d'altres descomptes. Exemple 100 € −20 %−10 % sobre 80 € = **72 €**.
- ACUM=0: codi sobre preu base, substituint el descompte anterior. Exemple 100 € −10 % = **90 €**, amb reconfirmació si abans s'havien mostrat 80 €.
- descomptes.TIPUS=15 és una categoria, no un percentatge; selecció/precedència pendent al propietari #963.
- #978 aporta CoursePromotionSequentialQuote.php **pur**, no claim ni snapshot fiscal conjunt. #1052 rebutja encara regularDiscountType diferent de zero i ACUM diferent de zero: comportament **fail-closed**, però funcionalitat acumulada **ABSENT DEL RECORREGUT OPERATIU**.
- NO relaxar aquest guard fins a disposar de fingerprint conjunt, claim atòmic, dues components congelades, línies fiscals/fraccionaments amb conciliació i proves MySQL+SIF. #978/#967/#963 són propietaris; #1052 no ha de duplicar el seu codi.

## Increment executable sense competència

- Nou test web/tests/uc020d_web_sif_fiscal_boundary_contract_test.cjs: **17 invariants estructurals** de flags independents WEB/SIF, prefix de transacció, claims/snapshot, procedència fiscal, imports, sense alliberament automàtic i ACUM temporalment bloquejat.
- Registrat a .github/workflows/uc020d-forwardport-pure.yml (no canvi al workflow d'altres UC).
- **PASS 17/17** executat en V8 amb codi de test exacte de GitHub i mock explícit de node:fs/node:path/node:assert sobre blobs GitHub exactes, NO Node sobre checkout físic, NO prova funcional ni entorn.
- El runner existent web/tests/run-uc020d-pure.php declara **438 assertions esperades**: **NO EXECUTAT ÍNTEGRAMENT EN AQUEST TORN**. Cap PASS històric s'ha traslladat al nou HEAD automàticament.
- Revisió estàtica dels fragments de WEB i SIF: fonts enumerades; PHP lint real dels fitxers de producció, suite MySQL de 2 sessions, HTTP/SMTP, Redsys, PAY, AEAT, PDF, flags, migracions i paquet real **NO EXECUTAT**.
- El nou test serveix de regressió de frontera, no substitueix el propietari del càlcul acumulat ni els tests funcionals pendents.

## Pendents i proves posteriors (NO-GO)

1. Reconciliar manifest de #1052 amb main, #978, #1060 i altres PR propietàries abans del merge. Repassar SHA HEAD i compare del moment.
2. Integrar fórmula ACUM aprovada amb preu temporal, quote i fingerprint, claim, snapshot multicomponent i lector fiscal. Evitar preus inventats, descomptes dobles en fraccionaments i retrocessos automàtics.
3. Decidir representació i elegibilitat dels codis històrics amb # i col·lisions, cancel·lacions/canvis definitius i alliberament manual; verificar visibilitat personal del codi a PDF, i circuit de net zero.
4. Revisar DDL real i InnoDB/RR per curs/preu/promocions/trobades/inscripcions/snapshot, constraints PK/índexs i dades de l'entorn **amb permís específic**. No aplicar cap migració des d'aquesta auditoria.
5. Executar conjuntament PHP, Node, MySQL descartable + dues sessions, HTTP de formularis (inclosa privadesa), SMTP sink i recuperació UC106/107; després Redsys sandbox → PAY/SIF línies fiscals → PDF/QR/AEAT en DEV/PRE autoritzats.
6. Només amb evidències i decisions aprovades valorar GO. PR oberta, checks estructurals o doc complet **NO** equival a UC implementada/acceptada/desplegada.

**Fonts històriques:** documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md i les fitxes/UML originals (no modificades). Els dossiers de #967/#953/#956 i els talls previs de #1052 es conserven: **SUPERATS PARCIALMENT** pel forward-port i les decisions posteriors, mai eliminats.

## Estat de GitHub Actions del HEAD auditat després del commit documental

- HEAD de #1052 verificat en aquesta consulta: ae64e79469572a686cce73b71711878ddb242054; main es manté a 489c2bcff4a1dae1b95c369c171e817f199a1142.
- Run #39010076658, workflow 'UC020d forward-port pure checks': **failure**. Job #117330581687 ('UC020d offline only') també **failure**, però la consulta detallada torna **0 steps**. No hi ha constància de cap lint/test que hagi arribat a executar-se en aquest run: **no atribuir el failure a una prova de codi fallida**, ni convertir el PASS estructural V8 local en un PASS de CI.
- La suite PHP del checkout, Node nadiu, GitHub Actions amb passos, MySQL i integració E2E continuen **NO EXECUTATS / NO ACREDITATS EN AQUEST TALL**. Cal una execució CI amb passos i logs visibles abans de declarar el gate resolt.

## Addenda de codi 17/10/2026 — ACUM=1 sense cap altre descompte (IMPLEMENTAT EN BRANCA)

**SUPERADA PARCIALMENT** la fotografia anterior «#1052 rebutja sempre ACUM diferent de zero». Aquesta afirmació només continua vigent per a la **combinació** amb una reducció preexistent, no per a l'aplicació d'un codi únic.

DEC-UC020C-2026-10-17-02, font propietària #978 (encara NO integrada a main), aprova que ACUM=1 calculi la promoció sobre el net existent. Si no existeix cap altre descompte, aquest net és exactament `preu.IMPORT`; no hi ha dues components fiscals. Per això s'ha implementat **a #1052** el cas estricte d'únic codi sense alterar el contracte de snapshot existent:

- `CourseRegistrationPromotionGuard::validate()` **continua rebutjant** `regularDiscountType !== 0` o UNIQUE+MEETING, de manera que no s'activa stacking.
- `singleCodeAccumulation()` admet només els valors de servidor 0/1 (enter o text MySQL canònic); `NULL`, `2`, `01`, floats, booleans i arrays continuen denegats.
- `fromUnique()` emet `acum` enter capturat del registre WEB dins el resultat validat i manté fingerprint SHA-256 amb la columna `ACUM`.
- `claimUnique()` exigeix aquest `acum` tipat, rellegeix sota `FOR UPDATE`, comprova que la fila no ha canviat, i fa `UPDATE USED=1 ... AND ACUM = ?` amb `bind_param('isi')` a la **mateixa transacció** de matrícula i snapshot. No fa `USED=0` després de KO ni introdueix cap dret nou.
- Els imports de l'alta i snapshot continuen derivats de `preu.IMPORT` i de la regla de la BD, no de paràmetres promocionals POST. Amb base 100,00 € i codi 10%: net 90,00 € tant en ACUM=0 com en ACUM=1 **quan no hi ha cap altre descompte**.

**Evidència executada en aquesta represa:**

- `web/tests/uc020d_single_coupon_acum_pure_test.php` (blob Git `33b36e6cb629853e843211900b2a361b3dfcf216`), copiat **idèntic per git hash-object** al laboratori PHP 8.4.24: `php -n -l` PASS i **16/16 PASS**. Només s'ha executat el mètode pur exacte dins d'una classe aïllada; no és una càrrega nativa de tot el guard ni un POST.
- `web/tests/uc020d_base_tariff_wiring_contract_test.cjs`: **27/27 PASS V8 estructurals** amb el JS versionat i fonts GitHub exactes, `node:fs/path/assert` simulats.
- `web/tests/uc020d_web_sif_fiscal_boundary_contract_test.cjs`: **18/18 PASS V8 estructurals** sobre fonts reals, sense MySQL ni PAY.
- `web/tests/course_registration_promotion_mysql_test.php` ara prepara (no executa) proves d'un codi ACUM1 sol, snapshot, ACUM canviat abans del claim, combinació temporal rebutjada i entrada de tipus no fiable.
- `web/tests/run-uc020d-pure.php` declara ara **454 asserts previstos**, NO EXECUTATS íntegrament. S'ha actualitzat el workflow per lint del test nou; els jobs CI històrics sense passos no acrediten cap execució.

**Límit molt important:** ACUM=1 **amb un descompte previ** encara no està connectat. Els components `CourseTemporalStackedEvidence/Enrollment` i els lectors SIF existeixen al HEAD de #978, no a #1052 ni a main; el writer de #1052 no invoca `insertPair` i el lector fiscal de #978 no encaminava encara el snapshot de dues components. El guard fiscal de #978 rebutja `components` sense verificació d'origen. Aquesta denegació és una mesura de seguretat que cal preservar fins a completar el contracte autenticat, els tests i la qualificació d'entorn.

**Accions fora de l'abast d'aquesta addenda:** no s'han modificat #978/#963/#967, ni s'ha fet merge/rebase, FTP, DDL, canvi de flags, execució de MySQL o cobrament/factura real. UC-020d continua PARCIAL / NO-GO.

## Addenda de reconciliació del manifest WEB/PAY i gate d'integració (17/10/2026)

**Baseline revisada de nou:** main `489c2bcff4a1dae1b95c369c171e817f199a1142`. Manifest de main `sif/config/pay-domain-deployment.json@e6b186ac5b8b29cd1407a4067e5960b6feae0068`, inventari **904 SIF / 124 WEB / 653 WEB runtime**. Manifest de #1052 `@d82b74382c824fe5681e01c259473331112f9501`, **900 SIF / 124 WEB / 653 WEB runtime**. Cap entrada duplicada. No és segur reemplaçar el manifest de main pel de #1052: li falten 4 SIF i 3 WEB runtime **ja integrats** a main, tots set absents també del checkout antic de la branca. En canvi, #1052 conté 3 helpers WEB propis que main encara no conté.

Dependències ja integrades que cal preservar al cutover, sense competir amb UC019:

- SIF: `src/Service/UsocDeniedPrismaStudentDecisionPolicy.php`, `UsocPrismaStudentCheckoutStatePolicy.php`, `UsocDeniedOrdinaryPricePolicy.php`, `UsocDeniedOfferCheckoutProof.php`.
- WEB runtime: `inc/Uc019AffiliateEnrollmentPriceFreeze.php`, `Uc019DeniedOfferConsentPolicy.php`, `Uc019DeniedWebOfferGuard.php`.
- Extras del lot #1052: `inc/CoursePromotionClaimFingerprint.php`, `MeetingPromotionPreview.php`, `CoursePromotionMailDescription.php`.

La branca #978, encara no fusionada, té **altres dependències temporals**: 6 helpers runtime WEB i 7 fonts SIF, incloent `CoursePromotionSequentialQuote`, `CourseTemporalStackedEvidence`, `CourseTemporalStackedSnapshotEnrollment`, `TemporalCourseStackedSnapshotReader/Policy` i `TemporalCourseInvoiceSnapshotGuard`. No fer servir aquest manifest com a font que substitueixi main. El resultat final ha de ser una **unió selectiva de fonts exactes, dependències reals i entries sense duplicats**, després de revalidar i incorporar els fronts propietaris.

**Increment executable de qualitat, sense tocar els altres fronts:**

- `web/tests/uc020d_stacked_integration_release_gate.cjs`: CLI **read-only**, mode per defecte diagnòstic i `--require-integrated` amb exit 2 quan falta el contracte de codi. No executa DDL, cobrament o factura ni activa flags. Distingeix fonts de #978, DEC pendent de promoció, `claimUnique`/doble snapshot, encaminament del lector PAY, guard fiscal de `components` i l'inventari ja integrat de main.
- `web/tests/uc020d_stacked_integration_release_gate_test.cjs`: **17/17 PASS V8 estructurals** sobre els dos JS exactes de GitHub amb require/assert simulat, inclosa una fallada inicial de fixture (sobreescrivia la prova del guard fiscal) reproduïda i corregida. No és Node real en checkout.
- Workflow `.github/workflows/uc020d-forwardport-pure.yml` inclou la fixture i l'auditoria per defecte (sense estricta, perquè el codi encara està incomplet). Un resultat en CI sense passos no és PASS.
- El diagnòstic estátic sobre #1052 retorna `code_ready=false`, **17 fonts propietàries/de decisió/tests encara no presents** i bloquejos de wiring (CAS doble, lector/guard SIF, manifest propi i 7 dependències de main). Aquest recompte no prova l'absència de funcionalitat en altres PR: localitza precisament què s'ha de reconciliar.
- Mode estricte no és un certificat operatiu: encara amb `code_ready=true` la sortida declara sempre `environment_verified=false` i `flags_activated=false`. Concurrència MySQL, Redsys/PAY, factura/fraccions, SMTP/AEAT i empaquetat físic continuen gates independents.

**No s'ha efectuat cap merge/rebase, force, FTP, migració o flag.** No es promouen els 7 fitxers d'UC019 separadament a la branca antiga sense revisar el seu arbre de dependències; main n'és el propietari canònic. El test serveix per impedir un fals GO i preparar un forward-port final coherent.

## Revalidació posterior del main viu — SUPERADA PARCIALMENT la fotografia @489c2bc

Main ha avançat mentre aquest front treballava: **`66495067d3dc8b65868de3b5e1a017ceb46eca06`**. La base de la PR #1052 continua divergit de `8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`; en aquesta reconsulta hi havia **139 commits per davant i 170 per darrere**, amb `mergeable=false`. Això **no** vol dir que el codi UC020d estigui incorporat: `CourseRegistrationPromotionGuard.php` de main continua amb blob `1fde33b90f89461e355f54431c254404bd96ab40`, anterior al nou cas d'ACUM1 sol.

**Manifest main actual** `ec313701ccb289f3f2db05cade8525830b56fbe8`: 908 SIF / 124 WEB / 653 WEB-runtime; manifest del PR `d82b74382c824fe5681e01c259473331112f9501`: 900 SIF / 124 WEB / 653 WEB-runtime. S'han integrat quatre dependències fiscals SIF addicionals a main:

- `src/Aeat/AeatRecipientCountryCatalog.php`
- `src/Service/FiscalRecipientIdentificationBoundary.php`
- `src/Service/FiscalTextXmlGuard.php`
- `src/Service/SpanishNifControlDiagnostic.php`

**La dada anterior «7 dependències de main absents» queda SUPERADA PARCIALMENT**: ara són **11**, de les quals 8 són SIF i 3 WEB. Continuen les tres entrades pròpies de #1052 que main encara no té. S'ha actualitzat el gate de paquet amb el baseline #66495067. El conjunt de 11 no autoritza copiar fitxers sense dependències ni colar versions anteriors del fiscal; el futur candidat ha de preservar el codi main complet del tall d'integració.

**Canvis integrats per altres fronts confirmats:** la PR #1076 / UC-019 consta a main; UC-107/106 també han avançat. Les 11 dependències no són funcionalitat absent a main; només **absents a la branca antiga #1052**, que no es pot tractar com a paquet desplegable autònom. #978 continua sense merge; consultar el seu HEAD abans de transportar la prova de dues components.

**No s'ha fet merge, rebase, force, FTP, DDL ni activacions**. Les proves de checkout MySQL, pagaments, factures i LIVE continuen diferides, no qualificades.


## Re-auditoria de codi i packaging · 17/10/2026, tall `main@e61fb18b`

**SUPERADA PARCIALMENT tota afirmació precedent «ACUM amb descompte temporal encara no cablejat»**: ara existeix una implementació *candidata* a la branca #1052. **No es considera integrada a main, validada a hosting ni desplegada.** Main revisat `e61fb18b00840cf59219fb6d20077e73304e186c`, #1052 en DRAFT i no mergeable en la darrera consulta; #978 segueix propietària de la prova temporal i el seu guard fiscal. La decisió funcional original `DEC-UC020C-2026-10-17-02.md`, blob `e4f8d67a837febb5a8ec2193986eb5d3e5b61a20`, s'ha indexat **additivament** al registre de decisions de la #1052, sense substituir el registre de main ni atribuir l'acord a cap agent.

### Traça concreta ara implementada EN BRANCA

- **UI/preview:** `PersonalPromotionPreview.php` consulta `ACUM` sense mostrar el DNI; un codi acumulable només es mostra quan tres flags WEB explícits valen 1. `mostrarInscripcions.min.js` obté la tarifa temporal de `calcularPreu.php`, rebutja TIPUS15/USOC/AP com a stack, invalida respostes AJAX tardanes i calcula 100→80→72 en cèntims. La UI només previsualitza: ni titularitat ni preu de POST constitueixen autorització.
- **Pre-IDPAG:** `CourseRegistrationPriceGuard.php` verifica preu original, tipus temporal, `CourseTemporalPromotionEnrollment::selectedProof`, preflight de taules InnoDB i snapshot i regla de la fila `promocions` via `CourseTemporalStackedCheckoutPlan::quote`. Denega flags OFF, modalitats incompatibles, zero net i el canvi d'import sense reconfirmació.
- **Dins UC107:** `web/ajax/enviarInscripcio.php` torna a verificar la prova temporal amb `FOR UPDATE`, vincle curs→tarifa i fila personal del codi sota lock, full fingerprint inclòs `ACUM`, i fa `UPDATE USED=1 ... AND ACUM=?`. En la mateixa transacció que `inscripcions`, `CourseTemporalStackedSnapshotEnrollment::insertPair` congela dues files comercials immutables; qualsevol fallada surt al rollback general. No hi ha `USED=0` automàtic després d'un Redsys KO i no s'interpreta matrícula impagada com a dret de cobrament.
- **PAY/SIF:** `LegacyCourseSnapshotRepository` llegeix dos snapshots WEB per `ID_INSC` únic i valida IDPAG, regla temporal, hash de quote i composite. `TemporalCourseInvoiceSnapshotGuard` exigeix dues components ordenades, cèntims exactes, import total, percentatges/identitats coherents, flag SIF propi, fraccions amb `contract_total/paid_before` i denega un origen fiscal «blanquejat» per reetiquetatge de `TIPUS_DESC`/origen. Builder i splitter conserven línies negatives independents, no una factura neta sense justificació.
- **Matís important:** `ACUM=0` només conserva la via de codi no acumulat/sobre tarifa original. Substitució d'un temporal anterior que pugés la quota visual de 80→90 requereix reconfirmació expressa i no entra per cap bypass de `TIPUS_DESC` immutable. Històrics `#`, duplicats, alliberament USED, TYPE15 i visibilitat fiscal del codi segueixen sense ampliar-se implícitament.

### Verificació real del paquet, distinta del gate estructural

La primera revisió del manifest de 1.702 entrades semblava `code_ready=true`, però la inspecció de **tot l'arbre GitHub recursiu**, sense truncament, al HEAD `e15f8561c6938ab96fc6f31cd254ed002cef14dc` va trobar **10 fonts absents** (9 SIF i 1 WEB) que un deploy incomplet hauria omès silenciosament:

`sif/scripts/process-usoc-secretary-notifications.php`; vuit serveis SIF `UsocSecretaryDenialOffer`, `UsocSecretaryLegacyWriter`, `UsocSecretaryNoticeDeliverySource`, `UsocSecretaryNotificationPlan`, `UsocSecretaryNotificationService`, `UsocSecretaryPaymentAccessService`, `UsocSecretaryValidationService`, `RedsysGenericIntentSourceGuard`; i `web/inc/Uc106VerifiedCampusAccess.php`.

Tots deu han estat **promocionats sense modificació, amb els blobs exactes de main**, per conservar dependències aprovades de propietaris aliens. Relectura després dels commits al HEAD `32a2204c7d98fedbf267bbe4f4f64e2613093055`: git tree `truncated=false`, **915/915 SIF, 124/124 WEB, 663/663 WEB-runtime**, sense entrades repetides, ni absents. Això valida **existència i referència de packaging**, no binaris/versions instal·lades o funcionament de dependències entre elles.

Per evitar un fals positiu futur, `web/tests/uc020d_stacked_integration_release_gate.cjs` valida ara **tots** els path del manifest, impedeix `../`, duplicats i fonts inexistents amb `RELEASE_MANIFEST_SOURCE_ABSENT`; `uc020d_stacked_integration_release_gate_test.cjs` **20/20 proves negatives/positives PASS** en V8 sobre els blobs versionats i amb `fs/assert` simulats. `.github/workflows/uc020d-forwardport-pure.yml` usa ara `--require-integrated`. Execució del gate `inspect` contra **un git tree real i fonts exactes** del commit `6eae606de2b6b0b10c02f62aff7818e616fb9f43`: `code_ready=true`, zero `missing_sources`, zero `blockers`, **`environment_verified=false` / `flags_activated=false`**.

### Proves PHP realment executades, i què demostren

En un subconjunt PHP 8.4.24 **reconstruït localment des de contingut GitHub i comparat byte a byte amb `git hash-object`**, no en el checkout sencer ni amb connexió MySQL:

| Suite exacta | Blob GitHub del test | PASS natius | Àmbit |
|---|---|---:|---|
| `web/tests/uc020d_personal_acum_preview_pure_test.php` | `15e4fd135b347b049df52b21f0d950acd08e902f` | **16/16** | privadesa i flags del preview, helper `043e22889f13969b5a4af78f8789686bf892b43e` |
| `web/tests/uc020c_sequential_quote_offline_test.php` | `030a10e1f75d6be1e3bb9bcb72f79c6c14768f00` | **4.255/4.255** | cèntims exactes, percentatges, ACUM0/1, imports fixos i propietats; helper `f6741feec6675bfd846b310fa14b742205ae68d6` |
| `sif/tests/Offline/Uc020cStackedFiscalGuardOfflineTest.php` | `a08f58d7562e3f98fe35e11a58f89d5979092831` | **47/47** | guard real, dues components i fraccions, flags, alteració de dades, SifException `666b776e462322f5112b52908a178e9a026cc979`, guard `ae20fe6b2472affa0a823ba5fca2032e2852843b` |

**TOTAL 4.318 assercions PHP natives PASS**, i 6 lints PHP -n PASS. Són proves **pures i de guard de dades sintètiques**; no s'executa `CourseRegistrationPriceGuard::validate` contra MYSQL real, ni el POST HTTP, lock de dues sessions, SMTP real, callback Redsys, ledger, fraccions fiscals d'una factura real, AEAT, PDF, triggers, ni `php web/tests/run-uc020d-pure.php` en un checkout complet. Distingir-les de `20/20 PASS V8` estructurals i dels tests E2E diferits. GitHub Actions sovint informa `failure` amb `steps=[]` i **no equival a proves PHP fallides o superades**.

### Bloquejos que sí que persisteixen

**NO-GO operatiu** fins a: adaptar la PR #1052 divergent sobre un **main actualitzat**, reconciliar el registre de decisions complet (no sobreescriure'ns), executar `php -l` de les peces PHP de checkout, suites offline íntegres i proves MySQL8/DLL, transaccions i dues sessions, browser/HTTP/CSRF, logs SMTP test, Redsys sandbox i pas PAY/SIF/AEAT fiscal verificat, auditar DDL triggers i permisos d'immobilitat. L'ACUM0 substitutiu sobre oferta temporal i TIPUS15 tenen encara condicions funcionals addicionals. Tots els flags WEB i SIF continuen per defecte **OFF**. **No merge, FTP, migració, cobraments o factures reals.**
