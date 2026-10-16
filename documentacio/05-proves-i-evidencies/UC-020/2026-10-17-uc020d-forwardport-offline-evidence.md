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
