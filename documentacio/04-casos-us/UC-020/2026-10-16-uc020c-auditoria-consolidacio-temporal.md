# UC-020c — Auditoria nova i consolidació selectiva de la promoció temporal

## Tall 17/10/2026 — fórmula ACUM resolta seqüencialment (vigent)

**Decisió aprovada per la responsable i documentada a [DEC-UC020C-2026-10-17-02](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-02.md):** el codi de `promocions` es calcula sobre el net dels altres descomptes quan `ACUM=1`; quan `ACUM=0`, es calcula sobre el preu base del curs i els descomptes anteriors no s'acumulen. **SUPERADA PER DEC-02** l'antiga frase «fórmula de stacking pendent» de DEC-01. `descomptes.PERCENTATGE` continua aplicant-se al preu original.

**Nou motor WEB en branca #978:** `CoursePromotionSequentialQuote::calculate()` calcula amb cèntims enters, per tipus de codi 0 percentatge, 1 reducció fixa i 2 preu final fix. Exigeix valors de fila WEB ja verificats `ACUM/USED/VALID_NOW`, comprova identificador i codi, i retorna separadament les quanties del descompte existent i el de codi. **100 € − 20 % (80 €) − 10 % acumulable = 72 € (components 20 i 8 €); codi no acumulable = 90 € (component única 10 €)**. Si la substitució `ACUM=0` passa de 80 a 90 €, marca `raises_price_against_current=true` i obliga a reconfirmar abans de reservar cap pagament.

**Proves nadiues PHP 8.4.24 executades, fitxers exactes amb SHA `git hash-object` coincidint amb GitHub:** calculador `f6741feec6675bfd846b310fa14b742205ae68d6`, prova `030a10e1f75d6be1e3bb9bcb72f79c6c14768f00`, `php -l` PASS i **4.255/4.255 PASS** de casos incloent càlcul percentual, import fix, preu fix, modes 0/1, proteccions de net i conservació fiscal. En el mateix tall s'han reexecutat regressions de 53+26+12+14.343+40, amb un total de **18.729 comprovacions PHP PASS** sense DB. [Evidència](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-sequential-accum-calculation.md).

**Infraestructura fiscal aprofitada:** `sif/tests/Offline/Uc020cSequentialFiscalProjectionOfflineTest.php` està preparat i inclòs al preflight/CI per comprovar la factura sintètica de curs 100 € amb dues línies negatives 20 + 8 €, o una única línia 10 € quan ACUM=0, i fraccions 36 + 36 €. **No hi ha PASS natiu acreditat d'aquest test SIF específic**; no s'ha escrit ni emès cap factura real.

**NO-GO del checkout real encara:** el writer transaccional de codi/claim CAS és propietat de #967, el PriceGuard i la UI de reconfirmació són de #963, i falta el snapshot immutable de dues components amb lectura/verificació PAY/SIF. `CourseTemporalPromotionAccumulationPolicy` manté el gate `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY` fins que el claim i la prova fiscal estiguin integrats. `descomptes.TIPUS=15` és una categoria d'oferta, **no és el 15 %**, i la seva prioritat amb documentals segueix pendent, sense canvis de regla. No s'han executat DDL, flags, FTP, MySQL d'entorn, Redsys, AEAT, merge ni desplegament.

---

### Històric anterior, SUPERAT PARCIALMENT per DEC-UC020C-2026-10-17-02


## Tall addicional 17/10 — paritat percentual extensiva i frontera TIPUS=15

**Implementat en PR #978:** test determinista `sif/tests/Offline/Uc020cPercentageParityPropertyOfflineTest.php` amb els **motors reals** `CourseTemporalPromotionProof` (WEB) i `TemporalCourseSnapshotPolicy` (SIF). PHP 8.4.24 **14.343/14.343 PASS** de percentatges 1..99 sobre tarifes i fronteres d'arrodoniment en cèntims. Els quatre fitxers requerits del test tenen SHA Git blob local idèntic al remot, incloent el nou test `2714b042452edb6bf1528f486d3f82988c26f21e`. Lint de PHP PASS. No hi ha simulació de MySQL ni emissió de cap factura. Prova afegida al workflow, al preflight global i a l'aïllament de runners. [Evidència exacta](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-percent-acum-decision.md).

**TIPUS=15**, decisió de prioritat encara no aprovada: exemple verificable de la discrepància segura: base 100 €, tipus15 a 85 €, tipus14 a 80 €, casella documental marcada. El preview pot descartar 15, mentre el selector immutable el continua prioritzant, i es retorna `COURSE_TEMPORAL_PRECEDENCE_CHANGED` abans d'alta. Aquesta discrepància conserva fail-closed i no altera imports, però requereix selecció consistent al front #963. [Exemple llegible](2026-10-17-tipus15-exemple-de-reconciliacio.md); 7/7 comprovacions estàtiques de fonts GitHub a `web/tests/uc020c_type15_pending_boundary_test.cjs`, dins de CI/preflight. No es modifica el PriceGuard/JS de l'altre front.

**NO-GO idèntic:** acumulació real amb `ACUM=1` sense fórmula acordada i snapshot fiscal doble, tests MySQL de 2 sessions/RedSys/SMTP/AEAT/E2E, CI sense passos d'execució acreditats, flags i migracions sense activació. Cap merge, FTP ni dades.

---

### Històric anterior (no equiparar amb aquest tall)



## Tall vigent 17/10/2026 — decisions percentuals i ACUM

**Decisions acordades parcialment per la responsable i registrades:** [DEC-UC020C-2026-10-17-01](../../../00-control/01-governanca/DEC-UC020C-2026-10-17-01.md).

- `descomptes.PERCENTATGE` és **el percentatge sobre `preu.IMPORT` base**, no un indicador d'import fix. La lectura antiga que interpretava `PERCENTATGE=0` com a preu net fix queda **SUPERADA PER la DEC-UC020C-2026-10-17-01**. WEB prova exacta, SIF policy, factura final i CHECK SQL actualitzats per rebutjar el mode fix implícit; percentatge 1–99 amb net positiu i reducció positiva, quadrat a cèntims amb `descomptes.PREU`.
- L'acumulació d'una promoció temporal només es pot considerar quan el **registre del codi a `promocions` té `ACUM=1`**. El gate nou `CourseTemporalPromotionAccumulationPolicy` consulta el valor al WEB real, abans d'IDPAG i correu, i denega 0, NULL, falsificacions, files duplicades i procedència `trobades`.
- **PENDENT DE DECISIÓ / NO-GO PARCIAL:** `ACUM=1` no especifica en quin ordre ni sobre quina base es calcula el segon descompte. Fins a confirmar la fórmula, congelar les dues components, el claim CAS de #967 i el fraccionament/factura SIF, també deneguem `ACUM=1` amb error explícit `COURSE_TEMPORAL_STACKING_SNAPSHOT_NOT_READY`. Aquesta protecció evita factures netes sense prova doble, però **no equival a stacking ja implementat**.
- `TIPUS=15` i opcions documentals segueixen amb tractament conservador i poden requerir reconfirmació. No s'ha aprovat una prioritat alternativa; PriceGuard, preview i UI continuen sota #963.

**Proves PHP natives locals, amb fitxers 100 % coincidents amb els blobs de GitHub:** 53/53 prova comercial, 26/26 gate ACUM, 12/12 coherència directa WEB→SIF, 40/40 guard fiscal final, **131/131 PASS**, 9 lints PASS. [Evidència completa i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-percent-acum-decision.md). El preflight conjunt (22 proves) i els tests mysqli complets del nou HEAD no tenen encara PASS natiu acreditat; CI amb steps buits no prova l'execució.

**Estat:** documentat i codi implementat EN BRANCA #978, no a `main`; proves unitàries anteriors parcials, E2E MySQL/Redsys/SIF i decisió de fórmula combinada pendents. Cap merge, SQL, FTP, flag ni desplegament.

---

### Històric anterior (SUPERAT PARCIALMENT per DEC-UC020C-2026-10-17-01)



## Tall 17/10 — protecció al constructor fiscal final (vigent)

**Codi implementat a #978; encara NO a main.** La ruta d'intenció signada i persistent Redsys pot invocar `LegacyCourseInvoicePayloadBuilder::build()` directament, sense passar pel paràmetre opcional `discountSnapshot` de la facturació legacy manual/Redsys. Els guards dels serveis només cobrien els overrides explícits, no un snapshot d'intent malformado o incomplet.

**Correcció:** `TemporalCourseInvoiceSnapshotGuard::assertReady()` és ara una frontera addicional abans de calcular les línies del constructor fiscal compartit. Per a qualsevol matrícula TIPUS_DESC 11–99 (o qualsevol origen PROMOCIO_TEMPORAL), exigeix descompte amb procedència WEB congelada, identitat positiva, import base/descompte/net exacte i coherent amb `inscripcions.A_PAGAR`, mode-percentatge sense divergència i total de contracte inalterat en fraccionaments. No permet codis manuals ni components d'acumulacions no aprovades. La via dels altres tipus d'inscripció no canvia. **No reemplaça la validació de fingerprint ni dona autenticitat criptogràfica a un payload arbitrari**: aquestes proves corresponen al lector/snapshot WEB en el moment de construir la intenció.

**39/39 PASS PHP natiu executat**, dues lints, i SHA de dos fitxers idèntics als de GitHub: `6a3beab...` per al guard i `258e743...` per al test. La prova és offline, sense emetre factura. S'afegeix a `sif/tests/Offline`, al preflight (20è executor), al workflow, al `sifFiles` de PAY i al wiring del builder. [Evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-final-fiscal-guard.md).

**NO-GO encara:** aprovació PERCENTATGE/TIPUS=15/acumulacions; reconciliació amb #963; prova completa del constructor PDO/intent sobre el checkout real, BD amb dues sessions, Redsys sandbox, migrations/triggers i grants, factura/PDF/AEAT, E2E DEV/PRE. Cap merge, FTP, SQL aplicat, flags ni desplegament.

---

### Apartats històrics anteriors (SUPERATS PARCIALMENT pel guard del constructor)



## Tall 17/10/2026 — preflight offline i flags de publicació (vigent)

**Codi de la PR #978, sense merge ni desplegament:** el control `TemporalCourseManualAmountGuard` rebutja tots els floats en els cobraments manuals UC-020c, fins i tot quan es mostren com `80.00`: no existeix prova que el valor original no hagi perdut decimals. La ruta històrica no temporal continua sense aquest bloqueig.

**Prova nativa exacta:** PHP 8.4.24, `git hash-object` de les tres fonts PHP == blobs remots: `SifException.php` `666b776...`, `TemporalCourseManualAmountGuard.php` `43584ee...` i `Uc020cTemporalManualAmountOfflineTest.php` `3fe6c8a...`. Tots 3 lints PASS, prova **26/26 PASS**. Consulta [evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-preflight-code-and-flags.md).

**Cutover encara OFF:** WEB-DEV inclou `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED=0` i `WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=0`; SIF-DEV inclou `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED="0"` i `SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED="0"` als exemples versionats, sense modificar els processos reals. Les 12 comprovacions estàtiques de paritat configuració/codi/manifest passen sobre GitHub. El manifest PAY/SIF conserva els nous serveis de `main` i inclou els sis fitxers comercials de UC-020c.

**Tancament de proves sense intervenció d'entorn:** `sif/scripts/preflight-uc020c-code-release.cjs` agrupa 19 regressions PHP/Node offline en processos aïllats i sense traspassar credencials, falla si falta un executable i mai atorga GO de desplegament. 19/19 rutes existents verificades, 9/9 fonts JS sintàcticament vàlides a la font; el runner complet i la CI nativa **NO S'HAN EXECUTAT** al checkout íntegre perquè el repositori privat no és accessible des del contenidor local i GitHub Actions informa `failure` sense passos.

**NO-GO persistent:** cal decisió expressa sobre `TIPUS=15`, `PERCENTATGE` i acumulacions; conciliació guard/preview #963, migracions WEB, triggers amb permisos DBA, InnoDB dues sessions, pagament Redsys, factura fiscal i E2E DEV/PRE. No afegir una aprovació no concedida al registre de decisions.

---

### Seccions anteriors, conservades (SUPERADES PARCIALMENT pel tall 17/10)



## Tall UC-020c — manifest PAY/WEB complet (17/10/2026)

**Defecte d'integració corregit a la PR #978:** `sif/config/pay-domain-deployment.json` usa llistes tancades `sifFiles` i `webRuntimeFiles` per construir la distribució FTP. Les quatre classes SIF noves i els dos helpers WEB de promoció temporal no hi figuraven; el constructor `sif/scripts/build-pay-dev-overlay.cjs` pot refusar un SIF incomplet o, en el cas de les dependències WEB, ometre'n els fitxers.

Ara es declaren exactament una vegada les dues classes SIF de repositori `TemporalCourseSnapshotPolicy` i `TemporalCourseSnapshotReader`, les dues de servei `TemporalCourseDiscountOverrideGuard` i `TemporalCourseManualAmountGuard`, i les classes WEB `CourseTemporalPromotionEnrollment` i `CourseTemporalPromotionProof`. `ajax/enviarInscripcio.php` ja hi constava a `webFiles`; no es duplica. No es restaura un manifest històric sobre els fronts nous; l'edició preserva totes les entrades més recents de `main`.

**11/11 PASS de verificació estàtica**, executada directament sobre els blobs de GitHub, de l'inventari, de la unicitat i del constructor del paquet. Test versionat `web/tests/uc020c_release_manifest_contract_test.cjs` i afegit a CI. [Evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-discount-override-offline.md).

**NO-GO d'entorn:** no s'ha generat cap paquet, executat cap script FTP, aplicat DDL, instal·lat triggers, activat flags, creat factures ni fet cap merge. El nou manifest resol la dependència de codi, no acredita l'entorn ni suposa aprovació funcional.

---

### Talls anteriors (SUPERATS PARCIALMENT pel manifest de publicació)



## Tall UC-020c de cèntims manuals exactes i suite aïllada — 17/10/2026

**Implementat en branca, sense merge ni entorn:** `TemporalCourseManualAmountGuard` compara la representació decimal *original* del cobrament manual amb l'import que `ManualCourseInvoiceService` ha normalitzat. El lector comercial ja ha identificat la matrícula: només s'aplica quan `TIPUS_DESC` és 11–99 o l'origen del descompte congelat és `PROMOCIO_TEMPORAL`. Rebutja 409 si hi ha exponent (`8e1`), subcèntims (`80.001`), zeros inicials, valor no positiu o divergència amb l'import normalitzat. Es conserva la ruta manual no temporal i tota la integració UC-106/107; cap lògica nova de càlcul comercial.

**Punts de control als dos serveis SIF:** `loadByIdpag` immutable → en el manual, validació exacta de l'import original → `TemporalCourseDiscountOverrideGuard::assertAllowed` → només aleshores un override d'un tipus no temporal → payload/factura. En Redsys, el control de notificació `VALIDATED` i el guard d'override es mantenen abans de construir factura. Sense dades alternatives per UC-020c.

**Evidència nativa PHP amb SHA originals:** guard d'override **22/22 PASS**; validador manual de cèntims **25/25 PASS**; servei manual de producció amb repositoris/emissor mock **16/16 PASS**; servei Redsys de producció amb dependències mock **13/13 PASS**. Node de cablejat **12/12 PASS** sobre els quatre fitxers reconstruïts idèntics als blobs GitHub. Els nou runners PHP UC-020c s'han mogut atòmicament a `sif/tests/Offline/`, fora de la càrrega massiva `Unit/*Test.php` de `run-tests.php`; **23/23 PASS de verificació estructural** de la carpeta i del workflow. Veure [evidència i SHA](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020c-discount-override-offline.md).

**No executat:** integració amb base de dades real, PHP E2E, Redsys real, factures reals, AEAT, SMTP, triggers/grants, desplegament, migracions i flags. La prova d'imports manuals no acredita l'emissió de factura real. Les decisions `TIPUS=15`, `PERCENTATGE` i acumulacions continuen **PENDENT DE DECISIÓ**; #963 segueix propietària del guard/preview. **UC-020c encara NO-GO d'entorn i validació funcional.**

---

### Talls anteriors (SUPERATS PARCIALMENT per la validació d'import manual)



## Tall 17/10/2026 — override fiscal manual/Redsys (vigent)

**Defecte de codi confirmat i corregit en #978, encara NO INTEGRAT:** els dos serveis `RedsysCourseInvoiceService::issueFromValidatedNotification()` i `ManualCourseInvoiceService::issueFromLegacyCoursePayment()` acceptaven `discountSnapshot` opcional i podien assignar-lo a `$snapshot['discount']` **després** de carregar la prova immutable validada pel lector de matrícula WEB. Aquest camí alternatiu podia substituir l'import o l'origen de la promoció temporal de UC-020c, malgrat el fingerprint i IDPAG d'origen.

**Solució:** `sif/src/Service/TemporalCourseDiscountOverrideGuard.php`, invocat pels dos serveis immediatament després de `loadByIdpag()` i abans de qualsevol assignació de l'override. Rebutja amb conflicte 409 tots els tipus temporals `TIPUS_DESC` 11–99 i qualsevol `origin=PROMOCIO_TEMPORAL`, fins i tot si l'override és idèntic o falta accidentalment el bloc de descompte. Per a `discountSnapshot=null` conserva el snapshot WEB normal; per a tipus no temporals manté la ruta històrica explícita, sense ampliar privilegis ni cap interpretació fiscal nova.

**Proves nadiues independents executades localment, sense entorn extern:** `sif/tests/Offline/Uc020cTemporalOverrideGuardOfflineTest.php` amb **22/22 PASS** i `php -l` PASS sobre els tres fitxers, amb `git hash-object` local exactament igual als SHA de GitHub. `web/tests/uc020c_fiscal_override_wiring_test.cjs`: `node --check` PASS; **9/9 asserts estàtics** executats sobre els blobs actuals de GitHub confirmen l'ordre correcte de les dues rutes. El test Node contra el checkout complet està inclòs al workflow, però no té encara execució nativa acreditada. Evidència: `documentacio/05-proves-i-evidencies/UC-020/2026-10-17-uc020c-discount-override-offline.md`.

**NO-GO restant:** l'override corregit no equival a un intent Redsys real, ni a una factura/PDF/AEAT emesa. Falten les decisions `TIPUS=15`, `PERCENTATGE` i acumulacions, reconciliació de #963, migració i triggers/grants de WEB, concurrència MySQL/HTTP, Redsys i proves E2E. Sense merge, deploy, FTP, secrets, migracions ni flags.

---

### Tall anterior (SUPERAT PARCIALMENT per l'enduriment d'override)



## Tall 17/10/2026 — protecció SQL contra mutació del snapshot

**Publicat en la PR #978, no integrat ni executat en cap BD.** El fingerprint SHA-256 comercial valida consistència de dades i identitat, però no és una signatura criptogràfica: un editor amb permís de modificar la fila i recomputar l'empremta podria reescriure la història comercial. Per tant, la **immutabilitat de la taula necessita protecció real a nivell BD**, no només la validació SIF.

- **Migració additiva nova, només per desplegament aprovat**: `web/database/migrations/2026_10_17_course_enrollment_temporal_immutability.sql`. Dos triggers MySQL `BEFORE UPDATE` i `BEFORE DELETE` emeten `SIGNAL SQLSTATE '45000'`. La migració és CREATE-only: una segona execució no substitueix silenciosament triggers existents. Abans s'ha d'haver aplicat `2026_10_16_course_enrollment_temporal_snapshot.sql` i confirmat l'entorn WEB concret.
- **Permisos mínims exigibles al cutover**: el procés WEB normal només ha de tenir SELECT/INSERT sobre `course_enrollment_temporal_snapshot`; el lector WEB utilitzat per SIF només SELECT; cap compte d'aplicació amb UPDATE, DELETE, DROP, ALTER o TRIGGER sobre aquesta taula. Els triggers tampoc protegeixen contra un DBA privilegiat que els elimini. Comprovar els GRANTs amb l'administrador, sense versionar usuaris, secrets ni credencials.
- **Verificació per administrador**: el postflight versionat fa SELECT sobre `information_schema.TRIGGERS` i n'examina EVENT_MANIPULATION, ACTION_TIMING i ACTION_STATEMENT de les dues definicions. MySQL només exposa aquests metadades a usuaris amb privilegi TRIGGER; **no s'ha d'atorgar TRIGGER al PHP runtime únicament per permetre aquest SELECT**. Aquest control pertany al DBA, no al login ordinari WEB.
- **Test versionat de contracte sense BD**: `web/tests/uc020c_immutability_sql_contract_test.cjs`, integrat a `.github/workflows/uc020c-temporal-offline.yml`. Les **9/9 condicions estàtiques** s'han comprovat sobre els blobs GitHub en aquesta revisió, sense execució Node del checkout complet ni MySQL. Els triggers són un prerequisit del GO d'entorn; la PR continua **DRAFT / NO-GO**.

**NO EXECUTAT**: cap CREATE TRIGGER, proves d'UPDATE/DELETE en MySQL real, grants, FTP, flags, E2E o merge. No es modifica `original/` ni `codi-drive/`. Aquesta peça no aprova la precedència `TIPUS=15` ni les acumulacions.

---

### Seccions històriques (SUPERADES PARCIALMENT pel requisit SQL d'immutabilitat)



## Tall incremental 17/10/2026 — TIPUS=15 sense aprovació nova

**Revalidació:** PR #978 manté el camí temporal en draft, sense fusió/activació. S'han afegit **dues regressions versionades** a `web/tests/uc020c_temporal_mysqli_simulated_test.php`: promoció TIPUS=15 quan existeix una altra regla aplicable de més prioritat amb el mateix preu net → `COURSE_TEMPORAL_PRECEDENCE_CHANGED`; dues files TIPUS=15 solapades → `COURSE_TEMPORAL_RULE_AMBIGUOUS`. El codi falla tancat i **no decideix** en lloc de l'equip la precedència ni la compatibilitat amb descomptes documentals.

SQL nou `web/database/diagnostics/2026_10_17_uc020c_type15_precedence_readonly.sql`: dos recomptes agregats de solapament entre TIPUS=15 i altres tipus 11–99, i entre dues files TIPUS=15. **NOMÉS SELECT, NO EXECUTAT**; no es consulta cap dada personal ni s'actualitzen regles.

Aquests nous tests/SQL estan **PUBLICATS EN BRANCA però NO EXECUTATS de forma nativa en aquest tall**. No s'hereten els PASS dels HEAD anteriors per atribuir-los al nou HEAD. Dependència funcional encara a #963; sense cap PR competidora sobre PriceGuard/frontend. Cap merge, FTP, DDL, flags ni desplegament.

---

### Talls històrics anteriors — SUPERATS PARCIALMENT


## Tall vigent — concurrència i comprovació de matrícula persistida (16/10/2026)

**Estat:** codi UC-020c IMPLEMENTAT EN BRANCA, PASS PHP offline; **NO-GO d'entorn i fusió**. **SUPERADA PARCIALMENT** qualsevol conclusió anterior que atribuïa prou protecció contra phantoms només a la presència de `FOR UPDATE`, sense especificar índex ni nivell d'aïllament.

1. **Preflight WEB abans d'IDPAG/SMTP:** schema InnoDB, PK exclusiu ID_INSC, aïllament MySQL `REPEATABLE-READ`, index exacte `descomptes.idx_desc_price_window` amb prefix (`ID_PREU`,`DATAI`); anomalia = error abans d'efectes externs. La relectura transaccional força `FORCE INDEX (idx_desc_price_window)` i `FOR UPDATE` per conservar el rang fins a commit. Els nivells sense gap locks (p. ex. READ COMMITTED) fallen tancats. Aquesta és una condició de seguretat de codi, no una comprovació de l'hosting. Veure https://dev.mysql.com/doc/refman/8.4/en/innodb-transaction-isolation-levels.html.
2. **Confirmació del resultat real de l'INSERT:** després de l'INSERT d'`inscripcions` i abans del snapshot fiscal, nova lectura `FOR UPDATE` del registre concret i contrast en cèntims amb la prova comercial (IDPAG, A_PAGAR, TIPUS_DESC, CURS, MES). Si la BD ha convertit o modificat l'import o dades del context, rollback conjunt de matrícula/receipt UC-107/snapshot.
3. **Recuperació i comunicacions:** no es modifica el contracte SMTP de UC-106 ni el mutex d'UC-107; conserven journal, receipt i catch(Throwable). Això no converteix els correus pre-INSERT en comunicacions transaccionals: el problema de fallada després d'un SMTP correcte continua al front UC-106 i necessita verificació/recuperació operacional, sense duplicar mailer.
4. **Factura/fraccions:** `TemporalCourseSnapshotPolicy` lliura base, reducció i net congelats al payload. `CourseInstallmentDiscountAllocator` existent manté la reducció acumulada única entre diversos cobraments; nou test directe del contracte (sense escriure factura).
5. **Dependències que NO s'han duplicat:** #963 segueix propietària de preview/PriceGuard i de la regla funcional de precedència TIPUS=15. S'ha publicat l'escenari de divergència a la conversa de #963. Cap decisió sobre acumulació o semàntica de PERCENTATGE ha estat suposada com aprovada.

**PASS de proves executades amb PHP 8.4.24 i blobs GitHub verificats:** 51/51 regla WEB; 36/36 adaptador mysqli simulat (inclou RR, índex, mode/id import igual, lectura matrícula persistida i errors); 15/15 intent signable; 11/11 reader PDO; 20/20 fraccionament fiscal. **Revisió estàtica separada:** 74/74 contracte DDL/WEB/SIF i 24/24 recorregut PAY-intent-callback-builder, sense executar Node sobre checkout complet. Evidència: `documentacio/05-proves-i-evidencies/UC-020/2026-10-16-uc020c-offline-php.md`.

**NO EXECUTAT i no assumit GO:** InnoDB dues sessions, proves reals de phantoms/deadlocks, migració, dades catàleg, SMTP, Redsys, factura/PDF/QR, AEAT i PRE/E2E. Els flags WEB/SIF temporals continuen OFF. Aquest SHA no està integrat a main fins merge autoritzat.

---

### Històric de talls anteriors (SUPERATS PARCIALMENT pels guards actuals)

## Tall d'enduriment del lector — 16/10/2026 (vigent)

**IMPLEMENTAT EN BRANCA / NO-GO DE MERGE I ENTORN.** L'alta WEB prova ara també, abans de reservar IDPAG o enviar correus, que `course_enrollment_temporal_snapshot` té **PK únic, exclusivament `ID_INSC`** (informació de `information_schema.STATISTICS`). Una taula amb les columnes correctes però amb PK compost/absent és rebutjada. El lector PAY/SIF està separat com a `TemporalCourseSnapshotReader`: selecciona estrictament per ID_INSC, exigeix exactament una fila i falla tancat si falten la taula, la fila o hi ha duplicats; delega la coherència comercial i fingerprint v2 a `TemporalCourseSnapshotPolicy`. No consulta la tarifa mutable ni emet factures.

**Evidències natives sense BD**: 51/51 prova pura WEB, 21/21 prova mysqli simulada de selector+PK, 15/15 validador d'intenció SIF, 11/11 lector PDO real sobre spy, 13/13 smoke extra de política SIF; lints PASS. **67/67 comprovacions estàtiques** de correspondència entre DDL, WEB, lector i SIF, no s'han executat amb Node sobre el checkout complet. Fonts, SHAs i comandes al document `documentacio/05-proves-i-evidencies/UC-020/2026-10-16-uc020c-offline-php.md`.

**Continua NO EXECUTAT**: prova PDO-spy del *builder* fiscal real en checkout complet, InnoDB 2 sessions i detecció de phantoms, alteració catàleg concurrent, HTTP, SMTP, Redsys, factura/AEAT, PRE i E2E. Decisions `TIPUS=15`, `PERCENTATGE` i acumulacions encara pendents d'aprovació; #963 és propietària del preview/PriceGuard. Ni DDL executat, ni flags activats, ni FTP, ni merge, ni desplegament.

---

### Tall anterior (SUPERAT PARCIALMENT pels guards PK i lector estricte)

## Tall més recent — snapshot comercial immutable v2 (16/10/2026)

**Estat:** IMPLEMENTADA EN BRANCA, proves PHP offline PASS, **NO-GO** de merge/desplegament/flags fins decisions de negoci i verificació d'entorn. **SUPERADA PARCIALMENT** la descripció anterior de fingerprint v1 i de validació contra la tarifa/hores actuals de `curs`.

La matrícula WEB congela ara **ENROLLMENT_COURSE_CODE, ENROLLMENT_HOURS i ENROLLMENT_EDITION** juntament amb el curs/edició de la fila `descomptes`, ID_PREU, import base/net, percentatge, instant i vigència. El fingerprint SHA-256 porta la versió de domini **UC020C:ENROLLMENT:v2** i inclou les tres dades seleccionades, però no l'instant de relectura per evitar rebutjos falsos després de segons d'espera o lock. El SIF valida el context original contra `inscripcions.CURS/MES` i no contra `curs.ID_PREU/HORES` actuals, que poden canviar amb el temps. Mai recalcula la reducció contra la taula mutable `descomptes`.

**Migració additiva versionada però NO EXECUTADA:** `web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql` incorpora els tres camps congelats. El preflight d'esquema WEB verifica explícitament totes les columnes abans de reservar IDPAG; un esquema anterior falla tancat. Diagnosi agregada postmigració, només SELECT, a `web/database/diagnostics/2026_10_16_uc020c_snapshot_postmigration_readonly.sql` (no executada).

**Evidència executable:** PHP natiu sobre SHA de GitHub: **51/51 WEB proof PASS, 19/19 mysqli simulat PASS, 15/15 SIF intent PASS**, i harness comercial SIF addicional 13/13 PASS (adaptat al nou context). Lints dels sis fitxers originals PASS. **64/64 PASS de comprovacions estructurals** sobre DDL/WEB/SIF, no Node/MySQL real. Informe i SHA: `documentacio/05-proves-i-evidencies/UC-020/2026-10-16-uc020c-offline-php.md`. Test del lector complet PDO i builder de factura publicat però sense execució nativa acreditada.

**Pendents de GO:** aprovació de política `PERCENTATGE` i `TIPUS=15`, acumulacions, #963 (guard/preview/JS encara en draft), DDL i dades reals, prova 2 sessions InnoDB/phantoms, idempotència Redsys, factura de dues línies en el SIF real i E2E DEV/PRE. Cap merge, FTP, migració o activació de flags.

---

### Històric anterior, preservat (SUPERAT PARCIALMENT pel tall v2)

## Tall vigent de compatibilitat UC-106/UC-107 — 16/10/2026 (SUPERADA PER)

**BASE revalidada per a l'alta WEB:** main@1253b53091fbee6b62f107f80cffe83199d0d39b. El fitxer web/ajax/enviarInscripcio.php ha estat reconstruït sobre aquest codi canònic després de la integració UC-107, conservant Uc107EnrollmentWriteScope, Uc107EnrollmentReceipt, journals UC-106 i tota la neteja en catch(Throwable).

**SUPERADA PER AQUEST TALL** la descripció anterior segons la qual UC-020c difereix les tres notificacions de la fase pre-INSERT a postcommit. Això competia amb la decisió/recuperació que ara és integrada per UC-106/UC-107. UC-020c conserva el transport SMTP i l'acreditació Uc106EnrollmentAttemptJournal::requireMailConfirmed segons main, inclosos els seus efectes abans de l'INSERT. No introdueix un segon outbox ni un worker alternatiu. La recuperació de fallades de correu és la del front propietari UC-106, encara pendent de verificació real.

**Ordre actual verificat estàticament:** mutex acadèmic UC-107 + receipt per intent → preu autoritatiu WEB → preflight de dades i taula temporal abans IDPAG/SMTP → journal/IDPAG i correus UC-106 → mateixa transacció UC-107: relectura de regla FOR UPDATE, fingerprint, INSERT matrícula, INSERT snapshot temporal, completar receipt UC-107, COMMIT → notificacions posteriors. Els errors en el preflight, inclòs flag OFF o preu canviat, **llancen una excepció** que passa pel catch global i allibera el mutex; dins de la transacció fan rollback de tots els escrits del lot.

**26/26 PASS de comprovacions estructurals** recalculades sobre els blobs GitHub de l'alta ja reconciliada, adaptador, lector SIF i migració. **PHP natiu offline**: prova pura 47/47 PASS amb hashes Git; política fiscal pura 13/13 PASS en harness amb SifException de test; adaptador WEB 18/18 PASS amb mysqli simulat i guard de cèntims reduït. Evidència a documentacio/05-proves-i-evidencies/UC-020/2026-10-16-uc020c-offline-php.md. No equival a proves amb mysql, HTTP ni E2E.

**Gates exclusius nous (només codi; OFF per defecte):** WEB requereix simultàniament WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED, WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED i WEB_COURSE_TEMPORAL_PROMOTION_ENABLED=1; SIF exigeix SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1 i SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED=1. Activar cupó UNIQUE/MEETING no pot activar UC-020c accidentalment. La gestió d'entorn/flags roman pendent de GO i NO s'ha realitzat.

**NO-GO**: migració sense executar; flags sense activar; diferències amb #963 encara en branca; PERCENTATGE, cas TIPUS=15 i acumulacions pendents de confirmació; concurrència real InnoDB i recuperació d'intents i emails requereixen evidències d'entorn. Cap merge, FTP o desplegament.

---

### Apartats anteriors (històric; consulti primer el tall vigent)


## Implementació incremental posterior — 16/10/2026

**Estat de codi: IMPLEMENTADA EN BRANCA per al camí temporal no ambigu, subjecta a gates. Estat UC: PARCIAL / NO-GO d'entorn i integració.** Aquest apartat **SUPERA PARCIALMENT** l'auditoria inicial de més avall quan descriu la falta absoluta de caller/persistència/lector. No supera les decisions funcionals ni acredita execució real.

### Recorregut implementat a la PR #978

1. **Preu i selecció.** `web/ajax/enviarInscripcio.php` conserva `CourseRegistrationPriceGuard` com a font autoritativa. Sense aquest guard, TIPUS 11–99 ara falla tancat. Si hi ha promoció temporal, abans de reservar IDPAG comprova flag WEB, engines InnoDB i taula snapshot, i revalida la fila del catàleg amb `CourseTemporalPromotionEnrollment::selectedProof()`. Cap import, ID o percentatge de la fila prové del navegador.
2. **Concurrència / alta.** Dins de la mateixa transacció InnoDB que `INSERT inscripcions`, fa `SELECT ... FOR UPDATE` tant del preu com del catàleg, compara l'empremta amb la primera lectura i escriu `course_enrollment_temporal_snapshot` vinculada per ID_INSC i IDPAG. Si una regla canvia o la fila és ambigua, retorna error i fa rollback. Prioritza TIPUS desc com el preview; davant dues files del mateix TIPUS al capdamunt, rebutja en comptes de triar arbitràriament.
3. **Tipus i format.** El helper pur `CourseTemporalPromotionProof` conserva ID_PREU, ID, TIPUS, àmbit curs/hores/edició, inici/fi d'efecte en epoch, instant de validació, base/net/reducció en cèntims, PERCENTATGE (0 = import; >0 = percentatge que ha de quadrar a cèntim) i hash SHA-256 no PII. Aquesta semàntica és una política conservadora de validació del codi, **no una nova aprovació funcional**.
4. **SIF.** El lector canònic `LegacyCourseSnapshotRepository` reconeix TIPUS 11–99 i només hi aplica la prova de `course_enrollment_temporal_snapshot` quan `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED=1`. Sense flag, esquema, fila o coherència amb IDPAG/A_PAGAR, falla tancat. `TemporalCourseSnapshotPolicy` recalcula el fingerprint i valida identitat, curs/hores, edició, temps i imports **sense** llegir `descomptes`. El builder existent `LegacyCourseInvoicePayloadBuilder` i `InvoiceDiscountLineSplitter` generen una línia de curs bruta i una línia de reducció negativa, sense duplicar el descompte.
5. **Comunicacions.** En aquest camí, els tres objectes SMTP abans de l'INSERT se substitueixen per notificacions diferides **després** del commit. No s'inventa un outbox idempotent: si el procés mor després de commit o un SMTP falla, queda una incidència de recuperació operacional **encara pendent de resolució durable**. La resta de notificacions legacy postcommit no es reescriuen.

### Contractes i límits comprovats a l'esquema candidat

- A `web/database/schema-next/web_dev_greenfield_2026-10-10.sql` i al candidat de l'11/10, `descomptes.TIPUS` i `PERCENTATGE` són `INT`, `PREU` és `DECIMAL(10,2)`, `DATAI/DATAF` són `TIMESTAMP`, `preu.IMPORT` és `INT` i `inscripcions.A_PAGAR` és `DECIMAL(10,2)`. Això és **evidència d'esquema versionat**, no comprovació de la BD desplegada.
- **Oferta temporal 100% (net zero): bloquejada** a WEB i SIF en aquest recorregut fins que hi hagi una operació autoritzada de contraprestació nul·la. El circuit fiscal de cobrament actual exigeix import positiu i no es pot crear una factura de bestreta imaginària per zero.
- **Transacció de promoció:** les comprovacions `FOR UPDATE` eviten canvis sobre les files llegides; un productor extern del catàleg que insereixi regles noves fora del mateix protocol i nivells d'aïllament pot generar `phantoms`. Requereix prova d'integració transaccional, revisió d'índexs i coordinació amb qui manté `descomptes` abans de GO.

### Contracte de migració i activació

- DDL **nou i additiu** `web/database/migrations/2026_10_16_course_enrollment_temporal_snapshot.sql`; no modifica la taula compartida UNIQUE/MEETING i no conté backfill. **Versionat, NO EXECUTAT.**
- `preu`, `descomptes`, `inscripcions` i nova taula han d'estar en InnoDB. Convé confirmar el pla d'índexs, `WEB_DB_NAME`, zona horària MySQL i validesa real de les dades de catàleg abans de desplegar.
- Cap flag s'ha activat: WEB `WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED` i `WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED` i SIF `SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED` són portes independents. El flag WEB no prova el gate fiscal SIF.
- Aquest tall **no** altera `original/`, `codi-drive/`, REDSYS, worker, PHP del guard propietat de #963, ni modifica la fiscalitat històrica.

### Proves noves i límits

- `web/tests/uc020c_temporal_promotion_proof_test.php`: 46 casos purs acreditats sobre el HEAD inicial de #978; el nou test de net zero incrementa a 47 el conjunt publicat sense nova execució (no executar-lo no implica PASS del nou HEAD).
- `sif/tests/Offline/Uc020cTemporalSnapshotWiringTest.php`: proves noves pures i PDO spy per WEB proof → lector SIF → builder amb 2 línies, dades alterades, manca de snapshot i flag OFF.
- `web/tests/uc020c_enrollment_contract_test.cjs`: comprovacions estructurals del punt de relectura, transacció, inserció i correu postcommit.
- `.github/workflows/uc020c-temporal-offline.yml`: lints PHP i executors reals d'aquestes proves. **Sense steps acreditats al moment de publicar; NO EXECUTAT fins a obtenir CI.**
- **NO EXECUTAT:** MySQL real/dues sessions, proves de dades WEB, HTTP, SMTP, Redsys, fraccionament PAY real, factures AEAT, E2E DEV/PRE. Sense autorització d'FTP, migració, flags o desplegament.

### Bloquejos abans de considerar UC completada

1. Registrar aprovació funcional de PERCENTATGE=0/>0, casos TYPE 15 quan coincideix amb descomptes documentals i compatibilitat/precedència en multi-oferta. El codi actual rebutja silencis/permutacions dubtoses, no concedeix acumulacions no autoritzades.
2. Validar el contracte d'esquema i dades reals, aïllament de la transacció, índexs i impacte d'InnoDB amb dues sessions; sense aquesta comprovació no acreditar la protecció contra phantoms en tots els nivells d'aïllament.
3. Revalidar integració amb #963 oberta i canvis de #900/#933 ja incorporats a main. El seu HEAD no és codi integrat fins que es fusioni; no crear PR competidora del guard/UI.
4. Provar que totes les variants de fraccionament arriben a la factura amb `contract_total` i `paid_before` fiables. La regressió sense BD ara inclou dues fraccions simulades, però falta validar els reintents i el contracte de cobrament amb PAY/SIF i MySQL real.
5. Resoldre la recuperació durable dels errors postcommit/SMTP amb el front d'inscripcions si es requereix garantir entrega exacta; no afirmar que un log SMTP és una outbox.

**Cap merge a main, canvi d'entorn, migració, activació ni escriptura fiscal legacy.**

---

### Auditoria anterior — SUPERADA PARCIALMENT per l'apartat incremental

**Data:** 16/10/2026. **Base canònica fixada:** main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8.  
**Resultat:** **PARCIAL / NO-GO**: hi ha validació de preu, però no prova immutable UC-020c portada des de WEB a PAY/SIF. Un test pur amb PASS no és un checkout complet ni un GO. Cap merge, desplegament, FTP, migració BD, canvi de dades o activació de flag.

## Regla i fonts contrastades

UC-020c és la promoció **automàtica i temporal** del catàleg WEB **descomptes**, tipus 11–99, condicionada a ID_PREU, curs o hores, edició i data/hora inclosa de DATAI a DATAF (o fi oberta). **TIPUS no és un percentatge.** La tarifa base és preu.IMPORT; descomptes.PREU és el preu net de la regla. descomptes.PERCENTATGE és un camp diferent, que s'ha de verificar en cèntims. El tipus 15 té excepcions de compatibilitat a la previsualització; no es pot inferir prioritat ni dret només perquè la fila sigui dins el rang. No confondre UC-020c amb els codis personals de promocions (UC-020d) ni amb els codis de trobades (UC-117).

Acord de negoci que continua vigent: preu original i reducció(es) en línies fiscals diferenciades, també quan el pagament és fraccionat (DEC-FRAC-2026-10-11-03). Validar i **congelar** identitat de la regla comercial, context, vigència, preu base, import net, reducció, percentatge coherent, instant i versió de la decisió **abans de la intenció**; mai recalcular des del catàleg mutable a l'arribada del callback de Redsys. No genera factura ni cobrament per si sola. Una promoció posterior a la factura correspon al circuit d'ajust/rectificació, no a editar una factura original.

**Procedència:** AGENTS.md; 00-control/01-governanca/registre-decisions.md i DECISIONS-FRACCIONAMENT-2026-10-11.md; esquema WEB greenfield 2026-10-10 (descomptes.ID, ID_PREU, TIPUS, CURS, MES, PERCENTATGE, PREU, ORDRE, DATAI i DATAF TIMESTAMP); fitxa històrica documentacio-pendent-validacio/06-fitxes-funcionals/uc-020c.md (blob a3d29eb7...), UML/activitats documentacio-pendent-validacio/07-uml-integrat/uc-020c-aplicar-promocio-temporal.md (blob d11837ca...). **SUPERADA PER aquest contrast de runtime** qualsevol afirmació de l'UML històric que PromotionValidityService o el snapshot temporal ja siguin un recorregut executable: són objectiu/disseny; no s'elimina ni es reescriu l'històric. Aquest dossier no promociona automàticament les altres fitxes.

## Recorregut real verificat per lectura de codi (NO E2E)

1. **Presentació WEB:** web/InscripcioCurs.php carrega el JS web/js1619773569/mostrarInscripcions.min.js, que consulta web/ajax/calcularPreu.php. GET: codi, hores, idPreu, edicio, doc i flags de descomptes. El PHP llegat consulta preu i descomptes vigents; filtra CURS (curs/hores/TOTS), MES (edició/TOTS), ordena TIPUS desc i té tractament especial de 15, exalumnat, documents i Carnet Jove. Resposta TIPUS|PREU|MSG_INSC|MSG_INSC_MODAL; no hi ha ID/versionat de descomptes al contracte de preview. #963 prepara fallback AP/CJ en branca; no donar-lo per integrat.
2. **Validació d'alta WEB:** web/ajax/enviarInscripcio.php consulta CourseRegistrationDevActivation i, amb pricing habilitat, CourseRegistrationPriceGuard::validate() abans de reservar IDPAG, instanciar SMTP o INSERT. El guard consulta preu.IMPORT i descomptes.PREU vigents, mateix curs/hores/edició i TIPUS proposat; exigeix UNA fila del tipus sol·licitat, import <= base i match centèssim amb el preu mostrat. Si canvia o hi ha ambigüitat: HTTP 409/recalcul; el POST no és autoritat. DEV+web_dev activa aquest guard per defecte, PRE/PROD requereixen opt-in. Amb el guard OFF queden branques legacy no AP amb preu procedent del navegador: **NO-GO** 020c.
3. **Forat de persistència:** CourseRegistrationPriceGuard retorna base/net/discount_type, però cap row ID, inici/final, PERCENTATGE, regla/versionat ni discount per als tipus automàtics 11–99. enviarInscripcio desa A_PAGAR i TIPUS_DESC, però només inicia transacció i desa course_enrollment_pricing_snapshot quan promotion és array (codis UNIQUE o MEETING); per a 020c manca prova comercial congelada. El DDL actual només admet DISCOUNT_KIND UNIQUE/MEETING.
4. **Handoff i cobrament:** web/pagina_confirmacio_inscripcio_automatic.php → web/ajax/mostrar_confirmacio_inscripcio_automatic.php → PagamentCursAutomatic, amb IDPAG, estat de validació i import pendent. web/pagina_efectuar_pagament_automatic.php executa gates de tall (SIF_REDSYS_COURSE_CUTOVER_ENABLED i drenatge legacy) i crea intenció SIF a través de SifRedsysCourseIntentClient::create() amb /api/redsys/course-intent.php quan s'autoritza; no verifica per compte propi la regla temporal. Mai assumir que el tall és actiu.
5. **Fiscalitat:** callback signat/cua (UC-003) → sif/src/Service/RedsysCourseInvoiceService.php → sif/src/Repository/LegacyCourseSnapshotRepository.php → sif/src/Service/LegacyCourseInvoicePayloadBuilder.php → InvoiceService, pagament i assignació fiscal. El lector SIF depèn de SIF_COURSE_PROMOTIONAL_SNAPSHOT_READ_ENABLED (OFF per defecte), admet només UNIQUE/MEETING i no reconstrueix UC-020c. Sense discount fiable, el constructor pot rebre només net; així no hi ha acreditació de preu base + línia de descompte temporal. El builder **pot** transportar PROMOCIO_TEMPORAL/ID/import quan hi ha snapshot fiable, però no valida el catàleg ni el temps.
6. **Notificacions/documents:** l'alta instancia clients MailSMTPComvive abans d'INSERT; una eventual notificació no és transaccional amb l'alta. No acreditar enviament, reversió o outbox temporal fins a prova d'entorn. Les factures/PDF/QR corresponen al SIF després d'emissió, no al moment de triar la promoció.

### Errors i recuperació exigida

| Cas | Evidència i recuperació |
| --- | --- |
| Regla caducada, encara no vigent, edició o curs exclosos | Descompte no elegible; recalcular, reconfirmar i no prendre un preu de navegador. El preview i el guard poden divergir en selecció. |
| Dues regles same TIPUS/tarifa aplicables | El guard exigeix num_rows=1 i rebutja amb COURSE_DISCOUNT_NOT_UNIQUE; precedència per concretar sense triar arbitràriament. |
| Canvi abans de confirmar l'alta | El guard pot retornar COURSE_PRICE_CHANGED_RECONFIRM; falta ID+fingerprint i revalidació sota lock fins a commit. |
| Canvi entre alta i callback | No usar preu del catàleg actual per justificar l'operació anterior; falta el snapshot temporal: revisió/conciliació de l'intent, inscripció i factura. |
| Persistència fallida, SMTP parcial, PAY/SIF o worker fallit | Fail-closed, reintentar amb identitat i idempotència acreditades; no inventar cobrament ni fer escriptura fiscal legacy. Els mecanismes generals no proven la variant temporal. |
| Descompte concedit després de factura | UC-090/005: decisió fiscal i econòmica diferent; no mutar factura immutable ni refund automàtic. |

## Matriu fitxer per fitxer — SHA de main

| Ruta | SHA blob / comparació | Estat, front propietari |
| --- | --- | --- |
| web/ajax/calcularPreu.php | fd75ef966e3e46aeb01c3976e94d4d0c8fbb4653; **mateix blob** a codi-drive/web-actual, original 8f532306... | **Ja consolidat** preview llegat; **pendent d'adaptar** amb #963, no competir. |
| web/js1619773569/mostrarInscripcions.min.js | 62beec20edb7009eecb86b5b1288e2287a032c94; codi-drive b425a4bf..., original 73368bf3... | **Adaptat** a canònic, no restaurar origen; #957 i #963 en branques. |
| web/InscripcioCurs.php | 934c1a2519255e454e3fc452279817e98f2f4ac1; codi-drive/original 3dcdbc1e... | **Adaptat** a WEB; conservar-lo. |
| web/inc/CourseRegistrationPriceGuard.php | 20e5d4f3b33f444e6aeefd56aee836d1944d6025; classe nova canònica | **Ja consolidat** per preu; prova de regla temporal **pendent**; #963. |
| web/ajax/enviarInscripcio.php | e07c92e348e414e16296e76194e1a8450722facd; codi-drive 8bbb14c7..., original 2c730d91... | **Adaptat** amb proteccions actuals; snapshot TEMPORAL **pendent**; #900. |
| web/inc/CourseRegistrationPromotionGuard.php | 1fde33b90f89461e355f54431c254404bd96ab40; classe nova canònica | **Ja consolidat** per UC-020d/UC-117; #967. No és el servei temporal. |
| web/database/migrations/2026_10_14_course_enrollment_pricing_snapshot.sql | 5e3abb9f9aefbbeea66d60768e1b7ab80ce0d9e5 | **Versionat** per UNIQUE/MEETING; model TEMPORAL **pendent de disseny i DDL**. Cap migració executada. |
| sif/src/Repository/LegacyCourseSnapshotRepository.php | 759ef726bd145659ccffc880d2f02915ea56491b | **Ja consolidat** lectura de cupó, lectura temporal **pendent**; #933. |
| sif/src/Service/LegacyCourseInvoicePayloadBuilder.php | 84e74296781706bf9a029667448b5d601957c046 | **Ja consolidat** transport fiscal de snapshot, no validador comercial. |
| codi-drive/web-actual/Descomptes.php / original/web/Descomptes.php | mateix origen 538e4ca7... | **Substituït/fora del lot**: pàgina informativa, no autoritat del checkout. |
| web/inc/CourseTemporalPromotionProof.php | **nou en la present PR** | **Adaptat/afegit**: validació pura sobre fila seleccionada; encara sense caller. |
| web/tests/uc020c_temporal_promotion_proof_test.php | **nou** | **Afegit**: regressions sense BD. |
| web/database/diagnostics/2026_10_16_uc020c_temporal_catalog_readonly.sql | **nou** | **Afegit**: diagnosi selectiva només SELECT; NO EXECUTAT. |

**Diferent d'original no vol dir incorrecte**: preservar guards fiscals, separates WEB/PAY, transport signat i controls nous. No s'ha escrit ni desenvolupat dins codi-drive/original.

## Codi propi, proveïment i límits

La present PR introdueix **CourseTemporalPromotionProof::fromSelectedRow()**, sense dependència del navegador ni BD, que rep un registre server-side ja escollit amb ID, ID_PREU, TIPUS, CURS, MES, PERCENTATGE, PREU, START_EPOCH=UNIX_TIMESTAMP(DATAI) i END_EPOCH=UNIX_TIMESTAMP(DATAF). Verifica el preu en cèntims, percentatge si >0, context, data/hora i rang inclusiu. Retorna origen PROMOCIO_TEMPORAL, ID, base/descompte/net, mode, període, moment i SHA-256 dels **camps comercials que inclou**. No inclou PII ni concedeix drets sobre TIPUS=15.

**Aquest fingerprint no bloqueja canvis a BD, no demostra precedència ni congela res fins a INSERT transaccional; no substitueix relectura atòmica ni el snapshot fiscal.** Tampoc cobreix camps aliens a la prova, com ORDRE o la resta del catàleg. Si PERCENTATGE és informatiu en lloc de càlcul comercial, cal decidir el significat abans de connectar la prova (amb valor >0 el helper exigeix coincidència centèssima). La SQL agregada és per detectar finestres mal formades, divergències d'import i possibles files superposades, no autoritza cap canvi de dades.

## Proves i dependències

**PASS real en PHP 8.4.24:** lint de la nova classe i test; test pur **46/46 PASS** (fronteres inclusives, futur/caducat, curs/hores/TOTS, edició, ID/tipus, import i percentatge, rebutjos, fingerprint, privadesa). Comandes: php -l web/inc/CourseTemporalPromotionProof.php; php -l web/tests/uc020c_temporal_promotion_proof_test.php; php web/tests/uc020c_temporal_promotion_proof_test.php. Proves locals sobre els fitxers nous, verificar SHA de blobs GitHub després de publicar.

**Revisió estàtica:** fitxers del quadre, flux WEB/PAY/SIF, DDL i documents als SHA indicats. **NO EXECUTAT:** MySQL, SQL read-only a entorn, HTTP, JS/browser, SMTP, Redsys sandbox, callback/worker, PDF/QR, AEAT, PRE/PROD, E2E. Respectar proves expressament ajornades en altres fronts.

**No crear PR competidora.** Defectes a traslladar als propietaris:
- **#963:** web/inc/CourseRegistrationPriceGuard.php i web/ajax/calcularPreu.php — selector autoritatiu d'ID concret, vigència i precedència, inclòs TIPUS=15, relectura/lock; prova de promoció vençuda, dues files, canvi d'ID amb mateix net.
- **#900:** web/ajax/enviarInscripcio.php — persistir atomícament prova temporal, import i regla amb inscripció; bloquejar alta si no existeix pont fiscal i gestionar notificació abans/after commit; prova rollback i doble intent.
- **#933:** sif/src/Repository/LegacyCourseSnapshotRepository.php — exigir prova comercial temporal coherent amb IDPAG i A_PAGAR, sense reconstrucció oportunista del catàleg mutable; prova d'integritat i factura amb dues línies. Model/migració WEB TEMPORAL a coordinar amb l'arquitectura de #888; no executar DDL.
- **#953/#957/#967:** només codis UC-117/UC-020d; no convertir-los en implementació de 020c.

**Posteriors:** confirmar negoci per PERCENTATGE=0/>0, prioritat TIPUS=15 i acumulacions; revisar dades WEB reals en lectura i esquema/engine; decidir termini d'oferta i CAS fins a intenció, contracte snapshot de WEB a PAY; provar múltiples regles, canvi de preu amb mateix total, callback tardà, fraccions, idempotència, comunicacions i la factura desglossada. Preparar activació només després d'autorització independent. Fins llavors **UC-020c PARCIAL / NO-GO**.
