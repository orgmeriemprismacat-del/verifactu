> **27/10/2026 · UC005 reconciliada amb main159, en candidates:** [canvis, fonts i límits](2026-10-27-reconciliacio-main159.md). 43 runners locals PASS en composició selectiva; font revisada vinculada sota lock, un únic formulari i aportacions UC075/076 preservades. SUPERADA PER aquest tall l'acreditació de main46 per al main nou. No integrat aquest lot ni desplegat; entorn i CI separats.

> **Tall vigent 26/10 — main46 amb UC074 comú integrat:** [reconciliació de codi, consumidor, regla manual i proves](2026-10-26-reconciliacio-circuit-comu.md). Deltes als mateixos fronts #1296/#1322/#1333, #880 preservat; 18 suites locals PASS. SUPERADA PARCIALMENT la dependència jurídica com a bloqueig de tota rectificació manual. Integració de candidates i entorn encara pendents; sense merge/deploy/DDL/flags.

> **Continuació 26/10 — executor des d’aprovació UC074:** [cobertura, tres defectes corregits i límits](2026-10-26-executor-rectificacio-complet.md). R1/R3/R4 I/S, imports positius/negatius i mixt; confirm real dels serveis amb SQL en memòria, 183 PASS. No MySQL/entorn ni classificació jurídica general acreditats; candidats separats de main.

> **Continuació 26/10 — composició i recuperació entre operadors:** [prova conjunta i correcció UC005-RECOVERY-02](2026-10-26-composicio-i-recuperacio.md). 20 PASS compostos sobre serveis reals fins a preview/recuperació, SQL sintètic; sense confirm fiscal/MySQL. Correccions als fronts #1296/#1333; main i UC005 continuen parcials.

> **REVALIDACIÓ 26/10/2026 — UC PARCIAL:** [auditoria nova, recorregut, consolidació documental executable i pendents propietaris](2026-10-26-auditoria-consolidacio.md). Main remot `c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45`. **SUPERADA PER aquest tall** la qualificació dels quatre PHP/runners de #880, productor/guard #824, pont WEB #838 i PDF/descàrrega #1170/#1177 com a codi només en branca o absent: ja són integrats. `Intranet.php` i els prerequisits explícits de pàgina també hi són. La correcció nova del segon encolament documental és **en aquest lot, encara no integrada**; proves locals pures i sonda parcial, MySQL/entorn no executats. No GO, merge, flags, DDL, FTP o desplegament. Els talls següents es preserven com a història; no descriuen automàticament el main actual.

> **CANDIDATA RECTIFICACIÓ UC-005 / UC-087 (18/10/2026):** [promoció selectiva de la identificació AEAT original i imports exactes](2026-10-18-integracio-identitat-rectificativa-original.md). Quatre PHP actualitzats directament del propietari #880 amb blobs Git idèntics sobre `main@de7a8ff15cbea7c6d6f43dcd07510baee3ba7f2b`; els guards NIF/IDOtro de main ja hi eren per #1146, no s'han copiat. **22/22 controls ESTÀTICS PASS**, tests PHP complets de la candidata i entorn **NO EXECUTATS / AJORNATS**. IDOtro OFF, rectificativa ≠ devolució bancària, original immutable. El PDF/QR és a main per #1170 però la descàrrega real té deps #876/#921/#923. **Codi propi en branca, no a main; NO-GO d'activació, sense FTP/DDL/flags/deploy.**

# UC-005 · Crear rectificativa — índex canònic de reauditoria

> **Gate de worker en desenvolupament (12/10/2026):** [14 · Preflight AEAT sobre totes les originals](14-guard-worker-totes-originals-2026-10-12.md), branca `fix/uc005-aeat-worker-all-origins-2026-10-12`, reconciliació #541/#381. **Encara DRAFT/NO-GO**: el productor no aporta fingerprints múltiples i falten proves de PHP/MySQL, concurrència i TEST. La presència d'aquest document no significa integració a main ni desplegament.

> **FONT CANÒNICA ACTUAL — 10/10/2026, `main@06a36863d1cbb8a34a827b13b5504f555508359d`:** veure [13 · Reconciliació canònica de rectificatives i AEAT](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md). Aquest document fixa el camí executable real `ManualRectificationPayloadBuilder → FiscalSnapshotFactory → RegistrationSnapshot → FiscalMapper → RecordFactory`, l'atomicitat actual i els pendents UC-074/worker/intranet/PRE. Els talls anteriors es conserven com a evidència històrica, no com a descripció vigent de `main`.

> **Trasllats reconstruïts sobre main actual (10/10/2026):** PR **#500** reconstrueix el productor UC-074 amb `source_fingerprint` + policy + entorn; PR **#502** és apilada sobre #500 i connecta el guard UC-005 al worker abans del ledger/HTTP; PR **#503** trasllada els tres fitxers d'adaptador que faltaven de `codi-drive/intranet-actual/` a `intranet/` i fa que la prova de contracte validi el destí real. **Cap d'aquestes tres PR està integrada en aquest tall de main.** Els checks actuals fallen abans d'executar passos (`steps=null`), inclòs el diagnòstic mínim de runners; per tant no s'han fusionat com a codi verificat.

> **Actualització 10/10/2026 — main `b0e78ccddde6be4e216fa4e75a60441e480bd65e`:** la [secció 7 del document 12](12-delta-codi-i-uml-main-2026-10-10.md) incorpora GET-only, separació lector/editor UC-001/007/005, SHA actuals i UML corregit. No modifica cap executable ni acredita desplegament.

> **Delta verificat del 10/10/2026 contra `main@d2f361a75d02f614915fb9db4f1d2b7a24b5816f`:** [12 · Codi, quatre estats i UML ACTUAL/FINAL per acció](12-delta-codi-i-uml-main-2026-10-10.md). Distingeix guards fiscals ja integrats, JS de `intranet/` ja present i dependències de la pàgina encara absents; #366 i #381 continuen DRAFT i divergides, sense merge ni proves MySQL d'aquesta represa. Les seccions històriques de `01` i `02` tenen un SHA de tall anterior i **no** s'han de llegir com si fossin el `main` actual. No acredita producció.

> **Gate de revisió del 10/10/2026 — encara NO-GO:** [11-gate-ledger-aeat-i-worker-uc009-2026-10-10.md](11-gate-ledger-aeat-i-worker-uc009-2026-10-10.md) distingeix reserves de `fiscal_queue.ATTEMPTS`, intents persistits a `aeat_submission_attempt` i HTTP real. El test de la R1 òrfena al **DRAFT #381** injecta ara el repositori d'intents real i exigeix 0 intents + 0 HTTP; **pendent d'executar amb MySQL**. Errors fiscals i errors tècnics del preflight tenen codis d'incidència separats (només a DRAFT). La PR #366 del productor també és DRAFT.


> **Revisió posterior del 09/10/2026 — rectificatives òrfenes:** [#389](https://github.com/orgmeriemprismacat-del/verifactu/pull/389) **fusionada** a `main` (`a4a2492fcf00f3126b57cf5bb10e2a6f8dd6f2e5`): `RectificationSourceAeatSendGuard` impedeix el bypass si falta `factura_rectificacio` per a R1–R5, factura absent o tipus desconegut; factures F1–F3 no vinculades mantenen la via ordinària. Codi de la classe byte-idèntic a GitHub verificat en PHP 8.4.24: **13/13 comprovacions locals de la branca òrfena PASS**, `php -l` PASS; la classe FakePDO versionada té **19 tests definits** però no executats com a suite completa. [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) **DRAFT/NO-MERGE**: worker UC-009/UC-005 actualitzat sobre main amb prova MySQL definida per R1 òrfena → REVIEW, incidència i zero HTTP; aquesta prova no executada. [#366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) **DRAFT/NO-MERGE**: productor UC-074 amb constructor estricte (policy+entorn obligatoris) i **14 proves FakePDO definides**; només les 12 anteriors s'havien executat amb shim ASCII. **MySQL 8, CI, E2E, concurrència, regressió UC-009, AEAT TEST/PRE i desplegament encara NO-GO.**

**Darrer lot de seguretat a main:** [10-rectificativa-orfena-preflight-aeat-2026-10-09.md](10-rectificativa-orfena-preflight-aeat-2026-10-09.md). Les pàgines històriques de més avall són talls anteriors, no prova de producció actual.


> **Estat consolidat 09/10/2026 (revisió més recent):** PR [#357](https://github.com/orgmeriemprismacat-del/verifactu/pull/357) **fusionada**: política i guard d'origen AEAT, sense connectar al worker; [#378](https://github.com/orgmeriemprismacat-del/verifactu/pull/378) **fusionada** (`16b939ae686c1cfbcce3b229d5804c3828bc9a19`): **13/13 proves FakePDO del guard PASS** en PHP 8.4.24 amb codi SHA idèntic. PR [#366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) **DRAFT NO-MERGE**: productor UC-074 i revalidació UC-005, reconciliada amb main, **12/12 proves FakePDO del resolver PASS** amb shim mbstring ASCII extern; [#381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381) **DRAFT NO-MERGE**: connexió del worker AEAT amb REVIEW, substitueix #362 tancada. La #348 també és tancada/suplantada. **MySQL 8, transaccions/concurrència, HTTP signat, CI real, regressió UC-009, AEAT TEST/PRE i desplegament no verificats: PRODUCCIÓ NO-GO.**

**Cobertura recent ja a main:** [proves FakePDO del guard AEAT (13/13)](09-tests-fakepdo-guard-aeat-2026-10-09.md). **Candidats pendents:** [productor UC-074 #366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) i [worker AEAT #381](https://github.com/orgmeriemprismacat-del/verifactu/pull/381); els seus dossiers 06/08 continuen en branques DRAFT.


> **Arxiu del tall anterior (09/10/2026; no és l'estat actual de les PR):** [PR #334](https://github.com/orgmeriemprismacat-del/verifactu/pull/334) fusionada a `main` (`c87108f8420071bd2427594c2cd5c130f2c3378e`): `InternalFiscalCorrectionScopeResolver` separat del rol UC-005, 7/7 proves ASCII locals amb shim temporal de mbstring (no substitueix CI). [PR #348](https://github.com/orgmeriemprismacat-del/verifactu/pull/348) és **DRAFT NO MERGE**: productor UC-074, endpoint HMAC desactivat, binding estricte de font/política/entorn al resolver i guard transaccional `FOR UPDATE` abans del commit. 18 + 17 verificacions **estàtiques** en diferents talls, **cap** test PHP/MySQL/HTTP/E2E real del productor; CI continua sense evidència d'execució (`failure`, `steps=[]`). #218 encara oberta com a procedència, **no fusionar en bloc**. Producció NO-GO.


> **Actualització posterior al tall original (09/10/2026):** la PR [#329](https://github.com/orgmeriemprismacat-del/verifactu/pull/329) s'ha fusionat a `main` (merge `10c2e42ec0089e4acffe1a8b24fa1a18a5ccbd09`). Els guards purs `FiscalRectificationTypeCompatibility`, `FiscalCorrectionSourceGuard` i `FiscalCorrectionSourceFingerprint` i els seus tests ja existeixen a `sif/`. **No estan cablejats** al classificador UC-074, al resolver transaccional ni al worker AEAT. Runner unitari amb fitxers byte-idèntics: **19/19 PASS local** (PHP 8.4.24); CI GitHub **NO VERIFICADA** (`failure`, `steps=[]`), MySQL/E2E/PRE i producció NO VERIFICATS. El contingut històric de sota descriu el tall anterior de `main`, no un estat de producció posterior. Evidència: [lot fiscal 1](04-lot-guards-fiscals-2026-10-09.md).


**Data de tall:** 2026-10-09  
**Base de contrast:** main@21aca531d32c93044fe031e9efe6ccf58bcc6b9e  
**Branca documental:** audit/uc-005-reconciliacio-2026-10-09  
**PR candidata tècnica existent:** #218, head e6d16eb4383e01e738e0bd1897eab4c500f4e022  
**Estat:** DOCUMENTACIÓ RECONCILIADA PARCIALMENT; CODI SIF A MAIN IMPLEMENTAT PARCIALMENT; VALIDACIÓ CI/E2E/PREPROD NO VERIFICADA; DESPLEGAMENT NO VERIFICAT.

## Convencions de veritat

- ORIGINAL = original/; referència immutable, NO equival a producció actual.
- ACTUAL PRODUCCIÓ = únicament allò acreditat per evidència de desplegament. En aquest tall: NO VERIFICAT.
- DESENVOLUPAT A MAIN = codi real existent a main. Presència no acredita execució ni desplegament.
- DESENVOLUPAT EN BRANCA = #218, no fusionada i amb conflictes contra main.
- FINAL = requisit objectiu; les parts que només existeixen a #218 són CANDIDATES NO INTEGRADES.
- DOCUMENTAT / IMPLEMENTAT / PROVAT / VERIFICAT / DESPLEGAT són dimensions separades. Cap check estàtic acredita PHP/HTTP/BD.

## Documentació d'aquesta reauditoria

0. [13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md](13-reconciliacio-canonic-rectificatives-aeat-2026-10-10.md): **font canònica actual** per al flux R, mapper AEAT central, atomicitat, estat UC-074/worker/intranet i trasllat selectiu de documentació antiga.
1. [01-fitxa-auditoria-traçabilitat.md](01-fitxa-auditoria-tracabilitat.md): fitxa funcional, quatre estats, actors, interfícies, API, BD, fitxers/SHAs, riscos, criteris.
2. [02-uml-actual-final.md](02-uml-actual-final.md): cas d'ús, classes, seqüència, activitats, estats i components; models MAIN i FINAL clarament diferenciats.
3. [03-reconciliacio-pr218-i-proves.md](03-reconciliacio-pr218-i-proves.md): matriu d'extracció, conflictes, CI, 13 controls estàtics, proves i gates de merge.
7. [07-guard-font-aeat-abans-enviament-2026-10-09.md](07-guard-font-aeat-abans-enviament-2026-10-09.md): política font AEAT #357 fusionada i 10 unit tests.
8. [PR #366](https://github.com/orgmeriemprismacat-del/verifactu/pull/366) i [PR #362](https://github.com/orgmeriemprismacat-del/verifactu/pull/362): dossier 06/08 són només candidats DRAFT, no a main.
4. [04-lot-guards-fiscals-2026-10-09.md](04-lot-guards-fiscals-2026-10-09.md): tres guards purament funcionals ja fusionats a main per PR #329 i proves locals.
5. [05-uc074-gate-rols-2026-10-09.md](05-uc074-gate-rols-2026-10-09.md): porta independent de rols humans de #334, resultat de proves i limitació mbstring.
6. [PR #348 — productor UC-074 candidat](https://github.com/orgmeriemprismacat-del/verifactu/pull/348): el fitxer 06 i el codi executable estan **només en branca DRAFT**, no a main.

## Documents històrics que NO s'han de copiar cegament

- documentacio-pendent-validacio/06-fitxes-funcionals/uc-005.md (blob 85d0a73b642cc9bb5d371781fef5a70a22f544da).
- documentacio-pendent-validacio/07-uml-integrat/uc-005-{cas-us,classes,sequencies,activitats-pagines}-actual-final.md.
- documentacio-pendent-validacio/07-uml-integrat/uc-005-tancament-auditoria-2026-10-04.md (blob 14395f9089bc79a299211c86dabb78dd02400cbe).
- PR #131 (merge real): https://github.com/orgmeriemprismacat-del/verifactu/pull/131
- PR #189 (merge real): https://github.com/orgmeriemprismacat-del/verifactu/pull/189
- PR #191 (merge real): https://github.com/orgmeriemprismacat-del/verifactu/pull/191
- PR #218 (OBERTA, no integrar sense reconciliar): https://github.com/orgmeriemprismacat-del/verifactu/pull/218

## Decisions de reorganització

- original/ immutable; no s'hi escriu.
- sif/ conserva totes les peces fiscalment implementades; no duplicar ni traslladar.
- codi-drive/ és font de contrast; no tornar a escriure-hi ni promocionar-hi canvis nous.
- intranet/ és el destí de només els fitxers realment modificats i validats de l'adaptador; reutilitzar SifAuthenticatedActor, SifInternalApiClient i SifLegacyInvoiceMutationGuard ja integrats.
- web/, intranet-alumne/, intranet-tutor/ sense trasllats automàtics per UC-005.
- documentacio-pendent-validacio/ es preserva íntegra i no es presenta com a documentació vigent.
- documentacio/04-casos-us/UC-005/ és l'únic destí canònic d'aquest lot.

## Estat provisional i bloqueig de merge

La PR #218 té 84 fitxers i conté modificacions a codi-drive/ i rutes documentals antigues; al primer contrast, 323 commits ahead i 193 behind de main i mergeable=false. Cal reconstruir els lots funcionals necessaris **sobre main vigent**, executar les proves i comprovar dependències UC-001/002/004/006/007/009/055/074/080. No aplicar merge per força ni desplegar.

Un bloqueig no impedeix lliurar aquest paquet documental, però **UC-005 no està acceptada funcionalment ni autoritzada per producció**.

## Invariant pendent d'UC-005: autoenllaç fiscal

- [Control d'enllaç fiscal autorreferenciat (10/10/2026)](13-invariant-enllac-fiscal-autorreferenciat-2026-10-10.md): guard pre-AEAT i dues proves FakePDO recuperades de #499 a la branca d'integració apilada sobre #511. Aquest control no equival a l'acceptació funcional UC-005 ni autoritza el desplegament.
