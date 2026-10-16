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
