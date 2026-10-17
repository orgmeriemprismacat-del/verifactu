# UC-020d · Evidència del forward-port offline (17/10/2026)

**Branca:** `integration/uc020d-main-forwardport-20261017` · **PR:** #1052 (DRAFT) · **baseline main:** `8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`. Aquest informe **no acredita MySQL, HTTP, SIF, Redsys ni desplegament**.

## Execució local real, mètodes aïllats

Entorn de validació independent: `PHP 8.4.24 CLI`, `php -n` (extensions de base de dades desactivades), `Node v22.16.0` disponible. S'han reescrit només els **dos mètodes purs nous** amb els mateixos cossos que s'han incorporat a les classes versionades, en una còpia local temporal; la prova **no** carrega les classes completes ni el checkout GitHub. Aquest fet limita l'abast de l'evidència.

- `CourseRegistrationPromotionGuard::assertCourseBindingFields()`: **16/16 PASS**, incloent prova de tarifes, hores, estat acadèmic, nulls, fonts MySQL de tipus string/int, falta de prova i coercions insegures.
- `CourseRegistrationDevActivation::promoBlockedByPricingRollback()`: **10/10 PASS**, incloent codis personals/trobades, pricing OFF, camps arrays/null i absència de promoció.
- `php -n -l` de les còpies mínimes i del runner temporal: **PASS**. No s'ha executat `php -l` dels PHP complets ni un test que obri `mysqli`.
- La suite antiga #967 de **128 casos purs** està portatada i el nou runner versionat declara **154 casos**, però no s'ha pogut executar íntegrament en aquest checkout. Els PASS històrics de #967/#953/#956 conserven els SHA indicats als dossiers originals: **no els atribuïm a l'HEAD de #1052**.

## Revisió estructural sobre els fitxers reals de GitHub

- **19/19 PASS de comparació estàtica** de `web/inc/CourseRegistrationPriceGuard.php`, `web/inc/CourseRegistrationPromotionGuard.php`, `web/inc/CourseRegistrationDevActivation.php`, `web/ajax/enviarInscripcio.php`, `web/ajax/obtenirCodisPromo.php` i el manifest. Inclou revalidació acadèmica dins de transacció, exclusió de promoció amb pricing OFF abans d'IDPAG i retenció del fallback AP de main. És una comprovació de contingut, no execució PHP/Node del checkout.
- **14/14 dependències WEB/PAY verificades al GitHub**: paths efectivament presents a la branca i declarats exactament una vegada al manifest, inclosos fingerprint i preview trobades. No s'ha generat el paquet físic.
- Preflight `web/database/preflight/2026_10_17_uc020d_course_binding_readonly.sql`: quatre consultes de metadades/agrupats; **no executades contra MySQL**.
- Tests destructius de MySQL `course_registration_promotion_mysql_test.php` i `uc020d_claim_two_connections_mysql_test.php` han estat ampliats amb la taula `curs`, mutacions simultànies de `ID_PREU/HORES/ESTAT`, bloqueig compartit MEETING i reclamació UNIQUE. **No executats**; requereixen schema buit amb nom permès i opt-in específic.

## CI del PR — no atribuir errors funcionals

GitHub Actions al commit `ffac942c5da38da617888c86689973f85526bf1f` va crear el run `38979470519` (**UC020d forward-port pure checks**) amb conclusió `failure`. El job `117236671231`, `UC020d offline only`, retorna **`steps=[]`**. Per tant, no s'han executat el checkout, lint, PHP tests ni Node tests. **CI: NO VERIFICABLE / NO EXECUTAT**, no un test FAIL acreditat. Altres workflows del mateix head presenten el mateix patró. No s'ha fet retry que impliqui costos sense evidència d'un runner disponible.

## Pendents agrupats per autorització

1. **Proves automatitzades sense dades sensibles, quan el runner funcioni:** lint PHP complet, runner 154, preview 10, audit read-only pur, tests Node, creació de paquet temporal.
2. **MySQL 8 descartable i autoritzat:** `curs`, `preu`, `promocions`, `trobades`, snapshot, doble sessió, `FOR SHARE`/UPDATE, gap locks amb aïllament, rollback, col·lacions i efectes de bloqueig. No usar WEB-DEV/PRE/PROD amb suites destructives.
3. **DEV/PRE coordinat:** HTTP, auth/privadesa, SMTP sink/redirect, Redsys sandbox, SIF snapshot→factura, flags, integritat i auditoria. No s'han executat DDL, flags, FTP o publicacions.
4. **Decisions comercials/fiscals pendents:** codis `#` històrics i ambigüitats, alliberament manual després de baixa/TPV KO, visibilitat de codi en PDF.

**Resultat:** PROVAT parcialment aïllat; implementació en branca; **NO VERIFICAT EN ENTORN**; **NO DESPLEGAT**. Mai fer GO simplement perquè la PR sigui `mergeable`.


## Addenda verificada al HEAD `bfe8b74a23357e83673e442ea73b49aed154f027` — 17/10/2026

**Supera parcialment** el recompte anterior 16/16 i 154 tests esperats; el nou control incorpora la identitat física original `ID_CURS` a la fila de curs bloquejada.

### PHP 8.4.24 local real amb `-n`

| Test | Font exacta / classe | Estat |
| --- | --- | --- |
| `uc020d_course_binding_pure_test.php` | Blob `9088e065eb6927d2c687acc4674fe7bcfcf57427` **idèntic al fitxer executat**, amb còpia aïllada del mètode `assertCourseBindingFields` del guard actual | **20/20 PASS** |
| `uc020d_atomic_coupon_fingerprint_test.php` | Blob `f0fc8e3d2bd260f8ecb354ebcf02123058ff561f`; classe completa `CoursePromotionClaimFingerprint.php@133cccc06099b726816b802cb5e5f01d4801b94d` | **24/24 PASS** |
| `uc020d_pricing_rollback_pure_test.php` | Blob `7c16f302a1dcf2b8e02df0eaa4587a8ca0b8bfa3`; classe completa `CourseRegistrationDevActivation.php@2162de8109bf4096112dc798bf18289e35ca23fc` | **10/10 PASS** |
| `uc117_meeting_promotion_preview_test.php` | Blob `b5a375bbc18cfa182fb4fd785f5899e9275ce9ce`; classe completa `MeetingPromotionPreview.php@341fb01574170b2dfed72e61010948508168ccde` | **10/10 PASS** |

**Total nou d'execució offline local:** **64/64 PHP PASS**, amb `php -n -l` PASS als fitxers executats. No s'ha executat la classe completa `CourseRegistrationPromotionGuard.php`, el writer WEB ni cap connexió `mysqli`. La prova d'`ID_CURS` utilitza la funció pura copiada, no tot el guard.

### Contractes JavaScript exactes de GitHub sota V8 aïllat

S'ha executat **el text exacte** dels sis scripts versionats amb imports `node:fs`, `node:path`, `node:assert/strict` substituïts per dobles que llegeixen els continguts exactes dels blobs Github actuals. No és `node` sobre un checkout del repositori ni una simulació de MySQL:

- `uc020d_main_forwardport_contract_test.cjs@ddbf0e90a242c231b4d42b46923267ac5f24ffc1` → **20/20 PASS**.
- `uc020d_enrollment_transaction_contract_test.cjs@58ed9c215fcd4b109ef8a03a05e8834e26c26115` → **16/16 PASS**.
- `uc020d_base_tariff_wiring_contract_test.cjs@0ea655333000aa1c20d86a1241ca0b260b8b7390` → **26/26 PASS**.
- `uc020d_meeting_snapshot_contract_test.cjs@3d7a607d47bae134da1addc93b0ed377246e500d` → **12/12 PASS**.
- `uc020d_release_dependency_contract_test.cjs@d03e345475e69d108d7445bf21ffb6f31f034b74` → **7/7 PASS**.
- `uc020d_release_staged_dependencies_gate.cjs@1fdccab10a32273337f6202355d33ca54074a895` → **5/5 PASS**.

**Total: 86/86 comprovacions estructurals PASS.** Inspecció directa de manifest: totes les entrades de main preservades i dos helpers UC020d afegits; no s'ha generat el paquet físic ni executat Node en checkout complet.

### CI i verificacions diferides

- HEAD `bfe8b74a23357e83673e442ea73b49aed154f027`, run `38981066137`, job `117241798924`: GitHub Actions conclou `failure`, però **`steps=[]`**. Això és **NO EXECUTAT / NO VERIFICABLE** per als tests d'aquest workflow, no un error funcional acreditat ni un PASS.
- **NO EXECUTATS**: runner PHP global de 158 asserts, `php -l` de guard i writer íntegres, dos tests MySQL amb `FOR SHARE/FOR UPDATE` i doble sessió, HTTP/identitat, SMTP sink, Redsys sandbox, lector WEB→SIF/factura/AEAT, paquet real, migracions o flags.
- **PENDENT DE DECISIÓ**: format històric amb `#`, reutilització/alliberament postbaixa/TPV, i **PENDENT VALIDACIÓ FISCAL**: visibilitat del codi de promoció en factura/PDF. El codi de reclamació actual no inventa una política automàtica.


## Addenda — observació promocional monetària i manifest reconciliat (17/10/2026)

**SUPERADA PARCIALMENT PER aquesta addenda** la descripció anterior d'una promoció només correctament congelada en el snapshot. El writer WEB de main encara construïa `OBSERVACIONS` amb `explode('|', $promocioAplicada)[2]`, que és `TIPUS_CALC` (0, 1 o 2), **no** l'import. Per a les modalitats `AMOUNT` i `FIXED` podia deixar una descripció falsa de «1€» o «2€», tot i que `A_PAGAR` i el snapshot eren correctes.

- `CourseRegistrationPriceGuard::uniquePromotionNote()` deriva el text de la promoció canònica del servidor, de `base/net` en cèntims exactes i de `mode` (`PERCENT`, `AMOUNT`, `FIXED`). Retorna percentatge, import de descompte real o **preu final** segons correspongui; rebutja codis insegurs, imports alterats, modes desconeguts i incoherències entre percentatge i preu. **No** pren imports del POST ni canvia la política fiscal.
- `CourseRegistrationPriceGuard::validate()` emet el camp temporal `observation_note` **durant la validació autoritativa, abans d'IDPAG i de qualsevol SMTP intern**. `web/ajax/enviarInscripcio.php` només utilitza la nota congelada de servidor, sense recomputar imports després del correu. El text intern no substitueix ni modifica `course_enrollment_pricing_snapshot` ni les regles pendents de visibilitat del codi en PDF. Commits: `9ea1e59d2a127605221e0d4c90615feb4da97a85`, `517312b43f41b3c61f926890e1228978b904295b`, `69adf81f94ce48ddf6f69b0f5723b9d644a85a22`, `e1f0c0fc1b7af59d3b0e638261e2d9869acaf254`.
- **PASS offline PHP 8.4.24 `php -n`: 21/21** en `web/tests/uc020d_unique_promotion_note_pure_test.php` de Git blob `889ad1d2c39bde56504dcf38250459310815a7c5`, **idèntic al fitxer executat**. La classe utilitzada és una còpia mínima executiva de `cents/amount/uniquePromotionNote`, no el PriceGuard complet de GitHub; sintaxi del test i de la còpia pura PASS.
- **PASS estructural 22/22** del contracte `uc020d_main_forwardport_contract_test.cjs@5e507b55b16f86289e37289d7237ba68e5f14f67`, text exacte de GitHub executat en V8 amb lectures de files simulades i blobs PHP/WEB actuals. No prova HTTP/MySQL/SMTP.
- El runner offline versionat espera ara **179 assertions** (158 prèvies + 21 d'observació); el conjunt **NO ha estat executat** sobre el checkout complet. No convertir aquests 21 PASS acotats en 179 PASS.
- **Manifest reconciliat amb el main posterior:** `sif/config/pay-domain-deployment.json@f3d92a4538e795e028b649826d3c834924bbabe6` (commit `16070819d5e11e351073c72b068481fe9db30e87`). Preserva **900 entrades SIF** i **124 WEB** i inclou **652 dependències runtime WEB**, totes les disponibles al main del moment més `CoursePromotionClaimFingerprint.php` i `MeetingPromotionPreview.php`. S'han preservat nou fitxers nous PAY/SIF de USOC i `UsocFinancingTariff.php` WEB: no substituir aquest manifest pel de #967 antic. El main es mou; tornar a comparar abans d'integrar.

**NO EXECUTAT ni autoritzat:** MySQL de doble sessió, SMTP/HTTP real, PAY/Redsys/SIF/AEAT, migracions, FTP, activació de flags o merge. Les decisions de codi històric amb `#`, alliberament postbaixa i representació del codi en factura/PDF continuen pendents, sense assumir-ne aprovació.

## Addenda de proves executades — text intern + plantilla WEB real (17/10/2026)

**Reproducció PHP 8.4.24 amb `php -n`, sense cap connexió o correu real:**

| Test | SHA exacte del test Git | Abast | Resultat |
| --- | --- | --- | --- |
| `uc020d_unique_promotion_note_pure_test.php` | `889ad1d2c39bde56504dcf38250459310815a7c5` | Nota, mode i cèntims, reproducció mínima dels mètodes `cents/amount/uniquePromotionNote` | **21/21 PASS** |
| `uc020d_promotion_mail_description_pure_test.php` | `6d90db4bf3db9da6d8516056a81f19fc3fb4a11b` | Helper complet `CoursePromotionMailDescription.php@cb129abf22014b3857dadae6de76ac12a4f86edf` | **28/28 PASS** |
| `uc020d_promotion_email_template_pure_test.php` | `c5736dff705075a43963737bae4ff15f158a3ad2` | Plantilla WEB **exacta** `enviamentInscripcioCurt.php@5a0f25dcd5da399aa3268a13b883e31e8b030350` + helper; dades sintètiques, avisos PHP com excepcions, cap SMTP | **18/18 PASS** |

Els tres fitxers de test, el helper de correu i la plantilla van ser executats amb **hash Git calculat localment idèntic** al publicat. `php -n -l` dels fitxers executats: PASS. Els 21 de la nota utilitzen una còpia **aïllada**, no una execució de tot `CourseRegistrationPriceGuard.php`. Total de nova cobertura PHP executada: **67/67 PASS**.

**Comprovació estructural separada:** `uc020d_main_forwardport_contract_test.cjs@0b405ceefcdb8ef1c2856b115a45c42505a8817e` → **26/26 PASS**, codi CJS exacte amb `node:fs/node:path` simulats i bytes dels blobs reals de GitHub. Comprova la nota congelada abans d'IDPAG/SMTP, la distinció de FIXED en la plantilla, els fragments inicialitzats i el nou helper al manifest, però no prova enviament o servidor.

**Cobertura preparada NO EXECUTADA:** `run-uc020d-pure.php@535e6bc62a9cf2e5a9221eded80900a882eb0554` espera **225 assertions** (158 prèvies + 21 nota + 28 helper + 18 plantilla). Tres casos de mode promocional afegits a `course_registration_promotion_mysql_test.php@bd1ed29283d08caab2d35d4189ab757a3991b02a`. Les suites MySQL8/dues sessions, PHP complet del writer, navegador, autenticació, SMTP sink, Redsys/PAY, SIF/AEAT i paquet físic **NO EXECUTADES**. Els PASS d'altres HEAD històrics no s'han reexecutat automàticament.

**Conservació del runtime:** manifest `sif/config/pay-domain-deployment.json@d82b74382c824fe5681e01c259473331112f9501`: 900 SIF, 124 WEB, 653 WEB-runtime, sense perdre cap entrada del main del tall revisat. Cap migració, credencial, FTP, flag, cobrament o merge.


## Revalidació conjunta dels blocs disponibles (17/10/2026)

L'evidència anterior de **67/67 proves noves** i **26/26 checks del contracte central** queda **SUPERADA PARCIALMENT PER aquesta reexecució**: s'han tornat a executar els tests offline previs al costat dels tres nous, utilitzant els fitxers locals amb SHA Git coincident amb les versions que s'indiquen a continuació. **No** equival a l'execució del runner global o de tots els guards del checkout.

**PHP 8.4.24 amb `-n`, sense MySQL ni SMTP:**
- 24/24 fingerprint (`f0fc8e3d2bd260f8ecb354ebcf02123058ff561f`), classe completa.
- 10/10 rollback de pricing (`7c16f302a1dcf2b8e02df0eaa4587a8ca0b8bfa3`), classe completa.
- 10/10 preview de trobades (`b5a375bbc18cfa182fb4fd785f5899e9275ce9ce`), classe completa.
- 20/20 ID_CURS (`9088e065eb6927d2c687acc4674fe7bcfcf57427`), **mètode pur aïllat**.
- 21/21 observació (`889ad1d2c39bde56504dcf38250459310815a7c5`), **tres mètodes purs aïllats**.
- 28/28 formateig del correu (`6d90db4bf3db9da6d8516056a81f19fc3fb4a11b`), helper complet.
- 18/18 plantilla WEB real (`c5736dff705075a43963737bae4ff15f158a3ad2`), `enviamentInscripcioCurt.php@5a0f25dcd5da399aa3268a13b883e31e8b030350` i helper complet, dades sintètiques i avisos com a excepcions.

**Repassada conjunta: 131/131 PASS PHP acotats**, sense afirmar que els 225 tests del runner hagin passat. `php -n -l` dels fitxers nous realment executats: PASS.

**Sis scripts CJS exactes de GitHub executats com a visualitzacions de contracte amb V8 i `node:fs/node:path/node:assert` simulats:** `26+16+26+12+7+5 = 92` comprovacions estructurals PASS. El contracte de la PR comprova ara el helper de correu, la plantilla, l'inventari de runtime, el càlcul de nota abans de SMTP i el nou test inclòs al runner. **No** és Node sobre checkout físic ni E2E.

**Acció sobre el workflow, sense executar entorn:** `.github/workflows/uc020d-forwardport-pure.yml@a4ac1cc0f081205df563a9905eabbd3170c058ca` inclou nous triggers i lints de `CoursePromotionMailDescription`, el template i les proves promocionals. GitHub Actions continua sense passos executats als runs inspeccionats (`steps=[]`); no declarar CI verd ni regressió funcional fins que un runner completi passos reals.

**Límits vigents:** el runner versionat **225 esperats / NO EXECUTAT íntegrament**; MySQL 8, concurrència i rollback real; navegador/auth, SMTP sink, PAY/Redsys/SIF/AEAT, DDL i paquet físic continuen **NO EXECUTATS**. Cap merge, flags ni desplegament.

## Addenda — gate de dependències exactes i 95 comprovacions V8 (17/10/2026)

**SUPERADA PARCIALMENT PER aquesta addenda** la cifra anterior `92/92`: s'han afegit 3 asserts de packaging al `uc020d_release_dependency_contract_test.cjs@50b58f47d4ce3a9e6444e9d33fac3496babd9b40` i s'han executat amb lectures simulades dels fitxers GitHub; **10/10 PASS**. El gate staged `uc020d_release_staged_dependencies_gate.cjs@cb4ff5dcbd451a02f74f0144a638baeb14456fe2` conserva **5/5 PASS** i incorpora dos paths imprescindibles. La comprovació directa dels 12 paths sobre GitHub, inclosos helper i template, és **12/12 existents i declarats una vegada**, manifest `d82b74382c824fe5681e01c259473331112f9501` (900 SIF + 124 WEB + 653 WEB runtime).

**Recompte de proves estructurals de sis CJS versionats, per script:** main-forwardport 26/26, transacció 16/16, tarifa 26/26, MEETING 12/12, paquet 10/10, staged gate pur 5/5 = **95/95 PASS V8 aïllats**. Els quatre primers conserven SHA exactes verificats i no han canviat amb aquest increment; els dos últims s'han tornat a executar després del canvi. **No és** Node sobre checkout físic, MySQL o constructor FTP.

**Estat independent:** les 131 proves PHP acotades del punt anterior segueixen acreditades; el runner de 225 **NO EXECUTAT íntegrament**; MySQL, HTTP, SMTP, Redsys, lector fiscal, QR/PDF, AEAT i hosting NO EXECUTATS. Workflow i manifest preparats; GO de publicació encara pendent.

## Addenda 17/10/2026 — denegació simultània de codis al POST

**Correcció publicada:** `web/ajax/enviarInscripcio.php` rebutja `promocioAplicada` i `promocioATrobadaplicada` simultàniament no buits amb HTTP 409, **abans** de la consulta de curs, la creació del scope/IDPAG i els correus SMTP. Es manté la comprovació comercial posterior al PriceGuard com a defensa en profunditat; no es relaxa cap regla de combinació, no s'activa cap flag i no s'ha modificat cap BD. Commit `20992fd0e7c921b2c4ca73c61f162ae1bfdb214c`.

**Contracte de wiring:** `web/tests/uc020d_main_forwardport_contract_test.cjs` actualitzat al commit `5b7423ffecea8a01b519c6ce077c0b82a3bf014a`. Executat en V8 aïllat amb els **9 fitxers de codi/manifest exactes** llegits de GitHub i `node:fs/path/assert` simulats: **27/27 comprovacions estructurals PASS**. No equival a la suite Node del checkout ni a un POST HTTP real. Les proves MySQL/HTTP/SMTP/Redsys/PAY/SIF/AEAT continuen NO EXECUTADES.

## Increment actual: pre-IDPAG zero-net i cursus InnoDB — 17/10/2026

**Talls:** #1052 DRAFT, base canònica revisada `main@489c2bcff4a1dae1b95c369c171e817f199a1142`. Aquesta addenda **SUPERa PARCIALMENT** la xifra històrica «225 asserts preparats» —ara el runner en declara **260**—, però no requalifica cap PASS anterior ni afirma haver executat el checkout sencer.

### PHP natiu, mètodes aïllats i SHA Git exactes

Entorn: PHP 8.4.24 CLI, `php -n`, sense `mysqli` del sistema ni MySQL. Els dos tests nous són **literalment els mateixos fitxers que a GitHub**, verificats per `git hash-object`. Per fer-los funcionals en aquest laboratori limitat, es van copiar només els **cossos complets dels mètodes nous** dins dues classes temporals mínimes: no és el guard de producció carregat des de GitHub.

| Test versionat | SHA del test executat i de GitHub | Resultat real |
|---|---|---|
| `web/tests/uc020d_zero_net_checkout_gate_pure_test.php` | `c481eec677918b836861c4907c62357837078212` | **16/16 PASS** |
| `web/tests/uc020d_course_engine_preflight_pure_test.php` | `4f49c22deb9b70590d25dd1a0fffe130594564bd` | **19/19 PASS** |

**Total executable acotat: 35/35 PASS.** `php -n -l` **4/4 PASS** per als tests exactes i els dos contenidors de mètodes aïllats. **Primera execució de la prova InnoDB: NO EXECUTAT**, perquè declarar `class mysqli` dins el fitxer feia que PHP la predeclarés i saltés el guard d'extensions; defecte del test reproduït, corregit amb `class_alias(Uc020dFakeMysqli::class, 'mysqli')` i el mateix test de 19 casos executat posteriorment amb PASS. No reetiquetar l'avortament inicial com a error funcional del mètode ni comptar-lo com a prova superada.

### Revisió estàtica sobre les fonts exactes GitHub

**10/10 comprovacions de wiring i integritat PASS estàtic** sobre aquests blobs versionats (no execució del node test de la PR):
- `CourseRegistrationPriceGuard.php@48854e388c1968305ab29ccac70f013bad89554c` (mètode de net positiu i invocació al guard abans de nota/IDPAG)
- `CourseRegistrationPromotionGuard.php@eca2a77903cba61eb324583cba96c8ebee888fe0` (preflight `curs` InnoDB i revalidació a la transacció)
- `enviarInscripcio.php@558d9ec585a7a3c43988b3d1fcc5470cf7241dcd` (errors neutres 409/503 i unlock UC107)
- `run-uc020d-pure.php@33dfe847a66763de5ab43e34bcfc697f568e1785` (nou total de 260 assertions)
- `uc020d_main_forwardport_contract_test.cjs@7cef5f9557fffc79c45c5296625ebf30ea796498` (actualitzat posteriorment per verificar els errors del writer)
- `uc020d-forwardport-pure.yml@c110af3660e450d883d902a284aec70072cdd9b1` (lint d'ambdós tests)

Els SHA fixen el **fitxer de cada pas**, no necessàriament l'últim HEAD compost quan `main` o altres fronts avancen. Les xifres antigues del runner queden **SUPERADES PARCIALMENT** pel nou recompte preparat.

### Execucions pendents i criteri d'acceptació

- `web/tests/run-uc020d-pure.php`: **260 asserts esperats, NO EXECUTAT** sobre un checkout complet. `web/tests/uc020d_main_forwardport_contract_test.cjs`: **31 asserts estructurals preparats, NO EXECUTAT** en Node sobre checkout complet.
- Lint dels fitxers originals complets `web/inc/CourseRegistrationPriceGuard.php`, `web/inc/CourseRegistrationPromotionGuard.php`, `web/ajax/enviarInscripcio.php`: **NO EXECUTAT localment** per no disposar de checkout autenticat. Només els mètodes mínims han superat sintaxi; revisar aquests PHP complets amb el runner/CI quan sigui possible.
- SQL agregat `2026_10_17_uc020d_zero_net_readonly.sql`: **revisió estàtica PASS; SQL NO EXECUTAT**; BD WEB-DEV/PRE només després d'autorització. Suites destructives de doble connexió exclusivament en `sif_legacy_test_priceguard*` buit i doble opt-in, **NO EXECUTAT**.
- Proves HTTP i recuperació del journal/SMTP, flags, bridge WEB→PAY, Redsys sandbox, lector SIF, PDF/AEAT, empaquetat i hosting: **NO EXECUTAT**.
- Pendents funcionals/fiscals: compatibilitat `#`, política d'alliberament, recorregut zero sense cobrament i visibilitat del codi al PDF. Cap decisió aprovada per inferència.

**Estat segregat:** codi/diagnòstic **IMPLEMENTAT EN BRANCA**, mètodes acotats **PASS**, contractes estructurals **revisats**, runner integrat/MySQL/entorn **NO EXECUTATS**, sistema **NO DESPLEGAT**. No merge, DDL, flags ni secrets.

## Addenda final: arrodoniment a zero cèntims en UNIQUE/MEETING — 17/10/2026

**SUPERADA PARCIALMENT PER aquesta reexecució** la foto anterior de `16/16` al gate de net positiu i `260` assertions esperades. Un cupó de percentatge petit sobre un preu base mínim pot produir `base_cents = net_cents > 0`; el guard de snapshot posterior ho rebutjava, però el camí MEETING encara podia haver enviat correu i reservat IDPAG. El gate anticipat de `CourseRegistrationPriceGuard::assertPayablePromotionalEnrollment` compara ara els cèntims congelats de servidor i exigeix **`0 < net_cents < base_price_cents`**. No canvia l'arrodoniment del percentatge ni la decisió comercial del codi.

**PASS real amb PHP 8.4.24 `-n` i tests exactes GitHub**:
- `uc020d_zero_net_checkout_gate_pure_test.php@e5ca6a9bba07933a1e33d825aab5283a2d0d1eb2`: **22/22 PASS** sobre classe temporal que conté el cos exacte del mètode nou (`CourseRegistrationPriceGuard.php@673fe16a683932d614c68a22518300a5857e74cc`), sense carregar tot el guard. Casos de net zero, import net negatiu/superior a base, base no autoritativa i descompte arrodonit a zero cèntims.
- `uc020d_course_engine_preflight_pure_test.php@4f49c22deb9b70590d25dd1a0fffe130594564bd`: **19/19 PASS** repetit amb doble `mysqli` de només metadades i cos del mètode extraït; cap connexió MySQL.
- **41/41 PASS acotats**; `git hash-object` dels dos tests executats coincideix amb el blob de GitHub. `php -n -l` dels quatre fitxers de laboratori PASS.
- `run-uc020d-pure.php@491528e84663e6c614b824ae15377f8fb3398a1b`: **266 assertions ESPERADES; runner NO EXECUTAT** en checkout físic.
- `uc020d_main_forwardport_contract_test.cjs@48170cf1d097bda38b5d6186e5cad2f95e0529ef`: el contracte està actualitzat per exigir rebuig de net zero i reducció zero, **31 comprovacions PREPARADES / NO EXECUTADES** en el Node complet.

**NO EXECUTAT:** PHP `-l` dels guards WEB complets, MySQL8 amb locks i dues sessions, execució SQL d'host, SMTP real/sink, HTTP, Redsys/PAY, SIF/AEAT, release físic i CI amb passos realment executats. No convertir `41/41` en `266/266` ni en GO d'entorn. Cap merge, DDL, flags, FTP ni dada real mutada.


## Verificació incremental — preview Madrid, no-store i fallades SQL (17/10/2026)

**HEAD de l'increment de codi** a #1052 (DRAFT); `main@489c2bcff4a1dae1b95c369c171e817f199a1142` revisat. El canvi executable és `web/ajax/obtenirCodisPromo.php@4c737bfe22299899a0edbd4bea8a248310b1cfac`. Dades, fonts i entorns reals **no tocats**.

### Execució independent (PHP 8.4.24 -n / Node 22.16.0)

| Font executable | SHA de GitHub i de l'execució | Resultat i abast |
| --- | --- | --- |
| `web/tests/uc020d_meeting_madrid_clock_pure_test.php` | `4b814307487fbc3c96003dac468cb7d511198db6` | **12/12 PASS** amb `MeetingPromotionPreview.php@341fb01574170b2dfed72e61010948508168ccde`; horaris de Madrid, UTC, DST i vigències simulades |
| `web/tests/uc020d_meeting_madrid_wiring_contract_test.cjs` | `587af04a2c19bb8a4a1538a9f22ccb9dd39ea29a` | **19/19 PASS estructurals** Node sobre l'endpoint, helper i prova exactes; no avalua SQL real |
| `web/tests/uc020d_meeting_endpoint_offline_mock_test.php` | `7dd8477bc76c2081243d612c595500a897a84dbb` | **52/52 PASS** executant còpia byte-idèntica de l'endpoint amb inclusions i BD simulades en directori temporal aïllat: 11 escenaris, sense credencials ni xarxa |

**Total de l'increment:** 64/64 comprovacions PHP executades i 19/19 estructurals Node executades. Sintaxi `php -n -l` dels tres PHP de focus i el helper, i `node --check`, **PASS**. Els hash Git exactes dels quatre fitxers clau coincideixen amb la reproducció local i el HEAD de #1052.

**FAIL reproduït i corregit als tests:** la primera execució del contracte CJS detectava el `bind_param` antic després d'endurir la lectura de BD; se n'ha actualitzat el predicat estructural i s'han afegit tres asserts (de 16 a 19). La primera execució de la prova mock esperava dades vinculades quan `prepare` fallava (abans de `bind_param`); s'ha corregit l'expectativa. Ambdós tests finals reexecutats en PASS. Les dues incidències inicials pertanyien als tests, no demostren un error del runtime corregit.

**Runner offline** `web/tests/run-uc020d-pure.php` ara té **330 assertions esperades / NO EXECUTAT en conjunt** (266 anteriors + 12 de rellotge + 52 d'endpoint). Workflow offline incorpora lint del test PHP nou i executa el CJS; els resultats anteriors de CI sense `steps` **no s'interpreten com PASS ni FAIL funcional**. `php -n` de l'endpoint mock executa PHP en CLI i simula 400/500, **no** un servidor HTTP real ni MySQL.

**NO EXECUTAT:** consulta en MySQL host, error/recuperació de mysqli real, temps de servidor, retorn del navegador, SMTP, multiusuari, Redsys/PAY, snapshot SIF, AEAT, generació de release físic, DDL, flags, DEV/PRE/PROD. Les proves d'entorn i concurrència es mantenen ajornades; no s'ha fet cap merge, FTP ni activació.


## Increment comprovable — prevalidació i tancament segur del preview (17/10/2026)

**Base de comparació:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, #1052 DRAFT **EN BRANCA**. **SUPERADA PARCIALMENT PER aquesta secció** l'evidència anterior de 52/52 en test mock, 19/19 estructural i 330 asserts esperats (les execucions històriques continuen traçades al SHA que correspon).

| Fitxer executable de la branca | SHA Git | Execució comprovada |
| --- | --- | --- |
| `web/ajax/obtenirCodisPromo.php` | `ba7e2623c9902dd76aa278206a1a19b9f6e44c21` | `php -n -l` PASS, còpia local `git hash-object` idèntica; provat a través del mock, no amb servidor |
| `web/tests/uc020d_meeting_endpoint_offline_mock_test.php` | `c7021c4da43a67a1277b004739ce00a6cf6da1fa` | **101/101 PHP PASS**, 13 escenaris en subprocessos `php -n`, cap BD real, connexions simulades. `php -n -l` PASS |
| `web/tests/uc020d_meeting_madrid_wiring_contract_test.cjs` | `a43fa9f3b0651b807a9d40a7f2b8dd284f80315e` | **23/23 Node PASS estructurals**, `node --check` PASS |
| `web/tests/uc020d_meeting_madrid_clock_pure_test.php` | `4b814307487fbc3c96003dac468cb7d511198db6` | **12/12 PHP PASS** anterior, helper i prova no modificats |

**Test mock executa un endpoint exactament idèntic al de GitHub**, amb inclusions i driver sintètics carregats en un directori temporal i eliminats; comprova error 400 sense incloure DB, 500 neutre per prepare/bind/execute/bind_result/fetch, i 500 per excepció en tancament, amb zero exposició de llistes parcials. El recompte nou és `101` (52 anteriors +49 asserts i escenaris). Resultats de PHP i Node són de naturalesa diferent; no sumar-los com a proves E2E.

**Runner `web/tests/run-uc020d-pure.php` ha estat actualitzat a 379 assertions previstes, NO EXECUTAT com a conjunt físic.** GitHub Actions no acredita la seva execució mentre els jobs no tinguin passos efectivament completats. No hi ha proves PHP-FPM/HTTP, MySQL, concurrència, SMTP, Redsys/PAY, SIF/AEAT, PDF, desplegament ni canvi de dades. No s'ha alterat cap flag, DDL, FTP ni PR aliena.


### CI del HEAD posterior al lot de neteja de recursos

Al commit de README `cb40bf9636d3e2a4e80e7feafafb55b582b557ff`, run GitHub Actions `38990918430` (**UC020d forward-port pure checks**) amb job `117272916288` indica `conclusion=failure`, però la lectura directa del job ha tornat `steps=[]`. **CI NO EXECUTAT / NO VERIFICABLE per a les proves PHP i Node**, no un FAIL funcional d'una suite que s'hagi executat. No s'ha fet cap rerun cec. Els PASS acotats d'aquest informe procedeixen exclusivament de l'execució local independent amb SHA dels blobs, no de CI.

## Increment de comprovació UC-020d: representació MEETING i preflight d'snapshot sense dades (17/10/2026)

**Talls:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`; #1052, branca pròpia, encara DRAFT/no fusionada. Es conserva l'històric previ, però **SUPERADA PARCIALMENT PER aquesta addenda** la xifra `379` de proves preparades. El runner actual n'espera **438, NO EXECUTADES conjuntament**.

| Fitxer exactament versionat | Blob SHA de GitHub i de la prova local | Prova real |
| --- | --- | --- |
| `web/tests/uc020d_meeting_canonical_scope_pure_test.php` | `f5a2285dc374d6c8cb85fd7e03042c24a6a9d5be` | **30/30 PASS** PHP 8.4.24 `-n` amb el mètode de producció reproduït en classe mínima i formatador de correu reproduït; prova de dades canòniques/insegures |
| `web/tests/uc020d_snapshot_readiness_pure_test.php` | `9f6a7606655a7011cefb2ea1ce664537a7977963` | **29/29 PASS** PHP 8.4.24 `-n`, `mysqli` de només metadades simulat; inclou retorn `false`, exceptions, SELECT sense files/PII i tancament d'statement |
| `web/inc/CourseRegistrationPromotionGuard.php` | `59db3d73bb43a7320040e8803a6eddd37780f344` | Cossos dels dos mètodes purs reproduïts aïlladament, **NO execució del guard íntegre** |
| `web/inc/CourseRegistrationPriceGuard.php` / `web/ajax/enviarInscripcio.php` | `ec31a7e5adb08c645cb16f4a0ae389995c11e782` / `aa59303c5eca2e914b8fcbbe4fb631feb5162018` | Revisió estàtica de crides abans d'SMTP, missatge 503 i alliberament UC107; **no PHP HTTP executat** |

**Total nou executat:** **59/59 PHP PASS acotats**, `php -n -l` dels dos tests exactes i classe mínima PASS. Les proves executades tenen SHA Git local idèntic al publicat; ni l'existència de la classe ni un contracte estàtic substitueixen prova de connexió i transacció real.

**Proves preparades però NO executades:** `web/tests/course_registration_promotion_mysql_test.php@a7aa7a71e4e25a33aeccf1f05c85106868e96b32` incorpora tres regressions de `CURS_DESCOMPTE` no canònic en schema efímer; no s'han llançat migracions, DDL, BD, claus, flags ni SMTP. `run-uc020d-pure.php@4c5196e834a618b332d7fba83b34893ff769f808` ara declara `438` assertions; `uc020d_main_forwardport_contract_test.cjs@39eeddb50c46e8ea609fdf381ffa1b7b890998c3` conté nous contractes **preparats**, sense afirmar PASS de Node en aquest HEAD.

**PENDENT:** CI amb passos executats (els runs previs amb `steps=[]` no acrediten ni PASS ni FAIL funcional), `php -l` dels fitxers complets del checkout, MySQL 8 de dues sessions, SMTP sink/journal, web/pay-dev, Redsys, SIF/AEAT, E2E i release físic. No s'ha realitzat cap merge, FTP, dada real, DDL ni flag.


### Addenda de preflight exclusivament estàtic SQL (17/10/2026)

- Script nou `web/database/preflight/2026_10_17_uc020d_snapshot_schema_readonly.sql@0d176f86ae1f20e2a0df240c5c24d589ae178c43`: només cinc `SELECT` de metadades, cap fila d'alumne ni canvi de DB. **SQL NO EXECUTAT**.
- Test exacte `web/tests/uc020d_snapshot_schema_readonly_contract_test.cjs@36e7118b633e51c8991edac297ff310e2dba84ee`: **10/10 PASS Node 22.16.0**, `node --check` PASS; arxius locals amb `git hash-object` idèntic als dos SHA publicats. No prova privilegis efectius, motors ni PK de cap BD real.
- Workflow UC020d ampliat a triggers SQL i test Node, **sense afirmació de CI executada**. El runner PHP es manté en **438 asserts esperats, NO EXECUTAT complet**. Els 59 PHP acotats d'aquesta iteració es conserven com a proves diferents d'aquests 10 controls estructurals.

La matriu d'entorn exigeix `SELECT` de runtime sobre `course_enrollment_pricing_snapshot`, tipus de camps, PK única `ID_INSC`, checks d'import i prova d'alta/rollback amb MySQL8 descartable, només després d'autorització. El test local no substitueix cap d'aquestes comprovacions.

### CI reconsultat després de l'actualització de codi i preflights

A `#1052@476ebd2d6e113740f21ec2c701d9daaf45856447` (HEAD previ a aquesta constància), workflow `UC020d forward-port pure checks` run `38992621914`, job `117278103859`: GitHub retorna `status=completed`, `conclusion=failure`, però el job exposa **`steps=[]`**. Cap pas PHP, Node o checkout acreditat. **CI NO EXECUTAT / NO VERIFICABLE**, no FAIL funcional reproduït. No s'ha fet rerun cec. Els **59/59 PHP PASS acotats** i **10/10 Node PASS estructurals** d'aquest increment procedeixen únicament del laboratori local amb SHA de test exactes, no d'Actions. Les **438 assertions del runner complet** continuen **NO EXECUTADES com a conjunt**.
