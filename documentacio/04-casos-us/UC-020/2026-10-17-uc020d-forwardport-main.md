# UC-020d — Forward-port executable de codis promocionals sobre main

**Tall:** 17/10/2026 · **Repositori:** `orgmeriemprismacat-del/verifactu` · **base exacta de la branca:** `8f3fcab39b89dcd67d9331b82b5fee90eb886b8e`.
**Lliurament:** IMPLEMENTAT EN BRANCA / integració de codi preparada; proves MySQL/HTTP/Redsys/SIF ajornades; **NO MERGE / NO DESPLEGAT / NO-GO operatiu** fins a qualificació, decisions i autorització.

## Procedència i prevenció de conflictes

- #967 (head `383ef92a52bc51736a30b34d1553966e1461134a`): helper fingerprint, claim UNIQUE atòmic, guard de tarifa i MEETING, tests, preflights i dossiers. La branca anterior estava **637 commits darrere de main**. Només se n'han portat components i tests revisats; **no** s'ha substituït el manifest ni el writer de main.
- #953 (head `05c1c6d63a9de8eed5f6d9bf06c60136e50485fd`): preview `obtenirCodisPromo.php` + `MeetingPromotionPreview.php` i 10 regressions; incorporats aquí de forma selectiva. No fusionar un altre cop la PR antiga sense reconciliació.
- #956 (head `eadcba5974cb4b6247509aacfab3e7d8a3f9d223`): diagnòstic CLI **read-only** de claims/snapshots duplicats/orfes; incorporat sense capacitat de release o claim/reuse.
- `main` al punt de partida incloïa `obtenirDadesPromo.php` i `PersonalPromotionPreview.php` (privadesa de #957), `enviarInscripcio.php` i el mutex/journal d'UC-106/107, a més de l'últim fallback CJ→Alumne PrisMa→tarifa ordinària. S'han **preservat** aquests comportaments i el seu codi, en comptes de copiar els blobs anteriors de #967.
- Governança: `AGENTS.md`, `PROTOCOL-DECISIONS-2026-10-11`, DEC-UC106-2026-10-16-01 (matrícula impagada persistent), DEC-UC014-ACTIVACIO-DEV-2026-10-15-01 (activació de pricing), DEC-UC020-FALLBACK-2026-10-16-01. Aquesta PR **no aprova cap nova política comercial o fiscal**. Font històrica: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-020d.md` i UML UC-020d, sense editar-los.

## Recorregut final implementat a WEB (quan estigui autoritzat el cutover)

1. Entrada POST: `web/ajax/enviarInscripcio.php` valida el tipus dels dos camps de promoció **abans de connexió i IDPAG**. `CourseRegistrationDevActivation::promoBlockedByPricingRollback()` denega qualsevol promoció si el pricing autoritatiu és OFF; es neteja el scope UC107 i no es passa per la branca de preus del navegador. Es conserva la validació específica Carnet Jove fins i tot amb el pricing general OFF.
2. `CourseRegistrationPriceGuard::validate` consulta el `preu` vigent i la regla promocional, calcula cèntims sense floats, rebutja descomptes incompatibles, compara base/net amb el que es va mostrar i emet prova de tarifa `base_price_id/cents/proof` calculada **només amb dades WEB**.
3. Per UNIQUE: `CourseRegistrationPromotionGuard` revalida titular, codi canònic, curs, edició, import, modalitat, vigència i `USED=0/ACUM=0`. Per MEETING: revalida percentatge/dies/edició i genera `meeting_row_fingerprint`. No retornar ni inferir DNI del titular a partir del codi; el preview personal a main és POST i sense DNI a la resposta.
4. La inscripció ordinària entra a la transacció WEB InnoDB; abans de cap claim, `assertCourseTariffBinding` bloqueja amb `FOR SHARE` la fila `curs` identificada per `CURS+ANY+MES` i verifica que `ID_PREU/HORES/ESTAT` continuïn com a la primera lectura servidor. Exigeix `curs` InnoDB; una fila absent, duplicada o canviada obliga a reconfirmació sense concedir el codi.
5. `claimUnique` rellegeix `preu` amb `FOR SHARE`, `promocions` amb `FOR UPDATE`, exigeix fila única i fingerprint idèntic, i marca `USED=1` condicionat dins de la transacció. La relectura de `TIMESTAMP` usa `CURRENT_TIMESTAMP` de MySQL, mai reinterpretació PHP en un fus diferent.
6. `insertPriceSnapshot` torna a verificar import base/net i `preu`. Per MEETING (reutilitzable), també fa `trobades ... FOR SHARE` sobre el prefix complet de codis actius, exigeix una fila i proof idèntic, i comprova l'expiració inclusiva de calendari. Dos compradors vàlids poden compartir bloqueig lector; les edicions/duplicats concurrents han d'esperar fins al commit. El snapshot guarda `ID_INSC,IDPAG,BASE/DISCOUNT/NET,KIND/CODE/MODE/PCT/REF` en la mateixa transacció de matrícula/claim.
7. El consumidor UC106/107 conserva el rebut privat, el journal i el mutex; `COMMIT` abans d'enviar resposta de confirmació. En excepció, `ROLLBACK`, unlock i missatge neutre de revisió; no informar èxit si la persistència no està confirmada. El diagnòstic UC-020d llegeix només agregats, no executa claims ni alliberaments.

## Contracte fiscal i ús de drets: què NO es canvia

- El descompte és comercial, **no moviment bancari**. PAY/SIF ha de consumir el snapshot de WEB amb `IDPAG/A_PAGAR` coincidents i separar base/descompte/net en la línia fiscal. Les flags `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED` i `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED` **no s'han activat**. Cap factura ni cobrament pot donar-se per verificat només pel builder.
- DEC-UC106: l'alta impagada persisteix, **no caduca automàticament**. El code UNIQUE queda reclamat en l'alta; un Redsys KO/abandonament no fa `UPDATE USED=0` automàtic i un retry ha de reprendre la matrícula original. La proposta històrica de reservar/consumir després del cobrament no equival a una decisió aprovada per substituir aquesta implementació.
- **PENDENT DE DECISIÓ comercial explícita:** tractament/autorització de reutilització o alliberament després de baixa, anul·lació definitiva, canvi de curs o retrocés, i compatibilitat de codis històrics personals amb `#`/duplicats. No ampliar automàticament el regex ni crear un índex UNIQUE sobre dades duplicades; l'anàlisi agregada del dump s'ha documentat sense PII.
- **PENDENT VALIDACIÓ FISCAL:** visibilitat del codi personal al text del PDF/factura, variants comercial/fiscal i snapshots realment consumits a PAY.
- **Dependència operativa UC106/107:** els correus interns de recuperació poden precedir el claim. Una excepció tardana pot tenir un enviament no compensable; s'ha de validar la semàntica del missatge i recuperació del journal. **No** s'ha mogut SMTP a dins de la transacció ni s'ha duplicat l'outbox sense decisió/propietari.

## Proves i gates

**Portades amb SHA d'origen**: regressions pures UNIQUE, codi canònic, preu base, import snapshot, data UTC/Madrid, aïllament, MEETING i tipus d'entrada; runner `web/tests/run-uc020d-pure.php` ara espera **154 assertions** (128 històriques + 16 de vincle curs + 10 de rollback promocional). Les noves proves preparades no es presenten com PASS sense executar-les.

**Comandes offline proposades en el checkout complet:**

```sh
php -n web/tests/run-uc020d-pure.php
php -n web/tests/run-uc020d-claim-audit-pure.php
php -n web/tests/uc117_meeting_promotion_preview_test.php
node web/tests/uc020d_main_forwardport_contract_test.cjs
node web/tests/uc020d_enrollment_transaction_contract_test.cjs
node web/tests/uc020d_base_tariff_wiring_contract_test.cjs
node web/tests/uc020d_meeting_snapshot_contract_test.cjs
node web/tests/uc020d_release_dependency_contract_test.cjs
node web/tests/uc020d_release_staged_dependencies_gate.cjs --require-complete
```

**Pendent d'entorn i permís específic:** test MySQL 8 de dues connexions amb `sif_legacy_test_priceguard*` buit i doble opt-in; comprovació d'engines, índexs i duplicats del servidor real, SELECT-only del preflight `2026_10_17_uc020d_course_binding_readonly.sql`; navegador/POST/DNI, SMTP sink/redirect, Redsys sandbox, treballador/cua, payload fiscal, AEAT/Factura/QR, paquet WEB/PAY real i proves DEV/PRE. Cap operació d'aquestes s'ha executat ni s'ha activat cap flag.

**Conclusió de codi:** els camins UNIQUE i MEETING, la privadesa del preview, la persistència acadèmica i el snapshot fiscal tenen implementació preparada a la branca de consolidació. **NO-GO d'acceptació operativa** fins a la decisió comercial pendent, reconciliació final amb qualsevol nou merge a main i qualificació dels entorns. Les branques històriques es preserven com a antecedents i queden **SUPERADES PARCIALMENT** per aquesta consolidació, no es tanquen automàticament.

## Evidència tècnica del forward-port

- [Resultats locals purs, invariants estàtiques, manifest i CI sense steps (17/10/2026)](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md). **PASS:** 26 proves pures de mètodes aïllats, 19 invariants estàtiques, 14 dependències de manifest. **NO EXECUTAT:** suite integrada de 154, tests MySQL i E2E.


## Addenda — identitat física ID_CURS i regressions verificades el 17/10/2026

**SUPERADA PARCIALMENT PER aquest increment** l'afirmació que la vinculació acadèmica es revalidava només per `CURS+ANY+MES → ID_PREU/HORES/ESTAT`. Ara l'alta llegeix també `curs.ID_CURS` original **directament de la BD WEB**, i la consulta amb `FOR SHARE` exigeix el mateix identificador físic amb `hash_equals`, a més del mateix import base, hores i estat. Una fila de curs eliminada/recreada o un canvi de `ID_CURS` entre el pressupost i el commit queda rebutjada sense consumir el codi. No s'afegeix cap camp al snapshot ni es modifica l'esquema de BD.

**Codi:** commit `bfe8b74a23357e83673e442ea73b49aed154f027`: `web/ajax/enviarInscripcio.php`, `web/inc/CourseRegistrationPromotionGuard.php`, proves PHP/MySQL/JS i runner. El test MySQL de fixtures descartables comprova mutació de `ID_CURS` i conserva els casos previs `ID_PREU,HORES,ESTAT`; el test de dues connexions passa el mateix ID servidor. **No s'han executat** les dues suites MySQL; romanen dependents de MySQL8 descartable i opt-in.

**RESULTATS LOCALS NO D'ENTORN:** 20/20 PASS del test exacte `uc020d_course_binding_pure_test.php` (blob Git `9088e065eb6927d2c687acc4674fe7bcfcf57427`) sota PHP 8.4.24 `-n` amb còpia aïllada del mètode pur del guard; syntax PASS. També PASS exactes dels helpers i tests de fingerprint 24/24, pricing rollback 10/10 i preview trobades 10/10: **64/64 PHP de focus, sense BD**. Sis scripts CJS del HEAD executats sota V8 amb `require('node:fs')` / `require('node:path')` simulats i contingut de GitHub: **86 PASS estructurals** (20+16+26+12+7+5), no execució d'un checkout Node complet. Detall a [evidència complementària](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

**Runner versionat** ara declara **158 assertions esperades** (154 prèvies + 4 addicionals `ID_CURS`); **NO EXECUTAT íntegrament** i mai representar 158 com PASS. PHP lint dels guards/consumidor complets i MySQL/HTTP/SMTP/Redsys/PAY/SIF/AEAT/hosting continuen **NO EXECUTATS**.

**Manifest i concurrència de branques:** comparació per inventari amb `main@44a360f1af8f18d5d172bd16ed2f71b35241851b`: el manifest de la branca conserva totes les entrades de `main` i afegeix exactament `inc/CoursePromotionClaimFingerprint.php` i `inc/MeetingPromotionPreview.php`. El main continua avançant; cal repetir l'últim compare just abans de fusionar. La PR segueix draft, sense merge/FTP/migracions/flags. `ID_CURS` no resol les decisions comercials/fiscals pendents sobre codis `#`, alliberament després de baixa o visibilitat del codi al PDF.


## Addenda — observació promocional monetària i manifest reconciliat (17/10/2026)

**SUPERADA PARCIALMENT PER aquesta addenda** la descripció anterior d'una promoció només correctament congelada en el snapshot. El writer WEB de main encara construïa `OBSERVACIONS` amb `explode('|', $promocioAplicada)[2]`, que és `TIPUS_CALC` (0, 1 o 2), **no** l'import. Per a les modalitats `AMOUNT` i `FIXED` podia deixar una descripció falsa de «1€» o «2€», tot i que `A_PAGAR` i el snapshot eren correctes.

- `CourseRegistrationPriceGuard::uniquePromotionNote()` deriva el text de la promoció canònica del servidor, de `base/net` en cèntims exactes i de `mode` (`PERCENT`, `AMOUNT`, `FIXED`). Retorna percentatge, import de descompte real o **preu final** segons correspongui; rebutja codis insegurs, imports alterats, modes desconeguts i incoherències entre percentatge i preu. **No** pren imports del POST ni canvia la política fiscal.
- `CourseRegistrationPriceGuard::validate()` emet el camp temporal `observation_note` **durant la validació autoritativa, abans d'IDPAG i de qualsevol SMTP intern**. `web/ajax/enviarInscripcio.php` només utilitza la nota congelada de servidor, sense recomputar imports després del correu. El text intern no substitueix ni modifica `course_enrollment_pricing_snapshot` ni les regles pendents de visibilitat del codi en PDF. Commits: `9ea1e59d2a127605221e0d4c90615feb4da97a85`, `517312b43f41b3c61f926890e1228978b904295b`, `69adf81f94ce48ddf6f69b0f5723b9d644a85a22`, `e1f0c0fc1b7af59d3b0e638261e2d9869acaf254`.
- **PASS offline PHP 8.4.24 `php -n`: 21/21** en `web/tests/uc020d_unique_promotion_note_pure_test.php` de Git blob `889ad1d2c39bde56504dcf38250459310815a7c5`, **idèntic al fitxer executat**. La classe utilitzada és una còpia mínima executiva de `cents/amount/uniquePromotionNote`, no el PriceGuard complet de GitHub; sintaxi del test i de la còpia pura PASS.
- **PASS estructural 22/22** del contracte `uc020d_main_forwardport_contract_test.cjs@5e507b55b16f86289e37289d7237ba68e5f14f67`, text exacte de GitHub executat en V8 amb lectures de files simulades i blobs PHP/WEB actuals. No prova HTTP/MySQL/SMTP.
- El runner offline versionat espera ara **179 assertions** (158 prèvies + 21 d'observació); el conjunt **NO ha estat executat** sobre el checkout complet. No convertir aquests 21 PASS acotats en 179 PASS.
- **Manifest reconciliat amb el main posterior:** `sif/config/pay-domain-deployment.json@f3d92a4538e795e028b649826d3c834924bbabe6` (commit `16070819d5e11e351073c72b068481fe9db30e87`). Preserva **900 entrades SIF** i **124 WEB** i inclou **652 dependències runtime WEB**, totes les disponibles al main del moment més `CoursePromotionClaimFingerprint.php` i `MeetingPromotionPreview.php`. S'han preservat nou fitxers nous PAY/SIF de USOC i `UsocFinancingTariff.php` WEB: no substituir aquest manifest pel de #967 antic. El main es mou; tornar a comparar abans d'integrar.

**NO EXECUTAT ni autoritzat:** MySQL de doble sessió, SMTP/HTTP real, PAY/Redsys/SIF/AEAT, migracions, FTP, activació de flags o merge. Les decisions de codi històric amb `#`, alliberament postbaixa i representació del codi en factura/PDF continuen pendents, sense assumir-ne aprovació.

## SUPERADA PARCIALMENT PER — observació interna i correu promocional correctes (17/10/2026)

El runtime canònic de WEB encara tenia dues presentacions comercials incorrectes malgrat tenir el snapshot monetari validat: `enviarInscripcio.php` escrivia en `OBSERVACIONS` `TIPUS_CALC` (1/2) com a import en euros i la plantilla `enviamentInscripcioCurt.php` anunciava el **preu final fix** (`TIPUS_CALC=2`) com si fos un import descomptat. La correcció es fa sense modificar els imports congelats, l'autoritat del servidor o la visibilitat fiscal pendent de validar.

1. `CourseRegistrationPriceGuard::uniquePromotionNote()` calcula text segur a partir de codi canònic, modalitat, base i net en cèntims. `validate()` el congela amb la resta de la prova **abans d'IDPAG i SMTP**. `enviarInscripcio.php` grava només la nota aprovada, sense explotar `[2]` com a euros.
2. Nou `CoursePromotionMailDescription` valida el codi complet canònic `CODI|VALOR|TIPUS_CALC` i la variant MEETING `CODI|PERCENT|EDICIO`, amb etiquetes diferenciades: percentatge, reducció monetària i **preu final fix**. S'utilitza dins `web/templates/inscripcions/enviamentInscripcioCurt.php` amb `htmlspecialchars` i rebutja codis no autoritzats o HTML. Els fragments opcionals de correu es declaren per evitar warnings per cursos ordinaris/subvencionats.
3. `sif/config/pay-domain-deployment.json` conserva tota la llista de main: **900 fitxers SIF**, **124 WEB**, **653 runtime WEB** (650 ja a main i tres helpers UC-020d: fingerprint, preview MEETING, descripció email). No hi ha DDL ni canvi d'estat de flags.
4. Proves pures publicades i executades localment amb PHP 8.4.24 `-n`: **21/21** nota interna (mètodes aïllats), **28/28** helper de correu complet i **18/18** plantilla WEB real amb dades sintètiques i warnings tractats com excepcions; tots els fitxers de test/executables comprovats amb **SHA Git idèntics** al repositori. **67/67 PASS offline acotats**. Contracte CJS de forward-port **26/26 PASS estructurals** amb els blobs GitHub exactes i lectures V8 simulades (no Node checkout real). El runner global ara espera **225 assertions**, **NO EXECUTAT** íntegrament.
5. Tres escenaris MySQL addicionals de nota server-side (`PERCENT/AMOUNT/FIXED`) estan **preparats però NO EXECUTATS** al test descartable `course_registration_promotion_mysql_test.php`.

**Traça principal de SHA:** `PriceGuard@a09ebc35e93974b3452fa1f61588ebdb8491e290`, `enviarInscripcio@ac0307bf655b641f3e878d58f19707f815c19298`, `CoursePromotionMailDescription@cb129abf22014b3857dadae6de76ac12a4f86edf`, `enviamentInscripcioCurt@5a0f25dcd5da399aa3268a13b883e31e8b030350`, `manifest@d82b74382c824fe5681e01c259473331112f9501`, `runner@535e6bc62a9cf2e5a9221eded80900a882eb0554`.

**No s'ha executat ni autoritzat** MySQL/host SMTP, Redsys/PAY/SIF, AEAT, migracions, flags, FTP o merge. La interpretació del codi personal al PDF/factura continua **PENDENT VALIDACIÓ FISCAL**; els codis històrics `#` i l'alliberament del dret en baixa/pagament fallit continuen **PENDENT DE DECISIÓ COMERCIAL**. La matrícula impagada continua persistent segons DEC-UC106. Aquest increment implementa la correcció d'observacions i notificació **en branca**, no valida l'entorn.


## Superada parcialment per — plantilles, auditoria monetària i suite offline (17/10/2026)

La correcció de l'observació econòmica en `inscripcions` s'ha estès **sense canviar cap regla comercial ni fiscal** al correu intern, que encara podia presentar el preu final fix com un descompte monetari. `web/inc/CoursePromotionMailDescription.php@cb129abf22014b3857dadae6de76ac12a4f86edf` ara normalitza exclusivament el codi canònic del servidor i distingeix `PERCENT` (mode 0), `AMOUNT` (mode 1), `FIXED` (mode 2) i `MEETING`. La plantilla `web/templates/inscripcions/enviamentInscripcioCurt.php@5a0f25dcd5da399aa3268a13b883e31e8b030350` l'utilitza per produir HTML sanititzat i inicialitza fragments opcionals dels cursos subvencionats i sense descompte.

**Actualització del paquet:** `sif/config/pay-domain-deployment.json@d82b74382c824fe5681e01c259473331112f9501`: conserva **900 files SIF + 124 WEB + 653 dependències runtime WEB**, d'acord amb el main observat; els únics runtime WEB afegits respecte de main són fingerprint UNIQUE, preview MEETING i el formatador del correu. `.github/workflows/uc020d-forwardport-pure.yml@a4ac1cc0f081205df563a9905eabbd3170c058ca` inclou els triggers/lints de les plantilles i helpers nous, preparat per a CI quan hi hagi runners.

**Evidència executada en aquesta passada, sense autorització de hosting necessària:** PHP 8.4.24 `-n` **131/131 PASS acotats** (inclou tests exactes de fingerprint 24, rollback 10, preview MEETING 10, observació econòmica 21, formatador 28 i plantilla real 18, més el control d'ID_CURS 20 amb mètode aïllat). Sis contractes CJS versionats executats en V8 amb fitxers GitHub en `readFileSync` simulats: **92/92 PASS estructurals**. Fitxers de test PHP realment executats i helpers amb SHA concordants a GitHub. [Evidència detallada](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

**No confondre estats:** runner complet de `web/tests/run-uc020d-pure.php` amb **225 asserts esperats** NO EXECUTAT; GitHub Actions `steps=[]` NO VERIFICABLE; els proves MySQL de dues sessions, HTTP, SMTP, Redsys, lector PAY/SIF, AEAT i publicació WEB/PAY no executades ni autoritzades. La funció comercial del codi amb `#`, el consum/alliberament després de baixa i la representació del codi personal al PDF continuen **PENDENT DE DECISIÓ / VALIDACIÓ FISCAL**. El canvi no fa `UPDATE promocions.USED=0` ni toca `main`, dades reals, flags o FTP.

## Actualització final de dependències de release i CI (17/10/2026)

El forward-port també ha consolidat l'entrada al paquet del formatador de correu, sense eliminar cap ruta de main. **SUPERADA PARCIALMENT PER aquesta addenda** la llista de dependències requerida al primer gate: `web/tests/uc020d_release_staged_dependencies_gate.cjs@cb4ff5dcbd451a02f74f0144a638baeb14456fe2` exigeix ara **12 paths** explícits (inclou `CoursePromotionMailDescription.php` i `templates/inscripcions/enviamentInscripcioCurt.php`). **12/12** han estat comprovats com a existents a la branca i declarats exactament una vegada al manifest.

`web/tests/uc020d_release_dependency_contract_test.cjs@50b58f47d4ce3a9e6444e9d33fac3496babd9b40` imposa la presència del helper, plantilla i `require_once`: **10/10 PASS**, executat amb els blobs exactes de GitHub i lectures de fitxers V8 simulades. El staged gate ha passat els seus **5/5** asserts purs; no s'ha executat un paquet real. Amb els altres quatre contractes executats al tall, el total d'invariants estructurals és **95/95 PASS** (26+16+26+12+10+5), separats del PHP.

El workflow offline s'ha ampliat amb triggers i lint de totes les fonts noves (`a4ac1cc0f081205df563a9905eabbd3170c058ca`); GitHub Actions té incidències de jobs amb `steps=[]`, que no equivalen a tests executats. **No s'ha fet merge, DDL, SMTP, PAY/Redsys, SIF/AEAT ni desplegament.**

## SUPERADA PARCIALMENT PER — validació anterior a IDPAG de net zero i taula acadèmica (17/10/2026)

**Revalidació sobre `main@489c2bcff4a1dae1b95c369c171e817f199a1142`**, amb #1052 encara DRAFT i sense merge. Aquest apartat supera la descripció de la branca anterior que permetia que un descompte UNIQUE/MEETING del 100% o FIXED de 0 € arribés a la matrícula com si fos un intent Redsys ordinari. **No decideix** el circuit acadèmic/comercial/fiscal que hauria de gestionar gratuïtats.

**Canvi executable selectiu:**
1. `CourseRegistrationPriceGuard::assertPayablePromotionalEnrollment()` denega import net zero o prova de promoció invàlida abans de `uc107Attempt->start()`, reserva IDPAG, SMTP, claim UNIQUE, matrícula i snapshot. Continua calculant l'oferta comercial des de WEB, sense fer servir imports del client, modificar saldos o alliberar `USED`. El seu error de zero net exigeix procediment sense pagament aprovat; no es crea una factura zero per defecte.
2. `CourseRegistrationPromotionGuard::assertCourseTransactionalEngine()` reutilitza l'antic preflight `curs` InnoDB: primera comprovació al validador autoritatiu, i segona sota transacció abans de `curs ... FOR SHARE`. No elimina les comprovacions tardanes per canvis concurrents, però impedeix efectuar correus de recuperació per un esquema ja conegut incompatible.
3. El writer `enviarInscripcio.php` preserva el mutex, receipt i journal UC106/107; retorna **409** neutre per falta de circuit zero, **503** neutre per motor/aïllament no disponible i allibera el lock abans de respondre. No revela el DNI, codi, esquema ni credencials.
4. Nous tests `uc020d_zero_net_checkout_gate_pure_test.php` (16 casos) i `uc020d_course_engine_preflight_pure_test.php` (19 casos) incorporats al runner i workflow; el contracte CJS del forward-port incorpora la posició del gate i la semàntica HTTP. Cap modificació del lector fiscal a `main`, del cicle postpagament, de `codi-drive` o d'`original`.

**Prova reproduïda ara:** 16/16 i 19/19 **PASS**, PHP 8.4.24 `-n`, fitxers de test exactes i mètodes de producció reproduïts **aïlladament**; sintaxi de 4 fitxers utilitzats PASS. **No són** execucions del PriceGuard/PromotionGuard complets. Comparacions estructurals de 10/10 sobre la branca PASS, separades de proves natives. El runner global passa de **225 a 260 proves ESPERADES, NO EXECUTAT** íntegrament; els 31 contractes CJS actualitzats estan preparats, **NO EXECUTATS amb Node sobre checkout complet**. [Evidència amb SHA i limitacions](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

**Conseqüències operatives:** promocions que deixen import net positiu segueixen el recorregut existent, encara subjecte a gates/entorn. Una promoció zero continua sense finalitzar per una via bancària o fiscal inventada; tramitar-la requereix una decisió expressa sobre elegibilitat, matrícula, confirmació i document fiscal. També resten pendents els codis històrics `#`, política de reús, enviaments previs a commit, motor/índex a la BD efectiva, SMTP/PAY/SIF i validació fiscal de PDF. **IMPLEMENTAT EN BRANCA / NO-GO OPERATIU / NO MERGE / NO FLAGS / NO DDL / NO DESPLEGAT.**

[Anàlisi del subrecorregut zero, comprovacions i traça de la correcció](2026-10-17-uc020d-zero-net-boundary.md).

## SUPERADA PARCIALMENT PER — promoció amb descompte arrodonit a zero cèntims (17/10/2026)

El guard d'admissió havia de provar no només que el preu net promocional fos positiu, sinó també que l'estalvi comercial fos **almenys 1 cèntim real**. Amb `base=0,01 €`, un cupó de l'1% produeix `net=0,01 €` per l'arrodoniment a cèntims i és incompatible amb `course_enrollment_pricing_snapshot` (`BASE_AMOUNT > NET_AMOUNT`). El cas MEETING podia fallar tard, després de correus, abans d'aquest increment. La fórmula de percentatge vigent **no s'ha canviat**.

El mètode autoritatiu `assertPayablePromotionalEnrollment` ara exigeix prova de base positiva i exacta del servidor i **`0 < net_cents < base_price_cents`**, denegant tant els fluxos gratuïts no qualificats com els cupons sense reducció monetària efectiva **abans d'IDPAG, SMTP o claim**. El writer manté HTTP 409 genèric en aquest segon cas i continua neutral envers dades personals. [Detall funcional i estats superats](2026-10-17-uc020d-zero-net-boundary.md).

**Proves noves en PHP 8.4.24, `-n`: 22/22 i 19/19 PASS** (mètodes de producció aïllats amb fitxers de test de SHA exacte): **41/41 PASS acotats**. `php -n -l` de les 2 proves exactes i dues classes temporals PASS. El runner `run-uc020d-pure.php` **ara preveu 266 asserts**, però **NO EXECUTAT íntegrament**. La suite CJS de 31 comprovacions és contracte estructural preparat, no execució Node completa d'aquest head. No inferir PHP/SQL/HTTP/PAY/SIF/AEAT ni desplegament de l'evidència pura. L'acceptació operativa continua **NO-GO** i els codis `#`, baixes, reutilització, gratuïtats i PDF romanen pendents segons les decisions corresponents.

**Aquest apartat SUPERa PARCIALMENT** els recomptes precedents 35/35 i 260 i la frase «net positiu és suficient»; conserva les versions històriques a efectes de traçabilitat. Cap merge, migració de BD, flag ni desplegament executat.


## SUPERADA PARCIALMENT PER — previsualització de trobades coherent amb hora Madrid (17/10/2026)

**Tall:** `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, PR #1052 DRAFT, codi encara **EN BRANCA**. El `DATETIME` de `trobades.DATA_INICI` és un valor de calendari de Madrid; la preconsulta antiga amb `CURRENT_TIMESTAMP` de sessió MySQL podia excloure un codi vigent quan MySQL funcionava en UTC i Madrid havia canviat de dia. A la consulta `web/ajax/obtenirCodisPromo.php` s'ha vinculant explícitament `$nowMadridSql` (valor PHP `Europe/Madrid`) i el validador `MeetingPromotionPreview::fromRow` rep el **mateix objecte de rellotge**. Es preserva el contracte CSV del JS i el checkout de matrícula torna a verificar per separat preu, vigència i locks abans del claim/snapshot. Això **no supera** cap regla fiscal o comercial pendent.

La ruta ara inclou `Cache-Control: no-store, private`, `Content-Type: text/plain; charset=utf-8`, `nosniff`, i aborta amb 500 sense contingut si `prepare`, `bind_param`, `execute`, `bind_result` o `fetch` fallen; no publica resultats parcials quan la BD retorna un error de lectura. **Cap nou writer ni ús de dades personals.**

**Evidència reproduïda amb fitxers exactes:** `12/12` PHP pur amb dates hivern/estiu/DST; `19/19` Node estructural; `52/52` PHP d'endpoint CLI amb BD simulada i errors de consulta. Test horari, test mock i contracte versionats i connectats al runner/workflow; els `266` asserts previs **SUPERATS PARCIALMENT** per **330 esperats, NO EXECUTATS com a suite íntegra**. `php -n -l` de les fonts del sublot i `node --check` del contracte PASS, SHA verificats. No es poden convertir aquests 83 PASS nous en 330/330 ni en una prova de hosting.

[Detall de l'extensió de preview i recuperació a UC-117](../UC-117/02-previsualitzacio-trobades-2026-10-16.md) · [registre de proves](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

**Inalterats / pendents:** compatibilitat de codis històrics `#`, decisió d'alliberament postbaixa, promocions amb net zero (continuen bloquejades al checkout de Redsys fins a decisió), visibilitat del codi al PDF (**PENDENT VALIDACIÓ FISCAL**), correus previs a la transacció, InnoDB/locks reals, execució SQL i integració WEB→PAY/SIF/AEAT. Sense merge, migracions, flags o desplegament.


## SUPERADA PARCIALMENT PER — errors del preview i recursos WEB alliberats (17/10/2026)

La previsualització de trobades **no és un servei de cobrament ni prova d'elegibilitat**. L'increment actual de #1052, sobre `main@489c2bcff4a1dae1b95c369c171e817f199a1142`, mou els includes WEB del preview sota validació del paràmetre públic i allibera el statement i connexió tant en èxit com en errors. El CSV només es publica després de tancar els dos recursos. El contracte del rellotge Madrid, `DATA_INICI <= ?`, `ESTAT=1`, l'edició i el filtre de vigència no canvia. No es toca `original/` o `codi-drive/`, ni s'afegeix un writer.

**SHA de les fonts corregides:** `obtenirCodisPromo.php@ba7e2623c9902dd76aa278206a1a19b9f6e44c21`, `uc020d_meeting_endpoint_offline_mock_test.php@c7021c4da43a67a1277b004739ce00a6cf6da1fa`, `uc020d_meeting_madrid_wiring_contract_test.cjs@a43fa9f3b0651b807a9d40a7f2b8dd284f80315e`. El runner incorpora **379 asserts preparats, NO EXECUTATS junts**. Es conserven els resultats **101/101 PHP PASS de l'endpoint amb BD simulada** i **23/23 Node PASS estructurals**, més els 12 PHP purs de calendari ja executats sobre el helper sense canvis. Els resultats previs 52/52, 19/19 i 330 esperats són **SUPERATS PARCIALMENT PER** aquest increment, no queden reassignats al nou head automàticament.

[Detall a UC-117](../UC-117/02-previsualitzacio-trobades-2026-10-16.md) i [proves UC-020d](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md). **UC-020d continua EN BRANCA / NO-GO** per concurrència MySQL, SMTP pre-commit, decisions `#` i reús, gratuïtats, PDF fiscal, Redsys i E2E. No merge, flags, DDL o deploy.

## SUPERADA PARCIALMENT PER — MEETING canònic i snapshot disponible abans d'IDPAG (17/10/2026)

**Tall main revisat:** `489c2bcff4a1dae1b95c369c171e817f199a1142`; codi **EN BRANCA #1052**, no integrat ni desplegat.

S'ha eliminat una fallada de coherència entre l'acceptació del codi MEETING al PriceGuard i el format ja vigent del preview/correu. `CourseRegistrationPromotionGuard::assertMeetingCanonicalScope()` refusa edicions i cursos amb caràcters no canònics, separadors o percentatges no vàlids **abans d'IDPAG i del correu de recuperació UC107**, conservant la validació original de vigència, bloquejos i preu. Això no autoritza codis històrics `#`: continuen pendents de decisió.

`CourseRegistrationPromotionGuard::assertSnapshotInsertReadiness()` fa `SELECT ... LIMIT 0` de les deu columnes necessàries per a `course_enrollment_pricing_snapshot`; `CourseRegistrationPriceGuard::validate()` el crida abans de preparar qualsevol matrícula amb promoció. `mysqli` que retorna `false`, llança una excepció o falla en la neteja queda en un codi neutre `COURSE_PROMOTION_SNAPSHOT_SCHEMA_UNREADY` que el writer mapeja a **503**, i allibera el scope UC107. No hi ha SQL que escrigui ni migració. Aquest preflight no prova PK, DDL real, integritat, locks o el lector fiscal.

**Proves noves realment executades:** 30/30 PHP de format i compatibilitat amb correu; 29/29 PHP de la lectura sense files, excepcions i cleanup, tots dos amb tests exactes SHA Git i els **mètodes reproduïts aïlladament**. Sintaxi de la classe temporal i dos tests PASS. **59/59 PASS acotats**, però el runner complet ja preveu **438 assertions / NO EXECUTADES juntes**. Tres casos addicionals de MySQL 8 en schema descartable només **preparats**; ni MySQL real ni SMTP/PAY/SIF/AEAT executats.

[Fitxers, SHA, decisions i proves amb límits](2026-10-17-uc020d-mail-schema-readiness-pre-idpag.md) · [evidència incremental](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

**SUPERADA PARCIALMENT PER aquest punt** la foto anterior de 379 asserts preparats. No se substitueixen les proves històriques ni es declara UC acabada: queden polítiques comercials/fiscals, correus previs a transacció, BD i E2E. **NO MERGE, DDL, FLAGS, FTP NI DESPLEGAMENT.**
